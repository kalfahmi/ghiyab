<?php
/**
 * نقطة الدخول الوحيدة: POST JSON {token, action, p} → JSON
 * بديل google.script.run.api(token, action, p) بنفس السلوك.
 */
$__t0 = microtime(true);
error_reporting(E_ALL);
ini_set('display_errors', '0');
set_error_handler(function ($no, $str, $file, $line) {
  if (!empty($GLOBALS['GHIYAB_STRICT'])) throw new ErrorException($str, 0, $no, $file, $line);
  return true; // تُتجاهل التحذيرات كما يتجاهل JavaScript الخصائص غير المعرفة
});
require __DIR__ . '/core.php';
if (!empty(cfg_()['today'])) { $GLOBALS['TODAY_OVERRIDE'] = cfg_()['today']; $GLOBALS['HHMM_OVERRIDE'] = cfg_()['hhmm'] ?? '09:30'; } // للاختبار فقط
foreach (['p1_base', 'p2_main', 'p3_refs', 'p4_followup', 'p5_reports', 'p6_misc', 'p7_admin', 'p8_boards', 'p9_msgs', 'p10_wait', 'p11_madrasati', 'p12_sinfo'] as $__f) require __DIR__ . '/' . $__f . '.php';

$ACTIONS = [
  'online' => 'online_', 'permAck' => 'permAck_',
  'bootstrap' => 'bootstrap_', 'home' => 'home_', 'dash' => 'dash_', 'heatList' => 'heatList_', 'dash2' => 'dash2_', 'visits' => 'visits_', 'visitSave' => 'visitSave_', 'visitDel' => 'visitDel_', 'visitRep' => 'visitRep_', 'dism' => 'dism_', 'dismSave' => 'dismSave_', 'dismDel' => 'dismDel_',
  'classDaily' => 'classDaily_', 'saveDaily' => 'saveDaily_',
  'classPeriod' => 'classPeriod_', 'savePeriod' => 'savePeriod_',
  'alerts' => 'alerts_', 'quickRef' => 'quickRef_', 'backupList' => 'backupList_', 'weakPw' => 'weakPw_', 'weakPwReset' => 'weakPwReset_', 'backupNow' => 'backupNow_', 'backupRestore' => 'backupRestore_', 'backupDelete' => 'backupDelete_', 'behRefDeg' => 'behRefDeg_', 'behViol' => 'behViol_', 'periodExcuse' => 'periodExcuse_', 'paDel' => 'paDel_', 'actDel' => 'actDel_', 'markLate' => 'markLate_', 'lateList' => 'lateList_', 'setPAExcuse' => 'setPAExcuse_', 'missingStudents' => 'missingStudents_', 'student' => 'student_', 'addAction' => 'addAction_', 'confirmRegular' => 'confirmRegular_',
  'referrals' => 'referrals_', 'handleReferral' => 'handleReferral_', 'refDone' => 'refDone_', 'myProcs' => 'myProcs_',
  'followup' => 'followup_', 'myDay' => 'myDay_', 'flagPeriod' => 'flagPeriod_', 'teacherReport' => 'teacherReport_', 'teacherForm' => 'teacherForm_', 'tAbsList' => 'tAbsList_', 'tAbsAct' => 'tAbsAct_', 'matchNid' => 'matchNid_', 'mobiles' => 'mobiles_', 'followCase' => 'followCase_', 'sigs' => 'sigs_', 'saveSig' => 'saveSig_', 'findStudents' => 'findStudents_', 'badges' => 'badges_', 'cases' => 'cases_', 'studentRecord' => 'studentRecord_', 'weekly' => 'weekly_', 'report' => 'report_', 'transferStudent' => 'transferStudent_', 'teachersDay' => 'teachersDay_', 'saveTeacherAbsence' => 'saveTeacherAbsence_', 'saveSubstitute' => 'saveSubstitute_', 'changePassword' => 'changePassword_',
  'users' => function ($u) { mgr_($u); if ($u->role === 'deputy') err_('إدارة المستخدمين غير متاحة للوكيل'); return listUsers_(); },
  'saveUser' => 'saveUser_', 'deleteUser' => 'deleteUser_',
  'students' => 'listStudents_', 'saveStudent' => 'saveStudent_',
  'importStudents' => 'importStudents_', 'importPhones' => 'importPhones_', 'importSchedule' => 'importSchedule_',
  'calendar' => 'getCalendar_', 'saveCalendar' => 'saveCalendar_', 'schedule' => 'getSchedule_',
  'setPastOpen' => 'setPastOpen_', 'attBoard' => 'attBoard_', 'attExcuse' => 'attExcuse_', 'attMark' => 'attMark_', 'actDedupe' => 'actDedupe_', 'msgTargets' => 'msgTargets_', 'msgSend' => 'msgSend_', 'msgInbox' => 'msgInbox_', 'msgUnread' => 'msgUnread_', 'msgRead' => 'msgRead_', 'msgSent' => 'msgSent_', 'msgDel' => 'msgDel_', 'pushKey' => 'pushKey_', 'pushSub' => 'pushSub_', 'pushUnsub' => 'pushUnsub_', 'pushTest' => 'pushTest_', 'pushPull' => 'pushPull_', 'setUiFont' => 'setUiFont_',
  'lateBoard' => 'lateBoard_', 'attLog' => 'attLog_', 'behComp' => 'behComp_', 'behBoard' => 'behBoard_', 'behLog' => 'behLog_', 'behApply' => 'behApply_',
  'myWait' => 'myWait_', 'waitPrint' => 'waitPrint_', 'waitImport' => 'waitImport_', 'myClsRep' => 'myClsRep_', 'waitAck' => 'waitAck_', 'pledgeSave' => 'pledgeSave_', 'sinfo' => 'sinfo_', 'sinfoList' => 'sinfoList_', 'sinfoReopen' => 'sinfoReopen_', 'sinfoSave' => 'sinfoSave_', 'sinfoFile' => 'sinfoFile_', 'snoteAdd' => 'snoteAdd_', 'snoteDel' => 'snoteDel_', 'sinfoOpen' => 'sinfoOpen_', 'sinfoImport' => 'sinfoImport_', 'pledgeDel' => 'pledgeDel_', 'wipeData' => 'wipeData_', 'periodUnex' => 'periodUnex_', 'todayList' => 'todayList_',
  'madPing' => 'madPing_', 'madPush' => 'madPush_', 'madPull' => 'madPull_', 'madUnlink' => 'madUnlink_', 'madLog' => 'madLog_', 'madRepair' => 'madRepair_', 'madRoster' => 'madRoster_', 'madLink' => 'madLink_', 'madStudents' => 'madStudents_', 'madWait' => 'madWait_', 'madCmp' => 'madCmp_',
];

function api($token, $action, $p) {
  global $ACTIONS;
  resetCache_();
  try {
    $p = is_array($p) ? $p : [];
    if (propGet_('schemaV') !== SCHEMA_V) {
      ensureSchema_();
      withLock_(function () { // طلب واحد فقط يرقّي؛ البقية تنتظر ثم تجد الترقية تمت
        if (propGet_('schemaV') === SCHEMA_V) return;
        backupAll_('before-upgrade'); rehashAll_(); propSet_('schemaV', SCHEMA_V);
      });
    }
    if ($action === 'loginNames') return loginNames_();
    if ($action === 'login') return sessOut_(login_($p));
    if ($token === 'c') $token = sessGet_();
    if ($action === 'madLogin') return madLogin_($p);
    // صفحة ولي الأمر العامة (بيانات الطالب) بلا دخول
    if ($action === 'pfLookup') return pfLookup_($p);
    if ($action === 'pfSubmit') return pfSubmit_($p);
    $isKey = is_string($token) && strpos($token, 'gk_') === 0;
    if ($isKey && !in_array($action, MAD_ACTIONS, true)) return ['error' => 'هذه الميزة غير متاحة في تطبيق الغياب بعد (يحتاج تحديثاً)'];
    if (!$isKey && in_array($action, MAD_ACTIONS, true) && $action !== 'madPing') return ['error' => 'هذا الإجراء لإضافة مدرستي فقط'];
    $user = $isKey ? madAuth_($token) : auth_($token);
    if (!$user) return ['error' => 'AUTH'];
    if ($action !== 'bootstrap' && $action !== 'changePassword' && empty(pwDone_()[$user->username])) return ['error' => 'يجب تغيير الرقم السري أولاً'];
    if ($user->role === 'teacher' && in_array($action, ['alerts', 'report', 'weekly', 'home', 'dash', 'heatList', 'student', 'studentRecord', 'classDaily', 'lateList', 'badges'], true)) return ['error' => 'غير مصرح لدور المعلم'];
    if ($action === 'logout') { kvDel_('t_' . $token); sessSet_(''); return ['ok' => true]; }
    onlineTouch_($user);
    $fn = $ACTIONS[$action] ?? null;
    if (!$fn) return ['error' => 'إجراء غير معروف'];
    $sweep = function () { try { behRefSweep_(); } catch (Throwable $e) { error_log('[ghiyab] behRefSweep: ' . $e->getMessage()); } };
    try { fdSweep_(); } catch (Throwable $e) { error_log('[ghiyab] fdSweep: ' . $e->getMessage()); }
    try { revertConvOnce_(); } catch (Throwable $e) { error_log('[ghiyab] revertConv: ' . $e->getMessage()); }
    $sweep();
    $snap = null; if (!in_array($action, ['backupRestore', 'wipeData'], true)) try { $snap = pushSnap_(); } catch (Throwable $e) {}
    $out = $fn($user, $p);
    if ($action === 'changePassword') $out = sessOut_($out);
    if ($action === 'bootstrap' && !$isKey && $token !== sessGet_()) { sessSet_($token); $out['tok'] = 'c'; } // جلسة قديمة في localStorage تنتقل إلى cookie
    if (in_array($action, ['quickRef', 'addAction', 'behViol'], true)) $sweep();
    if ($snap) { try { pushDiff_($snap); } catch (Throwable $e) { error_log('[ghiyab] pushDiff: ' . $e->getMessage()); } }
    return $out;
  } catch (Throwable $e) {
    if (!($e instanceof Exception) || $e instanceof PDOException || $e instanceof ErrorException) error_log('[ghiyab] ' . $action . ': ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
    $msg = $e instanceof PDOException ? 'خطأ في قاعدة البيانات، حاول مرة أخرى' : (($e instanceof Error || $e instanceof ErrorException) ? 'حدث خطأ غير متوقع، حاول مرة أخرى' : $e->getMessage());
    return ['error' => $msg];
  }
}

/* أرقام JavaScript: 5.0 تُكتب 5، و NaN/Infinity تُكتب null */
function jsonish_($v) {
  if (is_float($v)) { if (is_nan($v) || is_infinite($v)) return null; return ($v == floor($v) && abs($v) < 9007199254740992) ? (int)$v : $v; }
  if (is_array($v)) { foreach ($v as $k => $x) $v[$k] = jsonish_($x); return $v; }
  if ($v instanceof stdClass) { $o = new stdClass; foreach ($v as $k => $x) $o->$k = jsonish_($x); return $o; }
  return $v;
}

if (php_sapi_name() !== 'cli' || !empty($GLOBALS['GHIYAB_SERVE'])) {
  header('Content-Type: application/json; charset=utf-8');
  header('Cache-Control: no-store');
  header_remove('X-Powered-By');
  header('X-Content-Type-Options: nosniff');
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); echo '{"error":"POST only"}'; exit; }
  $in = json_decode(file_get_contents('php://input'), true);
  if (!is_array($in)) { echo '{"error":"طلب غير صالح"}'; exit; }
  $res = api(isset($in['token']) ? (string)$in['token'] : '', (string)($in['action'] ?? ''), $in['p'] ?? []);
  header('Server-Timing: app;dur=' . round((microtime(true) - $__t0) * 1000));
  $out = json_encode(jsonish_($res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
  if (strlen($out) > 2048 && strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false && !ini_get('zlib.output_compression')) { header('Content-Encoding: gzip'); $out = gzencode($out, 5); }
  echo $out;
}
