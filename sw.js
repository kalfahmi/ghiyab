// يحفظ واجهة التطبيق فقط للفتح السريع — البيانات تأتي دائماً من الخادم (api/)
const CACHE = 'absence-shell-v3';
const AUTH = 'ghiyab-auth';
const SHELL = ['./', './index.html', './manifest.json',
  './icon-192.png', './icon-512.png', './apple-touch-icon.png', './favicon-32.png'];
self.addEventListener('install', e => {
  e.waitUntil(caches.open(CACHE).then(c => c.addAll(SHELL)).then(() => self.skipWaiting()));
});
self.addEventListener('activate', e => {
  e.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE && k !== AUTH).map(k => caches.delete(k))))
    .then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
  const url = new URL(e.request.url);
  if (e.request.method !== 'GET' || url.origin !== location.origin || url.pathname.includes('/api/')) return;
  e.respondWith(fetch(e.request).then(r => {
    if (r.ok) { const copy = r.clone(); caches.open(CACHE).then(c => c.put(e.request, copy)); }
    return r;
  }).catch(() => caches.match(e.request).then(r => r || caches.match('./index.html'))));
});

// إشعارات رسائل الإدارة: الإشعار يصل بلا محتوى، فيجلب التطبيق آخر رسالة غير مقروءة
self.addEventListener('push', e => {
  e.waitUntil((async () => {
    let title = '✉️ رسالة من الإدارة', body = 'لديك رسالة جديدة في تطبيق الغياب اليومي';
    try {
      const c = await caches.open(AUTH); const r = await c.match(new URL('__tok', self.registration.scope).href);
      const tok = r && await r.text();
      if (tok) {
        const j = await fetch(new URL('api/api.php', self.registration.scope).href, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token: tok, action: 'msgUnread', p: {} }) }).then(x => x.json());
        if (j && j.list && j.list.length) { const m = j.list[0]; title = '✉️ من: ' + m.from; body = m.text + (j.n > 1 ? '\n(+' + (j.n - 1) + ' رسائل أخرى غير مقروءة)' : ''); }
      }
    } catch (_) {}
    await self.registration.showNotification(title, { body, icon: './icon-192.png', badge: './icon-192.png', tag: 'ghiyab-msg', renotify: true, dir: 'rtl', lang: 'ar', data: { url: './?p=msgs' } });
  })());
});
self.addEventListener('notificationclick', e => {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(L => {
    for (const c of L) if ('focus' in c) { c.postMessage({ go: 'msgs' }); return c.focus(); }
    return self.clients.openWindow('./?p=msgs');
  }));
});
