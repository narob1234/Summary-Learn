<?php
require_once __DIR__ . '/../config/db.php';
$slug = $_GET['slug'] ?? '';
$stmt = $pdo->prepare("SELECT id,title,summary_tldr,summary_points,glossary FROM lessons WHERE slug=?");
$stmt->execute([$slug]);
$lesson = $stmt->fetch();
if(!$lesson){ http_response_code(404); echo "ไม่พบบทเรียน"; exit; }

$st2 = $pdo->prepare("SELECT id,position,heading,body FROM sections WHERE lesson_id=? ORDER BY position ASC");
$st2->execute([(int)$lesson['id']]);
$sections = $st2->fetchAll();
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= htmlspecialchars($lesson['title']) ?></title>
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
</head>
<body>
<div class="container">
  <div class="sticky-head">
    <a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
    <span class="badge">🏠</span>
    <span class="label">กลับหน้าแรก</span></a>
    <h1 class="m0"><?= htmlspecialchars($lesson['title']) ?></h1>
    <div id="progressbar">ความคืบหน้า: <span id="pct">0%</span></div>
    <a class="pill blue" href="print/<?= urlencode($slug) ?>" target="_blank">🖨 พิมพ์/ส่งออก</a>
  </div>

  <div class="card">
    <strong>TL;DR</strong>
    <p><?= nl2br(htmlspecialchars($lesson['summary_tldr'])) ?></p>
  </div>

  <div class="card">
    <strong>หัวข้อสำคัญ</strong>
    <pre class="prewrap"><?= htmlspecialchars($lesson['summary_points'] ?: '-') ?></pre>
  </div>

  <?php if($lesson['glossary']): $gl = json_decode($lesson['glossary'], true)?:[]; ?>
    <div class="card">
      <strong>คำศัพท์</strong>
      <ul>
        <?php foreach($gl as $g): ?>
          <li><b><?= htmlspecialchars($g['term']) ?>:</b> <?= htmlspecialchars($g['def']) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <h2>เนื้อหาเต็ม</h2>
  <?php foreach($sections as $s): ?>
    <div class="section" id="sec-<?= $s['position'] ?>">
      <?php if($s['heading']): ?><h3><?= htmlspecialchars($s['heading']) ?></h3><?php endif; ?>
      <pre class="prewrap"><?= htmlspecialchars($s['body']) ?></pre>
    </div>
  <?php endforeach; ?>
</div>
<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
<script>
const secs=[...document.querySelectorAll('.section')];
let lastSeen=0;
const io=new IntersectionObserver(entries=>{
  entries.forEach(e=>{
    if(e.isIntersecting){
      const pos=parseInt(e.target.id.replace('sec-',''));
      if(pos>lastSeen){ lastSeen=pos; sendProgress(); }
    }
  });
},{threshold:0.6});
secs.forEach(s=>io.observe(s));

function sendProgress(){
  const pct=Math.round((lastSeen/secs.length)*100);
  document.getElementById('pct').textContent=pct+'%';
  const fd=new FormData();
  fd.append('action','set'); fd.append('user_id','1');
  fd.append('lesson_id','<?= $lesson['id'] ?>');
  fd.append('last_section',String(lastSeen)); fd.append('percent', String(pct));
  fetch('../api/progress.php',{method:'POST', body:fd});
}
</script>
</body>
</html>
