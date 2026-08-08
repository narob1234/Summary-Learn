<?php
require_once __DIR__ . '/../config/db.php';
header('Content-Type: application/json; charset=utf-8');

$id   = (int)($_POST['id'] ?? 0);
$grade= (int)($_POST['grade'] ?? 2);
if (!$id) { echo json_encode(['ok'=>false,'error'=>'id required']); exit; }

$st = $pdo->prepare("SELECT id, ease, interval_days, reps FROM flashcards WHERE id=?");
$st->execute([$id]);
$c = $st->fetch(PDO::FETCH_ASSOC);
if(!$c){ echo json_encode(['ok'=>false,'error'=>'not found']); exit; }

$ease = (float)$c['ease'];
$inte = (int)$c['interval_days'];
$reps = (int)$c['reps'];

$q = [0=>0,1=>3,2=>4,3=>5][$grade] ?? 4;
$today = new DateTimeImmutable();

if ($q < 3) {
  $reps = 0;
  $inte = 1;
} else {
  if ($reps == 0)      { $inte = 1; }
  else if ($reps == 1) { $inte = 6; }
  else                 { $inte = max(1, (int)round($inte * $ease)); }
  $reps++;
}

$ease = $ease + (0.1 - (5 - $q) * (0.08 + (5 - $q) * 0.02));
$ease = max(1.3, $ease);

$due = (new DateTimeImmutable())->modify("+$inte day")->format('Y-m-d');

$up = $pdo->prepare("UPDATE flashcards 
  SET ease=?, interval_days=?, reps=?, last_grade=?, last_reviewed=CURDATE(), due_date=? 
  WHERE id=?");
$up->execute([$ease,$inte,$reps,$grade,$due,$id]);

echo json_encode(['ok'=>true,'next_due'=>$due,'interval_days'=>$inte,'ease'=>$ease,'reps'=>$reps]);
