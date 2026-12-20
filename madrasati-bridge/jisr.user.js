// ==UserScript==
// @name         Jisr Alghiyab - Madrasati bridge
// @namespace    https://kalfahmi.com/ghiyab
// @version      0.5.3
// @description  Copies period attendance saved in Madrasati to the school ghiyab app. No passwords stored.
// @match        https://schools.madrasati.sa/SchoolSchedule/Schedule/ManageLecture*
// @match        https://schools.madrasati.sa/SchoolManagmentReports/AttendFollowUp*
// @match        https://schools.madrasati.sa/SchoolManagment/Lessons/TeacherStatusWizard*
// @match        https://schools.madrasati.sa/SchoolManagment/Lessons/TimeTable/*
// @match        https://schools.madrasati.sa/SchoolManagment/Teachers*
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
    const ymd = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    const today = () => ymd(new Date());
    const hm = () => new Date().toLocaleTimeString('ar-SA', { hour: '2-digit', minute: '2-digit' });
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    class Expired extends Error {}
    const isAuth = r => /\/Auth|\/Account\/Login|nafath/i.test(r.url) || r.status === 401 || r.status === 403;
    const html = async (url, post) => {
      const r = await fetch(url, { method: post ? 'POST' : 'GET', headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (isAuth(r)) throw new Expired('\u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a');
      if (!r.ok) throw new Error('\u0645\u062f\u0631\u0633\u062a\u064a \u0631\u062f\u062a \u0628\u0627\u0644\u0631\u0645\u0632 ' + r.status);
      const t = await r.text();
      if (post && /<form[^>]+(Login|SignIn|Auth)/i.test(t) && !/^\s*\{/.test(t)) throw new Expired('\u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a');
      try { const j = JSON.parse(t); return j.html || ''; } catch (e) { return t; }
    };
    const dom = h => new DOMParser().parseFromString(h, 'text/html');
    /* \u062d\u0627\u0644\u0629 \u0627\u0644\u0637\u0627\u0644\u0628 \u0645\u0646 \u0646\u0635 \u0635\u0641\u062d\u0629 \u0627\u0644\u0639\u0631\u0636 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a. (\u062e\u0637\u0623 2026-12-20: \u0643\u0627\u0646\u062a \u062a\u0628\u062d\u062b \u0639\u0646 \u00ab\u063a\u0627\u0626\u0628\u00bb \u0641\u0642\u0637 \u0641\u0648\u0635\u0644 \u0643\u0644 \u0627\u0644\u0637\u0644\u0627\u0628 \u00ab\u062d\u0627\u0636\u0631\u00bb)
     * PV \u064a\u062a\u063a\u064a\u0631 \u0645\u0639 \u0643\u0644 \u062a\u0639\u062f\u064a\u0644 \u0644\u0644\u0642\u0631\u0627\u0621\u0629 \u062d\u062a\u0649 \u062a\u064f\u0639\u0627\u062f \u0642\u0631\u0627\u0621\u0629 \u062d\u0635\u0635 \u0627\u0644\u064a\u0648\u0645 \u0627\u0644\u062a\u064a \u0646\u064f\u0642\u0644\u062a \u0628\u0627\u0644\u0642\u0631\u0627\u0621\u0629 \u0627\u0644\u0642\u062f\u064a\u0645\u0629.
     * PV 3 (2026-12-20): \u062a\u064f\u0639\u0627\u062f \u0642\u0631\u0627\u0621\u0629 \u062d\u0635\u0635 \u0627\u0644\u064a\u0648\u0645 \u0645\u0631\u0629 \u0644\u062a\u064f\u062d\u0641\u0638 \u062d\u0627\u0644\u0629 \u0645\u062f\u0631\u0633\u062a\u064a \u0627\u0644\u062e\u0627\u0645 \u0644\u0635\u0641\u062d\u0629 \u00ab\u063a\u064a\u0627\u0628 \u0627\u0644\u0625\u062f\u0627\u0631\u064a \u00d7 \u0645\u062f\u0631\u0633\u062a\u064a\u00bb. */
    const PV = 3;
    const stOf = s => { s = String(s || '').replace(/[\u064B-\u0652\u0640]/g, ''); return /\u062a\u0623\u062e\u0631|\u0645\u062a\u0627\u062e\u0631|\u0645\u062a\u0623\u062e\u0631/.test(s) ? 'L' : /\u063a\u0627\u0626\u0628|\u063a\u064a\u0627\u0628|\u063a\u0627\u064a\u0628|absent/i.test(s) ? (/\u0628\u0639\u0630\u0631|\u0645\u0633\u062a\u0623\u0630\u0646|excused/i.test(s) && !/\u0628\u062f\u0648\u0646|\u0628\u0644\u0627 \u0639\u0630\u0631/.test(s) ? 'AE' : 'A') : 'P'; };
    const STN = { P: '\u062d\u0627\u0636\u0631', A: '\u063a\u0627\u0626\u0628', L: '\u0645\u062a\u0623\u062e\u0631', E: '\u0645\u0633\u062a\u0623\u0630\u0646', '-': '' };
    const CELL = { ok: ['#11753a', '#dff3e6', '\u2713', '\u0646\u064f\u0642\u0644 \u0644\u0644\u062a\u0637\u0628\u064a\u0642'], same: ['#11753a', '#f1faf4', '=', '\u0644\u0627 \u062a\u063a\u064a\u064a\u0631'], err: ['#b3261e', '#fde7e5', '\u2717', '\u062e\u0637\u0623'], none: ['#667', '#f2f3f5', '\u2013', '\u0644\u0645 \u064a\u064f\u0631\u0635\u062f \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a'], wait: ['#9a6700', '#fff4d6', '\u23f3', '\u0628\u0627\u0646\u062a\u0638\u0627\u0631 \u0645\u0648\u0627\u0641\u0642\u062a\u0643 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a'], skip: ['#1d5fa8', '#e6effa', '\u25c6', '\u0645\u0631\u0635\u0648\u062f\u0629 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 (\u0644\u0645 \u062a\u064f\u063a\u064a\u064e\u0651\u0631)'], todo: ['#556', '#fff', '\u2026', '\u0644\u0645 \u062a\u064f\u0642\u0631\u0623 \u0628\u0639\u062f'] };

    /* ---- \u0627\u0644\u0634\u0631\u064a\u0637 ---- */
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</b><button type="button" class="gh-run"></button><span class="gh-msg"></span>'
      + '<span class="gh-past" style="display:none;margin-inline-start:auto;gap:6px;align-items:center">\u064a\u0648\u0645 \u0633\u0627\u0628\u0642: <input type="date" class="gh-d" style="padding:4px;border:1px solid #9bb;border-radius:6px"> <button type="button" class="gh-pgo" style="background:#1d5fa8">\u0646\u0642\u0644 \u064a\u0648\u0645 \u0633\u0627\u0628\u0642</button></span>'
      + '<div class="gh-alert" style="display:none;width:100%;padding:10px;border-radius:8px;background:#b3261e;color:#fff;font-weight:700"></div>'
      + '<div style="width:100%;display:flex;gap:6px;align-items:center;flex-wrap:wrap"><button type="button" class="gh-t1">\u0645\u062a\u0627\u0628\u0639\u0629 \u0627\u0644\u0631\u0635\u062f</button><button type="button" class="gh-t2" style="background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">\u0633\u062c\u0644 \u0627\u0644\u062a\u063a\u064a\u064a\u0631\u0627\u062a</button><button type="button" class="gh-t3" style="background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">\u0645\u0637\u0627\u0628\u0642\u0629 \u0623\u0633\u0645\u0627\u0621 \u0627\u0644\u0637\u0644\u0627\u0628</button><button type="button" class="gh-t4" style="display:none;background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">\u0633\u062d\u0628 \u0627\u0644\u0637\u0644\u0627\u0628 \u0645\u0646 \u0645\u062f\u0631\u0633\u062a\u064a</button><span class="gh-vd" style="color:#556;font-size:12px"></span></div>'
      + '<div class="gh-ros" style="display:none;width:100%;overflow:auto;max-height:420px;font-size:13px"></div>'
      + '<div class="gh-stu" style="display:none;width:100%;overflow:auto;max-height:460px;font-size:13px"></div>'
      + '<div class="gh-grid" style="width:100%;overflow:auto;max-height:360px"></div>'
      + '<div class="gh-chg" style="display:none;width:100%;overflow:auto;max-height:360px;font-size:13px"></div>'
      + '<div class="gh-det" style="display:none;width:100%;padding:8px;border:1px dashed #0E8C8C;border-radius:8px;background:#fff;font-size:13px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const $ = c => bar.querySelector(c);
    const btn = $('.gh-run'), grid = $('.gh-grid'), chg = $('.gh-chg'), det = $('.gh-det');
    const draw = () => { const on = !!st().on; btn.textContent = on ? '\u0625\u064a\u0642\u0627\u0641 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629' : '\u062a\u0634\u063a\u064a\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629'; btn.style.background = on ? '#b3261e' : ''; };
    let timer = null, ka = null, busy = false, view = today(), tab = 1, isAdmin = false;
    const G = {};   // \u062d\u0627\u0644\u0629 \u0643\u0644 \u064a\u0648\u0645: { periods, classes:{name:{per:cell}} }

    function showTab(n) {
      tab = n; grid.style.display = n === 1 ? '' : 'none'; chg.style.display = n === 2 ? '' : 'none'; ros.style.display = n === 3 ? '' : 'none'; stu.style.display = n === 4 ? '' : 'none'; det.style.display = 'none';
      [1, 2, 3, 4].forEach(i => { const b = $('.gh-t' + i), hid = b.style.display === 'none'; b.style.cssText = (n === i ? '' : 'background:#fff;color:#0E8C8C;border:1px solid #0E8C8C') + (hid ? ';display:none' : ''); });
      $('.gh-vd').textContent = '\u0627\u0644\u064a\u0648\u0645 \u0627\u0644\u0645\u0639\u0631\u0648\u0636: ' + view + (view === today() ? ' (\u0627\u0644\u064a\u0648\u0645)' : '');
      if (n === 2) loadLog();
    }
    $('.gh-t1').onclick = () => showTab(1);
    $('.gh-t2').onclick = () => showTab(2);
    const ros = $('.gh-ros'), stu = $('.gh-stu');
    $('.gh-t4').onclick = () => { showTab(4); if (!stu.dataset.done) pullStudents(); };

    /* ---- \u0633\u062d\u0628 \u0627\u0644\u0637\u0644\u0627\u0628 \u0645\u0646 \u00ab\u0625\u062f\u0627\u0631\u0629 \u0627\u0644\u0637\u0644\u0627\u0628\u00bb \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a (\u0623\u0633\u0645\u0627\u0621 \u0648\u0641\u0635\u0648\u0644) \u0648\u0645\u0642\u0627\u0631\u0646\u062a\u0647\u0627 \u0628\u0627\u0644\u062a\u0637\u0628\u064a\u0642 ---- */
    let SL = null;
    async function pullStudents() {
      if (busy) { stu.innerHTML = '<div style="padding:8px;color:#9a6700">\u0627\u0646\u062a\u0638\u0631 \u062d\u062a\u0649 \u062a\u0646\u062a\u0647\u064a \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0627\u0644\u062c\u0627\u0631\u064a\u0629 \u062b\u0645 \u0627\u0636\u063a\u0637 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649.</div>'; return; }
      const link = document.querySelector('a[href*="/SchoolManagment/Students/ManageStudents"]');
      if (!link) { stu.innerHTML = '<div style="padding:8px;color:#b3261e">\u0644\u0645 \u0623\u062c\u062f \u0631\u0627\u0628\u0637 \u00ab\u0625\u062f\u0627\u0631\u0629 \u0627\u0644\u0637\u0644\u0627\u0628\u00bb \u0641\u064a \u0642\u0627\u0626\u0645\u0629 \u0645\u062f\u0631\u0633\u062a\u064a.</div>'; return; }
      busy = true; stu.dataset.done = '1';
      try {
        const get = async u => { const r = await fetch(u, { credentials: 'same-origin' }); if (isAuth(r)) throw new Expired('\u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a'); if (!r.ok) throw new Error('\u0645\u062f\u0631\u0633\u062a\u064a \u0631\u062f\u062a \u0628\u0627\u0644\u0631\u0645\u0632 ' + r.status); return dom(await r.text()); };
        const read = d => [...d.querySelectorAll('.card')].filter(c => /\u0627\u0633\u0645 \u0627\u0644\u0641\u0635\u0644/.test(c.innerText)).map(c => {
          const t = c.querySelector('.card-title'); const sp = [...c.querySelectorAll('.smalltitle')].find(x => /\u0627\u0633\u0645 \u0627\u0644\u0641\u0635\u0644/.test(x.textContent));
          const m = c.outerHTML.match(/checkInputs\(this,\s*(\d+)/);
          return { name: t ? t.textContent.replace(/\s+/g, ' ').trim() : '', cls: sp && sp.nextElementSibling ? sp.nextElementSibling.textContent.replace(/\s+/g, ' ').trim() : '', mid: m ? m[1] : '' };
        }).filter(x => x.name);
        const d1 = await get(link.getAttribute('href'));
        const pl = [...d1.querySelectorAll('.pagination a, a.page-link')];
        const last = Math.max(1, ...pl.map(a => +a.textContent.trim()).filter(n => n > 0));
        const p2 = pl.find(a => a.textContent.trim() === '2');
        const all = read(d1); const seen = new Set(all.map(x => x.mid + '|' + x.name));
        for (let n = 2; n <= last && p2; n++) {
          stu.innerHTML = `<div style="padding:8px;color:#667">\u062c\u0627\u0631\u064d \u0642\u0631\u0627\u0621\u0629 \u0637\u0644\u0627\u0628 \u0645\u062f\u0631\u0633\u062a\u064a: \u0635\u0641\u062d\u0629 ${n} \u0645\u0646 ${last}\u2026</div>`;
          const u = new URL(p2.getAttribute('href'), location.href); u.searchParams.set('PageNumber', n);
          read(await get(u.pathname + u.search)).forEach(x => { const k = x.mid + '|' + x.name; if (!seen.has(k)) { seen.add(k); all.push(x); } });
          await sleep(250);
        }
        SL = all.filter(x => x.cls);
        await planStudents(false);
      } catch (e) { stu.dataset.done = ''; if (e instanceof Expired) expired(); else stu.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(e.message) + '</div>'; }
      busy = false;
    }
    async function planStudents(apply) {
      const body = { students: SL };
      if (apply) { body.apply = 1; body.moves = [...stu.querySelectorAll('.gh-mv:checked')].map(x => x.value); body.off = [...stu.querySelectorAll('.gh-of:checked')].map(x => x.value); }
      stu.innerHTML = '<div style="padding:8px;color:#667">\u062c\u0627\u0631\u064d \u0627\u0644\u0645\u0642\u0627\u0631\u0646\u0629 \u0645\u0639 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u2026</div>';
      const r = await api('madStudents', body);
      if (r.error) { stu.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(r.error) + '</div>'; return; }
      const sec = (t, c, inner) => `<div style="margin:8px 0;padding:8px;border:1px solid #cdd;border-radius:8px;background:#fff"><b style="color:${c}">${t}</b>${inner}</div>`;
      let h = `<div style="padding:6px;font-weight:700">${apply ? `\u2713 \u0627\u0639\u062a\u064f\u0645\u062f: \u0646\u0642\u0644 ${r.appliedMoves}\u060c \u0625\u064a\u0642\u0627\u0641 ${r.appliedOff}. ` : ''}\u0637\u0644\u0627\u0628 \u0645\u062f\u0631\u0633\u062a\u064a ${r.total} \u2014 \u0645\u062a\u0637\u0627\u0628\u0642\u0648\u0646 \u0641\u064a \u0627\u0644\u0627\u0633\u0645 \u0648\u0627\u0644\u0641\u0635\u0644 ${r.same}.</div>`;
      if (r.moved.length) h += sec(`\u062a\u063a\u064a\u0651\u0631 \u0641\u0635\u0644\u0647\u0645 (${r.moved.length}) \u2014 \u0627\u0644\u0645\u062d\u062f\u064e\u0651\u062f \u064a\u064f\u0646\u0642\u0644 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0644\u0641\u0635\u0644 \u0645\u062f\u0631\u0633\u062a\u064a`, '#1d5fa8', '<div>' + r.moved.map(x => `<label style="display:block"><input type="checkbox" class="gh-mv" value="${esc(x.id)}" checked> ${esc(x.name)}: ${esc(x.from)} \u2190 <b>${esc(x.to)}</b></label>`).join('') + '</div>');
      if (r.gone.length) h += sec(`\u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0648\u0644\u064a\u0633\u0648\u0627 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a (${r.gone.length}) \u2014 \u0627\u0644\u0645\u062d\u062f\u064e\u0651\u062f \u064a\u064f\u0648\u0642\u0641 (\u0644\u0627 \u064a\u064f\u062d\u0630\u0641)`, '#b3261e', '<div>' + r.gone.map(x => `<label style="display:block"><input type="checkbox" class="gh-of" value="${esc(x.id)}"> ${esc(x.name)} (${esc(x.label)})</label>`).join('') + '</div>');
      if (r.new.length) h += sec(`\u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a \u0648\u0644\u064a\u0633\u0648\u0627 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 (${r.new.length}) \u2014 \u0623\u0636\u0641\u0647\u0645 \u0645\u0646 \u0645\u0644\u0641 \u0646\u0648\u0631 \u0644\u0623\u0646 \u0631\u0642\u0645 \u0627\u0644\u0647\u0648\u064a\u0629 \u0644\u0627 \u064a\u0638\u0647\u0631 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a`, '#9a6700', '<div>' + r.new.map(x => `${esc(x.name)} (${esc(x.label)})`).join('\u060c ') + '</div>');
      if (r.fuzzy.length) h += sec(`\u0623\u0633\u0645\u0627\u0621 \u0645\u0643\u062a\u0648\u0628\u0629 \u0628\u0634\u0643\u0644 \u0645\u062e\u062a\u0644\u0641 \u0648\u062a\u0639\u0631\u0651\u0641\u062a \u0639\u0644\u064a\u0647\u0627 \u0627\u0644\u0623\u062f\u0627\u0629 (${r.fuzzy.length})`, '#556', '<div>' + r.fuzzy.map(x => `${esc(x.mname)} = ${esc(x.name)} (${esc(x.label)})`).join('<br>') + '</div>');
      if (r.bad.length) h += sec(`\u0641\u0635\u0648\u0644 \u0644\u0645 \u0623\u0641\u0647\u0645 \u0627\u0633\u0645\u0647\u0627 (${r.bad.length})`, '#b3261e', '<div>' + r.bad.slice(0, 30).map(x => `${esc(x.name)} (${esc(x.cls)})`).join('\u060c ') + '</div>');
      if (r.moved.length || r.gone.length) h += '<button type="button" class="gh-ap" style="margin:6px 0">\u0627\u0639\u062a\u0645\u0627\u062f \u0627\u0644\u0645\u062d\u062f\u062f</button>';
      stu.innerHTML = h;
    }
    stu.addEventListener('click', e => { if (e.target.closest('.gh-ap')) { if (confirm('\u0627\u0639\u062a\u0645\u0627\u062f \u0646\u0642\u0644 \u0648\u0625\u064a\u0642\u0627\u0641 \u0627\u0644\u0637\u0644\u0627\u0628 \u0627\u0644\u0645\u062d\u062f\u062f\u064a\u0646 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u061f')) planStudents(true); } });
    $('.gh-t3').onclick = () => { showTab(3); if (!ros.dataset.done) roster(); };

    /* ---- \u0645\u0637\u0627\u0628\u0642\u0629 \u0623\u0633\u0645\u0627\u0621 \u0627\u0644\u0637\u0644\u0627\u0628: \u0627\u0633\u0645 \u0643\u0644 \u0637\u0627\u0644\u0628 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a \u0645\u0642\u0627\u0628\u0644 \u0627\u0644\u062a\u0637\u0628\u064a\u0642\u060c \u0648\u0631\u0628\u0637 \u0645\u0627 \u0644\u0645 \u064a\u062a\u0637\u0627\u0628\u0642 ---- */
    async function roster() {
      if (busy) { ros.innerHTML = '<div style="padding:8px;color:#9a6700">\u0627\u0646\u062a\u0638\u0631 \u062d\u062a\u0649 \u062a\u0646\u062a\u0647\u064a \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0627\u0644\u062c\u0627\u0631\u064a\u0629 \u062b\u0645 \u0627\u0636\u063a\u0637 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649.</div>'; return; }
      busy = true; ros.dataset.done = '1';
      ros.innerHTML = '<div style="padding:8px;color:#667">\u062c\u0627\u0631\u064d \u062c\u0645\u0639 \u0641\u0635\u0648\u0644 \u0645\u062f\u0631\u0633\u062a\u064a\u2026</div>';
      try {
        const links = {}; let classes = [];
        for (let back = 0; back < 21; back++) {
          const d = new Date(); d.setDate(d.getDate() - back); if (d.getDay() > 4) continue;
          const { D, cells } = await readReport(ymd(d));
          if (!classes.length) classes = Object.keys(D.classes);
          Object.keys(D.classes).forEach(c => { if (!classes.includes(c)) classes.push(c); });
          cells.forEach(c => { if (!links[c.cn]) links[c.cn] = c.href; });
          if (classes.length && classes.every(c => links[c])) break;
        }
        let html = '', ok = 0, bad = 0;
        for (const cn of classes) {
          if (!links[cn]) { html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b>: <span style="color:#9a6700">\u0644\u0627 \u062a\u0648\u062c\u062f \u062d\u0635\u0629 \u0645\u0631\u0635\u0648\u062f\u0629 \u0641\u064a \u0622\u062e\u0631 3 \u0623\u0633\u0627\u0628\u064a\u0639 \u0644\u0642\u0631\u0627\u0621\u0629 \u0623\u0633\u0645\u0627\u0626\u0647</span></div>`; continue; }
          ros.innerHTML = `<div style="padding:8px;color:#667">\u062c\u0627\u0631\u064d \u0645\u0637\u0627\u0628\u0642\u0629 ${esc(cn)}\u2026</div>` + html;
          const { v } = await readView(links[cn]);
          const names = (await readList(v)).map(r => r.name);
          const r = await api('madRoster', { classroomId: v('ClassRoomId'), className: cn, names });
          if (r.error) { bad++; html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b>: <span style="color:#b3261e">${esc(r.error)}</span></div>`; continue; }
          const good = !r.unmatched.length && !r.extra.length; good ? ok++ : bad++;
          html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b> (${esc(r.label)}): ${r.matched} \u0645\u0646 ${r.total} ${good ? '<span style="color:#11753a;font-weight:700">\u2713 \u0643\u0644 \u0627\u0644\u0623\u0633\u0645\u0627\u0621 \u0645\u062a\u0637\u0627\u0628\u0642\u0629</span>' : ''}`;
          r.unmatched.forEach(u => {
            const opts = r.extra.map(x => { const c = u.cands.find(y => y.id === x.id); return { id: x.id, name: x.name, sc: c ? c.sc : 0 }; }).sort((a, b) => b.sc - a.sc);
            html += `<div style="margin:4px 12px;color:#b3261e">\u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a: <b>${esc(u.name)}</b> \u2190 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642: <select class="gh-ls" data-n="${esc(u.name)}" style="max-width:260px"><option value="">\u2014 \u0627\u062e\u062a\u0631 \u0627\u0644\u0637\u0627\u0644\u0628 \u2014</option>${opts.map(o => `<option value="${esc(o.id)}">${esc(o.name)}</option>`).join('')}</select> <button type="button" class="gh-lk" style="padding:2px 10px">\u0631\u0628\u0637</button></div>`;
          });
          const left = r.extra.length - r.unmatched.length;
          if (r.extra.length && !r.unmatched.length) html += `<div style="margin:4px 12px;color:#9a6700">\u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0648\u0644\u0627 \u064a\u0638\u0647\u0631 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a: ${esc(r.extra.map(x => x.name).join('\u060c '))}</div>`;
          else if (left > 0) html += `<div style="margin:4px 12px;color:#9a6700">\u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 ${left} \u0637\u0627\u0644\u0628 \u0644\u0627 \u064a\u0642\u0627\u0628\u0644\u0647\u0645 \u0627\u0633\u0645 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a (\u064a\u0638\u0647\u0631\u0648\u0646 \u0641\u064a \u0627\u0644\u0642\u0648\u0627\u0626\u0645 \u0623\u0639\u0644\u0627\u0647)</div>`;
          html += '</div>';
          await sleep(300);
        }
        ros.innerHTML = `<div style="padding:6px;font-weight:700">${ok} \u0641\u0635\u0644 \u0645\u062a\u0637\u0627\u0628\u0642\u060c ${bad} \u0641\u0635\u0644 \u0641\u064a\u0647 \u0641\u0631\u0648\u0642. \u0627\u062e\u062a\u0631 \u0627\u0644\u0637\u0627\u0644\u0628 \u0627\u0644\u0645\u0642\u0627\u0628\u0644 \u0644\u0643\u0644 \u0627\u0633\u0645 \u062b\u0645 \u0627\u0636\u063a\u0637 \u00ab\u0631\u0628\u0637\u00bb\u061b \u064a\u064f\u062d\u0641\u0638 \u0627\u0644\u0631\u0628\u0637 \u0641\u062a\u0639\u0631\u0641\u0647 \u0627\u0644\u0623\u062f\u0627\u0629 \u062f\u0627\u0626\u0645\u0627\u064b.</div>` + html;
      } catch (e) { ros.dataset.done = ''; if (e instanceof Expired) expired(); else ros.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(e.message) + '</div>'; }
      busy = false;
    }
    ros.addEventListener('click', async e => {
      const b = e.target.closest('.gh-lk'); if (!b) return;
      const sel = b.previousElementSibling; if (!sel.value) return;
      b.disabled = true;
      const r = await api('madLink', { name: sel.dataset.n, studentId: sel.value });
      b.disabled = false;
      if (r.error) { b.textContent = '\u2717 ' + r.error; return; }
      b.parentElement.innerHTML = `<span style="color:#11753a">\u2713 \u0631\u064f\u0628\u0637 \u00ab${esc(sel.dataset.n)}\u00bb \u0628\u0627\u0644\u0637\u0627\u0644\u0628 ${esc(r.name)}</span>`;
    });

    function drawGrid() {
      const D = G[view];
      if (!D) { grid.innerHTML = '<div style="padding:8px;color:#667">\u0644\u0645 \u064a\u064f\u0642\u0631\u0623 \u0647\u0630\u0627 \u0627\u0644\u064a\u0648\u0645 \u0628\u0639\u062f.</div>'; return; }
      const cnt = {}; Object.values(D.classes).forEach(c => Object.values(c).forEach(x => { cnt[x.s] = (cnt[x.s] || 0) + 1; }));
      let h = '<div style="display:flex;gap:10px;flex-wrap:wrap;margin:4px 0 6px;font-size:12px">' + Object.keys(CELL).filter(k => cnt[k]).map(k => `<span style="padding:2px 8px;border-radius:10px;background:${CELL[k][1]};color:${CELL[k][0]};font-weight:700">${CELL[k][2]} ${CELL[k][3]}: ${cnt[k]}</span>`).join('') + '</div>';
      h += '<table style="border-collapse:collapse;width:100%;font-size:12px;background:#fff"><thead><tr><th style="padding:4px;border:1px solid #cdd;text-align:right">\u0627\u0644\u0641\u0635\u0644</th>';
      for (let p = 1; p <= D.periods; p++) h += `<th style="padding:4px;border:1px solid #cdd">\u062d${p}</th>`;
      h += '</tr></thead><tbody>';
      Object.keys(D.classes).forEach(cn => {
        h += `<tr><td style="padding:4px;border:1px solid #cdd;white-space:nowrap">${esc(cn)}</td>`;
        for (let p = 1; p <= D.periods; p++) {
          const x = D.classes[cn][p];
          if (!x) { h += '<td style="border:1px solid #cdd"></td>'; continue; }
          const c = CELL[x.s] || CELL.todo;
          h += `<td data-c="${esc(cn)}" data-p="${p}" title="${esc(c[3] + (x.t ? ' \u2013 ' + x.t : ''))}" style="cursor:pointer;text-align:center;padding:4px;border:1px solid #cdd;background:${c[1]};color:${c[0]};font-weight:700">${c[2]}${x.n ? ' <small>\u063a' + x.n + '</small>' : ''}</td>`;
        }
        h += '</tr>';
      });
      grid.innerHTML = h + '</tbody></table>';
    }
    grid.addEventListener('click', e => {
      const td = e.target.closest('td[data-c]'); if (!td) return;
      const x = G[view].classes[td.dataset.c][td.dataset.p]; const c = CELL[x.s] || CELL.todo;
      let h = `<b>${esc(td.dataset.c)} \u2013 \u0627\u0644\u062d\u0635\u0629 ${td.dataset.p}</b>: <span style="color:${c[0]};font-weight:700">${c[3]}</span>`;
      if (x.t) h += '<br>' + esc(x.t);
      if (x.by) h += '<br>\u0646\u064f\u0633\u0628 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0625\u0644\u0649: ' + esc(x.by);
      if (x.m) h += '<br>' + esc(x.m);
      if (x.d && x.d.length) h += '<br>' + diffTxt(x.d);
      if (x.u && x.u.length) h += '<br><span style="color:#b3261e">\u0644\u0645 \u064a\u064f\u0639\u0631\u0641 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642: ' + esc(x.u.join('\u060c ')) + '</span>';
      det.innerHTML = h; det.style.display = '';
    });
    const diffTxt = d => {
      const first = d.every(x => x[1] === '-');
      if (first) { const g = {}; d.forEach(x => (g[x[2]] = g[x[2]] || []).push(x[0])); return '\u0623\u0648\u0644 \u0646\u0642\u0644: ' + Object.keys(g).map(k => `<b>${STN[k]}</b>: ${esc(g[k].join('\u060c '))}`).join(' | '); }
      return d.map(x => `${esc(x[0])}: ${STN[x[1]] || '\u0644\u0645 \u064a\u064f\u0631\u0635\u062f'} \u2190 <b>${STN[x[2]]}</b>`).join('<br>');
    };
    async function loadLog() {
      chg.innerHTML = '<div style="padding:8px;color:#667">\u062c\u0627\u0631\u064d \u0627\u0644\u062a\u062d\u0645\u064a\u0644\u2026</div>';
      const r = await api('madLog', { date: view });
      if (r.error) { chg.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(r.error) + '</div>'; return; }
      if (!r.rows.length) { chg.innerHTML = '<div style="padding:8px;color:#667">\u0644\u0627 \u062a\u063a\u064a\u064a\u0631\u0627\u062a \u0645\u0646\u0642\u0648\u0644\u0629 \u0641\u064a \u0647\u0630\u0627 \u0627\u0644\u064a\u0648\u0645.</div>'; return; }
      chg.innerHTML = r.rows.map(x => `<div style="padding:6px 4px;border-bottom:1px solid #dde"><b>${esc(String(x.at).slice(11, 16))}</b> \u2013 <b>${esc(x.label)}</b> \u062d${esc(x.period)} \u2013 ${esc(x.teacher || x.by)}${x.src === 'past' ? ' <small style="color:#1d5fa8">(\u064a\u0648\u0645 \u0633\u0627\u0628\u0642)</small>' : ''} \u2013 \u063a\u0627\u0626\u0628 ${x.nA}${x.nL ? '\u060c \u0645\u062a\u0623\u062e\u0631 ' + x.nL : ''}<br><span style="color:#445">${diffTxt(x.diff)}</span></div>`).join('');
    }

    /* ---- \u0627\u0646\u062a\u0647\u0627\u0621 \u0627\u0644\u062c\u0644\u0633\u0629 ---- */
    let flash = null; const title0 = document.title;
    function expired() {
      stopTimers();
      const a = $('.gh-alert');
      a.textContent = '\u26a0 \u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a \u0641\u062a\u0648\u0642\u0641\u062a \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 (' + hm() + '). \u0633\u062c\u0651\u0644 \u0627\u0644\u062f\u062e\u0648\u0644 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649 \u062b\u0645 \u0627\u0641\u062a\u062d \u0647\u0630\u0647 \u0627\u0644\u0635\u0641\u062d\u0629: \u062a\u0633\u062a\u0623\u0646\u0641 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0648\u062d\u062f\u0647\u0627 \u0648\u062a\u0643\u0645\u0644 \u0631\u0635\u062f \u0627\u0644\u064a\u0648\u0645 \u0643\u0644\u0647.';
      a.style.display = '';
      say(bar, '\u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0645\u062a\u0648\u0642\u0641\u0629: \u0627\u0646\u062a\u0647\u062a \u0627\u0644\u062c\u0644\u0633\u0629', 'err');
      if (!flash) flash = setInterval(() => { document.title = document.title === title0 ? '\u26a0 \u0627\u0646\u062a\u0647\u062a \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a' : title0; }, 1200);
      try { const ac = new AudioContext(); [0, 0.35, 0.7].forEach(t => { const o = ac.createOscillator(); o.frequency.value = 880; o.connect(ac.destination); o.start(ac.currentTime + t); o.stop(ac.currentTime + t + 0.2); }); } catch (e) {}
    }
    function stopTimers() { clearInterval(timer); clearInterval(ka); timer = ka = null; }

    /* ---- \u0642\u0631\u0627\u0621\u0629 \u064a\u0648\u0645 \u0645\u0646 \u0627\u0644\u062a\u0642\u0631\u064a\u0631 ---- */
    async function readReport(date) {
      const D = { periods: 0, classes: {} }; const cells = [];
      for (let pg = 1; pg <= 8; pg++) {
        const d = dom(await html('/SchoolManagmentReports/AttendFollowUp/GetReport?reportDate=' + date + '&classRoomIds=&statuses=&teacherName=&pageNumber=' + pg, true));
        D.periods = Math.max(D.periods, d.querySelectorAll('thead th').length - 1);
        const rows = [...d.querySelectorAll('tbody tr')];
        if (!rows.length) break;
        let fresh = 0;
        rows.forEach(tr => {
          const full = ((tr.cells[0] || {}).innerText || '').replace(/\s+/g, ' ').trim();
          if (!full || D.classes[shortName(full)]) return;
          const cn = shortName(full); D.classes[cn] = {}; fresh++;
          [...tr.cells].slice(1).forEach((c, i) => {
            const t = (c.innerText || '').replace(/\s+/g, ' ').replace(/(\u0639\u0631\u0636 \u0627\u0644\u062d\u0636\u0648\u0631|\u0631\u0635\u062f \u0627\u0644\u062d\u0636\u0648\u0631|\u0645\u0631\u0627\u062c\u0639\u0629 \u0627\u0644\u0637\u0644\u0628|\u062a\u0639\u062f\u064a\u0644 \u0627\u0644\u062d\u0636\u0648\u0631)\s*$/, '').trim();
            if (!t) return;
            const a = c.querySelector('a[href*="/AttendStudents/View/"]');
            const s = a ? 'todo' : /\u0628\u0627\u0646\u062a\u0638\u0627\u0631/.test(t) ? 'wait' : /\u0644\u0645 \u064a\u062a\u0645/.test(t) ? 'none' : 'none';
            D.classes[cn][i + 1] = { s, t };
            if (a) cells.push({ href: a.getAttribute('href'), cn, per: i + 1, full });
          });
        });
        if (!fresh) break;
        await sleep(300);
      }
      return { D, cells };
    }
    const shortName = full => (full.match(/-\s*(.+?)\s+(?:\u0627\u0644\u0623\u062d\u062f|\u0627\u0644\u0627\u062b\u0646\u064a\u0646|\u0627\u0644\u062b\u0644\u0627\u062b\u0627\u0621|\u0627\u0644\u0623\u0631\u0628\u0639\u0627\u0621|\u0627\u0644\u062e\u0645\u064a\u0633|\u0627\u0644\u062c\u0645\u0639\u0629|\u0627\u0644\u0633\u0628\u062a)?$/) || [])[1] || full;

    async function readView(href) {
      const vd = dom(await html(href, false));
      const js = [...vd.scripts].map(x => x.textContent).join('\n');
      const v = n => (js.match(new RegExp('var\\s+' + n + '\\s*=\\s*"([^"]*)"')) || [])[1] || '';
      const txt = ((vd.querySelector('main') || vd.body).innerText || '').replace(/\s+/g, ' ');
      const ver = (txt.match(/\u0622\u062e\u0631 \u062a\u0639\u062f\u064a\u0644 \u0639\u0644\u0649 \u0627\u0644\u062d\u0635\u0629:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [\u0635\u0645])/) || [])[1] || (txt.match(/\u0627\u0644\u0631\u0635\u062f \u0627\u0644\u0623\u0648\u0644\u064a:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [\u0635\u0645])/) || [])[1] || '';
      const teacher = ((txt.match(/\u0645\u0639\u0644\u0645 \u0627\u0644\u0645\u0627\u062f\u0629:\s*(.+?)\s+(?:\u0627\u0644\u0631\u0635\u062f \u0627\u0644\u0623\u0648\u0644\u064a|\u0622\u062e\u0631 \u062a\u0639\u062f\u064a\u0644)/) || [])[1] || '').trim();
      return { v, ver, teacher };
    }
    async function readList(v) {
      const rows = [];
      for (let pg = 1; pg <= 5; pg++) {
        const ld = dom(await html(v('SearchURL') + '?classRoomId=' + v('ClassRoomId') + '&subjectId=' + v('SubjectId') + '&lectureId=' + v('LectureId') + '&studentAttendDateTicks=' + v('DateAttendTicks') + '&attendStatusId=&studentName=&pageNumber=' + pg, true));
        const trs = [...ld.querySelectorAll('tbody tr')].filter(tr => tr.cells.length >= 2);
        trs.forEach(tr => {
          const name = tr.cells[0].innerText.replace(/\s+/g, ' ').trim();
          /* \u0627\u0644\u062d\u0627\u0644\u0629 \u0645\u0646 \u0643\u0644 \u062e\u0627\u0646\u0627\u062a \u0627\u0644\u0635\u0641 \u0628\u0639\u062f \u0627\u0644\u0627\u0633\u0645 (\u0648\u0645\u0646 \u0639\u0646\u0627\u0648\u064a\u0646 \u0627\u0644\u0634\u0627\u0631\u0627\u062a)\u060c \u0644\u0627 \u0645\u0646 \u0627\u0644\u062e\u0627\u0646\u0629 \u0627\u0644\u062b\u0627\u0646\u064a\u0629 \u0648\u062d\u062f\u0647\u0627 */
          const cTx = c => { const se = c.querySelector('select'); if (se) return (se.selectedOptions[0] || {}).textContent || ''; const ck = c.querySelector('input[type=radio]:checked'); if (ck) { const lb = ck.closest('label') || c.querySelector('label[for="' + ck.id + '"]'); return lb ? lb.textContent : ''; } return c.innerText || c.textContent || ''; };
          const tx = [...tr.cells].slice(1).map(c => cTx(c) + ' ' + [...c.querySelectorAll('[title],[data-original-title]')].map(x => x.getAttribute('title') || x.getAttribute('data-original-title')).join(' ')).join(' | ').replace(/\s+/g, ' ').trim().slice(0, 80);
          if (name && !rows.some(r => r.name === name)) rows.push({ mid: 'n:' + name, name, st: stOf(tx), tx });
        });
        if (trs.length < 20) break;
        await sleep(250);
      }
      return rows;
    }

    /* ---- \u062f\u0648\u0631\u0629 \u0645\u0632\u0627\u0645\u0646\u0629 \u0644\u064a\u0648\u0645 (\u0627\u0644\u064a\u0648\u0645 \u0623\u0648 \u064a\u0648\u0645 \u0633\u0627\u0628\u0642) ---- */
    async function cycle(date, past) {
      if (busy) return; busy = true;
      const S = st();
      if (!past) { if (S.date !== date) { S.date = date; S.done = {}; } S.done = S.done || {}; }
      const done = past ? {} : S.done;
      let sent = 0, errs = 0;
      try {
        say(bar, (past ? '\u062c\u0627\u0631\u064d \u0646\u0642\u0644 \u064a\u0648\u0645 ' + date : '\u062c\u0627\u0631\u064d \u0642\u0631\u0627\u0621\u0629 \u0631\u0635\u062f \u0627\u0644\u064a\u0648\u0645') + ' \u0645\u0646 \u0645\u062f\u0631\u0633\u062a\u064a\u2026');
        const { D, cells } = await readReport(date);
        const old = G[date]; G[date] = D;
        if (old) Object.keys(D.classes).forEach(cn => Object.keys(D.classes[cn]).forEach(p => { const o = old.classes[cn] && old.classes[cn][p]; if (o && D.classes[cn][p].s === 'todo' && o.s !== 'todo') Object.assign(D.classes[cn][p], o, { t: D.classes[cn][p].t }); }));
        if (view === date) drawGrid();
        const now = Date.now(); let i = 0;
        for (const c of cells) {
          const cell = D.classes[c.cn][c.per]; i++;
          const k = done[c.href];
          if (!past && k && k.pv === PV && now - (k.chk || 0) < 30 * 60 * 1000 && cell.s !== 'todo') continue;
          if (!past && k && cell.s === 'todo') cell.s = k.s || 'same', cell.n = k.n, cell.by = k.by;
          try {
            const { v, ver, teacher } = await readView(c.href);
            if (!past && k && k.ver === ver && k.pv === PV) { k.chk = now; if (cell.s === 'todo') cell.s = 'same'; save(S); continue; }
            say(bar, `${past ? '\u0646\u0642\u0644 ' + date : '\u0645\u0632\u0627\u0645\u0646\u0629'}: ${i} \u0645\u0646 ${cells.length}\u2026`);
            const rows = await readList(v);
            const r = await api('madPush', { date: v('jDateVal'), period: Number(v('LectureId')), classroomId: v('ClassRoomId'), className: c.cn, teacherName: teacher, rows, past: past ? 1 : 0 });
            cell.u = r.unmatched || [];
            if (r.error) { errs++; Object.assign(cell, { s: 'err', m: r.error }); }
            else if (r.skipped) Object.assign(cell, { s: past ? 'skip' : 'same', m: r.skipped, n: 0, d: [] });
            else {
              Object.assign(cell, { s: r.changed ? 'ok' : 'same', n: r.absent, by: r.by || '', d: r.diff || [] , m: r.changed ? '\u0622\u062e\u0631 \u0646\u0642\u0644 ' + hm() : '' });
              if (r.changed) sent++;
              if (!past) { done[c.href] = { ver, pv: PV, chk: now, s: cell.s, n: r.absent, by: cell.by }; save(S); }
            }
          } catch (e) { if (e instanceof Expired) throw e; errs++; Object.assign(cell, { s: 'err', m: e.message }); }
          if (view === date) drawGrid();
          await sleep(400);
        }
        Object.values(D.classes).forEach(c => Object.values(c).forEach(x => { if (x.s === 'todo') x.s = 'same'; }));
        if (view === date) { drawGrid(); if (tab === 2) loadLog(); }
        if (!past) { S.last = hm(); save(S); }
        $('.gh-alert').style.display = 'none';
        say(bar, (past ? `\u0646\u0642\u0644 \u064a\u0648\u0645 ${date} \u0627\u0646\u062a\u0647\u0649` : `\u0622\u062e\u0631 \u0645\u0632\u0627\u0645\u0646\u0629 ${S.last}`) + `: \u062d\u0635\u0635 \u0645\u0631\u0635\u0648\u062f\u0629 ${cells.length}\u060c \u0646\u064f\u0642\u0644 \u062c\u062f\u064a\u062f ${sent}` + (errs ? `\u060c \u0623\u062e\u0637\u0627\u0621 ${errs}` : '') + (past ? '.' : '. \u0627\u0644\u062a\u0627\u0644\u064a\u0629 \u0628\u0639\u062f 10 \u062f\u0642\u0627\u0626\u0642.'), errs ? 'warn' : 'ok');
      } catch (e) { if (e instanceof Expired) expired(); else say(bar, '\u2717 ' + e.message, 'err'); }
      busy = false;
    }
    function start() {
      stopTimers();
      cycle(today(), false);
      timer = setInterval(() => { if (view !== today() && !G[view]) view = today(); cycle(today(), false); }, 10 * 60 * 1000);
      /* \u0625\u0628\u0642\u0627\u0621 \u062c\u0644\u0633\u0629 \u0645\u062f\u0631\u0633\u062a\u064a \u062d\u064a\u0629: \u0637\u0644\u0628 \u062e\u0641\u064a\u0641 \u0643\u0644 4 \u062f\u0642\u0627\u0626\u0642\u060c \u0648\u064a\u0643\u0634\u0641 \u0627\u0646\u062a\u0647\u0627\u0621\u0647\u0627 \u0645\u0628\u0643\u0631\u0627\u064b */
      ka = setInterval(async () => { try { const r = await fetch(location.pathname, { credentials: 'same-origin', cache: 'no-store' }); if (isAuth(r)) expired(); } catch (e) {} }, 4 * 60 * 1000);
    }
    btn.addEventListener('click', () => { const S = st(); S.on = !S.on; save(S); draw(); if (S.on) start(); else { stopTimers(); say(bar, '\u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629 \u0645\u062a\u0648\u0642\u0641\u0629.', ''); } });
    $('.gh-pgo').addEventListener('click', async () => {
      const d = $('.gh-d').value;
      if (!d) return say(bar, '\u0627\u062e\u062a\u0631 \u0627\u0644\u062a\u0627\u0631\u064a\u062e \u0623\u0648\u0644\u0627\u064b', 'warn');
      if (d >= today()) return say(bar, '\u0627\u062e\u062a\u0631 \u064a\u0648\u0645\u0627\u064b \u0642\u0628\u0644 \u0627\u0644\u064a\u0648\u0645', 'warn');
      if (busy) return say(bar, '\u0627\u0646\u062a\u0638\u0631 \u062d\u062a\u0649 \u062a\u0646\u062a\u0647\u064a \u0627\u0644\u0642\u0631\u0627\u0621\u0629 \u0627\u0644\u062d\u0627\u0644\u064a\u0629', 'warn');
      view = d; showTab(1); drawGrid();
      await cycle(d, true);
    });
    draw(); showTab(1); drawGrid();
    api('madPing', {}).then(r => {
      if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); return; }
      if (r.role === 'teacher') { say(bar, '\u0627\u0631\u0628\u0637 \u0627\u0644\u0623\u062f\u0627\u0629 \u0628\u062d\u0633\u0627\u0628 \u0627\u0644\u0645\u062f\u064a\u0631 \u0623\u0648 \u0627\u0644\u0648\u0643\u064a\u0644 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0644\u062a\u0639\u0645\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629.', 'warn'); return; }
      isAdmin = r.role === 'admin';
      if (isAdmin) { $('.gh-t4').style.display = ''; const p = $('.gh-past'); p.style.display = 'flex'; const y = new Date(); y.setDate(y.getDate() - 1); $('.gh-d').max = ymd(y); const m = new Date(); m.setDate(m.getDate() - 30); $('.gh-d').min = ymd(m); }
      if (st().on) start(); else say(bar, '\u0627\u0636\u063a\u0637 \u00ab\u062a\u0634\u063a\u064a\u0644 \u0627\u0644\u0645\u0632\u0627\u0645\u0646\u0629\u00bb \u0648\u0627\u062a\u0631\u0643 \u0647\u0630\u0647 \u0627\u0644\u0635\u0641\u062d\u0629 \u0645\u0641\u062a\u0648\u062d\u0629 \u0644\u064a\u0635\u0644 \u0631\u0635\u062f \u0643\u0644 \u0627\u0644\u0645\u0639\u0644\u0645\u064a\u0646 \u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628.', '');
    });
  }
  /* ---------- \u062d\u0635\u0635 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631: \u0645\u0639\u0627\u0644\u062c \u00ab\u0627\u062e\u062a\u064a\u0627\u0631 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644\u00bb (\u0645\u0646\u0633\u0648\u0628\u0648 \u0627\u0644\u0645\u062f\u0631\u0633\u0629 > \u0625\u062f\u0627\u0631\u0629 \u0628\u064a\u0627\u0646\u0627\u062a \u0627\u0644\u0645\u0639\u0644\u0645\u064a\u0646 > \u0627\u0644\u062c\u062f\u0648\u0644 > \u062a\u0633\u062c\u064a\u0644 \u0639\u062f\u0645 \u062a\u0648\u0627\u0641\u0631 \u0627\u0644\u0645\u0639\u0644\u0645) ----------
   * \u064a\u0642\u0631\u0623 \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628 \u0645\u0646 \u063a\u0637\u0651\u0649 \u062d\u0635\u0635 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u063a\u0627\u0626\u0628\u060c \u0648\u064a\u062e\u062a\u0627\u0631 \u00ab\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0641\u064a \u0627\u0644\u062e\u0637\u0648\u0629 2 \u0648\u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644 \u0644\u0643\u0644 \u062d\u0635\u0629 \u0641\u064a \u0627\u0644\u062e\u0637\u0648\u0629 3.
   * \u0644\u0627 \u064a\u0636\u063a\u0637 \u00ab\u0625\u0633\u0646\u0627\u062f \u0646\u0634\u0631\u00bb \u0623\u0628\u062f\u0627\u064b: \u0627\u0644\u0645\u062f\u064a\u0631 \u064a\u0631\u0627\u062c\u0639 \u062b\u0645 \u064a\u0646\u0634\u0631 \u0628\u0646\u0641\u0633\u0647. */
  if (/\/TeacherStatusWizard/i.test(location.pathname)) wizard();

  function wizard() {
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const sleep = ms => new Promise(r => setTimeout(r, ms));
    const norm = s => String(s || '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[\u0623\u0625\u0622]/g, '\u0627').replace(/\u0649/g, '\u064a').replace(/\u0629(?=\s|$)/g, '\u0647')
      .replace(/(^|\s)(\u0628\u0646|\u0627\u0628\u0646|\u0628\u0646\u062a)(?=\s)/g, ' ').replace(/(^|\s)\u0639\u0628\u062f\s+/g, '$1\u0639\u0628\u062f').replace(/(^|\s)(\u0627\u0628\u0648)\s+/g, '$1\u0627\u0628\u0648').replace(/\s*-\s*/g, ' ').replace(/\s+/g, ' ').trim();
    const score = (a, b) => {
      const x = norm(a).split(' ').filter(Boolean), y = norm(b).split(' ').filter(Boolean);
      if (!x.length || !y.length) return 0;
      if (x.join(' ') === y.join(' ')) return 1;
      if (x[0] !== y[0]) return 0;
      const yy = y.slice(); let c = 0; x.forEach(w => { const i = yy.indexOf(w); if (i >= 0) { c++; yy.splice(i, 1); } });
      return Math.min(c / Math.max(x.length, y.length) + (x[x.length - 1] === y[y.length - 1] ? 0.15 : 0), 0.99);
    };
    const pageText = () => (document.querySelector('main') || document.body).innerText || '';
    const absentName = () => { const m = pageText().match(/\u0627\u0633\u0645 \u0627\u0644\u0645\u0639\u0644\u0645\s*:\s*([^\n]+)/); return m ? m[1].trim() : ''; };
    const gDates = () => (pageText().match(/\u0627\u0644\u0645\u0648\u0627\u0641\u0642 \u0628\u0627\u0644\u0645\u064a\u0644\u0627\u062f\u064a\s*(\d{4})\/(\d{1,2})\/(\d{1,2})/g) || []).map(s => { const m = s.match(/(\d{4})\/(\d{1,2})\/(\d{1,2})/); return m[1] + '-' + m[2].padStart(2, '0') + '-' + m[3].padStart(2, '0'); });
    const modalOpen = () => !!document.querySelector('.swal2-container, .modal.show');

    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>\u062d\u0635\u0635 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631 \u0645\u0646 \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</b><button type="button" class="gh-get">\u062c\u0644\u0628 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631</button>'
      + '<select class="gh-who" style="display:none;padding:4px;border:1px solid #9bb;border-radius:6px;max-width:260px"></select>'
      + '<button type="button" class="gh-f2" style="display:none">\u062a\u0639\u0628\u0626\u0629 \u00ab\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0644\u0644\u0645\u0639\u0644\u0645\u064a\u0646 (\u0627\u0644\u062e\u0637\u0648\u0629 2)</button>'
      + '<button type="button" class="gh-f3" style="display:none">\u062a\u0639\u0628\u0626\u0629 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644 \u0644\u0643\u0644 \u062d\u0635\u0629 (\u0627\u0644\u062e\u0637\u0648\u0629 3)</button>'
      + '<span class="gh-msg"></span><div class="gh-tbl" style="width:100%;font-size:13px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const $ = c => bar.querySelector(c);
    let D = null, cur = null;

    function pick() {
      cur = D && D.list[Number($('.gh-who').value)] || null;
      if (!cur) { $('.gh-tbl').innerHTML = ''; return; }
      const miss = cur.rows.filter(r => !r.sub).length;
      $('.gh-tbl').innerHTML = '<table style="border-collapse:collapse;margin-top:6px;background:#fff"><tr style="background:#dff0f0"><th style="padding:4px 8px">\u0627\u0644\u062d\u0635\u0629</th><th style="padding:4px 8px">\u0627\u0644\u0641\u0635\u0644</th><th style="padding:4px 8px">\u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644 (\u0627\u0646\u062a\u0638\u0627\u0631) \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642</th></tr>'
        + cur.rows.map(r => `<tr><td style="padding:3px 8px;text-align:center">${r.period}</td><td style="padding:3px 8px">${esc(r.label)}</td><td style="padding:3px 8px;${r.sub ? '' : 'color:#b3261e'}">${r.sub ? esc(r.subName) : '\u0644\u0645 \u064a\u064f\u0633\u0646\u062f \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642'}</td></tr>`).join('') + '</table>'
        + (miss ? `<div style="color:#b3261e;margin-top:4px">${miss} \u062d\u0635\u0629 \u0628\u0644\u0627 \u0627\u0646\u062a\u0638\u0627\u0631 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642. \u0645\u062f\u0631\u0633\u062a\u064a \u062a\u0637\u0644\u0628 \u0625\u0633\u0646\u0627\u062f \u0643\u0644 \u0627\u0644\u062d\u0635\u0635 \u0642\u0628\u0644 \u0627\u0644\u0646\u0634\u0631\u060c \u0641\u0623\u0633\u0646\u062f\u0647\u0627 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0623\u0648\u0644\u0627\u064b \u0623\u0648 \u0627\u062e\u062a\u0631\u0647\u0627 \u0647\u0646\u0627 \u064a\u062f\u0648\u064a\u0627\u064b.</div>` : '');
      tick();
    }
    $('.gh-who').onchange = pick;

    $('.gh-get').onclick = async () => {
      const ds = gDates(), date = ds[0] || '';
      if (ds.length > 1 && ds[1] !== ds[0]) say(bar, '\u062a\u0646\u0628\u064a\u0647: \u0628\u062f\u0627\u064a\u0629 \u0627\u0644\u062a\u063a\u064a\u0628 \u0648\u0646\u0647\u0627\u064a\u062a\u0647 \u0644\u064a\u0633\u062a\u0627 \u0646\u0641\u0633 \u0627\u0644\u064a\u0648\u0645. \u0627\u062c\u0639\u0644\u0647\u0645\u0627 \u0646\u0641\u0633 \u064a\u0648\u0645 \u0627\u0644\u063a\u064a\u0627\u0628 \u062b\u0645 \u0627\u0636\u063a\u0637 \u00ab\u062c\u0644\u0628 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0645\u0631\u0629 \u0623\u062e\u0631\u0649.', 'warn');
      else say(bar, '\u062c\u0627\u0631\u064d \u0627\u0644\u062c\u0644\u0628\u2026', '');
      const r = await api('madWait', { date, teacher: absentName() });
      if (r.error) return say(bar, r.error, 'err');
      D = r;
      if (!r.list.length) { $('.gh-who').style.display = 'none'; $('.gh-tbl').innerHTML = ''; return say(bar, `\u0644\u0627 \u064a\u0648\u062c\u062f \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0645\u0639\u0644\u0645 \u063a\u0627\u0626\u0628 \u0623\u0648 \u062d\u0635\u0635 \u0627\u0646\u062a\u0638\u0627\u0631 \u064a\u0648\u0645 ${r.date}.`, 'warn'); }
      const w = $('.gh-who');
      w.innerHTML = r.list.map((t, i) => `<option value="${i}">${esc(t.name)} (${t.rows.length} \u062d\u0635\u0629)</option>`).join('');
      w.style.display = '';
      w.value = r.list[0].score >= 0.5 ? '0' : '0';
      pick();
      if (!(ds.length > 1 && ds[1] !== ds[0])) say(bar, r.list[0].score >= 0.5 ? `\u0627\u0646\u062a\u0638\u0627\u0631 \u064a\u0648\u0645 ${r.date} \u0644\u0644\u0645\u0639\u0644\u0645 ${r.list[0].name}. \u062a\u0623\u0643\u062f \u0623\u0646\u0647 \u0646\u0641\u0633 \u0627\u0644\u0645\u0639\u0644\u0645.` : `\u0644\u0645 \u0623\u062c\u062f \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 \u0627\u0633\u0645\u0627\u064b \u0645\u0637\u0627\u0628\u0642\u0627\u064b \u0644\u0640\u00ab${absentName()}\u00bb. \u0627\u062e\u062a\u0631 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u063a\u0627\u0626\u0628 \u0645\u0646 \u0627\u0644\u0642\u0627\u0626\u0645\u0629.`, r.list[0].score >= 0.5 ? 'ok' : 'warn');
    };

    /* \u0627\u0644\u062e\u0637\u0648\u0629 2: \u00ab\u062d\u0627\u0644\u0629 \u0627\u0644\u062d\u0635\u0629 = \u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0644\u0643\u0644 \u0645\u0639\u0644\u0645 \u0628\u062f\u064a\u0644 (\u0627\u0644\u0642\u0627\u0626\u0645\u0629 \u0645\u0642\u0633\u0645\u0629 \u0635\u0641\u062d\u0627\u062a\u060c \u0648\u0627\u0644\u0627\u062e\u062a\u064a\u0627\u0631 \u064a\u0628\u0642\u0649 \u0639\u0646\u062f \u0627\u0644\u062a\u0646\u0642\u0644) */
    async function fill2() {
      if (!cur) return say(bar, '\u0627\u0636\u063a\u0637 \u00ab\u062c\u0644\u0628 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0623\u0648\u0644\u0627\u064b', 'warn');
      const want = [...new Set(cur.rows.filter(r => r.sub).map(r => r.subName))];
      const done = new Set(), pages = new Set();
      const setHere = () => document.querySelectorAll('select.selectaction').forEach(s => {
        const nm = s.dataset.teachername || '';
        const hit = want.find(w => !done.has(w) && score(w, nm) >= 0.6);
        if (!hit) return;
        if (s.value !== '2' && [...s.options].some(o => o.value === '2')) { s.value = '2'; s.dispatchEvent(new Event('change', { bubbles: true })); }
        if (s.value === '2') done.add(hit);
      });
      say(bar, '\u062c\u0627\u0631\u064d \u0627\u0644\u0628\u062d\u062b \u0639\u0646 \u0627\u0644\u0645\u0639\u0644\u0645\u064a\u0646 \u0641\u064a \u0635\u0641\u062d\u0627\u062a \u0627\u0644\u0642\u0627\u0626\u0645\u0629\u2026', '');
      setHere();
      for (let guard = 0; guard < 20 && done.size < want.length; guard++) {
        const links = [...document.querySelectorAll('#paginationId a, .pagination a')].filter(a => /^\d+$/.test(a.textContent.trim()) && !pages.has(a.textContent.trim()));
        const cur1 = document.querySelector('#paginationId .active, .pagination .active'); if (cur1) pages.add(cur1.textContent.trim());
        const next = links.find(a => !pages.has(a.textContent.trim()));
        if (!next) break;
        pages.add(next.textContent.trim());
        const first = (document.querySelector('select.selectaction') || {}).dataset?.teacherid;
        next.click();
        for (let i = 0; i < 30; i++) { await sleep(200); const f = (document.querySelector('select.selectaction') || {}).dataset?.teacherid; if (f && f !== first) break; }
        setHere();
      }
      const miss = want.filter(w => !done.has(w));
      say(bar, `\u0627\u062e\u062a\u064a\u0631 \u00ab\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0644\u0640 ${done.size} \u0645\u0646 ${want.length} \u0645\u0639\u0644\u0645.` + (miss.length ? ' \u0644\u0645 \u0623\u062c\u062f: ' + miss.join('\u060c ') + ' (\u0627\u062e\u062a\u0631\u0647\u0645 \u064a\u062f\u0648\u064a\u0627\u064b).' : ' \u0627\u0636\u063a\u0637 \u00ab\u0627\u0644\u062a\u0627\u0644\u064a\u00bb.'), miss.length ? 'warn' : 'ok');
    }

    /* \u0627\u0644\u062e\u0637\u0648\u0629 3: \u0644\u0643\u0644 \u062d\u0635\u0629 \u0644\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u063a\u0627\u0626\u0628 \u064a\u062e\u062a\u0627\u0631 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644 \u0628\u062d\u0627\u0644\u0629 \u00ab\u0627\u0646\u062a\u0638\u0627\u0631\u00bb */
    async function fill3() {
      if (!cur) return say(bar, '\u0627\u0636\u063a\u0637 \u00ab\u062c\u0644\u0628 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631\u00bb \u0623\u0648\u0644\u0627\u064b', 'warn');
      const sels = [...document.querySelectorAll('select.alternative-teacher')];
      const grp = {};
      sels.forEach(s => { const k = (s.dataset.classroomId || '') + '|' + (s.dataset.dayNumber || s.dataset.day || ''); (grp[k] = grp[k] || []).push(s); });
      let ok = 0, miss = [];
      for (const k in grp) {
        const cid = k.split('|')[0];
        const list = grp[k].sort((a, b) => String(a.dataset.startTime || '').localeCompare(String(b.dataset.startTime || '')));
        const rows = cur.rows.filter(r => r.cids.map(String).includes(cid));
        for (let i = 0; i < list.length; i++) {
          const s = list[i], r = rows[i];
          if (!r || !r.sub) { miss.push((r ? r.label + ' \u062d' + r.period : '\u062d\u0635\u0629 \u063a\u064a\u0631 \u0645\u0639\u0631\u0648\u0641\u0629') + ' (\u0644\u0627 \u0627\u0646\u062a\u0638\u0627\u0631 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642)'); continue; }
          const o = [...s.options].filter(o => o.value !== '0' && o.getAttribute('action') === '2').map(o => [o, score(r.subName, o.text.replace(/\s*-\s*[^-]*$/, ''))]).sort((a, b) => b[1] - a[1])[0];
          if (!o || o[1] < 0.6) { miss.push(r.label + ' \u062d' + r.period + ': ' + r.subName + ' \u063a\u064a\u0631 \u0645\u0648\u062c\u0648\u062f \u0641\u064a \u0627\u0644\u0642\u0627\u0626\u0645\u0629'); continue; }
          if (!o[0].selected) {
            if (modalOpen()) { say(bar, '\u0623\u062c\u0628 \u0639\u0646 \u0627\u0644\u0646\u0627\u0641\u0630\u0629 \u0627\u0644\u0645\u0641\u062a\u0648\u062d\u0629 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a \u062b\u0645 \u0627\u0636\u063a\u0637 \u0632\u0631 \u0627\u0644\u062a\u0639\u0628\u0626\u0629 \u0645\u0631\u0629 \u0623\u062e\u0631\u0649.', 'warn'); return; }
            o[0].selected = true; s.dispatchEvent(new Event('change', { bubbles: true }));
            await sleep(400);
          }
          ok++;
        }
      }
      say(bar, `\u0627\u062e\u062a\u064a\u0631 \u0627\u0644\u0645\u0639\u0644\u0645 \u0627\u0644\u0628\u062f\u064a\u0644 \u0641\u064a ${ok} \u0645\u0646 ${sels.length} \u062d\u0635\u0629.` + (miss.length ? ' \u062a\u062d\u0642\u0642 \u064a\u062f\u0648\u064a\u0627\u064b: ' + miss.join('\u060c ') + '.' : ' \u0631\u0627\u062c\u0639 \u0627\u0644\u062d\u0635\u0635 \u062b\u0645 \u0627\u0636\u063a\u0637 \u00ab\u0625\u0633\u0646\u0627\u062f \u0646\u0634\u0631\u00bb \u0628\u0646\u0641\u0633\u0643.'), miss.length ? 'warn' : 'ok');
    }
    $('.gh-f2').onclick = fill2;
    $('.gh-f3').onclick = fill3;
    function tick() {
      const vis = s => [...document.querySelectorAll(s)].some(e => e.offsetParent || (e.nextElementSibling && e.nextElementSibling.offsetParent));
      $('.gh-f2').style.display = cur && vis('select.selectaction') && !vis('select.alternative-teacher') ? '' : 'none';
      $('.gh-f3').style.display = cur && vis('select.alternative-teacher') ? '' : 'none';
    }
    setInterval(tick, 1000);
    api('madPing', {}).then(r => {
      if (r.error) return say(bar, r.error, 'err');
      if (!['admin', 'principal', 'deputy'].includes(r.role)) return say(bar, '\u0627\u0631\u0628\u0637 \u0627\u0644\u0623\u062f\u0627\u0629 \u0628\u062d\u0633\u0627\u0628 \u0627\u0644\u0645\u062f\u064a\u0631 \u0623\u0648 \u0627\u0644\u0648\u0643\u064a\u0644 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628.', 'warn');
      say(bar, '\u0627\u062c\u0639\u0644 \u0628\u062f\u0627\u064a\u0629 \u0627\u0644\u062a\u063a\u064a\u0628 \u0648\u0646\u0647\u0627\u064a\u062a\u0647 \u0646\u0641\u0633 \u0627\u0644\u064a\u0648\u0645\u060c \u062b\u0645 \u0627\u0636\u063a\u0637 \u00ab\u062c\u0644\u0628 \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631\u00bb.', '');
      if (location.hash === '#ghwait') $('.gh-get').click();
    });
  }
  /* ---------- \u0635\u0641\u062d\u0629 \u00ab\u0625\u062f\u0627\u0631\u0629 \u0628\u064a\u0627\u0646\u0627\u062a \u0627\u0644\u0645\u0639\u0644\u0645\u064a\u0646\u00bb: \u0627\u0644\u0645\u0639\u0644\u0645\u0648\u0646 \u0627\u0644\u063a\u0627\u0626\u0628\u0648\u0646 \u0627\u0644\u064a\u0648\u0645 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628\u060c \u0648\u0632\u0631 \u064a\u0641\u062a\u062d \u0645\u0639\u0627\u0644\u062c \u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631 \u0644\u0643\u0644 \u0645\u0646\u0647\u0645 ---------- */
  if (/\/SchoolManagment\/Teachers\/?$/i.test(location.pathname)) teachersPage();
  /* \u0635\u0641\u062d\u0629 \u062c\u062f\u0648\u0644 \u0627\u0644\u0645\u0639\u0644\u0645: \u0625\u0630\u0627 \u062c\u0627\u0621\u062a \u0645\u0646 \u0632\u0631 \u0627\u0644\u0623\u062f\u0627\u0629 (#ghwait) \u062a\u0641\u062a\u062d \u00ab\u062a\u0633\u062c\u064a\u0644 \u0639\u062f\u0645 \u062a\u0648\u0627\u0641\u0631 \u0627\u0644\u0645\u0639\u0644\u0645\u00bb \u0645\u0628\u0627\u0634\u0631\u0629 */
  if (/\/SchoolManagment\/Lessons\/TimeTable\//i.test(location.pathname) && location.hash === '#ghwait') {
    const go = () => { const a = document.querySelector('a[href*="TeacherStatusWizard"]'); if (a) { location.href = a.href.split('#')[0] + '#ghwait'; return true; } return false; };
    if (!go()) { let n = 0; const t = setInterval(() => { if (go() || ++n > 20) clearInterval(t); }, 300); }
  }

  function teachersPage() {
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const norm = s => String(s || '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[\u0623\u0625\u0622]/g, '\u0627').replace(/\u0649/g, '\u064a').replace(/\u0629(?=\s|$)/g, '\u0647')
      .replace(/(^|\s)(\u0628\u0646|\u0627\u0628\u0646|\u0628\u0646\u062a)(?=\s)/g, ' ').replace(/(^|\s)\u0639\u0628\u062f\s+/g, '$1\u0639\u0628\u062f').replace(/\s+/g, ' ').trim();
    const score = (a, b) => {
      const x = norm(a).split(' ').filter(Boolean), y = norm(b).split(' ').filter(Boolean);
      if (!x.length || !y.length || x[0] !== y[0]) return 0;
      if (x.join(' ') === y.join(' ')) return 1;
      const yy = y.slice(); let c = 0; x.forEach(w => { const i = yy.indexOf(w); if (i >= 0) { c++; yy.splice(i, 1); } });
      return Math.min(c / Math.max(x.length, y.length) + (x[x.length - 1] === y[y.length - 1] ? 0.15 : 0), 0.99);
    };
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>\u0627\u0644\u063a\u0627\u0626\u0628\u0648\u0646 \u0627\u0644\u064a\u0648\u0645 \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628</b><span class="gh-msg">\u062c\u0627\u0631\u064d \u0627\u0644\u062c\u0644\u0628\u2026</span><div class="gh-tl" style="width:100%;display:flex;flex-direction:column;gap:6px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const read = d => [...d.querySelectorAll('.card')].map(c => { const a = c.querySelector('a[href*="/Lessons/TimeTable/"]'), t = c.querySelector('.card-title'); return a && t ? { name: t.textContent.trim(), href: a.href } : null; }).filter(Boolean);
    (async () => {
      const r = await api('madWait', {});
      if (r.error) return say(bar, r.error, 'err');
      if (!r.list.length) return say(bar, `\u0644\u0627 \u064a\u0648\u062c\u062f \u0645\u0639\u0644\u0645 \u063a\u0627\u0626\u0628 \u0627\u0644\u064a\u0648\u0645 (${r.date}) \u0641\u064a \u062a\u0637\u0628\u064a\u0642 \u0627\u0644\u063a\u064a\u0627\u0628.`, 'ok');
      let cards = read(document);
      const pages = [...new Set([...document.querySelectorAll('.pagination a')].map(a => a.href).filter(h => /[?&]Page=\d+/i.test(h)))];
      for (const u of pages) { try { const h = await fetch(u, { credentials: 'same-origin' }).then(x => x.text()); cards = cards.concat(read(new DOMParser().parseFromString(h, 'text/html'))); } catch (e) {} }
      const seen = new Set(); cards = cards.filter(c => !seen.has(c.href) && seen.add(c.href));
      $tl.innerHTML = r.list.map(t => {
        const best = cards.map(c => [c, score(t.name, c.name)]).sort((a, b) => b[1] - a[1])[0];
        const ok = best && best[1] >= 0.5, subs = t.rows.filter(x => x.sub).length;
        return `<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #cde;border-radius:8px;padding:6px 10px"><b style="min-width:180px">${esc(t.name)}</b><span style="color:#556">${t.rows.length} \u062d\u0635\u0629\u060c \u0627\u0644\u0645\u064f\u0633\u0646\u062f \u0627\u0646\u062a\u0638\u0627\u0631\u0647\u0627 \u0641\u064a \u0627\u0644\u062a\u0637\u0628\u064a\u0642 ${subs}</span>`
          + (ok ? `<span style="color:#556">\u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a: ${esc(best[0].name)}</span><a href="${esc(best[0].href.split('#')[0])}#ghwait" style="margin-inline-start:auto;background:#0E8C8C;color:#fff;border-radius:8px;padding:5px 12px;text-decoration:none">\u062a\u0633\u062c\u064a\u0644 \u0627\u0644\u063a\u064a\u0627\u0628 \u0648\u0627\u0644\u0627\u0646\u062a\u0638\u0627\u0631</a>`
            : '<span style="color:#b3261e;margin-inline-start:auto">\u0644\u0645 \u0623\u062c\u062f\u0647 \u0641\u064a \u0645\u062f\u0631\u0633\u062a\u064a \u0628\u0627\u0644\u0627\u0633\u0645\u060c \u0627\u0641\u062a\u062d \u062c\u062f\u0648\u0644\u0647 \u064a\u062f\u0648\u064a\u0627\u064b</span>') + '</div>';
      }).join('');
      say(bar, `${r.list.length} \u0645\u0639\u0644\u0645 \u063a\u0627\u0626\u0628 \u0627\u0644\u064a\u0648\u0645 (${r.date}). \u0627\u0644\u0632\u0631 \u064a\u0641\u062a\u062d \u00ab\u062a\u0633\u062c\u064a\u0644 \u0639\u062f\u0645 \u062a\u0648\u0627\u0641\u0631 \u0627\u0644\u0645\u0639\u0644\u0645\u00bb \u0644\u0647\u060c \u062b\u0645 \u062a\u0643\u0645\u0644 \u0645\u0646 \u0627\u0644\u0634\u0631\u064a\u0637 \u0647\u0646\u0627\u0643.`, 'ok');
    })();
    const $tl = bar.querySelector('.gh-tl');
  }
})();
