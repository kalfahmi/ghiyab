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
  $out = withLock_(function () use ($u, $to, $text) {
    $gid = substr(uuid_(), 0, 12); $at = now_(); $rows = [];
    foreach (array_keys($to) as $t) $rows[] = toRow_('Messages', ['id' => substr(uuid_(), 0, 12), 'gid' => $gid, 'at' => $at, 'sender' => $u->username, 'toUser' => $t, 'text' => $text, 'readAt' => '']);
    append_('Messages', $rows);
    return ['ok' => true, 'sent' => count($rows), 'gid' => $gid];
  });
  try { $out['pushed'] = pushNotify_(array_keys($to), '✉️ من: ' . (userNames_()[$u->username] ?? $u->username), mb_substr($text, 0, 300), 'msgs'); } catch (Throwable $e) { error_log('[ghiyab] push: ' . $e->getMessage()); }
  return $out;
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

/* ---------- إشعارات الجوال (Web Push بدون محتوى مشفّر: الجهاز يجلب الرسالة بنفسه) ---------- */
function b64u_($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function vapid_() {
  $pem = propGet_('vapidPem');
  if (!$pem) {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$k || !openssl_pkey_export($k, $pem)) err_('تعذّر إنشاء مفاتيح الإشعارات');
    propSet_('vapidPem', $pem);
  }
  $k = openssl_pkey_get_private($pem); $d = openssl_pkey_get_details($k);
  $pub = "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
  return [$k, b64u_($pub)];
}
function derToRaw_($der) {
  $o = 2; $out = '';
  for ($i = 0; $i < 2; $i++) { $o++; $len = ord($der[$o]); $o++; $v = ltrim(substr($der, $o, $len), "\0"); $o += $len; $out .= str_pad($v, 32, "\0", STR_PAD_LEFT); }
  return $out;
}
function vapidJwt_($aud, $k) {
  $h = b64u_(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
  $p = b64u_(json_encode(['aud' => $aud, 'exp' => time() + 43200, 'sub' => 'https://kalfahmi.com/ghiyab/']));
  openssl_sign("$h.$p", $der, $k, OPENSSL_ALGO_SHA256);
  return "$h.$p." . b64u_(derToRaw_($der));
}
function pushHostOk_($url) {
  $p = parse_url($url);
  if (($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return false;
  return (bool)preg_match('/(^|\.)(fcm\.googleapis\.com|push\.services\.mozilla\.com|notify\.windows\.com|push\.apple\.com)$/i', $p['host']);
}
function pushKey_($u, $p) { return ['key' => vapid_()[1]]; }
function pushSub_($u, $p) {
  $s = (array)($p['sub'] ?? []); $ep = str_($s['endpoint'] ?? ''); $keys = (array)($s['keys'] ?? []);
  if (!pushHostOk_($ep)) err_('عنوان الإشعارات غير مدعوم');
  return withLock_(function () use ($u, $ep, $keys) {
    $L = array_values(array_filter(read_('PushSubs'), function ($x) use ($ep) { return $x->endpoint !== $ep; }));
    $L[] = (object)['username' => $u->username, 'endpoint' => $ep, 'p256dh' => str_($keys['p256dh'] ?? ''), 'auth' => str_($keys['auth'] ?? ''), 'at' => now_(), 'ua' => substr(str_($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200)];
    rewrite_('PushSubs', $L);
    return ['ok' => true];
  });
}
function pushUnsub_($u, $p) {
  $ep = str_($p['endpoint'] ?? '');
  return withLock_(function () use ($u, $ep) {
    $L = read_('PushSubs'); $K = array_values(array_filter($L, function ($x) use ($ep, $u) { return !($x->endpoint === $ep && $x->username === $u->username); }));
    if (count($K) !== count($L)) rewrite_('PushSubs', $K);
    return ['ok' => true];
  });
}
function pushTest_($u, $p) {
  pushQueue_([$u->username], '🔔 إشعار تجريبي', 'الإشعارات تعمل على هذا الجهاز', 'msgs');
  $mine = array_values(array_filter(read_('PushSubs'), function ($x) use ($u) { return $x->username === $u->username; }));
  $ep = str_($p['endpoint'] ?? ''); $diag = [];
  $sent = pushTo_([$u->username], $diag);
  return ['sent' => $sent, 'subs' => count($mine), 'thisDevice' => $ep !== '' && count(array_filter($mine, function ($x) use ($ep) { return $x->endpoint === $ep; })) > 0, 'diag' => $diag];
}
function pushTo_($users, &$diag = null) {
  $want = array_flip($users); $subs = array_values(array_filter(read_('PushSubs'), function ($x) use ($want) { return isset($want[$x->username]) && pushHostOk_($x->endpoint); }));
  if (!$subs || !function_exists('curl_multi_init')) return 0;
  [$k, $pub] = vapid_(); $jwt = []; $mh = curl_multi_init(); $hs = [];
  foreach ($subs as $i => $s) {
    $pp = parse_url($s->endpoint); $aud = 'https://' . $pp['host'];
    if (!isset($jwt[$aud])) $jwt[$aud] = vapidJwt_($aud, $k);
    $ch = curl_init($s->endpoint);
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: high', 'Content-Length: 0', 'Authorization: vapid t=' . $jwt[$aud] . ', k=' . $pub]]);
    curl_multi_add_handle($mh, $ch); $hs[$i] = $ch;
  }
  do { $st = curl_multi_exec($mh, $run); if ($run) curl_multi_select($mh, 1); } while ($run && $st === CURLM_OK);
  $ok = 0; $dead = [];
  foreach ($hs as $i => $ch) {
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (is_array($diag)) $diag[] = ['host' => parse_url($subs[$i]->endpoint, PHP_URL_HOST), 'code' => $code, 'err' => curl_error($ch), 'body' => substr((string)curl_multi_getcontent($ch), 0, 300)];
    if ($code >= 200 && $code < 300) $ok++; elseif ($code === 404 || $code === 410) $dead[$subs[$i]->endpoint] = 1;
    elseif ($code) error_log('[ghiyab] push ' . $code . ' ' . substr((string)curl_multi_getcontent($ch), 0, 200));
    curl_multi_remove_handle($mh, $ch); curl_close($ch);
  }
  curl_multi_close($mh);
  if ($dead) withLock_(function () use ($dead) { rewrite_('PushSubs', array_values(array_filter(read_('PushSubs'), function ($x) use ($dead) { return !isset($dead[$x->endpoint]); }))); });
  return $ok;
}

/* طابور الإشعارات: يُحفظ النص في الخادم، والجهاز يسحبه عند وصول الإشعار */
function pushQueue_($users, $title, $body, $page) {
  if (!$users) return;
  $at = now_(); $rows = [];
  foreach (array_unique($users) as $x) $rows[] = toRow_('PushQ', ['id' => substr(uuid_(), 0, 10), 'username' => $x, 'at' => $at, 'title' => $title, 'body' => $body, 'page' => $page, 'sent' => '']);
  $old = date('Y-m-d', strtotime(today_() . ' -2 day'));
  $L = read_('PushQ');
  if ($L && strcmp(substr($L[0]->at, 0, 10), $old) < 0) { withLock_(function () use ($old) { rewrite_('PushQ', array_values(array_filter(read_('PushQ'), function ($q) use ($old) { return strcmp(substr($q->at, 0, 10), $old) >= 0; }))); }); }
  append_('PushQ', $rows);
}
function pushNotify_($users, $title, $body, $page) {
  $users = array_values(array_unique(array_filter($users)));
  if (!$users) return 0;
  pushQueue_($users, $title, $body, $page);
  return pushTo_($users);
}
function pushPull_($u, $p) {
  return withLock_(function () use ($u) {
    $L = read_('PushQ'); $out = []; $ch = false;
    foreach ($L as $q) if ($q->username === $u->username && $q->sent === '') { $q->sent = now_(); $ch = true; $out[] = ['title' => $q->title, 'body' => $q->body, 'page' => $q->page, 'tag' => $q->id]; }
    if ($ch) rewrite_('PushQ', $L);
    return ['list' => array_slice(array_reverse($out), 0, 4)];
  });
}
/* رصد الأحداث الجديدة (إحالات، حصص انتظار) بالمقارنة قبل الإجراء وبعده */
function pushSnap_() {
  $r = []; foreach (read_('Referrals') as $x) $r[$x->id] = 1;
  $s = []; foreach (read_('Substitutes') as $x) if (truthy_($x->sub)) $s[$x->date . '|' . $x->period . '|' . $x->classKey . '|' . $x->sub] = 1;
  return ['r' => $r, 's' => $s];
}
function pushDiff_($snap) {
  $users = null; $names = userNames_(); $sm = studentMap_();
  foreach (read_('Referrals') as $r) {
    if (isset($snap['r'][$r->id]) || $r->status !== 'open') continue;
    if ($users === null) $users = af_(read_('Users'), function ($x) { return $x->active !== '0' && ($x->role === 'deputy' || $x->role === 'counselor'); });
    $to = []; foreach ($users as $x) if ($x->role === $r->target && canHandleRef_($x, $r)) $to[] = $x->username;
    $st = $sm[$r->studentId] ?? null;
    $body = ($st ? $st->name . ' – ' . classInfo_($st->classKey)['label'] : 'طالب') . "\n" . 'السبب: ' . mb_substr(refNote_($r->reason) ?: '—', 0, 160) . "\n" . 'من: ' . ($names[$r->by] ?? $r->by);
    pushNotify_($to, $r->target === 'deputy' ? '📨 إحالة طالب إلى الوكيل' : '📨 إحالة طالب إلى الموجه الطلابي', $body, 'referrals');
  }
  foreach (read_('Substitutes') as $x) {
    if (!truthy_($x->sub) || strcmp($x->date, today_()) < 0) continue;
    $k = $x->date . '|' . $x->period . '|' . $x->classKey . '|' . $x->sub;
    if (isset($snap['s'][$k])) continue;
    pushNotify_([$x->sub], '📌 حصة انتظار' . ($x->date === today_() ? ' اليوم' : ' – ' . $x->date), 'الحصة ' . $x->period . ' – الفصل ' . classInfo_($x->classKey)['label'] . ' بدلاً من ' . ($names[$x->teacher] ?? $x->teacher), 'wait');
  }
}
