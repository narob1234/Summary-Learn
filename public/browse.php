<?php
require_once __DIR__.'/../config/db.php';

$s = trim($_GET['s'] ?? '');
$t = trim($_GET['tag'] ?? '');
$q = trim($_GET['q'] ?? '');

$subjects = $pdo->query("SELECT slug,name FROM subjects ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$tags = $pdo->query("
  SELECT t.name, COUNT(lt.lesson_id) c
  FROM tags t LEFT JOIN lesson_tags lt ON lt.tag_id=t.id
  GROUP BY t.id ORDER BY c DESC, t.name ASC LIMIT 40
")->fetchAll(PDO::FETCH_ASSOC);

$params = []; $where = [];
if ($s !== '') { $where[] = "l.subject_id = (SELECT id FROM subjects WHERE slug=?)"; $params[]=$s; }
if ($t !== '') { $where[] = "EXISTS (SELECT 1 FROM lesson_tags lt JOIN tags tg ON tg.id=lt.tag_id WHERE lt.lesson_id=l.id AND tg.name=?)"; $params[]=$t; }
if ($q !== '') {
  $where[] = "MATCH(l.title,l.content_long,l.summary_tldr,l.summary_points) AGAINST (? IN NATURAL LANGUAGE MODE)";
  $params[]=$q;
}
$sql = "SELECT l.slug,l.title, l.summary_tldr, l.created_at
        FROM lessons l ".($where? "WHERE ".implode(' AND ',$where):"")."
        ORDER BY l.id DESC LIMIT 50";
$st=$pdo->prepare($sql); $st->execute($params);
$list=$st->fetchAll(PDO::FETCH_ASSOC);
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
  <div class="flex" style="justify-content:space-between;gap:12px">
    <a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
    <span class="badge">🏠</span>
    <span class="label">กลับหน้าแรก</span></a>
    <form class="flex" method="get" style="gap:8px">
      <select name="s" class="input">
        <option value="">ทุกวิชา</option>
        <?php foreach($subjects as $x): ?>
          <option value="<?=$x['slug']?>" <?=$s===$x['slug']?'selected':''?>><?=$x['name']?></option>
        <?php endforeach; ?>
      </select>
      <input class="input" name="tag" value="<?=$t?>" placeholder="แท็ก เช่น matrix">
      <input class="input" name="q" value="<?=$q?>" placeholder="ค้นคำสำคัญ">
      <button class="btn">ค้นหา</button>
    </form>
  </div>

  <h2 class="m0" style="margin-top:8px">สำรวจบทเรียน</h2>

  <div class="small muted" style="margin:8px 0">แท็กยอดนิยม:</div>
  <div class="chips">
    <?php foreach($tags as $x): ?>
      <a class="chip" href="?tag=<?=urlencode($x['name'])?>"><?=$x['name']?> (<?=$x['c']?>)</a>
    <?php endforeach; ?>
  </div>

  <div class="list" style="margin-top:12px">
    <?php if(!$list): ?>
      <div class="item">ยังไม่พบบทที่ตรงเงื่อนไข</div>
    <?php else: foreach($list as $r): ?>
      <div class="item">
        <h4 class="m0"><?=$r['title']?></h4>
        <div class="muted small" style="margin:4px 0">สร้างเมื่อ <?=$r['created_at']?></div>
        <div style="white-space:pre-wrap"><?=nl2br(htmlspecialchars(mb_substr($r['summary_tldr'],0,200)))?><?=mb_strlen($r['summary_tldr'])>200?'…':''?></div>
        <div style="margin-top:8px"><a class="pill" href="lesson.php?slug=<?=urlencode($r['slug'])?>">เปิด</a></div>
      </div>
    <?php endforeach; endif; ?>
  </div>
</div>

<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
