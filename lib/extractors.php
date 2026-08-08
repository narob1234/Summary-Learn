<?php
mb_internal_encoding('UTF-8');

function extract_text_from_pdf(string $pdfPath, string $BIN_PDFTOTEXT='pdftotext', string $BIN_MUTOOL='mutool', ?string $transcriptDir=null): string {
  $pdf = $pdfPath;
  $text = '';

  if ($BIN_PDFTOTEXT) {
    $cmd = $BIN_PDFTOTEXT.' -enc UTF-8 -layout '.escapeshellarg($pdf).' - 2>NUL';
    $out = @shell_exec($cmd);
    if ($out && trim($out) !== '') return trim($out);
  }

  if ($BIN_MUTOOL && $transcriptDir) {
    $tmp = rtrim($transcriptDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . uniqid('pdf_').'.txt';
    $cmd1 = $BIN_MUTOOL.' convert -o '.escapeshellarg($tmp).' -F text '.escapeshellarg($pdf).' 2>NUL';
    @shell_exec($cmd1);
    if (@file_exists($tmp)) {
      $text = @file_get_contents($tmp) ?: '';
      @unlink($tmp);
      if (trim($text) !== '') return trim($text);
    }
    $tmp = rtrim($transcriptDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . uniqid('pdf_').'.txt';
    $cmd2 = $BIN_MUTOOL.' draw -F txt -o '.escapeshellarg($tmp).' '.escapeshellarg($pdf).' 2>NUL';
    @shell_exec($cmd2);
    if (@file_exists($tmp)) {
      $text = @file_get_contents($tmp) ?: '';
      @unlink($tmp);
      if (trim($text) !== '') return trim($text);
    }
  }

  return $text;
}

function extract_text_from_epub(string $epubPath): string {
  $zip = new ZipArchive();
  if ($zip->open($epubPath) !== true) return '';

  $opfPath = null;
  $container = $zip->getFromName('META-INF/container.xml');
  if ($container) {
    $xml = @simplexml_load_string($container);
    if ($xml) {
      $xml->registerXPathNamespace('c','urn:oasis:names:tc:opendocument:xmlns:container');
      $rootfiles = $xml->xpath('//c:rootfile');
      if ($rootfiles && isset($rootfiles[0]['full-path'])) {
        $opfPath = (string)$rootfiles[0]['full-path'];
      }
    }
  }
  if (!$opfPath) { $zip->close(); return ''; }

  $opfDir = preg_replace('#/[^/]+$#','', $opfPath);
  $opfRaw = $zip->getFromName($opfPath);
  if (!$opfRaw) { $zip->close(); return ''; }

  $opf = @simplexml_load_string($opfRaw);
  if (!$opf) { $zip->close(); return ''; }

  $ns = $opf->getDocNamespaces(true);
  $opf->registerXPathNamespace('o', $ns[''] ?? 'http://www.idpf.org/2007/opf');

  $manifest = [];
  foreach ($opf->xpath('//o:manifest/o:item') as $item) {
    $id = (string)$item['id'];
    $href = (string)$item['href'];
    $manifest[$id] = $href;
  }

  $spineItems = [];
  foreach ($opf->xpath('//o:spine/o:itemref') as $ir) {
    $idref = (string)$ir['idref'];
    if (isset($manifest[$idref])) {
      $spineItems[] = $manifest[$idref];
    }
  }
  if (!$spineItems) {
    for ($i=0; $i<$zip->numFiles; $i++){
      $name = $zip->getNameIndex($i);
      if (preg_match('/\.(x?html?)$/i',$name)) $spineItems[] = $name;
    }
    sort($spineItems);
  }

  $all = [];
  foreach ($spineItems as $href) {
    $path = ($opfDir ? $opfDir.'/' : '').$href;
    $raw  = $zip->getFromName($path);
    if (!$raw) continue;
    $all[] = html_to_text($raw);
  }
  $zip->close();
  return trim(join("\n\n", array_filter($all)));
}

function html_to_text(string $html): string {
  $html = preg_replace('#<script\b[^>]*>.*?</script>#is','', $html);
  $html = preg_replace('#<style\b[^>]*>.*?</style>#is','', $html);

  $dom = new DOMDocument();
  libxml_use_internal_errors(true);
  $ok = $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING);
  libxml_clear_errors();
  if ($ok) {
    $txt = $dom->textContent;
    $txt = html_entity_decode($txt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $txt = preg_replace('/[ \t]+/u',' ',$txt);
    $txt = preg_replace('/\n{3,}/u',"\n\n",$txt);
    return trim($txt);
  } else {
    $txt = strip_tags($html);
    $txt = html_entity_decode($txt, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim($txt);
  }
}
