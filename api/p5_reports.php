<?php
/* تقارير الحالات، السجل الشامل، توزيع الوكلاء، تقرير المعلمين، مطابقة حضوري */

function cases_($u, $p) {
  global $GRADE_NAMES;
  if ($u->role === 'teacher' || $u->role === 'staff') err_('هذا التقرير للوكيل والمرشد والمدير');
  $pk = $p['caseKind'] ?? ''; $ck = $pk === 'A' ? 'A' : ($pk === 'C' ? 'C' : 'B'); $per = truthy_($p['per'] ?? '') ? $p['per'] : 'week'; $R = range_($per, $p);
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $stu = []; foreach (students_() as $s) if (isset($sc[$s->classKey])) $stu[$s->id] = $s;
  $names = userNames_(); $users = read_('Users'); $cref = af_(read_('Referrals'), function ($x) { return $x->target === 'counselor'; });
  $list = [];
  foreach (read_('Referrals') as $r) {
    if (!($r->kind === $ck && $r->target === 'deputy' && isset($stu[$r->studentId]) && strcmp($r->date, $R['from']) >= 0 && strcmp($r->date, $R['to']) <= 0)) continue;
    $s = $stu[$r->studentId];
    $list[] = ['date' => $r->date, 'name' => $s->name, 'grade' => $s->grade, 'label' => classInfo_($s->classKey)['label'], 'reason' => $r->reason, 'target' => $r->target,
      'targetName' => $r->target === 'deputy' ? 'الوكيل' : 'المرشد الطلابي', 'resp' => refResp_($r, $names, $users, $s->classKey), 'by' => ($names[$r->by] ?? '') ?: $r->by, 'status' => $r->status, 'note' => refNote_($r->note), 'toC' => any_($cref, function ($c) use ($r) { return $c->studentId === $r->studentId && strcmp($c->date, $r->date) >= 0; })];
  }
  $cmp = function ($a, $b) { return strcmp($a['date'], $b['date']) < 0 ? -1 : (strcmp($a['date'], $b['date']) > 0 ? 1 : $a['grade'] - $b['grade']); };
  ssort_($list, $cmp);
  if ($ck === 'A') {
    $have = []; foreach ($list as $x) $have[$x['name'] . $x['label']] = 1;
    $stA = stats_(today_());
    foreach (jsKeys_($stu) as $id) {
      $s = $stu[$id]; $x = $stA[$id] ?? null; $lb = classInfo_($s->classKey)['label'];
      if (!$x || $x['level'] === '' || $x['lastAbs'] === '' || strcmp($x['lastAbs'], $R['from']) < 0 || strcmp($x['lastAbs'], $R['to']) > 0 || isset($have[$s->name . $lb])) continue;
      $list[] = ['date' => $x['lastAbs'], 'name' => $s->name, 'grade' => $s->grade, 'label' => $lb, 'reason' => 'غياب بدون عذر (' . $x['absent'] . ' أيام – ' . str_($x['pct']) . '%)', 'target' => 'deputy', 'targetName' => 'الوكيل',
        'resp' => refResp_(['target' => 'deputy'], $names, $users, $s->classKey), 'by' => 'النظام', 'status' => 'open', 'note' => '', 'toC' => false];
    }
    ssort_($list, $cmp);
  }
  $grades = [];
  for ($g = 1; $g <= 6; $g++) $grades[] = ['name' => $GRADE_NAMES[$g], 'n' => cnt_($list, function ($x) use ($g) { return $x['grade'] === $g; })];
  $students = []; foreach ($list as $x) $students[$x['name'] . $x['label']] = 1;
  return [
    'kind' => $per, 'caseKind' => $ck, 'title' => $ck === 'B' ? 'تقرير الحالات السلوكية' : ($ck === 'C' ? 'تقرير حالات الضعف الدراسي' : 'تقرير حالات المواظبة'), 'from' => $R['from'], 'to' => $R['to'],
    'term' => $R['T'] ? ['n' => $R['T']['n'], 'name' => $R['T']['name']] : null, 'weekFrom' => weekNo_($R['from']), 'list' => $list, 'grades' => $grades,
    'total' => count($list), 'open' => cnt_($list, function ($x) { return $x['status'] === 'open'; }),
    'toDeputy' => cnt_($list, function ($x) { return $x['target'] === 'deputy'; }), 'toCounselor' => cnt_($list, function ($x) { return $x['toC']; }),
    'studentsCount' => count($students), 'terms' => terms_(), 'settings' => settings_(),
  ];
}

function dupAct_() {
  $seen = [];
  return function ($a) use (&$seen) {
    $t = str_($a->action ?: '');
    if (!preg_match('/^\[مواظبة\] (تأكيد غياب|استئذان)/u', $t)) return true;
    if (isset($seen[$t])) return false;
    $seen[$t] = 1; return true;
  };
}
function firstDep_($users, $classKey) { return first_($users, function ($x) use ($classKey) { if (!($x->role === 'deputy' && $x->active !== '0')) return false; $g = depCls_($x); return !$g || !empty($g[$classKey]); }); }
function studentRecord_($u, $p) {
  global $GRADE_NAMES;
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey) || $u->role === 'teacher') err_('الطالب غير موجود أو خارج صلاحيتك');
  $t = today_(); $T = termOf_($t); $start = $T['start'] ?: '2000-01-01'; $x = stats_($t)[$s->id] ?? (object)[]; $names = userNames_(); $users = read_('Users');
  $days = [];
  foreach (read_('Daily') as $r) if ($r->studentId === $s->id && strcmp($r->date, $start) >= 0 && strcmp($r->date, $t) <= 0 && $r->status !== 'P') {
    if (!isset($days[$r->date])) $days[$r->date] = (object)['date' => $r->date, 'day' => '', 'periods' => []];
    $days[$r->date]->day = $r->status; if ($r->status === 'E' && $r->prev === 'A') $days[$r->date]->exAbs = true;
  }
  foreach (read_('Periods') as $r) {
    if ($r->studentId !== $s->id || strcmp($r->date, $start) < 0 || strcmp($r->date, $t) > 0 || $r->status !== 'A') continue;
    if (!isset($days[$r->date])) $days[$r->date] = (object)['date' => $r->date, 'day' => '', 'periods' => []];
    $days[$r->date]->periods[] = ['p' => num_($r->period), 'by' => ($names[$r->by] ?? '') ?: $r->by];
  }
  $dk = array_map('strval', array_keys($days)); sort($dk, SORT_STRING);
  $att = array_map(function ($d) use ($days) { $o = $days[$d]; $pp = $o->periods; ssort_($pp, function ($a, $b) { return $a['p'] - $b['p']; }); $o->periods = $pp; return $o; }, $dk);
  $rf = af_(read_('Referrals'), function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'deputy'; });
  ssort_($rf, function ($a, $b) { return strcmp($a->date, $b->date) < 0 ? -1 : 1; });
  $refs = array_map(function ($r) use ($names, $users, $s) { return ['date' => $r->date, 'kind' => $r->kind, 'reason' => $r->reason, 'targetName' => $r->target === 'deputy' ? 'الوكيل' : 'المرشد الطلابي', 'resp' => refResp_($r, $names, $users, $s->classKey), 'by' => ($names[$r->by] ?? '') ?: $r->by, 'status' => $r->status, 'note' => refNote_($r->note)]; }, $rf);
  $acts = array_map(function ($a) use ($names) { return ['date' => $a->date, 'at' => $a->at ?: $a->date, 'action' => $a->action, 'by' => ($names[$a->by] ?? '') ?: $a->by, 'kind' => $a->kind ?: actKind_(explode(' – ', $a->action)[0])]; }, af_(af_(read_('Actions'), function ($a) use ($s) { return $a->studentId === $s->id; }), dupAct_()));
  foreach (read_('Referrals') as $r) if ($r->studentId === $s->id && $r->target === 'counselor' && $r->status === 'done' && truthy_($r->note)) $acts[] = ['date' => sl_(str_($r->doneAt ?: $r->date), 0, 10), 'at' => $r->doneAt ?: $r->date, 'action' => 'معالجة المرشد الطلابي – ' . $r->note, 'by' => ($names[$r->doneBy] ?? '') ?: $r->doneBy, 'kind' => $r->kind];
  ssort_($acts, function ($a, $b) { return strcmp($a['at'], $b['at']) < 0 ? -1 : (strcmp($a['at'], $b['at']) > 0 ? 1 : 0); });
  $dm = af_(read_('Dismissals'), function ($r) use ($s, $start, $t) { return $r->studentId === $s->id && strcmp($r->date, $start) >= 0 && strcmp($r->date, $t) <= 0; });
  ssort_($dm, function ($a, $b) { return strcmp($a->date, $b->date) < 0 ? -1 : 1; });
  $dism = array_map(function ($r) use ($names) { return ['date' => $r->date, 'time' => $r->time, 'mins' => $r->mins, 'note' => $r->note, 'by' => ($names[$r->by] ?? '') ?: $r->by]; }, $dm);
  $periodsMissed = 0; foreach ($att as $d) $periodsMissed += count($d->periods);
  $rounds = []; $prd = [];
  foreach (read_('AdminRounds') as $r) if ($r->classKey === $s->classKey) $rounds[$r->date] = 1;
  foreach (read_('PeriodRounds') as $r) if ($r->classKey === $s->classKey && strcmp($r->date, $start) >= 0) $prd[$r->date][] = num_($r->period);
  $skipped = 0;
  foreach ($att as $d) {
    if (!isset($rounds[$d->date]) || $d->day === 'A' || $d->day === 'E') continue;
    $ab = array_map(function ($q) { return $q['p']; }, $d->periods);
    if ($d->day === 'L') {
      $cand = af_($prd[$d->date] ?? [], function ($q) use ($ab) { return !in_array($q, $ab, true); }); sort($cand);
      if (!$cand) continue;
      $first = $cand[0];
      $skipped += cnt_($ab, function ($q) use ($first) { return $q > $first; });
      continue;
    }
    $skipped += count($ab);
  }
  $dep = firstDep_($users, $s->classKey);
  $cous = af_($users, function ($x) use ($s) { return $x->role === 'counselor' && $x->active !== '0' && in_array($s->classKey, scope_($x), true); });
  return [
    'id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'gradeName' => $GRADE_NAMES[$s->grade] ?? null, 'cls' => $s->cls, 'phone' => $s->phone,
    'term' => $T ? $T['name'] : '', 'stats' => $x, 'permits' => permitList_()['m'][$s->id] ?? [], 'dism' => $dism, 'pledges' => pledgesOf_($s->id), 'visits' => visitsOf_($s->id), 'attendance' => $att, 'periodsMissed' => $periodsMissed, 'skipped' => $skipped, 'referrals' => $refs, 'actions' => $acts,
    'counts' => ['B' => cnt_($refs, function ($r) { return $r['kind'] === 'B' && $r['targetName'] === 'الوكيل'; }), 'A' => cnt_($refs, function ($r) { return $r['kind'] === 'A' && $r['targetName'] === 'الوكيل'; })],
    'depU' => $dep ? ($dep->username ?: '') : '',
    'dep' => $dep ? ($dep->name ?: '') : '',
    'counselorU' => $cous ? ($cous[0]->username ?: '') : '',
    'counselor' => implode('، ', array_map(function ($x) { return $x->name; }, $cous)),
    'settings' => settings_(), 'today' => $t,
  ];
}

/* ---------- توزيع الوكلاء ---------- */
function absentToday_($username) {
  global $_cache;
  if (!isset($_cache['_absT'])) {
    $m = []; $t = today_();
    foreach (read_('TeacherAbsence') as $r) if ($r->date === $t && ($r->status ?: 'A') === 'A') $m[$r->teacher] = 1;
    $_cache['_absT'] = $m;
  }
  return !empty($_cache['_absT'][$username]);
}
function depStatic_($u) {
  $sp = parseSpec_($u->classes ?? ''); if (!$sp) return null;
  $all = allClasses_(); $m = [];
  foreach ($sp as $s) { if (preg_match('/^\d$/', $s)) { foreach ($all as $k) if (explode('-', $k)[0] === $s) $m[$k] = 1; } else $m[$s] = 1; }
  return $m;
}
function depCls_($u) {
  global $_cache;
  if (!$u || $u->role !== 'deputy') return null;
  $key = '_dc_' . $u->username;
  if (array_key_exists($key, $_cache)) return $_cache[$key];
  $m = depStatic_($u);
  if ($m && !absentToday_($u->username)) {
    foreach (read_('Users') as $x) {
      if ($x->role !== 'deputy' || $x->active === '0' || $x->username === $u->username || !absentToday_($x->username)) continue;
      $o = depStatic_($x);
      if ($o) foreach ($o as $k => $v) $m[$k] = 1;
    }
  }
  return ($_cache[$key] = $m);
}
function depGrades_($u) { $c = depCls_($u); if (!$c) return null; $g = []; foreach (jsKeys_($c) as $k) $g[explode('-', $k)[0]] = 1; return jsKeys_($g); }
function teacherCls_() { global $_cache; if (isset($_cache['_tcls'])) return $_cache['_tcls']; $m = []; foreach (read_('Schedule') as $r) $m[$r->teacher][$r->classKey] = 1; return ($_cache['_tcls'] = $m); }
function teacherGrades_() { global $_cache; if (isset($_cache['_tg'])) return $_cache['_tg']; $m = []; foreach (read_('Schedule') as $r) $m[$r->teacher][explode('-', $r->classKey)[0]] = 1; return ($_cache['_tg'] = $m); }
function myTeacher_($u, $t) { $c = depCls_($u); if (!$c) return true; $m = teacherCls_()[$t] ?? null; if (!$m) return $u->username === settings_()['eduDeputyUser']; foreach ($m as $k => $v) if (!empty($c[$k])) return true; return false; }
function depOwnsStu_($u, $sid) {
  $c = depCls_($u); if (!$c) return true;
  $sm = studentMap_(); $k = isset($sm[$sid]) ? $sm[$sid]->classKey : null; return !$k || !empty($c[$k]);
}
function actKindFor_($a, $k) { global $DEPUTY_ACTIONS, $BEHAVIOR_ACTIONS; return (truthy_($k) && in_array($a, $DEPUTY_ACTIONS, true) && in_array($a, $BEHAVIOR_ACTIONS, true)) ? $k : actKind_($a); }

function flagPeriod_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $per = str_(num_($p['period'] ?? null)); $k = str_($p['classKey'] ?? ''); $t = str_($p['teacher'] ?? ''); $kind = ($p['kind'] ?? '') === 'L' || ($p['kind'] ?? '') === 'N' ? $p['kind'] : '';
  if ($k === '' || $t === '') err_('بيانات الحصة ناقصة');
  return withLock_(function () use ($u, $date, $per, $k, $t, $kind) {
    $rows = af_(read_('TeacherFlags'), function ($r) use ($date, $per, $k) { return !($r->date === $date && $r->period === $per && $r->classKey === $k); });
    if ($kind !== '') $rows[] = (object)['date' => $date, 'teacher' => $t, 'period' => $per, 'classKey' => $k, 'kind' => $kind, 'by' => $u->username, 'at' => now_()];
    rewrite_('TeacherFlags', $rows);
    return ['ok' => true];
  });
}

function teacherReport_($u, $p) {
  eduOnly_($u);
  $per = truthy_($p['per'] ?? '') ? $p['per'] : 'week'; $R = range_($per, $p); $t0 = today_(); $to = strcmp($R['to'], $t0) < 0 ? $R['to'] : $t0;
  $T = $R['T'] ?: termOf_($R['from']); $days = strcmp($R['from'], $to) <= 0 ? studyDays_(clampStart_($R['from']), $to) : []; $base = ($T ? n0_($T['days']) : 0) ?: (count($days) ?: 1);
  $teachers = af_(read_('Users'), function ($x) { return $x->role === 'teacher' && $x->active !== '0'; });
  ssort_($teachers, function ($a, $b) { return localeCmp_($a->name, $b->name); });
  $dset = []; foreach ($days as $d) $dset[$d] = 1;
  $abs = []; foreach (read_('TeacherAbsence') as $r) if (isset($dset[$r->date])) $abs[$r->date][$r->teacher] = $r;
  $subs = []; foreach (read_('Substitutes') as $r) if (isset($dset[$r->date]) && truthy_($r->sub)) $subs[$r->date][$r->classKey . '|' . $r->period] = $r->sub;
  $done = []; foreach (read_('PeriodRounds') as $r) if (isset($dset[$r->date])) $done[$r->date . '|' . $r->classKey . '|' . $r->period] = 1;
  $flags = []; foreach (read_('TeacherFlags') as $r) if (isset($dset[$r->date])) { if (!isset($flags[$r->teacher])) $flags[$r->teacher] = ['L' => 0, 'N' => 0]; if (isset($flags[$r->teacher][$r->kind])) $flags[$r->teacher][$r->kind]++; }
  $byDay = []; $weekly = [];
  foreach (read_('Schedule') as $r) { $byDay[$r->day][] = $r; $weekly[$r->teacher] = ($weekly[$r->teacher] ?? 0) + 1; }
  $exp = []; $rec = []; $st = []; $sch = []; $wt = [];
  foreach ($days as $d) {
    $w = wday_($d); $n = periodsOn_($d); $dm = $d === $t0 ? dueMap_($d) : null; $A = $abs[$d] ?? []; $S = $subs[$d] ?? [];
    foreach ($A as $t => $ar) { $t = (string)$t; if (!isset($st[$t])) $st[$t] = ['A' => 0, 'AE' => 0, 'E' => 0, 'L' => 0, 'LM' => 0, 'X' => 0]; if ($ar->status === 'E') $st[$t]['E']++; elseif ($ar->status === 'L') { $st[$t]['L']++; $st[$t]['LM'] += lateMin_($d, $ar->time); } elseif ($ar->status === 'X') $st[$t]['X']++; else { $st[$t]['A']++; if (($ar->excuse ?? '') === '1') $st[$t]['AE']++; } }
    foreach (($byDay[str_($w + 1)] ?? []) as $r) {
      if (num_($r->period) > $n || ($dm !== null && empty($dm[num_($r->period)]))) continue;
      $sch[$r->teacher] = ($sch[$r->teacher] ?? 0) + 1;
      $key = $r->classKey . '|' . $r->period; $t = ($S[$key] ?? '') ?: (offP_($A[$r->teacher] ?? null, $d, $r->period) ? '' : $r->teacher);
      if ($t === '') continue;
      if (($S[$key] ?? '') !== '') $wt[$t] = ($wt[$t] ?? 0) + 1;
      $exp[$t] = ($exp[$t] ?? 0) + 1; if (isset($done[$d . '|' . $key])) $rec[$t] = ($rec[$t] ?? 0) + 1;
    }
  }
  $pc = function ($n) use ($base) { return jsRound_($n / $base * 1000) / 10; };
  $nd = count($days);
  $rows = array_map(function ($t) use ($st, $exp, $rec, $flags, $nd, $pc, $weekly, $sch, $wt) {
    $s = $st[$t->username] ?? ['A' => 0, 'AE' => 0, 'E' => 0, 'L' => 0, 'LM' => 0, 'X' => 0]; $pres = max(0, $nd - $s['A'] - $s['E']); $e = $exp[$t->username] ?? 0; $r = $rec[$t->username] ?? 0; $f = $flags[$t->username] ?? ['L' => 0, 'N' => 0];
    return ['u' => $t->username, 'name' => sn_($t->name), 'present' => $pres, 'presentPct' => $pc($pres), 'absent' => $s['A'], 'absentPct' => $pc($s['A']), 'absEx' => $s['AE'], 'absExPct' => $pc($s['AE']), 'absNo' => $s['A'] - $s['AE'], 'absNoPct' => $pc($s['A'] - $s['AE']), 'excused' => $s['E'], 'excusedPct' => $pc($s['E']), 'weekly' => $weekly[$t->username] ?? 0, 'sched' => $sch[$t->username] ?? 0, 'expected' => $e, 'wait' => $wt[$t->username] ?? 0, 'recorded' => $r, 'recPct' => $e ? jsRound_($r / $e * 1000) / 10 : 0, 'late' => $f['L'], 'noshow' => $f['N'], 'lateDays' => $s['L'], 'lateMin' => $s['LM'], 'early' => $s['X']];
  }, $teachers);
  return ['kind' => $per, 'title' => 'تقرير المعلمين', 'from' => $R['from'], 'to' => $R['to'], 'term' => $T ? ['n' => $T['n'], 'name' => $T['name']] : null, 'weekFrom' => weekNo_($R['from']), 'studyDays' => $nd, 'base' => $base, 'rows' => $rows, 'terms' => terms_(), 'settings' => settings_()];
}

function isEdu_($u) { return (bool)$u && ($u->role === 'admin' || $u->role === 'principal' || $u->role === 'viewer' || ($u->role === 'deputy' && $u->username === settings_()['eduDeputyUser'])); }
function eduOnly_($u) { if (!isEdu_($u)) err_('تقارير المعلمين ومساءلاتهم لـ' . settings_()['eduDeputyTitle'] . ' والمدير ومسؤول النظام فقط'); }
function lateMin_($date, $time) { $a = hm_($time); $s = periodStart_($date, 1); if ($a === null || $s === null) return 0; return max(0, $a - ($s - 15)); }
function fmtHM_($m) { if ($m === null) return ''; return (int)floor($m / 60) . ':' . pad2_($m % 60); }

function matchNid_($u, $p) {
  mgr_($u);
  $users = read_('Users'); $learn = [];
  $nm = function ($s) { $s = preg_replace('/^\s*(أ|د)\.\s*/u', '', str_($s ?: ''), 1); $s = preg_replace('/[إأآ]/u', 'ا', $s); $s = str_replace('ة', 'ه', $s); $s = str_replace('ى', 'ي', $s); return array_values(array_filter(preg_split('/\s+/u', $s), function ($w) { return $w !== '' && $w !== 'بن' && $w !== 'ابن'; })); };
  $srt = function ($w) { $a = mb_str_split(str_($w ?: '')); usort($a, function ($x, $y) { return strcmp(mb_convert_encoding($x, 'UTF-16BE', 'UTF-8'), mb_convert_encoding($y, 'UTF-16BE', 'UTF-8')); }); return implode('', $a); };
  $out = array_map(function ($r) use ($users, $nm, $srt, &$learn) {
    $r = (array)$r;
    $nid = str_($r['nid'] ?? ''); $rv = implode('', array_reverse(mb_str_split($nid))); $by = 'nid';
    $x = first_($users, function ($y) use ($nid, $rv) { return truthy_($y->nid) && ($y->nid === $nid || $y->nid === $rv); });
    // رقم هوية مقروء من صورة: يُقبل فرق خانة أو خانتين إذا كان أقرب معلم واحد بفارق واضح عن غيره
    if (!$x && truthy_($r['fz'] ?? '') && preg_match('/^\d{6,12}$/', $nid)) {
      $best = null; $bd = 99; $sd = 99;
      foreach ($users as $y) { if (!preg_match('/^\d{10}$/', str_($y->nid))) continue;
        $a = $nid; $b = $y->nid; $d = abs(strlen($a) - strlen($b)); $n = min(strlen($a), strlen($b));
        if ($d) { $d2 = 99; for ($o = 0; $o <= strlen($b) - $n; $o++) { $e = $d; for ($i = 0; $i < $n; $i++) if ($a[$i] !== $b[$i + $o]) $e++; $d2 = min($d2, $e); } $d = $d2; }
        else for ($i = 0; $i < $n; $i++) if ($a[$i] !== $b[$i]) $d++;
        if ($d < $bd) { $sd = $bd; $bd = $d; $best = $y; } elseif ($d < $sd) $sd = $d; }
      if ($best && $bd <= 2 && $sd - $bd >= 2) { $x = $best; $by = $bd ? 'nidf' : 'nid'; }
    }
    if (!$x && truthy_($r['name'] ?? '')) {
      $a = $nm($r['name']);
      $hits = af_($users, function ($y) use ($a, $nm, $srt) { $b = $nm(truthy_($y->fullName) ? $y->fullName : $y->name); return count($a) > 1 && count($b) > 1 && $a[0] === $b[0] && $srt($a[count($a) - 1]) === $srt($b[count($b) - 1]) && (count($a) < 3 || count($b) < 3 || $a[1] === $b[1]); });
      if (count($hits) === 1) { $x = $hits[0]; $by = 'name'; if (!truthy_($x->nid) && preg_match('/^\d{10}$/', $nid)) $learn[$x->username] = $nid; }
    }
    return $x ? ['u' => $x->username, 'name' => $x->name, 'role' => $x->role, 'by' => $by] : null;
  }, $p['rows'] ?? []);
  if ($learn) withLock_(function () use ($learn) { $all = read_('Users'); foreach ($all as $y) if (isset($learn[$y->username]) && !truthy_($y->nid)) $y->nid = $learn[$y->username]; rewrite_('Users', $all); });
  return $out;
}
