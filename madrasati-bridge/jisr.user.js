// ==UserScript==
// @name         Jisr Alghiyab - Madrasati bridge
// @namespace    https://kalfahmi.com/ghiyab
// @version      0.3.0
// @description  Copies period attendance saved in Madrasati to the school ghiyab app. No passwords stored.
// @match        https://schools.madrasati.sa/SchoolSchedule/Schedule/ManageLecture*
// @match        https://schools.madrasati.sa/SchoolManagmentReports/AttendFollowUp*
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
/* \u062c\u0633\u0631 \u0627\u0644\u063a\u064a\u0627\u0628 \u2013 \u064a\u0639\u0645\u0644 \u0641\u064a \u0635\u0641\u062d\u0629 \u00ab\u0625\u062f\u0627\u0631\u0629 \u0627\u0644\u062d\u0635\u0635\u00bb \u0628\u0645\u0646\u0635\u0629 \u0645\u062f\u0631\u0633\u062a\u064a.
 * - \u0639\u0646\u062f \u0636\u063a\u0637 \u0627\u0644\u0645\u0639\u0644\u0645 \u00ab\u062d\u0641\u0638\u00bb \u064a\u0642\u0631\u0623 \u0627\u0644\u0631\u0635\u062f \u0645\u0646 \u0627\u0644\u0635\u0641\u062d\u0629 \u0648\u064a\u0631\u0633\u0644 \u0646\u0633\u062e\u0629 \u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 (\u0644\u0627 \u064a\u063a\u064a\u0651\u0631 \u0645\u0627 \u064a\u064f\u0631\u0633\u0644 \u0644\u0645\u062f\u0631\u0633\u062a\u064a).
 * - \u0632\u0631 \u00ab\u062a\u0639\u0628\u0626\u0629 \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u00bb \u064a\u062e\u062a\u0627\u0631 \u062d\u0627\u0636\u0631/\u063a\u0627\u0626\u0628 \u0641\u064a \u0627\u0644\u0635\u0641\u062d\u0629 \u0641\u0642\u0637\u060c \u0648\u0627\u0644\u0645\u0639\u0644\u0645 \u064a\u0631\u0627\u062c\u0639 \u062b\u0645 \u064a\u0636\u063a\u0637 \u00ab\u062d\u0641\u0638\u00bb \u0628\u0646\u0641\u0633\u0647.
 * - \u0632\u0631 \u23f1 \u0628\u062c\u0627\u0646\u0628 \u0643\u0644 \u0637\u0627\u0644\u0628 = \u0645\u062a\u0623\u062e\u0631 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0641\u0642\u0637 (\u0645\u062f\u0631\u0633\u062a\u064a \u0644\u0627 \u062a\u0633\u062c\u0644 \u0627\u0644\u062a\u0623\u062e\u0631 \u0639\u0646 \u0627\u0644\u062d\u0635\u0629). */
(() => {
  const st = document.createElement('style'); st.textContent = ".gh-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin:0 0 12px;padding:10px 14px;border:1px solid #0E8C8C;border-radius:10px;background:#eef8f8;font-size:14px;direction:rtl}\n.gh-bar b{color:#0E8C8C}\n.gh-bar button{border:0;border-radius:8px;padding:6px 12px;background:#0E8C8C;color:#fff;cursor:pointer;font:inherit}\n.gh-msg{color:#334}\n.gh-msg.ok{color:#11753a;font-weight:600}.gh-msg.err{color:#b3261e;font-weight:600}.gh-msg.warn{color:#9a6700;font-weight:600}\n.gh-late{display:inline-block;margin-inline-start:8px;padding:3px 9px;border:1px dashed #9a6700;border-radius:8px;color:#9a6700;font-size:12px;cursor:pointer;user-select:none;vertical-align:middle}\n.gh-late.on{background:#9a6700;color:#fff;border-style:solid}\n.gh-link{display:flex;flex-wrap:wrap;gap:6px;width:100%}.gh-link select,.gh-link input{flex:1 1 160px;padding:7px;border:1px solid #9bb;border-radius:8px;font:inherit;font-size:16px}\n.gh-chip{position:fixed;bottom:8px;left:8px;z-index:99999;background:#0E8C8C;color:#fff;font:12px Tahoma,sans-serif;padding:3px 8px;border-radius:10px;opacity:.85;pointer-events:none}\n"; document.head.appendChild(st);
  const chip = document.createElement('div'); chip.className = 'gh-chip'; chip.textContent = '\u062c\u0633\u0631 \u0627\u0644\u063a\u064a\u0627\u0628 \u064a\u0639\u0645\u0644'; document.body.appendChild(chip);
  const FORM = 'form#UpdateAttendStudents';
  const VAL = { P: '0', A: '12', L: '34' };

  const BASE = 'https://kalfahmi.com/ghiyab';
  const post = (action, p, token) => new Promise(res => {
    GM.xmlHttpRequest({
      method: 'POST', url: BASE + '/api/api.php', headers: { 'Content-Type': 'application/json' },
      data: JSON.stringify({ token, action, p: p || {} }),
      onload: r => { try { res(JSON.parse(r.responseText)); } catch (e) { res({ error: '\u0631\u062f \u063a\u064a\u0631 \u0645\u0641\u0647\u0648\u0645 \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628' }); } },
      onerror: () => res({ error: '\u062a\u0639\u0630\u0631 \u0627\u0644\u0627\u062a\u0635\u0627\u0644 \u0628\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628' }), ontimeout: () => res({ error: '\u0627\u0646\u062a\u0647\u062a \u0645\u0647\u0644\u0629 \u0627\u0644\u0627\u062a\u0635\u0627\u0644 \u0628\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628' }), timeout: 20000
    });
  });
  const api = async (action, p) => {
    const key = await GM.getValue('key', '');
    if (!key) return { error: '\u0627\u0644\u0623\u062f\u0627\u0629 \u063a\u064a\u0631 \u0645\u0631\u0628\u0648\u0637\u0629 \u0628\u062d\u0633\u0627\u0628\u0643 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628', nolink: true };
    const r = await post(action, p, key);
    if (r && r.error === 'AUTH') { await GM.deleteValue('key'); return { error: '\u0627\u0646\u062a\u0647\u0649 \u0627\u0644\u0631\u0628\u0637 \u2013 \u0627\u0631\u0628\u0637 \u062d\u0633\u0627\u0628\u0643 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649', nolink: true }; }
    return r;
  };
  async function linkUI(bar) {
    if (bar.querySelector('.gh-link')) return;
    const box = document.createElement('div'); box.className = 'gh-link';
    box.innerHTML = '<select class="gh-u"><option value="">\u062c\u0627\u0631\u064d \u062a\u062d\u0645\u064a\u0644 \u0627\u0644\u0623\u0633\u0645\u0627\u0621\u2026</option></select><input class="gh-pw" type="password" placeholder="\u0627\u0644\u0631\u0642\u0645 \u0627\u0644\u0633\u0631\u064a \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628" autocomplete="current-password"><button type="button" class="gh-go">\u0631\u0628\u0637</button>';
    bar.appendChild(box);
    const sel = box.querySelector('.gh-u');
    const names = await post('loginNames', {}, '');
    sel.innerHTML = '';
    if (!Array.isArray(names)) { sel.add(new Option('\u062a\u0639\u0630\u0631 \u062a\u062d\u0645\u064a\u0644 \u0627\u0644\u0623\u0633\u0645\u0627\u0621', '')); return; }
    sel.add(new Option('\u0627\u062e\u062a\u0631 \u0627\u0633\u0645\u0643', ''));
    names.forEach(x => sel.add(new Option(x.name + (x.role ? ' \u2013 ' + x.role : ''), x.u)));
    box.querySelector('.gh-go').addEventListener('click', async () => {
      const pw = box.querySelector('.gh-pw');
      const r = await post('madLogin', { u: sel.value, p: pw.value, dev: navigator.userAgent.slice(0, 80) }, '');
      pw.value = '';
      if (r.error) return say(bar, r.error, 'err');
      await GM.setValue('key', r.key); box.remove();
      say(bar, '\u062a\u0645 \u0627\u0644\u0631\u0628\u0637 \u0628\u062d\u0633\u0627\u0628 ' + r.name + ' \u2013 \u064a\u064f\u0646\u0633\u062e \u0631\u0635\u062f\u0643 \u0644\u0644\u062a\u0637\u0628\u064a\u0642 \u062a\u0644\u0642\u0627\u0626\u064a\u0627\u064b \u0639\u0646\u062f \u0636\u063a\u0637 \u00ab\u062d\u0641\u0638\u00bb.', 'ok');
    });
  }
  function ctx(form) {
    const q = new URLSearchParams(location.search);
    const date = (form.querySelector('input[name="studentAttendDate"]') || {}).value || '';
    const txt = (document.querySelector('main') || document.body).innerText || '';
    const m = txt.match(/(?:\u0623\u0648\u0644|\u062b\u0627\u0646\u064a|\u062b\u0627\u0644\u062b|\u0631\u0627\u0628\u0639|\u062e\u0627\u0645\u0633|\u0633\u0627\u062f\u0633)\s*\d+/);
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
      b.className = 'gh-late'; b.title = '\u0645\u062a\u0623\u062e\u0631 \u0639\u0646 \u0627\u0644\u062d\u0635\u0629 (\u064a\u064f\u0633\u062c\u0644 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0641\u0642\u0637)'; b.textContent = '\u23f1 \u0645\u062a\u0623\u062e\u0631';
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
    say(bar, '\u062c\u0627\u0631\u064d \u062c\u0644\u0628 \u0627\u0644\u0631\u0635\u062f \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u2026');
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
    const src = r.recorded ? '\u0645\u0646 \u0631\u0635\u062f \u0627\u0644\u062d\u0635\u0629 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642' : '\u0645\u0646 \u0627\u0644\u063a\u064a\u0627\u0628 \u0627\u0644\u064a\u0648\u0645\u064a (\u0644\u0645 \u062a\u064f\u0631\u0635\u062f \u0627\u0644\u062d\u0635\u0629 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0628\u0639\u062f)';
    let msg = `\u062a\u0645\u062a \u0627\u0644\u062a\u0639\u0628\u0626\u0629 ${src}: \u063a\u0627\u0626\u0628 ${a}` + (l ? `\u060c \u0645\u062a\u0623\u062e\u0631 ${l}` : '') + ' \u2013 \u0631\u0627\u062c\u0639 \u062b\u0645 \u0627\u0636\u063a\u0637 \u00ab\u062d\u0641\u0638\u00bb.';
    if (r.unmatched && r.unmatched.length) msg += ' \u0644\u0645 \u064a\u064f\u0639\u0631\u0641: ' + r.unmatched.join('\u060c ');
    say(bar, msg, 'ok');
  }

  async function push(form, bar) {
    const p = { ...ctx(form), rows: rows(form, true) };
    say(bar, '\u062c\u0627\u0631\u064d \u0646\u0633\u062e \u0627\u0644\u0631\u0635\u062f \u0625\u0644\u0649 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u2026');
    const r = await api('madPush', p);
    if (r.error) return say(bar, '\u2717 \u0644\u0645 \u064a\u064f\u0646\u0633\u062e \u0644\u0644\u062a\u0637\u0628\u064a\u0642: ' + r.error, 'err');
    if (r.skipped) return say(bar, r.skipped, 'warn');
    let msg = `\u2713 \u0648\u0635\u0644 \u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 (\u0641\u0635\u0644 ${r.label}): \u063a\u0627\u0626\u0628 ${r.absent}` + (r.late ? `\u060c \u0645\u062a\u0623\u062e\u0631 ${r.late}` : '');
    if (r.unmatched && r.unmatched.length) msg += ' \u2013 \u0644\u0645 \u064a\u064f\u0639\u0631\u0641: ' + r.unmatched.join('\u060c ');
    say(bar, msg, r.unmatched && r.unmatched.length ? 'warn' : 'ok');
  }

  function attach(form) {
    if (form.dataset.ghBridge) return;
    form.dataset.ghBridge = '1';
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</b><button type="button" class="gh-fill">\u062a\u0639\u0628\u0626\u0629 \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</button><span class="gh-msg">\u064a\u064f\u0646\u0633\u062e \u0631\u0635\u062f\u0643 \u0644\u0644\u062a\u0637\u0628\u064a\u0642 \u062a\u0644\u0642\u0627\u0626\u064a\u0627\u064b \u0639\u0646\u062f \u0636\u063a\u0637 \u00ab\u062d\u0641\u0638\u00bb.</span>';
    form.parentNode.insertBefore(bar, form);
    bar.querySelector('.gh-fill').addEventListener('click', () => fill(form, bar));
    lateBtns(form);
    let last = 0;
    const onSave = () => { const t = Date.now(); if (t - last < 1500) return; last = t; push(form, bar); };
    form.addEventListener('submit', onSave, true);
    form.addEventListener('click', e => {
      const b = e.target.closest('button, input[type=submit], a');
      if (b && /\u062d\u0641\u0638/.test(b.innerText || b.value || '')) onSave();
    }, true);
    if (form.tagName !== 'FORM') say(bar, '\u0627\u0644\u0623\u062f\u0627\u0629 \u062a\u0639\u0645\u0644 \u2713 \u2013 \u0627\u0644\u062d\u0641\u0638 \u063a\u064a\u0631 \u0645\u062a\u0627\u062d \u0644\u0647\u0630\u0647 \u0627\u0644\u062d\u0635\u0629 \u0627\u0644\u0622\u0646\u060c \u0648\u0633\u064a\u064f\u0646\u0633\u062e \u0627\u0644\u0631\u0635\u062f \u062d\u064a\u0646 \u064a\u0638\u0647\u0631 \u0632\u0631 \u00ab\u062d\u0641\u0638\u00bb.', 'ok');
    api('madPing', {}).then(r => { if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); } });
  }

  const findForm = () => { const f = document.querySelector(FORM); if (f) return f; const tr = document.querySelector('tr.attend-row'); return tr ? (tr.closest('form') || tr.closest('table')) : null; };
  const scan = () => { const f = findForm(); if (f) { attach(f); lateBtns(f); } };
  if (/\/ManageLecture/i.test(location.pathname)) {
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    scan();
  }

  /* ---------- \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0645\u0646 \u062d\u0633\u0627\u0628 \u0642\u064a\u0627\u062f\u064a: \u0635\u0641\u062d\u0629 \u00ab\u062a\u0642\u0631\u064a\u0631 \u0645\u062a\u0627\u0628\u0639\u0629 \u0631\u0635\u062f \u0627\u0644\u062d\u0636\u0648\u0631 \u0648\u0627\u0644\u063a\u064a\u0627\u0628 \u0627\u0644\u064a\u0648\u0645\u064a\u00bb ----------
   * \u062a\u0642\u0631\u0623 \u0631\u0635\u062f \u0627\u0644\u064a\u0648\u0645 \u0644\u0643\u0644 \u0627\u0644\u0641\u0635\u0648\u0644 \u0648\u062a\u0631\u0633\u0644\u0647 \u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0643\u0644 10 \u062f\u0642\u0627\u0626\u0642 \u0645\u0627 \u062f\u0627\u0645\u062a \u0627\u0644\u0635\u0641\u062d\u0629 \u0645\u0641\u062a\u0648\u062d\u0629 \u0648\u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0645\u0641\u0639\u0651\u0644\u0629.
   * \u0642\u0631\u0627\u0621\u0629 \u0641\u0642\u0637: \u0644\u0627 \u062a\u0636\u063a\u0637 \u00ab\u0631\u0635\u062f \u0627\u0644\u062d\u0636\u0648\u0631\u00bb \u0648\u0644\u0627 \u00ab\u062a\u0639\u062f\u064a\u0644 \u0627\u0644\u062d\u0636\u0648\u0631\u00bb. */
  if (/\/AttendFollowUp/i.test(location.pathname)) leader();

  function leader() {
    const LS = 'ghLeader';
    const st = () => { try { return JSON.parse(localStorage.getItem(LS) || '{}'); } catch (e) { return {}; } };
    const save = o => localStorage.setItem(LS, JSON.stringify(o));
    const sleep = ms => new Promise(r => setTimeout(r, ms));
    const pad = n => String(n).padStart(2, '0');
    const today = () => { const d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    const html = async (url, post) => {
      const r = await fetch(url, { method: post ? 'POST' : 'GET', headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (!r.ok) throw new Error('\u0645\u062f\u0631\u0633\u062a\u064a \u0631\u062f\u062a \u0628\u0627\u0644\u0631\u0645\u0632 ' + r.status);
      const t = await r.text();
      if (/\/Auth/i.test(r.url)) throw new Error('\u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a \u2013 \u0633\u062c\u0651\u0644 \u0627\u0644\u062f\u062e\u0648\u0644 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649');
      try { const j = JSON.parse(t); return j.html || ''; } catch (e) { return t; }
    };
    const dom = h => new DOMParser().parseFromString(h, 'text/html');
    const stOf = s => /\u0645\u062a\u0623\u062e\u0631/.test(s) ? 'L' : /\u063a\u0627\u0626\u0628/.test(s) ? (/\u0628\u062f\u0648\u0646/.test(s) ? 'A' : (/\u0628\u0639\u0630\u0631/.test(s) ? 'AE' : 'A')) : 'P';

    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</b><button type="button" class="gh-run"></button><span class="gh-msg"></span><div class="gh-log" style="width:100%;font-size:12px;color:#556;max-height:110px;overflow:auto"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const btn = bar.querySelector('.gh-run'), log = bar.querySelector('.gh-log');
    const line = m => { const d = document.createElement('div'); d.textContent = new Date().toLocaleTimeString('ar-SA', { hour: '2-digit', minute: '2-digit' }) + ' \u2013 ' + m; log.prepend(d); while (log.children.length > 40) log.lastChild.remove(); };
    const draw = () => { const on = !!st().on; btn.textContent = on ? '\u0625\u064a\u0642\u0627\u0641 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629' : '\u062a\u0634\u063a\u064a\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629'; btn.style.background = on ? '#b3261e' : ''; };
    let timer = null, busy = false;

    async function cycle() {
      if (busy) return; busy = true;
      const S = st(); const date = today();
      if (S.date !== date) { S.date = date; S.done = {}; }
      S.done = S.done || {};
      let sent = 0, same = 0, errs = 0;
      try {
        say(bar, '\u062c\u0627\u0631\u064d \u0642\u0631\u0627\u0621\u0629 \u0631\u0635\u062f \u0627\u0644\u064a\u0648\u0645 \u0645\u0646 \u0645\u062f\u0631\u0633\u062a\u064a\u2026');
        const cells = [];
        for (let pg = 1; pg <= 6; pg++) {
          const d = dom(await html('/SchoolManagmentReports/AttendFollowUp/GetReport?reportDate=' + date + '&classRoomIds=&statuses=&teacherName=&pageNumber=' + pg, true));
          const rows = [...d.querySelectorAll('tbody tr')];
          if (!rows.length) break;
          let fresh = 0;
          rows.forEach(tr => {
            const cls = ((tr.cells[0] || {}).innerText || '').replace(/\s+/g, ' ').trim();
            [...tr.cells].slice(1).forEach(c => {
              const a = c.querySelector('a[href*="/AttendStudents/View/"]');
              if (a) { const href = a.getAttribute('href'); if (!cells.some(x => x.href === href)) { cells.push({ href, cls }); fresh++; } }
            });
          });
          if (!fresh) break;
          await sleep(300);
        }
        const now = Date.now();
        for (const c of cells) {
          const k = S.done[c.href];
          if (k && now - (k.chk || 0) < 30 * 60 * 1000) { same++; continue; }
          try {
            const vt = await html(c.href, false);
            const vd = dom(vt);
            const js = [...vd.scripts].map(x => x.textContent).join('\n');
            const v = n => (js.match(new RegExp('var\\s+' + n + '\\s*=\\s*"([^"]*)"')) || [])[1] || '';
            const txt = ((vd.querySelector('main') || vd.body).innerText || '').replace(/\s+/g, ' ');
            const ver = (txt.match(/\u0622\u062e\u0631 \u062a\u0639\u062f\u064a\u0644 \u0639\u0644\u0649 \u0627\u0644\u062d\u0635\u0629:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [\u0635\u0645])/) || [])[1] || (txt.match(/\u0627\u0644\u0631\u0635\u062f \u0627\u0644\u0623\u0648\u0644\u064a:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [\u0635\u0645])/) || [])[1] || '';
            if (k && k.ver === ver) { k.chk = now; same++; save(S); continue; }
            const teacher = ((txt.match(/\u0645\u0639\u0644\u0645 \u0627\u0644\u0645\u0627\u062f\u0629:\s*(.+?)\s+(?:\u0627\u0644\u0631\u0635\u062f \u0627\u0644\u0623\u0648\u0644\u064a|\u0622\u062e\u0631 \u062a\u0639\u062f\u064a\u0644)/) || [])[1] || '').trim();
            const rows = [];
            for (let pg = 1; pg <= 5; pg++) {
              const ld = dom(await html(v('SearchURL') + '?classRoomId=' + v('ClassRoomId') + '&subjectId=' + v('SubjectId') + '&lectureId=' + v('LectureId') + '&studentAttendDateTicks=' + v('DateAttendTicks') + '&attendStatusId=&studentName=&pageNumber=' + pg, true));
              const trs = [...ld.querySelectorAll('tbody tr')].filter(tr => tr.cells.length >= 2);
              trs.forEach(tr => { const name = tr.cells[0].innerText.replace(/\s+/g, ' ').trim(); if (name && !rows.some(r => r.name === name)) rows.push({ mid: 'n:' + name, name, st: stOf(tr.cells[1].innerText) }); });
              if (trs.length < 20) break;
              await sleep(250);
            }
            const className = (c.cls.match(/-\s*(.+?)\s+(?:\u0627\u0644\u0623\u062d\u062f|\u0627\u0644\u0627\u062b\u0646\u064a\u0646|\u0627\u0644\u062b\u0644\u0627\u062b\u0627\u0621|\u0627\u0644\u0623\u0631\u0628\u0639\u0627\u0621|\u0627\u0644\u062e\u0645\u064a\u0633|\u0627\u0644\u062c\u0645\u0639\u0629|\u0627\u0644\u0633\u0628\u062a)?$/) || [])[1] || c.cls;
            const r = await api('madPush', { date: v('jDateVal'), period: Number(v('LectureId')), classroomId: v('ClassRoomId'), className, teacherName: teacher, rows });
            if (r.error) { errs++; line('\u2717 ' + className + ' \u062d' + v('LectureId') + ': ' + r.error); }
            else if (r.skipped) { same++; }
            else { S.done[c.href] = { ver, chk: now }; save(S); if (r.changed) { sent++; line('\u2713 ' + className + ' \u062d' + v('LectureId') + ' (' + (r.by || teacher) + '): \u063a\u0627\u0626\u0628 ' + r.absent + (r.late ? '\u060c \u0645\u062a\u0623\u062e\u0631 ' + r.late : '') + (r.unmatched && r.unmatched.length ? ' \u2013 \u0644\u0645 \u064a\u064f\u0639\u0631\u0641: ' + r.unmatched.join('\u060c ') : '')); } else same++; }
          } catch (e) { errs++; line('\u2717 ' + e.message); }
          await sleep(400);
        }
        S.last = new Date().toLocaleTimeString('ar-SA', { hour: '2-digit', minute: '2-digit' }); save(S);
        say(bar, `\u0622\u062e\u0631 \u0645\u0632\u0627\u0645\u0646\u0629 ${S.last}: \u062d\u0635\u0635 \u0645\u0631\u0635\u0648\u062f\u0629 ${cells.length}\u060c \u0623\u064f\u0631\u0633\u0644 \u062c\u062f\u064a\u062f ${sent}` + (errs ? `\u060c \u0623\u062e\u0637\u0627\u0621 ${errs}` : '') + '. \u0627\u0644\u062a\u0627\u0644\u064a\u0629 \u0628\u0639\u062f 10 \u062f\u0642\u0627\u0626\u0642.', errs ? 'warn' : 'ok');
      } catch (e) { say(bar, '\u2717 ' + e.message, 'err'); }
      busy = false;
    }
    function start() { if (timer) clearInterval(timer); cycle(); timer = setInterval(cycle, 10 * 60 * 1000); }
    btn.addEventListener('click', () => { const S = st(); S.on = !S.on; save(S); draw(); if (S.on) start(); else { clearInterval(timer); timer = null; say(bar, '\u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0645\u062a\u0648\u0642\u0641\u0629.', ''); } });
    draw();
    api('madPing', {}).then(r => {
      if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); return; }
      if (r.role === 'teacher') say(bar, '\u0627\u0631\u0628\u0637 \u0627\u0644\u0623\u062f\u0627\u0629 \u0628\u062d\u0633\u0627\u0628 \u0627\u0644\u0645\u062f\u064a\u0631 \u0623\u0648 \u0627\u0644\u0648\u0643\u064a\u0644 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0644\u062a\u0639\u0645\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629.', 'warn');
      else if (st().on) start(); else say(bar, '\u0627\u0636\u063a\u0637 \u00ab\u062a\u0634\u063a\u064a\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629\u00bb \u0648\u0627\u062a\u0631\u0643 \u0647\u0630\u0647 \u0627\u0644\u0635\u0641\u062d\u0629 \u0645\u0641\u062a\u0648\u062d\u0629 \u0644\u064a\u0635\u0644 \u0631\u0635\u062f \u0643\u0644 \u0627\u0644\u0645\u0639\u0644\u0645\u064a\u0646 \u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628.', '');
    });
  }
})();
