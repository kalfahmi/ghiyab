// يحفظ واجهة التطبيق فقط للفتح السريع — البيانات تأتي دائماً من الخادم (api/)
const CACHE = 'absence-shell-v4';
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

// الإشعارات: تصل بلا محتوى، فيسحب التطبيق نصها من الخادم
const api = (tok, action) => fetch(new URL('api/api.php', self.registration.scope).href, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ token: tok, action, p: {} }) }).then(x => x.json());
self.addEventListener('push', e => {
  e.waitUntil((async () => {
    let items = [];
    try {
      const c = await caches.open(AUTH); const r = await c.match(new URL('__tok', self.registration.scope).href);
      const tok = r && await r.text();
      if (tok) {
        const q = await api(tok, 'pushPull');
        if (q && q.list && q.list.length) items = q.list;
        else { const j = await api(tok, 'msgUnread'); if (j && j.list && j.list.length) { const m = j.list[0]; items = [{ title: '✉️ من: ' + m.from, body: m.text + (j.n > 1 ? '\n(+' + (j.n - 1) + ' رسائل أخرى غير مقروءة)' : ''), page: 'msgs', tag: 'ghiyab-msg' }]; } }
      }
    } catch (_) {}
    if (!items.length) items = [{ title: '🔔 تطبيق الغياب اليومي', body: 'لديك إشعار جديد', page: 'msgs', tag: 'ghiyab' }];
    for (const it of items) await self.registration.showNotification(it.title, { body: it.body, icon: './icon-192.png', badge: './icon-192.png', tag: it.tag || 'ghiyab', renotify: true, dir: 'rtl', lang: 'ar', data: { page: it.page || 'msgs' } });
  })());
});
self.addEventListener('notificationclick', e => {
  e.notification.close(); const pg = (e.notification.data && e.notification.data.page) || 'msgs';
  e.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(L => {
    for (const c of L) if ('focus' in c) { c.postMessage({ go: pg }); return c.focus(); }
    return self.clients.openWindow('./?p=' + encodeURIComponent(pg));
  }));
});
