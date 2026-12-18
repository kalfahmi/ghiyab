<?php
/* الإحالات السريعة، غياب الحصص المعلّق، بطاقة الطالب، الإجراءات */

function setAliLate_() {
  $all = read_('Users'); $n = 0;
  foreach ($all as $a) if ($a->name === 'علي اليزيدي') { $a->role = 'late'; $n++; }
  rewrite_('Users', $all);
  return $n;
}
function quickRef_($u, $p) {
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $kind = ($p['kind'] ?? '') === 'B' ? 'B' : 'A'; $reason = jsTrim_(str_($p['reason'] ?? ''));
  if ($reason === '') err_('السبب مطلوب');
  return withLock_(function () use ($u, $p, $s, $kind, $reason) {
    $refs = read_('Referrals');
    $isOpen = function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'deputy' && $r->status === 'open'; };
    $already = any_($refs, $isOpen);
    if ($already && !truthy_($p['date'] ?? '')) err_('الطالب محال للوكيل مسبقاً');
    if ($already && truthy_($p['date'] ?? '')) { $o0 = first_($refs, $isOpen); if ($o0 && idx_($o0->reason ?: '', $reason) < 0) { $o0->reason = (truthy_($o0->reason) ? $o0->reason . ' | ' : '') . $reason; rewrite_('Referrals', $refs); } }
    $t = today_(); $at = now_();
    if (!$already) append_('Actions', [toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_DEPUTY . ' – ' . $reason, 'by' => $u->username, 'at' => $at, 'kind' => $kind])]);
    if (!$already) append_('Referrals', [toRow_('Referrals', ['id' => substr(uuid_(), 0, 8), 'date' => $t, 'studentId' => $s->id, 'target' => 'deputy', 'toUser' => '', 'by' => $u->username, 'status' => 'open', 'note' => '', 'doneBy' => '', 'doneAt' => '', 'kind' => $kind, 'reason' => $reason])]);
    if (truthy_($p['date'] ?? '')) { $pa = read_('PeriodAbs'); foreach ($pa as $r) if ($r->date === $p['date'] && $r->classKey === ($p['classKey'] ?? null) && $r->period === str_($p['period'] ?? null) && $r->studentId === $s->id) { $r->excuse = 'محال للوكيل'; $r->exBy = $u->username; } rewrite_('PeriodAbs', $pa); }
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true];
  });
}
function behViol_($u, $p) {
  global $DAY_NAMES;
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  return withLock_(function () use ($u, $p, $s, $DAY_NAMES) {
    $t = today_(); $at = now_(); $w = wday_($t); $day = $w <= 4 ? $DAY_NAMES[$w] : ''; $per = truthy_($p['period'] ?? '') ? num_($p['period']) : 0;
    $rows = [];
    foreach (pmiss_($u) as $r) if ($r['id'] === $s->id && (!$per || $r['period'] === $per)) $rows[] = ['period' => $r['period'], 'teacher' => $r['teacher'], 'tu' => $r['tu'], 'classKey' => $r['classKey'], 'miss' => true];
    foreach (periodAbs_($u) as $r) if ($r['id'] === $s->id && !truthy_($r['back']) && !truthy_($r['excuse']) && (!$per || $r['period'] === $per)) $rows[] = ['period' => $r['period'], 'teacher' => $r['teacher'], 'classKey' => $r['classKey'], 'miss' => false];
    ssort_($rows, function ($a, $b) { return $a['period'] - $b['period']; });
    if (!$rows) err_('لا توجد غيبة معلّقة لهذه الحصة (ربما سُجّلت مسبقاً)');
    $reason = 'غياب عن الحصة – ' . $day . ' – ' . implode('، ', array_map(function ($r) { return 'الحصة ' . $r['period'] . ' (المعلم ' . $r['teacher'] . ')'; }, $rows));
    $refs0 = read_('Referrals'); $open0 = first_($refs0, function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'deputy' && $r->status === 'open'; }); $already = (bool)$open0;
    if ($already) { if (idx_($open0->reason ?: '', $reason) < 0) { $open0->reason = (truthy_($open0->reason) ? $open0->reason . ' | ' : '') . $reason; rewrite_('Referrals', $refs0); } }
    else {
      append_('Actions', [toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_DEPUTY . ' – ' . $reason, 'by' => $u->username, 'at' => $at, 'kind' => 'B'])]);
      append_('Referrals', [toRow_('Referrals', ['id' => substr(uuid_(), 0, 8), 'date' => $t, 'studentId' => $s->id, 'target' => 'deputy', 'toUser' => '', 'by' => $u->username, 'status' => 'open', 'note' => '', 'doneBy' => '', 'doneAt' => '', 'kind' => 'B', 'reason' => $reason])]);
    }
    $miss = af_($rows, function ($r) { return $r['miss']; });
    if ($miss) append_('PeriodAbs', array_map(function ($r) use ($t, $s, $at, $u) { return toRow_('PeriodAbs', ['date' => $t, 'classKey' => $r['classKey'], 'period' => str_($r['period']), 'studentId' => $s->id, 'teacher' => ($r['tu'] ?? '') ?: '', 'start' => '', 'back' => '', 'at' => $at, 'excuse' => 'محال للوكيل', 'exBy' => $u->username]); }, $miss));
    if (any_($rows, function ($r) { return !$r['miss']; })) {
      $pa = read_('PeriodAbs');
      foreach ($pa as $r) if ($r->date === $t && $r->studentId === $s->id && !truthy_($r->back) && !truthy_($r->excuse) && (!$per || num_($r->period) === $per)) { $r->excuse = 'محال للوكيل'; $r->exBy = $u->username; }
      rewrite_('PeriodAbs', $pa);
    }
    $dn = array_map(function ($x) { return $x->name; }, af_(read_('Users'), function ($x) use ($s) { return $x->role === 'deputy' && $x->active !== '0' && in_array($s->classKey, scope_($x), true); }));
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    if ($already) return ['ok' => true, 'msg' => 'الطالب محال للوكيل مسبقاً – أُضيفت هذه الحصة إلى الإحالة القائمة ولم تُرسل إحالة ثانية'];
    return ['ok' => true, 'msg' => 'سُجّلت مخالفة سلوكية (' . $reason . ') وحُوّلت ' . ($dn ? 'للوكيل ' . implode(' و', $dn) : 'للإدارة (لا يوجد وكيل مرتبط بفصله)')];
  });
}
function periodExcuse_($u, $p) {
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $txt = jsTrim_(str_($p['text'] ?? '')); $per = num_($p['period'] ?? null);
  if ($txt === '') err_('اكتب أين كان الطالب');
  if (!truthy_($per)) err_('الحصة غير محددة');
  return withLock_(function () use ($u, $s, $txt, $per) {
    $t = today_(); $at = now_(); $found = false; $pa = read_('PeriodAbs');
    foreach ($pa as $r) if ($r->date === $t && $r->studentId === $s->id && num_($r->period) === $per && !truthy_($r->back) && !truthy_($r->excuse)) { $r->excuse = 'بعذر – ' . $txt; $r->exBy = $u->username; $found = true; }
    if ($found) rewrite_('PeriodAbs', $pa);
    else {
      $m = first_(pmiss_($u), function ($r) use ($s, $per) { return $r['id'] === $s->id && $r['period'] === $per; });
      if (!$m) err_('لا توجد غيبة معلّقة لهذه الحصة (ربما سُجّلت مسبقاً)');
      append_('PeriodAbs', [toRow_('PeriodAbs', ['date' => $t, 'classKey' => $m['classKey'], 'period' => str_($per), 'studentId' => $s->id, 'teacher' => $m['tu'] ?: '', 'start' => '', 'back' => '', 'at' => $at, 'excuse' => 'بعذر – ' . $txt, 'exBy' => $u->username])]);
    }
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true, 'msg' => 'سُجّل غياب الطالب بعذر: ' . $txt];
  });
}
/* حذف ما رُصد بالخطأ – لمسؤول النظام والمدير فقط (طلب المستخدم 2026-12-18) */
function canDelWrong_($u) { return $u->role === 'admin' || $u->role === 'principal'; }
function paDel_($u, $p) {
  if (!canDelWrong_($u)) err_('الحذف لمسؤول النظام والمدير فقط');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $d = normDate_($p['date'] ?? '') ?: today_(); $k = str_($p['classKey'] ?? ''); $per = str_($p['period'] ?? '');
  if ($per === '') err_('الحصة غير محددة');
  return withLock_(function () use ($s, $d, $k, $per) {
    $pa = read_('PeriodAbs'); $n0 = count($pa);
    $pa = af_($pa, function ($r) use ($s, $d, $k, $per) { return !($r->date === $d && $r->studentId === $s->id && str_($r->period) === $per && ($k === '' || $r->classKey === $k)); });
    if (count($pa) !== $n0) rewrite_('PeriodAbs', $pa);
    $pr = read_('Periods'); $m0 = count($pr);
    $pr = af_($pr, function ($r) use ($s, $d, $k, $per) { return !($r->date === $d && $r->studentId === $s->id && str_($r->period) === $per && $r->status === 'A' && ($k === '' || $r->classKey === $k)); });
    if (count($pr) !== $m0) rewrite_('Periods', $pr);
    if (count($pa) === $n0 && count($pr) === $m0) err_('لم يُعثر على الرصد (ربما حُذف مسبقاً)');
    return ['ok' => true, 'msg' => 'حُذف رصد الحصة ' . $per . ' للطالب ' . $s->name . ' (عُدّ حاضراً)'];
  });
}
function actDel_($u, $p) {
  if (!canDelWrong_($u)) err_('الحذف لمسؤول النظام والمدير فقط');
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $at = str_($p['at'] ?? ''); $txt = str_($p['action'] ?? '');
  if ($at === '' || $txt === '') err_('المخالفة غير محددة');
  return withLock_(function () use ($s, $at, $txt) {
    $acts = read_('Actions'); $gone = null;
    $acts = af_($acts, function ($a) use ($s, $at, $txt, &$gone) { if (!$gone && $a->studentId === $s->id && str_($a->at) === $at && str_($a->action) === $txt) { $gone = $a; return false; } return true; });
    if (!$gone) err_('لم يُعثر على المخالفة (ربما حُذفت مسبقاً)');
    rewrite_('Actions', $acts);
    $tg = strpos($txt, ACT_TO_DEPUTY . ' – ') === 0 ? 'deputy' : (strpos($txt, ACT_TO_COUNSELOR . ' – ') === 0 ? 'counselor' : '');
    $nr = 0;
    if ($tg) {
      $why = substr($txt, strpos($txt, ' – ') + strlen(' – '));
      $refs = read_('Referrals'); $r0 = count($refs); $one = false;
      $refs = af_($refs, function ($x) use ($s, $tg, $gone, $why, &$one) { if (!$one && $x->studentId === $s->id && $x->target === $tg && $x->by === $gone->by && $x->date === $gone->date && str_($x->reason) === $why) { $one = true; return false; } return true; });
      if (count($refs) !== $r0) { rewrite_('Referrals', $refs); $nr = 1; }
    }
    global $_cache; unset($_cache['_stats_' . today_()]);
    return ['ok' => true, 'msg' => 'حُذفت المخالفة' . ($nr ? ' والإحالة المرتبطة بها' : '')];
  });
}
function openDepRefs_() { global $KIND_NAMES; $m = []; foreach (read_('Referrals') as $r) if ($r->target === 'deputy' && $r->status === 'open') $m[$r->studentId] = ($KIND_NAMES[$r->kind] ?? '') ?: 'محال'; return $m; }
function pmiss_($u) {
  if (!(isMgr_($u) || $u->role === 'staff')) return [];
  $d = today_(); $sc = []; $sm = studentMap_(); $nm = userNames_(); $w = wday_($d);
  foreach (scope_($u) as $k) $sc[$k] = 1;
  $dly = []; foreach (read_('Daily') as $r) if ($r->date === $d && ($r->status === 'A' || $r->status === 'E')) $dly[$r->studentId] = 1;
  foreach (fdOn_($d) as $id => $fk) $dly[$id] = 1;
  $pa = []; foreach (read_('PeriodAbs') as $r) if ($r->date === $d) $pa[$r->studentId . '|' . $r->period] = 1;
  $sch = []; if ($w <= 4) foreach (read_('Schedule') as $r) if (num_($r->day) === $w + 1) $sch[$r->classKey . '|' . $r->period] = $r->teacher;
  $sub = []; foreach (read_('Substitutes') as $r) if ($r->date === $d && truthy_($r->sub)) $sub[$r->classKey . '|' . $r->period] = $r->sub;
  $out = [];
  foreach (read_('Periods') as $r) {
    if ($r->date !== $d || $r->status !== 'A' || !isset($sc[$r->classKey]) || !isset($sm[$r->studentId]) || isset($dly[$r->studentId]) || isset($pa[$r->studentId . '|' . $r->period]) || !periodEnded_($d, $r->period)) continue;
    $k = $r->classKey . '|' . $r->period; $t = ($sub[$k] ?? '') ?: (($sch[$k] ?? '') ?: $r->by);
    $out[] = ['id' => $r->studentId, 'name' => $sm[$r->studentId]->name, 'label' => classInfo_($r->classKey)['label'], 'classKey' => $r->classKey, 'period' => num_($r->period), 'teacher' => sn_(($nm[$t] ?? '') ?: $t), 'tu' => $t];
  }
  ssort_($out, function ($a, $b) { return ($a['period'] - $b['period']) ?: ((strcmp($a['label'], $b['label']) < 0 ? -1 : (strcmp($a['label'], $b['label']) > 0 ? 1 : 0)) ?: localeCmp_($a['name'], $b['name'])); });
  return $out;
}
function periodAbs_($u) {
  if (!(isMgr_($u) || $u->role === 'staff')) return [];
  $d = today_(); $sc = []; $nm = userNames_(); $sm = studentMap_(); $dr = openDepRefs_();
  foreach (scope_($u) as $k) $sc[$k] = 1;
  $old = addDays_($d, -7); $fullDay = [];
  foreach (read_('Daily') as $r) if (strcmp($r->date, $old) >= 0 && ($r->status === 'A' || $r->status === 'E')) $fullDay[$r->date . '|' . $r->studentId] = 1;
  foreach (fdOn_($d) as $id => $fk) $fullDay[$d . '|' . $id] = 1;
  $out = [];
  foreach (read_('PeriodAbs') as $r) {
    if (!(isset($sc[$r->classKey]) && !isset($fullDay[$r->date . '|' . $r->studentId]) && (($r->date === $d && (truthy_($r->back) || truthy_($r->excuse) || periodEnded_($d, $r->period))) || (strcmp($r->date, $d) < 0 && strcmp($r->date, $old) >= 0 && !truthy_($r->excuse))))) continue;
    $s = $sm[$r->studentId] ?? null;
    $out[] = ['id' => $r->studentId, 'name' => $s && truthy_($s->name) ? $s->name : $r->studentId, 'label' => classInfo_($r->classKey)['label'], 'period' => num_($r->period), 'start' => $r->start, 'back' => $r->back, 'teacher' => sn_(($nm[$r->teacher] ?? '') ?: $r->teacher), 'ref' => ($dr[$r->studentId] ?? '') ?: '', 'date' => $r->date, 'classKey' => $r->classKey, 'excuse' => $r->excuse ?: ''];
  }
  ssort_($out, function ($a, $b) { return ((truthy_($a['back']) ? 1 : 0) - (truthy_($b['back']) ? 1 : 0)) ?: ($b['period'] - $a['period']); });
  return $out;
}
function student_($u, $p) {
  global $GRADE_NAMES, $KIND_NAMES;
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $open = syncFollowUps_(); $x = stats_(today_())[$s->id] ?? null; $names = userNames_(); $S = settings_();
  $dup = dupAct_();
  $acts0 = af_(af_(read_('Actions'), function ($a) use ($s) { return $a->studentId === $s->id; }), $dup);
  // ما سجّله سلّم التأخر تلقائياً عند رصد التأخر يُنسب للنظام لا لراصد التأخر (طلب المستخدم 2026-12-16)
  $autoAt = []; foreach ($acts0 as $a) if (idx_(str_($a->action ?: ''), 'تلقائياً') >= 0) $autoAt[$a->at . '|' . $a->by] = 1;
  foreach (read_('Daily') as $r) if ($r->studentId === $s->id && $r->status === 'L' && truthy_($r->at)) $autoAt[$r->at . '|' . $r->by] = $autoAt[$r->at . '|' . $r->by] ?? 2;
  $acts = array_map(function ($a) use ($names, $autoAt) {
    $t = str_($a->action ?: ''); $k = $autoAt[$a->at . '|' . $a->by] ?? 0;
    $auto = $k === 1 || ($k === 2 && preg_match('/^\[سلّم التأخر\]/u', $t));
    return ['date' => $a->date, 'at' => $a->at, 'action' => $a->action, 'by' => $auto ? 'إحالة من النظام' : (($names[$a->by] ?? '') ?: $a->by), 'auto' => $auto ? 1 : 0, 'kind' => $a->kind ?: actKind_(explode(' – ', $a->action)[0])];
  }, $acts0);
  $acts = array_reverse($acts);
  $myRefs = af_(read_('Referrals'), function ($r) use ($s) { return $r->studentId === $s->id; });
  $viol = ['A' => 0, 'B' => 0, 'C' => 0];
  foreach ($myRefs as $r) if ($r->target === 'deputy' && isset($viol[$r->kind])) $viol[$r->kind]++;
  $refs = array_reverse(array_map(function ($r) use ($names, $u, $KIND_NAMES) {
    return ['id' => $r->id, 'date' => $r->date, 'kind' => $r->kind, 'kindName' => ($KIND_NAMES[$r->kind] ?? '') ?: '', 'reason' => $r->reason, 'targetName' => $r->target === 'deputy' ? 'الوكيل' : 'المرشد الطلابي', 'toName' => truthy_($r->toUser) ? implode('، ', array_map(function ($x) use ($names) { return ($names[$x] ?? '') ?: $x; }, explode(',', $r->toUser))) : '', 'by' => idx_(str_($r->reason ?: ''), 'تلقائياً') >= 0 ? 'إحالة من النظام' : (($names[$r->by] ?? '') ?: $r->by), 'status' => $r->status, 'note' => refNote_($r->note), 'doneBy' => ($names[$r->doneBy] ?? '') ?: $r->doneBy, 'canHandle' => $r->status === 'open' && canHandleRef_($u, $r)];
  }, $myRefs));
  return [
    'id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'gradeName' => $GRADE_NAMES[$s->grade] ?? null, 'cls' => $s->cls, 'phone' => $s->phone,
    'stats' => $x, 'followup' => $open[$s->id] ?? null, 'actions' => $acts, 'regularDays' => num_($S['regularDays']), 'violations' => $viol, 'classKey' => $s->classKey,
    'referrals' => $refs,
    'suggest' => !empty($open[$s->id]) && $x['presentRun'] >= num_($S['regularDays']),
    'pledges' => $u->role === 'teacher' ? [] : pledgesOf_($s->id),
    'visits' => $u->role === 'teacher' ? [] : visitsOf_($s->id),
    'pabsN' => cnt_(behRecs_()[$s->id] ?? [], function ($x) { return $x['vid'] === '2-1'; }),
    'bref' => $u->role === 'teacher' ? null : behRefOf_($s->id),
  ];
}
function addAction_($u, $p) {
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('خارج صلاحيتك');
  $allowed = actionsFor_($u); $ok = array_merge($allowed['single'], array_map(function ($m) { return $m['name']; }, $allowed['multi']));
  $raw = truthy_($p['actions'] ?? null) ? $p['actions'] : (truthy_($p['action'] ?? '') ? [$p['action']] : []);
  $acts = []; foreach ($raw as $a) if (!in_array($a, $acts, true)) $acts[] = $a;
  if (!$acts) err_('اختر إجراءً واحداً على الأقل');
  foreach ($acts as $a) if (!in_array($a, $ok, true)) err_('الإجراء «' . str_($a) . '» غير متاح لدورك');
  $note = jsTrim_(str_($p['note'] ?? '')); $pk = $p['kind'] ?? ''; $kind = $pk === 'B' ? 'B' : ($pk === 'A' ? 'A' : ($pk === 'C' ? 'C' : '')); $reason = jsTrim_(str_($p['reason'] ?? ''));
  if (in_array(ACT_TO_DEPUTY, $acts, true)) {
    if ($kind === '') err_('اختر نوع الإحالة: سلوك أو مواظبة أو ضعف دراسي');
    if ($reason === '') err_('اكتب سبب الإحالة');
  }
  $moveTo = '';
  if (in_array(ACT_MOVE, $acts, true) && truthy_($p['moveTo'] ?? '')) {
    $moveTo = preg_replace('/\//', '-', str_($p['moveTo']), 1);
    if (!in_array($moveTo, allClasses_(), true)) err_('الفصل المنقول إليه غير موجود');
    if ($moveTo === $s->classKey) err_('اختر فصلاً غير فصل الطالب الحالي');
  }
  return withLock_(function () use ($u, $s, $acts, $note, $kind, $reason, $moveTo) {
    $t = today_(); $at = now_(); $msg = [];
    $refs = read_('Referrals'); $changed = false;
    $deps = af_($refs, function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'deputy'; });
    ssort_($deps, function ($a, $b) { return strcmp($a->date, $b->date) < 0 ? 1 : -1; });
    $lastDep = $deps[0] ?? null;
    if (in_array(ACT_TO_COUNSELOR, $acts, true) && ($u->role === 'deputy' || $u->role === 'admin') && !($lastDep && $lastDep->kind === 'C' && $lastDep->status === 'open')) {
      $since = $lastDep ? $lastDep->date : '';
      $done = any_($acts, 'isDeputyAct_') || any_(read_('Actions'), function ($a) use ($s, $since) { return $a->studentId === $s->id && strcmp($a->date, $since) >= 0 && isDeputyAct_(explode(' – ', $a->action)[0]); });
      if (!$done) err_('لا يمكن التحويل للمرشد الطلابي قبل اتخاذ إجراء من إجراءات الوكيل');
    }
    $depKinds = af_(array_map(function ($a) use ($kind) { return actKindFor_($a, $kind); }, $acts), 'truthy_');
    $counselorKind = in_array('B', $depKinds, true) ? 'B' : (in_array('A', $depKinds, true) ? 'A' : (($lastDep && truthy_($lastDep->kind)) ? $lastDep->kind : $kind));
    $openTo = function ($tg) use ($refs, $s) { return any_($refs, function ($r) use ($s, $tg) { return $r->studentId === $s->id && $r->target === $tg && $r->status === 'open'; }); };
    $newRefs = [];
    if (in_array(ACT_TO_DEPUTY, $acts, true) && $openTo('deputy')) { $msg[] = 'الطالب محال للوكيل مسبقاً'; $acts = af_($acts, function ($a) { return $a !== ACT_TO_DEPUTY; }); }
    if (in_array(ACT_TO_COUNSELOR, $acts, true) && $openTo('counselor')) { $msg[] = 'الطالب محال للمرشد مسبقاً'; $acts = af_($acts, function ($a) { return $a !== ACT_TO_COUNSELOR; }); }
    if (!$acts) return ['ok' => true, 'msg' => implode(' · ', $msg), 'closed' => false];
    append_('Actions', array_map(function ($a) use ($kind, $counselorKind, $reason, $moveTo, $note, $t, $s, $u, $at) {
      $k = $a === ACT_TO_DEPUTY ? $kind : ($a === ACT_TO_COUNSELOR ? $counselorKind : (actKindFor_($a, $kind) ?: $kind));
      $extra = $a === ACT_TO_DEPUTY ? $reason : ($a === ACT_MOVE && $moveTo !== '' ? 'إلى ' . classInfo_($moveTo)['label'] . ($note !== '' ? ' – ' . $note : '') : $note);
      return toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => $a . ($extra !== '' ? ' – ' . $extra : ''), 'by' => $u->username, 'at' => $at, 'kind' => $k]);
    }, $acts));
    if (in_array(ACT_TO_DEPUTY, $acts, true)) $newRefs[] = ['target' => 'deputy', 'to' => '', 'kind' => $kind, 'reason' => $reason];
    if (in_array(ACT_TO_COUNSELOR, $acts, true)) {
      $da = implode('، ', af_($acts, 'isDeputyAct_'));
      $newRefs[] = ['target' => 'counselor', 'kind' => $counselorKind, 'reason' => $da !== '' ? $da : ($note !== '' ? $note : (($lastDep && truthy_($lastDep->reason)) ? $lastDep->reason : '')), 'to' => implode(',', array_map(function ($x) { return $x->username; }, af_(read_('Users'), function ($x) use ($s) { return $x->role === 'counselor' && $x->active !== '0' && in_array($s->classKey, scope_($x), true); })))];
    }
    if ($u->role === 'deputy' || $u->role === 'admin') {
      $dActs = af_($acts, function ($a) use ($lastDep) { return $a !== ACT_CONTACT && ($a !== ACT_TO_COUNSELOR || ($lastDep && $lastDep->kind === 'C')); });
      if ($dActs) foreach ($refs as $r) {
        if ($r->studentId === $s->id && $r->target === 'deputy' && $r->status === 'open') {
          $r->status = 'done'; $r->note = implode('، ', $dActs) . ($note !== '' ? ' – ' . $note : ''); $r->doneBy = $u->username; $r->doneAt = $at; $changed = true;
        }
      }
    }
    if ($changed) rewrite_('Referrals', $refs);
    if ($newRefs) append_('Referrals', array_map(function ($n) use ($t, $s, $u) { return toRow_('Referrals', ['id' => substr(uuid_(), 0, 8), 'date' => $t, 'studentId' => $s->id, 'target' => $n['target'], 'toUser' => $n['to'], 'by' => $u->username, 'status' => 'open', 'note' => '', 'doneBy' => '', 'doneAt' => '', 'kind' => $n['kind'] ?: '', 'reason' => $n['reason'] ?: '']); }, $newRefs));
    if ($moveTo !== '') { moveStudent_($s->id, $moveTo); $msg[] = 'نُقل الطالب إلى فصل ' . classInfo_($moveTo)['label']; }
    return ['ok' => true, 'msg' => implode(' · ', $msg), 'closed' => $changed];
  });
}
