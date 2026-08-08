<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>LessonSum — แชทค้นหา</title>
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
<div class="chat-wrap">
<a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
  <span class="badge">🏠</span>
  <span class="label">กลับหน้าแรก</span></a>
  <h2 class="m0">แชทค้นหา</h2>
  <div id="chat" class="chat"></div>
  <form id="form" class="composer">
    <input id="msg" type="text" placeholder="พิมพ์: หนังสือที่ยังอ่านไม่ครบ / อ่านต่อ / หา เมทริกซ์ผกผัน / สรุป สมการเชิงเส้น / ควิซ แคลคูลัส 5 ข้อ" autocomplete="off" />
    <button>ส่ง</button>
  </form>
</div>
<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
<script>
const chat=document.getElementById('chat'), form=document.getElementById('form'), msg=document.getElementById('msg');

function push(text, who='bot'){
  const d=document.createElement('div');
  d.className=`msg ${who}`;
  d.textContent=text;
  chat.appendChild(d);
  chat.scrollTop=chat.scrollHeight;
  return d;
}

function append(el, text){
  el.textContent += text;
  chat.scrollTop=chat.scrollHeight;
}

push('สวัสดี! พิมพ์ถามได้เลย เช่น:\n• หนังสือที่ยังอ่านไม่ครบ\n• อ่านต่อ\n• หา เมทริกซ์ผกผัน\n• สรุป สมการเชิงเส้น\n• ควิซ แคลคูลัส 5 ข้อ');

form.addEventListener('submit', async (e)=>{
  e.preventDefault();
  const t = msg.value.trim(); if(!t) return;

  push(t, 'me'); msg.value='';

  const botEl = push('','bot');

  const fd = new FormData();
  fd.append('message', t);

  const res = await fetch('../api/chat_stream.php', { method:'POST', body: fd });
  const reader = res.body.getReader();
  const decoder = new TextDecoder('utf-8');

  let buf = '';
  while (true) {
    const { value, done } = await reader.read();
    if (done) break;
    buf += decoder.decode(value, { stream:true });

    let idx;
    while ((idx = buf.indexOf('\n\n')) >= 0) {
      const frame = buf.slice(0, idx); buf = buf.slice(idx+2);
      const lines = frame.split('\n').map(s=>s.trim());
      let ev = 'message', dataLines = [];
      for (const ln of lines) {
        if (ln.startsWith('event:')) ev = ln.slice(6).trim();
        else if (ln.startsWith('data:')) dataLines.push(ln.slice(5).trim());
      }
      const dataRaw = dataLines.join('\n');
      try {
        const js = JSON.parse(dataRaw);
        if (ev === 'delta' && js.delta) append(botEl, js.delta);
        else if (ev === 'error') append(botEl, '\n[เกิดข้อผิดพลาด]');
      } catch {
        if (ev === 'delta' && dataRaw) append(botEl, dataRaw);
      }
    }
  }
});

</script>

</body>
</html>
