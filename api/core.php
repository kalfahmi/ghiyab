<?php
/**
 * طبقة البيانات: بديل جداول Google Sheets بقاعدة MySQL على نفس الخادم.
 * كل ورقة جدول بنفس الأعمدة (نصوص)، وتُقرأ وتُكتب بنفس منطق الكود الأصلي.
 */
date_default_timezone_set('Asia/Riyadh');
require_once __DIR__ . '/timsort.php';
mb_internal_encoding('UTF-8');

const TZ = 'Asia/Riyadh';
$SHEETS = [
  'Settings'     => ['key', 'value'],
  'Users'        => ['username', 'name', 'role', 'classes', 'salt', 'hash', 'active', 'fullName', 'nid', 'mobile', 'rank', 'spec', 'job', 'jobNo', 'degree', 'email', 'noWait'],
  'Students'     => ['id', 'name', 'grade', 'cls', 'phone', 'active'],
  'Holidays'     => ['from', 'to', 'note'],
  'Daily'        => ['date', 'studentId', 'classKey', 'status', 'by', 'at', 'prev'],
  'AdminRounds'  => ['date', 'classKey', 'round', 'by', 'at'],
  'Periods'      => ['date', 'classKey', 'period', 'studentId', 'status', 'by', 'at'],
  'PeriodRounds' => ['date', 'classKey', 'period', 'by', 'at'],
  'Schedule'     => ['day', 'period', 'classKey', 'teacher'],
  'Actions'      => ['date', 'studentId', 'action', 'by', 'at', 'kind'],
  'FollowUps'    => ['studentId', 'openedOn', 'level', 'status', 'closedOn', 'closedBy'],
  'Referrals'    => ['id', 'date', 'studentId', 'target', 'toUser', 'by', 'status', 'note', 'doneBy', 'doneAt', 'kind', 'reason'],
  'TeacherAbsence' => ['date', 'teacher', 'by', 'at', 'status', 'time', 'excuse', 'act', 'actAt', 'actBy'],
  'Signatures'   => ['key', 'data'],
  'PeriodAbs'    => ['date', 'classKey', 'period', 'studentId', 'teacher', 'start', 'back', 'at', 'excuse', 'exBy'],
  'TeacherFlags' => ['date', 'teacher', 'period', 'classKey', 'kind', 'by', 'at'],
  'Substitutes'  => ['date', 'period', 'classKey', 'teacher', 'sub', 'by', 'at', 'readAt', 'seenAt'],
  'Pledges'      => ['id', 'date', 'studentId', 'kind', 'parent', 'pid', 'sig', 'by', 'at', 'note'],
  'Visits'       => ['id', 'date', 'time', 'visitor', 'reason', 'studentId', 'studentName', 'classLabel', 'by', 'at', 'rel'],
  'Dismissals'   => ['id', 'date', 'studentId', 'studentName', 'classLabel', 'time', 'note', 'role', 'by', 'at', 'mins'],
  'Messages'     => ['id', 'gid', 'at', 'sender', 'toUser', 'text', 'readAt'],
  'PushSubs'     => ['username', 'endpoint', 'p256dh', 'auth', 'at', 'ua'],
  'PushQ'        => ['id', 'username', 'at', 'title', 'body', 'page', 'sent'],
  'WaitInfo'     => ['date', 'period', 'classKey', 'subject'],
  'MadKeys'      => ['username', 'hash', 'at', 'ua', 'last'],
  'MadClass'     => ['classroomId', 'classKey', 'at'],
  'MadStu'       => ['mid', 'studentId', 'at'],
  'MadLog'       => ['at', 'date', 'period', 'classKey', 'teacher', 'by', 'via', 'src', 'nA', 'nL', 'diff'],
  'MadRaw'       => ['date', 'classKey', 'period', 'abs', 'exc', 'late', 'pres', 'unm', 'teacher', 'at'],
  'StudentFiles' => ['id', 'sid', 'kind', 'name', 'mime', 'size', 'at', 'by'],
  'StudentNotes' => ['id', 'sid', 'text', 'by', 'byU', 'at'],
  'StudentInfo'  => ['id', 'at', 'filler', 'fillerOther', 'fillerName', 'fillerPhone', 'data', 'src', 'reopen', 'by', 'edBy', 'edAt'],
];
const SCHEMA_V = '15';
$SHEETS['PeriodsArc'] = $SHEETS['Periods'];
$SHEETS['DailyArc'] = $SHEETS['Daily'];
$SHEETS['MadRawArc'] = $SHEETS['MadRaw'];
$SPLIT = ['Periods' => 'PeriodsArc', 'Daily' => 'DailyArc', 'MadRaw' => 'MadRawArc'];

/* ---------- الاتصال ---------- */
function cfg_() {
  static $c = null;
  if ($c === null) {
    $c = [];
    foreach ([getenv('GHIYAB_CONFIG') ?: '', dirname(__DIR__, 3) . '/ghiyab-config.php', __DIR__ . '/config.local.php'] as $f) {
      if ($f && is_file($f)) { $c = require $f; break; }
    }
  }
  return $c;
}
function db_() {
  static $pdo = null;
  if ($pdo) return $pdo;
  $c = cfg_();
  if (!empty($c['sqlite'])) {
    $pdo = new PDO('sqlite:' . $c['sqlite']);
  } else {
    $pdo = new PDO('mysql:host=' . ($c['host'] ?? '127.0.0.1') . ';port=' . ($c['port'] ?? 3306) . ';dbname=' . $c['db'] . ';charset=utf8mb4', $c['user'], $c['pass'], [PDO::ATTR_PERSISTENT => false]);
  }
  $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  return $pdo;
}
function isSqlite_() { return !empty(cfg_()['sqlite']); }
function tbl_($name) { return 'g_' . $name; }
function q_($col) { return isSqlite_() ? '"' . $col . '"' : '`' . $col . '`'; }

/* إنشاء الجداول (مرة واحدة) */
function ensureSchema_() {
  global $SHEETS;
  $pdo = db_(); $sl = isSqlite_();
  foreach ($SHEETS as $name => $head) {
    $cols = array_map(function ($h) use ($sl) { return q_($h) . ($sl ? ' TEXT' : ' MEDIUMTEXT') . " NOT NULL DEFAULT ''"; }, $head);
    $pk = $sl ? '_r INTEGER PRIMARY KEY AUTOINCREMENT' : '_r INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $pdo->exec('CREATE TABLE IF NOT EXISTS ' . q_(tbl_($name)) . ' (' . $pk . ', ' . implode(', ', $cols) . ')' . ($sl ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'));
    // أعمدة أُضيفت لاحقاً لجدول موجود
    $have = [];
    foreach ($pdo->query($sl ? 'PRAGMA table_info(' . q_(tbl_($name)) . ')' : 'SHOW COLUMNS FROM ' . q_(tbl_($name))) as $c) $have[$sl ? $c['name'] : $c['Field']] = 1;
    foreach ($head as $h) if (!isset($have[$h])) { $pdo->exec('ALTER TABLE ' . q_(tbl_($name)) . ' ADD COLUMN ' . q_($h) . ($sl ? ' TEXT' : ' MEDIUMTEXT') . " NOT NULL DEFAULT ''"); @unlink(cacheFile_($name)); }
  }
  if ($sl) {
    $pdo->exec('CREATE TABLE IF NOT EXISTS g__props (k TEXT PRIMARY KEY, v TEXT NOT NULL)');
    $pdo->exec('CREATE TABLE IF NOT EXISTS g__kv (k TEXT PRIMARY KEY, v TEXT NOT NULL, exp INTEGER NOT NULL)');
  } else {
    $pdo->exec('CREATE TABLE IF NOT EXISTS g__props (k VARCHAR(191) NOT NULL PRIMARY KEY, v MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
    $pdo->exec('CREATE TABLE IF NOT EXISTS g__kv (k VARCHAR(191) NOT NULL PRIMARY KEY, v MEDIUMTEXT NOT NULL, exp INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin');
  }
}

/* ---------- خصائص المشروع (بديل PropertiesService) ---------- */
$_cache = [];
function resetCache_() { global $_cache; $_cache = []; }
function props_() {
  global $_cache;
  if (!isset($_cache['_props'])) {
    $o = [];
    foreach (db_()->query('SELECT k, v FROM g__props') as $r) $o[$r['k']] = $r['v'];
    $_cache['_props'] = $o;
  }
  return $_cache['_props'];
}
function propGet_($k) { $p = props_(); return $p[$k] ?? null; }
function propSet_($k, $v) {
  global $_cache;
  $sql = isSqlite_() ? 'INSERT OR REPLACE INTO g__props (k, v) VALUES (?, ?)' : 'INSERT INTO g__props (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)';
  db_()->prepare($sql)->execute([$k, (string)$v]);
  if (isset($_cache['_props'])) $_cache['_props'][$k] = (string)$v;
}

/* ---------- ذاكرة مؤقتة بانتهاء صلاحية (بديل CacheService) ---------- */
function kvGet_($k) {
  $st = db_()->prepare('SELECT v, exp FROM g__kv WHERE k = ?');
  $st->execute([$k]);
  $r = $st->fetch(PDO::FETCH_ASSOC);
  if (!$r || (int)$r['exp'] < time()) return null;
  return $r['v'];
}
function kvPut_($k, $v, $ttl) {
  $sql = isSqlite_() ? 'INSERT OR REPLACE INTO g__kv (k, v, exp) VALUES (?, ?, ?)' : 'INSERT INTO g__kv (k, v, exp) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v), exp = VALUES(exp)';
  db_()->prepare($sql)->execute([$k, (string)$v, time() + (int)$ttl]);
  if (mt_rand(1, 200) === 1) db_()->prepare('DELETE FROM g__kv WHERE exp < ?')->execute([time()]);
}
// عدّاد يزيد بعملية واحدة في قاعدة البيانات، فلا تتجاوزه الطلبات المتزامنة. النافذة ثابتة من أول زيادة
function kvInc_($k, $ttl) {
  $t = time(); $e = $t + (int)$ttl;
  if (isSqlite_()) db_()->prepare("INSERT INTO g__kv (k, v, exp) VALUES (?, '1', ?) ON CONFLICT(k) DO UPDATE SET v = CASE WHEN exp < ? THEN '1' ELSE CAST(CAST(v AS INTEGER) + 1 AS TEXT) END, exp = CASE WHEN exp < ? THEN excluded.exp ELSE exp END")->execute([$k, $e, $t, $t]);
  else db_()->prepare("INSERT INTO g__kv (k, v, exp) VALUES (?, '1', ?) ON DUPLICATE KEY UPDATE v = IF(exp < ?, '1', CAST(v AS UNSIGNED) + 1), exp = IF(exp < ?, VALUES(exp), exp)")->execute([$k, $e, $t, $t]);
  return (int)kvGet_($k);
}
function kvDec_($k) {
  $n = isSqlite_() ? 'INTEGER' : 'UNSIGNED';
  db_()->prepare("UPDATE g__kv SET v = CAST(v AS $n) - 1 WHERE k = ? AND CAST(v AS $n) > 0")->execute([$k]);
}
function kvDel_($k) { db_()->prepare('DELETE FROM g__kv WHERE k = ?')->execute([$k]); }

/* ---------- ذاكرة ملفات للجداول الكبيرة (بنسخة لكل جدول) ---------- */
function cacheDir_() {
  $d = cfg_()['cacheDir'] ?? (sys_get_temp_dir() . '/ghiyab-cache');
  if (!is_dir($d)) @mkdir($d, 0700, true);
  return $d;
}
function cacheFile_($name) { return cacheDir_() . '/' . $name . '_' . (props_()['V_' . $name] ?? '0') . '.ser'; }
function cachePut_($name, $rows) {
  $f = cacheFile_($name);
  foreach (glob(cacheDir_() . '/' . $name . '_*.ser') ?: [] as $old) if ($old !== $f) @unlink($old);
  $tmp = $f . '.' . getmypid();
  if (@file_put_contents($tmp, serialize($rows)) !== false) @rename($tmp, $f);
}
function touch_($name) {
  $v = substr(uuid_(), 0, 8);
  propSet_('V_' . $name, $v);
}

/* ---------- القراءة والكتابة ---------- */
function readRaw_($name) {
  global $SHEETS;
  $head = $SHEETS[$name];
  $sel = implode(', ', array_map('q_', $head));
  $out = [];
  foreach (db_()->query('SELECT ' . $sel . ' FROM ' . q_(tbl_($name)) . ' ORDER BY _r') as $r) {
    $o = []; $blank = true;
    foreach ($head as $h) { $v = jsTrim_((string)$r[$h]); $o[$h] = $v; if ($v !== '') $blank = false; }
    if (!$blank) $out[] = (object)$o;
  }
  return $out;
}
function readOne_($name) {
  global $_cache;
  if (isset($_cache[$name])) return $_cache[$name];
  $out = null;
  $f = cacheFile_($name);
  if (is_file($f)) { $s = @file_get_contents($f); if ($s !== false) { $x = @unserialize($s); if (is_array($x)) $out = $x; } }
  if ($out === null) { $out = readRaw_($name); cachePut_($name, $out); }
  $_cache[$name] = $out;
  return $out;
}
function read_($name) {
  global $SPLIT, $_cache;
  if (!isset($SPLIT[$name])) return readOne_($name);
  $k = '_c_' . $name;
  if (isset($_cache[$k])) return $_cache[$k];
  $out = array_map(function ($o) { return clone $o; }, array_merge(readOne_($SPLIT[$name]), readOne_($name)));
  $_cache[$k] = $out;
  return $out;
}
function toRow_($name, $o) {
  global $SHEETS;
  $o = (array)$o;
  return array_map(function ($h) use ($o) { return !array_key_exists($h, $o) || $o[$h] === null ? '' : str_($o[$h]); }, $SHEETS[$name]);
}
function insertRows_($name, $rows) {
  global $SHEETS;
  if (!$rows) return;
  $head = $SHEETS[$name]; $w = count($head);
  $pdo = db_();
  foreach (array_chunk($rows, 300) as $chunk) {
    $ph = '(' . implode(',', array_fill(0, $w, '?')) . ')';
    $sql = 'INSERT INTO ' . q_(tbl_($name)) . ' (' . implode(', ', array_map('q_', $head)) . ') VALUES ' . implode(',', array_fill(0, count($chunk), $ph));
    $vals = [];
    foreach ($chunk as $row) { $row = array_values($row); for ($i = 0; $i < $w; $i++) $vals[] = isset($row[$i]) ? str_($row[$i]) : ''; }
    $pdo->prepare($sql)->execute($vals);
  }
}
function append_($name, $rows) {
  global $_cache;
  if (!$rows) return;
  insertRows_($name, $rows);
  unset($_cache[$name]);
  touch_($name);
}
function rewriteOne_($name, $objs) {
  global $_cache;
  $pdo = db_();
  $own = !$pdo->inTransaction();
  if ($own) $pdo->beginTransaction();
  try {
    $pdo->exec('DELETE FROM ' . q_(tbl_($name)));
    insertRows_($name, array_map(function ($o) use ($name) { return toRow_($name, $o); }, $objs));
    if ($own) $pdo->commit();
  } catch (Throwable $e) { if ($own) $pdo->rollBack(); throw $e; }
  touch_($name);
  $_cache[$name] = array_values($objs);
}
function rowEq_($name, $a, $b) {
  global $SHEETS;
  $a = (array)$a; $b = (array)$b;
  foreach ($SHEETS[$name] as $h) if (str_($a[$h] ?? '') !== str_($b[$h] ?? '')) return false;
  return true;
}
function rewrite_($name, $objs) {
  global $SPLIT, $SHEETS, $_cache;
  if (!isset($SPLIT[$name])) return rewriteOne_($name, $objs);
  $arc = $SPLIT[$name];
  $t = today_(); $hot = []; $old = [];
  foreach ($objs as $o) { if (strcmp(str_($o->date ?? ''), $t) >= 0) $hot[] = $o; else $old[] = $o; }
  $cur = readOne_($arc); $same = count($old) >= count($cur);
  for ($i = 0; $same && $i < count($cur); $i++) if (!rowEq_($arc, $cur[$i], $old[$i])) $same = false;
  if ($same) {
    if (count($old) > count($cur)) {
      $add = array_slice($old, count($cur));
      append_($arc, array_map(function ($o) use ($arc) { return toRow_($arc, $o); }, $add));
      $all = $cur;
      foreach ($add as $o) { $c = new stdClass; foreach ($SHEETS[$arc] as $hh) $c->$hh = ($o->$hh ?? null) === null ? '' : str_($o->$hh); $all[] = $c; }
      $_cache[$arc] = $all; cachePut_($arc, $all);
    }
  } else {
    rewriteOne_($arc, $old); cachePut_($arc, $_cache[$arc]);
  }
  rewriteOne_($name, $hot);
  unset($_cache['_c_' . $name]);
}
function withLock_($fn) {
  $pdo = db_();
  if (isSqlite_()) { resetCache_(); return $fn(); }
  $st = $pdo->query("SELECT GET_LOCK('ghiyab_lock', 30)");
  if ((int)$st->fetchColumn() !== 1) throw new Exception('الخادم مشغول، حاول مرة أخرى');
  try { resetCache_(); return $fn(); }
  finally { $pdo->query("SELECT RELEASE_LOCK('ghiyab_lock')"); }
}

/* ---------- أدوات مساعدة تحاكي JavaScript ---------- */
function uuid_() {
  $b = random_bytes(16);
  $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
  $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
  $h = bin2hex($b);
  return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20);
}
/* String(x) كما في JS */
function jsTrim_($s) { return preg_replace('/^[\s\p{Z}\x{FEFF}]+|[\s\p{Z}\x{FEFF}]+$/u', '', (string)$s) ?? trim((string)$s); }
function str_($v) {
  if ($v === null) return 'null';
  if ($v === true) return 'true';
  if ($v === false) return 'false';
  if (is_float($v)) return numStr_($v);
  if (is_array($v)) return implode(',', array_map(function ($x) { return $x === null ? '' : str_($x); }, $v));
  return (string)$v;
}
function numStr_($f) {
  if (is_nan($f)) return 'NaN';
  if (is_infinite($f)) return $f > 0 ? 'Infinity' : '-Infinity';
  if ($f == floor($f) && abs($f) < 1e15) return (string)(int)$f;
  $s = rtrim(rtrim(sprintf('%.15F', $f), '0'), '.');
  $r = (string)$f;
  return (float)$r === $f ? $r : $s;
}
/* +x كما في JS (رقم أو NaN) */
function num_($v) {
  if (is_int($v) || is_float($v)) return $v;
  if ($v === null || $v === false) return 0;
  if ($v === true) return 1;
  if (is_array($v)) { if (!$v) return 0; if (count($v) === 1) return num_(reset($v)); return NAN; }
  $s = jsTrim_((string)$v);
  if ($s === '') return 0;
  if (is_numeric($s) && !preg_match('/^[+-]?0x/i', $s)) { $f = (float)$s; return ($f == (int)$f && abs($f) < PHP_INT_MAX && strpbrk($s, '.eE') === false) ? (int)$f : $f; }
  if (preg_match('/^0x[0-9a-f]+$/i', $s)) return hexdec($s);
  if ($s === 'Infinity' || $s === '+Infinity') return INF;
  if ($s === '-Infinity') return -INF;
  return NAN;
}
/* قيمة "صادقة" كما في JS */
function truthy_($v) {
  if (is_string($v)) return $v !== '';
  if (is_float($v)) return $v != 0 && !is_nan($v);
  if (is_array($v) || is_object($v)) return true;
  return (bool)$v;
}
/* parseInt-like +x||0 */
function n0_($v) { $n = num_($v); return (is_float($n) && is_nan($n)) || !$n ? 0 : $n; }
function jsRound_($x) { return floor($x + 0.5); }
function round1_($x) { $r = floor($x * 10 + 0.5) / 10; return $r == floor($r) ? (int)$r : $r; }
function cmpStr_($a, $b) { return strcmp((string)$a, (string)$b); }
function arCollator_() { static $c = null; if ($c === null) $c = class_exists('Collator') ? new Collator('ar') : false; return $c; }
function localeCmp_($a, $b) { $c = arCollator_(); return $c ? $c->compare((string)$a, (string)$b) : strcmp((string)$a, (string)$b); }
function pad2_($n) { return substr('0' . $n, -2); }
/* slice للنصوص بالحروف (UTF-16 تقريباً بالحروف) */
function sl_($s, $a, $b = null) { $s = (string)$s; $len = mb_strlen($s); if ($a < 0) $a = max(0, $len + $a); if ($b === null) $b = $len; elseif ($b < 0) $b = max(0, $len + $b); return $b > $a ? mb_substr($s, $a, $b - $a) : ''; }
function idx_($hay, $needle) { $p = mb_strpos((string)$hay, (string)$needle); return $p === false ? -1 : $p; }
function inArr_($v, $arr) { return in_array($v, $arr, true); }
/* ترتيب مستقر مثل Array.prototype.sort في V8 */
function ssort_(&$arr, $cmp) { V8Sort::sort($arr, $cmp); return $arr; }
function sorted_($arr, $cmp = null) { $arr = array_values($arr); if ($cmp === null) $cmp = function ($a, $b) { return strcmp(str_($a), str_($b)); }; ssort_($arr, $cmp); return $arr; }
function fmtNow_($fmt) { return date($fmt); }
function err_($msg) { throw new Exception($msg); }
/* كائن JSON حتى لو كان فارغاً أو بمفاتيح رقمية */
function obj_($a) { return (object)$a; }
/* Object.keys بترتيب JavaScript: المفاتيح الرقمية الصحيحة تصاعدياً ثم البقية بترتيب الإضافة */
function jsKeys_($m) {
  $ints = []; $rest = [];
  foreach ($m as $k => $v) {
    $s = (string)$k;
    if (preg_match('/^(0|[1-9]\d*)$/', $s) && strlen($s) <= 10 && (float)$s < 4294967295) $ints[] = $s; else $rest[] = $s;
  }
  usort($ints, function ($a, $b) { return (float)$a <=> (float)$b; });
  return array_merge($ints, $rest);
}
function jsObj_($m) { $o = []; foreach (jsKeys_($m) as $k) $o[$k] = $m[$k]; return $o; }
/* أدوات المصفوفات */
function af_($a, $fn) { $o = []; foreach ($a as $k => $v) if ($fn($v, $k)) $o[] = $v; return $o; }
function first_($a, $fn) { foreach ($a as $k => $v) if ($fn($v, $k)) return $v; return null; }
function any_($a, $fn) { foreach ($a as $k => $v) if ($fn($v, $k)) return true; return false; }
function all_($a, $fn) { foreach ($a as $k => $v) if (!$fn($v, $k)) return false; return true; }
function am_($a, $fn) { $o = []; $i = 0; foreach ($a as $v) $o[] = $fn($v, $i++); return $o; }
function cnt_($a, $fn) { $n = 0; foreach ($a as $v) if ($fn($v)) $n++; return $n; }
function sub_($s, $a, $b = null) { return sl_($s, $a, $b); }
function ev_($v) { return $v ?? ''; }
