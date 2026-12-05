<?php
/**
 * نقل البيانات مرة واحدة من جدول قوقل إلى قاعدة البيانات.
 * الطريقة: من جدول البيانات في قوقل: ملف ← تنزيل ← Microsoft Excel (.xlsx)، ثم ارفعه هنا مع مفتاح الإعداد.
 * المفتاح setupKey يوضع في ملف الإعداد على الخادم (خارج المجلد العام). احذف المفتاح من الإعداد بعد النقل لإغلاق الصفحة.
 * المستخدمون وكلمات مرورهم تنتقل كما هي (salt + hash) فيدخل الجميع بأرقامهم السرية الحالية.
 */
ini_set('display_errors', '0');
@set_time_limit(300);
@ini_set('memory_limit', '512M');
require __DIR__ . '/core.php';
foreach (['p1_base', 'p2_main', 'p3_refs', 'p4_followup', 'p5_reports', 'p6_misc', 'p7_admin', 'p8_boards'] as $__f) require_once __DIR__ . '/' . $__f . '.php';

/* ---------- قارئ xlsx بسيط (بدون مكتبات) ---------- */
function xlsxColIdx_($ref) { $s = preg_replace('/\d+/', '', $ref); $n = 0; for ($i = 0; $i < strlen($s); $i++) $n = $n * 26 + (ord($s[$i]) - 64); return $n - 1; }
function xlsxNum_($v) {
  if (!is_numeric($v)) return $v;
  $f = (float)$v;
  if ($f == floor($f) && abs($f) < 1e15) return (string)(int)$f;
  return rtrim(rtrim(sprintf('%.15g', $f), '0'), '.');
}
function readXlsx_($path) {
  $z = new ZipArchive();
  if ($z->open($path) !== true) throw new Exception('الملف ليس xlsx صالحاً');
  $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
  $shared = [];
  if (($x = $z->getFromName('xl/sharedStrings.xml')) !== false) {
    $doc = new DOMDocument(); $doc->loadXML($x, LIBXML_PARSEHUGE);
    foreach ($doc->getElementsByTagNameNS($ns, 'si') as $si) { $t = ''; foreach ($si->getElementsByTagNameNS($ns, 't') as $tn) { $p = $tn->parentNode; if ($p->localName === 'rPh') continue; $t .= $tn->textContent; } $shared[] = $t; }
  }
  $rels = [];
  $rd = new DOMDocument(); $rd->loadXML($z->getFromName('xl/_rels/workbook.xml.rels'));
  foreach ($rd->getElementsByTagName('Relationship') as $r) { $t = $r->getAttribute('Target'); $t = ltrim($t, '/'); if (strpos($t, 'xl/') !== 0) $t = 'xl/' . $t; $rels[$r->getAttribute('Id')] = $t; }
  $wb = new DOMDocument(); $wb->loadXML($z->getFromName('xl/workbook.xml'));
  $out = [];
  foreach ($wb->getElementsByTagNameNS($ns, 'sheet') as $sh) {
    $name = $sh->getAttribute('name');
    $rid = $sh->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
    $xml = $z->getFromName($rels[$rid] ?? '');
    if ($xml === false) continue;
    $d = new DOMDocument(); $d->loadXML($xml, LIBXML_PARSEHUGE);
    $rows = [];
    foreach ($d->getElementsByTagNameNS($ns, 'row') as $row) {
      $ri = (int)$row->getAttribute('r') - 1; $cells = [];
      foreach ($row->getElementsByTagNameNS($ns, 'c') as $c) {
        $t = $c->getAttribute('t'); $ci = xlsxColIdx_($c->getAttribute('r'));
        $vN = $c->getElementsByTagNameNS($ns, 'v')->item(0); $v = $vN ? $vN->textContent : '';
        if ($t === 's') $v = $shared[(int)$v] ?? '';
        elseif ($t === 'inlineStr') { $v = ''; foreach ($c->getElementsByTagNameNS($ns, 't') as $tn) $v .= $tn->textContent; }
        elseif ($t === 'b') $v = $v === '1' ? 'TRUE' : 'FALSE';
        elseif ($t === '' || $t === 'n') $v = xlsxNum_($v);
        $cells[$ci] = $v;
      }
      $rows[$ri] = $cells;
    }
    $out[$name] = $rows;
  }
  $z->close();
  return $out;
}

/* يحوّل ورقة إلى كائنات حسب أسماء الأعمدة في الصف الأول */
function sheetObjs_($rows, $head) {
  if (!$rows) return [];
  $hdr = $rows[0] ?? [];
  $map = [];
  foreach ($hdr as $ci => $h) $map[jsTrim_($h)] = $ci;
  $objs = [];
  $max = $rows ? max(array_keys($rows)) : 0;
  for ($ri = 1; $ri <= $max; $ri++) {
    $r = $rows[$ri] ?? []; $o = new stdClass; $blank = true;
    foreach ($head as $j => $h) { $ci = $map[$h] ?? $j; $v = jsTrim_((string)($r[$ci] ?? '')); $o->$h = $v; if ($v !== '') $blank = false; }
    if (!$blank) $objs[] = $o;
  }
  return $objs;
}

function importWorkbook_($book) {
  global $SHEETS;
  ensureSchema_();
  $bk = null;
  try { $bk = backupAll_('before-import'); } catch (Throwable $e) {}
  $report = [];
  withLock_(function () use ($book, $SHEETS, &$report) {
    foreach ($SHEETS as $name => $head) {
      if (!isset($book[$name])) { $report[$name] = 'غير موجودة في الملف – تُركت فارغة'; rewriteOne_($name, []); continue; }
      $objs = sheetObjs_($book[$name], $head);
      rewriteOne_($name, $objs);
      $report[$name] = count($objs);
    }
    // من غيّر رقمه السري سابقاً لا يُطلب منه التغيير مجدداً (من بقي على 123456 يُطلب منه)
    $done = [];
    foreach (read_('Users') as $u) if ($u->hash !== '' && !hash_equals($u->hash, hash_($u->salt, '123456'))) $done[$u->username] = 1;
    propSet_('PW_DONE', json_encode((object)$done, JSON_UNESCAPED_UNICODE));
    propSet_('SS_ID', 'mysql');
    propSet_('BF_P1', '1');
  });
  // أي قيم ناقصة في الإعدادات تأخذ القيم الافتراضية
  resetCache_(); setup_();
  return ['backup' => $bk, 'tables' => $report];
}

if (php_sapi_name() === 'cli') {
  // php import.php file.xlsx
  if (empty($argv[1])) { fwrite(STDERR, "usage: php import.php book.xlsx\n"); exit(1); }
  echo json_encode(importWorkbook_(readXlsx_($argv[1])), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
  exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
$key = cfg_()['setupKey'] ?? '';
$msg = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && empty($_FILES) && empty($_POST)) {
  // نقل مباشر: JSON {key, sheets: {Name: [[header...], [row]...]}}
  header('Content-Type: application/json; charset=utf-8');
  $in = json_decode(file_get_contents('php://input'), true);
  if ($key === '' || !is_array($in) || !hash_equals($key, (string)($in['key'] ?? ''))) { http_response_code(403); echo '{"error":"forbidden"}'; exit; }
  try { echo json_encode(importWorkbook_($in['sheets'] ?? []), JSON_UNESCAPED_UNICODE); }
  catch (Throwable $e) { error_log('[ghiyab import] ' . $e->getMessage()); echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE); }
  exit;
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  if ($key === '' || !hash_equals($key, (string)($_POST['key'] ?? ''))) { http_response_code(403); $msg = 'مفتاح الإعداد غير صحيح أو الصفحة مغلقة.'; }
  elseif (empty($_FILES['book']['tmp_name']) || !is_uploaded_file($_FILES['book']['tmp_name'])) $msg = 'اختر ملف xlsx.';
  else {
    try { $r = importWorkbook_(readXlsx_($_FILES['book']['tmp_name'])); $msg = 'تم النقل بنجاح.<pre>' . htmlspecialchars(json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) . '</pre>'; }
    catch (Throwable $e) { error_log('[ghiyab import] ' . $e->getMessage()); $msg = 'فشل النقل: ' . htmlspecialchars($e->getMessage()); }
  }
}
?><!DOCTYPE html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>نقل البيانات</title>
<style>body{font-family:system-ui,Tahoma,sans-serif;max-width:640px;margin:40px auto;padding:0 16px;color:#1B2B33}input,button{font:inherit;padding:10px;margin:6px 0;width:100%}button{background:#0B3746;color:#fff;border:0;border-radius:8px}pre{background:#f3f6f8;padding:12px;overflow:auto;direction:ltr;text-align:left}</style></head><body>
<h2>نقل بيانات الغياب من جدول قوقل</h2>
<?php if ($key === ''): ?><p>الصفحة مغلقة (لا يوجد مفتاح إعداد على الخادم).</p><?php else: ?>
<p>من جدول البيانات في قوقل: <b>ملف ← تنزيل ← Microsoft Excel (.xlsx)</b> ثم ارفع الملف هنا. سيُستبدل كل ما في قاعدة البيانات بمحتوى الملف (تُحفظ نسخة احتياطية قبلها).</p>
<form method="post" enctype="multipart/form-data">
<input type="password" name="key" placeholder="مفتاح الإعداد" required>
<input type="file" name="book" accept=".xlsx" required>
<button>نقل البيانات</button></form><?php endif; ?>
<div><?= $msg ?></div></body></html>
