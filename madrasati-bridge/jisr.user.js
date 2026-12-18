// ==UserScript==
// @name         جسر الغياب – مدرستي (للجوال والآيباد)
// @namespace    https://kalfahmi.com/ghiyab
// @version      0.2.0
// @description  يرصد المعلم في موقع مدرستي، وتنتقل نسخة من الرصد لتطبيق الغياب عند «حفظ». لا يحفظ كلمات مرور.
// @match        https://schools.madrasati.sa/SchoolSchedule/Schedule/ManageLecture*
// @grant        GM.xmlHttpRequest
// @grant        GM.getValue
// @grant        GM.setValue
// @grant        GM.deleteValue
// @connect      kalfahmi.com
// @inject-into  content
// @run-at       document-idle
// @downloadURL  https://kalfahmi.com/ghiyab/madrasati-bridge/jisr.user.js
// @updateURL    https://kalfahmi.com/ghiyab/madrasati-bridge/jisr.user.js
// ==/UserScript==
/* جسر الغياب – يعمل في صفحة «إدارة الحصص» بمنصة مدرستي.
 * - عند ضغط المعلم «حفظ» يقرأ الرصد من الصفحة ويرسل نسخة لتطبيق الغياب (لا يغيّر ما يُرسل لمدرستي).
 * - زر «تعبئة من تطبيق الغياب» يختار حاضر/غائب في الصفحة فقط، والمعلم يراجع ثم يضغط «حفظ» بنفسه.
 * - زر ⏱ بجانب كل طالب = متأخر في تطبيق الغياب فقط (مدرستي لا تسجل التأخر عن الحصة). */
(() => {
  const st = document.createElement('style'); st.textContent = '.gh-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 12px;padding:10px 14px;border:1px solid #0E8C8C;border-radius:10px;background:#eef8f8;font-size:14px;direction:rtl}\n.gh-bar b{color:#0E8C8C}\n.gh-bar button{border:0;border-radius:8px;padding:6px 12px;background:#0E8C8C;color:#fff;cursor:pointer;font:inherit}\n.gh-msg{color:#334}\n.gh-msg.ok{color:#11753a;font-weight:600}.gh-msg.err{color:#b3261e;font-weight:600}.gh-msg.warn{color:#9a6700;font-weight:600}\n.gh-late{display:inline-block;margin-inline-start:8px;padding:3px 9px;border:1px dashed #9a6700;border-radius:8px;color:#9a6700;font-size:12px;cursor:pointer;user-select:none;vertical-align:middle}\n.gh-late.on{background:#9a6700;color:#fff;border-style:solid}\n.gh-link{display:flex;flex-wrap:wrap;gap:6px;width:100%}.gh-link select,.gh-link input{flex:1 1 160px;padding:7px;border:1px solid #9bb;border-radius:8px;font:inherit;font-size:16px}\n'; document.head.appendChild(st);
  const FORM = 'form#UpdateAttendStudents';
  const VAL = { P: '0', A: '12', L: '34' };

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
  function ctx(form) {
    const q = new URLSearchParams(location.search);
    const date = (form.querySelector('input[name="studentAttendDate"]') || {}).value || '';
    const txt = (document.querySelector('main') || document.body).innerText || '';
    const m = txt.match(/(?:أول|ثاني|ثالث|رابع|خامس|سادس)\s*\d+/);
    return { date, period: Number(q.get('lectureId') || 0), classroomId: q.get('classroomId') || '', className: m ? m[0] : '' };
  }
  function rowStatus(tr) {
    const on = tr.querySelector('input[name^="Attend["]:checked');
    const v = on ? on.value : '0';
    if (v === VAL.A) {
      const ex = tr.querySelector('input[name$=".AttendStatusId"][value="1"]:checked');
      return ex ? 'AE' : 'A';
    }
    if (v === VAL.L) return 'L';
    return tr.dataset.ghLate === '1' ? 'L' : 'P';
  }
  function rows(form, withSt) {
    return [...form.querySelectorAll('tr.attend-row')].map(tr => {
      const r = { mid: tr.dataset.studentId || '', name: (tr.dataset.studentName || tr.cells[0]?.innerText || '').trim() };
      if (withSt) r.st = rowStatus(tr);
      return r;
    }).filter(r => r.name);
  }

  function say(bar, msg, kind) {
    const s = bar.querySelector('.gh-msg');
    s.textContent = msg; s.className = 'gh-msg ' + (kind || '');
  }

  function lateBtns(form) {
    form.querySelectorAll('tr.attend-row').forEach(tr => {
      if (tr.querySelector('.gh-late')) return;
      const cell = tr.cells[1]; if (!cell) return;
      const b = document.createElement('span');
      b.className = 'gh-late'; b.title = 'متأخر عن الحصة (يُسجل في تطبيق الغياب فقط)'; b.textContent = '⏱ متأخر';
      b.addEventListener('click', () => {
        const on = tr.dataset.ghLate !== '1';
        tr.dataset.ghLate = on ? '1' : '';
        b.classList.toggle('on', on);
        if (on) { const p = tr.querySelector(`input[name^="Attend["][value="${VAL.P}"]`); if (p && !p.checked) p.click(); }
      });
      cell.appendChild(b);
    });
  }
  function setLate(tr, on) {
    tr.dataset.ghLate = on ? '1' : '';
    const b = tr.querySelector('.gh-late'); if (b) b.classList.toggle('on', !!on);
  }

  async function fill(form, bar) {
    say(bar, 'جارٍ جلب الرصد من تطبيق الغياب…');
    const r = await api('madPull', { ...ctx(form), rows: rows(form, false) });
    if (r.error) return say(bar, r.error, 'err');
    const by = {}; r.rows.forEach(x => by[x.mid] = x.st);
    let a = 0, l = 0;
    form.querySelectorAll('tr.attend-row').forEach(tr => {
      const st = by[tr.dataset.studentId || ''];
      if (!st) return;
      const absent = st === 'A' || st === 'E';
      const radio = tr.querySelector(`input[name^="Attend["][value="${absent ? VAL.A : VAL.P}"]`);
      if (radio && !radio.checked) radio.click();
      if (absent) {
        const want = st === 'E' ? '1' : '2';
        const ex = tr.querySelector(`input[name$=".AttendStatusId"][value="${want}"]`);
        if (ex && !ex.checked) ex.click();
        a++;
      }
      setLate(tr, st === 'L'); if (st === 'L') l++;
    });
    const src = r.recorded ? 'من رصد الحصة في التطبيق' : 'من الغياب اليومي (لم تُرصد الحصة في التطبيق بعد)';
    let msg = `تمت التعبئة ${src}: غائب ${a}` + (l ? `، متأخر ${l}` : '') + ' – راجع ثم اضغط «حفظ».';
    if (r.unmatched && r.unmatched.length) msg += ' لم يُعرف: ' + r.unmatched.join('، ');
    say(bar, msg, 'ok');
  }

  async function push(form, bar) {
    const p = { ...ctx(form), rows: rows(form, true) };
    say(bar, 'جارٍ نسخ الرصد إلى تطبيق الغياب…');
    const r = await api('madPush', p);
    if (r.error) return say(bar, '✗ لم يُنسخ للتطبيق: ' + r.error, 'err');
    if (r.skipped) return say(bar, r.skipped, 'warn');
    let msg = `✓ وصل لتطبيق الغياب (فصل ${r.label}): غائب ${r.absent}` + (r.late ? `، متأخر ${r.late}` : '');
    if (r.unmatched && r.unmatched.length) msg += ' – لم يُعرف: ' + r.unmatched.join('، ');
    say(bar, msg, r.unmatched && r.unmatched.length ? 'warn' : 'ok');
  }

  function attach(form) {
    if (form.dataset.ghBridge) return;
    form.dataset.ghBridge = '1';
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>تطبيق الغياب</b><button type="button" class="gh-fill">تعبئة من تطبيق الغياب</button><span class="gh-msg">يُنسخ رصدك للتطبيق تلقائياً عند ضغط «حفظ».</span>';
    form.parentNode.insertBefore(bar, form);
    bar.querySelector('.gh-fill').addEventListener('click', () => fill(form, bar));
    lateBtns(form);
    let last = 0;
    const onSave = () => { const t = Date.now(); if (t - last < 1500) return; last = t; push(form, bar); };
    form.addEventListener('submit', onSave, true);
    form.addEventListener('click', e => {
      const b = e.target.closest('button, input[type=submit], a');
      if (b && /حفظ/.test(b.innerText || b.value || '')) onSave();
    }, true);
    api('madPing', {}).then(r => { if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); } });
  }

  const scan = () => { const f = document.querySelector(FORM); if (f) { attach(f); lateBtns(f); } };
  new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
  scan();
})();
