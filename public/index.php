<?php
require_once __DIR__ . '/../config/db.php';

$userId = 1;

$dueCount = (int)$pdo->query("SELECT COUNT(*) c FROM flashcards WHERE due_date <= CURDATE()")->fetch()['c'];
$recent = $pdo->query("SELECT id,slug,title,summary_tldr,created_at FROM lessons ORDER BY id DESC LIMIT 6")->fetchAll();

$continue = $pdo->prepare("
  SELECT l.id,l.slug,l.title,p.last_section,p.percent,p.updated_at
  FROM progress p JOIN lessons l ON l.id=p.lesson_id
  WHERE p.user_id=? ORDER BY p.updated_at DESC LIMIT 6
");
$continue->execute([$userId]);
$continue = $continue->fetchAll();
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>LessonSum — หน้าแรก</title>
<link rel="stylesheet" href="assets/style.css" />
<script src="assets/theme.js" defer></script>
</head>
<body>
  <div class="container">
    <div class="topbar">
      <div class="brand">📚 LessonSummary</div>
      <div class="nav">
        <a href="chat.php">แชท</a>
        <a href="upload.php">อัปโหลดหนังสือ</a>
        <a href="my-books.php">หนังสือของฉัน</a>
        <a href="stats.php">สถิติ</a>
      </div>
    </div>

    <div class="hero">
      <h2 class="m0">เริ่มเรียน/จัดการบทเรียนของคุณ</h2>
      <div class="quick">
        <a href="chat.php">💬 แชทค้นหา</a>
        <a href="upload.php">⬆️ อัปโหลดหนังสือ</a>
        <a href="my-books.php">📖 หนังสือของฉัน</a>
        <a href="stats.php">📈 สถิติ</a>
      </div>
    </div>

    <div class="grid">
      <div class="card col-6">
        <div class="section-title">🔎 ค้นหาเร็ว</div>
        <div class="searchbox">
          <input id="q" placeholder="เช่น กำลังสองสมบูรณ์ / สมการเชิงเส้น / แคลคูลัส">
          <button id="go">ค้นหา</button>
        </div>
        <div id="res" class="result hidden"></div>
        <small class="muted">ทิป: ในแชทพิมพ์ <code>search: …</code> หรือ <code>open: slug</code> ได้เช่นกัน</small>
      </div>

      <div class="card col-6">
        <div class="section-title">⏳ อ่านต่อที่ค้างไว้</div>
        <?php if (!$continue): ?>
          <div class="item">ยังไม่มีความคืบหน้า เริ่มจาก <a href="my-books.php">หนังสือของฉัน</a> หรือ <a href="chat.php">แชทค้นหา</a></div>
        <?php else: foreach ($continue as $c): ?>
          <div class="item">
            <h4><?= htmlspecialchars($c['title']) ?></h4>
            <div>คืบหน้า: <span class="pct"><?= $c['percent'] ?>%</span> • ล่าสุด: <?= htmlspecialchars($c['updated_at']) ?></div>
            <div><a class="pill" href="lesson.php?slug=<?= urlencode($c['slug']) ?>">ไปต่อ</a></div>
          </div>
        <?php endforeach; endif; ?>
      </div>

      <div class="card col-12">
        <div class="section-title">🆕 บทล่าสุด</div>
        <div class="list">
          <?php if(!$recent): ?>
            <div class="item">ยังไม่มีบท สร้างบทแรกที่ <a href="upload.php">อัปโหลดหนังสือ</a></div>
          <?php else: foreach ($recent as $r): ?>
            <div class="item">
              <h4><?= htmlspecialchars($r['title']) ?></h4>
              <div class="muted">สร้างเมื่อ: <?= htmlspecialchars($r['created_at']) ?></div>
              <div class="prewrap"><?= nl2br(htmlspecialchars(mb_substr($r['summary_tldr'],0,180))) ?><?= mb_strlen($r['summary_tldr'])>180 ? '…' : '' ?></div>
              <div class="flex" style="margin-top:8px">
                <a class="pill" href="lesson.php?slug=<?= urlencode($r['slug']) ?>">อ่านสรุป/บทเต็ม</a>
                <a class="pill blue" href="chat.php">เปิดในแชท</a>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </div>
  </div>

<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
    
<script>
const root = document.documentElement;
const saved = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light');
root.dataset.theme = saved;
document.getElementById('themeBtn').onclick = ()=>{
  const now = (root.dataset.theme === 'dark') ? 'light' : 'dark';
  root.dataset.theme = now; localStorage.setItem('theme', now);
};
const q=document.getElementById('q'), go=document.getElementById('go'), res=document.getElementById('res');
go.addEventListener('click', async ()=>{
  const t=q.value.trim(); if(!t) return;
  const r=await fetch('../api/search.php?q='+encodeURIComponent(t));
  const data=await r.json();
  res.classList.remove('hidden'); res.innerHTML='';
  if(!data.length){ res.textContent='ไม่พบผลลัพธ์'; return; }
  data.forEach(d=>{
    const div=document.createElement('div'); div.style.margin='8px 0';
    const snippet=(d.snippet||'').replace(/\n/g,' ');
    div.innerHTML = `<b>${d.title}</b> — <a href="lesson.php?slug=${d.slug}">เปิด</a><br><small>${snippet}</small>`;
    res.appendChild(div);
  });
});
</script>
<a href="chat.php" class="fab-chat" title="แชทค้นหา" aria-label="แชทค้นหา">
  <span class="emoji">💬</span>
</a>
</body>
</html>
