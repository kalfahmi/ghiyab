/* جسر الغياب: يتصل بتطبيق الغياب نيابة عن صفحة مدرستي (لا يحفظ كلمات مرور، فقط مفتاح ربط) */
const DEF_BASE = 'https://kalfahmi.com/ghiyab';

async function cfg() {
  const c = await chrome.storage.local.get(['base', 'key', 'name']);
  return { base: (c.base || DEF_BASE).replace(/\/+$/, ''), key: c.key || '', name: c.name || '' };
}
async function call(action, p, token) {
  const c = await cfg();
  const r = await fetch(c.base + '/api/api.php', {
    method: 'POST', headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ token: token === undefined ? c.key : token, action, p: p || {} })
  });
  if (!r.ok) throw new Error('تعذر الاتصال بتطبيق الغياب (' + r.status + ')');
  return r.json();
}
chrome.runtime.onMessage.addListener((m, _s, send) => {
  (async () => {
    try {
      if (m.type === 'login') {
        if (m.base) await chrome.storage.local.set({ base: m.base });
        const r = await call('madLogin', { u: m.u, p: m.pw, dev: navigator.userAgent.slice(0, 80) }, '');
        if (r.error) return send({ error: r.error });
        await chrome.storage.local.set({ key: r.key, name: r.name });
        return send({ ok: true, name: r.name });
      }
      if (m.type === 'logout') {
        try { await call('madUnlink', {}); } catch (e) {}
        await chrome.storage.local.remove(['key', 'name']);
        return send({ ok: true });
      }
      if (m.type === 'names') { if (m.base) await chrome.storage.local.set({ base: m.base }); const r = await call('loginNames', {}, ''); return send(Array.isArray(r) ? { list: r } : { error: r.error || 'تعذر جلب الأسماء' }); }
      if (m.type === 'status') { const c = await cfg(); return send({ linked: !!c.key, name: c.name, base: c.base }); }
      if (m.type === 'api') {
        const c = await cfg();
        if (!c.key) return send({ error: 'الإضافة غير مربوطة بحسابك في تطبيق الغياب – اضغط أيقونة الإضافة وسجّل الدخول' });
        const r = await call(m.action, m.p);
        if (r.error === 'AUTH') { await chrome.storage.local.remove(['key', 'name']); return send({ error: 'انتهى الربط – سجّل الدخول من أيقونة الإضافة مرة أخرى' }); }
        return send(r);
      }
      send({ error: 'طلب غير معروف' });
    } catch (e) { send({ error: e.message || String(e) }); }
  })();
  return true;
});
