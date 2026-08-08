<?php
mb_internal_encoding('UTF-8');

function split_sentences_th(string $text): array {
  $t = preg_replace("/([.?!…]+)(\s)/u", "$1\n", $text);
  $t = preg_replace("/([ๆฯ]|[。！？])\s*/u", "$1\n", $t);
  $parts = preg_split("/\R+/u", trim($t));
  $out = [];
  foreach ($parts as $p) { $p = trim($p); if ($p!=='') $out[] = $p; }
  return $out;
}
function basic_tokens(string $text): array {
  $low = mb_strtolower($text,'UTF-8');
  $low = preg_replace('/[^\p{L}\p{N}\s]/u',' ', $low);
  $toks = preg_split('/\s+/u', trim($low));
  $toks = array_values(array_filter($toks, fn($t)=>mb_strlen($t)>=2));
  return $toks;
}
function add_char_ngrams(array $tokens, string $text, int $nMin=2, int $nMax=3): array {
  $plain = mb_strtolower(preg_replace('/\s+/u','', $text),'UTF-8');
  $len = mb_strlen($plain);
  for ($n=$nMin; $n<=$nMax; $n++){
    for ($i=0; $i+$n<=$len; $i++){
      $ng = mb_substr($plain,$i,$n);
      if (mb_strlen($ng)>=2) $tokens[]=$ng;
    }
  }
  $tokens = array_values(array_unique($tokens));
  return $tokens;
}

function user_aliases(PDO $pdo, int $userId): array {
  $st=$pdo->prepare("SELECT term, alias, weight FROM user_terms WHERE user_id=?");
  $st->execute([$userId]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
  $map = []; foreach($rows as $r){ $map[$r['term']][]=['alias'=>$r['alias'],'w'=>(float)$r['weight']]; }
  return $map;
}
function user_add_alias(PDO $pdo, int $userId, string $term, string $alias, float $weight=1.0): bool {
  $st=$pdo->prepare("INSERT IGNORE INTO user_terms(user_id,term,alias,weight) VALUES (?,?,?,?)");
  return (bool)$st->execute([$userId, trim($term), trim($alias), $weight]);
}
function user_remove_alias(PDO $pdo, int $userId, string $term): int {
  $st=$pdo->prepare("DELETE FROM user_terms WHERE user_id=? AND term=?");
  $st->execute([$userId, trim($term)]);
  return $st->rowCount();
}
function user_add_note(PDO $pdo, int $userId, ?string $slug, string $note, ?string $tags): bool {
  $st=$pdo->prepare("INSERT INTO user_notes(user_id,lesson_slug,note,tags) VALUES (?,?,?,?)");
  return (bool)$st->execute([$userId,$slug,$note,$tags]);
}
function user_add_qa(PDO $pdo, int $userId, string $q, string $a, ?string $slug=null): bool {
  $st=$pdo->prepare("INSERT INTO user_qa(user_id,lesson_slug,question,answer) VALUES (?,?,?,?)");
  return (bool)$st->execute([$userId,$slug,$q,$a]);
}
function user_feedback(PDO $pdo, int $userId, string $prompt, string $answer, bool $good, ?string $slug=null): bool {
  $st=$pdo->prepare("INSERT INTO chat_feedback(user_id,prompt,answer,good,lesson_slug) VALUES (?,?,?,?,?)");
  return (bool)$st->execute([$userId,$prompt,$answer,$good?1:0,$slug]);
}

function gather_candidates(PDO $pdo, string $q, int $userId): array {
  $st1=$pdo->prepare("
    SELECT 'lesson' as src, l.slug, l.title,
           CONCAT(COALESCE(l.summary_tldr,''), '\n', COALESCE(l.summary_points,''), '\n',
                  SUBSTRING(l.content_long,1,3000)) AS body
    FROM lessons l
    WHERE MATCH(title, content_long, summary_tldr, summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)
    ORDER BY id DESC LIMIT 8");
  $st1->execute([$q]); $L=$st1->fetchAll(PDO::FETCH_ASSOC);

  $st2=$pdo->prepare("
    SELECT 'section' as src, l.slug, CONCAT(l.title, IF(s.heading IS NULL OR s.heading='','', CONCAT(' — ', s.heading))) AS title,
           SUBSTRING(s.body,1,2500) AS body
    FROM sections s JOIN lessons l ON l.id=s.lesson_id
    WHERE MATCH(s.heading, s.body) AGAINST (? IN NATURAL LANGUAGE MODE)
    ORDER BY s.id DESC LIMIT 12");
  $st2->execute([$q]); $S=$st2->fetchAll(PDO::FETCH_ASSOC);

  $st3=$pdo->prepare("SELECT 'note' as src, lesson_slug AS slug, COALESCE(lesson_slug,'โน้ตของฉัน') AS title, note AS body
                      FROM user_notes WHERE user_id=? ORDER BY id DESC LIMIT 20");
  $st3->execute([$userId]); $N=$st3->fetchAll(PDO::FETCH_ASSOC);

  $st4=$pdo->prepare("SELECT 'qa' as src, lesson_slug AS slug, CONCAT('Q: ',LEFT(question,60)) AS title,
                      CONCAT('Q: ',question,'\nA: ',answer) AS body
                      FROM user_qa WHERE user_id=? ORDER BY id DESC LIMIT 20");
  $st4->execute([$userId]); $Q=$st4->fetchAll(PDO::FETCH_ASSOC);

  $c = array_merge($L,$S,$N,$Q);

  $boostSlugs=[];
  $stB=$pdo->prepare("SELECT l.slug FROM progress p JOIN lessons l ON l.id=p.lesson_id WHERE p.user_id=? AND p.percent<100 ORDER BY p.updated_at DESC LIMIT 20");
  $stB->execute([$userId]); foreach($stB->fetchAll(PDO::FETCH_ASSOC) as $r){ $boostSlugs[$r['slug']??''] = 1.2; }

  return [$c, $boostSlugs];
}

function bm25_rank(array $docs, string $query, array $aliasMap, array $boostSlugs): array {
  $qTokens = basic_tokens($query);
  foreach ($qTokens as $tk){
    if (!empty($aliasMap[$tk])) {
      foreach ($aliasMap[$tk] as $al) $qTokens[] = $al['alias'];
    }
  }
  $qTokens = array_values(array_unique($qTokens));
  $qTokens = add_char_ngrams($qTokens, $query, 2, 3);

  $N = max(1, count($docs));
  $dl = []; $avgdl = 0; $df = []; $normBodies = [];
  foreach ($docs as $i=>$d) {
    $body = $d['body'] ?? '';
    $normBodies[$i] = mb_strtolower($body,'UTF-8');
    $docTokens = basic_tokens($body);
    $dl[$i] = max(1, count($docTokens));
    $avgdl += $dl[$i];
    $seen=[];
    foreach ($qTokens as $qt){
      if ($qt==='') continue;
      if (mb_strpos($normBodies[$i], $qt)!==false && empty($seen[$qt])) {
        $df[$qt] = ($df[$qt] ?? 0) + 1; $seen[$qt]=1;
      }
    }
  }
  $avgdl = $avgdl / $N;
  $k1=1.5; $b=0.75;

  $scored=[];
  foreach ($docs as $i=>$d) {
    $score=0.0;
    foreach ($qTokens as $qt){
      if ($qt==='') continue;
      $tf = substr_count($normBodies[$i], $qt);
      if ($tf<=0) continue;
      $n = $df[$qt] ?? 0; $idf = log((($N - $n + 0.5) / ($n + 0.5)) + 1.0);
      $K = $k1 * ((1-$b) + $b * ($dl[$i]/$avgdl));
      $score += $idf * (($tf * ($k1 + 1)) / ($tf + $K));
    }
    if (mb_strpos($normBodies[$i], mb_strtolower($query,'UTF-8'))!==false) $score += 2.0;
    $slug = $d['slug'] ?? '';
    if ($slug && !empty($boostSlugs[$slug])) $score *= $boostSlugs[$slug];
    if (($d['src'] ?? '')==='note' || ($d['src'] ?? '')==='qa') $score *= 1.4;

    $d['__score'] = $score;
    $scored[] = $d;
  }

  usort($scored, fn($a,$b)=> ($b['__score']<=> $a['__score']));
  return $scored;
}

function local_rag_answer(PDO $pdo, string $question, int $userId=1): array {
  [$cands, $boost] = gather_candidates($pdo, $question, $userId);
  $aliases = user_aliases($pdo, $userId);
  $ranked = bm25_rank($cands, $question, $aliases, $boost);

  if (!$ranked || ($ranked[0]['__score'] ?? 0) < 0.2) {
    return ["ยังไม่พบข้อมูลเพียงพอในคลัง ลองเพิ่มบทเรียนหรือพิมพ์: บันทึก: … เพื่อสอนฉัน", []];
  }

  $links=[]; $seen=[];
  foreach ($ranked as $r){
    $slug=$r['slug']??''; if ($slug && empty($seen[$slug])){ $links[]=['slug'=>$slug,'title'=>$r['title']??$slug]; $seen[$slug]=1; }
    if (count($links)>=5) break;
  }

  $pool=[];
  foreach (array_slice($ranked,0,6) as $r){
    $body=$r['body']??''; foreach (split_sentences_th($body) as $s){
      if (mb_strlen($s)<8) continue;
      $tok = add_char_ngrams(basic_tokens($question), $question);
      $score=0; $low=mb_strtolower($s,'UTF-8'); foreach($tok as $t){ if (mb_strpos($low,$t)!==false) $score+=1; }
      $score += ($r['__score']??0) * 0.5;
      $pool[]=['s'=>$s,'score'=>$score];
    }
  }
  if (!$pool) return ["ฉันยังตอบไม่ได้จากคลังปัจจุบัน ลอง “บันทึก: … @slug” เพื่อเพิ่มความรู้", $links];

  usort($pool, fn($a,$b)=> $b['score']<=>$a['score']);

  $picked=[]; $seen=[];
  foreach ($pool as $row){
    $s = preg_replace('/\s+/u',' ', trim($row['s']));
    $k = mb_strtolower($s,'UTF-8');
    if (!empty($seen[$k])) continue;
    $seen[$k]=1; $picked[]="• ".$s;
    if (count($picked)>=7) break;
  }

  $answer = "สรุปจากบทเรียนที่เกี่ยวข้อง:\n".implode("\n", $picked);
  return [$answer, $links];
}

function parse_note_directives(string $raw): array {
  preg_match_all('/#([^\s#@]+)/u',$raw,$m1); $tags = $m1[1] ?? [];
  preg_match('/@([^\s#@]+)/u',$raw,$m2); $slug = $m2[1] ?? null;
  $text = trim(preg_replace('/(^|\s)[#@][^\s#@]+/u','', $raw));
  return [$text, $slug, $tags ? implode(',', $tags) : null];
}
