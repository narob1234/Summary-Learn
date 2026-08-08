<?php
require_once __DIR__ . '/../config/db.php';
$slug = $_GET['slug'] ?? '';
$st = $pdo->prepare("SELECT id,title,summary_tldr,summary_points,glossary FROM lessons WHERE slug=?");
$st->execute([$slug]);
$L = $st->fetch();
if(!$L){ http_response_code(404); echo "ไม่พบบท"; exit; }
$secs = $pdo->prepare("SELECT position,heading,body FROM sections WHERE lesson_id=? ORDER BY position");
$secs->execute([(int)$L['id']]);
$S = $secs->fetchAll();

function lines_to_list(?string $txt): string {
  $txt = trim((string)$txt);
  if ($txt==='') return '';
  $lines = preg_split('/\r?\n+/', $txt);
  $out = '<ul class="checklist">';
  foreach ($lines as $line){
    $line = trim($line);
    if ($line==='') continue;
    $line = preg_replace('/^\s*([•\-\–\—\●]|\d+[\.\)]\s*)/u','', $line);
    $out .= '<li>'.htmlspecialchars($line).'</li>';
  }
  return $out.'</ul>';
}
?>
<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>พิมพ์ — <?=htmlspecialchars($L['title'])?></title>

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

<style>
:root{
  --bg: #f5f7fb; --paper:#ffffff; --ink:#0b1220; --muted:#667085;
  --border:#e5e7eb; --accent:#2563eb; --callout: rgba(37,99,235,.06);
}
:root[data-theme="dark"]{
  --bg:#0b0f14; --paper:#0f1720; --ink:#e5e7eb; --muted:#94a3b8;
  --border:#1f2937; --accent:#3b82f6; --callout: rgba(59,130,246,.12);
}
html,body{height:100%}
body{
  margin:0; background:var(--bg); color:var(--ink);
  font: 15px/1.7 system-ui, -apple-system, "Segoe UI", Roboto, "TH Sarabun New", Helvetica, Arial, sans-serif;
}

.sheet{
  max-width: 940px; margin: 20px auto; padding: 24px 28px;
  background: var(--paper);
  border: 1px solid var(--border);
  border-radius: 16px;
  box-shadow: 0 14px 40px rgba(0,0,0,.08);
}
.topbar{ display:flex; align-items:center; justify-content:space-between; gap:10px; margin-bottom:6px; }
.controls{ display:flex; gap:8px; flex-wrap:wrap; }
.btn{
  padding:8px 12px; border-radius:10px; border:1px solid var(--border);
  background:var(--paper); color:var(--ink); text-decoration:none; cursor:pointer;
}
.btn.primary{ background:var(--accent); color:#fff; border-color:transparent; }
.btn:hover{ filter:saturate(1.05); transform:translateY(-1px); box-shadow:0 8px 20px rgba(0,0,0,.10); }
h1{ font-size: 28px; margin: 4px 0 8px; }
.meta{ color:var(--muted); margin-bottom: 10px; }

.card{
  border:1px solid var(--border); border-radius:12px; padding:14px 16px; margin:12px 0; background:var(--paper);
}
.card h2{ margin:0 0 8px 0; font-size:18px; }
pre{ white-space:pre-wrap; margin:0; }
.callout{ background:var(--callout); border-left:4px solid var(--accent); }
.checklist{ margin:0; padding-left:22px; }
.checklist li{ margin:6px 0; }

.glossary{ display:grid; gap:10px; grid-template-columns:repeat(auto-fill, minmax(280px, 1fr)); }
.glossary .g{ border:1px dashed var(--border); border-radius:10px; padding:10px 12px; }
.glossary .g b{ display:block; }

.sec{ margin:12px 0; }
.sec h3{ margin:0 0 6px 0; font-size:17px; }

.fab-theme{
  position:fixed; left:20px; top:90; width:48px; height:48px; border-radius:999px;
  display:flex; align-items:center; justify-content:center; text-decoration:none;
  background:var(--accent); color:#fff; border:1px solid var(--border);
  box-shadow:0 10px 24px rgba(0,0,0,.18);
}
.fab-theme .icon{ font-size:18px }

@media print{
  body{ background:#fff; }
  .sheet{ margin:0; padding:0; border:0; box-shadow:none; border-radius:0; }
  .topbar, .fab-theme{ display:none !important; }
  .card{ border:0; padding:0; margin:10px 0; }

  .callout{
    background:transparent !important;
    border:0 !important;
    padding-left:0 !important;
  }

  h1{ font-size:22px }
  @page{ size: A4; margin: 14mm; }
  h2, h3{ break-after: avoid; }
  .sec{ break-inside: avoid; }
}
</style>
</head>
<body>
  <div class="sheet">
    <div class="topbar noprint">
      <div class="controls">
        <button class="btn primary" onclick="window.print()">🖨 พิมพ์</button>
      </div>
      <div class="meta">สรุปสำหรับพิมพ์</div>
    </div>

    <h1><?=htmlspecialchars($L['title'])?></h1>

    <div class="card callout">
      <h2>สรุปย่อ</h2>
      <pre><?=htmlspecialchars($L['summary_tldr'])?></pre>
    </div>

    <div class="card">
      <h2>หัวข้อสำคัญ</h2>
      <?php
        $pointsHtml = lines_to_list($L['summary_points'] ?? '');
        echo $pointsHtml ?: '<div class="meta">-</div>';
      ?>
    </div>

    <?php if($L['glossary']):
      $g=json_decode($L['glossary'],true)?:[]; if($g): ?>
      <div class="card">
        <h2>คำศัพท์</h2>
        <div class="glossary">
          <?php foreach($g as $x): ?>
            <div class="g"><b><?=htmlspecialchars($x['term'])?></b><?=htmlspecialchars($x['def'])?></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; endif; ?>

    <div class="card">
      <h2>เนื้อหาเต็ม (ย่อหน้า)</h2>
      <?php $i=1; foreach($S as $s): ?>
        <div class="sec">
          <h3><?= $i++ ?>. <?=htmlspecialchars($s['heading'])?></h3>
          <pre><?=htmlspecialchars($s['body'])?></pre>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
    <span class="icon" aria-hidden="true">🌓</span>
  </a>
  <script>
    document.querySelector('[data-action="toggle-theme"]')?.addEventListener('click', function(e){
      e.preventDefault();
      var root = document.documentElement;
      var now = (root.dataset.theme === 'dark') ? 'light' : 'dark';
      root.dataset.theme = now; try { localStorage.setItem('theme', now); }catch(e){}
    });
  </script>
</body>
</html>
