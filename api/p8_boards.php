<?php
/* المواظبة، سلّم التأخر، المخالفات السلوكية والتعويض، الانتظار، التعهدات، المسح، غياب الحصة، قوائم اليوم */

$ATT_STEPS = [
  ['n' => 10, 't' => 'مخاطبة الجهات ذات الاختصاص وفق نظام حماية الطفل ونظام الحماية من الإيذاء، وإشعار إدارة التعليم، ومتابعة الإجراءات معها'],
  ['n' => 5, 't' => 'استدعاء ولي الأمر لمناقشة أسباب الغياب، وإحالة الطالب للجنة التوجيه الطلابي وعقد اجتماع لمراجعة الخطة التربوية والعلاجية، وتنبيه ولي الأمر على استمرار الغياب'],
  ['n' => 3, 't' => 'تحويل الطالب للموجه الطلابي، واستدعاء ولي الأمر وعقد اجتماع حضوري لإبلاغه بالإجراءات وتقييم الخدمات والخطة العلاجية، وأخذ تعهد خطي منه بالالتزام بالخطة'],
];
$ATT_STEPS_E = [
  ['n' => 10, 't' => 'عند الاشتباه بتعرض الطالب للإهمال: مخاطبة الجهات ذات الاختصاص وفق نظام حماية الطفل، وإشعار إدارة التعليم'],
  ['n' => 5, 't' => 'عند عدم التزام ولي الأمر بالخطة التربوية: إحالة الطالب للجنة التوجيه الطلابي وتنظيم جلسة توعوية مع ولي الأمر'],
  ['n' => 3, 't' => 'تحويل الطالب للموجه الطلابي لتقديم الدعم (خطة التعلم في أيام الغياب)، واستدعاء ولي الأمر وعقد اجتماع حضوري لإبلاغه وتقييم الخدمات'],
];
$ATT_EXC_TYPES = ['إجازة مرضية (تقرير من منصة صحتي)', 'مراجعة مستشفى أو مركز صحي (إشعار مراجعة)', 'كارثة (حريق ونحوه) – مشهد من الدفاع المدني', 'وفاة أحد الأقارب حتى الدرجة الثالثة – شهادة وفاة', 'مرافقة صحية لأحد الأقارب – إشعار مرافقة', 'مراجعة جهة رسمية – إشعار مراجعة', 'مشاركة في مسابقة – مشهد المشاركة', 'ظروف صحية أخرى – تقرير طبي'];

function attAcc_($u, $write = false) { if (isMgr_($u) || $u->role === 'staff' || (!$write && $u->role === 'counselor')) return; err_('هذه الصفحة للإدارة والإداري المسؤول والمرشد'); }
function perDate_($u, $p) {
  if ($u->role === 'teacher' && $p && truthy_($p['date'] ?? '') && settings_()['pastOpen'] === '1') { $d = normDate_($p['date']); if ($d === '' || strcmp($d, today_()) > 0) err_('تاريخ غير صحيح'); return $d; }
  return evDate_($u, $p);
}
function saveSettings_($cur) {
  global $_cache;
  rewrite_('Settings', array_map(function ($k) use ($cur) { return (object)['key' => (string)$k, 'value' => $cur[$k]]; }, jsKeys_($cur)));
  unset($_cache['_settings']);
}
function setPastOpen_($u, $p) {
  if ($u->role !== 'admin') err_('من صلاحية مسؤول النظام فقط');
  return withLock_(function () use ($p) {
    $cur = settings_(); $on = truthy_($p['on'] ?? ''); $cur['pastOpen'] = $on ? '1' : '0';
    saveSettings_($cur);
    return ['ok' => true, 'on' => $on ? 1 : 0];
  });
}
const UI_FONTS = ['Tajawal', 'Cairo', 'Almarai', 'IBM Plex Sans Arabic', 'Noto Kufi Arabic', 'Readex Pro', 'Noto Naskh Arabic'];
function setUiFont_($u, $p) {
  if ($u->role !== 'admin') err_('من صلاحية مسؤول النظام فقط');
  $f = str_($p['font'] ?? 'Tajawal'); if (!in_array($f, UI_FONTS, true)) err_('خط غير مدعوم');
  $sc = (int)($p['scale'] ?? 100); if ($sc < 80 || $sc > 140) err_('الحجم غير صالح');
  $th = str_($p['theme'] ?? 'mint'); if (!in_array($th, ['mint', 'sky', 'night', 'classic'], true)) $th = 'mint';
  return withLock_(function () use ($f, $sc, $th) {
    $cur = settings_(); $cur['uiFont'] = $f; $cur['uiScale'] = (string)$sc; $cur['uiTheme'] = $th; saveSettings_($cur);
    return ['ok' => true, 'font' => $f, 'scale' => $sc, 'theme' => $th];
  });
}
function evDate_($u, $p) {
  $t = today_();
  if (!$p || !truthy_($p['date'] ?? '') || $u->role !== 'admin') return $t;
  $d = normDate_($p['date']);
  if ($d === '' || strcmp($d, $t) > 0) err_('تاريخ غير صحيح');
  return $d;
}
function dataStart_($S, $ts) { return truthy_($S['dataStart'] ?? '') ? $S['dataStart'] : (($ts[0]['start'] ?? '') ?: '2000-01-01'); }
function attBoard_($u, $p) {
  global $ATT_STEPS, $ATT_STEPS_E, $ATT_EXC_TYPES;
  attAcc_($u);
  $S = settings_(); $t = today_(); $ts = terms_($S);
  $yd = 0; foreach ($ts as $x) $yd += $x['days'] ?: 0;
  $sd = studyDays_(dataStart_($S, $ts), $t); $idx = []; $isSd = [];
  foreach ($sd as $i => $d) { $idx[$d] = $i; $isSd[$d] = 1; }
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $abs = []; $exc = []; $lt = [];
  foreach (read_('Daily') as $r) {
    if (!isset($isSd[$r->date])) continue;
    if ($r->status === 'A') $abs[$r->studentId][] = $r->date;
    elseif ($r->status === 'E' && $r->prev === 'A') $exc[$r->studentId][] = $r->date;
    elseif ($r->status === 'L') $lt[$r->studentId] = ($lt[$r->studentId] ?? 0) + 1;
  }
  $conf = [];
  foreach (read_('Actions') as $r) if (preg_match('/^\[مواظبة\] تأكيد غياب (\d{4}-\d{2}-\d{2}) بدون عذر/u', str_($r->action ?: ''), $m)) $conf[$r->studentId . '|' . $m[1]] = 1;
  $step = function ($n, $L = null) use ($ATT_STEPS) { $L = $L ?: $ATT_STEPS; foreach ($L as $x) if ($n >= $x['n']) return $x; return null; };
  $list = []; $sum = ['absent' => 0, 'near' => 0, 'pending' => 0, 'streak' => 0]; $nsd = count($sd);
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey])) continue;
    $a = array_values(array_unique($abs[$s->id] ?? [])); $e = array_values(array_diff(array_unique($exc[$s->id] ?? []), $a)); sort($a, SORT_STRING); sort($e, SORT_STRING);
    if (!$a && !$e) continue;
    $run = 0; $best = 0; $prev = -9;
    foreach ($a as $d) { $run = $idx[$d] === $prev + 1 ? $run + 1 : 1; $prev = $idx[$d]; if ($run > $best) $best = $run; }
    $pct = $yd ? jsRound_(count($a) / $yd * 1000) / 10 : 0;
    $level = $pct > 10 ? 'ban' : ($pct >= 8 ? 'danger' : ($pct >= 5 ? 'warn' : ''));
    $days = array_map(function ($d) use ($idx, $nsd, $conf, $s) {
      $el = isset($idx[$d]) ? $nsd - 1 - $idx[$d] : 0;
      return ['d' => $d, 'el' => $el, 'st' => $el <= 3 ? 'in' : ($el <= 10 ? 'late' : 'over'), 'cf' => !empty($conf[$s->id . '|' . $d])];
    }, array_reverse(array_slice($a, -30)));
    $pend = cnt_($days, function ($x) { return $x['st'] === 'in' && !$x['cf']; });
    $sA = $step(count($a)); $sE = $step(count($e), $ATT_STEPS_E);
    $sum['absent']++; if ($pct >= 8) $sum['near']++; $sum['pending'] += $pend; if ($best >= 3) $sum['streak']++;
    $list[] = ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'phone' => $s->phone,
      'a' => count($a), 'e' => count($e), 'late' => $lt[$s->id] ?? 0, 'pct' => $pct, 'level' => $level,
      'mark' => $s->grade >= 3 ? max(0, 100 - count($a)) : null,
      'run' => $best, 'step' => $sA ? $sA['t'] : '', 'stepN' => $sA ? $sA['n'] : 0, 'estep' => $sE ? $sE['t'] : '', 'days' => $days, 'pend' => $pend];
  }
  ssort_($list, function ($x, $y) { return ($y['a'] - $x['a']) ?: ($y['e'] - $x['e']); });
  return ['list' => $list, 'sum' => $sum, 'yearDays' => $yd, 'steps' => $ATT_STEPS, 'types' => $ATT_EXC_TYPES, 'canExtend' => attTop_($u)];
}
function stuOf_($u, $p) {
  $s = first_(students_(), function ($x) use ($p) { return $x->id === ($p['id'] ?? null); });
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  return $s;
}
function attExcuse_($u, $p) {
  global $ATT_EXC_TYPES;
  attAcc_($u, true);
  $s = stuOf_($u, $p);
  $date = normDate_($p['date'] ?? ''); $type = jsTrim_(str_($p['type'] ?? '')); $note = jsTrim_(str_($p['note'] ?? '')); $t = today_();
  if ($date === '' || strcmp($date, $t) > 0) err_('تاريخ غير صحيح');
  if (!in_array($type, $ATT_EXC_TYPES, true)) err_('اختر نوع العذر');
  if (!truthy_($p['proof'] ?? '')) err_('أكّد أنك اطلعت على المستند المثبت للعذر');
  $el = count(studyDays_(addDays_($date, 1), $t));
  if ($el > 10 && !attTop_($u)) err_('انتهت مهلة العشرة أيام – التمديد من صلاحية مدير المدرسة أو وكيل شؤون الطلاب');
  if ($el > 3 && $note === '') err_('بعد مهلة الثلاثة أيام اكتب مبرر قبول العذر المتأخر');
  return withLock_(function () use ($u, $s, $date, $type, $note, $t, $el) {
    $all = read_('Daily'); $hit = null;
    foreach ($all as $r) if ($r->date === $date && $r->studentId === $s->id && $r->status === 'A') $hit = $r;
    if (!$hit) err_('لا يوجد غياب بلا عذر لهذا الطالب في ذلك التاريخ');
    foreach ($all as $r) if ($r->date === $date && $r->studentId === $s->id && $r->status === 'A') { $r->status = 'E'; $r->prev = 'A'; }
    rewrite_('Daily', $all);
    append_('Actions', [toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => 'قبول عذر غياب ' . $date . ' (' . $type . ')' . ($note !== '' ? ' – ' . $note : '') . ($el > 3 ? ' – بعد المهلة' : ''), 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    return ['ok' => true];
  });
}
function attMark_($u, $p) {
  attAcc_($u, true);
  $s = stuOf_($u, $p);
  $kind = ($p['kind'] ?? '') === 'permit' ? 'permit' : 'unex'; $date = normDate_($p['date'] ?? ''); $t = today_();
  if ($date === '' || strcmp($date, $t) > 0) err_('تاريخ غير صحيح');
  if ($kind === 'permit' && count(studyDays_(addDays_($date, 1), $t)) > 3 && !attTop_($u)) err_('انتهت مهلة الاستئذان – من صلاحية المدير أو وكيل شؤون الطلاب');
  return withLock_(function () use ($u, $s, $kind, $date, $t) {
    $all = read_('Daily'); $hit = first_($all, function ($r) use ($date, $s) { return $r->date === $date && $r->studentId === $s->id && $r->status === 'A'; });
    if (!$hit) err_('لا يوجد غياب بلا عذر لهذا الطالب في ذلك التاريخ');
    if ($kind === 'permit') { $hit->status = 'E'; $hit->prev = 'A'; rewrite_('Daily', $all); }
    $act = $kind === 'permit' ? '[مواظبة] استئذان – غياب ' . $date . ' بعذر (استئذان)' : '[مواظبة] تأكيد غياب ' . $date . ' بدون عذر – حُسمت درجة من المواظبة';
    if (any_(read_('Actions'), function ($r) use ($s, $act) { return $r->studentId === $s->id && $r->action === $act; })) return ['ok' => true, 'dup' => true];
    append_('Actions', [toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => $act, 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    return ['ok' => true];
  });
}
function actDedupe_($u) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  return withLock_(function () {
    $seen = []; $out = []; $n = 0;
    foreach (read_('Actions') as $r) {
      $a = str_($r->action ?: '');
      if (preg_match('/^\[مواظبة\] (تأكيد غياب|استئذان)/u', $a)) { $k = $r->studentId . '|' . $a; if (isset($seen[$k])) { $n++; continue; } $seen[$k] = 1; }
      $out[] = $r;
    }
    if ($n) rewrite_('Actions', $out);
    return ['removed' => $n];
  });
}
function attTop_($u) { return $u->role === 'admin' || $u->role === 'principal' || ($u->role === 'deputy' && !isEdu_($u)); }

$ATT_LATE_STEPS = [
  ['n' => 4, 't' => 'استدعاء ولي الأمر والاتفاق على خطة لتعديل السلوك، وحسم درجة واحدة من السلوك الإيجابي مع إتاحة التعويض، وإحالة الطالب للجنة التوجيه الطلابي'],
  ['n' => 3, 't' => 'تدوين المشكلة في سجل السلوك وتوقيع الطالب، وإشعار ولي الأمر، وحسم درجة واحدة من السلوك الإيجابي مع إتاحة التعويض، وتحويل الطالب للموجه الطلابي'],
  ['n' => 2, 't' => 'تنبيه شفهي ثانٍ وحصر أسباب التأخر ومعالجتها'],
  ['n' => 1, 't' => 'تنبيه شفهي أول بأسلوب تربوي'],
];
$ATT_LOG_KINDS = ['summon' => 'خطاب استدعاء ولي الأمر', 'pledgeA' => 'تعهد ولي الأمر بانتظام الطالب في الحضور', 'pledgeL' => 'تعهد ولي الأمر بعدم تكرار التأخر الصباحي', 'noticeA' => 'إشعار ولي الأمر بغياب الطالب', 'noticeL' => 'إشعار ولي الأمر بتأخر الطالب الصباحي', 'pledgeB' => 'تعهد ولي الأمر بعدم تكرار المخالفة السلوكية', 'noticeB' => 'إشعار ولي الأمر بمخالفة سلوكية'];
function lateStep_($n) { global $ATT_LATE_STEPS; $k = $n >= 4 ? 4 : $n; return first_($ATT_LATE_STEPS, function ($x) use ($k) { return $x['n'] === $k; }); }
function lateMsg_($k, $mc, $dc) {
  $why = $mc && $dc ? 'تأخر صباحي (' . $mc . ') وتأخر في الانصراف (' . $dc . ')' : ($dc ? 'تأخر في الانصراف (' . $dc . ' مرات)' : 'تأخر صباحي (' . $mc . ' مرات)');
  return $why . ' – الإجراء ' . $k . ': تم خصم درجة من السلوك الإيجابي تلقائياً وتم تحويله للمرشد، ' . ($k === 3 ? 'الرجاء توقيع تعهد الطالب وإشعار ولي الأمر (خطاب الإشعار جاهز)' : 'الرجاء استدعاء ولي الأمر وأخذ تعهد (خطاب التعهد جاهز)');
}
function depDates_($isSd) {
  $m = [];
  foreach (read_('Dismissals') as $r) if (!$isSd || isset($isSd[$r->date])) $m[$r->studentId][$r->date] = 1;
  return $m;
}
function counselorsFor_($classKey) {
  return implode(',', array_map(function ($x) { return $x->username; }, af_(read_('Users'), function ($x) use ($classKey) { return $x->role === 'counselor' && $x->active !== '0' && in_array($classKey, scope_($x), true); })));
}
function newRef_($t, $id, $tg, $to, $by, $reason) { return (object)['id' => substr(uuid_(), 0, 8), 'date' => $t, 'studentId' => $id, 'target' => $tg, 'toUser' => $to, 'by' => $by, 'status' => 'open', 'note' => '', 'doneBy' => '', 'doneAt' => '', 'kind' => 'B', 'reason' => $reason]; }
function lateAuto_($ids, $by, $evd = null) {
  $S = settings_(); $ts = terms_($S); $t = $evd ?: today_(); $at = now_(); $tdy = today_();
  $isSd = []; foreach (studyDays_(dataStart_($S, $ts), $tdy) as $d) $isSd[$d] = 1;
  $cnt = []; $logged = []; $ls = []; $dd0 = depDates_($isSd); $mcn = []; $dcn = [];
  foreach (read_('Daily') as $r) if ($r->status === 'L' && isset($isSd[$r->date])) { $ls[$r->studentId][$r->date] = 1; $mcn[$r->studentId] = ($mcn[$r->studentId] ?? 0) + 1; }
  foreach ($dd0 as $id => $dm) foreach ($dm as $d => $_) { $ls[$id][$d] = 1; $dcn[$id] = ($dcn[$id] ?? 0) + 1; }
  foreach ($ls as $id => $m) $cnt[$id] = count($m);
  if (!any_($ids, function ($id) use ($cnt) { return ($cnt[$id] ?? 0) >= 3; })) return [];
  foreach (read_('Actions') as $r) if (preg_match('/^\[سلّم التأخر\] الإجراء (\d)/u', str_($r->action ?: ''), $m)) $logged[$r->studentId] = max($logged[$r->studentId] ?? 0, (int)$m[1]);
  $refs = read_('Referrals'); $stu = students_(); $newA = []; $newR = []; $edited = false; $out = [];
  $open = function ($id, $tg) use (&$refs, &$newR) { return first_(array_merge($refs, $newR), function ($r) use ($id, $tg) { return $r->studentId === $id && $r->target === $tg && $r->status === 'open'; }); };
  foreach ($ids as $id) {
    $s = first_($stu, function ($x) use ($id) { return $x->id === $id; }); $n = $cnt[$id] ?? 0;
    if (!$s) continue;
    for ($k = max(3, ($logged[$id] ?? 0) + 1); $k <= min($n, 4); $k++) {
      $msg = lateMsg_($k, $mcn[$id] ?? 0, $dcn[$id] ?? 0);
      $newA[] = toRow_('Actions', ['date' => $t, 'studentId' => $id, 'action' => '[سلّم التأخر] الإجراء ' . $k . ': ' . lateStep_($k)['t'], 'by' => $by, 'at' => $at, 'kind' => '']);
      $od = $open($id, 'deputy');
      if ($od) { if (idx_($od->reason ?: '', $msg) < 0) { $od->reason = (truthy_($od->reason) ? $od->reason . ' | ' : '') . $msg; $edited = true; } }
      else {
        $newA[] = toRow_('Actions', ['date' => $t, 'studentId' => $id, 'action' => ACT_TO_DEPUTY . ' – ' . $msg, 'by' => $by, 'at' => $at, 'kind' => 'B']);
        $newR[] = newRef_($t, $id, 'deputy', '', $by, $msg);
      }
      if (!$open($id, 'counselor')) {
        $newA[] = toRow_('Actions', ['date' => $t, 'studentId' => $id, 'action' => ACT_TO_COUNSELOR . ' – ' . $msg, 'by' => $by, 'at' => $at, 'kind' => 'B']);
        $newR[] = newRef_($t, $id, 'counselor', counselorsFor_($s->classKey), $by, $msg);
      }
      $out[] = ['id' => $id, 'k' => $k];
    }
  }
  if ($edited) rewrite_('Referrals', $refs);
  if ($newA) append_('Actions', $newA);
  if ($newR) append_('Referrals', array_map(function ($r) { return toRow_('Referrals', $r); }, $newR));
  return $out;
}
function lateBoard_($u, $p) {
  global $ATT_LATE_STEPS;
  attAcc_($u);
  $S = settings_(); $t = today_(); $ts = terms_($S);
  $isSd = []; foreach (studyDays_(dataStart_($S, $ts), $t) as $d) $isSd[$d] = 1;
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $lt = []; $logs = [];
  foreach (read_('Daily') as $r) if ($r->status === 'L' && isset($isSd[$r->date])) $lt[$r->studentId][] = $r->date;
  $dd = depDates_($isSd);
  foreach ($dd as $id => $dm) foreach (jsKeys_($dm) as $d) { $d = (string)$d; if (!isset($lt[$id])) $lt[$id] = []; if (!in_array($d, $lt[$id], true)) $lt[$id][] = $d; }
  foreach (read_('Actions') as $r) if (preg_match('/^\[سلّم التأخر\] الإجراء (\d)/u', str_($r->action ?: ''), $m)) $logs[$r->studentId] = max($logs[$r->studentId] ?? 0, (int)$m[1]);
  $list = []; $sum = ['total' => 0, 'todo' => 0, 's3' => 0];
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey]) || empty($lt[$s->id])) continue;
    $d = $lt[$s->id]; sort($d, SORT_STRING); $d = array_reverse($d); $n = count($d); $st = lateStep_($n); $done = $logs[$s->id] ?? 0;
    $sum['total']++; if ($n >= 3) $sum['s3']++; if ($st['n'] > $done) $sum['todo']++;
    $list[] = ['id' => $s->id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'grade' => $s->grade, 'phone' => $s->phone, 'n' => $n, 'dn' => isset($dd[$s->id]) ? count($dd[$s->id]) : 0, 'dates' => array_slice($d, 0, 12), 'last' => $d[0], 'stepN' => $st['n'], 'step' => $st['t'], 'doneN' => $done];
  }
  ssort_($list, function ($x, $y) { return ($y['n'] - $x['n']) ?: (strcmp($x['last'], $y['last']) < 0 ? 1 : -1); });
  return ['list' => $list, 'sum' => $sum, 'steps' => $ATT_LATE_STEPS];
}
function attLog_($u, $p) {
  global $ATT_LOG_KINDS;
  attAcc_($u, true);
  $s = stuOf_($u, $p);
  if (($p['kind'] ?? '') === 'late') {
    $st = lateStep_(n0_($p['n'] ?? 0));
    if (!$st) err_('لا يوجد إجراء للتأخر بعد');
    $txt = '[سلّم التأخر] الإجراء ' . $st['n'] . ': ' . $st['t'];
  } else {
    $txt = $ATT_LOG_KINDS[$p['kind'] ?? ''] ?? null;
    if (!$txt) err_('نوع النموذج غير معروف');
    $txt = '[مواظبة] ' . $txt;
  }
  return withLock_(function () use ($u, $p, $s, $txt) {
    append_('Actions', [toRow_('Actions', ['date' => evDate_($u, $p), 'studentId' => $s->id, 'action' => $txt, 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    return ['ok' => true];
  });
}

/* ====== المخالفات السلوكية ====== */
$BEH_STEPS = [
  1 => ['تنبيه شفهي أول بأسلوب تربوي حكيم من المعلم أو إدارة المدرسة',
      'تنبيه شفهي ثانٍ عند مباشرة الموقف، وحصر مسببات حدوث المشكلة وتعزيز السلوك الإيجابي',
      'تدوين المشكلة في سجل السلوك وتوقيع الطالب عليها، وإشعار ولي الأمر هاتفياً، وحسم درجة واحدة من السلوك الإيجابي مع إتاحة التعويض، وتحويل الطالب للموجه الطلابي لدراسة حالته',
      'دعوة ولي الأمر وإخطاره بسلوك الطالب والاتفاق على خطة تعديل السلوك، وحسم درجة واحدة، وتحويل الطالب للجنة التوجيه الطلابي لبحث أسباب عدم الاستجابة، ومتابعة الموجه الطلابي للحالة'],
  2 => ['تحويل الطالب لإدارة المدرسة: إشعار ولي الأمر هاتفياً بالمشكلة والإجراءات، وحسم درجتين مع إتاحة التعويض، واعتذار الطالب ممن أساء إليهم، وإصلاح ما أتلفه أو إحضار بديل عنه، وإحالته للموجه الطلابي لدراسة حالته',
      'جمع ما سبق مع تغيير إجراءات خطة تعديل السلوك، ودعوة ولي الأمر ومناقشته ووضع برنامج وقائي مشترك وأخذ تعهد خطي منه بعدم تكرار السلوك، ومتابعة الموجه الطلابي',
      'جمع ما سبق مع تغيير إجراءات الخطة، وتحويل الطالب للجنة التوجيه الطلابي لبحث أسباب عدم الاستجابة، ونقله إلى فصل آخر وفق قرار اللجنة'],
  3 => ['دعوة ولي الأمر ومناقشته في خطة تعديل السلوك ووضع برنامج وقائي وأخذ تعهد خطي، وحسم ثلاث درجات مع إتاحة التعويض، واعتذار الطالب وإصلاح ما أتلفه، ومصادرة المواد الممنوعة بقرار لجنة التوجيه، وإحالته للموجه الطلابي',
      'جمع ما سبق مع تغيير إجراءات الخطة، ونقل الطالب إلى فصل آخر وفق قرار لجنة التوجيه الطلابي، ومتابعة الموجه الطلابي',
      'جمع ما سبق مع تغيير إجراءات الخطة، ورفع إدارة التعليم رسمياً وبصفة عاجلة بمحضر اجتماع اللجنة لصدور قرار مدير التعليم بنقل الطالب لمدرسة أخرى مع أخذ رأي ولي الأمر، وتعهد خطي بعد استكمال البرنامج التربوي في المدرسة المنقول إليها'],
  4 => ['دعوة ولي الأمر وتوضيح الإجراءات المترتبة والاتفاق على برنامج وقائي وأخذ تعهد خطي، وحسم عشر درجات مع إتاحة التعويض، وإحالة الطالب للموجه الطلابي، ورفع إدارة التعليم رسمياً وبصفة عاجلة بمحضر اجتماع لجنة التوجيه لصدور قرار نقله لمدرسة أخرى'],
];
$BEH_PTS = [1 => [0, 0, 1, 1], 2 => [2, 2, 2], 3 => [3, 3, 3], 4 => [10]];
$BEH_NOTE = 'في جميع الإجراءات: استدعاء الهلال الأحمر لنقل الطالب المصاب إذا لزم، وتبليغ الجهات الأمنية المختصة فور وقوع المشكلة بعد إشعار ولي الأمر وتوثيق الإجراءات. وإذا اتضح أن المشكلة ضمن حالات الإيذاء أو الإهمال أو غير واردة في الدليل، أو استُنفدت جميع الإجراءات، فيُتواصل مباشرة مع مركز تلقي البلاغات (1919) للتبليغ عن الحالة وإكمال اللازم.';
$BEH_LIST = [
  [1, ['عدم التقيد بالزي المدرسي', 'عدم حضور الاصطفاف الصباحي (والطالب متواجد داخل المدرسة)', 'التأخر عن الاصطفاف الصباحي أو العبث أثناءه (والطالب متواجد داخل المدرسة)', 'التأخر في الدخول إلى الحصص', 'تناول الأطعمة أو المشروبات أثناء الدرس بدون استئذان', 'النوم داخل الفصل', 'تكرار خروج ودخول الطلبة من البوابة قبل وقت الحضور والانصراف', 'التجمهر أمام بوابة المدرسة']],
  [2, ['عدم حضور الحصة الدراسية أو الهروب منها', 'الدخول أو الخروج من الفصل دون استئذان', 'دخول فصل آخر دون استئذان', 'إثارة الفوضى داخل الفصل والمدرسة وفي وسائل النقل المدرسي', 'الشجار أو الاشتراك في مضاربة جماعية', 'الإشارة بحركات مخلة بالأدب تجاه الطلبة', 'التلفظ بكلمات نابية على الطلبة أو تهديدهم أو السخرية منهم', 'إلحاق الضرر المتعمد بممتلكات الطلبة', 'العبث بتجهيزات المدرسة أو مبانيها (والكتابة على الجدران)', 'امتهان الكتب الدراسية']],
  [3, ['إلحاق الضرر المتعمد بتجهيزات المدرسة أو مبانيها', 'سرقة شيء من ممتلكات الطلبة أو المدرسة', 'التعرض لأحد الطلبة بالضرب', 'التصوير أو التسجيل الصوتي للطلبة', 'الهروب من المدرسة', 'التوقيع عن ولي الأمر من غير علمه على المكاتبات المتبادلة بين المدرسة وولي الأمر', 'إحضار أو استخدام المواد أو الألعاب الخطرة إلى المدرسة (كالألعاب النارية والبخاخات الغازية والمواد الكيماوية)']],
  [4, ['الإساءة أو الاستهزاء بشيء من شعائر الإسلام', 'الإساءة للدولة أو رموزها', 'التحرش الجنسي', 'إشعال النار داخل المدرسة', 'حيازة السجائر بأنواعها', 'التدخين بأنواعه داخل المدرسة', 'حيازة آلة حادة (مثل السكاكين)', 'الجرائم المعلوماتية بكافة أنواعها', 'المظاهر أو الصور أو الشعارات التي تدل على الشذوذ الجنسي أو الترويج لها', 'التنمر بجميع أنواعه وأشكاله', 'حيازة أو عرض المواد الإعلامية الممنوعة (المقروءة أو المسموعة أو المرئية)']],
];
$BEH_VIOL = [];
foreach ($BEH_LIST as $g) foreach ($g[1] as $i => $t) $BEH_VIOL[] = ['id' => $g[0] . '-' . ($i + 1), 'deg' => $g[0], 't' => $t];
// إضافات المدرسة: «عدم حل الواجبات» (درجة أولى) + «مخالفة أخرى» لكل درجة يختارها الوكيل لإحالة سببها خارج القائمة
$BEH_VIOL[] = ['id' => '1-9', 'deg' => 1, 't' => 'عدم حل الواجبات'];
foreach ([1, 2, 3, 4] as $d) $BEH_VIOL[] = ['id' => $d . '-0', 'deg' => $d, 't' => 'مخالفة أخرى من الدرجة ' . $d];
const BEH_RE = '/^\[سلوك\] د(\d)\/م(\d+-\d+)\/ت(\d)\/خ(\d+)/u';
const SC_BASE = 80, SC_POS = 20;
const COMP_RE = '/^\[تعويض\] (80|20)\/(\d+): /u';
const LATE_LOG_RE = '/^\[سلّم التأخر\] الإجراء (\d)/u';
function viol_($id) { global $BEH_VIOL; return first_($BEH_VIOL, function ($x) use ($id) { return $x['id'] === $id; }); }
function behRecs_() {
  $out = [];
  foreach (read_('Actions') as $r) {
    if (!preg_match(BEH_RE, str_($r->action ?: ''), $m)) continue;
    $v = viol_($m[2]);
    $out[$r->studentId][] = ['date' => $r->date, 'deg' => (int)$m[1], 'vid' => $m[2], 'k' => (int)$m[3], 'pts' => (int)$m[4], 't' => $v ? $v['t'] : ''];
  }
  return $out;
}
function behScores_() {
  $out = [];
  foreach (read_('Actions') as $r) {
    $a = str_($r->action ?: ''); $kind = ''; $n = 0;
    if (preg_match(BEH_RE, $a, $m)) { $kind = 'd80'; $n = (int)$m[4]; }
    elseif (preg_match(LATE_LOG_RE, $a, $m)) { if ((int)$m[1] >= 3) { $kind = 'd20'; $n = 1; } }
    elseif (preg_match(COMP_RE, $a, $m)) { $kind = 'c' . $m[1]; $n = (int)$m[2]; }
    if (!$kind) continue;
    if (!isset($out[$r->studentId])) $out[$r->studentId] = ['d80' => 0, 'd20' => 0, 'c80' => 0, 'c20' => 0];
    $out[$r->studentId][$kind] += $n;
  }
  foreach ($out as $id => &$o) {
    $o['l80'] = max(0, $o['d80'] - $o['c80']); $o['l20'] = max(0, $o['d20'] - $o['c20']);
    $o['b'] = max(0, SC_BASE - $o['l80']); $o['p'] = max(0, SC_POS - $o['l20']); $o['t'] = $o['b'] + $o['p'];
  }
  unset($o);
  return $out;
}
function behComp_($u, $p) {
  if ($u->role !== 'counselor' && $u->role !== 'admin') err_('التعويض من صلاحية المرشد الطلابي');
  $s = stuOf_($u, $p);
  $part = str_($p['part'] ?? '') === '20' ? '20' : '80'; $nf = num_($p['pts'] ?? ''); $n = is_nan((float)$nf) ? NAN : floor($nf); $reason = jsTrim_(str_($p['reason'] ?? ''));
  if ($reason === '') err_('اكتب سبب التعويض');
  if (!($n >= 1)) err_('أدخل عدد درجات صحيحاً');
  $n = (int)$n;
  return withLock_(function () use ($u, $s, $part, $n, $reason) {
    $o = behScores_()[$s->id] ?? ['l80' => 0, 'l20' => 0]; $left = $part === '20' ? $o['l20'] : $o['l80'];
    if ($n > $left) err_('المتاح تعويضه ' . $left . ' درجة فقط');
    append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $s->id, 'action' => '[تعويض] ' . $part . '/' . $n . ': ' . $reason, 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    return ['ok' => true, 'left' => $left - $n];
  });
}
function behBoard_($u, $p) {
  global $BEH_VIOL, $BEH_STEPS, $BEH_PTS, $BEH_NOTE;
  if (!isMgr_($u) && $u->role !== 'counselor') err_('هذه الصفحة للمدير والوكيل والمرشد ومسؤول النظام فقط');
  $sc = []; foreach (scope_($u) as $k) $sc[$k] = 1;
  $recs = behRecs_(); $list = []; $st = []; $sco = behScores_();
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey])) continue;
    $label = classInfo_($s->classKey)['label'];
    $st[] = ['id' => $s->id, 'name' => $s->name, 'label' => $label];
    $r = $recs[$s->id] ?? null;
    if (!$r) continue;
    ssort_($r, function ($a, $b) { return strcmp($b['date'], $a['date']) <=> 0; });
    $tot = 0; foreach ($r as $x) $tot += $x['pts'];
    $list[] = ['id' => $s->id, 'name' => $s->name, 'label' => $label, 'n' => count($r), 'total' => $tot, 'last' => $r[0]['date'], 'recs' => array_slice($r, 0, 20)];
  }
  ssort_($list, function ($a, $b) { return strcmp($a['last'], $b['last']) < 0 ? 1 : -1; });
  $rb = []; $sm = studentMap_();
  foreach (read_('Referrals') as $r) {
    if ($r->kind !== 'B' || !isset($sm[$r->studentId]) || !isset($sc[$sm[$r->studentId]->classKey])) continue;
    if (!isset($rb[$r->studentId])) $rb[$r->studentId] = ['n' => 0, 'last' => ''];
    $rb[$r->studentId]['n']++; if (strcmp($r->date, $rb[$r->studentId]['last']) > 0) $rb[$r->studentId]['last'] = $r->date;
  }
  $open = [];
  foreach (read_('Referrals') as $r) if ($r->target === 'deputy' && $r->status === 'open' && isset($sm[$r->studentId]) && isset($sc[$sm[$r->studentId]->classKey]) && !isset($open[$r->studentId])) { $o = behRefOf_($r->studentId); if ($o) $open[$r->studentId] = $o; }
  return ['open' => (object)jsObj_($open), 'rb' => (object)jsObj_($rb), 'sco' => (object)jsObj_(array_intersect_key($sco, array_flip(array_column($st, 'id')))), 'base' => SC_BASE, 'pos' => SC_POS, 'st' => $st, 'list' => $list, 'viol' => $BEH_VIOL, 'steps' => (object)$BEH_STEPS, 'pts' => (object)$BEH_PTS, 'note' => $BEH_NOTE];
}
function behLog_($u, $p) {
  global $BEH_STEPS, $BEH_PTS;
  mgr_($u);
  $s = stuOf_($u, $p);
  $v = viol_($p['vid'] ?? null);
  if (!$v) err_('اختر المخالفة');
  $ev = evDate_($u, $p);
  return withLock_(function () use ($u, $s, $v, $ev, $BEH_STEPS, $BEH_PTS) {
    $cnt = cnt_(behRecs_()[$s->id] ?? [], function ($x) use ($v) { return $x['vid'] === $v['id']; });
    $steps = $BEH_STEPS[$v['deg']]; $k = min($cnt + 1, count($steps)); $pts = $BEH_PTS[$v['deg']][$k - 1];
    append_('Actions', [toRow_('Actions', ['date' => $ev, 'studentId' => $s->id, 'action' => '[سلوك] د' . $v['deg'] . '/م' . $v['id'] . '/ت' . $k . '/خ' . $pts . ': ' . $v['t'] . ' – الإجراء ' . $k, 'by' => $u->username, 'at' => now_(), 'kind' => ''])]);
    $toC = (bool)preg_match(BEH_TOC_RE, $steps[$k - 1]); $refd = false;
    if ($toC && !any_(read_('Referrals'), function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'counselor' && $r->status === 'open'; })) {
      $rsn = 'مخالفة سلوكية: ' . $v['t'] . ' – الإجراء ' . $k;
      append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $s->id, 'action' => ACT_TO_COUNSELOR . ' – ' . $rsn, 'by' => $u->username, 'at' => now_(), 'kind' => 'B'])]);
      append_('Referrals', [toRow_('Referrals', newRef_(today_(), $s->id, 'counselor', counselorsFor_($s->classKey), $u->username, $rsn))]);
      $refd = true;
    }
    return ['ok' => true, 'k' => $k, 'pts' => $pts, 'n' => $cnt + 1, 'step' => $steps[$k - 1], 't' => $v['t'], 'deg' => $v['deg'], 'date' => $ev, 'toC' => $toC, 'refd' => $refd];
  });
}
/* مخالفة الدليل المذكورة في سبب إحالة الوكيل (أو null) */
function behRefVio_($r) {
  global $BEH_VIOL;
  if (!$r || preg_match('/متغيب عن الحصة/u', $r->reason ?: '')) return null;
  if (preg_match(BEH_AUTO_RE, $r->note ?: '', $m) && !empty($m[3])) return viol_($m[3]);
  $v = first_($BEH_VIOL, function ($x) use ($r) { return idx_(str_($r->reason ?: ''), $x['t']) >= 0; });
  if (!$v && preg_match('/الواجبات|حل الواجب|الواجب المنزلي/u', $r->reason ?: '')) $v = viol_('1-9');
  return $v;
}
/* الوكيل يحدد درجة إحالة سببها خارج القائمة: تُسجَّل «مخالفة أخرى من الدرجة» وتُطبَّق إجراءاتها، وتبقى الإحالة مفتوحة */
function behRefDeg_($u, $p) {
  mgr_($u);
  $deg = (int)($p['deg'] ?? 0); if ($deg < 1 || $deg > 4) err_('اختر الدرجة');
  $r = first_(read_('Referrals'), function ($x) use ($p) { return $x->id === ($p['rid'] ?? null) && $x->status === 'open' && $x->target === 'deputy'; });
  if (!$r) err_('الإحالة غير موجودة أو أُغلقت');
  if (preg_match(BEH_AUTO_RE, $r->note ?: '')) err_('سُجّلت مخالفة هذه الإحالة مسبقاً');
  $res = behLog_($u, ['id' => $r->studentId, 'vid' => $deg . '-0']);
  withLock_(function () use ($r, $res, $deg) {
    $all = read_('Referrals'); foreach ($all as $x) if ($x->id === $r->id) $x->note = 'auto:' . $res['k'] . ':' . $res['pts'] . ':' . $deg . '-0';
    rewrite_('Referrals', $all);
  });
  return $res;
}
const BEH_TOC_RE = '/لموجه الطلابي|لجنة التوجيه/u'; // يطابق «الموجه» و«للموجه»
const BEH_AUTO_RE = '/^auto:(\d+):(\d+)(?::(\d+-\d+))?$/';
/* تسجيل المخالفة تلقائياً عند الإحالة: الحسم حسب التكرار، والتحويل للموجه إن نصّ الدليل عليه. تبقى الإحالة مفتوحة لبقية إجراءات الوكيل. */
function behRefSweep_() {
  $need = function ($r) { return $r->target === 'deputy' && $r->status === 'open' && !preg_match(BEH_AUTO_RE, $r->note ?: '') && behRefVio_($r); };
  if (!any_(read_('Referrals'), $need)) return 0;
  return withLock_(function () use ($need) {
    global $BEH_STEPS, $BEH_PTS;
    $all = read_('Referrals'); $n = 0; $marks = []; $toC_ = []; $sm = studentMap_();
    foreach ($all as $r) {
      if (!$need($r)) continue;
      $s = $sm[$r->studentId] ?? null; if (!$s) continue;
      $v = behRefVio_($r);
      $cnt = cnt_(behRecs_()[$s->id] ?? [], function ($x) use ($v) { return $x['vid'] === $v['id']; });
      $steps = $BEH_STEPS[$v['deg']]; $k = min($cnt + 1, count($steps)); $pts = $BEH_PTS[$v['deg']][$k - 1];
      $by = $r->by ?: 'system'; $ev = $r->date ?: today_();
      append_('Actions', [toRow_('Actions', ['date' => $ev, 'studentId' => $s->id, 'action' => '[سلوك] د' . $v['deg'] . '/م' . $v['id'] . '/ت' . $k . '/خ' . $pts . ': ' . $v['t'] . ' – الإجراء ' . $k, 'by' => $by, 'at' => now_(), 'kind' => ''])]);
      if (preg_match(BEH_TOC_RE, $steps[$k - 1]) && !any_(read_('Referrals'), function ($x) use ($s) { return $x->studentId === $s->id && $x->target === 'counselor' && $x->status === 'open'; })) {
        $rsn = 'مخالفة سلوكية: ' . $v['t'] . ' – الإجراء ' . $k;
        append_('Actions', [toRow_('Actions', ['date' => today_(), 'studentId' => $s->id, 'action' => ACT_TO_COUNSELOR . ' – ' . $rsn, 'by' => $by, 'at' => now_(), 'kind' => 'B'])]);
        append_('Referrals', [toRow_('Referrals', newRef_(today_(), $s->id, 'counselor', counselorsFor_($s->classKey), $by, $rsn))]);
      }
      $marks[$r->id] = 'auto:' . $k . ':' . $pts; $n++;
      if ($v['id'] === '1-9') $toC_[$r->id] = 1; // عدم حل الواجبات تُسجَّل ضعفاً دراسياً
    }
    if ($n) { $fresh = read_('Referrals'); foreach ($fresh as $x) if (isset($marks[$x->id])) { $x->note = $marks[$x->id]; if (isset($toC_[$x->id])) $x->kind = 'C'; } rewrite_('Referrals', $fresh); }
    return $n;
  });
}
function behRefOf_($sid) {
  global $BEH_STEPS, $BEH_PTS;
  $all = array_values(array_filter(read_('Referrals'), function ($x) use ($sid) { return $x->studentId === $sid && $x->target === 'deputy' && $x->status === 'open' && !preg_match('/متغيب عن الحصة/u', $x->reason ?: ''); }));
  if (!$all) return null;
  $r = first_($all, function ($x) { return !attRef_($x); }) ?: $all[0];
  if (attRef_($r)) return attRefOf_($r);
  $v = behRefVio_($r);
  if (!$v) return ['rid' => $r->id, 'gen' => 1, 'reason' => $r->reason];
  $cnt = cnt_(behRecs_()[$sid] ?? [], function ($x) use ($v) { return $x['vid'] === $v['id']; }); $steps = $BEH_STEPS[$v['deg']];
  if (preg_match(BEH_AUTO_RE, $r->note ?: '', $m)) { $k = min((int)$m[1], count($steps)); $toC = (bool)preg_match(BEH_TOC_RE, $steps[$k - 1]);
    return ['rid' => $r->id, 'id' => $v['id'], 'deg' => $v['deg'], 't' => $v['t'], 'n' => max($cnt, 1), 'k' => $k, 'pts' => (int)$m[2], 'step' => $steps[$k - 1], 'reason' => $r->reason, 'logged' => 1, 'toC' => $toC, 'by' => (first_(read_('Users'), function ($x) use ($r) { return $x->username === $r->by; }) ?: (object)['name' => $r->by])->name, 'date' => $r->date]; }
  $k = min($cnt + 1, count($steps));
  return ['rid' => $r->id, 'id' => $v['id'], 'deg' => $v['deg'], 't' => $v['t'], 'n' => $cnt + 1, 'k' => $k, 'pts' => $BEH_PTS[$v['deg']][$k - 1], 'step' => $steps[$k - 1], 'reason' => $r->reason];
}
/* إحالة مواظبة (غياب متكرر / تأخر صباحي / تأخر انصراف): ليست مخالفة سلوكية، يُعرض الإجراء الواجب من لائحة المواظبة */
function attRef_($r) { return ($r->kind ?? '') === 'A' || (bool)preg_match('/متغيب \d+ أيام|نسبة الغياب|متأخر \d+ أيام|تأخر في الانصراف|تأخر صباحي/u', $r->reason ?: ''); }
function attRefOf_($r) {
  global $ATT_STEPS;
  $why = $r->reason ?: ''; $late = (bool)preg_match('/متأخر|تأخر/u', $why) && !preg_match('/متغيب|الغياب/u', $why);
  $n = 0;
  if (preg_match('/غياب (\d+) أيام/u', $why, $m) || preg_match('/(?:متغيب|متأخر|الانصراف) (\d+)/u', $why, $m)) $n = (int)$m[1];
  if (!$n) { $x = stats_(today_())[$r->studentId] ?? []; $n = (int)(($late ? ($x['lateRunN'] ?? 0) : ($x['absent'] ?? 0)) ?: 0); }
  if ($late) { $st = lateStep_(max($n, 1)); $step = $st ? $st['t'] : ''; $k = $st ? $st['n'] : 1; $what = preg_match('/الانصراف/u', $why) ? 'تأخر في الانصراف' : 'تأخر صباحي متتالٍ'; }
  else { $st = null; foreach ($ATT_STEPS as $x) if ($n >= $x['n']) { $st = $x; break; } if (!$st) $st = $ATT_STEPS[count($ATT_STEPS) - 1]; $step = $st['t']; $k = $st['n']; $what = 'غياب متكرر'; }
  $by = preg_match('/تلقائياً/u', $why) || $r->by === 'النظام' ? 'إحالة من النظام' : (first_(read_('Users'), function ($x) use ($r) { return $x->username === $r->by; }) ?: (object)['name' => $r->by])->name;
  $mark = null; $na = 0;
  if (!$late) { $sm = first_(students_(), function ($x) use ($r) { return $x->id === $r->studentId; });
    $S = settings_(); $isSd = []; foreach (studyDays_(dataStart_($S, terms_($S)), today_()) as $d) $isSd[$d] = 1;
    $ad = []; foreach (read_('Daily') as $x) if ($x->studentId === $r->studentId && $x->status === 'A' && isset($isSd[$x->date])) $ad[$x->date] = 1; $na = count($ad);
    if ($sm && $sm->grade >= 3) $mark = max(0, 100 - $na); }
  return ['rid' => $r->id, 'att' => 1, 'logged' => 1, 'mark' => $mark, 'na' => $na, 'late' => $late ? 1 : 0, 'what' => $what, 'n' => $n, 'k' => $k, 'step' => $step, 'reason' => preg_replace('/\s*–\s*أُحيل تلقائياً من النظام$/u', '', $why), 'by' => $by, 'date' => $r->date];
}
function behApply_($u, $p) {
  mgr_($u);
  $vid = truthy_($p['vid'] ?? '') ? $p['vid'] : null;
  $r0 = first_(read_('Referrals'), function ($x) use ($p) { return $x->id === ($p['rid'] ?? null) && $x->status === 'open'; });
  if ($r0 && depCls_($u)) stuOf_($u, ['id' => $r0->studentId]);
  if ($vid && $r0 && preg_match(BEH_AUTO_RE, $r0->note ?: '', $m)) $res = ['k' => (int)$m[1], 'pts' => (int)$m[2], 'pre' => 1];
  else $res = $vid ? behLog_($u, ['id' => $p['id'] ?? null, 'vid' => $vid]) : ['k' => 0, 'pts' => 0];
  withLock_(function () use ($u, $p, $vid, $res) {
    $all = read_('Referrals'); $r = first_($all, function ($x) use ($p) { return $x->id === ($p['rid'] ?? null) && $x->status === 'open'; });
    if ($r) { $r->status = 'done'; $r->note = $vid ? 'الإجراء ' . $res['k'] . ' – حسم ' . $res['pts'] . ' درجة' : 'أُغلقت الإحالة بعد اتخاذ الإجراء'; $r->doneBy = $u->username; $r->doneAt = now_(); rewrite_('Referrals', $all); }
  });
  return $res;
}
function myWait_($u, $p) {
  $d = today_(); $out = [];
  foreach (read_('Substitutes') as $r) {
    if ($r->date !== $d || $r->sub !== $u->username) continue;
    $noTimes = periodStart_($d, $r->period) === null;
    if (!$noTimes && periodEnded_($d, $r->period)) continue;
    $out[] = ['date' => $d, 'period' => num_($r->period), 'classKey' => $r->classKey, 'label' => classInfo_($r->classKey)['label'], 'readAt' => $r->readAt ?: ''];
  }
  ssort_($out, function ($a, $b) { return $a['period'] - $b['period']; });
  // سجّل أول مرة ظهر فيها التكليف للمعلم داخل التطبيق
  if (any_($out, function ($x) { return $x['readAt'] === ''; })) withLock_(function () use ($u, $d, $out) {
    $want = []; foreach ($out as $x) if ($x['readAt'] === '') $want[$x['period'] . '|' . $x['classKey']] = 1;
    $rows = read_('Substitutes'); $n = 0; $t = now_();
    foreach ($rows as $r) if ($r->date === $d && $r->sub === $u->username && isset($want[num_($r->period) . '|' . $r->classKey]) && !truthy_($r->seenAt ?? '')) { $r->seenAt = $t; $n++; }
    if ($n) rewrite_('Substitutes', $rows);
  });
  return ['list' => $out];
}
function waitAck_($u, $p) {
  return withLock_(function () use ($u) {
    $d = today_(); $rows = read_('Substitutes'); $n = 0; $t = now_();
    foreach ($rows as $r) if ($r->date === $d && $r->sub === $u->username && !truthy_($r->readAt)) { $r->readAt = $t; $n++; }
    if ($n) rewrite_('Substitutes', $rows);
    return ['ok' => true, 'n' => $n];
  });
}
function withDepUser_($S) {
  $o = $S;
  $strip = function ($x) { return jsTrim_(preg_replace('/^أ\.?\s*/u', '', str_($x ?? ''))); };
  $dn = $strip($S['deputyName'] ?? '');
  $us = af_(read_('Users'), function ($x) use ($S) { return $x->role === 'deputy' && $x->active !== '0' && $x->username !== ($S['eduDeputyUser'] ?? null); });
  $m = first_($us, function ($x) use ($strip, $dn) { $n = $strip($x->name); return $n !== '' && $dn !== '' && (idx_($dn, $n) >= 0 || idx_($n, $dn) >= 0); }) ?: ($us[0] ?? null);
  $o['deputyUser'] = $m ? $m->username : '';
  return $o;
}

/* ---------- التعهدات والزيارات ---------- */
function pledgeSave_($u, $p) {
  attAcc_($u, true);
  $s = stuOf_($u, $p);
  $parent = sl_(jsTrim_(str_($p['parent'] ?? '')), 0, 80); $pid = substr(preg_replace('/\D/', '', str_($p['pid'] ?? '')), 0, 12); $sig = str_($p['sig'] ?? '');
  if ($parent === '') err_('اكتب اسم ولي الأمر');
  if (strlen($sig) > 45000 || !preg_match('#^data:image/png;base64,[A-Za-z0-9+/]+={0,2}\z#', $sig)) err_('التوقيع غير صالح أو كبير الحجم');
  $kinds = ['pledgeA' => 1, 'pledgeL' => 1, 'pledgeB' => 1, 'stuA' => 1, 'stuL' => 1, 'stuB' => 1];
  $kind = isset($kinds[$p['kind'] ?? '']) ? $p['kind'] : 'pledgeA'; $note = sl_(str_($p['note'] ?? ''), 0, 400);
  return withLock_(function () use ($u, $s, $kind, $parent, $pid, $sig, $note) {
    if (strpos($kind, 'stu') === 0) {
      $rf = read_('Referrals'); $hitR = 0;
      foreach ($rf as $r) if ($r->studentId === $s->id && $r->target === 'deputy' && $r->status === 'open' && idx_(str_($r->reason ?: ''), 'متغيب عن الحصة') >= 0) { $r->status = 'done'; $r->doneBy = $u->username; $r->doneAt = now_(); $r->note = 'تعهد الطالب'; $hitR = 1; }
      if ($hitR) rewrite_('Referrals', $rf);
    }
    append_('Pledges', [toRow_('Pledges', ['id' => 'p' . nowMs_(), 'date' => today_(), 'studentId' => $s->id, 'kind' => $kind, 'parent' => $parent, 'pid' => $pid, 'sig' => $sig, 'by' => $u->username, 'at' => now_(), 'note' => $note])]);
    return ['ok' => true];
  });
}
function visitsOf_($sid) {
  $names = userNames_();
  $o = array_map(function ($r) use ($names) { return ['date' => $r->date, 'time' => $r->time, 'visitor' => $r->visitor, 'rel' => $r->rel, 'reason' => $r->reason, 'by' => ($names[$r->by] ?? '') ?: $r->by]; }, af_(read_('Visits'), function ($r) use ($sid) { return $r->studentId === $sid; }));
  ssort_($o, function ($a, $b) { return strcmp($a['date'], $b['date']) <=> 0; });
  return $o;
}
function pledgesOf_($sid) {
  $names = userNames_();
  return array_reverse(array_map(function ($r) use ($names) { return ['id' => $r->id, 'date' => $r->date, 'kind' => $r->kind, 'parent' => $r->parent, 'pid' => $r->pid, 'sig' => $r->sig, 'note' => $r->note ?: '', 'by' => ($names[$r->by] ?? '') ?: $r->by]; }, af_(read_('Pledges'), function ($r) use ($sid) { return $r->studentId === $sid; })));
}
function pledgeDel_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  return withLock_(function () use ($p) { rewrite_('Pledges', af_(read_('Pledges'), function ($r) use ($p) { return $r->id !== ($p['pid'] ?? null); })); return ['ok' => true]; });
}

/* ---------- مسح بيانات التشغيل (مع نسخة احتياطية JSON على الخادم) ---------- */
$WIPE_SHEETS = ['Daily', 'DailyArc', 'AdminRounds', 'Periods', 'PeriodsArc', 'PeriodRounds', 'Actions', 'FollowUps', 'Referrals', 'TeacherAbsence', 'PeriodAbs', 'TeacherFlags', 'Substitutes', 'Pledges', 'Visits', 'Dismissals', 'Messages', 'WaitInfo', 'MadRaw', 'MadRawArc'];
function backupAll_($label) {
  global $SHEETS;
  $dir = bkDir_();
  if (!is_dir($dir)) @mkdir($dir, 0700, true);
  $data = []; foreach (array_keys($SHEETS) as $n) $data[$n] = readOne_($n);
  $f = $dir . '/' . $label . '_' . date('Y-m-d_H-i-s') . '.json.gz';
  file_put_contents($f, gzencode(json_encode($data, JSON_UNESCAPED_UNICODE)));
  return basename($f);
}
function wipeData_($u, $p) {
  global $WIPE_SHEETS, $SHEETS;
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  if (($p['confirm'] ?? '') !== 'مسح') err_('لم يُؤكَّد المسح');
  $bk = backupAll_('before-wipe');
  return withLock_(function () use ($WIPE_SHEETS, $SHEETS, $bk) {
    $n = 0;
    foreach ($WIPE_SHEETS as $s) if (isset($SHEETS[$s])) { $n += count(readOne_($s)); rewriteOne_($s, []); }
    propSet_('BF_P1', '1');
    resetCache_();
    return ['removed' => $n, 'backup' => $bk];
  });
}

/* ---------- غياب الحصة بدون عذر ---------- */
$PABS_STEPS = [
  'الإجراء الأول: حسم درجتين من السلوك + تعهد الطالب + إشعار ولي الأمر هاتفياً + التحويل للمرشد الطلابي',
  'الإجراء الثاني: (نفس الإجراء الأول) + استدعاء ولي أمر الطالب',
  'الإجراء الثالث: (نفس الإجراء الثاني) + نقل الطالب إلى فصل آخر',
];
function periodUnex_($u, $p) {
  global $PABS_STEPS, $BEH_PTS;
  if (!(isMgr_($u) || $u->role === 'staff')) err_('غير مسموح');
  $s = stuOf_($u, $p);
  $date = normDate_($p['date'] ?? '') ?: today_(); $per = n0_($p['period'] ?? '');
  if (!$per) err_('الحصة غير محددة');
  return withLock_(function () use ($u, $p, $s, $date, $per, $PABS_STEPS, $BEH_PTS) {
    $t = today_(); $at = now_(); $found = false; $pa = read_('PeriodAbs');
    foreach ($pa as $r) if ($r->date === $date && $r->studentId === $s->id && num_($r->period) === $per && !truthy_($r->back) && !truthy_($r->excuse)) { $r->excuse = 'بدون عذر'; $r->exBy = $u->username; $found = true; }
    if ($found) rewrite_('PeriodAbs', $pa);
    else append_('PeriodAbs', [toRow_('PeriodAbs', ['date' => $date, 'classKey' => truthy_($p['classKey'] ?? '') ? $p['classKey'] : $s->classKey, 'period' => str_($per), 'studentId' => $s->id, 'teacher' => truthy_($p['tu'] ?? '') ? $p['tu'] : '', 'start' => '', 'back' => '', 'at' => $at, 'excuse' => 'بدون عذر', 'exBy' => $u->username])]);
    $cnt = cnt_(behRecs_()[$s->id] ?? [], function ($x) { return $x['vid'] === '2-1'; });
    $k = min($cnt + 1, 3); $pts = $BEH_PTS[2][$k - 1]; $v = viol_('2-1');
    $reason = 'متغيب عن الحصة (الحصة ' . $per . ') – بدون عذر – ' . $PABS_STEPS[$k - 1];
    $rows = [toRow_('Actions', ['date' => $date, 'studentId' => $s->id, 'action' => '[سلوك] د2/م2-1/ت' . $k . '/خ' . $pts . ': ' . $v['t'] . ' – الإجراء ' . $k, 'by' => $u->username, 'at' => $at, 'kind' => ''])];
    $refs = read_('Referrals'); $od = first_($refs, function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'deputy' && $r->status === 'open'; });
    if ($od) { $od->reason = (truthy_($od->reason) ? $od->reason . ' | ' : '') . $reason; rewrite_('Referrals', $refs); }
    else {
      $rows[] = toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_DEPUTY . ' – ' . $reason, 'by' => $u->username, 'at' => $at, 'kind' => 'B']);
      append_('Referrals', [toRow_('Referrals', newRef_($t, $s->id, 'deputy', '', $u->username, $reason))]);
    }
    if (!any_($refs, function ($r) use ($s) { return $r->studentId === $s->id && $r->target === 'counselor' && $r->status === 'open'; })) {
      $rows[] = toRow_('Actions', ['date' => $t, 'studentId' => $s->id, 'action' => ACT_TO_COUNSELOR . ' – ' . $reason, 'by' => $u->username, 'at' => $at, 'kind' => 'B']);
      append_('Referrals', [toRow_('Referrals', newRef_($t, $s->id, 'counselor', counselorsFor_($s->classKey), $u->username, $reason))]);
    }
    append_('Actions', $rows);
    try { kvDel_('BA_' . $u->username); } catch (Throwable $e) {}
    return ['ok' => true, 'k' => $k, 'msg' => 'سُجّلت مخالفة سلوكية (غياب عن الحصة بدون عذر) – ' . $PABS_STEPS[$k - 1]];
  });
}

/* ---------- قوائم «المدرسة اليوم» ---------- */
function todayList_($u, $p) {
  mgr_($u);
  $date = normDate_($p['date'] ?? '') ?: today_(); $kind = str_($p['kind'] ?? ''); $sc = []; $stu = []; $out = [];
  foreach (scope_($u) as $k) $sc[$k] = 1;
  foreach (students_() as $s) if (isset($sc[$s->classKey])) $stu[$s->id] = $s;
  $add = function ($id, $info = '') use ($stu, &$out) { $s = $stu[$id] ?? null; if ($s) $out[] = ['id' => $id, 'name' => $s->name, 'label' => classInfo_($s->classKey)['label'], 'info' => $info ?: '']; };
  if ($kind === 'absent' || $kind === 'late' || $kind === 'excused') {
    foreach (read_('Daily') as $r) {
      if ($r->date !== $date) continue;
      $ab = $r->status === 'A' || ($r->status === 'E' && $r->prev === 'A');
      if ($kind === 'absent' && $ab) $add($r->studentId, $r->status === 'E' ? 'غائب بعذر' : '');
      elseif ($kind === 'excused' && $r->status === 'E' && $r->prev !== 'A') $add($r->studentId, 'استأذن ' . (sl_(str_($r->at ?: ''), 11, 16) ?: '—') . ' · لا إجراء');
      elseif ($kind === 'late' && $r->status !== 'A' && $r->status !== 'E') $add($r->studentId, sl_(str_($r->at ?: ''), 11, 16));
    }
  } elseif ($kind === 'depLate') {
    foreach (read_('Dismissals') as $r) if ($r->date === $date) $add($r->studentId, (truthy_($r->time) ? 'الانصراف ' . $r->time : '') . (truthy_($r->mins) ? ' · تأخر ' . $r->mins . ' دقيقة' : ''));
  } elseif ($kind === 'out') {
    foreach (periodAbs_($u) as $r) if ($r['date'] === $date && !truthy_($r['back']) && !truthy_($r['excuse'])) $add($r['id'], 'الحصة ' . $r['period'] . (truthy_($r['teacher']) ? ' · ' . $r['teacher'] : ''));
    if ($date === today_()) foreach (pmiss_($u) as $r) $add($r['id'], 'الحصة ' . $r['period'] . (truthy_($r['teacher']) ? ' · ' . $r['teacher'] : ''));
  } elseif ($kind === 'over') {
    $st = stats_($date);
    foreach (jsKeys_($stu) as $id) { $x = $st[$id] ?? null; if ($x && $x['level'] === 'pct') $add((string)$id, $x['absent'] . ' يوماً · ' . str_($x['pct']) . '%'); }
  } elseif ($kind === 'visitors') {
    foreach (read_('Visits') as $r) if ($r->date === $date) $out[] = ['id' => $r->studentId ?: '', 'name' => $r->visitor, 'label' => $r->classLabel ?: '', 'info' => $r->reason ?: ''];
  } else err_('بند غير معروف');
  ssort_($out, function ($a, $b) { $c = strcmp($a['label'], $b['label']); return $c < 0 ? -1 : ($c > 0 ? 1 : localeCmp_($a['name'], $b['name'])); });
  return ['list' => $out];
}
/* علامة التسجيل التلقائي (auto:k:pts) داخلية ولا تُعرض */
function refNote_($n) { return preg_match(BEH_AUTO_RE, $n ?: '') ? '' : $n; }

/* النسخ الاحتياطية: عرض، إنشاء، استرجاع (لمسؤول النظام) */
function bkDir_() { return cfg_()['backupDir'] ?? (dirname(cacheDir_()) . '/ghiyab-backups'); }
function backupList_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  $out = [];
  foreach (glob(bkDir_() . '/*.json.gz') ?: [] as $f) $out[] = ['file' => basename($f), 'size' => filesize($f), 'at' => date('Y-m-d H:i', filemtime($f)), 't' => filemtime($f)];
  usort($out, function ($a, $b) { return $b['t'] - $a['t']; });
  return ['list' => array_slice($out, 0, 60)];
}
function backupNow_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  return ['backup' => backupAll_('manual')];
}
function backupRestore_($u, $p) {
  global $SHEETS;
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  if (($p['confirm'] ?? '') !== 'استرجاع') err_('لم يُؤكَّد الاسترجاع');
  $name = basename(str_($p['file'] ?? ''));
  if (!preg_match('/^[A-Za-z0-9_.-]+\.json\.gz$/', $name)) err_('اسم الملف غير صالح');
  $f = bkDir_() . '/' . $name;
  if (!is_file($f)) err_('النسخة غير موجودة');
  $data = json_decode((string)@gzdecode((string)file_get_contents($f)), true);
  if (!is_array($data) || !isset($data['Students']) || !isset($data['Users'])) err_('ملف النسخة تالف أو غير صالح');
  $pre = backupAll_('before-restore');
  return withLock_(function () use ($data, $SHEETS, $pre) {
    $t = 0; $n = 0;
    foreach (array_keys($SHEETS) as $s) {
      if (!isset($data[$s]) || !is_array($data[$s])) continue;
      rewriteOne_($s, array_map(function ($o) { return (object)$o; }, $data[$s])); $t++; $n += count($data[$s]);
    }
    resetCache_(); rehashAll_(); // نسخة قديمة قد تحوي hashes قبل bcrypt
    return ['tables' => $t, 'rows' => $n, 'backup' => $pre];
  });
}
function backupDelete_($u, $p) {
  if ($u->role !== 'admin') err_('لمسؤول النظام فقط');
  if (($p['confirm'] ?? '') !== 'حذف') err_('لم يُؤكَّد الحذف');
  $files = [];
  if (truthy_($p['all'] ?? '')) $files = glob(bkDir_() . '/*.json.gz') ?: [];
  else { $name = basename(str_($p['file'] ?? '')); if (!preg_match('/^[A-Za-z0-9_.-]+\.json\.gz$/', $name)) err_('اسم الملف غير صالح'); $files = [bkDir_() . '/' . $name]; }
  $n = 0; foreach ($files as $f) if (is_file($f) && @unlink($f)) $n++;
  return ['deleted' => $n];
}
