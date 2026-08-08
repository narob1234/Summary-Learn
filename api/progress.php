<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$action = $_POST['action'] ?? 'get';
$userId  = (int)($_POST['user_id'] ?? 1); 
$lessonId= (int)($_POST['lesson_id'] ?? 0);

if ($action === 'get') {
  $stmt = $pdo->prepare("SELECT * FROM progress WHERE user_id=? AND lesson_id=?");
  $stmt->execute([$userId,$lessonId]);
  echo json_encode($stmt->fetch()); exit;
}

if ($action === 'set') {
  $last = (int)($_POST['last_section'] ?? 0);
  $pct  = (int)($_POST['percent'] ?? 0);
  $pdo->prepare("INSERT INTO progress(user_id,lesson_id,last_section,percent)
                 VALUES(?,?,?,?)
                 ON DUPLICATE KEY UPDATE last_section=VALUES(last_section), percent=VALUES(percent)")
      ->execute([$userId,$lessonId,$last,$pct]);
  echo json_encode(['ok'=>true]); exit;
}
