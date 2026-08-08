<!doctype html>
<html lang="th">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>LessonSum — อัปโหลดหนังสือ</title>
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

<script type="module">
  import * as pdfjsLib from "https://cdn.jsdelivr.net/npm/pdfjs-dist@4.4.168/build/pdf.min.mjs";
  window.pdfjsLib = pdfjsLib;
  pdfjsLib.GlobalWorkerOptions.workerSrc =
    "https://cdn.jsdelivr.net/npm/pdfjs-dist@4.4.168/build/pdf.worker.min.mjs";
</script>

<script src="https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js"></script>

</head>
<body>
<div class="wrap">
  <div class="flex" style="justify-content:space-between; margin-bottom:12px">
    <a href="index.php" class="side-cta" aria-label="กลับหน้าแรก">
    <span class="badge">🏠</span>
    <span class="label">กลับหน้าแรก</span></a>
    <div class="flex small">
      รองรับไฟล์: <span class="badge">.txt</span> <span class="badge">.pdf</span> <span class="badge">.epub</span> <span class="badge">image/*</span> <span class="badge">video/audio</span>
    </div>
  </div>

  <h2 class="m0">อัปโหลดหนังสือ/บทเรียน</h2>

  <div class="grid-2" style="margin-top:12px">
    <div class="card">
      <form id="ingest" class="form" style="display:grid; gap:12px" method="post" action="../api/ingest.php" enctype="multipart/form-data">
        <input type="hidden" name="client_converted" id="client_converted" value="">
        <div>
          <div class="label">ชื่อบท/หนังสือ</div>
          <input class="input" name="title" id="title" placeholder="เช่น สมการเชิงเส้นพื้นฐาน" required>
        </div>

        <div class="flex">
          <div style="flex:1">
            <div class="label">วิชา/หมวด</div>
            <input class="input" name="subject" placeholder="เช่น math" value="general">
          </div>
          <div style="flex:1">
            <div class="label">ตัวเลือกการแปลง</div>
            <select class="input" name="pref" id="pref">
              <option value="auto" selected>อัตโนมัติ (แนะนำ)</option>
              <option value="ocr">ภาพ → OCR เท่านั้น</option>
              <option value="audio">สื่อเสียง/วิดีโอ → ถอดเสียง (ต้องใช้ API)</option>
            </select>
          </div>
        </div>

        <div>
          <div class="label">ข้อความ (ถ้ามี)</div>
          <textarea class="input" name="raw_text" id="raw_text" rows="7" placeholder="ระบบจะเติมอัตโนมัติเมื่อแปลงไฟล์สำเร็จ หรือคุณจะวางเองก็ได้"></textarea>
          <div class="hint">ถ้ามีข้อความในช่องนี้ ระบบจะใช้เป็นแหล่งข้อมูลหลัก</div>
        </div>

        <div>
          <div class="label">ไฟล์</div>
          <div id="drop" class="drop">
            ลากไฟล์มาวางที่นี่ หรือ <label for="file" style="text-decoration:underline;cursor:pointer">เลือกไฟล์</label>
            <div class="small" id="fname" style="margin-top:6px">ยังไม่ได้เลือกไฟล์</div>
            <div class="small muted" id="convStatus" style="margin-top:6px"></div>
          </div>
          <input id="file" type="file" name="file" accept=".txt,.pdf,.epub,image/*,video/*,audio/*" style="display:none">
        </div>

        <div class="flex" style="justify-content:space-between">
          <div class="small">รองรับหลายไฟล์ PDF , Image/Video , TXT , EPUB , Audio ระบบจะทำการแปลงข้อความอัตโนมัติ</div>
          <button class="btn" id="submitBtn">บันทึกบทใหม่</button>
        </div>
      </form>
    </div>

    <div class="card">
      <div class="label">ตัวอย่างการใช้งาน</div>
      <ol style="margin-top:8px">
        <li>เลือก/ลากไฟล์ <b>PDF</b> หรือ <b>รูปภาพ</b> → ระบบจะแปลงเป็นตัวหนังสือให้อัตโนมัติ</li>
        <li>แก้ไข/ตรวจข้อความในช่อง “ข้อความ” ได้ตามต้องการ</li>
        <li>กด “บันทึกบทใหม่” เพื่อสร้างบท พร้อม TL;DR, หัวข้อ, คำศัพท์, แฟลชการ์ด, แบ่งตอน</li>
      </ol>
      <div class="label" style="margin-top:12px">หมายเหตุ</div>
      <p class="small">ถ้า PDF เป็นสแกนรูปทั้งหมด ระบบจะลอง OCR ให้ได้ผลดีระดับหนึ่ง (ใช้ Tesseract.js ภาษาไทย/อังกฤษ)</p>
    </div>
  </div>
</div>
<a href="#" class="fab-theme" data-action="toggle-theme" aria-label="สลับธีม">
  <span class="icon" aria-hidden="true">☀️</span>
</a>
<script>

const drop = document.getElementById('drop');
const fname= document.getElementById('fname');
const statusEl = document.getElementById('convStatus');
const convertedType = document.getElementById('client_converted');
const titleEl = document.getElementById('title');
const submitBtn = document.getElementById('submitBtn');
const form = document.getElementById('ingest');
const raw  = document.getElementById('raw_text');
const file = document.getElementById('file');
const btn  = document.getElementById('submitBtn');

function setStatus(msg){ statusEl.textContent = msg; }
function bufToUint8(arrbuf){ return new Uint8Array(arrbuf); }
function readFileAsArrayBuffer(f){ return new Promise((res,rej)=>{ const r=new FileReader(); r.onload=()=>res(r.result); r.onerror=rej; r.readAsArrayBuffer(f); }); }
function readFileAsText(f){ return new Promise((res,rej)=>{ const r=new FileReader(); r.onload=()=>res(r.result); r.onerror=rej; r.readAsText(f,'utf-8'); }); }

let __pdfReady;
async function ensurePdfJs() {
  if (window.pdfjsLib) return window.pdfjsLib;
  if (!__pdfReady) {
    __pdfReady = import("https://cdn.jsdelivr.net/npm/pdfjs-dist@4.4.168/build/pdf.min.mjs")
      .then(mod => {
        window.pdfjsLib = mod;
        mod.GlobalWorkerOptions.workerSrc =
          "https://cdn.jsdelivr.net/npm/pdfjs-dist@4.4.168/build/pdf.worker.min.mjs";
        return mod;
      });
  }
  return __pdfReady;
}

async function extractPdfTextClient(pdfFile){
  setStatus('กำลังแปลง PDF เป็นข้อความ…');
  const pdfjsLib = await ensurePdfJs();

  const buf = await readFileAsArrayBuffer(pdfFile);
  const pdf = await pdfjsLib.getDocument({ data: bufToUint8(buf) }).promise;
  let text = '';
  for (let p=1; p<=pdf.numPages; p++){
    setStatus(`กำลังอ่านหน้า ${p}/${pdf.numPages}…`);
    const page = await pdf.getPage(p);
    const content = await page.getTextContent();
    const strings = content.items.map(it => it.str);
    text += strings.join(' ') + '\n\n';
  }
  setStatus(`แปลง PDF สำเร็จ (${pdf.numPages} หน้า)`);
  return text.trim();
}

async function ocrImageClient(imgFile){
  setStatus('กำลังทำ OCR (ไทย/อังกฤษ)… อาจใช้เวลาสักครู่');
  const worker = await Tesseract.createWorker('tha+eng', 1, {
    logger: m => { if (m.progress) setStatus(`OCR ${Math.round(m.progress*100)}%…`); }
  });
  const { data } = await worker.recognize(imgFile);
  await worker.terminate();
  setStatus('แปลงรูปเป็นข้อความสำเร็จ');
  return (data && data.text) ? data.text.trim() : '';
}

async function autoConvert(fileObj){
  if (!fileObj) return;
  fname.textContent = fileObj.name;
  if (!titleEl.value) titleEl.value = fileObj.name.replace(/\.[^.]+$/,'');

  const mime = (fileObj.type || '').toLowerCase();
  const ext = (fileObj.name.split('.').pop() || '').toLowerCase();

  try {
    if (mime === 'application/pdf' || ext === 'pdf'){
      submitBtn.disabled = true;
      const text = await extractPdfTextClient(fileObj);
      if (text) {
        raw.value = text;
        convertedType.value = 'pdf-client';
        setStatus('พร้อมบันทึก (PDF แปลงแล้ว)');
      } else {
        setStatus('PDF.js อ่านไม่ได้ จะส่งไฟล์ให้เซิร์ฟเวอร์ลองแปลงต่อ');
      }
      submitBtn.disabled = false;
      return;
    }

    if ((mime.startsWith('image/') || ['png','jpg','jpeg','webp','bmp','tif','tiff'].includes(ext))){
      submitBtn.disabled = true;
      const text = await ocrImageClient(fileObj);
      if (text) {
        raw.value = text;
        convertedType.value = 'image-ocr-client';
        setStatus('พร้อมบันทึก (OCR สำเร็จ)');
      } else {
        setStatus('OCR ไม่สำเร็จ จะส่งไฟล์ให้เซิร์ฟเวอร์ลองต่อ');
      }
      submitBtn.disabled = false;
      return;
    }

    if (ext === 'txt' || mime.startsWith('text/')){
      const text = await readFileAsText(fileObj);
      raw.value = text;
      convertedType.value = 'txt-client';
      setStatus('โหลดข้อความจากไฟล์แล้ว');
      return;
    }

    if (ext === 'epub' || mime === 'application/epub+zip'){
      setStatus('จะส่ง EPUB ให้เซิร์ฟเวอร์แปลงให้อัตโนมัติ');
      convertedType.value = '';
      return;
    }

    if (mime.startsWith('audio/') || mime.startsWith('video/')){
      const pref = document.getElementById('pref').value;
      if (pref !== 'audio'){
        setStatus('ไฟล์เสียง/วิดีโอ — กรุณาเลือกตัวเลือกการแปลงเป็น “สื่อเสียง/วิดีโอ → ถอดเสียง (ต้องใช้ API)” หรือติดตั้งเครื่องมือเซิร์ฟเวอร์');
      } else {
        setStatus('ต้องตั้งค่า API ถอดเสียง (ยังไม่ได้เปิดใช้)');
      }
      convertedType.value = '';
      return;
    }

    setStatus('ชนิดไฟล์นี้จะส่งให้เซิร์ฟเวอร์แปลงต่อ');
  } catch (e){
    console.error(e);
    setStatus('เกิดข้อผิดพลาดระหว่างแปลง — จะส่งไฟล์ให้เซิร์ฟเวอร์ลองต่อ');
  }
}

drop.addEventListener('dragover', e=>{ e.preventDefault(); drop.classList.add('drag'); });
drop.addEventListener('dragleave', ()=> drop.classList.remove('drag'));
drop.addEventListener('drop', e=>{
  e.preventDefault(); drop.classList.remove('drag');
  if (e.dataTransfer.files && e.dataTransfer.files[0]) {
    file.files = e.dataTransfer.files;
    autoConvert(file.files[0]);
  }
});
drop.addEventListener('click', ()=> file.click());
file.addEventListener('change', ()=>{ if (file.files[0]) autoConvert(file.files[0]); });

form.addEventListener('submit', async (e)=>{
  e.preventDefault();
  btn.disabled = true;

  if (!raw.value.trim() && file.files[0]) {
    const mime=(file.files[0].type||'').toLowerCase();
    const ext =(file.files[0].name.split('.').pop()||'').toLowerCase();
    if (mime==='application/pdf' || ext==='pdf' || mime.startsWith('image/')){
      const ok = confirm('ยังไม่มีข้อความที่แปลงได้ จะส่งไฟล์ให้เซิร์ฟเวอร์แปลงต่อไหม?');
      if (!ok) { btn.disabled = false; return; }
    }
  }

  const fd = new FormData(form);
  try {
    const res = await fetch('../api/ingest.php', { method:'POST', body: fd });
    const data = await res.json();
    if (data?.ok && data.lesson_slug) {
      location.href = 'lesson.php?slug=' + encodeURIComponent(data.lesson_slug);
    } else {
      alert('ผิดพลาด: ' + (data?.error || 'ไม่ทราบสาเหตุ'));
      btn.disabled = false;
    }
  } catch (err) {
    console.error(err);
    alert('ส่งข้อมูลไม่สำเร็จ ลองใหม่อีกครั้ง');
    btn.disabled = false;
  }
});

</script>
</body>
</html>
