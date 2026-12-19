<?php
/* معالجة الإحالات، متابعة رصد الحصص، الإشعارات، التقارير */

function canHandleRef_($u, $r) {
  if ($u->role === 'admin') return true;
  if ($u->role === 'principal') return false;
  if ($r->target === 'deputy') return $u->role === 'deputy' && depOwnsStu_($u, $r->studentId);
  if ($r->target === 'counselor') {
    if ($u->role !== 'counselor') return false;
    if (!truthy_($r->toUser ?? '')) return true;
    $ids = explode(',', $r->toUser);
    return in_array($u->username, $ids, true) || (!absentToday_($u->username) && all_($ids, function ($x) { return absentToday_($x); }));
  }
  return false;
}
function referrals_($u, $p) {
  global $KIND_NAMES;
  if ($u->role === 'teacher' || $u->role === 'staff') err_('هذه الصفحة للوكيل والمرشد والمدير');
  $stu = studentMap_(); $names = userNames_(); $st = stats_(today_()); $users = read_('Users');
  $list = [];
  foreach (read_('Referrals') as $r) {
    if (!isset($stu[$r->studentId]) || !canSeeRef_($u, $r)) continue;
    $s = $stu[$r->studentId]; $x = $st[$s->id] ?? [];
    $list[] = ['id' => $r->id, 'date' => $r->date, 'studentId' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'phone' => $s->phone, 'target' => $r->target,
      'targetName' => $r->target === 'deputy' ? 'الوكيل' : 'المرشد الطلابي', 'by' => idx_(str_($r->reason ?: ''), 'تلقائياً') >= 0 ? 'إحالة من النظام' : (($names[$r->by] ?? '') ?: $r->by), 'auto' => idx_(str_($r->reason ?: ''), 'تلقائياً') >= 0 ? 1 : 0, 'status' => $r->status, 'note' => refNote_($r->note), 'kind' => $r->kind, 'kindName' => ($KIND_NAMES[$r->kind] ?? '') ?: '', 'reason' => $r->reason,
      'doneBy' => ($names[$r->doneBy] ?? '') ?: $r->doneBy, 'doneAt' => $r->doneAt, 'resp' => refResp_($r, $names, $users, $s->classKey), 'canHandle' => canHandleRef_($u, $r), 'absent' => ($x['absent'] ?? 0) ?: 0, 'pct' => ($x['pct'] ?? 0) ?: 0, 'streak' => ($x['streak'] ?? 0) ?: 0];
  }
  ssort_($list, function ($a, $b) { return (($a['status'] === 'open' ? 0 : 1) - ($b['status'] === 'open' ? 0 : 1)) ?: (strcmp($b['date'], $a['date']) > 0 ? 1 : (strcmp($b['date'], $a['date']) < 0 ? -1 : 0)); });
  return ['list' => $list];
}
function myProcs_($u, $p) {
  global $KIND_NAMES, $BEH_STEPS;
  if ($u->role !== 'teacher') err_('هذه الصفحة للمعلم');
  $stu = studentMap_(); $names = userNames_(); $users = read_('Users'); $acts = af_(read_('Actions'), dupAct_());
  $list = []; $refs = read_('Referrals');
  foreach ($refs as $r) {
    if ($r->by !== $u->username || !isset($stu[$r->studentId])) continue;
    $s = $stu[$r->studentId]; $done = []; $beh = null;
    if ($r->target === 'counselor') { if ($r->status === 'done') $done[] = ['date' => sl_(str_(truthy_($r->doneAt) ? $r->doneAt : $r->date), 0, 10), 'action' => 'معالجة المرشد الطلابي' . (truthy_($r->note) ? ' – ' . $r->note : ''), 'by' => ($names[$r->doneBy] ?? '') ?: $r->doneBy, 'role' => 'المرشد الطلابي']; }
    else {
      // نافذة الإحالة: من تاريخها حتى إغلاقها (أو حتى إحالة الوكيل التالية للطالب إن كانت مفتوحة)
      $end = null;
      if ($r->status === 'done' && truthy_($r->doneAt)) { $ts = strtotime(str_($r->doneAt)); $end = $ts ? date('Y-m-d H:i', $ts + 300) : null; }
      $nextD = null;
      foreach ($refs as $q) if ($q !== $r && $q->studentId === $r->studentId && $q->target === 'deputy' && strcmp($q->date, $r->date) > 0 && ($nextD === null || strcmp($q->date, $nextD) < 0)) $nextD = $q->date;
      foreach ($acts as $a) {
      if ($a->studentId !== $s->id || strcmp($a->date, $r->date) < 0) continue;
      if (preg_match('/^\[سلّم التأخر\]/u', str_($a->action))) continue;
      if ($end !== null) { if (strcmp(sl_(str_($a->at ?: $a->date), 0, 16), $end) > 0) continue; }
      elseif ($nextD !== null && strcmp($a->date, $nextD) >= 0) continue;
      $k = $a->kind ?: actKind_(explode(' – ', str_($a->action))[0]);
      if ($k !== '' && $k !== $r->kind) continue;
      $auto = $a->by === $r->by; // ما سجّله النظام تلقائياً باسم المعلم عند الإحالة
      $done[] = ['date' => $a->date, 'action' => $a->action, 'by' => ($names[$a->by] ?? '') ?: $a->by, 'role' => 'الوكيل', 'auto' => $auto ? 1 : 0];
      if (!$beh && preg_match('/^\[سلوك\] د(\d)\/م[^\/]*\/ت(\d)\/خ(\d+)/u', str_($a->action), $m)) { $st = $BEH_STEPS[(int)$m[1]] ?? []; $beh = ['deg' => (int)$m[1], 'k' => (int)$m[2], 'pts' => (int)$m[3], 'step' => $st[(int)$m[2] - 1] ?? '']; }
      }
    }
    ssort_($done, function ($x, $y) { return strcmp($x['date'], $y['date']) < 0 ? -1 : (strcmp($x['date'], $y['date']) > 0 ? 1 : 0); });
    $list[] = ['date' => $r->date, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'kindName' => ($KIND_NAMES[$r->kind] ?? '') ?: '', 'reason' => $r->reason, 'targetName' => $r->target === 'deputy' ? 'الوكيل' : 'المرشد الطلابي', 'status' => $r->status, 'resp' => refResp_($r, $names, $users, $s->classKey), 'done' => $done, 'beh' => $beh, 'doneBy' => $r->status === 'done' ? (($names[$r->doneBy] ?? '') ?: $r->doneBy) : '', 'doneAt' => $r->status === 'done' ? sl_(str_($r->doneAt), 0, 10) : '', 'doneNote' => $r->status === 'done' ? refNote_($r->note) : ''];
  }
  ssort_($list, function ($a, $b) { return strcmp($a['date'], $b['date']) < 0 ? 1 : (strcmp($a['date'], $b['date']) > 0 ? -1 : 0); });
  return ['list' => $list];
}
function handleReferral_($u, $p) {
  global $COUNSELOR_TREATS;
  return withLock_(function () use ($u, $p, $COUNSELOR_TREATS) {
    $all = read_('Referrals'); $r = first_($all, function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
    if (!$r) err_('الإحالة غير موجودة');
    if (!canHandleRef_($u, $r)) err_('هذه الإحالة ليست موجهة إليك');
    if ($r->status !== 'open') err_('هذه الإحالة معالَجة مسبقاً');
    if ($r->target !== 'counselor') err_('إحالة الوكيل تُعالَج بتسجيل إجراءات الوكيل من بطاقة الطالب');
    $tr = af_(array_map('str_', $p['treat'] ?? []), function ($x) use ($COUNSELOR_TREATS) { return in_array($x, $COUNSELOR_TREATS, true); }); $nt = jsTrim_(str_($p['note'] ?? ''));
    if (!$tr && $nt === '') err_('اختر نوع المعالجة');
    $r->status = 'done'; $r->note = implode('، ', $tr) . ($tr && $nt !== '' ? ' – ' : '') . $nt; $r->doneBy = $u->username; $r->doneAt = now_();
    rewrite_('Referrals', $all);
    return ['ok' => true];
  });
}
/* إغلاق إحالة الوكيل فور اتخاذ إجراء منها (تعهد، إشعار ولي الأمر، خطاب) وتسجيل الإجراء في سجل الطالب بنوع الإحالة (طلب المستخدم 2026-12-18) */
function refDone_($u, $p) {
  $how = jsTrim_(str_($p['how'] ?? ''));
  if ($how === '') err_('الإجراء مطلوب');
  return withLock_(function () use ($u, $p, $how) {
    $all = read_('Referrals'); $r = first_($all, function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
    if (!$r) err_('الإحالة غير موجودة');
    if ($r->status !== 'open') return ['ok' => true, 'already' => 1];
    if (!canHandleRef_($u, $r)) err_('هذه الإحالة ليست موجهة إليك');
    $pre = preg_match(BEH_AUTO_RE, $r->note ?: '', $m) ? 'الإجراء ' . $m[1] . ' – حسم ' . $m[2] . ' درجة – ' : '';
    $r->status = 'done'; $r->note = $pre . $how; $r->doneBy = $u->username; $r->doneAt = now_();
    rewrite_('Referrals', $all);
    $why = preg_replace('/ – أُحيل تلقائياً من النظام$/u', '', str_($r->reason ?: ''));
    append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $r->studentId, 'action' => 'إجراء الوكيل: ' . $how . ($why !== '' ? ' – ' . $why : ''), 'by' => $u->username, 'at' => now_(), 'kind' => $r->kind ?: 'B'])]);
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true];
  });
}
function confirmRegular_($u, $p) {
  if ($u->role === 'teacher') err_('تأكيد الانتظام للإداريين والوكيل والمدير');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('خارج صلاحيتك');
  return withLock_(function () use ($u, $s) {
    $fu = read_('FollowUps');
    foreach ($fu as $f) if ($f->studentId === $s->id && $f->status === 'open') { $f->status = 'closed'; $f->closedOn = today_(); $f->closedBy = $u->username; }
    rewrite_('FollowUps', $fu);
    return ['ok' => true];
  });
}

/* ---------- متابعة رصد الحصص ---------- */
function followup_($u, $p) {
  global $_cache;
  if (!canFollow_($u)) err_('هذه الصفحة للمدير والوكيل والإداري ومسؤول النظام فقط');
  $date = normDate_($p['date'] ?? '') ?: today_(); $w = wday_($date);
  $ck = '_fu_' . $u->username . '_' . $date;
  if (isset($_cache[$ck])) return $_cache[$ck];
  if ($w > 4 || !canRecU_($u, $date)) return ['date' => $date, 'periods' => 0, 'entries' => [], 'teachers' => []];
  $names = userNames_(); $done = [];
  foreach (read_('PeriodRounds') as $r) if ($r->date === $date) $done[$r->classKey . '|' . $r->period] = 1;
  $n = periodsOn_($date); $due = dueMap_($date); $fl = [];
  foreach (read_('TeacherFlags') as $r) if ($r->date === $date) $fl[$r->classKey . '|' . $r->period] = $r->kind;
  $abs = []; $subs = [];
  foreach (read_('TeacherAbsence') as $r) if ($r->date === $date) $abs[$r->teacher] = $r;
  foreach (read_('Substitutes') as $r) if ($r->date === $date && truthy_($r->sub)) $subs[$r->classKey . '|' . $r->period] = $r->sub;
  $stName = ['E' => ' (مستأذن)', 'L' => ' (متأخر)', 'X' => ' (خرج)'];
  $entries = [];
  foreach (read_('Schedule') as $r) {
    if (!(num_($r->day) === $w + 1 && num_($r->period) <= $n)) continue;
    $key = $r->classKey . '|' . $r->period; $sub = $subs[$key] ?? null; $t = $sub ?: $r->teacher;
    $ar = $abs[$r->teacher] ?? null; $off = offP_($ar, $date, $r->period);
    $entries[] = ['teacher' => $t, 'teacherName' => (($names[$t] ?? '') ?: $t) . ($sub ? ' (انتظار)' : ''), 'period' => num_($r->period), 'classKey' => $r->classKey,
      'label' => classInfo_($r->classKey)['label'] . ($sub ? ' ↺' : ($off ? ($stName[$ar->status] ?? ' (غائب)') : '')), 'done' => isset($done[$key]), 'due' => !empty($due[num_($r->period)]), 'absentNoSub' => !$sub && $off, 'flag' => ($fl[$key] ?? '') ?: ''];
  }
  $dcl = depCls_($u);
  if ($dcl) $entries = af_($entries, function ($e) use ($dcl) { return !empty($dcl[$e['classKey']]); });
  // الإداري يتابع حصص فصوله المسندة إليه فقط (طلب المستخدم 2026-12-19)
  if ($u->role === 'staff') { $sc = array_flip(scope_($u)); $entries = af_($entries, function ($e) use ($sc) { return isset($sc[$e['classKey']]); }); }
  $tmap = [];
  foreach ($entries as $e) {
    if (!isset($tmap[$e['teacher']])) $tmap[$e['teacher']] = ['teacher' => $e['teacher'], 'name' => $e['teacherName'], 'cells' => [], 'done' => 0, 'total' => 0];
    $tmap[$e['teacher']]['cells'][$e['period']] = ['label' => $e['label'], 'done' => $e['done'], 'due' => $e['due'], 'flag' => $e['flag'], 'classKey' => $e['classKey']];
    $tmap[$e['teacher']]['total']++; if ($e['done']) $tmap[$e['teacher']]['done']++;
  }
  $teachers = [];
  foreach (jsKeys_($tmap) as $k) { $t = $tmap[$k]; $t['cells'] = (object)$t['cells']; $teachers[] = $t; }
  ssort_($teachers, function ($a, $b) { return localeCmp_($a['name'], $b['name']); });
  return $_cache[$ck] = ['date' => $date, 'periods' => $n, 'entries' => $entries, 'teachers' => $teachers, 'dueMissing' => cnt_($entries, function ($e) { return !$e['done'] && $e['due']; })];
}
function dueMap_($date) {
  $n = periodsOn_($date); $t = today_(); $m = [];
  for ($i = 1; $i <= $n; $i++) $m[$i] = strcmp($date, $t) < 0;
  if (strcmp($date, $t) !== 0) return $m;
  $S = settings_(); $w = wday_($date);
  $list = array_map('trim', explode(',', str_(($w <= 1 ? $S['timesLong'] : $S['timesShort']) ?: '')));
  $now = explode(':', hhmm_()); $cur = (int)$now[0] * 60 + (int)$now[1];
  for ($i = 1; $i <= $n; $i++) {
    $m[$i] = preg_match('/^(\d{1,2}):(\d{2})$/', $list[$i - 1] ?? '', $x) ? $cur >= (int)$x[1] * 60 + (int)$x[2] + 10 : true;
  }
  return $m;
}
function teacherAbsentToday_($u) {
  $t = today_();
  return any_(read_('TeacherAbsence'), function ($r) use ($t, $u) { return $r->date === $t && $r->teacher === $u->username && $r->status !== 'E' && $r->status !== 'L' && $r->status !== 'X'; });
}

/* ---------- أعداد الإشعارات ---------- */
function badges_($u) {
  $out = ['refs' => 0, 'periods' => 0];
  if ($u->role !== 'teacher' && $u->role !== 'staff') {
    $stu = studentMap_();
    $out['refs'] = cnt_(read_('Referrals'), function ($r) use ($stu, $u) { return $r->status === 'open' && isset($stu[$r->studentId]) && canSeeRef_($u, $r) && ($u->role === 'principal' || canHandleRef_($u, $r)); });
  }
  if (canFollow_($u)) $out['periods'] = cnt_(followup_($u, [])['entries'], function ($e) { return !$e['done'] && $e['due']; });
  // انتهت الحصة الأولى ولم يُرصد الغياب اليومي في بعض الفصول
  if (isMgr_($u)) {
    $t = today_(); $pe = periodEnd_($t, 1); $now = hm_(hhmm_());
    if (isStudyDay_($t) && $pe !== null && $now !== null && $now >= $pe) {
      $done = []; foreach (read_('AdminRounds') as $r) if ($r->date === $t) $done[$r->classKey] = 1;
      $miss = []; foreach (scope_($u) as $k) if (!isset($done[$k])) $miss[] = classInfo_($k)['label'];
      $out['dmiss'] = $miss;
    }
  }
  if ($u->role !== 'teacher' && $u->role !== 'viewer') {
    $ck = 'BA_' . $u->username; $cv = kvGet_($ck);
    if ($cv !== null) $out['alerts'] = num_($cv);
    else {
      try { $al = alerts_($u); $out['alerts'] = cnt_($al['list'], function ($x) { return !$x['hd']; }) + cnt_($al['lates'] ?: [], function ($x) { return !$x['hd']; }) + cnt_($al['pabs'] ?: [], function ($x) { return !truthy_($x['excuse']); }) + count($al['perms'] ?: []); } catch (Throwable $e) { $out['alerts'] = 0; }
      kvPut_($ck, str_($out['alerts']), 120);
    }
  }
  return $out;
}

/* ---------- نطاق الفترة للتقارير ---------- */
function range_($per, $p) {
  if ($per === 'term') {
    $T = first_(terms_(), function ($t) use ($p) { return $t['n'] === num_($p['term'] ?? null); }) ?: termOf_(today_());
    if (!$T || $T['start'] === '') err_('حدّد بداية ونهاية الفصل من الإدارة ← التقويم والإعدادات');
    $from = $T['start']; $to = $T['end'] !== '' ? $T['end'] : today_();
  } else {
    $from = normDate_($p['from'] ?? '') ?: today_(); $to = normDate_($p['to'] ?? '') ?: $from;
    if ($per === 'week') { while (wday_($from) !== 0) $from = addDays_($from, -1); $to = addDays_($from, 4); }
    if ($per === 'day') $to = $from;
    $T = termOf_($from);
  }
  return ['from' => $from, 'to' => $to, 'T' => $T];
}
function refResp_($r, $names, $users, $classKey) {
  $r = (object)$r;
  if (($r->status ?? null) === 'done' && truthy_($r->doneBy ?? '')) return ($names[$r->doneBy] ?? '') ?: $r->doneBy;
  if (($r->target ?? null) === 'counselor') return truthy_($r->toUser ?? '') ? implode('، ', array_map(function ($x) use ($names) { return ($names[$x] ?? '') ?: $x; }, explode(',', $r->toUser))) : 'المرشد الطلابي';
  $d = array_map(function ($x) { return $x->name; }, af_($users, function ($x) use ($classKey) { if (!($x->role === 'deputy' && $x->active !== '0' && !absentToday_($x->username))) return false; $g = depCls_($x); return !$g || !empty($g[$classKey]); }));
  return implode('، ', $d) ?: 'الوكيل';
}
