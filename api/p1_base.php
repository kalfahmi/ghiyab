<?php
/* الثوابت، الإعدادات، التواريخ، الدخول، النطاق، الإحصاء — منقول من Code.gs */

$DEFAULT_SETTINGS = [
  'eduDeputyTitle' => 'وكيل الشؤون التعليمية', 'eduDeputyName' => 'أ. علي السهيمي', 'eduDeputyUser' => 'ud616147827',
  'schoolName' => 'عروة بن الزبير الابتدائية',
  'termStart' => '', 'termEnd' => '', 'termDays' => '30',
  't1Start' => '', 't1End' => '', 't1Days' => '30', 't2Start' => '', 't2End' => '', 't2Days' => '86',
  'orangeDays' => '3', 'redDays' => '5', 'pctLimit' => '10', 'regularDays' => '5',
  'periodsLong' => '7', 'periodsShort' => '6', 'timesLong' => '', 'timesShort' => '', 'lastLong' => '', 'lastShort' => '',
  'deputyTitle' => 'وكيل شؤون الطلاب', 'deputyName' => 'أ. هزاع الشمراني',
  'principalTitle' => 'مدير المدرسة', 'principalName' => 'د. محمد الربعي',
  'sig3Title' => '', 'sig3Name' => '', 'dataStart' => '2026-11-29', 'pastOpen' => '0', 'uiFont' => 'Tajawal', 'uiScale' => '100', 'uiTheme' => 'mint',
];
$ROLE_NAMES = ['admin' => 'مسؤول النظام', 'principal' => 'مدير المدرسة', 'deputy' => 'وكيل', 'staff' => 'إداري', 'counselor' => 'المرشد الطلابي', 'teacher' => 'معلم', 'viewer' => 'إداري (تقارير فقط)', 'late' => 'إداري (رصد التأخر)'];
const LAB_JOB = 'محضر مختبر';
const LAB_BASE = 'teacher'; // صلاحيات محضر المختبر = صلاحيات هذا الدور
function roleName_($x) { global $ROLE_NAMES; return (($x->job ?? '') === LAB_JOB && $x->role === LAB_BASE) ? LAB_JOB : ($ROLE_NAMES[$x->role] ?? ''); }
$GRADE_NAMES = ['', 'الأول', 'الثاني', 'الثالث', 'الرابع', 'الخامس', 'السادس'];
$DAY_NAMES = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس'];
const ACT_TO_DEPUTY = 'تحويل للوكيل', ACT_TO_COUNSELOR = 'تحويل للمرشد الطلابي', ACT_CONTACT = 'تم التواصل مع ولي الأمر';
$DEPUTY_ACTIONS = ['استدعاء ولي الأمر', 'توقيع تعهد بالانتظام', 'خصم درجات المواظبة', 'حرمان من الاختبار'];
$BEHAVIOR_ACTIONS = ['استدعاء ولي الأمر', 'خصم من درجات السلوك', 'نقل لفصل آخر', 'نقل لمدرسة أخرى', 'تعهد ولي الأمر بتغيير السلوك'];
const ACT_MOVE = 'نقل لفصل آخر';
$KIND_NAMES = ['A' => 'مخالفة مواظبة', 'B' => 'مخالفة سلوكية', 'C' => 'ضعف دراسي'];
$COUNSELOR_TREATS = ['جلسة إرشادية', 'معالجة فردية', 'معالجة جماعية', 'دراسة حالة', 'التواصل مع ولي الأمر', 'استدعاء ولي الأمر'];
$ACTION_NAMES = array_merge([ACT_TO_DEPUTY, ACT_TO_COUNSELOR, ACT_CONTACT], $DEPUTY_ACTIONS, $BEHAVIOR_ACTIONS);
$DEPUTY_MULTI = array_merge(
  array_map(function ($a) { return ['name' => $a, 'kind' => 'A']; }, $DEPUTY_ACTIONS),
  array_map(function ($a) { return ['name' => $a, 'kind' => 'B']; }, $BEHAVIOR_ACTIONS),
  [['name' => 'استدعاء ولي الأمر', 'kind' => 'C']]
);
function isDeputyAct_($a) { global $DEPUTY_ACTIONS, $BEHAVIOR_ACTIONS; return in_array($a, $DEPUTY_ACTIONS, true) || in_array($a, $BEHAVIOR_ACTIONS, true); }
function actKind_($a) { global $DEPUTY_ACTIONS, $BEHAVIOR_ACTIONS; return in_array($a, $DEPUTY_ACTIONS, true) ? 'A' : (in_array($a, $BEHAVIOR_ACTIONS, true) ? 'B' : ''); }
function actionsFor_($u) {
  global $DEPUTY_MULTI;
  switch ($u->role) {
    case 'teacher': return ['single' => [ACT_TO_DEPUTY], 'multi' => []];
    case 'staff': return ['single' => [ACT_TO_DEPUTY, ACT_CONTACT], 'multi' => []];
    case 'counselor': return ['single' => [ACT_CONTACT], 'multi' => []];
    case 'deputy': return ['single' => [ACT_TO_COUNSELOR, ACT_CONTACT], 'multi' => $DEPUTY_MULTI];
    case 'admin': return ['single' => [ACT_TO_DEPUTY, ACT_TO_COUNSELOR, ACT_CONTACT], 'multi' => $DEPUTY_MULTI];
    default: return ['single' => [], 'multi' => []];
  }
}

/* التهيئة الأولى */
function setup_() {
  global $DEFAULT_SETTINGS;
  ensureSchema_();
  resetCache_();
  $cur = readSettingsRaw_();
  $rows = [];
  foreach ($DEFAULT_SETTINGS as $k => $v) if (!array_key_exists($k, $cur)) $rows[] = [$k, $v];
  if ($rows) append_('Settings', $rows);
  if (!read_('Users')) {
    foreach ([['admin', 'أ. خالد الزهراني', 'admin'], ['principal', 'د. محمد الربعي', 'principal'], ['deputy', 'أ. هزاع الشمراني', 'deputy']] as $u) {
      $s = newSalt_(); append_('Users', [[$u[0], $u[1], $u[2], '', $s, hash_($s, '123456'), '1']]);
    }
  }
  propSet_('SS_ID', 'mysql');
  return 'تمت التهيئة. الرقم السري المبدئي للحسابات: 123456';
}

/* المتواجدون الآن */
function onlineTouch_($u) {
  try {
    $m = json_decode(kvGet_('ONL') ?: '{}', true) ?: []; $t = (int)floor(microtime(true) * 1000);
    if (isset($m[$u->username]) && $t - $m[$u->username] < 30000) return;
    $m[$u->username] = $t;
    foreach ($m as $k => $v) if ($t - $v > 3600000) unset($m[$k]);
    kvPut_('ONL', json_encode($m), 21600);
  } catch (Throwable $e) {}
}
function online_($u, $p) {
  global $ROLE_NAMES;
  if ($u->role !== 'admin') err_('من صلاحية مسؤول النظام فقط');
  $m = []; $t = (int)floor(microtime(true) * 1000); $names = [];
  try { $m = json_decode(kvGet_('ONL') ?: '{}', true) ?: []; } catch (Throwable $e) {}
  foreach (read_('Users') as $x) $names[$x->username] = $x;
  $list = [];
  foreach ($m as $k => $v) { $k = (string)$k; if ($t - $v <= 300000 && isset($names[$k])) $list[] = ['name' => $names[$k]->name, 'role' => roleName_($names[$k]), 'ago' => (int)floor(($t - $v) / 60000)]; }
  ssort_($list, function ($a, $b) { return $a['ago'] - $b['ago']; });
  return ['list' => $list];
}

/* ---------- الإعدادات والفصول الدراسية ---------- */
function readSettingsRaw_() { $o = []; foreach (read_('Settings') as $r) $o[$r->key] = $r->value; return $o; }
function settings_() {
  global $_cache, $DEFAULT_SETTINGS;
  if (isset($_cache['_settings'])) return $_cache['_settings'];
  $o = []; $raw = readSettingsRaw_();
  foreach ($DEFAULT_SETTINGS as $k => $v) $o[$k] = array_key_exists($k, $raw) ? $raw[$k] : $v;
  if (!truthy_($raw['t1Start'] ?? '') && truthy_($raw['termStart'] ?? '')) { $o['t1Start'] = $raw['termStart']; $o['t1End'] = truthy_($raw['termEnd'] ?? '') ? $raw['termEnd'] : ''; $o['t1Days'] = truthy_($raw['termDays'] ?? '') ? $raw['termDays'] : $o['t1Days']; }
  $cur = termOf_(today_(), $o);
  $o['term'] = $cur['n']; $o['termStart'] = $cur['start']; $o['termEnd'] = $cur['end']; $o['termDays'] = str_($cur['days']);
  $_cache['_settings'] = $o;
  return $o;
}
function terms_($S = null) {
  if ($S === null) $S = settings_();
  return array_map(function ($n) use ($S) {
    return ['n' => $n, 'name' => $n === 1 ? 'الفصل الدراسي الأول' : 'الفصل الدراسي الثاني', 'start' => normDate_($S['t' . $n . 'Start'] ?? ''), 'end' => normDate_($S['t' . $n . 'End'] ?? ''), 'days' => n0_($S['t' . $n . 'Days'] ?? 0)];
  }, [1, 2]);
}
function termOf_($date, $S = null) {
  $ts = terms_($S); $best = null;
  foreach ($ts as $t) if ($t['start'] !== '' && strcmp($t['start'], $date) <= 0 && (!$best || strcmp($t['start'], $best['start']) > 0)) $best = $t;
  if ($best) return $best;
  foreach ($ts as $t) if ($t['start'] !== '') return $t;
  return ['n' => 0, 'name' => '', 'start' => '', 'end' => '', 'days' => n0_(($S ?? [])['termDays'] ?? 0)];
}
function now_() { global $TODAY_OVERRIDE; return $TODAY_OVERRIDE !== null ? $TODAY_OVERRIDE . ' ' . hhmm_() : date('Y-m-d H:i'); }
function today_() { global $TODAY_OVERRIDE; return $TODAY_OVERRIDE ?? date('Y-m-d'); }
function hhmm_() { global $HHMM_OVERRIDE; return $HHMM_OVERRIDE ?? date('H:i'); }
function nowMs_() { return (int)floor(microtime(true) * 1000); }

/* التواريخ كنصوص yyyy-MM-dd */
function pd_($s) { return new DateTime($s . ' 12:00:00', new DateTimeZone('UTC')); }
function fd_($d) { return $d->format('Y-m-d'); }
function addDays_($s, $n) { $d = pd_($s); $d->modify(($n >= 0 ? '+' : '') . $n . ' day'); return fd_($d); }
function wday_($s) { return (int)pd_($s)->format('w'); }
function normDate_($s) {
  $s = jsTrim_((string)($s ?? ''));
  if (!preg_match('/^(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})$/', $s, $m)) return '';
  return $m[1] . '-' . pad2_($m[2]) . '-' . pad2_($m[3]);
}
function periodsOn_($date) {
  $S = settings_(); $w = wday_($date);
  if ($w > 4) return 0;
  return n0_($w <= 1 ? $S['periodsLong'] : $S['periodsShort']);
}
function isHoliday_($date) {
  foreach (read_('Holidays') as $h) {
    $f = normDate_($h->from); $t = normDate_($h->to); if ($t === '') $t = $f;
    if ($f !== '' && strcmp($date, $f) >= 0 && strcmp($date, $t) <= 0) return true;
  }
  return false;
}
const TEST_OPEN_ALL = false; // انتهى الرصد التجريبي
const REC_CLOSE_HOUR = 14;  // يُغلق رصد اليوم (الغياب اليومي، التأخر الصباحي، رصد الحصص) الساعة 2 ظهراً
function recClosed_($u, $date) { return !TEST_OPEN_ALL && empty($GLOBALS['MAD_SYNC']) && $date === today_() && !in_array($u->role, ['admin', 'deputy'], true) && (int)explode(':', hhmm_())[0] >= REC_CLOSE_HOUR; }
function canRec_($date) { return isStudyDay_($date); }
function canRecU_($u, $date) { return canRec_($date); }
function isStudyDay_($date) {
  global $_cache;
  $k = '_sd_' . $date;
  if (isset($_cache[$k])) return $_cache[$k];
  $r = (function () use ($date) {
    if (wday_($date) > 4) return false;
    $ts = array_values(array_filter(terms_(), function ($t) { return $t['start'] !== ''; }));
    if ($ts) { $in = false; foreach ($ts as $t) if (strcmp($date, $t['start']) >= 0 && ($t['end'] === '' || strcmp($date, $t['end']) <= 0)) { $in = true; break; } if (!$in) return false; }
    return !isHoliday_($date);
  })();
  $_cache[$k] = $r;
  return $r;
}
function weekNo_($date) {
  global $_cache;
  $t = termOf_($date);
  if ($t['start'] === '') return 0;
  $k = 'wk_' . $t['start'];
  $m = $_cache[$k] ?? null;
  if (!$m) {
    $m = []; $n = 0; $d = $t['start'];
    while (wday_($d) !== 0) $d = addDays_($d, -1);
    $end = $t['end'] !== '' ? $t['end'] : addDays_($t['start'], 200);
    for ($i = 0; strcmp($d, $end) <= 0 && $i < 60; $i++, $d = addDays_($d, 7)) {
      $has = false; for ($j = 0; $j <= 4; $j++) if (isStudyDay_(addDays_($d, $j))) { $has = true; break; }
      if ($has) $n++;
      $m[$d] = $has ? $n : 0;
    }
    $_cache[$k] = $m;
  }
  $su = $date; while (wday_($su) !== 0) $su = addDays_($su, -1);
  return $m[$su] ?? 0;
}
function clampStart_($d) { $s = settings_()['dataStart']; return truthy_($s) && strcmp($d, $s) < 0 ? $s : $d; }
function studyDays_($from, $to) {
  $out = [];
  if (!truthy_($from) || strcmp($from, $to) > 0) return $out;
  for ($d = $from, $i = 0; strcmp($d, $to) <= 0 && $i < 400; $d = addDays_($d, 1), $i++) if (isStudyDay_($d)) $out[] = $d;
  return $out;
}

/* ---------- الأمان والدخول ---------- */
function newSalt_() { return substr(str_replace('-', '', uuid_()), 0, 16); }
function hashOld_($salt, $pass) { return base64_encode(hash('sha256', $salt . '|' . $pass, true)); }
function hash_($salt, $pass) { return password_hash(hashOld_($salt, $pass), PASSWORD_BCRYPT, ['cost' => 10]); }
function passOk_($x, $pass) {
  $k = hashOld_($x->salt, $pass);
  return strncmp($x->hash, '$2y$', 4) === 0 ? password_verify($k, $x->hash) : hash_equals($x->hash, $k);
}
// ترقية كل الـ hashes القديمة مرة واحدة دون معرفة كلمات المرور
function rehashAll_() {
  withLock_(function () {
    $all = read_('Users');
    foreach ($all as $x) if ($x->hash !== '' && strncmp($x->hash, '$2y$', 4) !== 0) $x->hash = password_hash($x->hash, PASSWORD_BCRYPT, ['cost' => 10]);
    rewrite_('Users', $all);
  });
}
function revoke_($username) {
  db_()->prepare("DELETE FROM g__kv WHERE SUBSTR(k, 1, 2) = 't_' AND v = ?")->execute([$username]);
  rewrite_('MadKeys', af_(read_('MadKeys'), function ($x) use ($username) { return $x->username !== $username; }));
}
function loginNames_() {
  global $ROLE_NAMES;
  $out = [];
  foreach (sortUsers_(read_('Users')) as $u) if ($u->active !== '0') $out[] = ['u' => $u->username, 'name' => $u->name, 'role' => roleName_($u)];
  return $out;
}
const LOGIN_IP_MAX = 60;
/* الجلسة في cookie لا يقرؤها JavaScript؛ المتصفح يرسل 'c' بدل الـ token */
function sessHttps_() { return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'; }
function sessName_() { return sessHttps_() ? '__Secure-ghiyab' : 'ghiyab_s'; }
function sessSet_($token) {
  if (php_sapi_name() === 'cli') return;
  setcookie(sessName_(), $token, ['expires' => $token === '' ? 1 : time() + 30 * 86400, 'path' => rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/') . '/', 'secure' => sessHttps_(), 'httponly' => true, 'samesite' => 'Strict']);
}
function sessGet_() {
  $o = $_SERVER['HTTP_ORIGIN'] ?? ''; $h = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
  if ($o !== '' && strtolower((string)parse_url($o, PHP_URL_HOST)) !== $h) return ''; // طلب من موقع آخر
  $c = $_COOKIE[sessName_()] ?? ''; return is_string($c) ? $c : '';
}
function sessOut_($r) { if (!empty($r['token'])) { sessSet_($r['token']); $r['token'] = 'c'; } return $r; }
function login_($p) {
  // تُحسب المحاولة قبل فحص الرقم السري ثم تُلغى إن كان صحيحاً، حتى لا تتجاوز الطلبات المتزامنة الحد
  $lk = 'lf_' . sl_(str_($p['u'] ?? ''), 0, 40);
  $ik = 'li_' . md5(siIp_()); // حد واسع: أجهزة المدرسة قد تخرج بعنوان واحد
  if (kvInc_($ik, 900) > LOGIN_IP_MAX) { kvDec_($ik); return ['error' => 'محاولات دخول خاطئة كثيرة من هذا الجهاز أو الشبكة. حاول بعد 15 دقيقة']; }
  if (kvInc_($lk, 900) > 5) { kvDec_($lk); kvDec_($ik); return ['error' => 'تم إيقاف الدخول لهذا الحساب مؤقتاً بسبب محاولات خاطئة متكررة. حاول بعد 15 دقيقة']; }
  $u = null;
  foreach (read_('Users') as $x) if ($x->username === ($p['u'] ?? null) && $x->active !== '0') { $u = $x; break; }
  if (!$u || !passOk_($u, str_($p['p'] ?? ''))) return ['error' => 'اسم المستخدم أو الرقم السري غير صحيح'];
  kvDel_($lk); kvDec_($ik);
  $token = uuid_();
  kvPut_('t_' . $token, $u->username, 21600);
  return ['token' => $token];
}
function auth_($token) {
  if (!truthy_($token)) return null;
  $name = kvGet_('t_' . $token);
  if ($name === null) return null;
  kvPut_('t_' . $token, $name, 21600);
  foreach (read_('Users') as $x) if ($x->username === $name && $x->active !== '0') return $x;
  return null;
}
function isMgr_($u) { return $u->role === 'admin' || $u->role === 'principal' || $u->role === 'deputy'; }
function mgr_($u) { if (!isMgr_($u)) err_('هذه الصفحة للمدير والوكيل ومسؤول النظام فقط'); }
// متابعة رصد الحصص: الإداري يطّلع عليها مع المدير والوكيل ومسؤول النظام (طلب المستخدم 2026-12-19)
function canFollow_($u) { return isMgr_($u) || $u->role === 'staff'; }
function pwDone_() { $m = json_decode(propGet_('PW_DONE') ?: '{}', true); return is_array($m) ? $m : []; }
function pwMark_($username, $done) {
  $m = pwDone_();
  if ($done) $m[$username] = 1; else unset($m[$username]);
  propSet_('PW_DONE', json_encode((object)$m, JSON_UNESCAPED_UNICODE));
}
function changePassword_($u, $p) {
  if (!passOk_($u, str_($p['old'] ?? ''))) return ['error' => 'الرقم السري الحالي غير صحيح'];
  if (mb_strlen(str_($p['nw'] ?? '')) < 6) return ['error' => 'الرقم السري الجديد قصير (6 أحرف على الأقل)'];
  if (in_array(str_($p['nw']), ['123456', '1234567', '12345678', '654321', '111111', '000000', '123123'], true)) return ['error' => 'الرقم السري سهل التخمين، اختر غيره'];
  if (str_($p['nw']) === str_($p['old'] ?? '')) return ['error' => 'اختر رقماً سرياً مختلفاً عن الحالي'];
  return withLock_(function () use ($u, $p) {
    $all = read_('Users');
    foreach ($all as &$x) if ($x->username === $u->username) { $x->salt = newSalt_(); $x->hash = hash_($x->salt, str_($p['nw'])); }
    unset($x);
    rewrite_('Users', $all);
    pwMark_($u->username, true);
    revoke_($u->username);
    $token = uuid_(); kvPut_('t_' . $token, $u->username, 21600);
    return ['ok' => true, 'token' => $token];
  });
}

/* ---------- الطلاب والفصول والنطاق ---------- */
function ck_($g, $c) { return str_(num_($g)) . '-' . str_(num_($c)); }
function students_() {
  global $_cache;
  if (isset($_cache['_students'])) return $_cache['_students'];
  $s = [];
  foreach (read_('Students') as $x) if ($x->active !== '0') $s[] = (object)['id' => $x->id, 'name' => $x->name, 'grade' => num_($x->grade), 'cls' => num_($x->cls), 'classKey' => ck_($x->grade, $x->cls), 'phone' => $x->phone];
  ssort_($s, function ($a, $b) { return ($a->grade - $b->grade) ?: (($a->cls - $b->cls) ?: localeCmp_($a->name, $b->name)); });
  $_cache['_students'] = $s;
  return $s;
}
function studentMap_() { global $_cache; if (!isset($_cache['_stuMap'])) { $m = []; foreach (students_() as $s) $m[$s->id] = $s; $_cache['_stuMap'] = $m; } return $_cache['_stuMap']; }
function allClasses_() {
  global $_cache;
  if (isset($_cache['_allcls'])) return $_cache['_allcls'];
  $seen = []; $out = [];
  foreach (students_() as $s) if (!isset($seen[$s->classKey])) { $seen[$s->classKey] = 1; $out[] = $s->classKey; }
  return $_cache['_allcls'] = $out;
}
function parseSpec_($spec) {
  $parts = preg_split('/[,،;\s]+/u', str_($spec ?? ''));
  $out = [];
  foreach ($parts as $x) { $x = jsTrim_(preg_replace('/\//', '-', $x, 1)); if ($x !== '') $out[] = $x; }
  return $out;
}
function scope_($u) {
  global $_cache;
  $ck = '_scope_' . $u->username;
  if (isset($_cache[$ck])) return $_cache[$ck];
  $all = allClasses_();
  if (isMgr_($u)) { $dc = depCls_($u); return $_cache[$ck] = $dc ? array_values(array_filter($all, function ($k) use ($dc) { return !empty($dc[$k]); })) : $all; }
  $set = []; $specs = parseSpec_($u->classes ?? '');
  if ($u->role === 'counselor' && !absentToday_($u->username)) {
    foreach (read_('Users') as $x) if ($x->role === 'counselor' && $x->active !== '0' && $x->username !== $u->username && absentToday_($x->username)) $specs = array_merge($specs, parseSpec_($x->classes));
  }
  foreach ($specs as $s) {
    if (preg_match('/^\d$/', $s)) { foreach ($all as $k) if (explode('-', $k)[0] === $s) $set[$k] = 1; }
    else $set[$s] = 1;
  }
  if ($u->role === 'teacher') {
    foreach (read_('Schedule') as $r) if ($r->teacher === $u->username) $set[$r->classKey] = 1;
    $td = today_();
    foreach (read_('Substitutes') as $r) if ($r->sub === $u->username && $r->date === $td) $set[$r->classKey] = 1;
  }
  return $_cache[$ck] = array_values(array_filter($all, function ($k) use ($set) { return !empty($set[$k]); }));
}
function canSee_($u, $classKey) { return in_array($classKey, scope_($u), true); }
function classInfo_($k) { global $GRADE_NAMES; $a = explode('-', (string)$k); $g = num_($a[0]); return ['key' => $k, 'grade' => $g, 'cls' => num_($a[1] ?? ''), 'label' => $a[0] . '/' . ($a[1] ?? 'undefined'), 'gradeName' => (is_int($g) && isset($GRADE_NAMES[$g]) && $GRADE_NAMES[$g] !== '') ? $GRADE_NAMES[$g] : $a[0]]; }

/* ---------- محرك الإحصاء ---------- */
function stats_($asOf) {
  global $_cache;
  $key = '_stats_' . $asOf;
  if (isset($_cache[$key])) return $_cache[$key];
  $S = settings_(); $T = termOf_($asOf);
  $start = $T['start'] !== '' ? $T['start'] : '2000-01-01';
  $study = []; $act = []; $classDays = [];
  foreach (studyDays_(clampStart_($start), $asOf) as $d) $study[$d] = 1;
  foreach (read_('AdminRounds') as $r) if ($r->date === $asOf) $act[$r->classKey] = 1;
  foreach (read_('Daily') as $r) if ($r->date === $asOf && $r->classKey !== '') $act[$r->classKey] = 1;
  $sk = array_map('strval', array_keys($study));
  foreach (allClasses_() as $k) {
    $m = [];
    foreach ($sk as $d) if ($d !== $asOf || !empty($act[$k])) $m[] = $d;
    sort($m, SORT_STRING);
    $classDays[$k] = $m;
  }
  $abs = []; $late = []; $exc = [];
  foreach (read_('Daily') as $r) {
    if (strcmp($r->date, $start) < 0 || strcmp($r->date, $asOf) > 0) continue;
    if ($r->status === 'A') $abs[$r->studentId][$r->date] = 1;
    elseif ($r->status === 'E') $exc[$r->studentId][$r->date] = 1;
    else $late[$r->studentId][$r->date] = 1;
  }
  $sdays = $sk; if (isStudyDay_($asOf) && !isset($study[$asOf])) $sdays[] = $asOf; sort($sdays, SORT_STRING);
  $out = []; $orange = num_($S['orangeDays']); $red = num_($S['redDays']); $lim = num_($S['pctLimit']);
  foreach (students_() as $s) {
    $days = $classDays[$s->classKey] ?? [];
    $a = $abs[$s->id] ?? []; $l = $late[$s->id] ?? []; $e = $exc[$s->id] ?? [];
    $count = 0; $lateCount = 0; $excCount = 0; $lastAbs = '';
    foreach ($days as $d) { if (isset($a[$d])) { $count++; $lastAbs = $d; } if (isset($l[$d])) $lateCount++; if (isset($e[$d])) $excCount++; }
    $nd = count($days);
    $streak = 0; for ($i = $nd - 1; $i >= 0 && isset($a[$days[$i]]); $i--) $streak++;
    $lateStreak = 0; $j = count($sdays) - 1;
    if ($j >= 0 && $sdays[$j] === $asOf && !isset($l[$asOf])) $j--;
    for (; $j >= 0 && isset($l[$sdays[$j]]); $j--) $lateStreak++;
    $lateFrom = $lateStreak ? $sdays[$j + 1] : '';
    // آخر سلسلة تأخر متتالية بلغت حد التنبيه (تبقى في التنبيهات حتى يُتخذ إجراء، ولو انقطع التأخر بعدها)
    $lrN = 0; $lrF = ''; $lrT = ''; $rn = 0; $rf = '';
    foreach ($sdays as $d) { if (isset($l[$d])) { if (!$rn) $rf = $d; $rn++; if ($rn >= $orange) { $lrN = $rn; $lrF = $rf; $lrT = $d; } } elseif ($d !== $asOf) $rn = 0; }
    $presentRun = 0; for ($i = $nd - 1; $i >= 0 && !isset($a[$days[$i]]); $i--) $presentRun++;
    $base = $T['days'] ?: (n0_($S['termDays']) ?: $nd);
    $pct = $base ? $count / $base * 100 : 0;
    $level = $count >= $red ? 'red' : ($count >= $orange ? 'orange' : ($pct > $lim ? 'pct' : ''));
    $recent = [];
    foreach (array_slice($days, -10) as $d) $recent[] = ['d' => $d, 's' => isset($a[$d]) ? 'A' : (isset($l[$d]) ? 'L' : (isset($e[$d]) ? 'E' : 'P'))];
    $out[$s->id] = [
      'days' => $nd, 'base' => $base, 'absent' => $count, 'late' => $lateCount, 'excused' => $excCount, 'pct' => round1_($pct),
      'streak' => $streak, 'lateStreak' => $lateStreak, 'lateFrom' => $lateFrom, 'lateRunN' => $lrN, 'lateRunFrom' => $lrF, 'lateRunTo' => $lrT, 'presentRun' => $presentRun, 'lastAbs' => $lastAbs, 'level' => $level,
      'recent' => $recent,
    ];
  }
  $_cache[$key] = $out;
  return $out;
}
$LEVEL_RANK = ['' => 0, 'pct' => 1, 'orange' => 2, 'red' => 3];
function syncFollowUps_() {
  global $LEVEL_RANK;
  $st = stats_(today_());
  $fu = read_('FollowUps'); $open = []; $lastClosed = []; $changed = false;
  foreach ($fu as $f) {
    if ($f->status === 'open') $open[$f->studentId] = $f;
    elseif (!isset($lastClosed[$f->studentId]) || strcmp($f->closedOn, $lastClosed[$f->studentId]) > 0) $lastClosed[$f->studentId] = $f->closedOn;
  }
  foreach (students_() as $s) {
    $x = $st[$s->id] ?? null;
    if (!$x || $x['level'] === '') continue;
    $o = $open[$s->id] ?? null;
    if ($o) {
      if ($LEVEL_RANK[$x['level']] > ($LEVEL_RANK[$o->level] ?? 0)) { $o->level = $x['level']; $changed = true; }
    } elseif (!truthy_($lastClosed[$s->id] ?? '') || strcmp($x['lastAbs'], $lastClosed[$s->id]) > 0) {
      $n = (object)['studentId' => $s->id, 'openedOn' => today_(), 'level' => $x['level'], 'status' => 'open', 'closedOn' => '', 'closedBy' => ''];
      $fu[] = $n; $open[$s->id] = $n; $changed = true;
    }
  }
  if ($changed) withLock_(function () use ($fu) { rewrite_('FollowUps', $fu); });
  return $open;
}
function lastActions_() {
  $m = [];
  foreach (read_('Actions') as $a) if (!isset($m[$a->studentId]) || strcmp($a->at, $m[$a->studentId]->at) >= 0) $m[$a->studentId] = $a;
  return $m;
}
function userNames_() { global $_cache; if (isset($_cache['_un'])) return $_cache['_un']; $m = []; foreach (read_('Users') as $u) $m[$u->username] = sn_($u->name); return $_cache['_un'] = $m; }
function sn_($n) {
  $s = jsTrim_(str_($n ?? '')); $pre = '';
  if (preg_match('/^((أ|د)\.\s*)/u', $s, $m)) { $pre = $m[1]; $s = mb_substr($s, mb_strlen($m[1])); }
  $w = array_values(array_filter(preg_split('/\s+/u', $s), function ($x) { return $x !== '' && $x !== 'بن' && $x !== 'ابن' && $x !== 'آل'; }));
  $t = [];
  for ($i = 0; $i < count($w); $i++) {
    $x = $w[$i];
    if (($x === 'عبد' || $x === 'ابو' || $x === 'أبو') && $i + 1 < count($w)) $x .= ($x === 'عبد' ? '' : ' ') . $w[++$i];
    elseif (($x === 'الله' || $x === 'الدين' || $x === 'الرحمن') && $t) { $t[count($t) - 1] .= ' ' . $x; continue; }
    $t[] = $x;
  }
  return $pre . implode(' ', count($t) <= 3 ? $t : [$t[0], $t[1], $t[count($t) - 1]]);
}
