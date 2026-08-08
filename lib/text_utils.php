<?php
mb_internal_encoding('UTF-8');

function normalize_text(string $t): string {
  $t = str_replace(["\r\n","\r"], "\n", $t);
  $t = preg_replace("/[ \t]+/u", " ", $t);
  $t = preg_replace("/\n{3,}/u", "\n\n", $t);
  return trim($t);
}

function slugify(string $title): string {
  $ascii = @iconv('UTF-8','ASCII//TRANSLIT',$title);
  $s = strtolower(preg_replace('/[^a-z0-9\-]+/','-', $ascii ?? ''));
  $s = trim($s,'-');
  return $s !== '' ? $s : ('lesson-'.uniqid());
}

function make_summary(string $text): array {
  $text = normalize_text($text);
  $sentences = preg_split('/(?<=[.!?。！？])\s+/u', $text);
  if (!$sentences || count($sentences)<1) $sentences = explode("\n", $text);
  $tldr = mb_substr(implode(' ', array_slice($sentences,0,4)), 0, 380);

  $points = [];
  foreach (explode("\n", $text) as $ln) {
    if (preg_match('/^(\-|\*|•)\s*(.+)$/u',$ln,$m)) $points[] = trim($m[2]);
    elseif (preg_match('/^(#+)\s*(.+)$/u',$ln,$m)) $points[] = trim($m[2]);
  }
  $points = array_values(array_unique(array_filter($points)));
  $points = array_slice($points, 0, 8);

  return [$tldr, implode("\n",$points)];
}

function extract_glossary(string $text): array {
  $gl = [];
  foreach (explode("\n",$text) as $ln) {
    if (preg_match('/^(.{1,40})\s*[:\-]\s*(.{3,})$/u', trim($ln), $m)) {
      $term = trim($m[1]); $def = trim($m[2]);
      if ($term && $def) $gl[] = ['term'=>$term,'def'=>$def];
    }
  }
  return array_slice($gl, 0, 20);
}

function split_sections(string $text): array {
  $lines = explode("\n", normalize_text($text));
  $sections = []; $buf = []; $pos=1; $heading=null; $flush = function() use (&$sections,&$buf,&$pos,&$heading){
    if (!count($buf)) return;
    $sections[] = ['position'=>$pos++, 'heading'=>$heading, 'body'=>implode("\n",$buf)];
    $buf=[]; $heading=null;
  };
  foreach ($lines as $ln){
    if (preg_match('/^#+\s*(.+)$/u',$ln,$m)) { $flush(); $heading=trim($m[1]); continue; }
    $buf[]=$ln;
    if (count($buf)>=8){ $flush(); }
  }
  $flush(); return $sections;
}

function extract_tags(string $title, string $text, int $k=6): array {
  $stop = array_flip([
    'the','a','an','is','are','to','in','of','for','and','or','on','as','by','with','that','this','those','these',
    'คือ','และ','หรือ','ของ','ได้','ให้','ที่','จาก','จน','เมื่อ','ซึ่ง','เป็น','อยู่','ได้','ไม่','เรา','คุณ','ฉัน'
  ]);
  $txt = mb_strtolower($title.' '.$text);
  $txt = preg_replace('/[^\p{L}\p{N}\s]/u',' ',$txt);
  $tokens = preg_split('/\s+/u', $txt);
  $freq = [];
  foreach ($tokens as $w){
    $w = trim($w);
    if ($w==='' || mb_strlen($w)<3) continue;
    if (isset($stop[$w])) continue;
    $freq[$w] = ($freq[$w]??0)+1;
  }
  arsort($freq); $tags = array_slice(array_keys($freq), 0, $k);
  return $tags;
}
