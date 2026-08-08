<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/text_utils.php';
require_once __DIR__ . '/../lib/extractors.php';

$storageUp = realpath(__DIR__ . '/../storage/uploads');
$storageTx = realpath(__DIR__ . '/../storage/transcripts');
if (!$storageUp) { @mkdir(__DIR__.'/../storage/uploads', 0777, true); $storageUp = __DIR__.'/../storage/uploads'; }
if (!$storageTx) { @mkdir(__DIR__.'/../storage/transcripts', 0777, true); $storageTx = __DIR__.'/../storage/transcripts'; }

$BIN_TESSERACT  = 'tesseract';
$BIN_FFMPEG     = 'ffmpeg';
$BIN_WHISPER    = '';
$BIN_PDFTOTEXT  = 'pdftotext';
$BIN_MUTOOL     = 'mutool';

$title       = $_POST['title']       ?? null;
$subjectSlug = $_POST['subject']     ?? 'general';
$rawText     = $_POST['raw_text']    ?? '';
$file        = $_FILES['file']       ?? null;

if (!$title && $file && $file['name']) $title = pathinfo($file['name'], PATHINFO_FILENAME);
if (!$title) { http_response_code(422); echo json_encode(['error'=>'title required']); exit; }

$stmt = $pdo->prepare("SELECT id FROM subjects WHERE slug=?");
$stmt->execute([$subjectSlug]);
$row = $stmt->fetch();
if (!$row) { $pdo->prepare("INSERT INTO subjects(slug,name) VALUES(?,?)")->execute([$subjectSlug, ucfirst($subjectSlug)]); $subjectId=(int)$pdo->lastInsertId(); }
else { $subjectId = (int)$row['id']; }

$sourceType = 'text'; $originalPath = null;

if ($file && $file['tmp_name'] && $file['error']===UPLOAD_ERR_OK) {
  $ext  = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
  $mime = mime_content_type($file['tmp_name']) ?: '';
  $fname = uniqid('up_').'.'.$ext;
  $dest = $storageUp.DIRECTORY_SEPARATOR.$fname;
  move_uploaded_file($file['tmp_name'], $dest);
  $originalPath = 'storage/uploads/'.$fname;

  if ($ext === 'pdf' || $mime === 'application/pdf') {
    $sourceType = 'pdf';
    $txt = extract_text_from_pdf($dest, $BIN_PDFTOTEXT, $BIN_MUTOOL, $storageTx);
    if ($txt) $rawText = $txt;
    else $rawText = $rawText ?: "[PDF: ไม่สามารถดึงข้อความได้ — ติดตั้ง pdftotext หรือ mutool แล้วบันทึกใหม่]";
  }
  elseif ($ext === 'epub' || $mime === 'application/epub+zip') {
    $sourceType = 'ebook';
    $txt = extract_text_from_epub($dest);
    if ($txt) $rawText = $txt;
    else $rawText = $rawText ?: "[EPUB: ไม่สามารถดึงข้อความได้ — ตรวจสอบไฟล์หรือรูปแบบภายใน]";
  }
  elseif (strpos($mime,'image/')===0) {
    $sourceType = 'image';
    $cmd = $BIN_TESSERACT ? $BIN_TESSERACT.' '.escapeshellarg($dest).' stdout 2>NUL' : '';
    $ocr = $cmd ? shell_exec($cmd) : '';
    $rawText = $ocr ? trim($ocr) : ($rawText?:'');
  }
  elseif (strpos($mime,'video/')===0 || strpos($mime,'audio/')===0) {
    $sourceType = 'video';
    $wav = $storageUp.DIRECTORY_SEPARATOR.uniqid('aud_').'.wav';
    if ($BIN_FFMPEG) { shell_exec($BIN_FFMPEG.' -y -i '.escapeshellarg($dest).' -ar 16000 -ac 1 '.escapeshellarg($wav).' 2>NUL'); }
    if ($BIN_WHISPER && file_exists($wav)) {
      $out = $storageTx.DIRECTORY_SEPARATOR.uniqid('tx_');
      $cmd = $BIN_WHISPER.' -f '.escapeshellarg($wav).' -otxt -of '.escapeshellarg($out).' 2>NUL';
      shell_exec($cmd);
      $txtFile = $out.'.txt';
      if (file_exists($txtFile)) $rawText = file_get_contents($txtFile);
    }
    if (!$rawText) $rawText = "[Transcription not available — กรุณาติดตั้ง Whisper หรือวางข้อความเอง]";
  }
  elseif ($ext === 'txt' || strpos($mime,'text/')===0) {
    $sourceType = 'text';
    $rawText = file_get_contents($dest);
  }
}

$rawText = normalize_text($rawText);
if (!$rawText) { http_response_code(422); echo json_encode(['error'=>'no text to ingest (raw_text/file)']); exit; }

[$tldr, $points] = make_summary($rawText);
$gloss = extract_glossary($rawText);
$sections = split_sections($rawText);
$tags = extract_tags($title, $rawText, 6);

$slug = slugify($title);
$sql = "INSERT INTO lessons(subject_id,slug,title,source_type,original_path,transcript_path,content_long,summary_tldr,summary_points,glossary,examples)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)";
$pdo->prepare($sql)->execute([
  $subjectId, $slug, $title, $sourceType, $originalPath, null,
  $rawText, $tldr, $points, json_encode($gloss, JSON_UNESCAPED_UNICODE), json_encode([], JSON_UNESCAPED_UNICODE)
]);
$lessonId = (int)$pdo->lastInsertId();

$ins = $pdo->prepare("INSERT INTO sections(lesson_id,position,heading,body) VALUES (?,?,?,?)");
foreach ($sections as $s) $ins->execute([$lessonId, $s['position'], $s['heading'], $s['body']]);

if ($tags){
  $sel=$pdo->prepare("SELECT id FROM tags WHERE name=?");
  $insT=$pdo->prepare("INSERT INTO tags(name) VALUES(?)");
  $insLT=$pdo->prepare("INSERT IGNORE INTO lesson_tags(lesson_id,tag_id) VALUES(?,?)");
  foreach ($tags as $tg){
    $sel->execute([$tg]); $t=$sel->fetch();
    $tagId = $t ? (int)$t['id'] : ( $insT->execute([$tg]) ? (int)$pdo->lastInsertId() : 0 );
    if ($tagId) $insLT->execute([$lessonId,$tagId]);
  }
}

if ($gloss){
  $fc = $pdo->prepare("INSERT INTO flashcards(lesson_id,front,back) VALUES (?,?,?)");
  foreach ($gloss as $g) $fc->execute([$lessonId, $g['term'], $g['def']]);
}

echo json_encode(['ok'=>true,'lesson_id'=>$lessonId,'lesson_slug'=>$slug]);
