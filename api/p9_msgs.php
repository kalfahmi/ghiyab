<?php
/* رسائل الإدارة: يرسلها المسؤول أو المدير أو الوكيل لأي مستخدم، ويرى المرسل من قرأها */
function msgCanSend_($u) { return isMgr_($u); }
function msgSeeAll_($u) { return $u->role === 'admin' || $u->role === 'principal'; }
function msgTargets_($u, $p) {
  if (!msgCanSend_($u)) err_('الإرسال للمسؤول والمدير والوكيل فقط');
  $L = [];
  foreach (read_('Users') as $x) {
    if ($x->active === '0' || $x->username === $u->username || !truthy_($x->username)) continue;
    $L[] = ['u' => $x->username, 'name' => sn_($x->name), 'role' => $x->role, 'roleName' => roleName_($x)];
  }
  usort($L, function ($a, $b) { return localeCmp_($a['name'], $b['name']); });
  return ['users' => $L];
}
function msgSend_($u, $p) {
  if (!msgCanSend_($u)) err_('الإرسال للمسؤول والمدير والوكيل فقط');
  $text = trim(str_($p['text'] ?? ''));
  if ($text === '') err_('اكتب نص الرسالة');
  if (mb_strlen($text) > 1500) err_('الرسالة طويلة (الحد 1500 حرف)');
  $valid = []; foreach (read_('Users') as $x) if ($x->active !== '0') $valid[$x->username] = 1;
  $to = [];
  foreach ((array)($p['to'] ?? []) as $t) { $t = str_($t); if (isset($valid[$t]) && $t !== $u->username) $to[$t] = 1; }
  if (!$to) err_('اختر مستلماً واحداً على الأقل');
  return withLock_(function () use ($u, $to, $text) {
    $gid = substr(uuid_(), 0, 12); $at = now_(); $rows = [];
    foreach (array_keys($to) as $t) $rows[] = toRow_('Messages', ['id' => substr(uuid_(), 0, 12), 'gid' => $gid, 'at' => $at, 'sender' => $u->username, 'toUser' => $t, 'text' => $text, 'readAt' => '']);
    append_('Messages', $rows);
    return ['ok' => true, 'sent' => count($rows), 'gid' => $gid];
  });
}
function msgMine_($u) {
  $names = userNames_(); $out = [];
  foreach (read_('Messages') as $m) if ($m->toUser === $u->username) $out[] = ['id' => $m->id, 'at' => $m->at, 'from' => $names[$m->sender] ?? $m->sender, 'text' => $m->text, 'readAt' => $m->readAt];
  usort($out, function ($a, $b) { return strcmp($b['at'], $a['at']); });
  return $out;
}
function msgInbox_($u, $p) {
  return ['list' => array_slice(msgMine_($u), 0, 200), 'canSend' => msgCanSend_($u)];
}
function msgUnread_($u, $p) {
  $l = array_values(array_filter(msgMine_($u), function ($m) { return $m['readAt'] === ''; }));
  return ['n' => count($l), 'list' => array_slice($l, 0, 20)];
}
function msgRead_($u, $p) {
  $ids = []; foreach ((array)($p['ids'] ?? []) as $i) $ids[str_($i)] = 1;
  $all = truthy_($p['all'] ?? '');
  return withLock_(function () use ($u, $ids, $all) {
    $L = read_('Messages'); $n = 0; $at = now_();
    foreach ($L as $m) if ($m->toUser === $u->username && $m->readAt === '' && ($all || isset($ids[$m->id]))) { $m->readAt = $at; $n++; }
    if ($n) rewrite_('Messages', $L);
    return ['ok' => true, 'read' => $n];
  });
}
function msgSent_($u, $p) {
  if (!msgCanSend_($u)) err_('للمسؤول والمدير والوكيل فقط');
  $names = userNames_(); $all = msgSeeAll_($u); $G = [];
  foreach (read_('Messages') as $m) {
    if (!$all && $m->sender !== $u->username) continue;
    if (!isset($G[$m->gid])) $G[$m->gid] = ['gid' => $m->gid, 'at' => $m->at, 'from' => $names[$m->sender] ?? $m->sender, 'mine' => $m->sender === $u->username, 'text' => $m->text, 'to' => []];
    $G[$m->gid]['to'][] = ['name' => $names[$m->toUser] ?? $m->toUser, 'readAt' => $m->readAt];
  }
  $L = array_values($G);
  foreach ($L as &$g) { $g['read'] = count(array_filter($g['to'], function ($t) { return $t['readAt'] !== ''; })); $g['total'] = count($g['to']); $g['canDel'] = $g['mine'] || $u->role === 'admin'; }
  unset($g);
  usort($L, function ($a, $b) { return strcmp($b['at'], $a['at']); });
  return ['list' => array_slice($L, 0, 150)];
}
function msgDel_($u, $p) {
  if (!msgCanSend_($u)) err_('للمسؤول والمدير والوكيل فقط');
  $gid = str_($p['gid'] ?? '');
  return withLock_(function () use ($u, $gid) {
    $L = read_('Messages'); $keep = []; $n = 0;
    foreach ($L as $m) { if ($m->gid === $gid && ($m->sender === $u->username || $u->role === 'admin')) { $n++; continue; } $keep[] = $m; }
    if (!$n) err_('الرسالة غير موجودة أو لا تملك حذفها');
    rewrite_('Messages', $keep);
    return ['ok' => true, 'deleted' => $n];
  });
}
