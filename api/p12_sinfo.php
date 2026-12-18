<?php
/* بيانات الطالب التي يعبّئها ولي الأمر (صفحة parent/) وتظهر في بطاقة الطالب
 * للمسؤول والمدير والوكلاء والمرشدين فقط. طلب المستخدم 2026-12-18.
 * التعبئة مرة واحدة لكل طالب: إذا عبّأها أحد الوالدين لا يستطيع غيره التعبئة،
 * ويظهر له «تم تعبئة الرابط من قبل …»، ولا تُعرض البيانات المحفوظة في الصفحة العامة.
 * يستطيع المسؤول والمدير فتح التعبئة من جديد لطالب معيّن. */

const SI_YN = ['نعم', 'لا'];
const SI_EDU = ['غير متعلم', 'ابتدائي', 'متوسط', 'ثانوي', 'دبلوم', 'بكالوريوس', 'ماجستير', 'دكتوراه'];
const SI_REL = ['الأب', 'الأم', 'أخ/أخت', 'جد/جدة', 'أخرى'];
const SI_FILLERS = ['الأب', 'الأم', 'الوصي', 'أخرى'];
const SI_HOODS = ['الأمير عبدالمجيد', 'الاجاويد', 'الشفا', 'السنابل', 'العدل', 'أخرى'];

/* الأسئلة: [المفتاح، النص، النوع، الخيارات، شرط الظهور [مفتاح، قيمة أو قائمة قيم]، مطلوب] */
function siSections_() {
  return [
    ['t' => 'التواصل', 'f' => [
      ['nat', 'جنسية الطالب', 'text', null, null, 1],
      ['gName', 'اسم ولي الأمر', 'text', null, null, 1],
      ['gPhone', 'رقم جوال ولي الأمر', 'phone', null, null, 1],
      ['gRel', 'صلة القرابة بالطالب', 'choice', SI_REL, null, 1],
      ['kName', 'اسم قريب يمكن الرجوع له عند الضرورة', 'text', null, null, 1],
      ['kRel', 'صلة القرابة', 'choice', SI_REL, null, 1],
      ['kPhone', 'رقم جوال القريب', 'phone', null, null, 1],
    ]],
    ['t' => 'الدراسة والتميز', 'f' => [
      ['ld', 'هل يعاني الطالب من صعوبات تعليمية تؤثر على مستواه الدراسي؟', 'choice', SI_YN, null, 1],
      ['rep', 'هل سبق للطالب دخول دور ثانٍ في السنوات الماضية؟', 'choice', SI_YN, null, 1],
      ['weak', 'هل مستوى الطالب ضعيف؟', 'choice', SI_YN, null, 1],
      ['weakSubj', 'ما أبرز مواد الضعف؟', 'text', null, ['weak', 'نعم'], 1],
      ['mawhiba', 'هل الطالب مسجل في موهبة؟', 'choice', SI_YN, null, 1],
      ['talent', 'بماذا يبدع الطالب أو يتميز؟', 'text', null, null, 0],
    ]],
    ['t' => 'الوضع المادي', 'f' => [
      ['income', 'مستوى دخل الأسرة الاقتصادي', 'choice', ['عالي', 'متوسط', 'ضعيف'], null, 1],
      ['incSrc', 'مصدر دخل الأسرة', 'choice', ['الأب', 'الأم', 'الاثنان معاً', 'الضمان', 'أخرى'], null, 1],
      ['dependents', 'كم عدد أفراد الأسرة الذين يعولهم العائل؟', 'number', null, null, 1],
      ['needy', 'هل الطالب محتاج مادياً ولا يجد ما يكفيه من المأكل والملبس؟', 'choice', SI_YN, null, 1],
      ['takaful', 'هل يحصل الطالب على مكافأة من مؤسسة تكافل؟', 'choice', SI_YN, null, 1],
      ['moeAid', 'هل يحصل الطالب على مكافأة من وزارة التعليم؟', 'choice', SI_YN, null, 1],
    ]],
    ['t' => 'الحالة الصحية والنفسية', 'f' => [
      ['health', 'الحالة الصحية للطالب', 'choice', ['سليم', 'مريض', 'لديه إعاقة'], null, 1],
      ['disease', 'ما الأمراض أو الإعاقة التي يعاني منها الطالب؟', 'text', null, ['health', ['مريض', 'لديه إعاقة']], 1],
      ['surg', 'هل أجرى الطالب عمليات جراحية خلال الثلاث سنوات الماضية؟', 'choice', SI_YN, null, 1],
      ['surgWhat', 'ما العمليات التي أجراها الطالب؟', 'text', null, ['surg', 'نعم'], 1],
      ['psych', 'هل يعاني الطالب من مشكلة نفسية؟', 'choice', SI_YN, null, 1],
      ['psychWhat', 'ما المشكلة النفسية التي يعاني منها؟', 'text', null, ['psych', 'نعم'], 1],
      ['care', 'هل يعاني الطالب من مشكلة ما ويحتاج إلى رعاية خاصة أو إرشاد نفسي؟', 'choice', SI_YN, null, 1],
      ['careWhat', 'ما المشكلة التي يعاني منها؟', 'text', null, ['care', 'نعم'], 1],
    ]],
    ['t' => 'الأسرة والسكن', 'f' => [
      ['hood', 'اسم الحي السكني للطالب', 'choice', SI_HOODS, null, 1],
      ['hoodOther', 'اذكر اسم الحي', 'text', null, ['hood', 'أخرى'], 1],
      ['house', 'ملكية السكن', 'choice', ['ملك', 'مستأجر'], null, 1],
      ['livesWith', 'مع من يعيش الطالب؟', 'choice', ['الأبوين معاً', 'الأم', 'الأب', 'أحد الأقارب'], null, 1],
      ['famSize', 'كم عدد أفراد الأسرة؟', 'number', null, null, 1],
      ['parents', 'الحالة الاجتماعية للوالدين', 'choice', ['مستقران', 'منفصلان', 'توفي أحدهما'], null, 1],
      ['custody', 'لمن الحضانة؟ (سيُطلب إثبات الحضانة)', 'choice', ['الأم', 'الأب', 'أخرى'], ['parents', 'منفصلان'], 1],
      ['tchOrphan', 'هل الطالب من أبناء المعلمين أو المعلمات المتوفين؟ (سيُطلب إثبات شهادة الوفاة)', 'choice', SI_YN, null, 1],
      ['martyr', 'هل الطالب من أبناء شهداء الواجب؟ (سيُطلب إثبات شهادة الوفاة)', 'choice', SI_YN, null, 1],
    ]],
    ['t' => 'الوالدان والموافقات', 'f' => [
      ['fWork', 'هل الأب يعمل؟', 'choice', SI_YN, null, 1],
      ['fWhere', 'أين يعمل الأب؟', 'text', null, ['fWork', 'نعم'], 1],
      ['fEdu', 'مستوى تعليم الأب', 'choice', SI_EDU, null, 1],
      ['mWork', 'هل الأم تعمل؟', 'choice', SI_YN, null, 1],
      ['mWhere', 'أين تعمل الأم؟', 'text', null, ['mWork', 'نعم'], 1],
      ['mEdu', 'مستوى تعليم الأم', 'choice', SI_EDU, null, 1],
      ['photo', 'هل توافق على نشر صورة ابنكم في موقع المدرسة الرسمي أو حسابات التواصل الخاصة بالمدرسة خلال المناسبات والاحتفالات؟', 'choice', SI_YN, null, 1],
      ['msg', 'رسالة ولي الأمر للمدرسة', 'textarea', null, null, 0],
      ['pledge', 'أقر بصحة البيانات وأتعهد بتعديلها وفق ما يستجد على الطالب', 'pledge', null, null, 1],
    ]],
  ];
}
/* عناوين قصيرة لعرض البيانات داخل التطبيق والتصدير */
const SI_SHORT = ['nat' => 'الجنسية', 'gName' => 'ولي الأمر', 'gPhone' => 'جوال ولي الأمر', 'gRel' => 'صلته بالطالب', 'kName' => 'قريب للطوارئ', 'kRel' => 'صلة القريب', 'kPhone' => 'جوال القريب',
  'ld' => 'صعوبات تعليمية', 'rep' => 'دور ثانٍ سابقاً', 'weak' => 'مستوى ضعيف', 'weakSubj' => 'مواد الضعف', 'mawhiba' => 'مسجل في موهبة', 'talent' => 'يتميز في',
  'income' => 'دخل الأسرة', 'incSrc' => 'مصدر الدخل', 'dependents' => 'عدد من يعولهم العائل', 'needy' => 'محتاج مادياً', 'takaful' => 'مكافأة تكافل', 'moeAid' => 'مكافأة وزارة التعليم',
  'health' => 'الحالة الصحية', 'disease' => 'المرض أو الإعاقة', 'surg' => 'عمليات جراحية (3 سنوات)', 'surgWhat' => 'العمليات', 'psych' => 'مشكلة نفسية', 'psychWhat' => 'المشكلة النفسية', 'care' => 'يحتاج رعاية أو إرشاداً', 'careWhat' => 'المشكلة',
  'hood' => 'الحي', 'hoodOther' => 'الحي (آخر)', 'house' => 'ملكية السكن', 'livesWith' => 'يعيش مع', 'famSize' => 'عدد أفراد الأسرة', 'parents' => 'حالة الوالدين', 'custody' => 'الحضانة', 'tchOrphan' => 'من أبناء المعلمين المتوفين', 'martyr' => 'من أبناء شهداء الواجب',
  'fWork' => 'الأب يعمل', 'fWhere' => 'عمل الأب', 'fEdu' => 'تعليم الأب', 'mWork' => 'الأم تعمل', 'mWhere' => 'عمل الأم', 'mEdu' => 'تعليم الأم', 'photo' => 'موافقة نشر الصور', 'msg' => 'رسالة ولي الأمر', 'pledge' => 'الإقرار'];
function siSectionsShort_() { $o = siSections_(); foreach ($o as &$s) foreach ($s['f'] as &$f) $f[6] = SI_SHORT[$f[0]] ?? $f[1]; return $o; }
function siFields_() { $o = []; foreach (siSections_() as $s) foreach ($s['f'] as $f) $o[$f[0]] = $f; return $o; }
function siShown_($f, $a) {
  if (!$f[4]) return true;
  $v = $a[$f[4][0]] ?? '';
  return is_array($f[4][1]) ? in_array($v, $f[4][1], true) : $v === $f[4][1];
}
function siDigits_($s) { return strtr((string)$s, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9', '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9']); }
function siId_($s) { return preg_replace('/\D/', '', siDigits_($s)); }
function siClean_($s, $max = 300) { $s = jsTrim_(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', (string)$s)); return mb_substr($s, 0, $max); }

function siRec_($id) { foreach (read_('StudentInfo') as $r) if ($r->id === $id) return $r; return null; }
function siStudent_($id) { foreach (students_() as $s) if ($s->id === $id) return $s; return null; }
function siFillerTxt_($r) { $w = $r->filler === 'أخرى' && $r->fillerOther !== '' ? $r->fillerOther : $r->filler; return $w . ($r->fillerName !== '' ? ' (' . $r->fillerName . ')' : ''); }

/* حماية الصفحة العامة من تخمين أرقام الهوية */
function siIp_() {
  $x = ($_SERVER['REMOTE_ADDR'] ?? 'cli') . '|' . trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
  return substr($x, 0, 120);
}
function siRate_($kind, $limit, $ttl, $add = true, $global = false) {
  $k = 'pf' . $kind . '_' . ($global ? 'all' : md5(siIp_()));
  $n = n0_(kvGet_($k) ?? 0);
  if ($n >= $limit) err_('محاولات كثيرة، حاول بعد ربع ساعة');
  if ($add) kvPut_($k, str_($n + 1), $ttl);
}
function siOpen_() { return propGet_('pfOpen') !== '0'; }

/* ---------- الصفحة العامة (بلا دخول) ---------- */
function pfLookup_($p) {
  if (!siOpen_()) return ['closed' => 1, 'school' => settings_()['schoolName']];
  siRate_('F', 8, 900, false); // بعد 8 أرقام خاطئة يتوقف البحث كله ربع ساعة
  siRate_('G', 300, 900, false, true); // وسقف عام للأرقام الخاطئة من كل الأجهزة (لو زُوّر عنوان الجهاز)
  siRate_('L', 40, 900);
  $id = siId_($p['id'] ?? '');
  if (strlen($id) !== 10) return ['error' => 'رقم الهوية يتكون من 10 أرقام'];
  $s = siStudent_($id);
  if (!$s) { siRate_('G', 300, 900, true, true); siRate_('F', 8, 900); return ['error' => 'لم نجد طالباً بهذا الرقم، تأكد منه أو راجع المدرسة']; }
  $ci = classInfo_($s->classKey);
  $out = ['name' => $s->name, 'grade' => $ci['gradeName'], 'cls' => $s->cls, 'school' => settings_()['schoolName']];
  $r = siRec_($id);
  if ($r && $r->reopen !== '1') { $out['done'] = ['by' => siFillerTxt_($r), 'at' => sl_($r->at, 0, 10)]; return $out; }
  $out['sections'] = siSections_(); $out['fillers'] = SI_FILLERS;
  return $out;
}
function pfSubmit_($p) {
  if (!siOpen_()) err_('التعبئة مغلقة حالياً');
  siRate_('S', 10, 900);
  $id = siId_($p['id'] ?? '');
  $s = siStudent_($id);
  if (!$s) err_('رقم الهوية غير صحيح');
  $old = siRec_($id);
  if ($old && $old->reopen !== '1') return ['done' => ['by' => siFillerTxt_($old), 'at' => sl_($old->at, 0, 10)]];
  $filler = (string)($p['filler'] ?? '');
  if (!in_array($filler, SI_FILLERS, true)) err_('اختر من يقوم بتعبئة البيانات');
  $fOther = siClean_($p['fillerOther'] ?? '', 60);
  if ($filler === 'أخرى' && $fOther === '') err_('اذكر صلتك بالطالب');
  $fName = siClean_($p['fillerName'] ?? '', 80);
  $fPhone = siId_($p['fillerPhone'] ?? '');
  if ($fName === '') err_('اكتب اسمك');
  if (!preg_match('/^05\d{8}$/', $fPhone)) err_('رقم الجوال يبدأ بـ 05 ويتكون من 10 أرقام');
  $in = is_array($p['a'] ?? null) ? $p['a'] : [];
  $a = [];
  foreach (siFields_() as $k => $f) {
    $v = $f[2] === 'pledge' ? (!empty($in[$k]) ? 'أقر بصحتها' : '') : siClean_(is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : '', $f[2] === 'textarea' ? 1000 : 200);
    if (!siShown_($f, $a)) continue;
    if ($f[2] === 'choice' && $v !== '' && !in_array($v, $f[3], true)) err_('اختيار غير صالح: ' . $f[1]);
    if ($f[2] === 'phone' && $v !== '') { $v = siId_($v); if (!preg_match('/^05\d{8}$/', $v)) err_('رقم الجوال غير صحيح: ' . $f[1]); }
    if ($f[2] === 'number' && $v !== '') { $v = siId_($v); if ($v === '' || (int)$v > 40) err_('اكتب رقماً صحيحاً: ' . $f[1]); }
    if ($f[5] && $v === '') err_($f[2] === 'pledge' ? 'يجب الإقرار بصحة البيانات' : 'أكمل: ' . $f[1]);
    if ($v !== '') $a[$k] = $v;
  }
  return withLock_(function () use ($id, $filler, $fOther, $fName, $fPhone, $a) {
    $all = read_('StudentInfo'); $old = null;
    foreach ($all as $i => $r) if ($r->id === $id) { $old = $r; unset($all[$i]); }
    if ($old && $old->reopen !== '1') return ['done' => ['by' => siFillerTxt_($old), 'at' => sl_($old->at, 0, 10)]];
    $all[] = (object)['id' => $id, 'at' => fmtNow_('Y-m-d H:i'), 'filler' => $filler, 'fillerOther' => $fOther, 'fillerName' => $fName, 'fillerPhone' => $fPhone, 'data' => json_encode($a, JSON_UNESCAPED_UNICODE), 'src' => 'form', 'reopen' => '', 'by' => '', 'edBy' => '', 'edAt' => ''];
    rewrite_('StudentInfo', array_values($all));
    return ['ok' => 1];
  });
}

/* ---------- داخل التطبيق ---------- */
/* المرشدون وفصولهم (لتوقيع التقارير المطبوعة) */
function siCous_() { $o = []; foreach (read_('Users') as $x) if ($x->role === 'counselor' && $x->active !== '0') $o[] = ['u' => $x->username, 'name' => $x->name, 'k' => scope_($x)]; return $o; }
function siCan_($u) { return in_array($u->role, ['admin', 'principal', 'deputy', 'counselor'], true); }
function siGuard_($u) { if (!siCan_($u)) err_('بيانات الطلاب للمسؤول والمدير والوكلاء والمرشدين فقط'); }
function siFlags_($a) {
  $f = [];
  if (($a['health'] ?? '') === 'مريض') $f[] = ['r', '🩺 مريض' . (!empty($a['disease']) ? ': ' . $a['disease'] : '')];
  if (($a['health'] ?? '') === 'لديه إعاقة') $f[] = ['r', '♿ لديه إعاقة' . (!empty($a['disease']) ? ': ' . $a['disease'] : '')];
  if (($a['psych'] ?? '') === 'نعم') $f[] = ['r', 'مشكلة نفسية'];
  if (($a['care'] ?? '') === 'نعم') $f[] = ['o', 'يحتاج رعاية أو إرشاداً'];
  if (($a['needy'] ?? '') === 'نعم') $f[] = ['o', 'محتاج مادياً'];
  if (($a['ld'] ?? '') === 'نعم') $f[] = ['o', 'صعوبات تعلم'];
  if (($a['weak'] ?? '') === 'نعم') $f[] = ['o', 'مستوى ضعيف'];
  if (($a['surg'] ?? '') === 'نعم') $f[] = ['o', 'جراحة' . (!empty($a['surgWhat']) ? ': ' . $a['surgWhat'] : '')];
  if (($a['parents'] ?? '') === 'منفصلان') $f[] = ['b', 'الوالدان منفصلان' . (!empty($a['custody']) ? ' – الحضانة: ' . $a['custody'] : '')];
  if (($a['parents'] ?? '') === 'توفي أحدهما') $f[] = ['b', 'توفي أحد الوالدين'];
  if (($a['tchOrphan'] ?? '') === 'نعم') $f[] = ['b', 'من أبناء المعلمين المتوفين'];
  if (($a['martyr'] ?? '') === 'نعم') $f[] = ['b', 'من أبناء شهداء الواجب'];
  if (($a['mawhiba'] ?? '') === 'نعم') $f[] = ['g', 'مسجل في موهبة'];
  if (($a['photo'] ?? '') === 'لا') $f[] = ['r', '📵 لا يوافق على نشر الصور'];
  return $f;
}
function siOut_($r) {
  $a = json_decode($r->data, true) ?: [];
  return ['edBy' => $r->edBy ?? '', 'edAt' => $r->edAt ?? '', 'at' => $r->at, 'by' => siFillerTxt_($r), 'filler' => $r->filler, 'fillerPhone' => $r->fillerPhone, 'src' => $r->src, 'reopen' => $r->reopen === '1', 'a' => (object)$a, 'flags' => siFlags_($a)];
}
function sinfo_($u, $p) {
  siGuard_($u);
  $id = str_($p['id'] ?? '');
  $s = siStudent_($id);
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $r = siRec_($id);
  return ['rec' => $r ? siOut_($r) : null, 'k' => $s->classKey, 'cous' => siCous_(), 'sections' => siSectionsShort_(), 'canReopen' => in_array($u->role, ['admin', 'principal'], true), 'canEdit' => siCanEdit_($u), 'notes' => siNotes_($id, $u), 'canNote' => siCanEdit_($u)];
}
function sinfoList_($u, $p) {
  siGuard_($u);
  $by = []; foreach (read_('StudentInfo') as $r) $by[$r->id] = $r;
  $rows = [];
  $sc = array_flip(scope_($u));
  foreach (students_() as $s) {
    if (!isset($sc[$s->classKey])) continue;
    $r = $by[$s->id] ?? null;
    $x = ['id' => $s->id, 'name' => $s->name, 'k' => $s->classKey, 'g' => $s->grade, 'c' => $s->cls, 'phone' => $s->phone, 'done' => $r && $r->reopen !== '1' ? 1 : 0];
    if ($r) { $o = siOut_($r); $x['at'] = $o['at']; $x['by'] = $o['by']; $x['flags'] = $o['flags']; $x['src'] = $o['src']; if (!empty($p['full'])) $x['a'] = $o['a']; }
    $rows[] = $x;
  }
  return ['rows' => $rows, 'cous' => siCous_(), 'open' => siOpen_(), 'sections' => !empty($p['full']) ? siSectionsShort_() : null, 'canAdmin' => in_array($u->role, ['admin', 'principal'], true)];
}
function sinfoReopen_($u, $p) {
  if (!in_array($u->role, ['admin', 'principal'], true)) err_('للمسؤول والمدير فقط');
  $id = str_($p['id'] ?? '');
  return withLock_(function () use ($id, $u) {
    $all = read_('StudentInfo'); $hit = 0;
    foreach ($all as &$r) if ($r->id === $id) { $r->reopen = '1'; $r->by = $u->name; $hit = 1; }
    unset($r);
    if (!$hit) err_('لا توجد بيانات لهذا الطالب');
    rewrite_('StudentInfo', $all);
    return ['ok' => 1];
  });
}
function sinfoOpen_($u, $p) {
  if (!in_array($u->role, ['admin', 'principal'], true)) err_('للمسؤول والمدير فقط');
  propSet_('pfOpen', !empty($p['open']) ? '1' : '0');
  return ['open' => siOpen_()];
}
/* استيراد ردود نموذج Microsoft Forms (تُقرأ في المتصفح وتصل صفوفاً جاهزة). لا يمس ما عبّأه ولي الأمر من الصفحة. */
function sinfoImport_($u, $p) {
  if ($u->role !== 'admin' && $u->role !== 'principal') err_('للمسؤول والمدير فقط');
  $rows = is_array($p['rows'] ?? null) ? $p['rows'] : [];
  if (count($rows) > 3000) err_('الملف كبير جداً');
  $F = siFields_(); $ids = []; foreach (students_() as $s) $ids[$s->id] = 1;
  return withLock_(function () use ($rows, $F, $ids, $p) {
    $all = read_('StudentInfo'); $by = [];
    foreach ($all as $r) $by[$r->id] = $r;
    $add = 0; $upd = 0; $skip = 0; $miss = []; $orig = $by; $seen = [];
    // الأحدث أخيراً حتى يغلب آخر رد للطالب نفسه
    usort($rows, function ($x, $y) { return strcmp((string)($x['at'] ?? ''), (string)($y['at'] ?? '')); });
    foreach ($rows as $x) {
      if (!is_array($x)) continue;
      $id = siId_($x['id'] ?? '');
      if (!isset($ids[$id])) { $miss[] = siClean_(($x['name'] ?? '') . ' – ' . $id, 120); continue; }
      $old = $by[$id] ?? null;
      if ($old && $old->src === 'form' && $old->reopen !== '1') { $skip++; continue; }
      $a = [];
      $in = is_array($x['a'] ?? null) ? $x['a'] : [];
      // بالترتيب، وتُهمل إجابات التفاصيل إذا كان السؤال الأصلي «لا» (مثل «لا يوجد»)
      foreach ($F as $k => $f) { $v = $in[$k] ?? ''; if (is_scalar($v) && siClean_($v) !== '' && siShown_($f, $a)) $a[$k] = siClean_($v, $f[2] === 'textarea' ? 1000 : 200); }
      $filler = in_array($x['filler'] ?? '', SI_FILLERS, true) ? $x['filler'] : 'أخرى';
      $by[$id] = (object)['id' => $id, 'at' => siClean_($x['at'] ?? fmtNow_('Y-m-d H:i'), 16), 'filler' => $filler, 'fillerOther' => siClean_($x['fillerOther'] ?? '', 60), 'fillerName' => siClean_($x['fillerName'] ?? '', 80), 'fillerPhone' => siId_($x['fillerPhone'] ?? ''), 'data' => json_encode($a, JSON_UNESCAPED_UNICODE), 'src' => 'import', 'reopen' => '', 'by' => '', 'edBy' => '', 'edAt' => ''];
      if (!isset($seen[$id])) { $seen[$id] = 1; if (isset($orig[$id])) $upd++; else $add++; }
    }
    if (empty($p['dry'])) rewrite_('StudentInfo', array_values($by));
    return ['add' => $add, 'upd' => $upd, 'skip' => $skip, 'miss' => array_values(array_unique($miss)), 'dry' => !empty($p['dry'])];
  });
}

/* تعديل البيانات من داخل التطبيق (طلب المستخدم 2026-12-18): المسؤول والمدير، ويُسجَّل من عدّل ومتى */
const SI_EDIT_ROLES = ['admin', 'principal', 'counselor']; // المرشد أيضاً (طلب المستخدم 2026-12-18)
function siCanEdit_($u) { return in_array($u->role, SI_EDIT_ROLES, true); }
function sinfoSave_($u, $p) {
  if (!siCanEdit_($u)) err_('تعديل بيانات الطالب للمسؤول والمدير والمرشد فقط');
  $id = str_($p['id'] ?? '');
  $s = siStudent_($id);
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $in = is_array($p['a'] ?? null) ? $p['a'] : [];
  $a = [];
  foreach (siFields_() as $k => $f) {
    if ($f[2] === 'pledge') continue;
    $v = siClean_(is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : '', $f[2] === 'textarea' ? 1000 : 200);
    if ($v === '' || !siShown_($f, $a)) continue;
    if ($f[2] === 'choice' && !in_array($v, $f[3], true)) err_('اختيار غير صالح: ' . (SI_SHORT[$k] ?? $f[1]));
    if ($f[2] === 'phone') { $v = siId_($v); if (!preg_match('/^05\d{8}$/', $v)) err_('رقم الجوال غير صحيح: ' . (SI_SHORT[$k] ?? $f[1])); }
    if ($f[2] === 'number') { $v = siId_($v); if ($v === '' || (int)$v > 40) err_('اكتب رقماً صحيحاً: ' . (SI_SHORT[$k] ?? $f[1])); }
    $a[$k] = $v;
  }
  return withLock_(function () use ($id, $a, $u) {
    $all = read_('StudentInfo'); $hit = false; $now = fmtNow_('Y-m-d H:i');
    foreach ($all as &$r) if ($r->id === $id) {
      $old = json_decode($r->data, true) ?: [];
      if (!empty($old['pledge'])) $a['pledge'] = $old['pledge'];
      $r->data = json_encode($a, JSON_UNESCAPED_UNICODE); $r->edBy = $u->name; $r->edAt = $now; $hit = true;
    }
    unset($r);
    // طالب لم يعبّئ وليّه: تُنشأ بياناته باسم المدرسة، فيرى ولي الأمر أنها عُبّئت
    if (!$hit) $all[] = (object)['id' => $id, 'at' => $now, 'filler' => 'أخرى', 'fillerOther' => 'المدرسة', 'fillerName' => $u->name, 'fillerPhone' => '', 'data' => json_encode($a, JSON_UNESCAPED_UNICODE), 'src' => 'staff', 'reopen' => '', 'by' => '', 'edBy' => $u->name, 'edAt' => $now];
    rewrite_('StudentInfo', array_values($all));
    return ['ok' => 1];
  });
}

/* ملاحظات المرشد على الطالب: يكتبها المرشد (والمسؤول والمدير)، ويراها من يرى بيانات الطالب. لا يراها ولي الأمر. */
function siNotes_($sid, $u) {
  $o = [];
  foreach (read_('StudentNotes') as $n) if ($n->sid === $sid) $o[] = ['id' => $n->id, 'text' => $n->text, 'by' => $n->by, 'at' => $n->at, 'mine' => $n->byU === $u->username || in_array($u->role, ['admin', 'principal'], true)];
  usort($o, function ($a, $b) { return strcmp($b['at'], $a['at']); });
  return $o;
}
function snoteAdd_($u, $p) {
  if (!siCanEdit_($u)) err_('الملاحظات للمرشد والمسؤول والمدير');
  $sid = str_($p['id'] ?? ''); $s = siStudent_($sid);
  if (!$s || !canSee_($u, $s->classKey)) err_('الطالب غير موجود أو خارج صلاحيتك');
  $t = siClean_($p['text'] ?? '', 2000);
  if ($t === '') err_('اكتب الملاحظة');
  append_('StudentNotes', [toRow_('StudentNotes', (object)['id' => uuid_(), 'sid' => $sid, 'text' => $t, 'by' => $u->name, 'byU' => $u->username, 'at' => fmtNow_('Y-m-d H:i')])]);
  return ['notes' => siNotes_($sid, $u)];
}
function snoteDel_($u, $p) {
  siGuard_($u);
  $id = str_($p['nid'] ?? '');
  return withLock_(function () use ($u, $id) {
    $all = read_('StudentNotes'); $sid = null; $keep = [];
    foreach ($all as $n) { if ($n->id === $id) { if ($n->byU !== $u->username && !in_array($u->role, ['admin', 'principal'], true)) err_('تحذف ملاحظاتك فقط'); $sid = $n->sid; continue; } $keep[] = $n; }
    if ($sid === null) err_('الملاحظة غير موجودة');
    rewrite_('StudentNotes', $keep);
    return ['notes' => siNotes_($sid, $u)];
  });
}
