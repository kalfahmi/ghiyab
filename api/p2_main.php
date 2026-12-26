<?php
/* البداية، الرئيسية، اللوحات، الزيارات، الانصراف، الغياب اليومي، الحصص، التنبيهات */

function bootstrap_($u) {
  global $ROLE_NAMES, $GRADE_NAMES, $DAY_NAMES, $COUNSELOR_TREATS;
  $t = today_();
  $af = actionsFor_($u);
  $mySubs = [];
  if ($u->role === 'teacher') {
    $n = userNames_();
    foreach (read_('Substitutes') as $r) if ($r->sub === $u->username && $r->date === $t) $mySubs[] = ['period' => num_($r->period), 'classKey' => $r->classKey, 'label' => classInfo_($r->classKey)['label'], 'forName' => $n[$r->teacher] ?? $r->teacher];
    ssort_($mySubs, function ($a, $b) { return $a['period'] - $b['period']; });
  }
  return [
    'user' => ['username' => $u->username, 'name' => $u->name, 'role' => $u->role, 'roleName' => roleName_($u), 'mustChange' => empty(pwDone_()[$u->username]), 'mgr' => isMgr_($u), 'fu' => canFollow_($u), 'edu' => isEdu_($u), 'mobile' => truthy_($u->mobile ?? '') ? $u->mobile : '', 'canAct' => count($af['single']) + count($af['multi']) > 0, 'canDaily' => $u->role !== 'teacher' && $u->role !== 'counselor'],
    'today' => $t, 'studyDay' => canRecU_($u, $t), 'testOpen' => TEST_OPEN_ALL, 'pastOpen' => settings_()['pastOpen'] === '1', 'ui' => ['font' => settings_()['uiFont'] ?? 'Tajawal', 'scale' => (int)(settings_()['uiScale'] ?? 100) ?: 100, 'theme' => settings_()['uiTheme'] ?? 'mint'], 'periods' => periodsOn_($t),
    'classes' => array_map('classInfo_', scope_($u)), 'settings' => withDepUser_(settings_()),
    'actions' => $af['single'], 'multiActions' => $af['multi'], 'gradeNames' => $GRADE_NAMES, 'dayNames' => $DAY_NAMES, 'treats' => $COUNSELOR_TREATS,
    'home' => $u->role === 'teacher' ? null : home_($u, []),
    'mySubs' => $mySubs,
  ];
}
function pdate_($p) { $d = normDate_($p['date'] ?? ''); $t = today_(); return $d !== '' && strcmp($d, $t) < 0 ? $d : $t; }
function hm2_($ps) { return $ps === null ? '' : pad2_((int)floor($ps / 60)) . ':' . pad2_($ps % 60); }

function dash_($u, $p) {
  $date = pdate_($p); $sc = [];
  foreach (scope_($u) as $k) $sc[$k] = 1;
  $stu = []; $total = 0;
  foreach (students_() as $s) if (isset($sc[$s->classKey])) { $stu[$s->id] = $s; $total++; }
  $start = addDays_($date, -45); $per = []; $cls = [];
  $clsL = []; $perL = [];
  foreach (read_('Daily') as $r) {
    if ($r->status === 'L' && strcmp($r->date, $start) >= 0 && isset($stu[$r->studentId])) { $perL[$r->date] = ($perL[$r->date] ?? 0) + 1; if ($r->date === $date) $clsL[$r->classKey] = ($clsL[$r->classKey] ?? 0) + 1; }
    if ($r->status !== 'A' || strcmp($r->date, $start) < 0 || !isset($stu[$r->studentId])) continue;
    $per[$r->date] = ($per[$r->date] ?? 0) + 1;
    if ($r->date === $date) $cls[$r->classKey] = ($cls[$r->classKey] ?? 0) + 1;
  }
  $fdT = fdOn_($date);
  foreach ($fdT as $id => $fk) if (isset($stu[$id])) { $per[$date] = ($per[$date] ?? 0) + 1; $cls[$fk] = ($cls[$fk] ?? 0) + 1; }
  $trend = []; $sun = addDays_($date, -wday_($date));
  for ($wi = 0; $wi < 5; $wi++) { $wd0 = addDays_($sun, $wi); if (strcmp($wd0, $date) <= 0 && isStudyDay_($wd0)) $trend[] = ['date' => $wd0, 'n' => $per[$wd0] ?? 0]; }
  $trendL = array_map(function ($q) use ($perL) { return ['date' => $q['date'], 'n' => $perL[$q['date']] ?? 0]; }, $trend);
  $byClass = [];
  foreach (jsKeys_($cls) as $k) $byClass[] = ['label' => classInfo_($k)['label'], 'n' => $cls[$k]];
  ssort_($byClass, function ($x, $y) { return $y['n'] - $x['n']; });
  $byClass = array_slice($byClass, 0, 8);
  $byClassL = [];
  foreach (jsKeys_($clsL) as $k) $byClassL[] = ['label' => classInfo_($k)['label'], 'n' => $clsL[$k]];
  ssort_($byClassL, function ($x, $y) { return $y['n'] - $x['n']; });
  $byClassL = array_slice($byClassL, 0, 8);
  $heat = []; for ($i = 0; $i < 5; $i++) $heat[] = [0, 0, 0, 0, 0, 0, 0];
  $heatL = $heat;
  $hs = addDays_($date, -28);
  $dayAbs = []; foreach (read_('Daily') as $r) if ($r->status === 'A' && strcmp($r->date, $hs) >= 0) $dayAbs[$r->date . '|' . $r->studentId] = 1; // الغائب يوماً كاملاً لا يُحسب غياباً بين الحصص
  foreach ($fdT as $id => $fk) $dayAbs[$date . '|' . $id] = 1;
  foreach (read_('Periods') as $r) {
    if (($r->status !== 'A' && $r->status !== 'L') || strcmp($r->date, $hs) < 0 || !isset($stu[$r->studentId]) || isset($dayAbs[$r->date . '|' . $r->studentId])) continue;
    $w = wday_($r->date); $pi = num_($r->period) - 1;
    if ($w > 4 || !is_int($pi) && !is_float($pi) || is_nan((float)$pi) || $pi < 0 || $pi > 6) continue;
    if ($r->status === 'L') $heatL[$w][(int)$pi]++; else $heat[$w][(int)$pi]++;
  }
  $periods = null; $tAbs = null;
  if (isMgr_($u)) {
    try {
      $fe = followup_($u, ['date' => $date]); $np = $fe['periods'] ?: 0; $nm = hm_(hhmm_());
      $abP = [];
      foreach (read_('Periods') as $r) if ($r->date === $date && $r->status === 'A' && isset($stu[$r->studentId])) $abP[$r->period] = ($abP[$r->period] ?? 0) + 1;
      $pl = []; $cur = 0;
      for ($i = 1; $i <= $np; $i++) {
        $ps = periodStart_($date, $i);
        if ($ps !== null && $nm !== null && $nm >= $ps) $cur = $i;
        $es = af_($fe['entries'], function ($e) use ($i) { return $e['period'] === $i; });
        $miss = af_($es, function ($e) { return !$e['done'] && $e['due']; });
        $pl[] = ['p' => $i, 'start' => hm2_($ps), 'total' => count($es), 'done' => cnt_($es, function ($e) { return $e['done']; }), 'missing' => count($miss), 'miss' => array_map(function ($e) { return $e['label']; }, array_slice($miss, 0, 2)), 'noT' => cnt_($es, function ($e) { return !empty($e['absentNoSub']); }), 'abs' => $abP[(string)$i] ?? 0];
      }
      // هل الحصة الحالية ما زالت جارية؟ بعد نهاية آخر حصة لا تُعرض «الآن» (طلب المستخدم 2026-12-22)
      $ce = $cur ? periodEnd_($date, $cur) : null;
      $periods = ['n' => $np, 'cur' => $cur, 'live' => $cur && !($ce !== null && $nm !== null && $nm >= $ce), 'list' => $pl];
      $tAbs = [];
      foreach (teachersDay_($u, [])['teachers'] as $t) if (truthy_($t['saved'])) $tAbs[] = ['name' => $t['name'], 'st' => $t['saved'], 'time' => $t['time'], 'periods' => array_map(function ($q) { return ['p' => $q['period'], 'label' => $q['label'], 'sub' => $q['subName']]; }, $t['periods'])];
    } catch (Throwable $e) { $periods = null; $tAbs = null; }
  }
  $pAbs = null;
  if ($u->role !== 'teacher') {
    try {
      $pm = []; $fullDayA = [];
      foreach (read_('Daily') as $r) if ($r->date === $date && ($r->status === 'A' || $r->status === 'E')) $fullDayA[$r->studentId] = 1;
      foreach ($fdT as $id => $fk) $fullDayA[$id] = 1;
      foreach (read_('PeriodAbs') as $r) {
        if ($r->date !== $date || !isset($stu[$r->studentId]) || isset($fullDayA[$r->studentId])) continue;
        if (!truthy_($r->back) && !truthy_($r->excuse) && !periodEnded_($date, $r->period)) continue;
        if (!isset($pm[$r->studentId])) $pm[$r->studentId] = (object)['id' => $r->studentId, 'name' => $stu[$r->studentId]->name, 'label' => classInfo_($r->classKey)['label'], 'periods' => [], 'start' => truthy_($r->start) ? $r->start : '', 'out' => false];
        $e = $pm[$r->studentId];
        $e->periods[] = num_($r->period);
        if (truthy_($r->start) && ($e->start === '' || strcmp($r->start, $e->start) < 0)) $e->start = $r->start;
        if (!truthy_($r->back) && !truthy_($r->excuse)) $e->out = true;
      }
      foreach (pmiss_($u) as $r) { if (isset($fullDayA[$r['id']])) continue; if (!isset($pm[$r['id']])) $pm[$r['id']] = (object)['id' => $r['id'], 'name' => $r['name'], 'label' => $r['label'], 'periods' => [], 'start' => '', 'out' => true]; $e = $pm[$r['id']]; $e->periods[] = $r['period']; $e->out = true; }
      $pl2 = [];
      foreach (jsKeys_($pm) as $k) { $x = $pm[$k]; $pp = $x->periods; ssort_($pp, function ($a, $b) { return $a - $b; }); $x->periods = $pp; $pl2[] = $x; }
      ssort_($pl2, function ($a, $b) { return (($b->out ? 1 : 0) - ($a->out ? 1 : 0)) ?: ($b->periods[count($b->periods) - 1] - $a->periods[count($a->periods) - 1]); });
      $pAbs = ['n' => count($pl2), 'out' => cnt_($pl2, function ($e) { return $e->out; }), 'list' => array_slice($pl2, 0, 12)];
    } catch (Throwable $e2) { $pAbs = null; }
  }
  $pdays = [$date]; $pd = $date;
  for ($q = 0; $q < 14 && count($pdays) < 5; $q++) { $pd = addDays_($pd, -1); if (isStudyDay_($pd)) $pdays[] = $pd; }
  $pset = []; $dfull = [];
  foreach ($pdays as $d) { $pset[$d] = []; $dfull[$d] = []; }
  foreach (read_('Daily') as $r) if ($r->status === 'A' && isset($dfull[$r->date])) $dfull[$r->date][$r->studentId] = 1;
  foreach ($pdays as $d) foreach (fdOn_($d) as $id => $fk) $dfull[$d][$id] = 1;
  foreach (read_('Periods') as $r) if ($r->status === 'A' && isset($pset[$r->date]) && isset($stu[$r->studentId]) && !isset($dfull[$r->date][$r->studentId])) $pset[$r->date][$r->studentId] = 1;
  $pcount = function ($d) use ($pset) { return count($pset[$d] ?? []); };
  $pg = ['n' => $pcount($date), 'prev' => count($pdays) > 1 ? $pcount($pdays[1]) : null, 'spark' => array_map($pcount, array_reverse($pdays))];
  return ['date' => $date, 'total' => $total, 'trend' => $trend, 'byClass' => $byClass, 'byClassL' => $byClassL, 'trendL' => $trendL, 'heat' => $heat, 'heatL' => $heatL, 'periods' => $periods, 'tAbs' => $tAbs, 'pAbs' => $pAbs, 'pg' => $pg];
}

function dash2_($u, $p) {
  mgr_($u);
  $S = settings_(); $date = pdate_($p); $T = termOf_($date); $start = $T['start'] !== '' ? $T['start'] : '2000-01-01';
  if (truthy_($S['dataStart']) && strcmp($S['dataStart'], $start) > 0) $start = $S['dataStart'];
  $sc = []; $stu = []; $byCls = []; $vm = []; $total = 0;
  foreach (scope_($u) as $k) $sc[$k] = 1;
  foreach (students_() as $s) if (isset($sc[$s->classKey])) { $stu[$s->id] = $s; $byCls[$s->classKey] = ($byCls[$s->classKey] ?? 0) + 1; $total++; }
  $dates = studyDays_($start, $date); $ab = [];
  $clsL = [];
  foreach (read_('Daily') as $r) {
    if ($r->status === 'L' && strcmp($r->date, $start) >= 0 && isset($stu[$r->studentId])) { $perL[$r->date] = ($perL[$r->date] ?? 0) + 1; if ($r->date === $date) $clsL[$r->classKey] = ($clsL[$r->classKey] ?? 0) + 1; }
    if ($r->status !== 'A' || strcmp($r->date, $start) < 0 || strcmp($r->date, $date) > 0 || !isset($stu[$r->studentId])) continue;
    $k = $stu[$r->studentId]->classKey;
    $ab[$r->date][$k] = ($ab[$r->date][$k] ?? 0) + 1;
  }
  $wsum = [0, 0, 0, 0, 0]; $wtot = [0, 0, 0, 0, 0]; $cl = [];
  $byClsKeys = jsKeys_($byCls);
  $days = [];
  foreach ($dates as $d) {
    $n = 0; $w = wday_($d);
    foreach ($byClsKeys as $k) {
      $a = $ab[$d][$k] ?? 0;
      $n += $a;
      if (!isset($cl[$k])) $cl[$k] = ['n' => 0, 'tot' => 0];
      $cl[$k]['n'] += $a; $cl[$k]['tot'] += $byCls[$k];
    }
    if ($w >= 0 && $w <= 4) { $wsum[$w] += $n; $wtot[$w] += $total; }
    if ($total) $days[] = ['date' => $d, 'n' => $n, 'tot' => $total, 'pct' => $total ? jsRound_((1 - $n / $total) * 1000) / 10 : null];
  }
  $last = $days ? $days[count($days) - 1]['date'] : '';
  $pc = function ($n, $tot) { return $tot ? jsRound_((1 - $n / $tot) * 1000) / 10 : null; };
  $gr = [];
  $sk = $byClsKeys; sort($sk, SORT_STRING);
  foreach ($sk as $k) {
    $ci = classInfo_($k); $c = $cl[$k] ?? ['n' => 0, 'tot' => 0]; $la = $last !== '' ? ($ab[$last][$k] ?? 0) : 0;
    $g = str_($ci['grade']);
    if (!isset($gr[$g])) $gr[$g] = ['gn' => $ci['gradeName'], 'n' => 0, 'tot' => 0, 'ln' => 0, 'lt' => 0, 'classes' => []];
    $gr[$g]['n'] += $c['n']; $gr[$g]['tot'] += $c['tot']; if ($last !== '') { $gr[$g]['ln'] += $la; $gr[$g]['lt'] += $byCls[$k]; }
    $gr[$g]['classes'][] = ['label' => $ci['label'], 'term' => $pc($c['n'], $c['tot']), 'last' => $last !== '' ? $pc($la, $byCls[$k]) : null];
  }
  $gk = array_map('strval', array_keys($gr)); sort($gk, SORT_STRING);
  $grades = array_map(function ($g) use ($gr, $pc) { $o = $gr[$g]; return ['gn' => $o['gn'], 'term' => $pc($o['n'], $o['tot']), 'last' => $o['lt'] ? $pc($o['ln'], $o['lt']) : null, 'classes' => $o['classes']]; }, $gk);
  $wd = array_map(function ($w) use ($wtot, $wsum) { return ['w' => $w, 'pct' => $wtot[$w] ? jsRound_((1 - $wsum[$w] / $wtot[$w]) * 1000) / 10 : null]; }, [0, 1, 2, 3, 4]);
  foreach (read_('Actions') as $a) if (isset($stu[$a->studentId]) && strcmp($a->date, $T['start']) >= 0 && idx_($a->action, '[سلوك]') === 0) $vm[$a->studentId] = ($vm[$a->studentId] ?? 0) + 1;
  backfillP1_();
  $st = stats_($date); $lim = num_($S['pctLimit']); $cons = num_($S['orangeDays']); $rep = []; $con = []; $late = []; $viol = []; $oref = openDepRefs_();
  foreach (jsKeys_($stu) as $id) {
    $x = $st[$id] ?? null; $s = $stu[$id]; if (!$x) continue;
    $b = ['id' => $id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label']];
    if (($x['pct'] >= $lim && $x['absent']) || $x['absent'] >= $cons || (truthy_($oref[$id] ?? '') && $x['absent'])) $rep[] = ['id' => $id, 'name' => $b['name'], 'label' => $b['label'], 'n' => $x['absent'], 'pct' => $x['pct']];
    if ($x['streak'] >= $cons) $con[] = ['id' => $id, 'name' => $b['name'], 'label' => $b['label'], 'n' => $x['streak']];
    if ($x['late']) $late[] = ['id' => $id, 'name' => $b['name'], 'label' => $b['label'], 'n' => $x['late']];
    if (!empty($vm[$id])) $viol[] = ['id' => $id, 'name' => $b['name'], 'label' => $b['label'], 'n' => $vm[$id]];
  }
  $srt = function ($a, $b) { return $b['n'] - $a['n']; };
  ssort_($rep, $srt); ssort_($con, $srt); ssort_($late, $srt); ssort_($viol, $srt);
  return ['days' => $days, 'wd' => $wd, 'grades' => $grades, 'lastDate' => $last, 'nd' => count($dates), 'lim' => $lim, 'cons' => $cons,
    'repN' => count($rep), 'conN' => count($con), 'rep' => array_slice($rep, 0, 8), 'con' => array_slice($con, 0, 8), 'late' => array_slice($late, 0, 5), 'viol' => array_slice($viol, 0, 5)];
}

/* ---------- الزيارات ---------- */
function visitAcc_($u) { if ($u->role === 'teacher' || $u->role === 'viewer') err_('تسجيل الزيارات للإداريين'); }
function byAtDesc_($a, $b) { return strcmp($a->at, $b->at) < 0 ? 1 : (strcmp($a->at, $b->at) > 0 ? -1 : 0); }
// مرجع للطالب بدل رقم الهوية في قوائم الاختيار التي تظهر لكل الأدوار
function stuRef_($id) {
  static $k = null;
  if ($k === null) { $k = propGet_('refKey'); if (!$k) { $k = bin2hex(random_bytes(16)); propSet_('refKey', $k); } }
  return 'r' . substr(hash_hmac('sha256', (string)$id, $k), 0, 20);
}
function isStu_($s, $v) { return is_string($v) && ($s->id === $v || stuRef_($s->id) === $v); }
function visits_($u, $p) {
  visitAcc_($u);
  $names = userNames_(); $td = today_();
  $l = af_(read_('Visits'), function ($r) use ($td) { return $r->date === $td; });
  ssort_($l, 'byAtDesc_');
  $list = array_map(function ($r) use ($names) { return ['id' => $r->id, 'date' => $r->date, 'time' => $r->time, 'visitor' => $r->visitor, 'reason' => $r->reason, 'studentName' => $r->studentName, 'classLabel' => $r->classLabel, 'rel' => truthy_($r->rel) ? $r->rel : '', 'byName' => ($names[$r->by] ?? '') ?: $r->by]; }, array_slice($l, 0, 60));
  $students = array_map(function ($s) { return ['id' => stuRef_($s->id), 'name' => $s->name, 'label' => classInfo_($s->classKey)['label']]; }, students_());
  return ['today' => today_(), 'list' => $list, 'students' => $students];
}
function visitSave_($u, $p) {
  global $ROLE_NAMES;
  visitAcc_($u);
  $v = sl_(jsTrim_(str_($p['visitor'] ?? '')), 0, 80); $r = sl_(jsTrim_(str_($p['reason'] ?? '')), 0, 300); $s = null;
  if ($v === '') err_('اكتب اسم الزائر');
  if ($r === '') err_('اكتب سبب الزيارة');
  if (truthy_($p['studentId'] ?? '')) {
    $s = first_(students_(), function ($x) use ($p) { return isStu_($x, $p['studentId']); });
    if (!$s) err_('الطالب غير موجود');
  }
  $rel = sl_(jsTrim_(str_($p['rel'] ?? '')), 0, 40);
  if ($s && $rel === '') err_('اكتب صلة القرابة');
  return withLock_(function () use ($s, $rel, $v, $r, $u) {
    append_('Visits', [toRow_('Visits', ['rel' => $s ? $rel : '', 'id' => 'v' . nowMs_(), 'date' => today_(), 'time' => sl_(now_(), 11, 16), 'visitor' => $v, 'reason' => $r,
      'studentId' => $s ? $s->id : '', 'studentName' => $s ? $s->name : '', 'classLabel' => $s ? classInfo_($s->classKey)['label'] : '', 'by' => $u->username, 'at' => now_()])]);
    return ['ok' => true];
  });
}
function visitRep_($u, $p) {
  if ($u->role === 'teacher') err_('غير مسموح');
  $names = userNames_();
  if (truthy_($p['term'] ?? '')) {
    $TT = first_(terms_(), function ($t) use ($p) { return $t['n'] === num_($p['term']); });
    if (!$TT || $TT['start'] === '') err_('حدّد بداية الفصل الدراسي من الإعدادات');
    $from = $TT['start']; $to = $TT['end'] !== '' ? $TT['end'] : today_();
  } else { $from = normDate_($p['from'] ?? '') ?: today_(); $to = normDate_($p['to'] ?? '') ?: $from; }
  $l = af_(read_('Visits'), function ($r) use ($from, $to) { return strcmp($r->date, $from) >= 0 && strcmp($r->date, $to) <= 0; });
  ssort_($l, function ($a, $b) { return strcmp($a->date . $a->time, $b->date . $b->time) < 0 ? -1 : 1; });
  $list = array_map(function ($r) use ($names) { return ['date' => $r->date, 'time' => $r->time, 'visitor' => $r->visitor, 'rel' => truthy_($r->rel) ? $r->rel : '', 'reason' => $r->reason, 'studentName' => $r->studentName, 'classLabel' => $r->classLabel, 'byName' => ($names[$r->by] ?? '') ?: $r->by]; }, array_slice($l, 0, 500));
  return ['from' => $from, 'to' => $to, 'list' => $list, 'terms' => terms_()];
}
function visitDel_($u, $p) {
  if ($u->role !== 'admin') err_('الحذف لمسؤول النظام');
  return withLock_(function () use ($p) {
    $all = read_('Visits'); $rest = af_($all, function ($r) use ($p) { return $r->id !== ($p['id'] ?? null); });
    if (count($rest) !== count($all)) rewrite_('Visits', $rest);
    return ['ok' => true];
  });
}

/* ---------- التأخر في الانصراف ---------- */
const DISM_LEN = 45, DISM_GRACE = 30;
function dismLimit_($date) { $np = periodsOn_($date); $ps = $np ? periodStart_($date, $np) : null; return $ps === null ? null : $ps + DISM_LEN + DISM_GRACE; }
function mm_($x) { return pad2_((int)floor($x / 60)) . ':' . pad2_($x % 60); }
function dismAcc_($u) { if ($u->role === 'viewer') err_('غير مسموح'); }
function dismStu_($u) { $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1; return af_(students_(), function ($s) use ($u, $sc) { return $u->role !== 'teacher' || isset($sc[$s->classKey]); }); }
function dism_($u, $p) {
  dismAcc_($u);
  $names = userNames_();
  $l = af_(read_('Dismissals'), function ($r) use ($u) { return $u->role !== 'teacher' || $r->by === $u->username; });
  ssort_($l, 'byAtDesc_');
  $list = array_map(function ($r) use ($names) { return ['id' => $r->id, 'date' => $r->date, 'time' => $r->time, 'studentName' => $r->studentName, 'classLabel' => $r->classLabel, 'note' => $r->note, 'byName' => ($names[$r->by] ?? '') ?: $r->by, 'role' => $r->role, 'mins' => n0_($r->mins)]; }, array_slice($l, 0, 60));
  $lm = dismLimit_(today_());
  return ['studyDay' => isStudyDay_(today_()), 'lim' => $lm === null ? '' : mm_($lm), 'now' => sl_(now_(), 11, 16), 'list' => $list, 'students' => array_map(function ($s) { return ['id' => stuRef_($s->id), 'name' => $s->name, 'label' => classInfo_($s->classKey)['label']]; }, dismStu_($u))];
}
function dismSave_($u, $p) {
  global $ROLE_NAMES;
  dismAcc_($u);
  $s = first_(dismStu_($u), function ($x) use ($p) { return isStu_($x, $p['studentId'] ?? null); }); $tm = jsTrim_(str_($p['time'] ?? ''));
  if (!$s) err_('اختر الطالب');
  if (!isStudyDay_(today_())) err_('اليوم ليس يوماً دراسياً');
  if (hm_($tm) === null) err_('اكتب وقت الانصراف');
  $lim = dismLimit_(today_()); $mins = 0;
  if ($lim !== null) {
    $mins = hm_($tm) - $lim;
    if ($mins <= 0) err_('الانصراف ضمن الوقت المسموح (حتى ' . mm_($lim) . ') ولا يُسجَّل تأخراً');
  }
  return withLock_(function () use ($s, $tm, $p, $u, $mins, $ROLE_NAMES) {
    append_('Dismissals', [toRow_('Dismissals', ['id' => 'd' . nowMs_(), 'date' => today_(), 'studentId' => $s->id, 'studentName' => $s->name, 'classLabel' => classInfo_($s->classKey)['label'],
      'time' => sl_($tm, 0, 5), 'note' => sl_(jsTrim_(str_($p['note'] ?? '')), 0, 200), 'role' => $ROLE_NAMES[$u->role] ?? $u->role, 'mins' => $mins, 'by' => $u->username, 'at' => now_()])]);
    lateAuto_([$s->id], $u->username, today_());
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true];
  });
}
function dismDel_($u, $p) {
  if ($u->role !== 'admin') err_('الحذف لمسؤول النظام');
  return withLock_(function () use ($p) {
    $all = read_('Dismissals'); $rest = af_($all, function ($r) use ($p) { return $r->id !== ($p['id'] ?? null); });
    if (count($rest) !== count($all)) rewrite_('Dismissals', $rest);
    return ['ok' => true];
  });
}

function home_($u, $p) {
  global $GRADE_NAMES;
  backfillP1_(); fdSweep_();
  $date = normDate_($p['date'] ?? '') ?: today_();
  $sc = scope_($u); $scSet = [];
  foreach ($sc as $k) $scSet[$k] = 1;
  $studs = af_(students_(), function ($s) use ($scSet) { return isset($scSet[$s->classKey]); });
  $A = 0; $L = 0; $E = 0; $byGrade = []; $absIds = [];
  $stu = []; foreach ($studs as $s) $stu[$s->id] = $s;
  foreach (read_('Daily') as $r) {
    if ($r->date !== $date || !isset($stu[$r->studentId])) continue;
    if ($r->status === 'A' || ($r->status === 'E' && $r->prev === 'A')) { $A++; $absIds[$r->studentId] = 1; $g = $stu[$r->studentId]->grade; $byGrade[$g] = ($byGrade[$g] ?? 0) + 1; } elseif ($r->status === 'E') $E++; else $L++;
  }
  $forgot = [];
  foreach (fdOn_($date) as $id => $fk) { if (!isset($stu[$id])) continue; $A++; $absIds[$id] = 1; $g = $stu[$id]->grade; $byGrade[$g] = ($byGrade[$g] ?? 0) + 1; $forgot[] = ['id' => $id, 'name' => $stu[$id]->name, 'label' => classInfo_($fk)['label'], 'classKey' => $fk]; }
  ssort_($forgot, function ($a, $b) { return (strcmp($a['label'], $b['label']) < 0 ? -1 : (strcmp($a['label'], $b['label']) > 0 ? 1 : 0)) ?: localeCmp_($a['name'], $b['name']); });
  /* الغائبون بعذر كما في منصة مدرستي (طلب المستخدم 2026-12-23): من عدد الغياب أعلاه، ومسجّل «غائب بعذر» في حصة واحدة على الأقل.
   * null = لم يصل من مدرستي أي رصد لهذا اليوم. */
  $madExc = null; $excIds = [];
  foreach (read_('MadRaw') as $r) {
    if ($r->date !== $date || !isset($scSet[$r->classKey])) continue;
    $madExc = 0;
    foreach (explode(',', $r->exc) as $id) if (isset($absIds[$id])) $excIds[$id] = 1;
  }
  if ($madExc !== null) $madExc = count($excIds);
  $pdt = addDays_($date, -1); $pn = 0;
  while ($pn < 10 && !isStudyDay_($pdt)) { $pdt = addDays_($pdt, -1); $pn++; }
  $prev = ['date' => $pdt, 'absent' => 0, 'late' => 0, 'excused' => 0, 'depLate' => 0, 'visitors' => null]; $dm = []; $dmp = [];
  foreach (read_('Daily') as $r) { if ($r->date !== $pdt || !isset($stu[$r->studentId])) continue; if ($r->status === 'A' || ($r->status === 'E' && $r->prev === 'A')) $prev['absent']++; elseif ($r->status === 'E') $prev['excused']++; else $prev['late']++; }
  foreach (read_('Dismissals') as $r) { if (!isset($stu[$r->studentId])) continue; if ($r->date === $date) $dm[$r->studentId] = 1; elseif ($r->date === $pdt) $dmp[$r->studentId] = 1; }
  $prev['depLate'] = count($dmp);
  if (isMgr_($u)) $prev['visitors'] = cnt_(read_('Visits'), function ($r) use ($pdt) { return $r->date === $pdt; });
  $open = syncFollowUps_(); $counts = ['red' => 0, 'orange' => 0, 'pct' => 0];
  $rfH = read_('Referrals');
  foreach (jsKeys_($open) as $id) { if (isset($stu[$id]) && !any_($rfH, function ($r) use ($id, $open) { return $r->studentId === $id && $r->target === 'deputy' && strcmp($r->date, $open[$id]->openedOn ?: '') >= 0; })) $counts[$open[$id]->level]++; }
  $done = [];
  foreach (read_('AdminRounds') as $r) if ($r->date === $date) $done[$r->classKey] = 1;
  $staff = af_(read_('Users'), function ($x) { return $x->role === 'staff' && $x->active !== '0'; });
  $missing = [];
  if (isStudyDay_($date)) foreach ($sc as $k) {
    if (isset($done[$k])) continue;
    $resp = array_map(function ($x) { return $x->name; }, af_($staff, function ($x) use ($k) { return in_array($k, scope_($x), true); }));
    $missing[] = ['classKey' => $k, 'label' => classInfo_($k)['label'], 'staff' => implode('، ', $resp) ?: 'غير مُسند لإداري'];
  }
  $grades = [];
  for ($g = 1; $g <= 6; $g++) if (any_($studs, function ($s) use ($g) { return $s->grade === $g; })) $grades[] = ['grade' => $g, 'name' => $GRADE_NAMES[$g], 'n' => $byGrade[$g] ?? 0];
  $periodsMissing = 0; $pstat = null;
  if (isMgr_($u)) { $fe = followup_($u, ['date' => $date])['entries']; $periodsMissing = cnt_($fe, function ($e) { return !$e['done'] && $e['due']; }); $pstat = ['total' => count($fe), 'done' => cnt_($fe, function ($e) { return $e['done']; }), 'missing' => $periodsMissing, 'later' => cnt_($fe, function ($e) { return !$e['done'] && !$e['due']; }), 'flags' => cnt_($fe, function ($e) { return truthy_($e['flag'] ?? ''); })]; }
  return [
    'date' => $date, 'studyDay' => isStudyDay_($date), 'total' => count($studs), 'absent' => $A, 'absExc' => $madExc, 'late' => $L, 'excused' => $E,
    'pct' => count($studs) ? jsRound_($A / count($studs) * 1000) / 10 : 0,
    'alerts' => $counts, 'grades' => $grades, 'missing' => $missing, 'periodsMissing' => $periodsMissing, 'pstat' => $pstat, 'teachers' => isMgr_($u) ? teacherStats_($date, $u) : null,
    'depLate' => count($dm), 'prev' => $prev, 'forgot' => $forgot,
    'visitors' => isMgr_($u) ? cnt_(read_('Visits'), function ($r) use ($date) { return $r->date === $date; }) : null,
  ];
}

/* ---------- الغياب اليومي (الإداري) ---------- */
function classDaily_($u, $p) {
  $k = $p['classKey'] ?? null; $date = normDate_($p['date'] ?? '') ?: today_();
  if (!canSee_($u, $k)) err_('لا تملك صلاحية على هذا الفصل');
  $st = [];
  $fdS = []; $fdB = [];
  foreach (read_('Daily') as $r) if ($r->date === $date && $r->classKey === $k) { $st[$r->studentId] = $r->status; if ($r->by === FD_BY) $fdB[$r->studentId] = 1; }
  foreach (fdOn_($date) as $id => $fk) if ($fk === $k && !isset($st[$id])) { $st[$id] = 'A'; $fdS[$id] = 1; }
  $names = userNames_();
  $rounds = [];
  foreach (read_('AdminRounds') as $r) if ($r->date === $date && $r->classKey === $k) $rounds[] = ['round' => $r->round, 'by' => $r->by, 'at' => $r->at, 'byName' => ($names[$r->by] ?? '') ?: $r->by];
  $p1a = []; foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === '1' && $r->status === 'A') $p1a[$r->studentId] = 1;
  $att = []; $pr = af_(read_('PeriodRounds'), function ($r) use ($date, $k) { return $r->date === $date && $r->classKey === $k; }); $px = [];
  foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->status !== 'L') $px[$r->period . '|' . $r->studentId] = 1;
  foreach (['1', '2'] as $per) {
    if (!any_($pr, function ($r) use ($per) { return $r->period === $per; })) continue;
    foreach (students_() as $s) if ($s->classKey === $k && empty($att[$s->id]) && !isset($px[$per . '|' . $s->id])) $att[$s->id] = num_($per);
  }
  $pml = permitList_()['m'];
  $students = [];
  foreach (students_() as $s) if ($s->classKey === $k) $students[] = ['id' => $s->id, 'name' => $s->name, 'status' => $st[$s->id] ?? 'P', 'fd' => isset($fdS[$s->id]) ? 1 : (isset($fdB[$s->id]) ? 2 : 0), 'att' => $att[$s->id] ?? 0, 'p1a' => isset($p1a[$s->id]) ? 1 : 0, 'pn' => cnt_($pml[$s->id] ?? [], function ($x) use ($date) { return $x['date'] !== $date; })];
  return ['date' => $date, 'classKey' => $k, 'studyDay' => canRecU_($u, $date), 'rounds' => $rounds, 'students' => $students];
}
function saveDaily_($u, $p) {
  if ($u->role === 'teacher' || $u->role === 'counselor' || $u->role === 'late' || $u->role === 'viewer') err_('رصد الغياب اليومي للإداريين');
  $k = $p['classKey'] ?? null; $date = normDate_($p['date'] ?? '') ?: today_(); $round = str_(truthy_($p['round'] ?? '') ? $p['round'] : 1);
  if (!canRecU_($u, $date)) err_('هذا اليوم ليس يوماً دراسياً – لا يمكن رصد الغياب');
  if (recClosed_($u, $date)) err_('انتهى وقت رصد الغياب اليومي (حتى الساعة 2 ظهراً)');
  if (!canSee_($u, $k)) err_('لا تملك صلاحية على هذا الفصل');
  $absent = []; $excused = [];
  foreach (($p['absent'] ?? []) as $id) $absent[(string)$id] = 1;
  foreach (($p['excused'] ?? []) as $id) { $excused[(string)$id] = 1; unset($absent[(string)$id]); }
  return withLock_(function () use ($u, $k, $date, $round, $absent, $excused) {
    $ids = [];
    foreach (students_() as $s) if ($s->classKey === $k) $ids[$s->id] = 1;
    $keep = []; $prev = [];
    foreach (read_('Daily') as $r) { if ($r->date === $date && $r->classKey === $k) $prev[$r->studentId] = $r; else $keep[] = $r; }
    $t = now_();
    foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === '1' && $r->status === 'A' && isset($ids[$r->studentId])) { $absent[$r->studentId] = 1; unset($excused[$r->studentId]); }
    foreach (jsKeys_($absent) as $id) {
      if (!isset($ids[$id])) continue;
      $pv = $prev[$id] ?? null;
      if ($pv && $pv->status === 'L') $keep[] = $pv;
      else $keep[] = (object)['date' => $date, 'studentId' => $id, 'classKey' => $k, 'status' => 'A', 'by' => $pv && $pv->status === 'A' ? $pv->by : $u->username, 'at' => $pv && $pv->status === 'A' ? $pv->at : $t];
    }
    if (!isMgr_($u)) { $pml = permitList_()['m']; foreach (jsKeys_($excused) as $id) { $pv = $prev[$id] ?? null; if (isset($ids[$id]) && !($pv && $pv->status === 'E') && cnt_($pml[$id] ?? [], function ($x) use ($date) { return $x['date'] !== $date; }) >= 4) err_('هذا الاستئذان الخامس، الرجاء مراجعة الوكيل للاستئذان'); } }
    foreach (jsKeys_($excused) as $id) {
      $pv = $prev[$id] ?? null;
      if (isset($ids[$id])) $keep[] = (object)['date' => $date, 'studentId' => $id, 'classKey' => $k, 'status' => 'E', 'by' => $pv && $pv->status === 'E' ? $pv->by : $u->username, 'at' => $pv && $pv->status === 'E' ? $pv->at : $t, 'prev' => $pv && $pv->status === 'E' ? ($pv->prev ?: '') : ''];
    }
    foreach (jsKeys_($prev) as $id) if (!isset($absent[$id]) && !isset($excused[$id]) && isset($ids[$id]) && $prev[$id]->status === 'L') $keep[] = $prev[$id];
    rewrite_('Daily', $keep);
    $rr = af_(read_('AdminRounds'), function ($r) use ($date, $k, $round) { return !($r->date === $date && $r->classKey === $k && $r->round === $round); });
    $rr[] = (object)['date' => $date, 'classKey' => $k, 'round' => $round, 'by' => $u->username, 'at' => $t];
    rewrite_('AdminRounds', $rr);
    return ['ok' => true, 'absent' => count($absent)];
  });
}

/* ---------- غياب الحصة (المعلم) ---------- */
function exAfter_($date, $per, $hhmm) { $ps = periodStart_($date, $per); $m = hm_($hhmm); return $ps === null || $m === null || $ps >= $m; }
function classPeriod_($u, $p) {
  $k = $p['classKey'] ?? null; $date = perDate_($u, $p); $per = str_(truthy_($p['period'] ?? '') ? $p['period'] : 1);
  if (!canSee_($u, $k)) err_('لا تملك صلاحية على هذا الفصل');
  $daily = []; $pa = []; $dAt = []; $dBy = []; $dRole = []; $names = userNames_(); $roles = []; foreach (read_('Users') as $x) $roles[$x->username] = $x->role;
  foreach (read_('Daily') as $r) if ($r->date === $date && $r->classKey === $k) { $daily[$r->studentId] = $r->status; $dAt[$r->studentId] = sl_(str_($r->at ?: ''), 11, 16); $dBy[$r->studentId] = ($names[$r->by] ?? '') ?: $r->by; $dRole[$r->studentId] = $r->by === FD_BY ? 'auto' : ($roles[$r->by] ?? ''); }
  foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === $per) $pa[$r->studentId] = $r->status;
  $saved = first_(read_('PeriodRounds'), function ($r) use ($date, $k, $per) { return $r->date === $date && $r->classKey === $k && $r->period === $per; });
  $students = [];
  foreach (students_() as $s) if ($s->classKey === $k) {
    $d = $daily[$s->id] ?? 'P';
    $cur = $saved ? ($pa[$s->id] ?? 'P') : ($d === 'A' ? 'A' : ($d === 'E' && exAfter_($date, $per, $dAt[$s->id] ?? '') ? 'E' : 'P'));
    $students[] = ['id' => $s->id, 'name' => $s->name, 'daily' => $d, 'dailyBy' => $dBy[$s->id] ?? '', 'dailyRole' => $dRole[$s->id] ?? '', 'status' => $cur];
  }
  return ['date' => $date, 'classKey' => $k, 'period' => $per, 'periods' => periodsOn_($date), 'saved' => $saved ? ['by' => (userNames_()[$saved->by] ?? '') ?: $saved->by, 'at' => $saved->at] : null, 'students' => $students];
}
function savePeriod_($u, $p) {
  $k = $p['classKey'] ?? null; $date = perDate_($u, $p); $per = str_(truthy_($p['period'] ?? '') ? $p['period'] : 1);
  if (!canRecU_($u, $date)) err_('هذا اليوم ليس يوماً دراسياً – لا يمكن رصد الحصة');
  if (recClosed_($u, $date)) err_('انتهى وقت رصد الحصص (حتى الساعة 2 ظهراً)');
  if (!canSee_($u, $k)) err_('لا تملك صلاحية على هذا الفصل');
  if ($u->role === 'teacher' && $date === today_() && teacherAbsentToday_($u)) err_('أنت متغيب اليوم – لا يمكنك رصد الحصص');
  if ($u->role === 'teacher' && $date === today_()) {
    $mr = first_(read_('TeacherAbsence'), function ($x) use ($date, $u) { return $x->date === $date && $x->teacher === $u->username; });
    $sb = any_(read_('Substitutes'), function ($x) use ($date, $k, $per, $u) { return $x->date === $date && $x->classKey === $k && $x->period === $per && $x->sub === $u->username; });
    if (!$sb && offP_($mr, $date, $per)) err_('أنت مستأذن – هذه الحصة مُسندة للانتظار');
  }
  $absent = []; $lateM = []; $excM = [];
  foreach (($p['absent'] ?? []) as $id) $absent[(string)$id] = 1;
  foreach (($p['late'] ?? []) as $id) if (!isset($absent[(string)$id])) $lateM[(string)$id] = 1;
  foreach (($p['excused'] ?? []) as $id) if (!isset($absent[(string)$id])) { $excM[(string)$id] = 1; unset($lateM[(string)$id]); }
  /* قفل الغائب يومياً (طلب المستخدم 2026-12-18): الطالب المرصود غيابه اليومي (من الإداري، أو من معلم الحصة الأولى بعد انتهائها)
   * لا يغيّر المعلم حالته في الحصص اللاحقة؛ يبقى غائباً، وإن حضر فعلاً يرصد الإداري/الوكيل تأخره.
   * معلم الحصة الأولى يبقى قادراً على تصحيح غيابه الذي رصده هو في الحصة الأولى. */
  if ($u->role === 'teacher') {
    $roles0 = []; foreach (read_('Users') as $x) $roles0[$x->username] = $x->role;
    foreach (read_('Daily') as $r) {
      if ($r->date !== $date || $r->status !== 'A') continue;
      if ($per === '1' && ($roles0[$r->by] ?? '') === 'teacher') continue;
      $id = (string)$r->studentId; $absent[$id] = 1; unset($lateM[$id], $excM[$id]);
    }
  }
  return withLock_(function () use ($u, $k, $date, $per, $absent, $lateM, $excM) {
    $ids = [];
    foreach (students_() as $s) if ($s->classKey === $k) $ids[$s->id] = 1;
    $t = now_();
    $rows = af_(read_('Periods'), function ($r) use ($date, $k, $per) { return !($r->date === $date && $r->classKey === $k && $r->period === $per); });
    foreach (jsKeys_($absent) as $id) if (isset($ids[$id])) $rows[] = (object)['date' => $date, 'classKey' => $k, 'period' => $per, 'studentId' => $id, 'status' => 'A', 'by' => $u->username, 'at' => $t];
    foreach (jsKeys_($lateM) as $id) if (isset($ids[$id])) $rows[] = (object)['date' => $date, 'classKey' => $k, 'period' => $per, 'studentId' => $id, 'status' => 'L', 'by' => $u->username, 'at' => $t];
    foreach (jsKeys_($excM) as $id) if (isset($ids[$id])) $rows[] = (object)['date' => $date, 'classKey' => $k, 'period' => $per, 'studentId' => $id, 'status' => 'E', 'by' => $u->username, 'at' => $t];
    $prevA = []; foreach (read_('Periods') as $r) if ($r->date === $date && $r->classKey === $k && $r->period === $per && $r->status === 'A') $prevA[$r->studentId] = 1;
    /* تصحيح خطأ المعلم (طلب المستخدم 2026-12-14): طالب رُصد غائباً ثم أُعيد «حاضراً» = الرصد كان خطأً،
     * فيُحذف أثره بدل اعتباره «متأخراً عن الحصة» (سلوك) أو «متأخراً صباحاً». «متأخر» تبقى تعني حضر متأخراً. */
    $fixP = []; $fixPA = 0;
    foreach ($ids as $id => $_) if (!isset($absent[$id]) && !isset($lateM[$id]) && !isset($excM[$id])) $fixP[$id] = 1;
    $roles = []; foreach (read_('Users') as $x) $roles[$x->username] = $x->role;
    $dA = []; foreach (read_('Daily') as $r) if ($r->date === $date && $r->status === 'A') $dA[$r->studentId] = $r;
    $selfD = function ($id) use ($dA, $roles, $u, $prevA, $per) { $r = $dA[$id] ?? null; return $r && $per === '1' && (($roles[$r->by] ?? '') === 'teacher' || ($r->by === $u->username && isset($prevA[$id]))); };
    rewrite_('Periods', $rows);
    if ($per !== '1') {
      $pa = read_('PeriodAbs'); $chg = false; $hhmm = hhmm_(); $ps = periodStart_($date, $per);
      $st0 = hm2_($ps);
      foreach (jsKeys_($absent) as $id) {
        if (!isset($ids[$id])) continue;
        $ex = first_($pa, function ($r) use ($date, $k, $per, $id) { return $r->date === $date && $r->classKey === $k && $r->period === $per && $r->studentId === $id; });
        if (!$ex) { $pa[] = (object)['date' => $date, 'classKey' => $k, 'period' => $per, 'studentId' => $id, 'teacher' => $u->username, 'start' => $st0, 'back' => '', 'at' => $t]; $chg = true; }
        elseif (truthy_($ex->back)) { $ex->back = ''; $chg = true; }
      }
      $n0 = count($pa);
      $pa = af_($pa, function ($r) use ($date, $k, $per, $fixP, $dA) { return !($r->date === $date && $r->classKey === $k && $r->period === $per && isset($fixP[$r->studentId]) && !isset($dA[$r->studentId]) && !truthy_($r->excuse ?? '')); });
      if (count($pa) !== $n0) { $chg = true; $fixPA = $n0 - count($pa); }
      foreach ($pa as $r) if ($r->date === $date && $r->classKey === $k && $r->period === $per && !isset($absent[$r->studentId]) && !truthy_($r->back ?? '')) { $r->back = $hhmm; $chg = true; }
      if ($chg) rewrite_('PeriodAbs', $pa);
    }
    if ($per === '1') {
      $dd = read_('Daily'); $addA = false;
      foreach (jsKeys_($absent) as $id) {
        if (isset($ids[$id]) && !any_($dd, function ($r) use ($date, $id) { return $r->date === $date && $r->studentId === $id; })) { $dd[] = (object)['date' => $date, 'studentId' => $id, 'classKey' => $k, 'status' => 'A', 'by' => $u->username, 'at' => $t]; $addA = true; }
      }
      if ($addA) rewrite_('Daily', $dd);
    }
    $late = 0; $daily = read_('Daily'); $conv = [];
    $n0 = count($daily);
    $daily = af_($daily, function ($r) use ($date, $k, $fixP, $selfD) { return !($r->date === $date && $r->classKey === $k && $r->status === 'A' && isset($fixP[$r->studentId]) && $selfD($r->studentId)); });
    $fixed = $n0 - count($daily); if ($fixed) rewrite_('Daily', $daily);
    foreach ($daily as $r) {
      if ($r->date === $date && $r->classKey === $k && $r->status === 'A' && isset($ids[$r->studentId]) && !isset($absent[$r->studentId])) {
        if (!isset($excM[$r->studentId])) $r->prev = 'A:' . $r->by; // يُحفظ راصد الغياب الأصلي ليُعاد إن أُرجع الطالب غائباً
        $r->status = isset($excM[$r->studentId]) ? 'E' : 'L'; $r->by = $u->username; $r->at = $t; $late++;
        if ($r->status === 'L') $conv[] = $r->studentId;
      }
    }
    if ($late) rewrite_('Daily', $daily);
    if ($conv && empty($GLOBALS['NO_LATE_AUTO'])) lateAuto_($conv, $u->username);
    $fixed += revertConv_($date, $k);
    $pr = af_(read_('PeriodRounds'), function ($r) use ($date, $k, $per) { return !($r->date === $date && $r->classKey === $k && $r->period === $per); });
    $pr[] = (object)['date' => $date, 'classKey' => $k, 'period' => $per, 'by' => $u->username, 'at' => $t];
    rewrite_('PeriodRounds', $pr);
    return ['ok' => true, 'late' => $late, 'fixed' => $fixed + $fixPA];
  });
}

/* إرجاع «متأخر» الناتج عن خطأ (طلب المستخدم 2026-12-18): الغائب يومياً الذي سُجّل حاضراً بالخطأ في صفحة الحصة
 * فتحوّل غيابه اليومي إلى «متأخر» ثم أُعيد غائباً، فصار غائباً في كل حصص يومه: يعود غيابه اليومي كما كان،
 * ويُحذف ما أضافه سلّم التأخر تلقائياً في تلك اللحظة (إجراء + إحالات مفتوحة). يُستدعى داخل القفل. */
function revertConv_($date, $k = null) {
  $roles = []; foreach (read_('Users') as $x) $roles[$x->username] = $x->role;
  $rp = []; foreach (read_('PeriodRounds') as $r) if ($r->date === $date) $rp[$r->classKey][str_($r->period)] = 1;
  $st = []; foreach (read_('Periods') as $r) if ($r->date === $date) $st[$r->studentId][str_($r->period)] = $r->status;
  $daily = read_('Daily'); $hit = [];
  foreach ($daily as $r) {
    if ($r->date !== $date || $r->status !== 'L' || ($k !== null && $r->classKey !== $k)) continue;
    $mk = str_($r->prev ?: ''); $byRole = $roles[$r->by] ?? '';
    if (!(strpos($mk, 'A:') === 0 || ($mk === '' && $byRole === 'teacher'))) continue; // تحويل من صفحة الحصة فقط، لا تأخر البوابة
    // غائب في كل الحصص المرصودة لفصله ذلك اليوم = لم يحضر أصلاً، فالتحويل إلى «متأخر» كان خطأً
    $per = $rp[$r->classKey] ?? []; $ss = $st[$r->studentId] ?? [];
    if (!$per) continue;
    $all = true; foreach ($per as $pp => $_) if (($ss[$pp] ?? '') !== 'A') { $all = false; break; }
    if (!$all) continue;
    $hit[] = ['id' => $r->studentId, 'by' => $r->by, 'at' => $r->at];
    $orig = strpos($mk, 'A:') === 0 ? substr($mk, 2) : '';
    $r->status = 'A'; $r->prev = ''; $r->by = $orig; // سجلات قديمة بلا علامة: الراصد الأصلي غير معروف
  }
  if (!$hit) return 0;
  rewrite_('Daily', $daily);
  $acts = read_('Actions'); $gone = []; $n0 = count($acts);
  $acts = af_($acts, function ($a) use ($hit, &$gone) {
    foreach ($hit as $h) if ($a->studentId === $h['id'] && $a->by === $h['by'] && $a->at === $h['at']) { $gone[] = $a; return false; }
    return true;
  });
  if (count($acts) !== $n0) {
    rewrite_('Actions', $acts);
    $refs = read_('Referrals'); $m0 = count($refs);
    $refs = af_($refs, function ($x) use ($gone) {
      if ($x->status !== 'open') return true;
      foreach ($gone as $a) {
        $t = str_($a->action ?: ''); $tg = strpos($t, ACT_TO_DEPUTY . ' – ') === 0 ? 'deputy' : (strpos($t, ACT_TO_COUNSELOR . ' – ') === 0 ? 'counselor' : '');
        if ($tg && $x->studentId === $a->studentId && $x->target === $tg && $x->by === $a->by && $x->date === $a->date && str_($x->reason) === substr($t, strpos($t, ' – ') + strlen(' – '))) return false;
      }
      return true;
    });
    if (count($refs) !== $m0) rewrite_('Referrals', $refs);
  }
  global $_cache; unset($_cache['_stats_' . today_()]);
  return count($hit);
}
/* إصلاح الحالات السابقة مرة واحدة: آخر 14 يوماً */
function revertConvOnce_() {
  if (propGet_('RV_CONV1') === '1') return;
  withLock_(function () { for ($i = 0; $i <= 14; $i++) revertConv_(addDays_(today_(), -$i)); });
  propSet_('RV_CONV1', '1');
}

/* ---------- التنبيهات ---------- */
function backfillP1_() {
  global $_cache;
  if (propGet_('BF_P1') === '1') return;
  withLock_(function () {
    $per = read_('Periods'); $dd = read_('Daily'); $rounds = read_('PeriodRounds'); $has = []; $later = []; $add = 0;
    foreach ($dd as $r) $has[$r->date . '|' . $r->studentId] = 1;
    $abs = []; foreach ($per as $r) if ($r->status === 'A') $abs[$r->date . '|' . $r->classKey . '|' . $r->period . '|' . $r->studentId] = 1;
    foreach ($rounds as $r) if (num_($r->period) > 1) $later[$r->date . '|' . $r->classKey][] = str_($r->period);
    foreach ($per as $r) {
      if ($r->status !== 'A' || str_($r->period) !== '1' || isset($has[$r->date . '|' . $r->studentId])) continue;
      $ls = $later[$r->date . '|' . $r->classKey] ?? [];
      if (any_($ls, function ($pp) use ($r, $abs) { return !isset($abs[$r->date . '|' . $r->classKey . '|' . $pp . '|' . $r->studentId]); })) continue;
      $dd[] = (object)['date' => $r->date, 'studentId' => $r->studentId, 'classKey' => $r->classKey, 'status' => 'A', 'by' => $r->by, 'at' => $r->at]; $has[$r->date . '|' . $r->studentId] = 1; $add++;
    }
    if ($add) rewrite_('Daily', $dd);
  });
  propSet_('BF_P1', '1');
  unset($_cache['_stats_' . today_()]);
}
/* ---------- الغياب المنسي (طلب المستخدم 2026-12-11) ----------
 * الطالب الغائب في كل الحصص المرصودة لفصله في يوم (حصتان مرصودتان على الأقل) ولا يوجد له أي رصد يومي
 * (غياب/تأخر/استئذان) = غائب يوماً كاملاً نسي الإداري تغييبه.
 * اليوم الحالي يُحسب مباشرة (fdOn_)، والأيام المنتهية يُكتب غيابها في Daily مرة واحدة لكل يوم (fdSweep_)
 * حتى يدخل في التنبيهات والتقارير وملف الطالب، ويستطيع الإداري تعديله بعد ذلك دون أن يُعاد. */
const FD_BY = 'تلقائي – غائب عن جميع الحصص';
const FD_FIRST = 4;   // عدد الحصص الأولى التي يُحكم بها على غياب اليوم الكامل
const FD2_FROM = '2026-12-21';   // بداية قاعدة مدرستي (حضور أقل من النصف)
const FD_BACKFILL = true; // true: أول تشغيل يحتسب الأيام السابقة أيضاً، false: من يوم النشر فقط
function fdScan_($from, $to, $only2 = false) {
  $inR = function ($d) use ($from, $to) { return strcmp($d, $from) >= 0 && strcmp($d, $to) <= 0; };
  $rounds = []; foreach (read_('PeriodRounds') as $r) if ($inR($r->date)) $rounds[$r->date . '|' . $r->classKey][str_($r->period)] = 1;
  $has = []; foreach (read_('Daily') as $r) if ($inR($r->date)) $has[$r->date . '|' . $r->studentId] = 1;
  $abs = []; $other = []; $absE = [];
  foreach (read_('Periods') as $r) {
    if (!$inR($r->date)) continue;
    $kk = $r->date . '|' . $r->studentId;
    if ($r->status === 'A' || $r->status === 'E') $absE[$kk][$r->classKey][str_($r->period)] = 1;
    if ($r->status === 'A') $abs[$kk][$r->classKey][str_($r->period)] = 1; elseif ((int)$r->period <= FD_FIRST) $other[$kk] = 1;
  }
  /* عدد حصص كل فصل في كل يوم من أيام الأسبوع (من الجدول) لقاعدة مدرستي */
  $sch = []; foreach (read_('Schedule') as $r) $sch[str_($r->day) . '|' . $r->classKey][str_($r->period)] = 1;
  $sm = studentMap_(); $out = []; $done = [];
  foreach ($abs as $kk => $byC) {
    if (isset($has[$kk]) || isset($other[$kk])) continue;
    [$d, $id] = explode('|', $kk, 2);
    $s = $sm[$id] ?? null; if (!$s) continue;
    $k = $s->classKey; $rp = $rounds[$d . '|' . $k] ?? []; $ap = $byC[$k] ?? [];
    /* قاعدة المستخدم 2026-12-19: غائب في الحصص الأربع الأولى = غائب يوماً كاملاً، ولو بقيت حصة منها لم تُرصد
     * (يكفي رصد 3 من الأربع وكلها غائب). ما بعد الحصة الرابعة لا يؤثر (طلب المستخدم). */
    $first = 0; $all = true;
    foreach ($rp as $pp => $_) if ((int)$pp <= FD_FIRST) { $first++; if (!isset($ap[$pp])) { $all = false; break; } }
    if ($all && $first >= FD_FIRST - 1) { if (!$only2) $out[] = ['date' => $d, 'studentId' => $id, 'classKey' => $k]; $done[$kk] = 1; }
  }
  /* قاعدة مدرستي (طلب المستخدم 2026-12-26): بعد رصد جميع حصص الفصل في اليوم، الطالب الذي حضر أقل من نصفها
   * (غائب أو غائب بعذر في أكثر من نصف الحصص) = غائب يوماً كاملاً، كما في «الطلاب الغائبون كامل اليوم» في مدرستي.
   * تُطبَّق من FD2_FROM (قبله كانت قراءة مدرستي معطلة). يبقى ما رصده الإداري يومياً (غياب/تأخر/استئذان) كما هو. */
  foreach ($absE as $kk => $byC) {
    if (isset($has[$kk]) || isset($done[$kk])) continue;
    [$d, $id] = explode('|', $kk, 2);
    if (strcmp($d, FD2_FROM) < 0) continue;
    $s = $sm[$id] ?? null; if (!$s) continue;
    $k = $s->classKey; $rp = $rounds[$d . '|' . $k] ?? []; $ap = $byC[$k] ?? [];
    $need = $sch[(wday_($d) + 1) . '|' . $k] ?? [];
    if (!$need || array_diff_key($need, $rp)) continue;   // لم تُرصد كل حصص الفصل بعد
    $tot = count($rp); $nA = count(array_intersect_key($ap, $rp));
    if ($tot >= 2 && ($tot - $nA) * 2 < $tot) $out[] = ['date' => $d, 'studentId' => $id, 'classKey' => $k];
  }
  return $out;
}
function fdOn_($date) {
  global $_cache;
  $ck = '_fd_' . $date; $last = propGet_('FD_LAST');
  if ($last !== null && $last !== '' && strcmp($date, $last) <= 0) return [];
  if (!isset($_cache[$ck])) { $m = []; foreach (fdScan_($date, $date) as $x) $m[$x['studentId']] = $x['classKey']; $_cache[$ck] = $m; }
  return $_cache[$ck];
}
function fdSweep_() {
  global $_cache;
  $t = today_(); $y = addDays_($t, -1); $last = propGet_('FD_LAST');
  if (($last === null || $last === '') && !FD_BACKFILL) { propSet_('FD_LAST', $y); return; }
  /* مرة واحدة: قاعدة مدرستي للأيام المنتهية من FD2_FROM (الأيام التي سبق احتسابها بالقاعدة القديمة) */
  if (propGet_('FD2_DONE') !== '1' && $last !== null && $last !== '' && strcmp($last, FD2_FROM) >= 0) {
    withLock_(function () use ($last) {
      $add = fdScan_(FD2_FROM, $last, true);
      if (!$add) return;
      $at = now_(); $dd = read_('Daily');
      foreach ($add as $x) $dd[] = (object)['date' => $x['date'], 'studentId' => $x['studentId'], 'classKey' => $x['classKey'], 'status' => 'A', 'by' => FD_BY, 'at' => $at, 'prev' => ''];
      rewrite_('Daily', $dd);
    });
    propSet_('FD2_DONE', '1');
    foreach (array_keys($_cache) as $k) if (strpos($k, '_fd_') === 0 || strpos($k, '_stats_') === 0) unset($_cache[$k]);
  }
  if ($last !== null && $last !== '' && strcmp($last, $y) >= 0) return;
  withLock_(function () use ($last, $y) {
    $from = ($last !== null && $last !== '') ? addDays_($last, 1) : '2000-01-01';
    $add = fdScan_($from, $y);
    if (!$add) return;
    $at = now_(); $dd = read_('Daily');
    foreach ($add as $x) $dd[] = (object)['date' => $x['date'], 'studentId' => $x['studentId'], 'classKey' => $x['classKey'], 'status' => 'A', 'by' => FD_BY, 'at' => $at, 'prev' => ''];
    rewrite_('Daily', $dd);
  });
  propSet_('FD_LAST', $y);
  foreach (array_keys($_cache) as $k) if (strpos($k, '_fd_') === 0 || strpos($k, '_stats_') === 0) unset($_cache[$k]);
}
function permitList_() {
  global $_cache;
  if (isset($_cache['_permit'])) return $_cache['_permit'];
  $t = today_(); $start = termOf_($t)['start'] ?: '2000-01-01'; $sd = studyDays_(clampStart_($start), $t); $idx = []; $m = []; $names = userNames_();
  foreach ($sd as $i => $d) $idx[$d] = $i;
  foreach (read_('Daily') as $r) {
    if ($r->status !== 'E' || $r->prev === 'A' || !isset($idx[$r->date])) continue;
    $m[$r->studentId][] = ['date' => $r->date, 'time' => sl_(str_($r->at ?: ''), 11, 16), 'by' => ($names[$r->by] ?? '') ?: $r->by];
  }
  foreach ($m as $id => $L) { ssort_($L, function ($a, $b) { return strcmp($a['date'], $b['date']) < 0 ? -1 : 1; }); $m[$id] = $L; }
  return $_cache['_permit'] = ['m' => $m, 'idx' => $idx];
}
function permitRun_($L, $idx) { $run = 0; $best = 0; $prev = -9; foreach ($L as $x) { $run = ($idx[$x['date']] ?? null) === $prev + 1 ? $run + 1 : 1; $prev = $idx[$x['date']] ?? null; if ($run > $best) $best = $run; } return $best; }
const PERM_ACK_RE = '/^.استئذان. تنبيه كثرة الاستئذان .([0-9]+)./u';
function permAck_($u, $p) {
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $n = count(permitList_()['m'][$s->id] ?? []);
  append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $s->id, 'action' => '[استئذان] تنبيه كثرة الاستئذان (' . $n . ') – تم اتخاذ الإجراء', 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
  try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
  return ['ok' => true, 'n' => $n];
}
/* الإحالة التلقائية للوكيل والمرشد: الغياب المتكرر (3 أيام، 5 أيام، تجاوز النسبة) والتأخر المتتالي والتأخر في الانصراف (طلب المستخدم 2026-12-16) */
const AUTO_REF_ON = true;
function autoRefSweep_($force = false) {
  if (!AUTO_REF_ON) return 0;
  if (!$force) { try { if (kvGet_('AR_SWEEP')) return 0; kvPut_('AR_SWEEP', '1', 60); } catch (Throwable $e) {} }
  $S = settings_(); $lod = num_($S['orangeDays']); $lrd = num_($S['redDays']);
  $sfx = ' – أُحيل تلقائياً من النظام';
  $todo = [];
  $open = syncFollowUps_(); $st = stats_(today_()); $rf = read_('Referrals');
  $has = function ($id, $from, $needle) use ($rf) { return any_($rf, function ($r) use ($id, $from, $needle) { return $r->studentId === $id && $r->target === 'deputy' && strcmp($r->date, $from) >= 0 && ($needle === '' || idx_(str_($r->reason ?: ''), $needle) >= 0); }); };
  $ddm = depDates_(null);
  foreach (students_() as $s) {
    $f = $open[$s->id] ?? null; $x = $st[$s->id] ?? [];
    if ($f) {
      $why = $f->level === 'red' ? 'متغيب ' . $lrd . ' أيام فأكثر' : ($f->level === 'orange' ? 'متغيب ' . $lod . ' أيام فأكثر' : 'تجاوز نسبة الغياب ' . num_($S['pctLimit']) . '%');
      if (!$has($s->id, $f->openedOn ?: '', $why)) $todo[] = [$s, 'A', $why . ' (غياب ' . (($x['absent'] ?? 0) ?: 0) . ' أيام، النسبة ' . (($x['pct'] ?? 0) ?: 0) . '%)' . $sfx];
    }
    $rn = (($x['lateRunN'] ?? 0) ?: 0);
    if ($rn >= $lod && !$has($s->id, $x['lateRunFrom'], '')) $todo[] = [$s, 'A', 'متأخر ' . $rn . ' أيام متتالية (من ' . $x['lateRunFrom'] . ' إلى ' . $x['lateRunTo'] . ')' . $sfx];
    if (!empty($ddm[$s->id])) {
      $ds = array_map('strval', array_keys($ddm[$s->id])); sort($ds, SORT_STRING); $n = count($ds); $lst = $ds[$n - 1];
      if ($n >= $lod && !$has($s->id, $lst, '')) $todo[] = [$s, 'A', 'تأخر في الانصراف ' . $n . ' مرات (آخرها ' . $lst . ')' . $sfx];
    }
  }
  if (!$todo) return 0;
  withLock_(function () use ($todo) {
    $t = today_(); $at = now_(); $A = []; $R = [];
    foreach ($todo as $q) {
      [$s, $kind, $why] = $q;
      $A[] = toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_DEPUTY . ' – ' . $why, 'by' => 'النظام', 'at' => $at, 'kind' => $kind]);
      $A[] = toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_COUNSELOR . ' – ' . $why, 'by' => 'النظام', 'at' => $at, 'kind' => $kind]);
      $d = newRef_($t, $s->id, 'deputy', '', 'النظام', $why); $d->kind = $kind; $R[] = $d;
      $c = newRef_($t, $s->id, 'counselor', counselorsFor_($s->classKey), 'النظام', $why); $c->kind = $kind; $R[] = $c;
    }
    append_('Actions', $A);
    append_('Referrals', array_map(function ($r) { return toRow_('Referrals', $r); }, $R));
  });
  resetCache_();
  return count($todo);
}
function alerts_($u) {
  global $LEVEL_RANK;
  backfillP1_();
  try { autoRefSweep_(); } catch (Throwable $e) { error_log('[ghiyab] autoRefSweep: ' . $e->getMessage()); }
  $open = syncFollowUps_(); $st = stats_(today_()); $la = lastActions_(); $S = settings_(); $dr = openDepRefs_(); $rf = read_('Referrals');
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $list = [];
  foreach (students_() as $s) {
    $f = $open[$s->id] ?? null;
    if (!$f || !isset($sc[$s->classKey])) continue;
    $x = $st[$s->id] ?? [];
    $list[] = [
      'id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'phone' => $s->phone,
      'level' => $f->level, 'streak' => ($x['streak'] ?? 0) ?: 0, 'pct' => ($x['pct'] ?? 0) ?: 0, 'absent' => ($x['absent'] ?? 0) ?: 0,
      'ref' => ($dr[$s->id] ?? '') ?: '', 'hd' => any_($rf, function ($r) use ($s, $f) { return $r->studentId === $s->id && $r->target === 'deputy' && strcmp($r->date, $f->openedOn ?: '') >= 0; }), 'action' => isset($la[$s->id]) ? $la[$s->id]->action : '', 'suggest' => (($x['presentRun'] ?? 0) ?: 0) >= num_($S['regularDays']),
    ];
  }
  $lates = []; $lod = num_($S['orangeDays']); $lrd = num_($S['redDays']);
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey])) continue;
    $x = $st[$s->id] ?? [];
    $rn = (($x['lateRunN'] ?? 0) ?: 0);
    if ($rn < $lod) continue;
    $lates[] = ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'phone' => $s->phone, 'streak' => $rn, 'late' => ($x['late'] ?? 0) ?: 0, 'level' => $rn >= $lrd ? 'red' : 'orange', 'ref' => ($dr[$s->id] ?? '') ?: '',
      'from' => $x['lateRunFrom'], 'to' => $x['lateRunTo'], 'cur' => (($x['lateStreak'] ?? 0) >= $lod && $x['lateFrom'] === $x['lateRunFrom']) ? 1 : 0,
      'hd' => any_($rf, function ($r) use ($s, $x) { return $r->studentId === $s->id && $r->target === 'deputy' && strcmp($r->date, $x['lateRunFrom']) >= 0; })];
  }
  $ddm = depDates_(null);
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey]) || empty($ddm[$s->id])) continue;
    $ds = array_map('strval', array_keys($ddm[$s->id])); sort($ds, SORT_STRING); $n = count($ds); $lst = $ds[$n - 1];
    if ($n < $lod) continue;
    $lates[] = ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'phone' => $s->phone, 'streak' => $n, 'late' => $n, 'dep' => 1, 'to' => $lst, 'level' => $n >= $lrd ? 'red' : 'orange', 'ref' => ($dr[$s->id] ?? '') ?: '',
      'hd' => any_($rf, function ($r) use ($s, $lst) { return $r->studentId === $s->id && $r->target === 'deputy' && strcmp($r->date, $lst) >= 0; })];
  }
  ssort_($lates, function ($a, $b) { return $b['streak'] - $a['streak']; });
  ssort_($list, function ($a, $b) use ($LEVEL_RANK) { return ($LEVEL_RANK[$b['level']] - $LEVEL_RANK[$a['level']]) ?: ($b['pct'] - $a['pct']); });
  $pm = permitList_(); $perms = []; $pack = [];
  foreach (read_('Actions') as $r) { if (preg_match(PERM_ACK_RE, str_($r->action ?: ''), $m)) $pack[$r->studentId] = max($pack[$r->studentId] ?? 0, num_($m[1])); }
  foreach (students_() as $s) {
    $L = $pm['m'][$s->id] ?? null;
    if (!$L || !isset($sc[$s->classKey])) continue;
    $run = permitRun_($L, $pm['idx']);
    if ($run <= 3 && count($L) < 5) continue;
    if (count($L) <= ($pack[$s->id] ?? 0)) continue;
    $perms[] = ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'phone' => $s->phone, 'count' => count($L), 'run' => $run, 'last' => $L[count($L) - 1]['date']];
  }
  ssort_($perms, function ($a, $b) { return $b['count'] - $a['count']; });
  return ['list' => $list, 'pabs' => periodAbs_($u), 'pmiss' => pmiss_($u), 'lates' => $lates, 'perms' => $perms];
}
function setPAExcuse_($u, $p) {
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  if (!isMgr_($u) || depCls_($u)) stuOf_($u, $p);
  return withLock_(function () use ($u, $p) {
    $pa = read_('PeriodAbs'); $hit = 0;
    foreach ($pa as $r) if ($r->date === ($p['date'] ?? null) && $r->classKey === ($p['classKey'] ?? null) && $r->period === str_($p['period'] ?? null) && $r->studentId === ($p['id'] ?? null)) { $r->excuse = str_($p['excuse'] ?? ''); $r->exBy = $u->username; $hit = 1; }
    if (!$hit) err_('السجل غير موجود');
    rewrite_('PeriodAbs', $pa);
    if (truthy_($p['excuse'] ?? '') && idx_(str_($p['excuse']), 'بدون') < 0) append_('Actions', [toRow_('Actions', ['date' => $p['date'], 'studentId' => $p['id'], 'action' => 'غياب عن الحصة ' . str_($p['period']) . ' بعذر (' . str_($p['excuse']) . ') – بلا خصم', 'by' => $u->username, 'at' => now_(), 'kind' => 'B'])]);
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true];
  });
}
function missingStudents_($u) {
  mgr_($u);
  $out = []; $dc = depCls_($u);
  foreach (students_() as $s) {
    if ($dc && empty($dc[$s->classKey])) continue;
    $iss = [];
    if (preg_match('/[A-Za-z]/', $s->name ?: '')) $iss[] = 'الاسم بالإنجليزية';
    if (!preg_match('/^\d{10}$/', str_($s->id ?: ''))) $iss[] = 'رقم الهوية ناقص/غير صحيح';
    if (preg_replace('/\D/', '', str_($s->phone ?: '')) === '') $iss[] = 'لا يوجد جوال';
    if ($iss) $out[] = ['id' => $s->id, 'name' => $s->name, 'grade' => $s->grade, 'cls' => $s->cls, 'phone' => $s->phone ?: '', 'active' => true, 'label' => classInfo_($s->classKey)['label'], 'issues' => $iss];
  }
  return $out;
}
function markLate_($u, $p) {
  if (!(isMgr_($u) || $u->role === 'staff' || $u->role === 'late')) err_('غير مسموح');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب خارج صلاحيتك');
  $date = evDate_($u, $p); $past = $date !== today_();
  if (!canRecU_($u, $date)) err_('اليوم ليس يوماً دراسياً');
  if (!$past && recClosed_($u, $date)) err_('انتهى وقت رصد التأخر (حتى الساعة 2 ظهراً)');
  return withLock_(function () use ($u, $p, $s, $date) {
    $d = read_('Daily'); $row = first_($d, function ($r) use ($date, $s) { return $r->date === $date && $r->studentId === $s->id; }); $t = now_();
    if (truthy_($p['undo'] ?? '')) {
      $d = af_($d, function ($r) use ($date, $s) { if (!($r->date === $date && $r->studentId === $s->id && $r->status === 'L')) return true; if ($r->prev === 'A' || $r->prev === 'E') { $r->status = $r->prev; $r->prev = ''; return true; } return false; });
    } elseif ($row) { if ($row->status === 'A' || $row->status === 'E') $row->prev = $row->status; $row->status = 'L'; $row->by = $u->username; $row->at = $t; }
    else { append_('Daily', [toRow_('Daily', ['date' => $date, 'studentId' => $s->id, 'classKey' => $s->classKey, 'status' => 'L', 'by' => $u->username, 'at' => $t])]); $d = null; }
    if ($d !== null) rewrite_('Daily', $d);
    if (!truthy_($p['undo'] ?? '')) lateAuto_([$s->id], $u->username, $date);
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true, 'time' => truthy_($p['undo'] ?? '') ? '' : sl_($t, 11, 16)];
  });
}
function lateList_($u, $p) {
  $k = $p['classKey'] ?? null;
  if (!canSee_($u, $k)) err_('لا تملك صلاحية على هذا الفصل');
  $date = evDate_($u, $p); $m = [];
  foreach (read_('Daily') as $r) if ($r->date === $date && $r->classKey === $k) $m[$r->studentId] = $r;
  $list = [];
  foreach (students_() as $s) if ($s->classKey === $k) { $r = $m[$s->id] ?? null; $list[] = ['id' => $s->id, 'name' => $s->name, 'st' => $r && truthy_($r->status) ? $r->status : '', 'time' => $r && $r->status === 'L' ? sl_(str_($r->at ?: ''), 11, 16) : '']; }
  ssort_($list, function ($a, $b) { return strcmp($a['name'], $b['name']) < 0 ? -1 : 1; });
  return ['studyDay' => canRecU_($u, $date), 'list' => $list];
}

/* أسماء الطلاب خلف رقم في خريطة «الغياب/التأخر بين الحصص» بالرئيسية (طلب المستخدم 2026-12-19)
   نفس شروط dash_: آخر 28 يوماً، الغائب يوماً كاملاً لا يُحسب، ضمن نطاق المستخدم */
function heatList_($u, $p) {
  $date = pdate_($p); $w = (int)($p['w'] ?? -1); $pi = (int)($p['p'] ?? -1); $st = ($p['s'] ?? 'A') === 'L' ? 'L' : 'A';
  if ($w < 0 || $w > 4 || $pi < 0 || $pi > 6) err_('خانة غير صحيحة');
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $stu = []; foreach (students_() as $s) if (isset($sc[$s->classKey])) $stu[$s->id] = $s;
  $hs = addDays_($date, -28);
  $dayAbs = []; foreach (read_('Daily') as $r) if ($r->status === 'A' && strcmp($r->date, $hs) >= 0) $dayAbs[$r->date . '|' . $r->studentId] = 1;
  foreach (fdOn_($date) as $id => $fk) $dayAbs[$date . '|' . $id] = 1;
  $out = [];
  foreach (read_('Periods') as $r) {
    if ($r->status !== $st || strcmp($r->date, $hs) < 0 || !isset($stu[$r->studentId]) || isset($dayAbs[$r->date . '|' . $r->studentId])) continue;
    if (wday_($r->date) !== $w || (int)num_($r->period) - 1 !== $pi) continue;
    $s = $stu[$r->studentId];
    $out[] = ['id' => $s->id, 'name' => $s->name, 'cls' => classInfo_($s->classKey)['label'], 'date' => $r->date];
  }
  ssort_($out, function ($a, $b) { $c = strcmp($b['date'], $a['date']); return $c ?: strcmp($a['name'], $b['name']); });
  return ['list' => $out];
}
