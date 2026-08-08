<?php
header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache');
header('Connection: keep-alive');
@apache_setenv('no-gzip','1'); @ini_set('zlib.output_compression',0); @ini_set('output_buffering','off'); @ini_set('implicit_flush',1);
while (ob_get_level()>0){ @ob_end_flush(); } ob_implicit_flush(true);

session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/local_ai.php';

function sse_event($event,$data){ if(!is_string($data)) $data=json_encode($data,JSON_UNESCAPED_UNICODE); echo "event: $event\n"; foreach(preg_split("/\r?\n/u",$data) as $l){ echo "data: $l\n"; } echo "\n"; @flush(); }
function sse_delta($t){ sse_event('delta',['delta'=>$t]); }
function finish(){ sse_event('done','{}'); exit; }

$userId=1;
$msg=trim($_POST['message'] ?? '');
if ($msg===''){ sse_event('error','empty'); finish(); }

if (!isset($_SESSION['chat_history'])) $_SESSION['chat_history']=[];
$history =& $_SESSION['chat_history'];

$lower = mb_strtolower($msg,'UTF-8');

if (preg_match('/^(?:จำว่า|alias:?)\s*([^=]+?)\s*=\s*(.+)$/iu', $msg, $m)) {
  $term = trim($m[1]); $alias = trim($m[2]);
  $ok = user_add_alias($pdo, $userId, $term, $alias, 1.2);
  sse_delta($ok ? "จำว่า “$term” เท่ากับ “$alias” แล้ว" : "บันทึก alias ไม่สำเร็จ/ซ้ำ");
  finish();
}

if (preg_match('/^ลืม\s*:\s*(.+)$/u', $msg, $m)) {
  $term = trim($m[1]); $n = user_remove_alias($pdo, $userId, $term);
  sse_delta("ลบคำพ้องของ “$term” ออก $n รายการ"); finish();
}

if (preg_match('/^บันทึก\s*:\s*(.+)$/u', $msg, $m)) {
  [$text,$slug,$tags] = parse_note_directives($m[1]);
  if (!$text){ sse_delta("โปรดระบุข้อความหลัง “บันทึก:”"); finish(); }
  $ok = user_add_note($pdo, $userId, $slug, $text, $tags);
  sse_delta($ok ? "บันทึกโน้ตแล้ว".($slug? " (ผูกกับ $slug)":"") . ($tags? " [{$tags}]":'') : "บันทึกโน้ตไม่สำเร็จ");
  finish();
}

if (preg_match('/^สอน\s*:\s*(.+)$/u', $msg, $m)) {
  $raw = $m[1];
  preg_match('/@([^\s#@]+)$/u',$raw,$mslug); $slug = $mslug[1] ?? null;
  $raw = $slug ? trim(str_replace('@'.$slug,'',$raw)) : $raw;
  if (preg_match('/\|\s*A\s*:\s*/ui',$raw)){
    [$q,$a] = preg_split('/\|\s*A\s*:\s*/ui',$raw,2);
  } else if (preg_match('/ตอบ\s*:\s*/u',$raw)) {
    [$q,$a] = preg_split('/ตอบ\s*:\s*/u',$raw,2);
  } else {
    sse_delta('รูปแบบ “สอน:” ต้องเป็น “สอน: คำถาม | A: คำตอบ”'); finish();
  }
  $ok = user_add_qa($pdo, $userId, trim($q), trim($a), $slug);
  sse_delta($ok ? "รับความรู้ใหม่แล้ว ✅" : "บันทึก QA ไม่สำเร็จ");
  finish();
}

if (preg_match('/^(ถูกต้อง|ใช่|โอเค)$/u', $msg)) {
  $lastAns = $_SESSION['last_answer'] ?? '';
  $lastPrompt = $_SESSION['last_prompt'] ?? '';
  if ($lastAns){ user_feedback($pdo,$userId,$lastPrompt,$lastAns,true,null); sse_delta("ขอบคุณ! ฉันจะให้น้ำหนักเอกสาร/คำพ้องที่เกี่ยวข้องเพิ่มขึ้น"); }
  else { sse_delta("ยังไม่มีคำตอบล่าสุดให้บันทึก"); }
  finish();
}
if (preg_match('/^(ไม่ถูก|ผิด|แก้)$/u', $msg)) {
  $lastAns = $_SESSION['last_answer'] ?? '';
  $lastPrompt = $_SESSION['last_prompt'] ?? '';
  if ($lastAns){ user_feedback($pdo,$userId,$lastPrompt,$lastAns,false,null); sse_delta("รับทราบว่าไม่ถูก ต้องขออภัย 🙏 ลอง “สอน: Q | A: …” เพื่อเพิ่มความรู้เฉพาะกรณีได้เลย"); }
  else { sse_delta("ยังไม่มีคำตอบล่าสุดให้บันทึก"); }
  finish();
}

function sse_list($rows,$title){ if(!$rows){ sse_delta("ไม่พบผลลัพธ์"); return; } sse_delta($title."\n"); foreach($rows as $r){ sse_delta("• {$r['title']} — lesson.php?slug={$r['slug']}\n"); } }

$intent=null; $args=[];
if (preg_match('/^search\s*:\s*(.+)$/iu',$msg,$m)) { $intent='search'; $args=['q'=>trim($m[1])]; }
elseif (preg_match('/^open\s*:\s*(.+)$/iu',$msg,$m)) { $intent='open';  $args=['key'=>trim($m[1])]; }
elseif (preg_match('/(ยัง|ไม่).*อ่าน.*(ครบ|จบ)|ค้าง|อ่านต่อ/u',$lower)) { $intent='incomplete'; }
elseif (preg_match('/(ทบทวน|review|แฟลชการ์ด|ถึงกำหนด)/u',$lower)) { $intent='review'; }

if ($intent==='search'){
  $st=$pdo->prepare("
    SELECT slug, title, SUBSTRING_INDEX(summary_tldr,'\n',2) snip
    FROM lessons
    WHERE MATCH(title, content_long, summary_tldr, summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)
    ORDER BY id DESC LIMIT 10");
  $st->execute([$args['q']]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows){
    $st=$pdo->prepare("SELECT slug,title,SUBSTRING_INDEX(summary_tldr,'\n',2) snip FROM lessons WHERE title LIKE CONCAT('%',?,'%') ORDER BY id DESC LIMIT 10");
    $st->execute([$args['q']]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
  }
  sse_list($rows, "ผลลัพธ์สำหรับ “{$args['q']}”:");
  $_SESSION['last_prompt']=$msg; $_SESSION['last_answer']='(รายการผลลัพธ์)';
  finish();
}
if ($intent==='open'){
  $row=null;
  $st=$pdo->prepare("SELECT id,slug,title FROM lessons WHERE slug=? LIMIT 1"); $st->execute([$args['key']]); $row=$st->fetch(PDO::FETCH_ASSOC);
  if (!$row){ $st=$pdo->prepare("SELECT id,slug,title FROM lessons WHERE title LIKE CONCAT('%',?,'%') ORDER BY id DESC LIMIT 1"); $st->execute([$args['key']]); $row=$st->fetch(PDO::FETCH_ASSOC); }
  sse_delta($row ? "เปิดบท: {$row['title']} → lesson.php?slug={$row['slug']}" : "ไม่พบบท “{$args['key']}”");
  $_SESSION['last_prompt']=$msg; $_SESSION['last_answer']=$row? $row['title'] : 'ไม่พบ';
  finish();
}
if ($intent==='incomplete'){
  $st=$pdo->prepare("
    SELECT l.slug,l.title,p.percent,p.updated_at
    FROM progress p JOIN lessons l ON l.id=p.lesson_id
    WHERE p.user_id=? AND p.percent<100
    ORDER BY p.updated_at DESC LIMIT 10");
  $st->execute([$userId]); $rows=$st->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows){ sse_delta("เยี่ยม! ตอนนี้ไม่มีบทที่ค้างอยู่ 🎉"); }
  else {
    sse_delta("บทที่ยังอ่านไม่ครบ:\n"); foreach ($rows as $r) sse_delta("• {$r['title']} — {$r['percent']}% → lesson.php?slug={$r['slug']}\n");
    sse_delta("\nพิมพ์ “อ่านต่อ” เพื่อให้ฉันเลือกบทล่าสุดให้เลย");
  }
  $_SESSION['last_prompt']=$msg; $_SESSION['last_answer']='(รายการบทค้าง)';
  finish();
}
if ($intent==='review'){
  $rows=$pdo->query("
    SELECT f.id,l.title,l.slug,f.due_date
    FROM flashcards f JOIN lessons l ON l.id=f.lesson_id
    WHERE f.due_date <= CURDATE()
    ORDER BY f.due_date ASC, f.id ASC LIMIT 8")->fetchAll(PDO::FETCH_ASSOC);
  if (!$rows){ sse_delta("วันนี้ยังไม่มีแฟลชการ์ดถึงกำหนด 🎉"); }
  else {
    sse_delta("การ์ดที่ถึงกำหนดทบทวน (ตัวอย่าง):\n"); foreach($rows as $r) sse_delta("• {$r['title']} — lesson.php?slug={$r['slug']} (กำหนด {$r['due_date']})\n");
    sse_delta("\nไปที่ review.php เพื่อเริ่มทบทวน");
  }
  $_SESSION['last_prompt']=$msg; $_SESSION['last_answer']='(รายการการ์ด)';
  finish();
}

sse_event('info',['status'=>'streaming']);
[$answer,$links] = local_rag_answer($pdo, $msg, $userId);

foreach (preg_split("/\R/u",$answer) as $ln){ sse_delta($ln."\n"); }
if ($links){
  sse_delta("\nดูเพิ่ม:\n");
  foreach ($links as $lnk) sse_delta("• {$lnk['title']} — lesson.php?slug={$lnk['slug']}\n");
}

$_SESSION['last_prompt']=$msg;
$_SESSION['last_answer']=$answer;

finish();
