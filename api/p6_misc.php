<?php
/* التوقيعات، متابعة الحالات، الجوالات، مساءلة المعلم، أوقات الحصص، البحث، جدول المعلم، التقرير الأسبوعي */

function sigs_($u) { if ($u->role === 'teacher') return (object)[]; $m = []; foreach (read_('Signatures') as $r) if (truthy_($r->data)) $m[$r->key] = $r->data; return (object)$m; }
function saveSig_($u, $p) {
  if ($u->role !== 'admin' && $u->role !== 'principal') err_('رفع التوقيعات لمسؤول النظام والمدير فقط');
  $k = str_($p['key'] ?? ''); $d = str_($p['data'] ?? '');
  if ($k === '') err_('المفتاح مطلوب');
  if ($d !== '' && (strlen($d) > 48000 || !preg_match('#^data:image/(png|jpeg);base64,[A-Za-z0-9+/]+={0,2}\z#', $d))) err_('صورة غير صالحة أو كبيرة');
  return withLock_(function () use ($u, $k, $d) { $rows = af_(read_('Signatures'), function ($r) use ($k) { return $r->key !== $k; }); if ($d !== '') $rows[] = (object)['key' => $k, 'data' => $d]; rewrite_('Signatures', $rows); return sigs_($u); });
}
function followCase_($u, $p) {
  if (!in_array($u->role, ['deputy', 'counselor', 'admin', 'principal'], true)) err_('غير مصرح');
  $note = jsTrim_(str_($p['note'] ?? '')); if ($note === '') err_('اكتب ما تم');
  $r = first_(read_('Referrals'), function ($x) use ($p) { return $x->id === str_($p['id'] ?? null); }); if (!$r) err_('الإحالة غير موجودة');
  $s = first_(students_(), function ($x) use ($r) { return $x->id === $r->studentId; }); if (!$s || !canSee_($u, $s->classKey)) err_('خارج صلاحيتك');
  append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $r->studentId, 'action' => 'متابعة الحالة – ' . $note, 'by' => $u->username, 'at' => now_(), 'kind' => $r->kind ?: ''])]);
  return ['ok' => true];
}
function mobiles_($u) { if (!canFollow_($u) && !isEdu_($u)) err_('غير مصرح'); $m = []; foreach (read_('Users') as $x) if (truthy_($x->mobile)) $m[$x->username] = $x->mobile; return (object)$m; }

function teacherForm_($u, $p) {
  eduOnly_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $tu = str_($p['teacher'] ?? '');
  $t = first_(read_('Users'), function ($x) use ($tu) { return $x->username === $tu; });
  if (!$t) err_('المعلم غير موجود');
  $mine = []; foreach (read_('TeacherAbsence') as $r) if ($r->teacher === $tu) $mine[$r->date] = $r;
  $rec = $mine[$date] ?? null;
  if (!$rec) err_('لم يُسجَّل للمعلم غياب أو تأخر أو خروج في هذا اليوم – احفظ الحضور أولاً');
  if ($rec->status === 'E') err_('المستأذن لا تصدر له مساءلة');
  $kind = $rec->status ?: 'A';
  $out = ['kind' => $kind, 'date' => $date, 'time' => $rec->time ?: '', 'settings' => settings_(),
    't' => ['name' => $t->name, 'fullName' => $t->fullName ?: $t->name, 'nid' => $t->nid ?: '', 'rank' => $t->rank ?: '', 'spec' => $t->spec ?: '', 'job' => $t->job ?: 'معلم', 'jobNo' => $t->jobNo ?: '', 'degree' => $t->degree ?: '', 'mobile' => $t->mobile ?: '']];
  if ($kind === 'A') {
    $T = termOf_($date); $days = ($T && $T['start'] !== '' && $T['end'] !== '') ? studyDays_($T['start'], $T['end']) : [$date]; $i = array_search($date, $days, true);
    if ($i === false) { $days = [$date]; $i = 0; }
    $a = $i; $b = $i; $isA = function ($d) use ($mine) { return isset($mine[$d]) && ($mine[$d]->status ?: 'A') === 'A'; };
    while ($a > 0 && $isA($days[$a - 1])) $a--;
    while ($b < count($days) - 1 && $isA($days[$b + 1])) $b++;
    $out['from'] = $days[$a]; $out['to'] = $days[$b]; $out['count'] = $b - $a + 1;
  } else {
    $s = periodStart_($date, 1);
    $out['start'] = fmtHM_($s); $out['threshold'] = $s === null ? '' : fmtHM_($s - 15);
    $out['lateMin'] = $kind === 'L' ? lateMin_($date, $rec->time) : 0;
  }
  return $out;
}
function teacherStats_($date, $u) {
  $tl = af_(read_('Users'), function ($x) use ($u) { return $x->role === 'teacher' && $x->active !== '0' && (!$u || myTeacher_($u, $x->username)); }); $st = [];
  foreach (read_('TeacherAbsence') as $r) if ($r->date === $date) $st[$r->teacher] = $r->status ?: 'A';
  $a = 0; $e = 0; $l = 0; $xx = 0;
  $nm = ['P' => [], 'L' => [], 'X' => [], 'E' => [], 'A' => []];
  foreach ($tl as $t) { $v = $st[$t->username] ?? null; if ($v === 'A') $a++; elseif ($v === 'E') $e++; elseif ($v === 'L') $l++; elseif ($v === 'X') $xx++; $nm[isset($nm[$v ?? '']) ? $v : 'P'][] = sn_($t->name); }
  $n = count($tl);
  return ['total' => $n, 'absent' => $a, 'excused' => $e, 'late' => $l, 'early' => $xx, 'present' => $n - $a - $e, 'pct' => $n ? jsRound_($a / $n * 1000) / 10 : 0, 'names' => $nm];
}
function hm_($s) { return preg_match('/^(\d{1,2}):(\d{2})/', str_($s ?? ''), $m) ? (int)$m[1] * 60 + (int)$m[2] : null; }
function periodStart_($date, $per) {
  $S = settings_(); $w = wday_($date);
  $list = array_map('trim', explode(',', str_(($w <= 1 ? $S['timesLong'] : $S['timesShort']) ?: '')));
  $i = num_($per) - 1;
  if (!is_int($i) || $i < 0) return null;
  return hm_($list[$i] ?? null);
}
function offP_($rec, $date, $per) {
  if (!$rec) return false;
  if ($rec->status === 'L') { $arr = hm_($rec->time); $ps = periodStart_($date, $per); return $arr !== null && $ps !== null && $arr > $ps; }
  if ($rec->status !== 'E' && $rec->status !== 'X') return true;
  $leave = hm_($rec->time); $start = periodStart_($date, $per);
  if ($leave === null || $start === null) return true;
  return $start + 10 > $leave;
}
const PERIOD_LEN = 40;
/* نهاية الحصة: الحصة الأخيرة تنتهي بالوقت المحدد في الإعدادات (نهاية الحصة الأخيرة)، وغيرها بعد 40 دقيقة من بدايتها */
function periodEnd_($date, $per) {
  $ps = periodStart_($date, $per); if ($ps === null) return null;
  $S = settings_(); $long = wday_($date) <= 1;
  $n = (int)num_($long ? $S['periodsLong'] : $S['periodsShort']); $last = hm_(($long ? $S['lastLong'] : $S['lastShort']) ?? '');
  if ($last !== null && $n > 0 && (int)num_($per) >= $n && $last > $ps) return $last;
  return $ps + PERIOD_LEN;
}
function periodEnded_($date, $per) {
  $t = today_();
  if (strcmp($date, $t) < 0) return true;
  if (strcmp($date, $t) > 0) return false;
  $pe = periodEnd_($date, $per);
  if ($pe === null) return true;
  return hm_(hhmm_()) >= $pe;
}
function findStudents_($u, $p) {
  if ($u->role === 'teacher') err_('غير متاح');
  $q = jsTrim_(str_($p['q'] ?? '')); $k = str_($p['classKey'] ?? ''); $sc = [];
  foreach (scope_($u) as $c) $sc[$c] = 1;
  $l = af_(students_(), function ($s) use ($sc, $k, $q) { return isset($sc[$s->classKey]) && ($k === '' || $s->classKey === $k) && ($q === '' || idx_($s->name, $q) >= 0 || idx_(str_($s->id), $q) === 0); });
  $out = array_map(function ($s) { return ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label']]; }, array_slice($l, 0, 60));
  ssort_($out, function ($a, $b) { return strcmp($a['label'], $b['label']) < 0 ? -1 : (strcmp($a['label'], $b['label']) > 0 ? 1 : localeCmp_($a['name'], $b['name'])); });
  return $out;
}
function canSeeRef_($u, $r) { return $u->role === 'principal' || canHandleRef_($u, $r); }

function myDay_($u, $p) {
  $date = ($u->role === 'teacher' && truthy_($p['date'] ?? '')) ? perDate_($u, $p) : today_(); $w = wday_($date);
  $out = ['date' => $date, 'name' => $u->name, 'periods' => periodsOn_($date), 'cells' => (object)[], 'done' => 0, 'total' => 0, 'absent' => false];
  if ($w > 4 || !isStudyDay_($date)) { $out['periods'] = 0; return $out; }
  if (any_(read_('TeacherAbsence'), function ($r) use ($date, $u) { return $r->date === $date && $r->teacher === $u->username && $r->status !== 'E' && $r->status !== 'L' && $r->status !== 'X'; })) { $out['absent'] = true; return $out; }
  $done = []; $subs = []; $names = userNames_(); $cells = [];
  $me = first_(read_('TeacherAbsence'), function ($x) use ($date, $u) { return $x->date === $date && $x->teacher === $u->username && ($x->status === 'E' || $x->status === 'X'); });
  if ($me) $out['leftAt'] = $me->time ?: '';
  $dm = dueMap_($date);
  $out['sched'] = count(read_('Schedule')) > 0;
  foreach (read_('PeriodRounds') as $r) if ($r->date === $date) $done[$r->classKey . '|' . $r->period] = 1;
  foreach (read_('Substitutes') as $r) if ($r->date === $date && truthy_($r->sub)) $subs[$r->classKey . '|' . $r->period] = $r;
  foreach (read_('Schedule') as $r) {
    if (num_($r->day) !== $w + 1 || num_($r->period) > $out['periods']) continue;
    $key = $r->classKey . '|' . $r->period; $s = $subs[$key] ?? null;
    if ($s ? $s->sub !== $u->username : $r->teacher !== $u->username) continue;
    if (!$s && $me && offP_($me, $date, $r->period)) continue;
    $cells[num_($r->period)] = ['classKey' => $r->classKey, 'label' => classInfo_($r->classKey)['label'] . ($s ? ' ↺' : ''), 'sub' => $s ? (($names[$r->teacher] ?? '') ?: $r->teacher) : '', 'done' => isset($done[$key]), 'due' => !empty($dm[num_($r->period)])];
    $out['total']++; if (isset($done[$key])) $out['done']++;
  }
  $out['cells'] = (object)$cells;
  return $out;
}

function weekly_($u, $p) {
  global $GRADE_NAMES, $LEVEL_RANK;
  $start = normDate_($p['start'] ?? '') ?: today_();
  while (wday_($start) !== 0) $start = addDays_($start, -1);
  $days = array_map(function ($i) use ($start) { return addDays_($start, $i); }, [0, 1, 2, 3, 4]);
  $end = $days[4]; $asOf = strcmp($end, today_()) < 0 ? $end : today_();
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $studs = af_(students_(), function ($s) use ($sc) { return isset($sc[$s->classKey]); });
  $stu = []; foreach ($studs as $s) $stu[$s->id] = $s;
  $recorded = [];
  foreach (read_('AdminRounds') as $r) if (in_array($r->date, $days, true) && isStudyDay_($r->date)) $recorded[$r->date] = 1;
  $obs = af_($days, function ($d) use ($recorded) { return isset($recorded[$d]); });
  $rows = [];
  for ($g = 1; $g <= 6; $g++) {
    $n = cnt_($studs, function ($s) use ($g) { return $s->grade === $g; });
    if (!$n) continue;
    $rows[] = ['grade' => $g, 'name' => $GRADE_NAMES[$g], 'n' => $n, 'perDay' => [0, 0, 0, 0, 0], 'total' => 0, 'late' => 0, 'exc' => 0, 'pct' => 0, 'frequent' => 0];
  }
  $gi = []; foreach ($rows as $i => $r) $gi[$r['grade']] = $i;
  foreach (read_('Daily') as $r) {
    $di = array_search($r->date, $days, true); $s = $stu[$r->studentId] ?? null;
    if ($di === false || !$s || !isset($recorded[$r->date])) continue;
    $ri = $gi[$s->grade];
    if ($r->status === 'A') { $rows[$ri]['perDay'][$di]++; $rows[$ri]['total']++; } elseif ($r->status === 'E') $rows[$ri]['exc']++; else $rows[$ri]['late']++;
  }
  $no = count($obs);
  foreach ($rows as &$r) $r['pct'] = $no ? jsRound_($r['total'] / ($r['n'] * $no) * 1000) / 10 : 0;
  unset($r);
  $st = stats_($asOf); $open = syncFollowUps_(); $la = lastActions_();
  $freq = [];
  foreach ($studs as $s) {
    $x = $st[$s->id] ?? null;
    $lvl = ($x && $x['level'] !== '') ? $x['level'] : ((isset($open[$s->id]) && truthy_($open[$s->id]->level)) ? $open[$s->id]->level : '');
    if ($lvl === '') continue;
    $freq[] = ['name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'level' => $lvl, 'streak' => $x['streak'] ?? null, 'absent' => $x['absent'] ?? null, 'pct' => $x['pct'] ?? null, 'action' => isset($la[$s->id]) ? $la[$s->id]->action : ''];
    if (isset($gi[$s->grade])) $rows[$gi[$s->grade]]['frequent']++;
  }
  ssort_($freq, function ($a, $b) use ($LEVEL_RANK) { return ($LEVEL_RANK[$b['level']] - $LEVEL_RANK[$a['level']]) ?: (($a['grade'] - $b['grade']) ?: ($b['pct'] - $a['pct'])); });
  $totN = count($studs); $totA = array_sum(array_column($rows, 'total'));
  return [
    'start' => $start, 'end' => $end, 'days' => $days, 'observed' => $no, 'rows' => $rows, 'frequent' => $freq,
    'total' => ['n' => $totN, 'absent' => $totA, 'late' => array_sum(array_column($rows, 'late')), 'exc' => array_sum(array_column($rows, 'exc')), 'pct' => $no && $totN ? jsRound_($totA / ($totN * $no) * 1000) / 10 : 0],
    'termDays' => n0_(settings_()['termDays']),
    'settings' => settings_(),
  ];
}
