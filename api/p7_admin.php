<?php
/* التقارير الدورية، الإدارة: المستخدمون والطلاب، حضور المعلمين والانتظار، الاستيراد، التقويم */

function report_($u, $p) {
  global $GRADE_NAMES, $LEVEL_RANK;
  $kind = truthy_($p['kind'] ?? '') ? $p['kind'] : 'week';
  if ($kind === 'term') {
    $T = first_(terms_(), function ($t) use ($p) { return $t['n'] === num_($p['term'] ?? ''); }) ?: termOf_(today_());
    if (!$T || !$T['start']) err_('حدّد بداية ونهاية الفصل من الإدارة ← التقويم والإعدادات');
    $from = $T['start']; $to = $T['end'] ?: today_(); $title = 'تقرير الغياب – ' . $T['name'];
  } else {
    $from = normDate_($p['from'] ?? '') ?: today_(); $to = normDate_($p['to'] ?? '') ?: $from;
    if ($kind === 'week') { while (wday_($from) !== 0) $from = addDays_($from, -1); $to = addDays_($from, 4); }
    if ($kind === 'day') $to = $from;
    $title = ['day' => 'تقرير الغياب اليومي', 'week' => 'تقرير الغياب الأسبوعي', 'month' => 'تقرير الغياب الشهري'][$kind] ?? 'تقرير الغياب';
    $T = termOf_($from);
  }
  $today = today_(); $asOf = strcmp($to, $today) < 0 ? $to : $today;
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $studs = af_(students_(), function ($s) use ($sc) { return isset($sc[$s->classKey]); });
  $stu = []; foreach ($studs as $s) $stu[$s->id] = $s;
  $allDays = studyDays_(clampStart_($from), ($kind === 'month' || $kind === 'term') && strcmp($to, $today) > 0 ? $today : $to);
  $rec = []; $recClass = [];
  foreach ($allDays as $d) if (strcmp($d, $today) <= 0) $rec[$d] = 1;
  foreach (jsKeys_($sc) as $k) $recClass[$k] = $rec;
  $obs = af_($allDays, function ($d) use ($rec) { return isset($rec[$d]); });
  $cols = []; $colOf = [];
  if ($kind === 'week') {
    foreach ([0, 1, 2, 3, 4] as $i) { $d = addDays_($from, $i); $colOf[$d] = count($cols); $cols[] = ['key' => $d, 'date' => $d, 'study' => in_array($d, $allDays, true)]; }
  } elseif ($kind !== 'day') {
    foreach ($allDays as $d) {
      $su = $d; while (wday_($su) !== 0) $su = addDays_($su, -1);
      $n = count($cols);
      if (!$n || $cols[$n - 1]['key'] !== $su) { $cols[] = ['key' => $su, 'week' => weekNo_($d), 'from' => $d, 'to' => $d, 'days' => 0]; $n++; }
      $cols[$n - 1]['to'] = $d; $cols[$n - 1]['days']++; $colOf[$d] = $n - 1;
    }
  }
  $rows = []; $gi = [];
  for ($g = 1; $g <= 6; $g++) {
    $n = cnt_($studs, function ($s) use ($g) { return $s->grade === $g; });
    if (!$n) continue;
    $gi[$g] = count($rows);
    $rows[] = ['grade' => $g, 'name' => $GRADE_NAMES[$g], 'n' => $n, 'per' => array_fill(0, count($cols), 0), 'total' => 0, 'late' => 0, 'exc' => 0, 'pct' => 0, 'frequent' => 0, 'sd' => 0];
  }
  $classes = []; $absIn = [];
  foreach ($studs as $s) {
    if (!isset($classes[$s->classKey])) $classes[$s->classKey] = ['key' => $s->classKey, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'n' => 0, 'absent' => 0, 'late' => 0, 'exc' => 0, 'days' => count($recClass[$s->classKey] ?? []), 'names' => []];
    $classes[$s->classKey]['n']++;
  }
  foreach (read_('Daily') as $r) {
    $s = $stu[$r->studentId] ?? null;
    if (!$s || strcmp($r->date, $from) < 0 || strcmp($r->date, $to) > 0 || empty(($recClass[$s->classKey] ?? [])[$r->date])) continue;
    $ri = $gi[$s->grade]; $ck = $s->classKey;
    if ($r->status === 'A') {
      $rows[$ri]['total']++; $classes[$ck]['absent']++; $absIn[$s->id] = ($absIn[$s->id] ?? 0) + 1;
      if (isset($colOf[$r->date])) $rows[$ri]['per'][$colOf[$r->date]]++;
      if ($kind === 'day') $classes[$ck]['names'][] = $s->name;
    } elseif ($r->status === 'E') { $rows[$ri]['exc']++; $classes[$ck]['exc']++; }
    else { $rows[$ri]['late']++; $classes[$ck]['late']++; }
  }
  foreach (jsKeys_($classes) as $k) {
    $c = &$classes[$k];
    $c['pct'] = $c['n'] && $c['days'] ? jsRound_($c['absent'] / ($c['n'] * $c['days']) * 1000) / 10 : 0;
    $rows[$gi[$c['grade']]]['sd'] += $c['n'] * $c['days'];
    unset($c);
  }
  foreach ($rows as &$r) $r['pct'] = $r['sd'] ? jsRound_($r['total'] / $r['sd'] * 1000) / 10 : 0;
  unset($r);
  $clsList = array_map(function ($k) use ($classes) { return $classes[$k]; }, jsKeys_($classes));
  ssort_($clsList, function ($a, $b) { return ($a['grade'] - $b['grade']) ?: (num_(explode('-', $a['key'])[1]) - num_(explode('-', $b['key'])[1])); });
  $missing = $kind === 'day' && $allDays ? array_map(function ($c) { return $c['label']; }, af_($clsList, function ($c) { return !$c['days']; })) : [];
  $st = stats_($asOf); $open = syncFollowUps_(); $la = lastActions_();
  $freq = [];
  foreach ($studs as $s) {
    $x = $st[$s->id] ?? null;
    $lvl = ($x && $x['level']) ? $x['level'] : (isset($open[$s->id]) && $open[$s->id]->level ? $open[$s->id]->level : '');
    if (!$lvl || strcmp($from, $today) > 0) continue;
    if ($kind === 'day' && empty($absIn[$s->id])) continue;
    $freq[] = ['name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'level' => $lvl, 'streak' => $x['streak'] ?? null, 'absent' => $x['absent'] ?? null, 'inRange' => $absIn[$s->id] ?? 0, 'pct' => $x['pct'] ?? null, 'action' => isset($la[$s->id]) ? $la[$s->id]->action : ''];
    if (isset($gi[$s->grade])) $rows[$gi[$s->grade]]['frequent']++;
  }
  ssort_($freq, function ($a, $b) use ($LEVEL_RANK) { return ($LEVEL_RANK[$b['level']] - $LEVEL_RANK[$a['level']]) ?: (($a['grade'] - $b['grade']) ?: ($b['pct'] <=> $a['pct'])); });
  $top = array_map(function ($id) use ($stu, $absIn, $st) { $s = $stu[$id]; return ['name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'n' => $absIn[$id], 'pct' => isset($st[$id]) ? $st[$id]['pct'] : 0]; }, jsKeys_($absIn));
  ssort_($top, function ($a, $b) { return $b['n'] - $a['n']; });
  $top = array_slice($top, 0, 15);
  $sumSD = 0; $totA = 0; $totL = 0; $totE = 0;
  foreach ($rows as $r) { $sumSD += $r['sd']; $totA += $r['total']; $totL += $r['late']; $totE += $r['exc']; }
  return [
    'kind' => $kind, 'title' => $title, 'from' => $from, 'to' => $to, 'term' => $T ? ['n' => $T['n'], 'name' => $T['name'], 'days' => $T['days']] : null,
    'weekFrom' => weekNo_($from), 'weekTo' => weekNo_($to),
    'studyDays' => count($allDays), 'observed' => count($obs), 'cols' => $cols, 'rows' => $rows, 'classes' => $clsList, 'missing' => $missing,
    'frequent' => $freq, 'top' => $kind === 'day' || $kind === 'week' ? [] : $top,
    'total' => ['n' => count($studs), 'absent' => $totA, 'late' => $totL, 'exc' => $totE, 'pct' => $sumSD ? jsRound_($totA / $sumSD * 1000) / 10 : 0],
    'termDays' => $T ? $T['days'] : 0, 'terms' => terms_(), 'settings' => settings_(),
  ];
}

/* ====================== الإدارة ====================== */
$ROLE_RANK_ = ['admin' => 0, 'principal' => 1, 'deputy' => 2, 'counselor' => 3, 'teacher' => 4, 'staff' => 5, 'viewer' => 5, 'late' => 5];
function sortUsers_($arr) {
  global $ROLE_RANK_;
  $w = []; $i = 0; foreach ($arr as $x) $w[] = ['x' => $x, 'i' => $i++];
  ssort_($w, function ($a, $b) use ($ROLE_RANK_) {
    $ra = $ROLE_RANK_[$a['x']->role] ?? 9; $rb = $ROLE_RANK_[$b['x']->role] ?? 9;
    return ($ra - $rb) ?: (localeCmp_(normName_($a['x']->name), normName_($b['x']->name)) ?: ($a['i'] - $b['i']));
  });
  return array_map(function ($o) { return $o['x']; }, $w);
}
function listUsers_() {
  global $ROLE_NAMES;
  return array_map(function ($x) use ($ROLE_NAMES) {
    $o = ['username' => $x->username, 'name' => $x->name, 'role' => $x->role, 'roleName' => roleName_($x), 'classes' => $x->classes, 'active' => $x->active !== '0'];
    foreach (['fullName', 'nid', 'mobile', 'rank', 'spec', 'job', 'jobNo', 'degree', 'email', 'noWait'] as $k) $o[$k] = ($x->$k ?? '') ?: '';
    return $o;
  }, sortUsers_(read_('Users')));
}
function saveUser_($u, $p) {
  global $ROLE_NAMES;
  mgr_($u);
  if ($u->role === 'deputy') err_('إدارة المستخدمين غير متاحة للوكيل');
  $isLab = ($p['role'] ?? '') === 'lab'; if ($isLab) $p['role'] = LAB_BASE;
  if (!truthy_($p['name'] ?? '') || !isset($ROLE_NAMES[$p['role'] ?? ''])) err_('أكمل الاسم والدور');
  if ($p['role'] === 'admin' && $u->role !== 'admin' && $u->role !== 'principal') err_('إضافة مسؤول نظام للمدير ومسؤول النظام فقط');
  return withLock_(function () use ($u, $p, $isLab) {
    $all = read_('Users'); $x = first_($all, function ($a) use ($p) { return $a->username === ($p['username'] ?? null); });
    if (!$x) {
      if (!truthy_($p['password'] ?? '')) err_('أدخل رقماً سرياً للمستخدم الجديد');
      $x = (object)['username' => 'u' . substr(str_replace('-', '', uuid_()), 0, 10), 'salt' => newSalt_()];
      $all[] = $x;
    }
    $x->name = jsTrim_(str_($p['name'])); $x->role = $p['role']; $x->classes = jsTrim_(str_($p['classes'] ?? '')); $x->active = ($p['active'] ?? null) === false ? '0' : '1';
    foreach (['fullName', 'nid', 'mobile', 'rank', 'spec', 'job', 'jobNo', 'degree', 'email'] as $k) if (isset($p[$k])) $x->$k = jsTrim_(str_($p[$k]));
    if ($isLab) $x->job = LAB_JOB; elseif (($x->job ?? '') === LAB_JOB) $x->job = '';
    if (isset($p['noWait'])) $x->noWait = truthy_($p['noWait']) ? '1' : '';
    if (truthy_($p['password'] ?? '')) { $x->salt = newSalt_(); $x->hash = hash_($x->salt, str_($p['password'])); pwMark_($x->username, false); revoke_($x->username); }
    rewrite_('Users', $all);
    return ['ok' => true, 'list' => listUsers_()];
  });
}
function deleteUser_($u, $p) {
  mgr_($u);
  if ($u->role === 'deputy') err_('إدارة المستخدمين غير متاحة للوكيل');
  if (($p['username'] ?? null) === $u->username) err_('لا يمكنك حذف حسابك');
  $tgt = first_(read_('Users'), function ($x) use ($p) { return $x->username === ($p['username'] ?? null); });
  if ($tgt && $tgt->role === 'admin') err_('لا يمكن حذف حساب مسؤول النظام – يمكن إيقافه فقط');
  return withLock_(function () use ($p) {
    rewrite_('Users', af_(read_('Users'), function ($x) use ($p) { return $x->username !== ($p['username'] ?? null); }));
    return ['ok' => true, 'list' => listUsers_()];
  });
}
function listStudents_($u, $p) {
  $ck = $p['classKey'] ?? '';
  if (!canSee_($u, $ck) && (!isMgr_($u) || depCls_($u))) err_('خارج صلاحيتك');
  $out = [];
  foreach (read_('Students') as $s) if (ck_($s->grade, $s->cls) === $ck) $out[] = ['id' => $s->id, 'name' => $s->name, 'grade' => num_($s->grade), 'cls' => num_($s->cls), 'phone' => $s->phone, 'active' => $s->active !== '0'];
  return ['list' => $out];
}
// رقم الطالب الجديد: أرقام أو حروف إنجليزية فقط. الأرقام المسجلة من قبل تبقى كما هي
function stuIdOk_($id) { return (bool)preg_match('/^[0-9A-Za-z_-]{1,30}\z/', $id); }
function allStu_($u) { if (depCls_($u)) err_('استيراد الطلاب والجوالات للوكيل غير المقيد بفصول وللمدير ومسؤول النظام'); }
function saveStudent_($u, $p) {
  if (!isMgr_($u) && $u->role !== 'staff') err_('غير مسموح');
  if ((!isMgr_($u) || depCls_($u)) && !canSee_($u, ck_($p['grade'] ?? '', $p['cls'] ?? ''))) err_('خارج صلاحيتك');
  if (!truthy_($p['id'] ?? '') || !truthy_($p['name'] ?? '') || !n0_($p['grade'] ?? '') || !n0_($p['cls'] ?? '')) err_('أكمل الهوية والاسم والصف والفصل');
  return withLock_(function () use ($u, $p) {
    $id = jsTrim_(str_($p['id']));
    $all = read_('Students'); $x = first_($all, function ($s) use ($id) { return $s->id === $id; });
    if (!$x && !stuIdOk_($id)) err_('رقم الهوية يُكتب بالأرقام الإنجليزية فقط');
    $oid = jsTrim_(str_($p['oldId'] ?? ''));
    if (!isMgr_($u) || depCls_($u)) foreach ($all as $s) if (($s->id === $id || ($oid !== '' && $s->id === $oid)) && !canSee_($u, ck_($s->grade, $s->cls))) err_('الطالب خارج صلاحيتك');
    // تغيير رقم الهوية لطالب موجود: يُنقل سجله كله إلى الرقم الجديد بدل إنشاء طالب ثانٍ (طلب المستخدم 2026-12-19)
    if ($oid !== '' && $oid !== $id) {
      $o = first_($all, function ($s) use ($oid) { return $s->id === $oid; });
      if ($o) {
        if ($x && normName_($x->name) !== normName_($o->name)) err_('رقم الهوية ' . $id . ' مسجل لطالب آخر: ' . $x->name);
        stuRenameId_($oid, $id);
        if ($x) $all = array_values(array_filter($all, function ($s) use ($oid) { return $s->id !== $oid; }));
        else { $o->id = $id; $x = $o; }
      }
    }
    if (!$x) { $x = (object)['id' => $id]; $all[] = $x; }
    $x->name = jsTrim_(str_($p['name'])); $x->grade = str_(num_($p['grade'])); $x->cls = str_(num_($p['cls'])); $x->phone = normPhone_($p['phone'] ?? ''); $x->active = ($p['active'] ?? null) === false ? '0' : '1';
    rewrite_('Students', $all);
    return ['ok' => true];
  });
}
// ينقل كل سجلات الطالب من رقم هوية إلى آخر؛ عند التعارض في نفس اليوم/الحصة يبقى سجل الرقم الجديد
function stuRenameId_($old, $new) {
  $pdo = db_();
  $T = ['Daily' => 'studentId', 'DailyArc' => 'studentId', 'Periods' => 'studentId', 'PeriodsArc' => 'studentId', 'PeriodAbs' => 'studentId', 'Actions' => 'studentId', 'FollowUps' => 'studentId', 'Referrals' => 'studentId', 'Pledges' => 'studentId', 'Visits' => 'studentId', 'Dismissals' => 'studentId', 'MadStu' => 'studentId', 'StudentFiles' => 'sid', 'StudentNotes' => 'sid', 'StudentInfo' => 'id'];
  $K = ['Daily' => ['date'], 'DailyArc' => ['date'], 'Periods' => ['date', 'period'], 'PeriodsArc' => ['date', 'period'], 'PeriodAbs' => ['date', 'period'], 'StudentInfo' => []];
  foreach ($T as $t => $c) {
    $tb = q_(tbl_($t)); $cq = q_($c);
    if (isset($K[$t])) {
      $cols = $K[$t];
      if (!$cols) { $n = $pdo->prepare("SELECT COUNT(*) FROM $tb WHERE $cq=?"); $n->execute([$new]); if ((int)$n->fetchColumn()) $pdo->prepare("DELETE FROM $tb WHERE $cq=?")->execute([$old]); }
      else {
        $sel = $pdo->prepare('SELECT ' . implode(',', array_map('q_', $cols)) . " FROM $tb WHERE $cq=?"); $sel->execute([$new]);
        $del = $pdo->prepare("DELETE FROM $tb WHERE $cq=? AND " . implode(' AND ', array_map(function ($k) { return q_($k) . '=?'; }, $cols)));
        foreach ($sel->fetchAll(PDO::FETCH_NUM) as $r) $del->execute(array_merge([$old], $r));
      }
    }
    $pdo->prepare("UPDATE $tb SET $cq=? WHERE $cq=?")->execute([$new, $old]);
    touch_($t);
  }
  resetCache_();
}
function dropStuCache_() { global $_cache; unset($_cache['_students'], $_cache['_stuMap'], $_cache['_allcls']); foreach (array_keys($_cache) as $k) if (strpos($k, '_scope_') === 0 || strpos($k, '_stats_') === 0) unset($_cache[$k]); }
function moveStudent_($id, $classKey) {
  $all = read_('Students'); $x = first_($all, function ($st) use ($id) { return $st->id === $id; });
  if (!$x) err_('الطالب غير موجود');
  $a = explode('-', $classKey); $x->grade = str_(num_($a[0])); $x->cls = str_(num_($a[1] ?? ''));
  rewrite_('Students', $all); dropStuCache_();
}
function transferStudent_($u, $p) {
  mgr_($u);
  $id = str_($p['id'] ?? ''); if (depCls_($u)) stuOf_($u, ['id' => $id]);
  if (truthy_($p['out'] ?? '')) {
    return withLock_(function () use ($u, $id) {
      $all = read_('Students'); $x = first_($all, function ($st) use ($id) { return $st->id === $id; });
      if (!$x) err_('الطالب غير موجود');
      $x->active = '0';
      rewrite_('Students', $all); dropStuCache_();
      append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $id, 'action' => 'نقل إداري إلى مدرسة أخرى', 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
      return ['ok' => true];
    });
  }
  $k = preg_replace('/\//', '-', str_($p['classKey'] ?? ''), 1);
  if (!in_array($k, allClasses_(), true)) err_('الفصل غير موجود');
  return withLock_(function () use ($u, $id, $k) {
    moveStudent_($id, $k);
    append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $id, 'action' => 'نقل إداري إلى فصل ' . classInfo_($k)['label'], 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    return ['ok' => true];
  });
}

/* ---------- حضور المعلمين وحصص الانتظار ---------- */
function teachersDay_($u, $p) {
  global $ROLE_NAMES;
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $w = wday_($date); $n = periodsOn_($date);
  $allS = isEdu_($u) && truthy_($p['all'] ?? ''); $RO = ['teacher' => 0, 'principal' => 1, 'deputy' => 2, 'counselor' => 3, 'staff' => 4, 'viewer' => 4, 'late' => 5, 'admin' => 6];
  // edu managers (admin/principal/edu deputy) see every user, any role, active or not
  $teachers = af_(read_('Users'), function ($x) use ($allS, $u) { return truthy_($x->username) && ($allS || ($x->active !== '0' && $x->role === 'teacher' && myTeacher_($u, $x->username))); });
  ssort_($teachers, function ($a, $b) use ($RO) { return (($RO[$a->role] ?? 0) - ($RO[$b->role] ?? 0)) ?: localeCmp_($a->name, $b->name); });
  $abs = []; $subs = []; $names = userNames_(); $dc = depCls_($u);
  foreach (read_('TeacherAbsence') as $r) if ($r->date === $date) $abs[$r->teacher] = $r;
  $reads = [];
  $seens = [];
  foreach (read_('Substitutes') as $r) if ($r->date === $date) { $subs[$r->classKey . '|' . $r->period] = $r->sub; if (truthy_($r->readAt)) $reads[$r->classKey . '|' . $r->period] = $r->readAt; if (truthy_($r->seenAt ?? '')) $seens[$r->classKey . '|' . $r->period] = $r->seenAt; }
  // حالة وصول تكليف الانتظار للمعلم البديل: اطّلع / وصله إشعار الجوال / ظهر له في التطبيق / لم يصله شيء
  $hasPush = []; foreach (read_('PushSubs') as $x) $hasPush[$x->username] = 1;
  $pq = []; foreach (read_('PushQ') as $q) if ($q->page === 'wait') $pq[$q->username][] = $q;
  $wst = function ($key, $per, $label, $sub) use ($reads, $seens, $hasPush, $pq, $date) {
    if ($sub === '') return ['', 0];
    $hm = function ($t) { return sl_(str_($t), 11, 16); };
    if (isset($reads[$key])) return ['✓ اطّلع المعلم البديل ' . $hm($reads[$key]), 1];
    $pre = 'الحصة ' . $per . ' – الفصل ' . $label; $sent = ''; $queued = false;
    foreach ($pq[$sub] ?? [] as $q) if (mb_strpos(str_($q->body), $pre) === 0) { $queued = true; if (truthy_($q->sent)) $sent = $q->sent; }
    $ended = $date < today_() || ($date === today_() && periodStart_($date, $per) !== null && periodEnded_($date, $per));
    if ($sent !== '') $t = 'وصله إشعار على جواله ' . $hm($sent) . ' ولم يضغط «تم الاطلاع»';
    elseif (isset($seens[$key])) $t = 'ظهر له التنبيه في التطبيق ' . $hm($seens[$key]) . ' ولم يضغط «تم الاطلاع»';
    elseif (!isset($hasPush[$sub])) $t = 'لم يصله شيء بعد: إشعارات الجوال غير مفعّلة لديه، وسيظهر له التنبيه عند فتح التطبيق';
    elseif ($queued) $t = 'أُرسل إشعار لجواله ولم يصل جهازه بعد';
    else $t = 'لم يصله شيء بعد';
    return [$t . ($ended ? ' (انتهت الحصة)' : ''), 0];
  };
  $sched = $w <= 4 ? af_(read_('Schedule'), function ($r) use ($w, $n) { return num_($r->day) === $w + 1 && num_($r->period) <= $n; }) : [];
  $busy = [];
  foreach ($sched as $r) $busy[$r->teacher . '|' . $r->period] = 1;
  foreach (jsKeys_($subs) as $k) if (truthy_($subs[$k])) $busy[$subs[$k] . '|' . explode('|', $k)[1]] = 1;
  // من أُعطي انتظاراً في هذا اليوم يختفي من بقية الانتظارات، ويعود إذا أُلغي تكليفه (طلب المستخدم 2026-12-16)
  $asg = []; foreach (jsKeys_($subs) as $k) if (truthy_($subs[$k])) $asg[$subs[$k]] = ($asg[$subs[$k]] ?? 0) + 1;
  $load = []; foreach ($sched as $r) $load[$r->teacher] = ($load[$r->teacher] ?? 0) + 1;
  foreach ($asg as $k => $v) $load[$k] = ($load[$k] ?? 0) + $v;
  $allT = af_(read_('Users'), function ($x) { return truthy_($x->username) && $x->role === 'teacher' && $x->active !== '0'; }); // كل معلمي المدرسة لتغطية الحصص المتبقية
  $list = array_map(function ($t) use ($sched, $abs, $date, $dc, $subs, $reads, $names, $teachers, $busy, $ROLE_NAMES, $wst, $asg, $load, $allT) {
    $mine = af_($sched, function ($r) use ($t) { return $r->teacher === $t->username; });
    ssort_($mine, function ($a, $b) { return num_($a->period) - num_($b->period); });
    $a = $abs[$t->username] ?? null; $sv = $a ? ($a->status ?: 'A') : '';
    return ['username' => $t->username, 'name' => sn_($t->name) . ($t->active === '0' ? ' (موقوف)' : ''), 'role' => $t->role, 'roleName' => roleName_($t), 'active' => $t->active !== '0',
      'absent' => $a !== null && $sv === 'A', 'absEx' => $a !== null && $sv === 'A' && ($a->excuse ?? '') === '1', 'excused' => $a !== null && $a->status === 'E', 'late' => $a !== null && $a->status === 'L', 'early' => $a !== null && $a->status === 'X',
      'saved' => $sv, 'lateMin' => $a && $a->status === 'L' ? lateMin_($date, $a->time) : 0, 'time' => $a ? ($a->time ?: '') : '', 'count' => count($mine),
      'periods' => !$a ? [] : am_(af_($mine, function ($r) use ($a, $date, $dc) { return offP_($a, $date, $r->period) && (!$dc || !empty($dc[$r->classKey])); }), function ($r) use ($subs, $reads, $names, $teachers, $abs, $date, $busy, $wst, $asg, $load, $allT) {
        $key = $r->classKey . '|' . $r->period; $sub = $subs[$key] ?? ''; $ws = $wst($key, num_($r->period), classInfo_($r->classKey)['label'], $sub);
        return ['period' => num_($r->period), 'classKey' => $r->classKey, 'label' => classInfo_($r->classKey)['label'], 'sub' => $sub, 'readAt' => $reads[$key] ?? '', 'ws' => $ws[0], 'wsOk' => $ws[1], 'subName' => ($names[$sub] ?? '') ?: '',
          'free' => waitFree_($teachers, $abs, $date, $r, $busy, $sub, $asg, $load, $allT)];
      })];
  }, $teachers);
  return ['date' => $date, 'studyDay' => canRecU_($u, $date), 'periods' => $n, 'teachers' => $list];
}
function saveTeacherAbsence_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $set = [];
  if (!canRecU_($u, $date)) err_('هذا اليوم ليس يوماً دراسياً – لا يمكن تسجيل حضور المعلمين');
  foreach (($p['absent'] ?? []) ?: [] as $x) $set[str_($x)] = 1;
  $aex = []; foreach (($p['absentEx'] ?? []) ?: [] as $x) $aex[str_($x)] = 1;
  $ex = []; foreach (($p['excused'] ?? []) ?: [] as $x) if (is_array($x) && truthy_($x['u'] ?? '') && !isset($set[$x['u']])) $ex[$x['u']] = str_($x['time'] ?? '');
  $lt = []; foreach (($p['late'] ?? []) ?: [] as $x) if (is_array($x) && truthy_($x['u'] ?? '') && !isset($set[$x['u']]) && !isset($ex[$x['u']])) $lt[$x['u']] = str_($x['time'] ?? '');
  $xe = []; foreach (($p['early'] ?? []) ?: [] as $x) if (is_array($x) && truthy_($x['u'] ?? '') && !isset($set[$x['u']]) && !isset($ex[$x['u']]) && !isset($lt[$x['u']])) $xe[$x['u']] = str_($x['time'] ?? '');
  $nr = [];
  foreach ($xe as $k => $v) $nr[$k] = (object)['status' => 'X', 'time' => $v];
  foreach ($lt as $k => $v) $nr[$k] = (object)['status' => 'L', 'time' => $v];
  foreach ($set as $k => $v) $nr[$k] = (object)['status' => 'A', 'time' => ''];
  foreach ($ex as $k => $v) $nr[$k] = (object)['status' => 'E', 'time' => $v];
  return withLock_(function () use ($u, $p, $date, $set, $ex, $lt, $xe, $nr, $aex) {
    $allS = isEdu_($u) && truthy_($p['all'] ?? '');
    $old = []; foreach (read_('TeacherAbsence') as $r) if ($r->date === $date) $old[$r->teacher] = $r;
    $rows = af_(read_('TeacherAbsence'), function ($r) use ($date, $allS, $u) { return $r->date !== $date || (!$allS && !myTeacher_($u, $r->teacher)); }); $at = now_(); $n0 = count($rows);
    foreach (jsKeys_($set) as $x) $rows[] = (object)['date' => $date, 'teacher' => (string)$x, 'by' => $u->username, 'at' => $at, 'status' => 'A', 'time' => '', 'excuse' => isset($aex[$x]) ? '1' : ''];
    foreach (jsKeys_($ex) as $x) $rows[] = (object)['date' => $date, 'teacher' => (string)$x, 'by' => $u->username, 'at' => $at, 'status' => 'E', 'time' => $ex[$x]];
    foreach (jsKeys_($lt) as $x) $rows[] = (object)['date' => $date, 'teacher' => (string)$x, 'by' => $u->username, 'at' => $at, 'status' => 'L', 'time' => $lt[$x]];
    foreach (jsKeys_($xe) as $x) $rows[] = (object)['date' => $date, 'teacher' => (string)$x, 'by' => $u->username, 'at' => $at, 'status' => 'X', 'time' => $xe[$x]];
    // الإجراء المتخذ (مساءلة / تحديد نوع الغياب) يبقى ما دامت الحالة نفسها
    for ($i = $n0; $i < count($rows); $i++) { $o = $old[$rows[$i]->teacher] ?? null;
      if ($o && $o->status === $rows[$i]->status) { $rows[$i]->act = $o->act ?? ''; $rows[$i]->actAt = $o->actAt ?? ''; $rows[$i]->actBy = $o->actBy ?? ''; } }
    rewrite_('TeacherAbsence', $rows);
    $subs = read_('Substitutes');
    $keep = af_($subs, function ($r) use ($date, $allS, $u, $nr) { return $r->date !== $date || (!$allS && !myTeacher_($u, $r->teacher)) || (offP_($nr[$r->teacher] ?? null, $date, $r->period) && !offP_($nr[$r->sub] ?? null, $date, $r->period)); });
    if (count($keep) !== count($subs)) rewrite_('Substitutes', $keep);
    return teachersDay_($u, ['date' => $date, 'all' => $p['all'] ?? null]);
  });
}
function saveSubstitute_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $per = str_(num_($p['period'] ?? '')); $k = str_($p['classKey'] ?? ''); $sb = truthy_($p['sub'] ?? '') ? str_($p['sub']) : '';
  return withLock_(function () use ($u, $date, $per, $k, $sb) {
    $w = wday_($date);
    $orig = first_(read_('Schedule'), function ($r) use ($w, $per, $k) { return num_($r->day) === $w + 1 && $r->period === $per && $r->classKey === $k; });
    if (!$orig) err_('الحصة غير موجودة في الجدول');
    if ($sb !== '') {
      $clash = any_(read_('Substitutes'), function ($r) use ($date, $per, $sb, $k) { return $r->date === $date && $r->period === $per && $r->sub === $sb && $r->classKey !== $k; }) ||
        any_(read_('Schedule'), function ($r) use ($w, $per, $sb) { return num_($r->day) === $w + 1 && $r->period === $per && $r->teacher === $sb; });
      if ($clash) err_('المعلم البديل لديه حصة في الوقت نفسه');
      $su = first_(read_('Users'), function ($x) use ($sb) { return $x->username === $sb; });
      if ($su && $su->noWait === '1') err_('هذا المعلم لا يأخذ حصص انتظار');
      $sr = first_(read_('TeacherAbsence'), function ($x) use ($date, $sb) { return $x->date === $date && $x->teacher === $sb; });
      if (offP_($sr, $date, $per)) err_('المعلم البديل غائب أو مستأذن في هذه الحصة');
    }
    $rows = af_(read_('Substitutes'), function ($r) use ($date, $per, $k) { return !($r->date === $date && $r->period === $per && $r->classKey === $k); });
    if ($sb !== '') $rows[] = (object)['date' => $date, 'period' => $per, 'classKey' => $k, 'teacher' => $orig->teacher, 'sub' => $sb, 'by' => $u->username, 'at' => now_(), 'readAt' => ''];
    rewrite_('Substitutes', $rows);
    return teachersDay_($u, ['date' => $date]);
  });
}

/* ---------- الاستيراد ---------- */
function normPhone_($ph) {
  $ph = preg_replace('/\D/', '', str_($ph ?? ''));
  if (preg_match('/^9665\d{8}$/', $ph)) $ph = '0' . substr($ph, 3);
  elseif (preg_match('/^5\d{8}$/', $ph)) $ph = '0' . $ph;
  return $ph;
}
function importStudents_($u, $p) {
  mgr_($u); allStu_($u);
  $rows = ($p['rows'] ?? []) ?: [];
  if (!$rows) err_('الملف لا يحتوي طلاباً');
  return withLock_(function () use ($rows, $p) {
    $all = read_('Students'); $byId = []; $seen = []; $added = 0; $updated = 0; $bad = 0;
    foreach ($all as $s) $byId[$s->id] = $s;
    foreach ($rows as $r) {
      $id = jsTrim_(str_($r['id'] ?? ''));
      if ($id === '' || !n0_($r['grade'] ?? '') || !n0_($r['cls'] ?? '')) continue;
      $x = $byId[$id] ?? null;
      if (!$x && !stuIdOk_($id)) { $bad++; continue; }
      $seen[$id] = 1;
      if (!$x) { $x = (object)['id' => $id, 'phone' => '']; $all[] = $x; $byId[$id] = $x; $added++; } else $updated++;
      if (truthy_($r['name'] ?? '')) $x->name = jsTrim_(str_($r['name']));
      $x->grade = str_(num_($r['grade'])); $x->cls = str_(num_($r['cls'])); $x->active = '1';
    }
    $importedGrades = [];
    foreach ($rows as $r) $importedGrades[str_(num_($r['grade'] ?? ''))] = 1;
    $off = 0;
    if (truthy_($p['deactivateMissing'] ?? '')) foreach ($all as $s) if (!isset($seen[$s->id]) && isset($importedGrades[$s->grade]) && $s->active !== '0') { $s->active = '0'; $off++; }
    rewrite_('Students', $all);
    return ['ok' => true, 'added' => $added, 'updated' => $updated, 'deactivated' => $off, 'total' => count($seen), 'bad' => $bad];
  });
}
function importPhones_($u, $p) {
  mgr_($u); allStu_($u);
  return withLock_(function () use ($p) {
    $all = read_('Students'); $byId = []; $ok = 0;
    foreach ($all as $s) $byId[$s->id] = $s;
    foreach (($p['rows'] ?? []) ?: [] as $r) {
      $x = $byId[jsTrim_(str_($r['id'] ?? ''))] ?? null; $ph = normPhone_($r['phone'] ?? '');
      if ($x && $ph !== '') { $x->phone = $ph; $ok++; }
    }
    rewrite_('Students', $all);
    $missing = array_map(function ($s) { return $s->name . ' (' . $s->grade . '/' . $s->cls . ')'; }, af_($all, function ($s) { return $s->active !== '0' && !truthy_($s->phone ?? ''); }));
    return ['ok' => true, 'updated' => $ok, 'missing' => $missing];
  });
}
function normName_($s) {
  $s = str_($s ?? '');
  $s = preg_replace('/[أإآ]/u', 'ا', $s); $s = str_replace('ة', 'ه', $s); $s = str_replace('ى', 'ي', $s);
  $s = preg_replace('/^(أ|ا|د)\.\s*/u', '', $s); $s = preg_replace('/\s+/u', ' ', $s);
  return jsTrim_($s);
}
function importSchedule_($u, $p) {
  mgr_($u);
  $map = [];
  foreach (read_('Users') as $x) { $map[$x->username] = $x->username; $map[normName_($x->name)] = $x->username; }
  $out = []; $unknown = [];
  foreach (($p['rows'] ?? []) ?: [] as $r) {
    $day = n0_($r['day'] ?? ''); $per = n0_($r['period'] ?? ''); $k = ck_($r['grade'] ?? '', $r['cls'] ?? '');
    $t = ($map[jsTrim_(str_($r['teacher'] ?? ''))] ?? null) ?: ($map[normName_($r['teacher'] ?? '')] ?? null);
    if (!($day >= 1 && $day <= 5) || !($per >= 1 && $per <= 8) || !n0_($r['grade'] ?? '') || !n0_($r['cls'] ?? '')) continue;
    if (!$t) { $unknown[str_($r['teacher'] ?? 'undefined')] = 1; continue; }
    $out[] = (object)['day' => str_($day), 'period' => str_($per), 'classKey' => $k, 'teacher' => $t];
  }
  if (!$out) err_('لم تُقرأ أي حصة صالحة – تأكد أن المعلمين مضافون في المستخدمين بالأسماء نفسها');
  return withLock_(function () use ($out, $unknown) {
    rewrite_('Schedule', $out);
    return ['ok' => true, 'count' => count($out), 'unknown' => array_map('strval', jsKeys_($unknown))];
  });
}
function getSchedule_($u) {
  mgr_($u);
  $names = userNames_();
  return ['list' => array_map(function ($r) use ($names) { return ['day' => num_($r->day), 'period' => num_($r->period), 'label' => classInfo_($r->classKey)['label'], 'teacher' => ($names[$r->teacher] ?? '') ?: $r->teacher]; }, read_('Schedule'))];
}
function getCalendar_($u) { mgr_($u); return ['settings' => settings_(), 'holidays' => read_('Holidays')]; }
function saveCalendar_($u, $p) {
  global $DEFAULT_SETTINGS, $_cache;
  mgr_($u);
  if ($u->role === 'deputy') err_('التقويم والإعدادات غير متاحة للوكيل');
  return withLock_(function () use ($p, $DEFAULT_SETTINGS) {
    global $_cache;
    $cur = settings_(); $inc = ($p['settings'] ?? []) ?: [];
    foreach ($DEFAULT_SETTINGS as $k => $_) {
      if (array_key_exists($k, $inc)) $cur[$k] = preg_match('/(Start|End)$/', $k) ? normDate_($inc[$k]) : jsTrim_(str_($inc[$k]));
    }
    foreach (['term', 'termStart', 'termEnd', 'termDays'] as $k) unset($cur[$k]);
    rewrite_('Settings', array_map(function ($k) use ($cur) { return (object)['key' => (string)$k, 'value' => $cur[$k]]; }, jsKeys_($cur)));
    unset($_cache['_settings']);
    $h = [];
    foreach (($p['holidays'] ?? []) ?: [] as $x) { $f = normDate_($x['from'] ?? ''); if ($f === '') continue; $h[] = (object)['from' => $f, 'to' => normDate_($x['to'] ?? '') ?: $f, 'note' => ($x['note'] ?? '') ?: '']; }
    rewrite_('Holidays', $h);
    return ['ok' => true];
  });
}

/* حسابات لم تغيّر الرقم السري (لمسؤول النظام) */
function weakPw_($u, $p) {
  global $ROLE_NAMES;
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  $done = pwDone_(); $out = [];
  foreach (sortUsers_(read_('Users')) as $x) {
    if ($x->active === '0') continue;
    $def = passOk_($x, '123456');
    if (!$def && !empty($done[$x->username])) continue;
    $out[] = ['name' => $x->name, 'roleName' => roleName_($x), 'def' => $def];
  }
  return ['list' => $out, 'total' => count(af_(read_('Users'), function ($x) { return $x->active !== '0'; }))];
}
// رقم مؤقت عشوائي لكل حساب على 123456 (أو لكل من لم يغيّر رقمه عند all)؛ تُعرض الأرقام مرة واحدة ولا تُحفظ إلا كـ hash (طلب المستخدم 2026-12-22)
function weakPwReset_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  $all = truthy_($p['all'] ?? '');
  return withLock_(function () use ($u, $all) {
    $done = pwDone_(); $users = read_('Users'); $out = [];
    foreach (sortUsers_($users) as $x) {
      if ($x->active === '0' || $x->username === $u->username) continue;
      if (!passOk_($x, '123456') && !($all && empty($done[$x->username]))) continue;
      $n = (string)random_int(10000000, 99999999);
      $out[$x->username] = ['name' => $x->name, 'roleName' => roleName_($x), 'pw' => $n];
    }
    foreach ($users as $x) if (isset($out[$x->username])) { $x->salt = newSalt_(); $x->hash = hash_($x->salt, $out[$x->username]['pw']); }
    if ($out) rewrite_('Users', $users);
    foreach (array_keys($out) as $n) { pwMark_($n, false); revoke_($n); }
    return ['list' => array_values($out)];
  });
}

/* المعلمون المتاحون للانتظار: معلمو الوكيل الذين لم يأخذوا انتظاراً، الأقل حصصاً أولاً.
   إذا لم يبقَ منهم أحد: بقية معلمي المدرسة (x=2) ثم من أخذ انتظاراً اليوم (x=1)، والأقل حصصاً أولاً */
function waitFree_($teachers, $abs, $date, $r, $busy, $sub, $asg, $load, $allT) {
  $can = function ($o) use ($abs, $date, $r, $busy, $sub) { return $o->role === 'teacher' && $o->active !== '0' && $o->noWait !== '1' && !offP_($abs[$o->username] ?? null, $date, $r->period) && ($o->username === $sub || empty($busy[$o->username . '|' . $r->period])); };
  $mk = function ($o, $x) use ($load) { return ['u' => $o->username, 'name' => sn_($o->name), 'n' => $load[$o->username] ?? 0, 'x' => $x]; };
  $cmp = function ($p, $q) { return ($p['n'] - $q['n']) ?: localeCmp_($p['name'], $q['name']); };
  $mine = []; foreach ($teachers as $o) $mine[$o->username] = 1;
  $a = []; foreach (af_($teachers, $can) as $o) if ($o->username === $sub || empty($asg[$o->username])) $a[] = $mk($o, 0);
  ssort_($a, $cmp);
  if (any_($a, function ($f) use ($sub) { return $f['u'] !== $sub; })) return $a;
  $inA = []; foreach ($a as $f) $inA[$f['u']] = 1;
  $o2 = []; $b = [];
  foreach (af_($allT, $can) as $o) { if (isset($inA[$o->username])) continue; if ($o->username === $sub) { $a[] = $mk($o, 0); continue; } if (empty($asg[$o->username])) $o2[] = $mk($o, 2); else $b[] = $mk($o, 1); }
  ssort_($o2, $cmp); ssort_($b, $cmp);
  return array_merge($a, $o2, $b);
}
