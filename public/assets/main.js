const chat = document.getElementById('chat');
const form = document.getElementById('form');
const msg  = document.getElementById('msg');

function push(text, who='bot'){
  const div = document.createElement('div');
  div.className = `msg ${who}`;
  div.textContent = text;
  chat.appendChild(div);
  chat.scrollTop = chat.scrollHeight;
}

push('สวัสดี! ลองพิมพ์: search: สมการเชิงเส้น | open: your-slug | review: 1');

form.addEventListener('submit', async (e)=>{
  e.preventDefault();
  const text = msg.value.trim(); if(!text) return;
  push(text, 'me'); msg.value='';

  const formdata = new FormData();
  formdata.append('message', text);

  const res = await fetch('../api/chat.php',{ method:'POST', body: formdata });
  const data = await res.json();
  if (Array.isArray(data.reply)) data.reply.forEach(t => push(t));
  else if (data.ok) push('อัปเดตแล้ว!');
  else push('เกิดข้อผิดพลาด หรือไม่เข้าใจคำสั่ง');
});
