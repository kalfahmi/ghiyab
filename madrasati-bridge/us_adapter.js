  const BASE = 'https://kalfahmi.com/ghiyab';
  const post = (action, p, token) => new Promise(res => {
    GM.xmlHttpRequest({
      method: 'POST', url: BASE + '/api/api.php', headers: { 'Content-Type': 'application/json' },
      data: JSON.stringify({ token, action, p: p || {} }),
      onload: r => { try { res(JSON.parse(r.responseText)); } catch (e) { res({ error: 'رد غير مفهوم من تطبيق الغياب' }); } },
      onerror: () => res({ error: 'تعذر الاتصال بتطبيق الغياب' }), ontimeout: () => res({ error: 'انتهت مهلة الاتصال بتطبيق الغياب' }), timeout: 20000
    });
  });
  const api = async (action, p) => {
    const key = await GM.getValue('key', '');
    if (!key) return { error: 'الأداة غير مربوطة بحسابك في تطبيق الغياب', nolink: true };
    const r = await post(action, p, key);
    if (r && r.error === 'AUTH') { await GM.deleteValue('key'); return { error: 'انتهى الربط – اربط حسابك مرة أخرى', nolink: true }; }
    return r;
  };
  async function linkUI(bar) {
    if (bar.querySelector('.gh-link')) return;
    const box = document.createElement('div'); box.className = 'gh-link';
    box.innerHTML = '<select class="gh-u"><option value="">جارٍ تحميل الأسماء…</option></select><input class="gh-pw" type="password" placeholder="الرقم السري في تطبيق الغياب" autocomplete="current-password"><button type="button" class="gh-go">ربط</button>';
    bar.appendChild(box);
    const sel = box.querySelector('.gh-u');
    const names = await post('loginNames', {}, '');
    sel.innerHTML = '';
    if (!Array.isArray(names)) { sel.add(new Option('تعذر تحميل الأسماء', '')); return; }
    sel.add(new Option('اختر اسمك', ''));
    names.forEach(x => sel.add(new Option(x.name + (x.role ? ' – ' + x.role : ''), x.u)));
    box.querySelector('.gh-go').addEventListener('click', async () => {
      const pw = box.querySelector('.gh-pw');
      const r = await post('madLogin', { u: sel.value, p: pw.value, dev: navigator.userAgent.slice(0, 80) }, '');
      pw.value = '';
      if (r.error) return say(bar, r.error, 'err');
      await GM.setValue('key', r.key); box.remove();
      say(bar, 'تم الربط بحساب ' + r.name + ' – يُنسخ رصدك للتطبيق تلقائياً عند ضغط «حفظ».', 'ok');
    });
  }
