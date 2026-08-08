<?php
require_once __DIR__ . '/../config/db.php';
$q = trim($_GET['q'] ?? '');
if ($q) {
  $st = $pdo->prepare("SELECT id,slug,title,summary_tldr FROM lessons
    WHERE MATCH(title, content_long, summary_tldr, summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)
    ORDER BY id DESC LIMIT 40");
  $st->execute([$q]);
  $rows = $st->fetchAll();
} else {
  $rows = $pdo->query("SELECT id,slug,title,summary_tldr FROM lessons ORDER BY id DESC LIMIT 40")->fetchAll();
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>LessonSum — หนังสือของฉัน</title>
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
<div class="wrap">
  <a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
  <span class="badge">🏠</span>
  <span class="label">กลับหน้าแรก</span></a>
  <h2>หนังสือของฉัน</h2>

  <form class="flex" style="margin-bottom:12px" method="get">
    <input name="q" value="<?= htmlspecialchars($q) ?>" placeholder="ค้นหาในคลังคอนเทนต์" class="input" style="flex:1">
    <button class="btn">ค้นหา</button>
  </form>

  <div class="grid-cards">
    <?php foreach($rows as $r): ?>
      <div class="item">
        <b><?= htmlspecialchars($r['title']) ?></b>
        <p class="prewrap"><?= nl2br(htmlspecialchars(mb_substr($r['summary_tldr'],0,140))) ?><?= mb_strlen($r['summary_tldr'])>140?'…':'' ?></p>
        <div class="flex"><a class="pill" href="lesson.php?slug=<?= urlencode($r['slug']) ?>">เปิดอ่าน</a></div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
</body>
</html>
