<?php
/* ---------- سجل توزيع الانتظار اليومي: الطباعة والاستيراد من PDF ---------- */

/* تطبيع الاسم العربي للمطابقة: يتحمّل نصوص PDF المقلوبة (حممد، الزهراين) والحروف الضائعة */
function wNorm_($s) {
  $s = str_($s ?? '');
  if (class_exists('Normalizer')) { $n = Normalizer::normalize($s, Normalizer::FORM_KC); if ($n !== false) $s = $n; }
  $s = preg_replace('/[\x{0000}-\x{001F}\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $s);
  $s = preg_replace('/^\s*(أ|د|م)\s*\.\s*/u', '', $s);
  $s = preg_replace('/[إأآٱ]/u', 'ا', $s); $s = str_replace(['ة', 'ى', 'ؤ', 'ئ'], ['ه', 'ي', 'و', 'ي'], $s);
  $s = preg_replace('/(^|\s)(عبد|ابو)\s+/u', '$1$2', $s);
  return array_values(array_filter(preg_split('/\s+/u', trim($s)), function ($w) { return $w !== '' && $w !== 'بن' && $w !== 'ابن' && $w !== 'ال'; }));
}
function wBag_($w) { $b = []; foreach (mb_str_split($w) as $c) $b[$c] = ($b[$c] ?? 0) + 1; return $b; }
function wTokSim_($a, $b) {
  if ($a === $b) return 1.0;
  $x = wBag_($a); $y = wBag_($b); $la = array_sum($x); $lb = array_sum($y); if (!$la || !$lb) return 0.0;
  $c = 0; foreach ($x as $k => $v) $c += min($v, $y[$k] ?? 0);
  if ($c === $la && $c === $lb) return 0.97; // نفس الحروف بترتيب مقلوب
  $d = 2 * $c / ($la + $lb);
  $mn = min($la, $lb); if ($mn >= 2 && $c === $mn) $d = max($d, 0.8); // حرف أو حرفان ضاعا من النص
  return $d;
}
function wNameSim_($pa, $qa) {
  if (!$pa || !$qa) return 0.0;
  $f = wTokSim_($pa[0], $qa[0]);
  if (count($pa) === 1) return $f * 0.9;
  $l = wTokSim_($pa[count($pa) - 1], $qa[count($qa) - 1]);
  $mid = array_slice($pa, 1, -1); $qm = array_slice($qa, 1, -1); $ms = [];
  foreach ($mid as $t) { $best = 0; foreach ($qm as $q) $best = max($best, wTokSim_($t, $q)); $ms[] = $qm ? $best : 0.6; }
  $s = ($f * 2 + $l * 2 + array_sum($ms)) / (4 + count($ms));
  return min($f, $l) < 0.6 ? $s * 0.6 : $s;
}
function wMatch_($name, $cands) {
  $pa = wNorm_($name); $best = null; $bs = 0; $sec = 0;
  foreach ($cands as $c) {
    $s = 0; foreach ([$c->name, $c->fullName] as $nm) if (truthy_($nm)) $s = max($s, wNameSim_($pa, wNorm_($nm)));
    if ($s > $bs) { $sec = $bs; $bs = $s; $best = $c; } elseif ($s > $sec) $sec = $s;
  }
  return ($best && $bs >= 0.72 && $bs - $sec >= 0.05) ? ['u' => $best->username, 'score' => round($bs, 2)] : ['u' => '', 'score' => round($bs, 2)];
}

/* بيانات الطباعة */
function waitPrint_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_();
  $d = teachersDay_($u, ['date' => $date, 'all' => isEdu_($u) ? 1 : null]);
  $us = []; foreach (read_('Users') as $x) $us[$x->username] = $x;
  $subj = []; foreach (read_('WaitInfo') as $r) if ($r->date === $date) $subj[$r->classKey . '|' . $r->period] = $r->subject;
  $blocks = [];
  foreach ($d['teachers'] as $t) {
    if (!($t['absent'] || $t['excused'] || $t['early'] || ($t['late'] && $t['periods']))) continue;
    $x = $us[$t['username']] ?? null; $spec = $x ? str_($x->spec) : '';
    $rows = am_($t['periods'], function ($r) use ($subj, $spec, $us) {
      $s = $us[$r['sub']] ?? null;
      return ['period' => $r['period'], 'label' => $r['label'], 'subject' => ($subj[$r['classKey'] . '|' . $r['period']] ?? '') ?: $spec, 'subName' => $s ? $s->name : ''];
    });
    if (!$rows) continue; // من ليس له حصص (وكيل/إداري) لا يظهر في السجل
    $blocks[] = ['name' => $x ? $x->name : $t['name'], 'st' => $t['absent'] ? 'A' : ($t['excused'] ? 'E' : ($t['late'] ? 'L' : 'X')), 'time' => $t['time'], 'rows' => $rows];
  }
  $S = settings_();
  return ['date' => $date, 'periods' => $d['periods'], 'studyDay' => $d['studyDay'], 'term' => termOf_($date, $S)['n'], 'by' => $u->name, 'blocks' => $blocks,
    'settings' => ['schoolName' => $S['schoolName'], 'eduDeputyTitle' => $S['eduDeputyTitle'], 'eduDeputyName' => $S['eduDeputyName'], 'eduDeputyUser' => $S['eduDeputyUser'] ?? '', 'principalTitle' => $S['principalTitle'], 'principalName' => $S['principalName']]];
}

/* الاستيراد: dry=1 يطابق الأسماء والفصول ويعيد معاينة، وبدونه يحفظ ما اعتمده المستخدم */
function waitImport_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_();
  if (!canRecU_($u, $date)) err_('هذا اليوم ليس يوماً دراسياً – لا يمكن إسناد الانتظار');
  $w = wday_($date);
  $sched = af_(read_('Schedule'), function ($r) use ($w) { return num_($r->day) === $w + 1; });
  $at = []; foreach ($sched as $r) $at[$r->teacher . '|' . $r->period][] = $r->classKey;
  $byCls = []; foreach ($sched as $r) $byCls[$r->classKey . '|' . $r->period] = $r->teacher;
  $users = af_(read_('Users'), function ($x) { return truthy_($x->username) && $x->active !== '0'; });
  $un = []; foreach ($users as $x) $un[$x->username] = $x;
  $blocks = ($p['blocks'] ?? []) ?: [];
  if (truthy_($p['dry'] ?? '')) {
    $tch = af_($users, function ($x) { return $x->role === 'teacher' || $x->role === 'deputy' || $x->role === 'counselor' || $x->role === 'staff' || $x->role === 'principal'; });
    $out = [];
    foreach ($blocks as $b) {
      $m = wMatch_($b['name'] ?? '', $tch); $tu = $m['u'];
      $rows = [];
      foreach (($b['rows'] ?? []) ?: [] as $r) {
        $per = str_(num_($r['period'] ?? '')); $a = str_(num_($r['a'] ?? '')); $c = str_(num_($r['b'] ?? ''));
        $k1 = $a . '-' . $c; $k2 = $c . '-' . $a; $mine = $tu ? ($at[$tu . '|' . $per] ?? []) : []; $k = ''; $warn = '';
        if (in_array($k1, $mine, true)) $k = $k1; elseif (in_array($k2, $mine, true)) $k = $k2;
        elseif (count($mine) === 1) { $k = $mine[0]; $warn = 'الفصل في الملف يختلف عن جدول المعلم'; }
        elseif (isset($byCls[$k1 . '|' . $per])) { $k = $k1; $warn = 'الحصة ليست في جدول هذا المعلم'; }
        elseif (isset($byCls[$k2 . '|' . $per])) { $k = $k2; $warn = 'الحصة ليست في جدول هذا المعلم'; }
        else $warn = 'لم أجد الحصة في الجدول';
        $sm = truthy_($r['sub'] ?? '') ? wMatch_($r['sub'], $tch) : ['u' => '', 'score' => 0];
        $rows[] = ['period' => num_($per), 'classKey' => $k, 'label' => $k ? classInfo_($k)['label'] : ($a && $c ? $a . '/' . $c : ''), 'subject' => str_($r['subj'] ?? ''), 'sub' => str_($r['sub'] ?? ''), 'su' => $sm['u'], 'warn' => $warn];
      }
      $out[] = ['name' => str_($b['name'] ?? ''), 'u' => $tu, 'score' => $m['score'], 'rows' => $rows];
    }
    $list = am_($tch, function ($x) { return ['u' => $x->username, 'name' => $x->name]; });
    usort($list, function ($x, $y) { return localeCmp_($x['name'], $y['name']); });
    return ['date' => $date, 'blocks' => $out, 'users' => $list];
  }
  return withLock_(function () use ($u, $date, $w, $blocks, $byCls, $at, $un) {
    $abs = read_('TeacherAbsence'); $have = []; foreach ($abs as $r) if ($r->date === $date) $have[$r->teacher] = $r;
    $subs = read_('Substitutes'); $info = read_('WaitInfo'); $now = now_(); $done = 0; $skip = []; $newAbs = 0;
    foreach ($blocks as $b) {
      $tu = str_($b['u'] ?? ''); if (!isset($un[$tu])) continue;
      if (!isset($have[$tu])) { $have[$tu] = (object)['date' => $date, 'teacher' => $tu, 'by' => $u->username, 'at' => $now, 'status' => 'A', 'time' => '']; $abs[] = $have[$tu]; $newAbs++; }
      foreach (($b['rows'] ?? []) ?: [] as $r) {
        $per = str_(num_($r['period'] ?? '')); $k = str_($r['classKey'] ?? ''); $sb = str_($r['su'] ?? '');
        if ($k === '' || $sb === '') continue;
        $lab = 'الحصة ' . $per . ' – ' . classInfo_($k)['label'];
        $orig = $byCls[$k . '|' . $per] ?? null;
        if (!$orig) { $skip[] = $lab . ': الحصة غير موجودة في الجدول'; continue; }
        if (!isset($un[$sb])) { $skip[] = $lab . ': المعلم البديل غير موجود'; continue; }
        $clash = !empty($at[$sb . '|' . $per]) || any_($subs, function ($x) use ($date, $per, $sb, $k) { return $x->date === $date && $x->period === $per && $x->sub === $sb && $x->classKey !== $k; });
        if ($clash) { $skip[] = $lab . ': ' . sn_($un[$sb]->name) . ' لديه حصة في الوقت نفسه'; continue; }
        if (offP_($have[$sb] ?? null, $date, $per)) { $skip[] = $lab . ': ' . sn_($un[$sb]->name) . ' غائب أو مستأذن'; continue; }
        $subs = af_($subs, function ($x) use ($date, $per, $k) { return !($x->date === $date && $x->period === $per && $x->classKey === $k); });
        $subs[] = (object)['date' => $date, 'period' => $per, 'classKey' => $k, 'teacher' => $orig, 'sub' => $sb, 'by' => $u->username, 'at' => $now, 'readAt' => ''];
        $sj = jsTrim_(str_($r['subject'] ?? ''));
        $info = af_($info, function ($x) use ($date, $per, $k) { return !($x->date === $date && $x->period === $per && $x->classKey === $k); });
        if ($sj !== '') $info[] = (object)['date' => $date, 'period' => $per, 'classKey' => $k, 'subject' => mb_substr($sj, 0, 60)];
        $done++;
      }
    }
    if ($newAbs) rewrite_('TeacherAbsence', $abs);
    rewrite_('Substitutes', $subs); rewrite_('WaitInfo', $info);
    return ['done' => $done, 'absent' => $newAbs, 'skipped' => $skip];
  });
}

/* ---------- تقرير غياب طلاب المعلم: الغياب في حصصه هو فقط (حسب جدوله والانتظار المسند له) ---------- */
function myClsRep_($u, $p) {
  global $GRADE_NAMES;
  $today = today_();
  $from = normDate_($p['from'] ?? '') ?: $today; $to = normDate_($p['to'] ?? '') ?: $from;
  if (truthy_($p['term'] ?? '')) { $T = termOf_($today); if ($T['start'] !== '') { $from = $T['start']; $to = $today; } }
  if (strcmp($from, $to) > 0) { $x = $from; $from = $to; $to = $x; }
  if (strcmp($to, $today) > 0) $to = $today;
  $sched = read_('Schedule'); $mineSet = [];
  foreach ($sched as $r) if ($r->teacher === $u->username) $mineSet[$r->classKey] = 1;
  $days = studyDays_(clampStart_($from), $to); $dset = []; foreach ($days as $d) $dset[$d] = 1;
  $subs = []; foreach (read_('Substitutes') as $r) if (isset($dset[$r->date]) && truthy_($r->sub)) { $subs[$r->date][$r->classKey . '|' . $r->period] = $r->sub; if ($r->sub === $u->username) $mineSet[$r->classKey] = 1; }
  $byDay = []; foreach ($sched as $r) $byDay[num_($r->day)][] = $r;
  // حصص المعلم الفعلية في كل يوم: حصص جدوله التي لم يُسند بها بديل + حصص الانتظار المسندة له
  $slot = []; $held = [];
  foreach ($days as $d) {
    $n = periodsOn_($d); $S = $subs[$d] ?? [];
    foreach (($byDay[wday_($d) + 1] ?? []) as $r) {
      if (num_($r->period) > $n) continue;
      $key = $r->classKey . '|' . $r->period; $who = ($S[$key] ?? '') ?: $r->teacher;
      if ($who !== $u->username) continue;
      $slot[$d . '|' . $key] = 1; $held[$r->classKey] = ($held[$r->classKey] ?? 0) + 1;
    }
  }
  $mine = array_values(array_filter(allClasses_(), function ($k) use ($mineSet) { return !empty($mineSet[$k]); }));
  $g = num_($p['grade'] ?? ''); $ck = str_($p['classKey'] ?? '');
  $pick = array_values(array_filter($mine, function ($k) use ($g, $ck) { return ($ck === '' || $k === $ck) && (!$g || num_(explode('-', $k)[0]) === $g); }));
  $pk = []; foreach ($pick as $k) $pk[$k] = 1;
  $studs = af_(students_(), function ($s) use ($pk) { return isset($pk[$s->classKey]); });
  $st = []; foreach ($studs as $s) $st[$s->id] = ['id' => $s->id, 'name' => $s->name, 'classKey' => $s->classKey, 'label' => classInfo_($s->classKey)['label'], 'A' => 0, 'E' => 0, 'L' => 0, 'dates' => []];
  foreach (read_('Periods') as $r) {
    if (!isset($st[$r->studentId]) || !isset($pk[$r->classKey]) || !isset($slot[$r->date . '|' . $r->classKey . '|' . $r->period])) continue;
    $k = $r->status === 'A' ? 'A' : ($r->status === 'E' ? 'E' : ($r->status === 'L' ? 'L' : ''));
    if ($k === '') continue;
    $st[$r->studentId][$k]++; if ($k === 'A') $st[$r->studentId]['dates'][] = $r->date . '|' . $r->period;
  }
  $cls = [];
  foreach ($pick as $k) { $ci = classInfo_($k); $cls[$k] = ['key' => $k, 'label' => $ci['label'], 'gradeName' => $GRADE_NAMES[$ci['grade']] ?? '', 'n' => 0, 'held' => $held[$k] ?? 0, 'A' => 0, 'E' => 0, 'L' => 0, 'pct' => 0]; }
  foreach ($st as $s) { $c = &$cls[$s['classKey']]; $c['n']++; $c['A'] += $s['A']; $c['E'] += $s['E']; $c['L'] += $s['L']; unset($c); }
  foreach ($cls as &$c) $c['pct'] = $c['n'] && $c['held'] ? jsRound_($c['A'] / ($c['n'] * $c['held']) * 1000) / 10 : 0;
  unset($c);
  $list = array_values(array_filter($st, function ($s) { return $s['A'] || $s['E'] || $s['L']; }));
  foreach ($list as &$s) { sort($s['dates']); unset($s['classKey']); }
  unset($s);
  usort($list, function ($a, $b) { return ($b['A'] - $a['A']) ?: (($b['L'] - $a['L']) ?: localeCmp_($a['name'], $b['name'])); });
  $S = settings_();
  return ['from' => $from, 'to' => $to, 'days' => count($days), 'held' => count($slot), 'students' => count($studs), 'grade' => $g, 'classKey' => $ck,
    'classes' => am_($mine, function ($k) use ($GRADE_NAMES) { $ci = classInfo_($k); return ['key' => $k, 'label' => $ci['label'], 'grade' => $ci['grade'], 'gradeName' => $GRADE_NAMES[$ci['grade']] ?? '']; }),
    'summary' => array_values($cls), 'list' => $list, 'teacher' => $u->name,
    'settings' => ['schoolName' => $S['schoolName'], 'principalTitle' => $S['principalTitle'], 'principalName' => $S['principalName']]];
}

/* غياب المعلمين: غياب/تأخر/خروج آخر 10 أيام حتى يُتخذ إجراء (مساءلة أو تحديد نوع الغياب) */
function tAbsList_($u, $p) {
  eduOnly_($u);
  $to = today_(); $win = date('Y-m-d', strtotime($to . ' -10 days')); $far = date('Y-m-d', strtotime($to . ' -60 days'));
  $us = []; foreach (read_('Users') as $x) $us[$x->username] = $x;
  $by = []; foreach (read_('TeacherAbsence') as $r) if (in_array($r->status ?: 'A', ['A', 'L', 'X'], true) && strcmp($r->date, $far) >= 0 && strcmp($r->date, $to) <= 0) $by[$r->teacher][$r->date] = $r;
  $days = studyDays_($far, $to); $pos = array_flip($days);
  $out = [];
  foreach ($by as $t => $recs) {
    ksort($recs); $run = null;
    $flush = function () use (&$run, &$out, $win, $us, $t) {
      if (!$run || strcmp(end($run['dates']), $win) < 0) { $run = null; return; }
      $rs = $run['recs']; $acts = []; $pend = 0;
      foreach ($rs as $r) { if (!truthy_($r->act ?? '')) $pend = 1; foreach (explode(',', str_($r->act ?? '')) as $a) if ($a !== '') $acts[$a] = 1; }
      $last = end($rs); $x = $us[$t] ?? null;
      $exN = cnt_($rs, function ($r) { return ($r->excuse ?? '') === '1'; });
      $out[] = ['teacher' => $t, 'name' => $x ? $x->name : $t, 'role' => $x ? $x->role : '', 'kind' => $run['k'], 'from' => $run['dates'][0], 'to' => end($run['dates']), 'count' => count($run['dates']), 'dates' => $run['dates'],
        'ex' => $exN === count($rs) ? 1 : ($exN ? 2 : 0), 'time' => $run['k'] === 'A' ? '' : str_($last->time), 'lateMin' => $run['k'] === 'L' ? lateMin_($last->date, $last->time) : 0,
        'pending' => $pend, 'acts' => array_keys($acts), 'actAt' => str_($last->actAt ?? ''), 'actBy' => (($us[$last->actBy ?? ''] ?? null) ? $us[$last->actBy]->name : '')];
      $run = null;
    };
    foreach ($recs as $d => $r) {
      $k = $r->status ?: 'A';
      $cont = $run && $k === 'A' && $run['k'] === 'A' && isset($pos[$d]) && isset($pos[end($run['dates'])]) && $pos[$d] === $pos[end($run['dates'])] + 1;
      if (!$cont) { $flush(); $run = ['k' => $k, 'dates' => [], 'recs' => []]; }
      $run['dates'][] = $d; $run['recs'][] = $r;
      if ($k !== 'A') $flush();
    }
    $flush();
  }
  usort($out, function ($a, $b) { return ($b['pending'] - $a['pending']) ?: strcmp($b['to'], $a['to']) ?: strcmp($a['name'], $b['name']); });
  return ['today' => $to, 'from' => $win, 'list' => $out];
}
function tAbsAct_($u, $p) {
  eduOnly_($u);
  $t = str_($p['teacher'] ?? ''); $ds = array_map('str_', (array)($p['dates'] ?? [])); $op = str_($p['op'] ?? '');
  if ($t === '' || !$ds || !in_array($op, ['q', 'ex'], true)) err_('بيانات ناقصة');
  withLock_(function () use ($u, $p, $t, $ds, $op) {
    $rows = read_('TeacherAbsence'); $n = 0;
    foreach ($rows as $r) if ($r->teacher === $t && in_array($r->date, $ds, true)) {
      if ($op === 'ex') { if (($r->status ?: 'A') !== 'A') continue; $r->excuse = truthy_($p['v'] ?? '') ? '1' : ''; }
      $a = af_(explode(',', str_($r->act ?? '')), function ($x) { return $x !== ''; }); if (!in_array($op, $a, true)) $a[] = $op;
      $r->act = implode(',', $a); $r->actAt = now_(); $r->actBy = $u->username; $n++;
    }
    if (!$n) err_('لم أجد سجل الغياب');
    rewrite_('TeacherAbsence', $rows);
  });
  return tAbsList_($u, []);
}
