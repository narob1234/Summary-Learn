<?php
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json; charset=utf-8');
$q = trim($_GET['q'] ?? '');
if ($q === '') { echo json_encode([]); exit; }

$limit = 20;

$st1 = $pdo->prepare("
  SELECT 'lesson' AS type, slug, title,
         SUBSTRING_INDEX(summary_tldr, '\n', 3) AS snippet, 1 AS rank
  FROM lessons
  WHERE MATCH(title, content_long, summary_tldr, summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)
  ORDER BY id DESC LIMIT $limit
");
$st1->execute([$q]);
$a = $st1->fetchAll(PDO::FETCH_ASSOC);

$st2 = $pdo->prepare("
  SELECT 'section' AS type, l.slug, CONCAT(l.title,' — ', COALESCE(s.heading,'')) AS title,
         LEFT(s.body, 220) AS snippet, 2 AS rank
  FROM sections s JOIN lessons l ON l.id = s.lesson_id
  WHERE MATCH(s.heading, s.body) AGAINST (? IN NATURAL LANGUAGE MODE)
  ORDER BY s.id DESC LIMIT $limit
");
$st2->execute([$q]);
$b = $st2->fetchAll(PDO::FETCH_ASSOC);

$out = array_merge($a, $b);
echo json_encode($out, JSON_UNESCAPED_UNICODE);
