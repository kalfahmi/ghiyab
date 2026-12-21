<?php
/**
 * جسر منصة مدرستي (طلب المستخدم 2026-12-18): المعلم يرصد في مدرستي فقط،
 * وإضافة المتصفح «جسر الغياب» تنسخ الرصد هنا (madPush) أو تملأ مدرستي من رصد التطبيق (madPull).
 * - الإضافة لا تحفظ كلمة مرور: تسجل الدخول مرة واحدة فتأخذ مفتاح ربط طويل (madLogin) يصلح لإجراءات الجسر فقط.
 * - طلاب مدرستي لهم أرقام مختلفة: المطابقة بالاسم داخل الفصل أول مرة ثم تُحفظ في MadStu.
 * - فصل مدرستي (classroomId) يُربط بفصل التطبيق بأكثر فصل تتطابق أسماؤه، ويُحفظ في MadClass.
 * - «متأخر» غير موجود في مدرستي: من رصده المعلم متأخراً في التطبيق وظهر في مدرستي حاضراً يبقى متأخراً.
 */

const MAD_ACTIONS = ['madPing', 'madPush', 'madPull', 'madUnlink', 'madLog', 'madRoster', 'madLink', 'madStudents', 'madWait'];

/* ---------- مفتاح الربط ---------- */
function madKeyHash_($key) { return hash('sha256', 'mad|' . $key); }
function madLogin_($p) {
  $r = login_($p);
  if (isset($r['error'])) return $r;
  kvDel_('t_' . $r['token']);
  $u = first_(read_('Users'), function ($x) use ($p) { return $x->username === ($p['u'] ?? null) && $x->active !== '0'; });
  if (!$u) return ['error' => 'اسم المستخدم أو الرقم السري غير صحيح'];
  if (empty(pwDone_()[$u->username])) return ['error' => 'ادخل التطبيق أولاً وغيّر الرقم السري، ثم اربط الإضافة'];
  $key = 'gk_' . bin2hex(random_bytes(24));
  withLock_(function () use ($u, $key, $p) {
    append_('MadKeys', [toRow_('MadKeys', (object)['username' => $u->username, 'hash' => madKeyHash_($key), 'at' => now_(), 'ua' => sl_(str_($p['dev'] ?? ''), 0, 80), 'last' => ''])]);
  });
  return ['key' => $key, 'name' => $u->name, 'role' => $u->role];
}
function madAuth_($key) {
  if (!is_string($key) || strpos($key, 'gk_') !== 0) return null;
  $h = madKeyHash_($key);
  $k = first_(read_('MadKeys'), function ($x) use ($h) { return hash_equals($x->hash, $h); });
  if (!$k) return null;
  return first_(read_('Users'), function ($x) use ($k) { return $x->username === $k->username && $x->active !== '0'; });
}
function madUnlink_($u, $p) {
  return withLock_(function () use ($u) {
    rewrite_('MadKeys', af_(read_('MadKeys'), function ($x) use ($u) { return $x->username !== $u->username; }));
    return ['ok' => true];
  });
}
function madPing_($u, $p) { return ['ok' => true, 'name' => $u->name, 'role' => $u->role, 'today' => today_()]; }

/* ---------- مطابقة الأسماء ---------- */
function madNorm_($s) {
  $s = normName_($s);
  $s = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', $s);                // تشكيل وتطويل
  $s = preg_replace('/(^|\s)(بن|ابن|بنت)(?=\s)/u', ' ', ' ' . $s . ' ');     // «بن» في وسط الاسم
  $s = preg_replace('/(^|\s)عبد\s+/u', '$1عبد', $s);                         // عبد الله = عبدالله
  $s = preg_replace('/(^|\s)(ابو|أبو)\s+/u', '$1ابو', $s);
  return jsTrim_(preg_replace('/\s+/u', ' ', $s));
}
function madToks_($s) { $t = madNorm_($s); return $t === '' ? [] : explode(' ', $t); }
/* درجة تشابه: الاسم الأول شرط، ثم نسبة الكلمات المشتركة */
function madScore_($a, $b) {
  $x = madToks_($a); $y = madToks_($b);
  if (!$x || !$y) return 0;
  if (implode(' ', $x) === implode(' ', $y)) return 1;
  if ($x[0] !== $y[0]) return 0;
  $c = 0; $yy = $y;
  foreach ($x as $w) { $i = array_search($w, $yy, true); if ($i !== false) { $c++; unset($yy[$i]); } }
  $sc = $c / max(count($x), count($y));
  if (end($x) === end($y)) $sc += 0.15;
  return min($sc, 0.99);
}
/* يطابق صفوف مدرستي [{mid,name}] مع طلاب فصل: mid => studentId */
function madMatch_($rows, $k, $stuMap) {
  $studs = af_(students_(), function ($s) use ($k) { return $s->classKey === $k; });
  $byId = []; foreach ($studs as $s) $byId[$s->id] = $s;
  $out = []; $used = []; $left = [];
  foreach ($rows as $r) {
    $mid = str_($r['mid'] ?? '');
    $sid = $stuMap[$mid] ?? null;
    if ($sid !== null && isset($byId[$sid]) && !isset($used[$sid])) { $out[$mid] = $sid; $used[$sid] = 1; }
    else $left[] = $r;
  }
  foreach ($left as $r) {
    $best = null; $bs = 0;
    foreach ($studs as $s) {
      if (isset($used[$s->id])) continue;
      $sc = madScore_($r['name'] ?? '', $s->name);
      if ($sc > $bs) { $bs = $sc; $best = $s; }
    }
    if ($best && $bs >= 0.6) { $out[str_($r['mid'] ?? '')] = $best->id; $used[$best->id] = 1; }
  }
  return $out;
}
/* فصل مدرستي => فصل التطبيق */
function madClass_($u, $p, $rows, $date, $per) {
  $cid = str_($p['classroomId'] ?? '');
  $scope = scope_($u);
  $stuMap = []; foreach (read_('MadStu') as $x) $stuMap[$x->mid] = $x->studentId;
  $known = $cid !== '' ? first_(read_('MadClass'), function ($x) use ($cid) { return $x->classroomId === $cid; }) : null;
  $cands = $known && in_array($known->classKey, $scope, true) ? [$known->classKey] : $scope;
  $best = null; $bn = 0; $bm = [];
  foreach ($cands as $k) {
    $m = madMatch_($rows, $k, $stuMap);
    if (count($m) > $bn) { $bn = count($m); $best = $k; $bm = $m; }
  }
  $need = max(1, (int)ceil(count($rows) * 0.6));
  if (!$best || $bn < $need) err_('لم أتعرف على هذا الفصل في تطبيق الغياب (' . str_($p['className'] ?? '') . ') – تأكد أن الفصل ضمن فصولك');
  return [$best, $bm, !$known && $cid !== ''];
}
function madRemember_($cid, $k, $bm, $newClass) {
  $old = []; foreach (read_('MadStu') as $x) $old[$x->mid] = $x->studentId;
  $add = []; $t = now_();
  foreach ($bm as $mid => $sid) if ($mid !== '' && ($old[$mid] ?? null) !== $sid) $add[$mid] = $sid;
  if ($add) {
    $rows = af_(read_('MadStu'), function ($x) use ($add) { return !isset($add[$x->mid]); });
    foreach ($add as $mid => $sid) $rows[] = (object)['mid' => (string)$mid, 'studentId' => $sid, 'at' => $t];
    rewrite_('MadStu', $rows);
  }
  if ($newClass) append_('MadClass', [toRow_('MadClass', (object)['classroomId' => $cid, 'classKey' => $k, 'at' => $t])]);
}
function madDate_($p) {
  $d = normDate_($p['date'] ?? '');
  if ($d === '') err_('تاريخ الحصة غير مقروء');
  return $d;
}
function madPer_($p) {
  $per = n0_($p['period'] ?? 0);
  if ($per < 1 || $per > 8) err_('رقم الحصة غير مقروء');
  return str_($per);
}

/* حالة الطالب من نص صفحة العرض في مدرستي (تُرسله الأداة من 0.5.2). يُقرأ هنا أيضاً حتى يُصلح أي تغيّر في نص مدرستي من الخادم.
 * خطأ 2026-12-20: الأداة كانت تبحث عن «غائب» فقط فوصل كل الطلاب «حاضر» ولم تعمل قاعدة الحصص الأربع. */
function madSt_($t) {
  $t = preg_replace('/[\x{064B}-\x{0652}\x{0640}]/u', '', str_($t));
  if (preg_match('/تأخر|متاخر|متأخر/u', $t)) return 'L';
  if (preg_match('/غائب|غياب|غايب|absent/iu', $t)) return (preg_match('/بعذر|مستأذن|excused/iu', $t) && !preg_match('/بدون|بلا عذر/u', $t)) ? 'AE' : 'A';
  return 'P';
}
/* نصوص الحالة التي وصلت من مدرستي (للتشخيص): حتى 40 نصاً مختلفاً */
function madTxSeen_($rows) {
  $seen = json_decode(str_(propGet_('MAD_TX') ?: '[]'), true) ?: []; $n0 = count($seen);
  foreach ($rows as $r) { $t = sl_(trim(str_($r['tx'] ?? '')), 0, 80); if ($t !== '' && count($seen) < 40 && !in_array($t, $seen, true)) $seen[] = $t; }
  if (count($seen) !== $n0) propSet_('MAD_TX', json_encode($seen, JSON_UNESCAPED_UNICODE));
}

/* ---------- مدرستي => التطبيق ---------- */
function madPush_($u, $p) {
  $date = madDate_($p); $per = madPer_($p);
  $rows = array_values(array_filter(is_array($p['rows'] ?? null) ? $p['rows'] : [], function ($r) { return is_array($r) && truthy_($r['name'] ?? ''); }));
  if (!$rows) err_('لا توجد أسماء طلاب في الرصد');
  /* يوم سابق (طلب المستخدم 2026-12-19): بزر «نقل يوم سابق» من حساب مدير النظام فقط، خلال 30 يوماً،
   * ويُكمّل الحصص التي لم تُرصد في التطبيق فقط؛ ما رُصد في التطبيق لا يُمس. */
  $past = $date !== today_();
  if ($past) {
    if (!truthy_($p['past'] ?? '')) return ['ok' => true, 'skipped' => 'رصد يوم سابق – لم يُنسخ (التطبيق يستقبل رصد اليوم فقط)'];
    if ($u->role !== 'admin') err_('نقل الأيام السابقة متاح لحساب مسؤول النظام فقط');
    if (strcmp($date, today_()) > 0 || strcmp($date, addDays_(today_(), -30)) < 0) err_('يمكن نقل آخر 30 يوماً فقط');
  }
  try { madTxSeen_($rows); } catch (Throwable $e) { }
  list($k, $bm, $newClass) = madClass_($u, $p, $rows, $date, $per);
  $cur = []; foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === $per) $cur[$r->studentId] = $r->status;
  $had = any_(read_('PeriodRounds'), function ($r) use ($date, $k, $per) { return $r->date === $date && $r->classKey === $k && $r->period === $per; });
  /* الغائب يومياً (رصده الإداري) لا يغيّره رصد مدرستي: يبقى غائباً في الحصة كقفل المعلم، ولا يتحول إلى «متأخر».
   * (خطأ 2026-12-19: نقل يوم سابق حوّل غياب الإداري إلى تأخر لأن الطلاب ظهروا «حاضر» في مدرستي) */
  $dA = []; foreach (read_('Daily') as $r) if ($r->date === $date && $r->classKey === $k && $r->status === 'A') $dA[$r->studentId] = 1;
  $absent = []; $late = []; $exc = []; $unmatched = []; $raw = [];
  foreach ($rows as $r) {
    $mid = str_($r['mid'] ?? ''); $sid = $bm[$mid] ?? null;
    if ($sid === null) { $unmatched[] = str_($r['name']); continue; }
    $st = truthy_($r['tx'] ?? '') ? madSt_($r['tx']) : str_($r['st'] ?? 'P');
    $raw[$sid] = $st;   // حالة مدرستي كما هي قبل أي دمج مع غياب الإداري (لصفحة المقارنة)
    if (isset($dA[$sid]) && ($cur[$sid] ?? '') !== 'E') $st = 'A';
    if ($st === 'A' || $st === 'AE') { if (($cur[$sid] ?? '') === 'E') $exc[] = $sid; else $absent[] = $sid; }
    elseif ($st === 'L' || ($cur[$sid] ?? '') === 'L') $late[] = $sid;   // التأخر يُحفظ في التطبيق فقط
    elseif (($cur[$sid] ?? '') === 'E') $exc[] = $sid;
  }
  /* الغائب يومياً الذي لم يُطابَق اسمه مع مدرستي يبقى غائباً أيضاً (لا يتحول إلى «متأخر») */
  $inA = array_flip($absent); $inE = array_flip($exc);
  foreach ($dA as $sid => $_) if (!isset($inA[$sid]) && !isset($inE[$sid])) { if (($cur[$sid] ?? '') === 'E') $exc[] = $sid; else $absent[] = $sid; }
  $next = []; foreach ($absent as $id) $next[$id] = 'A'; foreach ($late as $id) $next[$id] = 'L'; foreach ($exc as $id) $next[$id] = 'E';
  $same = $had && count($next) === count($cur) && !array_diff_assoc($next, $cur);
  $label = classInfo_($k)['label'];
  withLock_(function () use ($p, $k, $bm, $newClass) { madRemember_(str_($p['classroomId'] ?? ''), $k, $bm, $newClass); });
  try { madRawSave_($date, $k, $per, $raw, count($unmatched), str_($p['teacherName'] ?? '')); } catch (Throwable $e) { }
  if ($past && $had) return ['ok' => true, 'skipped' => 'مرصودة في التطبيق – لم تُغيَّر', 'classKey' => $k, 'label' => $label];
  /* ما تغيّر لكل طالب (قبل => بعد) لسجل المتابعة */
  $nm = []; foreach ($rows as $r) { $sid = $bm[str_($r['mid'] ?? '')] ?? null; if ($sid !== null) $nm[$sid] = str_($r['name']); }
  $diff = [];
  foreach ($nm as $sid => $n) { $a = $had ? ($cur[$sid] ?? 'P') : '-'; $b = $next[$sid] ?? 'P'; if ($a !== $b && !($a === '-' && $b === 'P')) $diff[] = [$n, $a, $b]; }
  if ($same) return ['ok' => true, 'changed' => false, 'classKey' => $k, 'label' => $label, 'absent' => count($absent), 'unmatched' => $unmatched];
  $args = ['classKey' => $k, 'period' => $per, 'absent' => $absent, 'late' => $late, 'excused' => $exc];
  if ($past) $args['date'] = $date;
  /* المزامنة من حساب قيادي: يُنسب الرصد لمعلم الحصة إن عُرف اسمه، وإلا للقيادي */
  $who = $u;
  if (!$past && isMgr_($u) && truthy_($p['teacherName'] ?? '')) {
    $tn = madNorm_($p['teacherName']); $best = null; $bs = 0; $wd = wday_($date) + 1;
    $sch = []; foreach (read_('Schedule') as $r) if (num_($r->day) === $wd && $r->period === $per && $r->classKey === $k) $sch[$r->teacher] = 1;
    foreach (read_('Users') as $x) if ($x->active !== '0' && $x->role === 'teacher') {
      $sc = max(madScore_($tn, $x->name), madScore_($tn, $x->fullName ?? ''));
      if ($sc > 0 && isset($sch[$x->username])) $sc += 0.3;   // معلم الحصة في الجدول أولى عند تشابه الأسماء
      if ($sc > $bs) { $bs = $sc; $best = $x; }
    }
    if ($best && $bs >= 0.6) $who = $best;
  }
  /* النقل من مدرستي لا يخضع لإغلاق الرصد الساعة 2 (الرصد تم في مدرستي في وقته) */
  global $NO_LATE_AUTO, $MAD_SYNC; $NO_LATE_AUTO = $past; $MAD_SYNC = true;   // اليوم السابق لا يُطلق سلّم التأخر بأثر رجعي
  try { $res = savePeriod_($who, $args); }
  catch (Exception $e) { if ($who === $u) { $NO_LATE_AUTO = false; $MAD_SYNC = false; throw $e; } $who = $u; try { $res = savePeriod_($u, $args); } finally { $MAD_SYNC = false; } }
  $NO_LATE_AUTO = false; $MAD_SYNC = false;
  $tn0 = str_($p['teacherName'] ?? '');
  withLock_(function () use ($date, $per, $k, $tn0, $who, $u, $past, $absent, $late, $diff) {
    append_('MadLog', [toRow_('MadLog', (object)['at' => now_(), 'date' => $date, 'period' => $per, 'classKey' => $k, 'teacher' => $tn0, 'by' => $who->username, 'via' => $u->username, 'src' => $past ? 'past' : 'sync', 'nA' => count($absent), 'nL' => count($late), 'diff' => json_encode($diff, JSON_UNESCAPED_UNICODE)])]);
  });
  return ['ok' => true, 'changed' => true, 'diff' => $diff, 'classKey' => $k, 'label' => $label, 'absent' => count($absent), 'late' => count($late), 'unmatched' => $unmatched, 'by' => $who->name, 'res' => $res];
}

/* مطابقة أسماء الطلاب (طلب المستخدم 2026-12-19): أسماء فصل من مدرستي => من لم يُطابَق ومرشحوه،
 * وطلاب التطبيق في الفصل الذين لا يقابلهم اسم في مدرستي. تُحفظ المطابقات الناجحة. */
function madRoster_($u, $p) {
  mgr_($u);
  $rows = []; foreach ((is_array($p['names'] ?? null) ? $p['names'] : []) as $n) { $n = trim(str_($n)); if ($n !== '') $rows[] = ['mid' => 'n:' . $n, 'name' => $n]; }
  if (!$rows) err_('لا توجد أسماء');
  list($k, $bm, $newClass) = madClass_($u, $p, $rows, today_(), '1');
  withLock_(function () use ($p, $k, $bm, $newClass) { madRemember_(str_($p['classroomId'] ?? ''), $k, $bm, $newClass); });
  $studs = af_(students_(), function ($s) use ($k) { return $s->classKey === $k; });
  $used = array_flip(array_values($bm));
  $free = af_($studs, function ($s) use ($used) { return !isset($used[$s->id]); });
  $un = [];
  foreach ($rows as $r) if (!isset($bm[$r['mid']])) {
    $c = array_map(function ($s) use ($r) { return ['id' => $s->id, 'name' => $s->name, 'sc' => round(madScore_($r['name'], $s->name) + 0.01 * similar_text(madNorm_($r['name']), madNorm_($s->name)) / 10, 3)]; }, $free);
    usort($c, function ($a, $b) { return $b['sc'] <=> $a['sc']; });
    $un[] = ['name' => $r['name'], 'cands' => array_slice($c, 0, 6)];
  }
  return ['ok' => true, 'classKey' => $k, 'label' => classInfo_($k)['label'], 'total' => count($rows), 'matched' => count($bm), 'unmatched' => $un,
    'extra' => array_values(array_map(function ($s) { return ['id' => $s->id, 'name' => $s->name]; }, $free))];
}
function madLink_($u, $p) {
  mgr_($u);
  $n = trim(str_($p['name'] ?? '')); $sid = str_($p['studentId'] ?? '');
  if ($n === '' || $sid === '') err_('بيانات ناقصة');
  $s = first_(students_(), function ($x) use ($sid) { return $x->id === $sid; });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود');
  withLock_(function () use ($n, $sid) {
    $mid = 'n:' . $n;
    $rows = af_(read_('MadStu'), function ($x) use ($mid, $sid) { return $x->mid !== $mid && !($x->studentId === $sid && strpos($x->mid, 'n:') === 0); });
    $rows[] = (object)['mid' => $mid, 'studentId' => $sid, 'at' => now_()];
    rewrite_('MadStu', $rows);
  });
  return ['ok' => true, 'name' => $s->name];
}

/* سحب الطلاب من مدرستي (طلب المستخدم 2026-12-19): أسماء وفصول طلاب المدرسة من «إدارة الطلاب» في حساب المدير.
 * مدرستي لا تعرض رقم الهوية ولا الجوال، فلا يُضاف طالب جديد من هنا (رقم الهوية مفتاح الطالب في التطبيق):
 * يُعرض الجدد للإضافة من ملف نور، ويُعتمد فقط تغيير الفصل وإيقاف من لم يعد في المدرسة، بما يختاره المسؤول. */
function madGrade_($c) {
  $c = trim(preg_replace('/\s+/u', ' ', str_($c)));
  if (!preg_match('/^(\S+?)\s*(\d+)$/u', $c, $m)) return null;
  $w = madNorm_($m[1]); $G = ['اول' => 1, 'الاول' => 1, 'ثاني' => 2, 'الثاني' => 2, 'ثالث' => 3, 'الثالث' => 3, 'رابع' => 4, 'الرابع' => 4, 'خامس' => 5, 'الخامس' => 5, 'سادس' => 6, 'السادس' => 6];
  return isset($G[$w]) ? [$G[$w], (int)$m[2]] : null;
}
function madStuPlan_($list) {
  $app = af_(read_('Students'), function ($x) { return $x->active !== '0'; });
  $norm = []; foreach ($app as $a) $norm[$a->id] = implode(' ', madToks_($a->name));
  $used = []; $res = ['same' => 0, 'moved' => [], 'new' => [], 'gone' => [], 'fuzzy' => [], 'bad' => [], 'map' => []];
  $todo = [];
  foreach ($list as $m) {
    $g = madGrade_($m['cls'] ?? ''); $n = trim(str_($m['name'] ?? ''));
    if ($n === '') continue;
    if (!$g) { $res['bad'][] = ['name' => $n, 'cls' => str_($m['cls'] ?? '')]; continue; }
    $todo[] = ['name' => $n, 'g' => $g[0], 'c' => $g[1], 'mid' => preg_replace('/\D/', '', str_($m['mid'] ?? '')), 'nn' => implode(' ', madToks_($n))];
  }
  // 1) تطابق تام للاسم، 2) أقرب اسم (0.75+) مع تفضيل نفس الفصل
  /* 0) الربط المحفوظ أولاً (من «مطابقة أسماء الطلاب» أو سحب سابق): اسم مدرستي أو رقمها الداخلي => طالب التطبيق */
  $ids = []; foreach ($app as $a) $ids[$a->id] = 1;
  $ms = []; foreach (read_('MadStu') as $x) $ms[$x->mid] = $x->studentId;
  foreach ($todo as $i => $m) {
    $sid = $ms['n:' . $m['name']] ?? ($m['mid'] !== '' ? ($ms[$m['mid']] ?? null) : null);
    if ($sid !== null && isset($ids[$sid]) && !isset($used[$sid])) { $todo[$i]['sid'] = $sid; $todo[$i]['sc'] = 1; $used[$sid] = 1; }
  }
  $byN = []; $byF = []; foreach ($app as $a) { $byN[$norm[$a->id]][] = $a; $byF[explode(' ', $norm[$a->id])[0]][] = $a; }
  foreach ([1, 2] as $pass) foreach ($todo as $i => $m) {
    if (isset($todo[$i]['sid'])) continue;
    $best = null; $bs = 0;
    $pool = $pass === 1 ? ($byN[$m['nn']] ?? []) : ($byF[explode(' ', $m['nn'])[0]] ?? []);
    foreach ($pool as $a) {
      if (isset($used[$a->id])) continue;
      $sc = $pass === 1 ? ($norm[$a->id] === $m['nn'] ? 1 : 0) : madScore_($m['name'], $a->name);
      if ($sc <= 0) continue;
      if (num_($a->grade) === $m['g'] && num_($a->cls) === $m['c']) $sc += 0.05;
      if ($sc > $bs) { $bs = $sc; $best = $a; }
    }
    if ($best && $bs >= ($pass === 1 ? 1 : 0.75)) { $todo[$i]['sid'] = $best->id; $todo[$i]['sc'] = $bs; $used[$best->id] = 1; }
  }
  $byId = []; foreach ($app as $a) $byId[$a->id] = $a;
  foreach ($todo as $m) {
    if (!isset($m['sid'])) { $res['new'][] = ['name' => $m['name'], 'label' => $m['g'] . '/' . $m['c']]; continue; }
    $a = $byId[$m['sid']];
    $res['map'][] = [$m['name'], $m['mid'], $a->id];
    if ($m['nn'] !== $norm[$a->id]) $res['fuzzy'][] = ['mname' => $m['name'], 'name' => $a->name, 'label' => $a->grade . '/' . $a->cls];
    if (num_($a->grade) !== $m['g'] || num_($a->cls) !== $m['c']) $res['moved'][] = ['id' => $a->id, 'name' => $a->name, 'from' => $a->grade . '/' . $a->cls, 'to' => $m['g'] . '/' . $m['c'], 'g' => $m['g'], 'c' => $m['c']];
    else $res['same']++;
  }
  foreach ($app as $a) if (!isset($used[$a->id])) $res['gone'][] = ['id' => $a->id, 'name' => $a->name, 'label' => $a->grade . '/' . $a->cls];
  return $res;
}
function madStudents_($u, $p) {
  if ($u->role !== 'admin') err_('سحب الطلاب لحساب مسؤول النظام فقط');
  $list = is_array($p['students'] ?? null) ? $p['students'] : [];
  if (count($list) < 20) err_('لم تُقرأ قائمة طلاب كافية من مدرستي');
  return withLock_(function () use ($list, $p) {
    $plan = madStuPlan_($list);
    // حفظ ربط أسماء مدرستي (ورقم الطالب الداخلي) بطلاب التطبيق لتعرفهم المزامنة
    $ms = read_('MadStu'); $have = []; foreach ($ms as $x) $have[$x->mid] = $x;
    $t = now_(); $chg = false;
    foreach ($plan['map'] as [$n, $mid, $sid]) foreach (array_filter(['n:' . $n, $mid !== '' ? $mid : null]) as $k) {
      if (isset($have[$k])) { if ($have[$k]->studentId !== $sid) { $have[$k]->studentId = $sid; $chg = true; } }
      else { $o = (object)['mid' => $k, 'studentId' => $sid, 'at' => $t]; $ms[] = $o; $have[$k] = $o; $chg = true; }
    }
    if ($chg) rewrite_('MadStu', $ms);
    $moved = 0; $off = 0;
    if (truthy_($p['apply'] ?? '')) {
      $mv = array_flip(array_map('strval', is_array($p['moves'] ?? null) ? $p['moves'] : []));
      $of = array_flip(array_map('strval', is_array($p['off'] ?? null) ? $p['off'] : []));
      $plM = []; foreach ($plan['moved'] as $x) if (isset($mv[$x['id']])) $plM[$x['id']] = $x;
      $plO = []; foreach ($plan['gone'] as $x) if (isset($of[$x['id']])) $plO[$x['id']] = 1;
      if ($plM || $plO) {
        $all = read_('Students');
        foreach ($all as $s) {
          if (isset($plM[$s->id])) { $s->grade = (string)$plM[$s->id]['g']; $s->cls = (string)$plM[$s->id]['c']; $moved++; }
          if (isset($plO[$s->id])) { $s->active = '0'; $off++; }
        }
        rewrite_('Students', $all);
        $plan = madStuPlan_($list);
      }
    }
    unset($plan['map']);
    return ['ok' => true, 'total' => count($list), 'appliedMoves' => $moved, 'appliedOff' => $off] + $plan;
  });
}

/* إصلاح (طلب المستخدم 2026-12-19): يعيد الغياب اليومي الذي حوّله «نقل يوم سابق» إلى تأخر،
 * ويجعل الطالب غائباً في الحصص التي نُقلت ذلك اليوم. لمسؤول النظام فقط. */
function madRepair_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  $date = normDate_($p['date'] ?? ''); if ($date === '') err_('التاريخ مطلوب');
  $logs = af_(read_('MadLog'), function ($r) use ($date) { return $r->date === $date && $r->src === 'past'; });
  if (!$logs) return ['ok' => true, 'restored' => 0, 'note' => 'لا يوجد نقل يوم سابق لهذا التاريخ'];
  $ats = array_map(function ($r) { return strtotime($r->at); }, $logs);
  $lo = min($ats) - 180; $hi = max($ats) + 180;
  $via = []; $pers = [];
  foreach ($logs as $r) { $via[$r->via] = 1; $via[$r->by] = 1; $pers[$r->classKey][$r->period] = 1; }
  return withLock_(function () use ($date, $lo, $hi, $via, $pers) {
    $daily = read_('Daily'); $back = [];
    foreach ($daily as $r) {
      if ($r->date !== $date || $r->status !== 'L' || strpos(str_($r->prev ?: ''), 'A:') !== 0 || !isset($via[$r->by])) continue;
      $t = strtotime($r->at); if ($t === false || $t < $lo || $t > $hi) continue;
      $r->by = substr($r->prev, 2); $r->prev = ''; $r->status = 'A'; $back[$r->studentId] = $r->classKey;
    }
    if (!$back) return ['ok' => true, 'restored' => 0];
    rewrite_('Daily', $daily);
    $rows = read_('Periods'); $t = now_();
    $rows = af_($rows, function ($r) use ($date, $back, $pers) { return !($r->date === $date && isset($back[$r->studentId]) && isset($pers[$back[$r->studentId]][$r->period])); });
    foreach ($back as $sid => $k) foreach (jsKeys_($pers[$k] ?? []) as $per) $rows[] = (object)['date' => $date, 'classKey' => $k, 'period' => (string)$per, 'studentId' => $sid, 'status' => 'A', 'by' => 'madRepair', 'at' => $t];
    rewrite_('Periods', $rows);
    return ['ok' => true, 'restored' => count($back)];
  });
}

/* سجل ما نقلته المزامنة ليوم معيّن (للمتابعة) */
function madLog_($u, $p) {
  mgr_($u);
  $date = truthy_($p['date'] ?? '') ? normDate_($p['date']) : today_();
  $names = []; foreach (read_('Users') as $x) $names[$x->username] = $x->name;
  $out = [];
  foreach (read_('MadLog') as $r) if ($r->date === $date && canSee_($u, $r->classKey)) {
    $d = json_decode($r->diff ?: '[]', true);
    $out[] = ['at' => $r->at, 'period' => $r->period, 'label' => classInfo_($r->classKey)['label'], 'teacher' => $r->teacher, 'by' => $names[$r->by] ?? $r->by, 'src' => $r->src, 'nA' => n0_($r->nA), 'nL' => n0_($r->nL), 'diff' => is_array($d) ? $d : []];
  }
  usort($out, function ($a, $b) { return strcmp($b['at'], $a['at']); });
  return ['ok' => true, 'date' => $date, 'rows' => array_slice($out, 0, 300)];
}

/* ---------- التطبيق => مدرستي (تعبئة، والمعلم يضغط حفظ بنفسه) ---------- */
function madPull_($u, $p) {
  $date = madDate_($p); $per = madPer_($p);
  $rows = array_values(array_filter(is_array($p['rows'] ?? null) ? $p['rows'] : [], function ($r) { return is_array($r) && truthy_($r['name'] ?? ''); }));
  if (!$rows) err_('لا توجد أسماء طلاب في الصفحة');
  list($k, $bm, $newClass) = madClass_($u, $p, $rows, $date, $per);
  withLock_(function () use ($p, $k, $bm, $newClass) { madRemember_(str_($p['classroomId'] ?? ''), $k, $bm, $newClass); });
  $recorded = any_(read_('PeriodRounds'), function ($r) use ($date, $k, $per) { return $r->date === $date && $r->classKey === $k && $r->period === $per; });
  $st = [];
  if ($recorded) { foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === $per) $st[$r->studentId] = $r->status; }
  else { foreach (read_('Daily') as $r) if ($r->date === $date && $r->classKey === $k && $r->status === 'A') $st[$r->studentId] = 'A'; }
  $out = []; $unmatched = [];
  foreach ($rows as $r) {
    $mid = str_($r['mid'] ?? ''); $sid = $bm[$mid] ?? null;
    if ($sid === null) { $unmatched[] = str_($r['name']); continue; }
    $out[] = ['mid' => $mid, 'st' => $st[$sid] ?? 'P'];
  }
  return ['ok' => true, 'recorded' => $recorded, 'source' => $recorded ? 'period' : 'daily', 'classKey' => $k, 'label' => classInfo_($k)['label'], 'rows' => $out, 'unmatched' => $unmatched];
}

/* ---------- حصص الانتظار: ما سُجّل في التطبيق لمعلم غائب، لتعبئته في معالج «اختيار المعلم البديل» بمدرستي ----------
 * p: date (اليوم افتراضياً)، teacher (اسم المعلم الغائب كما في مدرستي، اختياري). قراءة فقط. */
function madWait_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_();
  $w = wday_($date);
  $names = userNames_();
  $cids = []; foreach (read_('MadClass') as $r) $cids[$r->classKey][] = $r->classroomId;
  $by = [];
  foreach (read_('Substitutes') as $r) if ($r->date === $date && truthy_($r->teacher)) $by[$r->teacher][str_($r->period) . '|' . $r->classKey] = $r->sub;
  foreach (read_('TeacherAbsence') as $r) if ($r->date === $date && ($r->status ?? '') === 'A' && truthy_($r->teacher) && !isset($by[$r->teacher])) $by[$r->teacher] = [];
  $out = [];
  foreach ($by as $t => $subs) {
    $rows = [];
    if ($w <= 4) foreach (read_('Schedule') as $s) if ($s->teacher === $t && num_($s->day) === $w + 1) $rows[str_($s->period) . '|' . $s->classKey] = 1;
    foreach ($subs as $k => $_) $rows[$k] = 1;
    $list = [];
    foreach (array_keys($rows) as $k) {
      [$per, $ck] = explode('|', $k, 2); $sb = $subs[$k] ?? '';
      $list[] = ['period' => num_($per), 'classKey' => $ck, 'label' => classInfo_($ck)['label'], 'sub' => $sb, 'subName' => $sb !== '' ? ($names[$sb] ?? $sb) : '', 'cids' => $cids[$ck] ?? []];
    }
    usort($list, function ($a, $b) { return $a['period'] - $b['period']; });
    $out[] = ['teacher' => $t, 'name' => $names[$t] ?? $t, 'rows' => $list, 'score' => truthy_($p['teacher'] ?? '') ? madScore_($p['teacher'], $names[$t] ?? $t) : 0];
  }
  usort($out, function ($a, $b) { return ($b['score'] <=> $a['score']) ?: localeCmp_($a['name'], $b['name']); });
  return ['date' => $date, 'list' => $out];
}

/* ---------- مقارنة غياب الإداري بغياب مدرستي (طلب المستخدم 2026-12-20) ----------
 * رصد مدرستي يُدمج في الحصص مع غياب الإداري (الغائب يومياً يبقى غائباً)، فلا يظهر الفرق بينهما.
 * لذلك تُحفظ حالة مدرستي الخام لكل حصة في MadRaw كما قرأتها الأداة، وتُقارن هنا بالغياب اليومي. */
function madRawSave_($date, $k, $per, $raw, $unm, $teacher) {
  if (!$raw) return;
  $g = ['A' => [], 'AE' => [], 'L' => [], 'P' => []];
  foreach ($raw as $sid => $st) $g[isset($g[$st]) ? $st : 'P'][] = (string)$sid;
  foreach ($g as $x => $l) sort($g[$x], SORT_STRING);
  $row = (object)['date' => $date, 'classKey' => $k, 'period' => (string)$per, 'abs' => implode(',', $g['A']), 'exc' => implode(',', $g['AE']), 'late' => implode(',', $g['L']), 'pres' => implode(',', $g['P']), 'unm' => (string)$unm, 'teacher' => sl_($teacher, 0, 80), 'at' => now_()];
  withLock_(function () use ($row) {
    $all = read_('MadRaw'); $keep = []; $old = null;
    foreach ($all as $r) { if ($r->date === $row->date && $r->classKey === $row->classKey && $r->period === $row->period) $old = $r; else $keep[] = $r; }
    if ($old && $old->abs === $row->abs && $old->exc === $row->exc && $old->late === $row->late && $old->pres === $row->pres && $old->unm === $row->unm) return;
    if (!$old) { append_('MadRaw', [toRow_('MadRaw', $row)]); return; }
    $keep[] = $row; rewrite_('MadRaw', $keep);
  });
}
function madCmp_($u, $p) {
  if (!canFollow_($u)) err_('غير مصرح');
  $date = truthy_($p['date'] ?? '') ? normDate_($p['date']) : today_();
  $sc = array_flip(scope_($u));
  $users = []; foreach (read_('Users') as $x) $users[$x->username] = $x;
  $stu = []; foreach (students_() as $s) $stu[$s->id] = $s;
  $dates = []; foreach (read_('MadRaw') as $r) $dates[$r->date] = 1;
  krsort($dates); $dates = array_slice(array_keys($dates), 0, 60);
  /* رصد مدرستي الخام: لكل طالب حالته في كل حصة */
  $mad = []; $madCls = []; $madPer = [];
  foreach (read_('MadRaw') as $r) {
    if ($r->date !== $date || !isset($sc[$r->classKey])) continue;
    $madCls[$r->classKey][(int)$r->period] = ['teacher' => $r->teacher, 'unm' => n0_($r->unm)];
    foreach (['abs' => 'A', 'exc' => 'AE', 'late' => 'L', 'pres' => 'P'] as $c => $st)
      foreach (array_filter(explode(',', str_($r->$c))) as $sid) $mad[$sid][(int)$r->period] = $st;
  }
  foreach ($madCls as $k => $ps) ksort($madCls[$k]);
  /* غياب الإداري: الغياب اليومي (A) الذي رصده غير المعلم وغير النظام، ومعه ما حُوِّل لاحقاً إلى تأخر/استئذان وأصله غياب إداري */
  /* غياب الحصة الأولى يُنشئ غياباً يومياً باسم من رصد الحصة (والمزامنة من حساب قيادي تُنسب له إن لم يُعرف المعلم):
   * هذا ليس رصد الإداري، فيُعرف بتطابق الراصد والدقيقة مع نقل مدرستي (MadLog) أو مع رصد الحصة الأولى (PeriodRounds) */
  $p1 = [];
  foreach (read_('MadLog') as $r) if ($r->date === $date && $r->period === '1') $p1[$r->classKey . '|' . $r->by][] = strtotime($r->at);
  foreach (read_('PeriodRounds') as $r) if ($r->date === $date && $r->period === '1') $p1[$r->classKey . '|' . $r->by][] = strtotime($r->at);
  $fromP1 = function ($r, $by) use ($p1) { $t = strtotime(str_($r->at)); if (!$t) return false; foreach ($p1[$r->classKey . '|' . $by] ?? [] as $x) if (abs($x - $t) <= 60) return true; return false; };
  $adm = []; $daily = []; $src = ['adm' => 0, 'p1' => 0, 'fd' => 0];
  foreach (read_('Daily') as $r) {
    if ($r->date !== $date || !isset($sc[$r->classKey])) continue;
    $daily[$r->studentId] = $r;
    $by = $r->by; $conv = '';
    if ($r->status !== 'A') { if (strpos(str_($r->prev ?: ''), 'A:') !== 0) continue; $by = substr($r->prev, 2); $conv = $r->status; }
    if ($by === FD_BY) { $src['fd']++; continue; }
    $role = $users[$by]->role ?? '';
    if ($role === 'teacher' || $role === '') { $src['p1']++; continue; }
    if ($fromP1($r, $by)) { $src['p1']++; $daily[$r->studentId] = (object)['by' => '', 'status' => 'P1']; continue; }
    $src['adm']++;
    $adm[$r->studentId] = ['by' => sn_($users[$by]->name ?? $by), 'at' => sl_(str_($r->at ?: ''), 11, 16), 'conv' => $conv];
  }
  $out = []; $cls = [];
  $ids = array_unique(array_merge(array_keys($adm), array_keys($mad)));
  foreach ($ids as $sid) {
    $sid = (string)$sid; $s = $stu[$sid] ?? null; if (!$s || !isset($sc[$s->classKey])) continue;
    $k = $s->classKey; $m = $mad[$sid] ?? []; ksort($m);
    $nRec = count($m); $nAbs = 0; foreach ($m as $st) if ($st === 'A' || $st === 'AE') $nAbs++;
    $a = $adm[$sid] ?? null;
    if (!$a && !$nAbs) continue;
    if ($a) $cat = !$nRec ? 'nomad' : ($nAbs === $nRec ? 'match' : 'admOnly');
    else $cat = ($nRec >= 2 && $nAbs === $nRec) ? 'madDay' : 'madPer';
    $d = $daily[$sid] ?? null;
    $out[] = ['id' => $sid, 'name' => $s->name, 'classKey' => $k, 'label' => classInfo_($k)['label'], 'cat' => $cat, 'adm' => $a, 'daily' => $d ? ($d->by === FD_BY ? 'FD' : $d->status) : '', 'mad' => (object)$m, 'nRec' => $nRec, 'nAbs' => $nAbs];
  }
  usort($out, function ($x, $y) { return strcmp($x['classKey'], $y['classKey']) ?: localeCmp_($x['name'], $y['name']); });
  $byCls = [];
  foreach (scope_($u) as $k) $byCls[$k] = ['classKey' => $k, 'label' => classInfo_($k)['label'], 'periods' => isset($madCls[$k]) ? array_keys($madCls[$k]) : [], 'adm' => 0, 'match' => 0, 'admOnly' => 0, 'madDay' => 0, 'madPer' => 0, 'nomad' => 0, 'unm' => 0];
  foreach ($madCls as $k => $ps) foreach ($ps as $x) $byCls[$k]['unm'] = max($byCls[$k]['unm'], $x['unm']);
  foreach ($out as $r) { $c = &$byCls[$r['classKey']]; $c[$r['cat']]++; if ($r['adm']) $c['adm']++; unset($c); }
  $tot = ['adm' => 0, 'match' => 0, 'admOnly' => 0, 'madDay' => 0, 'madPer' => 0, 'nomad' => 0];
  foreach ($out as $r) { $tot[$r['cat']]++; if ($r['adm']) $tot['adm']++; }
  $tot['madCls'] = count($madCls); $tot['cls'] = count($byCls);
  return ['ok' => true, 'date' => $date, 'today' => today_(), 'dates' => $dates, 'tot' => $tot, 'classes' => array_values($byCls), 'src' => $src, 'teachers' => array_map(function ($ps) { return array_map(function ($x) { return $x['teacher']; }, $ps); }, $madCls), 'rows' => $out];
}
