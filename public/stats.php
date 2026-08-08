<?php
require_once __DIR__.'/../config/db.php';
$range = 7;

$learn = $pdo->query("
  SELECT DATE(created_at) d, ROUND(SUM(seconds)/60) m
  FROM study_events
  WHERE user_id=1 AND created_at >= CURDATE()-INTERVAL $range DAY
  GROUP BY DATE(created_at) ORDER BY d")->fetchAll(PDO::FETCH_KEY_PAIR);

$rev = $pdo->query("
  SELECT DATE(created_at) d, COUNT(*) n
  FROM card_reviews
  WHERE user_id=1 AND created_at >= CURDATE()-INTERVAL $range DAY
  GROUP BY DATE(created_at) ORDER BY d")->fetchAll(PDO::FETCH_KEY_PAIR);


$done = $pdo->query("
  SELECT DATE(updated_at) d, COUNT(*) n
  FROM progress WHERE user_id=1 AND percent>=100
    AND updated_at >= CURDATE()-INTERVAL $range DAY
  GROUP BY DATE(updated_at) ORDER BY d")->fetchAll(PDO::FETCH_KEY_PAIR);

$labels=[]; for($i=$range; $i>=0; $i--){ $labels[] = date('Y-m-d', strtotime("-$i day")); }
function pick($arr,$labels){ $o=[]; foreach($labels as $d){ $o[] = isset($arr[$d]) ? (int)$arr[$d] : 0; } return $o; }
?>
<!doctype html><meta charset="utf-8">
<script>
(function () {
  try {
    var k='theme';
    var saved = localStorage.getItem(k);
    var sys = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    document.documentElement.dataset.theme = saved || sys;
  } catch(e) {}
})();
</script>
<link rel="stylesheet" href="assets/style.css">
<script src="assets/theme.js" defer></script>
<div class="wrap">
  <a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
  <span class="badge">🏠</span>
  <span class="label">กลับหน้าแรก</span></a>
  <h2 class="m0">สถิติการเรียน (7 วัน)</h2>
  <canvas id="c1" height="120" style="margin-top:12px"></canvas>
  <canvas id="c2" height="120" style="margin-top:12px"></canvas>
  <canvas id="c3" height="120" style="margin-top:12px"></canvas>
</div>
<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const labels = <?=json_encode($labels)?>;
const learn  = <?=json_encode(pick($learn,$labels))?>;
const review = <?=json_encode(pick($rev,$labels))?>;
const done   = <?=json_encode(pick($done,$labels))?>;

function mk(id, label, data){
  new Chart(document.getElementById(id), {
    type:'line',
    data:{labels, datasets:[{label, data, tension:.25, fill:false}]},
    options:{responsive:true, plugins:{legend:{display:true}}, scales:{y:{beginAtZero:true}}}
  });
}
mk('c1','นาทีเรียน', learn);
mk('c2','การ์ดที่ทบทวน', review);
mk('c3','บทที่จบ', done);
</script>
