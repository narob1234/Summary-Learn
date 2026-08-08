<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/local_ai.php';

$msg = trim($_POST['message'] ?? '');
$out = ['reply' => []];
$userId = 1;

if ($msg === '') { echo json_encode($out, JSON_UNESCAPED_UNICODE); exit; }
function say(array &$out, string $text){ $out['reply'][] = $text; }

function searchLessons(PDO $pdo, string $q, int $limit=8): array {
  $st = $pdo->prepare("
    SELECT slug, title, SUBSTRING_INDEX(summary_tldr, '\n', 2) AS snip
    FROM lessons
    WHERE MATCH(title, content_long, summary_tldr, summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)
    ORDER BY id DESC LIMIT $limit
  ");
  $ok = $st->execute([$q]); $rows = $ok ? $st->fetchAll(PDO::FETCH_ASSOC) : [];
  if ($rows) return $rows;

  $st = $pdo->prepare("
    SELECT slug, title, SUBSTRING_INDEX(summary_tldr, '\n', 2) AS snip
    FROM lessons
    WHERE title LIKE CONCAT('%',?,'%')
    ORDER BY id DESC LIMIT $limit
  ");
  $st->execute([$q]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function listIncomplete(PDO $pdo, int $userId, int $limit=10): array {
  $st = $pdo->prepare("
    SELECT l.slug, l.title, p.percent, p.last_section, p.updated_at
    FROM progress p JOIN lessons l ON l.id=p.lesson_id
    WHERE p.user_id=? AND p.percent < 100
    ORDER BY p.updated_at DESC LIMIT $limit
  ");
  $st->execute([$userId]);
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function dueFlashcards(PDO $pdo, int $userId, int $limit=10): array {
  $st = $pdo->query("
    SELECT f.id, l.title, l.slug, f.due_date
    FROM flashcards f JOIN lessons l ON l.id=f.lesson_id
    WHERE f.due_date <= CURDATE()
    ORDER BY f.due_date ASC, f.id ASC
    LIMIT $limit
  ");
  return $st->fetchAll(PDO::FETCH_ASSOC);
}

function findLessonBySlugOrTitle(PDO $pdo, string $key): ?array {
  $st = $pdo->prepare("SELECT id, slug, title FROM lessons WHERE slug=? LIMIT 1");
  $st->execute([$key]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  if ($row) return $row;

  $st = $pdo->prepare("SELECT id, slug, title FROM lessons WHERE title LIKE CONCAT('%',?,'%') ORDER BY id DESC LIMIT 1");
  $st->execute([$key]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function getLessonSummary(PDO $pdo, int $id): array {
  $st = $pdo->prepare("SELECT title, summary_tldr, summary_points, glossary FROM lessons WHERE id=?");
  $st->execute([$id]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: [];
}

function getQuizSeed(PDO $pdo, int $lessonId): array {
  $st = $pdo->prepare("SELECT summary_tldr, summary_points, glossary FROM lessons WHERE id=?");
  $st->execute([$lessonId]);
  return $st->fetch(PDO::FETCH_ASSOC) ?: [];
}

if (preg_match('/^search\s*:\s*(.+)$/iu', $msg, $m)) {
  $rows = searchLessons($pdo, trim($m[1]));
  if (!$rows) { say($out, "ไม่พบผลลัพธ์"); }
  else {
    say($out, "พบ ".count($rows)." รายการ:");
    foreach ($rows as $r) say($out, "• {$r['title']} — เปิด: lesson.php?slug={$r['slug']}");
  }
  echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

if (preg_match('/^open\s*:\s*(.+)$/iu', $msg, $m)) {
  $row = findLessonBySlugOrTitle($pdo, trim($m[1]));
  say($out, $row ? "เปิดบท: {$row['title']} → lesson.php?slug={$row['slug']}" : "ไม่พบบทที่ขอ");
  echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

if (preg_match('/^review\s*:\s*(\d+)/i', $msg)) {
  say($out, "ไปที่ review.php เพื่อเริ่มทบทวน");
  echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

if (preg_match('/^print\s*:\s*(.+)$/iu', $msg, $m)) {
  $row = findLessonBySlugOrTitle($pdo, trim($m[1]));
  if ($row) {
    $url = "lesson-print.php?slug=".$row['slug'];
    say($out, "ลิงก์พิมพ์: $url");
  } else {
    say($out, "ไม่พบบทที่จะพิมพ์");
  }
  echo json_encode($out, JSON_UNESCAPED_UNICODE); exit;
}

$intent = null; $args = [];
$t = mb_strtolower($msg,'UTF-8');

if (preg_match('/(หา|search|ค้น)/u',$t))                         { $intent='search_books';      $args=['q'=>$msg]; }
elseif (preg_match('/(ยัง|ไม่).*อ่าน.*(ครบ|จบ)|ค้าง/u',$t))      { $intent='list_incomplete'; }
elseif (preg_match('/(อ่านต่อ|continue)/u',$t))                   { $intent='continue_reading'; }
elseif (preg_match('/(ทบทวน|review|แฟลชการ์ด|ถึงกำหนด)/u',$t))  { $intent='due_review'; }
elseif (preg_match('/(เปิด|open)\s+(.+)/u',$t,$mm))               { $intent='open_book';         $args=['title'=>trim($mm[2])]; }
elseif (preg_match('/(สรุป|อธิบาย)\s+(.+)/u',$t,$mm))             { $intent='summarize_lesson';  $args=['slugOrTitle'=>trim($mm[2])]; }
elseif (preg_match('/(ควิซ|quiz)/u',$t))                          { $intent='quiz_generate';     $args=['slugOrTitle'=>$msg,'n'=>5]; }
elseif (preg_match('/(สถิติ|ภาพรวม|progress|คืบหน้า)/u',$t))    { $intent='progress_overview'; }
else                                                              { $intent='free_ask'; }

switch ($intent) {
  case 'search_books': {
    $q = trim($args['q'] ?? $msg);
    $rows = searchLessons($pdo, $q);
    if (!$rows) say($out, "ไม่พบผลลัพธ์สำหรับ “$q”");
    else {
      say($out, "ผลลัพธ์สำหรับ “$q”:");
      foreach ($rows as $r) say($out, "• {$r['title']} — lesson.php?slug={$r['slug']}");
    }
    break;
  }

  case 'list_incomplete': {
    $rows = listIncomplete($pdo, $userId, 10);
    if (!$rows) say($out, "เยี่ยม! ไม่มีบทที่ค้างอยู่ 🎉");
    else {
      say($out, "บทที่ยังอ่านไม่ครบ:");
      foreach ($rows as $r) say($out, "• {$r['title']} — {$r['percent']}% → lesson.php?slug={$r['slug']}");
      say($out, "พิมพ์ “อ่านต่อ” เพื่อให้ฉันเลือกบทล่าสุดให้เลย");
    }
    break;
  }

  case 'continue_reading': {
    $rows = listIncomplete($pdo, $userId, 1);
    say($out, $rows
      ? "ต่อจากที่ค้าง: {$rows[0]['title']} ({$rows[0]['percent']}%) → lesson.php?slug={$rows[0]['slug']}"
      : "ตอนนี้ไม่มีงานค้าง ลอง “ค้นหา” บทใหม่ได้เลย");
    break;
  }

  case 'due_review': {
    $rows = dueFlashcards($pdo, $userId, 8);
    if (!$rows) say($out, "วันนี้ยังไม่มีแฟลชการ์ดถึงกำหนด 🎉");
    else {
      say($out, "การ์ดที่ถึงกำหนดทบทวน (ตัวอย่าง):");
      foreach ($rows as $r) say($out, "• {$r['title']} — lesson.php?slug={$r['slug']} (กำหนด {$r['due_date']})");
      say($out, "ไปที่ review.php เพื่อเริ่มทบทวน");
    }
    break;
  }

  case 'open_book': {
    $key = $args['slug'] ?? ($args['title'] ?? $msg);
    $row = findLessonBySlugOrTitle($pdo, $key);
    say($out, $row ? "เปิดบท: {$row['title']} → lesson.php?slug={$row['slug']}" : "ไม่พบบท “$key”");
    break;
  }

  case 'summarize_lesson': {
    $key = $args['slugOrTitle'] ?? $msg;
    $row = findLessonBySlugOrTitle($pdo, $key);
    if (!$row) { say($out, "ไม่พบบท “$key”"); break; }
    $info = getLessonSummary($pdo, (int)$row['id']);
    if (!$info) { say($out, "บทนี้ยังไม่มีสรุป"); break; }
    $reply = "สรุป: {$row['title']}\n";
    $reply.= ($info['summary_tldr'] ? $info['summary_tldr']."\n\n" : "");
    if (!empty($info['summary_points'])) $reply .= "หัวข้อสำคัญ:\n".$info['summary_points']."\n";
    $reply .= "เปิดอ่านเต็ม: lesson.php?slug={$row['slug']}";
    say($out, $reply);
    break;
  }

  case 'progress_overview': {
    $total   = (int)$pdo->query("SELECT COUNT(*) c FROM lessons")->fetch()['c'];
    $started = (int)$pdo->query("SELECT COUNT(*) c FROM progress WHERE user_id=1")->fetch()['c'];
    $done    = (int)$pdo->query("SELECT COUNT(*) c FROM progress WHERE user_id=1 AND percent>=100")->fetch()['c'];
    $due     = (int)$pdo->query("SELECT COUNT(*) c FROM flashcards WHERE due_date <= CURDATE()")->fetch()['c'];
    say($out, "ภาพรวมวันนี้:\n• ทั้งหมด: $total บท\n• เริ่มอ่าน: $started บท (จบแล้ว $done)\n• การ์ดถึงกำหนด: $due ใบ\nพิมพ์ “อ่านต่อ” หรือ “ทบทวนวันนี้” ได้เลย");
    break;
  }

  case 'free_ask':
  default: {
    [$answer, $links] = local_rag_answer($pdo, $msg);
    if ($links) {
      $answer .= "\n\nดูเพิ่ม:\n";
      foreach ($links as $lnk) $answer .= "• {$lnk['title']} — lesson.php?slug={$lnk['slug']}\n";
    }
    say($out, $answer);
  }
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
