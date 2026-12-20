/* جسر الغياب – يعمل في صفحة «إدارة الحصص» بمنصة مدرستي.
 * - عند ضغط المعلم «حفظ» يقرأ الرصد من الصفحة ويرسل نسخة لتطبيق الغياب (لا يغيّر ما يُرسل لمدرستي).
 * - زر «تعبئة من تطبيق الغياب» يختار حاضر/غائب في الصفحة فقط، والمعلم يراجع ثم يضغط «حفظ» بنفسه.
 * - زر ⏱ بجانب كل طالب = متأخر في تطبيق الغياب فقط (مدرستي لا تسجل التأخر عن الحصة). */
(() => {
  const FORM = 'form#UpdateAttendStudents';
  const VAL = { P: '0', A: '12', L: '34' };

  const api = (action, p) => new Promise(res => {
    try { chrome.runtime.sendMessage({ type: 'api', action, p }, r => res(r || { error: chrome.runtime.lastError?.message || 'لا رد من الإضافة' })); }
    catch (e) { res({ error: 'أعد تحميل الصفحة (تحدّثت الإضافة)' }); }
  });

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
    if (form.tagName !== 'FORM') say(bar, 'الأداة تعمل ✓ – الحفظ غير متاح لهذه الحصة الآن، وسيُنسخ الرصد حين يظهر زر «حفظ».', 'ok');
    api('madPing', {}).then(r => { if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); } });
  }

  const findForm = () => { const f = document.querySelector(FORM); if (f) return f; const tr = document.querySelector('tr.attend-row'); return tr ? (tr.closest('form') || tr.closest('table')) : null; };
  const scan = () => { const f = findForm(); if (f) { attach(f); lateBtns(f); } };
  if (/\/ManageLecture/i.test(location.pathname)) {
    new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
    scan();
  }

  /* ---------- المزامنة من حساب قيادي: صفحة «تقرير متابعة رصد الحضور والغياب اليومي» ----------
   * تقرأ رصد اليوم لكل الفصول وترسله لتطبيق الغياب كل 10 دقائق ما دامت الصفحة مفتوحة والمزامنة مفعّلة.
   * قراءة فقط: لا تضغط «رصد الحضور» ولا «تعديل الحضور». */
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
      if (isAuth(r)) throw new Expired('انتهت جلسة مدرستي');
      if (!r.ok) throw new Error('مدرستي ردت بالرمز ' + r.status);
      const t = await r.text();
      if (post && /<form[^>]+(Login|SignIn|Auth)/i.test(t) && !/^\s*\{/.test(t)) throw new Expired('انتهت جلسة مدرستي');
      try { const j = JSON.parse(t); return j.html || ''; } catch (e) { return t; }
    };
    const dom = h => new DOMParser().parseFromString(h, 'text/html');
    /* حالة الطالب من نص صفحة العرض في مدرستي. (خطأ 2026-12-20: كانت تبحث عن «غائب» فقط فوصل كل الطلاب «حاضر»)
     * PV يتغير مع كل تعديل للقراءة حتى تُعاد قراءة حصص اليوم التي نُقلت بالقراءة القديمة.
     * PV 3 (2026-12-20): تُعاد قراءة حصص اليوم مرة لتُحفظ حالة مدرستي الخام لصفحة «غياب الإداري × مدرستي». */
    const PV = 3;
    const stOf = s => { s = String(s || '').replace(/[\u064B-\u0652\u0640]/g, ''); return /تأخر|متاخر|متأخر/.test(s) ? 'L' : /غائب|غياب|غايب|absent/i.test(s) ? (/بعذر|مستأذن|excused/i.test(s) && !/بدون|بلا عذر/.test(s) ? 'AE' : 'A') : 'P'; };
    const STN = { P: 'حاضر', A: 'غائب', L: 'متأخر', E: 'مستأذن', '-': '' };
    const CELL = { ok: ['#11753a', '#dff3e6', '✓', 'نُقل للتطبيق'], same: ['#11753a', '#f1faf4', '=', 'لا تغيير'], err: ['#b3261e', '#fde7e5', '✗', 'خطأ'], none: ['#667', '#f2f3f5', '–', 'لم يُرصد في مدرستي'], wait: ['#9a6700', '#fff4d6', '⏳', 'بانتظار موافقتك في مدرستي'], skip: ['#1d5fa8', '#e6effa', '◆', 'مرصودة في التطبيق (لم تُغيَّر)'], todo: ['#556', '#fff', '…', 'لم تُقرأ بعد'] };

    /* ---- الشريط ---- */
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>تطبيق الغياب</b><button type="button" class="gh-run"></button><span class="gh-msg"></span>'
      + '<span class="gh-past" style="display:none;margin-inline-start:auto;gap:6px;align-items:center">يوم سابق: <input type="date" class="gh-d" style="padding:4px;border:1px solid #9bb;border-radius:6px"> <button type="button" class="gh-pgo" style="background:#1d5fa8">نقل يوم سابق</button></span>'
      + '<div class="gh-alert" style="display:none;width:100%;padding:10px;border-radius:8px;background:#b3261e;color:#fff;font-weight:700"></div>'
      + '<div style="width:100%;display:flex;gap:6px;align-items:center;flex-wrap:wrap"><button type="button" class="gh-t1">متابعة الرصد</button><button type="button" class="gh-t2" style="background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">سجل التغييرات</button><button type="button" class="gh-t3" style="background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">مطابقة أسماء الطلاب</button><button type="button" class="gh-t4" style="display:none;background:#fff;color:#0E8C8C;border:1px solid #0E8C8C">سحب الطلاب من مدرستي</button><span class="gh-vd" style="color:#556;font-size:12px"></span></div>'
      + '<div class="gh-ros" style="display:none;width:100%;overflow:auto;max-height:420px;font-size:13px"></div>'
      + '<div class="gh-stu" style="display:none;width:100%;overflow:auto;max-height:460px;font-size:13px"></div>'
      + '<div class="gh-grid" style="width:100%;overflow:auto;max-height:360px"></div>'
      + '<div class="gh-chg" style="display:none;width:100%;overflow:auto;max-height:360px;font-size:13px"></div>'
      + '<div class="gh-det" style="display:none;width:100%;padding:8px;border:1px dashed #0E8C8C;border-radius:8px;background:#fff;font-size:13px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const $ = c => bar.querySelector(c);
    const btn = $('.gh-run'), grid = $('.gh-grid'), chg = $('.gh-chg'), det = $('.gh-det');
    const draw = () => { const on = !!st().on; btn.textContent = on ? 'إيقاف المزامنة' : 'تشغيل المزامنة'; btn.style.background = on ? '#b3261e' : ''; };
    let timer = null, ka = null, busy = false, view = today(), tab = 1, isAdmin = false;
    const G = {};   // حالة كل يوم: { periods, classes:{name:{per:cell}} }

    function showTab(n) {
      tab = n; grid.style.display = n === 1 ? '' : 'none'; chg.style.display = n === 2 ? '' : 'none'; ros.style.display = n === 3 ? '' : 'none'; stu.style.display = n === 4 ? '' : 'none'; det.style.display = 'none';
      [1, 2, 3, 4].forEach(i => { const b = $('.gh-t' + i), hid = b.style.display === 'none'; b.style.cssText = (n === i ? '' : 'background:#fff;color:#0E8C8C;border:1px solid #0E8C8C') + (hid ? ';display:none' : ''); });
      $('.gh-vd').textContent = 'اليوم المعروض: ' + view + (view === today() ? ' (اليوم)' : '');
      if (n === 2) loadLog();
    }
    $('.gh-t1').onclick = () => showTab(1);
    $('.gh-t2').onclick = () => showTab(2);
    const ros = $('.gh-ros'), stu = $('.gh-stu');
    $('.gh-t4').onclick = () => { showTab(4); if (!stu.dataset.done) pullStudents(); };

    /* ---- سحب الطلاب من «إدارة الطلاب» في مدرستي (أسماء وفصول) ومقارنتها بالتطبيق ---- */
    let SL = null;
    async function pullStudents() {
      if (busy) { stu.innerHTML = '<div style="padding:8px;color:#9a6700">انتظر حتى تنتهي المزامنة الجارية ثم اضغط مرة أخرى.</div>'; return; }
      const link = document.querySelector('a[href*="/SchoolManagment/Students/ManageStudents"]');
      if (!link) { stu.innerHTML = '<div style="padding:8px;color:#b3261e">لم أجد رابط «إدارة الطلاب» في قائمة مدرستي.</div>'; return; }
      busy = true; stu.dataset.done = '1';
      try {
        const get = async u => { const r = await fetch(u, { credentials: 'same-origin' }); if (isAuth(r)) throw new Expired('انتهت جلسة مدرستي'); if (!r.ok) throw new Error('مدرستي ردت بالرمز ' + r.status); return dom(await r.text()); };
        const read = d => [...d.querySelectorAll('.card')].filter(c => /اسم الفصل/.test(c.innerText)).map(c => {
          const t = c.querySelector('.card-title'); const sp = [...c.querySelectorAll('.smalltitle')].find(x => /اسم الفصل/.test(x.textContent));
          const m = c.outerHTML.match(/checkInputs\(this,\s*(\d+)/);
          return { name: t ? t.textContent.replace(/\s+/g, ' ').trim() : '', cls: sp && sp.nextElementSibling ? sp.nextElementSibling.textContent.replace(/\s+/g, ' ').trim() : '', mid: m ? m[1] : '' };
        }).filter(x => x.name);
        const d1 = await get(link.getAttribute('href'));
        const pl = [...d1.querySelectorAll('.pagination a, a.page-link')];
        const last = Math.max(1, ...pl.map(a => +a.textContent.trim()).filter(n => n > 0));
        const p2 = pl.find(a => a.textContent.trim() === '2');
        const all = read(d1); const seen = new Set(all.map(x => x.mid + '|' + x.name));
        for (let n = 2; n <= last && p2; n++) {
          stu.innerHTML = `<div style="padding:8px;color:#667">جارٍ قراءة طلاب مدرستي: صفحة ${n} من ${last}…</div>`;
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
      stu.innerHTML = '<div style="padding:8px;color:#667">جارٍ المقارنة مع تطبيق الغياب…</div>';
      const r = await api('madStudents', body);
      if (r.error) { stu.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(r.error) + '</div>'; return; }
      const sec = (t, c, inner) => `<div style="margin:8px 0;padding:8px;border:1px solid #cdd;border-radius:8px;background:#fff"><b style="color:${c}">${t}</b>${inner}</div>`;
      let h = `<div style="padding:6px;font-weight:700">${apply ? `✓ اعتُمد: نقل ${r.appliedMoves}، إيقاف ${r.appliedOff}. ` : ''}طلاب مدرستي ${r.total} — متطابقون في الاسم والفصل ${r.same}.</div>`;
      if (r.moved.length) h += sec(`تغيّر فصلهم (${r.moved.length}) — المحدَّد يُنقل في التطبيق لفصل مدرستي`, '#1d5fa8', '<div>' + r.moved.map(x => `<label style="display:block"><input type="checkbox" class="gh-mv" value="${esc(x.id)}" checked> ${esc(x.name)}: ${esc(x.from)} ← <b>${esc(x.to)}</b></label>`).join('') + '</div>');
      if (r.gone.length) h += sec(`في التطبيق وليسوا في مدرستي (${r.gone.length}) — المحدَّد يُوقف (لا يُحذف)`, '#b3261e', '<div>' + r.gone.map(x => `<label style="display:block"><input type="checkbox" class="gh-of" value="${esc(x.id)}"> ${esc(x.name)} (${esc(x.label)})</label>`).join('') + '</div>');
      if (r.new.length) h += sec(`في مدرستي وليسوا في التطبيق (${r.new.length}) — أضفهم من ملف نور لأن رقم الهوية لا يظهر في مدرستي`, '#9a6700', '<div>' + r.new.map(x => `${esc(x.name)} (${esc(x.label)})`).join('، ') + '</div>');
      if (r.fuzzy.length) h += sec(`أسماء مكتوبة بشكل مختلف وتعرّفت عليها الأداة (${r.fuzzy.length})`, '#556', '<div>' + r.fuzzy.map(x => `${esc(x.mname)} = ${esc(x.name)} (${esc(x.label)})`).join('<br>') + '</div>');
      if (r.bad.length) h += sec(`فصول لم أفهم اسمها (${r.bad.length})`, '#b3261e', '<div>' + r.bad.slice(0, 30).map(x => `${esc(x.name)} (${esc(x.cls)})`).join('، ') + '</div>');
      if (r.moved.length || r.gone.length) h += '<button type="button" class="gh-ap" style="margin:6px 0">اعتماد المحدد</button>';
      stu.innerHTML = h;
    }
    stu.addEventListener('click', e => { if (e.target.closest('.gh-ap')) { if (confirm('اعتماد نقل وإيقاف الطلاب المحددين في تطبيق الغياب؟')) planStudents(true); } });
    $('.gh-t3').onclick = () => { showTab(3); if (!ros.dataset.done) roster(); };

    /* ---- مطابقة أسماء الطلاب: اسم كل طالب في مدرستي مقابل التطبيق، وربط ما لم يتطابق ---- */
    async function roster() {
      if (busy) { ros.innerHTML = '<div style="padding:8px;color:#9a6700">انتظر حتى تنتهي المزامنة الجارية ثم اضغط مرة أخرى.</div>'; return; }
      busy = true; ros.dataset.done = '1';
      ros.innerHTML = '<div style="padding:8px;color:#667">جارٍ جمع فصول مدرستي…</div>';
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
          if (!links[cn]) { html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b>: <span style="color:#9a6700">لا توجد حصة مرصودة في آخر 3 أسابيع لقراءة أسمائه</span></div>`; continue; }
          ros.innerHTML = `<div style="padding:8px;color:#667">جارٍ مطابقة ${esc(cn)}…</div>` + html;
          const { v } = await readView(links[cn]);
          const names = (await readList(v)).map(r => r.name);
          const r = await api('madRoster', { classroomId: v('ClassRoomId'), className: cn, names });
          if (r.error) { bad++; html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b>: <span style="color:#b3261e">${esc(r.error)}</span></div>`; continue; }
          const good = !r.unmatched.length && !r.extra.length; good ? ok++ : bad++;
          html += `<div style="padding:6px;border-bottom:1px solid #dde"><b>${esc(cn)}</b> (${esc(r.label)}): ${r.matched} من ${r.total} ${good ? '<span style="color:#11753a;font-weight:700">✓ كل الأسماء متطابقة</span>' : ''}`;
          r.unmatched.forEach(u => {
            const opts = r.extra.map(x => { const c = u.cands.find(y => y.id === x.id); return { id: x.id, name: x.name, sc: c ? c.sc : 0 }; }).sort((a, b) => b.sc - a.sc);
            html += `<div style="margin:4px 12px;color:#b3261e">في مدرستي: <b>${esc(u.name)}</b> ← في التطبيق: <select class="gh-ls" data-n="${esc(u.name)}" style="max-width:260px"><option value="">— اختر الطالب —</option>${opts.map(o => `<option value="${esc(o.id)}">${esc(o.name)}</option>`).join('')}</select> <button type="button" class="gh-lk" style="padding:2px 10px">ربط</button></div>`;
          });
          const left = r.extra.length - r.unmatched.length;
          if (r.extra.length && !r.unmatched.length) html += `<div style="margin:4px 12px;color:#9a6700">في التطبيق ولا يظهر في مدرستي: ${esc(r.extra.map(x => x.name).join('، '))}</div>`;
          else if (left > 0) html += `<div style="margin:4px 12px;color:#9a6700">في التطبيق ${left} طالب لا يقابلهم اسم في مدرستي (يظهرون في القوائم أعلاه)</div>`;
          html += '</div>';
          await sleep(300);
        }
        ros.innerHTML = `<div style="padding:6px;font-weight:700">${ok} فصل متطابق، ${bad} فصل فيه فروق. اختر الطالب المقابل لكل اسم ثم اضغط «ربط»؛ يُحفظ الربط فتعرفه الأداة دائماً.</div>` + html;
      } catch (e) { ros.dataset.done = ''; if (e instanceof Expired) expired(); else ros.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(e.message) + '</div>'; }
      busy = false;
    }
    ros.addEventListener('click', async e => {
      const b = e.target.closest('.gh-lk'); if (!b) return;
      const sel = b.previousElementSibling; if (!sel.value) return;
      b.disabled = true;
      const r = await api('madLink', { name: sel.dataset.n, studentId: sel.value });
      b.disabled = false;
      if (r.error) { b.textContent = '✗ ' + r.error; return; }
      b.parentElement.innerHTML = `<span style="color:#11753a">✓ رُبط «${esc(sel.dataset.n)}» بالطالب ${esc(r.name)}</span>`;
    });

    function drawGrid() {
      const D = G[view];
      if (!D) { grid.innerHTML = '<div style="padding:8px;color:#667">لم يُقرأ هذا اليوم بعد.</div>'; return; }
      const cnt = {}; Object.values(D.classes).forEach(c => Object.values(c).forEach(x => { cnt[x.s] = (cnt[x.s] || 0) + 1; }));
      let h = '<div style="display:flex;gap:10px;flex-wrap:wrap;margin:4px 0 6px;font-size:12px">' + Object.keys(CELL).filter(k => cnt[k]).map(k => `<span style="padding:2px 8px;border-radius:10px;background:${CELL[k][1]};color:${CELL[k][0]};font-weight:700">${CELL[k][2]} ${CELL[k][3]}: ${cnt[k]}</span>`).join('') + '</div>';
      h += '<table style="border-collapse:collapse;width:100%;font-size:12px;background:#fff"><thead><tr><th style="padding:4px;border:1px solid #cdd;text-align:right">الفصل</th>';
      for (let p = 1; p <= D.periods; p++) h += `<th style="padding:4px;border:1px solid #cdd">ح${p}</th>`;
      h += '</tr></thead><tbody>';
      Object.keys(D.classes).forEach(cn => {
        h += `<tr><td style="padding:4px;border:1px solid #cdd;white-space:nowrap">${esc(cn)}</td>`;
        for (let p = 1; p <= D.periods; p++) {
          const x = D.classes[cn][p];
          if (!x) { h += '<td style="border:1px solid #cdd"></td>'; continue; }
          const c = CELL[x.s] || CELL.todo;
          h += `<td data-c="${esc(cn)}" data-p="${p}" title="${esc(c[3] + (x.t ? ' – ' + x.t : ''))}" style="cursor:pointer;text-align:center;padding:4px;border:1px solid #cdd;background:${c[1]};color:${c[0]};font-weight:700">${c[2]}${x.n ? ' <small>غ' + x.n + '</small>' : ''}</td>`;
        }
        h += '</tr>';
      });
      grid.innerHTML = h + '</tbody></table>';
    }
    grid.addEventListener('click', e => {
      const td = e.target.closest('td[data-c]'); if (!td) return;
      const x = G[view].classes[td.dataset.c][td.dataset.p]; const c = CELL[x.s] || CELL.todo;
      let h = `<b>${esc(td.dataset.c)} – الحصة ${td.dataset.p}</b>: <span style="color:${c[0]};font-weight:700">${c[3]}</span>`;
      if (x.t) h += '<br>' + esc(x.t);
      if (x.by) h += '<br>نُسب في التطبيق إلى: ' + esc(x.by);
      if (x.m) h += '<br>' + esc(x.m);
      if (x.d && x.d.length) h += '<br>' + diffTxt(x.d);
      if (x.u && x.u.length) h += '<br><span style="color:#b3261e">لم يُعرف في التطبيق: ' + esc(x.u.join('، ')) + '</span>';
      det.innerHTML = h; det.style.display = '';
    });
    const diffTxt = d => {
      const first = d.every(x => x[1] === '-');
      if (first) { const g = {}; d.forEach(x => (g[x[2]] = g[x[2]] || []).push(x[0])); return 'أول نقل: ' + Object.keys(g).map(k => `<b>${STN[k]}</b>: ${esc(g[k].join('، '))}`).join(' | '); }
      return d.map(x => `${esc(x[0])}: ${STN[x[1]] || 'لم يُرصد'} ← <b>${STN[x[2]]}</b>`).join('<br>');
    };
    async function loadLog() {
      chg.innerHTML = '<div style="padding:8px;color:#667">جارٍ التحميل…</div>';
      const r = await api('madLog', { date: view });
      if (r.error) { chg.innerHTML = '<div style="color:#b3261e;padding:8px">' + esc(r.error) + '</div>'; return; }
      if (!r.rows.length) { chg.innerHTML = '<div style="padding:8px;color:#667">لا تغييرات منقولة في هذا اليوم.</div>'; return; }
      chg.innerHTML = r.rows.map(x => `<div style="padding:6px 4px;border-bottom:1px solid #dde"><b>${esc(String(x.at).slice(11, 16))}</b> – <b>${esc(x.label)}</b> ح${esc(x.period)} – ${esc(x.teacher || x.by)}${x.src === 'past' ? ' <small style="color:#1d5fa8">(يوم سابق)</small>' : ''} – غائب ${x.nA}${x.nL ? '، متأخر ' + x.nL : ''}<br><span style="color:#445">${diffTxt(x.diff)}</span></div>`).join('');
    }

    /* ---- انتهاء الجلسة ---- */
    let flash = null; const title0 = document.title;
    function expired() {
      stopTimers();
      const a = $('.gh-alert');
      a.textContent = '⚠ انتهت جلسة مدرستي فتوقفت المزامنة (' + hm() + '). سجّل الدخول مرة أخرى ثم افتح هذه الصفحة: تستأنف المزامنة وحدها وتكمل رصد اليوم كله.';
      a.style.display = '';
      say(bar, 'المزامنة متوقفة: انتهت الجلسة', 'err');
      if (!flash) flash = setInterval(() => { document.title = document.title === title0 ? '⚠ انتهت جلسة مدرستي' : title0; }, 1200);
      try { const ac = new AudioContext(); [0, 0.35, 0.7].forEach(t => { const o = ac.createOscillator(); o.frequency.value = 880; o.connect(ac.destination); o.start(ac.currentTime + t); o.stop(ac.currentTime + t + 0.2); }); } catch (e) {}
    }
    function stopTimers() { clearInterval(timer); clearInterval(ka); timer = ka = null; }

    /* ---- قراءة يوم من التقرير ---- */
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
            const t = (c.innerText || '').replace(/\s+/g, ' ').replace(/(عرض الحضور|رصد الحضور|مراجعة الطلب|تعديل الحضور)\s*$/, '').trim();
            if (!t) return;
            const a = c.querySelector('a[href*="/AttendStudents/View/"]');
            const s = a ? 'todo' : /بانتظار/.test(t) ? 'wait' : /لم يتم/.test(t) ? 'none' : 'none';
            D.classes[cn][i + 1] = { s, t };
            if (a) cells.push({ href: a.getAttribute('href'), cn, per: i + 1, full });
          });
        });
        if (!fresh) break;
        await sleep(300);
      }
      return { D, cells };
    }
    const shortName = full => (full.match(/-\s*(.+?)\s+(?:الأحد|الاثنين|الثلاثاء|الأربعاء|الخميس|الجمعة|السبت)?$/) || [])[1] || full;

    async function readView(href) {
      const vd = dom(await html(href, false));
      const js = [...vd.scripts].map(x => x.textContent).join('\n');
      const v = n => (js.match(new RegExp('var\\s+' + n + '\\s*=\\s*"([^"]*)"')) || [])[1] || '';
      const txt = ((vd.querySelector('main') || vd.body).innerText || '').replace(/\s+/g, ' ');
      const ver = (txt.match(/آخر تعديل على الحصة:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [صم])/) || [])[1] || (txt.match(/الرصد الأولي:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [صم])/) || [])[1] || '';
      const teacher = ((txt.match(/معلم المادة:\s*(.+?)\s+(?:الرصد الأولي|آخر تعديل)/) || [])[1] || '').trim();
      return { v, ver, teacher };
    }
    async function readList(v) {
      const rows = [];
      for (let pg = 1; pg <= 5; pg++) {
        const ld = dom(await html(v('SearchURL') + '?classRoomId=' + v('ClassRoomId') + '&subjectId=' + v('SubjectId') + '&lectureId=' + v('LectureId') + '&studentAttendDateTicks=' + v('DateAttendTicks') + '&attendStatusId=&studentName=&pageNumber=' + pg, true));
        const trs = [...ld.querySelectorAll('tbody tr')].filter(tr => tr.cells.length >= 2);
        trs.forEach(tr => {
          const name = tr.cells[0].innerText.replace(/\s+/g, ' ').trim();
          /* الحالة من كل خانات الصف بعد الاسم (ومن عناوين الشارات)، لا من الخانة الثانية وحدها */
          const cTx = c => { const se = c.querySelector('select'); if (se) return (se.selectedOptions[0] || {}).textContent || ''; const ck = c.querySelector('input[type=radio]:checked'); if (ck) { const lb = ck.closest('label') || c.querySelector('label[for="' + ck.id + '"]'); return lb ? lb.textContent : ''; } return c.innerText || c.textContent || ''; };
          const tx = [...tr.cells].slice(1).map(c => cTx(c) + ' ' + [...c.querySelectorAll('[title],[data-original-title]')].map(x => x.getAttribute('title') || x.getAttribute('data-original-title')).join(' ')).join(' | ').replace(/\s+/g, ' ').trim().slice(0, 80);
          if (name && !rows.some(r => r.name === name)) rows.push({ mid: 'n:' + name, name, st: stOf(tx), tx });
        });
        if (trs.length < 20) break;
        await sleep(250);
      }
      return rows;
    }

    /* ---- دورة مزامنة ليوم (اليوم أو يوم سابق) ---- */
    async function cycle(date, past) {
      if (busy) return; busy = true;
      const S = st();
      if (!past) { if (S.date !== date) { S.date = date; S.done = {}; } S.done = S.done || {}; }
      const done = past ? {} : S.done;
      let sent = 0, errs = 0;
      try {
        say(bar, (past ? 'جارٍ نقل يوم ' + date : 'جارٍ قراءة رصد اليوم') + ' من مدرستي…');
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
            say(bar, `${past ? 'نقل ' + date : 'مزامنة'}: ${i} من ${cells.length}…`);
            const rows = await readList(v);
            const r = await api('madPush', { date: v('jDateVal'), period: Number(v('LectureId')), classroomId: v('ClassRoomId'), className: c.cn, teacherName: teacher, rows, past: past ? 1 : 0 });
            cell.u = r.unmatched || [];
            if (r.error) { errs++; Object.assign(cell, { s: 'err', m: r.error }); }
            else if (r.skipped) Object.assign(cell, { s: past ? 'skip' : 'same', m: r.skipped, n: 0, d: [] });
            else {
              Object.assign(cell, { s: r.changed ? 'ok' : 'same', n: r.absent, by: r.by || '', d: r.diff || [] , m: r.changed ? 'آخر نقل ' + hm() : '' });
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
        say(bar, (past ? `نقل يوم ${date} انتهى` : `آخر مزامنة ${S.last}`) + `: حصص مرصودة ${cells.length}، نُقل جديد ${sent}` + (errs ? `، أخطاء ${errs}` : '') + (past ? '.' : '. التالية بعد 10 دقائق.'), errs ? 'warn' : 'ok');
      } catch (e) { if (e instanceof Expired) expired(); else say(bar, '✗ ' + e.message, 'err'); }
      busy = false;
    }
    function start() {
      stopTimers();
      cycle(today(), false);
      timer = setInterval(() => { if (view !== today() && !G[view]) view = today(); cycle(today(), false); }, 10 * 60 * 1000);
      /* إبقاء جلسة مدرستي حية: طلب خفيف كل 4 دقائق، ويكشف انتهاءها مبكراً */
      ka = setInterval(async () => { try { const r = await fetch(location.pathname, { credentials: 'same-origin', cache: 'no-store' }); if (isAuth(r)) expired(); } catch (e) {} }, 4 * 60 * 1000);
    }
    btn.addEventListener('click', () => { const S = st(); S.on = !S.on; save(S); draw(); if (S.on) start(); else { stopTimers(); say(bar, 'المزامنة متوقفة.', ''); } });
    $('.gh-pgo').addEventListener('click', async () => {
      const d = $('.gh-d').value;
      if (!d) return say(bar, 'اختر التاريخ أولاً', 'warn');
      if (d >= today()) return say(bar, 'اختر يوماً قبل اليوم', 'warn');
      if (busy) return say(bar, 'انتظر حتى تنتهي القراءة الحالية', 'warn');
      view = d; showTab(1); drawGrid();
      await cycle(d, true);
    });
    draw(); showTab(1); drawGrid();
    api('madPing', {}).then(r => {
      if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); return; }
      if (r.role === 'teacher') { say(bar, 'اربط الأداة بحساب المدير أو الوكيل في تطبيق الغياب لتعمل المزامنة.', 'warn'); return; }
      isAdmin = r.role === 'admin';
      if (isAdmin) { $('.gh-t4').style.display = ''; const p = $('.gh-past'); p.style.display = 'flex'; const y = new Date(); y.setDate(y.getDate() - 1); $('.gh-d').max = ymd(y); const m = new Date(); m.setDate(m.getDate() - 30); $('.gh-d').min = ymd(m); }
      if (st().on) start(); else say(bar, 'اضغط «تشغيل المزامنة» واترك هذه الصفحة مفتوحة ليصل رصد كل المعلمين لتطبيق الغياب.', '');
    });
  }
  /* ---------- حصص الانتظار: معالج «اختيار المعلم البديل» (منسوبو المدرسة > إدارة بيانات المعلمين > الجدول > تسجيل عدم توافر المعلم) ----------
   * يقرأ من تطبيق الغياب من غطّى حصص المعلم الغائب، ويختار «انتظار» في الخطوة 2 والمعلم البديل لكل حصة في الخطوة 3.
   * لا يضغط «إسناد نشر» أبداً: المدير يراجع ثم ينشر بنفسه. */
  if (/\/TeacherStatusWizard/i.test(location.pathname)) wizard();

  function wizard() {
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const sleep = ms => new Promise(r => setTimeout(r, ms));
    const norm = s => String(s || '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة(?=\s|$)/g, 'ه')
      .replace(/(^|\s)(بن|ابن|بنت)(?=\s)/g, ' ').replace(/(^|\s)عبد\s+/g, '$1عبد').replace(/(^|\s)(ابو)\s+/g, '$1ابو').replace(/\s*-\s*/g, ' ').replace(/\s+/g, ' ').trim();
    const score = (a, b) => {
      const x = norm(a).split(' ').filter(Boolean), y = norm(b).split(' ').filter(Boolean);
      if (!x.length || !y.length) return 0;
      if (x.join(' ') === y.join(' ')) return 1;
      if (x[0] !== y[0]) return 0;
      const yy = y.slice(); let c = 0; x.forEach(w => { const i = yy.indexOf(w); if (i >= 0) { c++; yy.splice(i, 1); } });
      return Math.min(c / Math.max(x.length, y.length) + (x[x.length - 1] === y[y.length - 1] ? 0.15 : 0), 0.99);
    };
    const pageText = () => (document.querySelector('main') || document.body).innerText || '';
    const absentName = () => { const m = pageText().match(/اسم المعلم\s*:\s*([^\n]+)/); return m ? m[1].trim() : ''; };
    const gDates = () => (pageText().match(/الموافق بالميلادي\s*(\d{4})\/(\d{1,2})\/(\d{1,2})/g) || []).map(s => { const m = s.match(/(\d{4})\/(\d{1,2})\/(\d{1,2})/); return m[1] + '-' + m[2].padStart(2, '0') + '-' + m[3].padStart(2, '0'); });
    const modalOpen = () => !!document.querySelector('.swal2-container, .modal.show');

    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>حصص الانتظار من تطبيق الغياب</b><button type="button" class="gh-get">جلب الانتظار</button>'
      + '<select class="gh-who" style="display:none;padding:4px;border:1px solid #9bb;border-radius:6px;max-width:260px"></select>'
      + '<button type="button" class="gh-f2" style="display:none">تعبئة «انتظار» للمعلمين (الخطوة 2)</button>'
      + '<button type="button" class="gh-f3" style="display:none">تعبئة المعلم البديل لكل حصة (الخطوة 3)</button>'
      + '<span class="gh-msg"></span><div class="gh-tbl" style="width:100%;font-size:13px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const $ = c => bar.querySelector(c);
    let D = null, cur = null;

    function pick() {
      cur = D && D.list[Number($('.gh-who').value)] || null;
      if (!cur) { $('.gh-tbl').innerHTML = ''; return; }
      const miss = cur.rows.filter(r => !r.sub).length;
      $('.gh-tbl').innerHTML = '<table style="border-collapse:collapse;margin-top:6px;background:#fff"><tr style="background:#dff0f0"><th style="padding:4px 8px">الحصة</th><th style="padding:4px 8px">الفصل</th><th style="padding:4px 8px">المعلم البديل (انتظار) في التطبيق</th></tr>'
        + cur.rows.map(r => `<tr><td style="padding:3px 8px;text-align:center">${r.period}</td><td style="padding:3px 8px">${esc(r.label)}</td><td style="padding:3px 8px;${r.sub ? '' : 'color:#b3261e'}">${r.sub ? esc(r.subName) : 'لم يُسند في التطبيق'}</td></tr>`).join('') + '</table>'
        + (miss ? `<div style="color:#b3261e;margin-top:4px">${miss} حصة بلا انتظار في التطبيق. مدرستي تطلب إسناد كل الحصص قبل النشر، فأسندها في التطبيق أولاً أو اخترها هنا يدوياً.</div>` : '');
      tick();
    }
    $('.gh-who').onchange = pick;

    $('.gh-get').onclick = async () => {
      const ds = gDates(), date = ds[0] || '';
      if (ds.length > 1 && ds[1] !== ds[0]) say(bar, 'تنبيه: بداية التغيب ونهايته ليستا نفس اليوم. اجعلهما نفس يوم الغياب ثم اضغط «جلب الانتظار» مرة أخرى.', 'warn');
      else say(bar, 'جارٍ الجلب…', '');
      const r = await api('madWait', { date, teacher: absentName() });
      if (r.error) return say(bar, r.error, 'err');
      D = r;
      if (!r.list.length) { $('.gh-who').style.display = 'none'; $('.gh-tbl').innerHTML = ''; return say(bar, `لا يوجد في التطبيق معلم غائب أو حصص انتظار يوم ${r.date}.`, 'warn'); }
      const w = $('.gh-who');
      w.innerHTML = r.list.map((t, i) => `<option value="${i}">${esc(t.name)} (${t.rows.length} حصة)</option>`).join('');
      w.style.display = '';
      w.value = r.list[0].score >= 0.5 ? '0' : '0';
      pick();
      if (!(ds.length > 1 && ds[1] !== ds[0])) say(bar, r.list[0].score >= 0.5 ? `انتظار يوم ${r.date} للمعلم ${r.list[0].name}. تأكد أنه نفس المعلم.` : `لم أجد في التطبيق اسماً مطابقاً لـ«${absentName()}». اختر المعلم الغائب من القائمة.`, r.list[0].score >= 0.5 ? 'ok' : 'warn');
    };

    /* الخطوة 2: «حالة الحصة = انتظار» لكل معلم بديل (القائمة مقسمة صفحات، والاختيار يبقى عند التنقل) */
    async function fill2() {
      if (!cur) return say(bar, 'اضغط «جلب الانتظار» أولاً', 'warn');
      const want = [...new Set(cur.rows.filter(r => r.sub).map(r => r.subName))];
      const done = new Set(), pages = new Set();
      const setHere = () => document.querySelectorAll('select.selectaction').forEach(s => {
        const nm = s.dataset.teachername || '';
        const hit = want.find(w => !done.has(w) && score(w, nm) >= 0.6);
        if (!hit) return;
        if (s.value !== '2' && [...s.options].some(o => o.value === '2')) { s.value = '2'; s.dispatchEvent(new Event('change', { bubbles: true })); }
        if (s.value === '2') done.add(hit);
      });
      say(bar, 'جارٍ البحث عن المعلمين في صفحات القائمة…', '');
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
      say(bar, `اختير «انتظار» لـ ${done.size} من ${want.length} معلم.` + (miss.length ? ' لم أجد: ' + miss.join('، ') + ' (اخترهم يدوياً).' : ' اضغط «التالي».'), miss.length ? 'warn' : 'ok');
    }

    /* الخطوة 3: لكل حصة للمعلم الغائب يختار المعلم البديل بحالة «انتظار» */
    async function fill3() {
      if (!cur) return say(bar, 'اضغط «جلب الانتظار» أولاً', 'warn');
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
          if (!r || !r.sub) { miss.push((r ? r.label + ' ح' + r.period : 'حصة غير معروفة') + ' (لا انتظار في التطبيق)'); continue; }
          const o = [...s.options].filter(o => o.value !== '0' && o.getAttribute('action') === '2').map(o => [o, score(r.subName, o.text.replace(/\s*-\s*[^-]*$/, ''))]).sort((a, b) => b[1] - a[1])[0];
          if (!o || o[1] < 0.6) { miss.push(r.label + ' ح' + r.period + ': ' + r.subName + ' غير موجود في القائمة'); continue; }
          if (!o[0].selected) {
            if (modalOpen()) { say(bar, 'أجب عن النافذة المفتوحة في مدرستي ثم اضغط زر التعبئة مرة أخرى.', 'warn'); return; }
            o[0].selected = true; s.dispatchEvent(new Event('change', { bubbles: true }));
            await sleep(400);
          }
          ok++;
        }
      }
      say(bar, `اختير المعلم البديل في ${ok} من ${sels.length} حصة.` + (miss.length ? ' تحقق يدوياً: ' + miss.join('، ') + '.' : ' راجع الحصص ثم اضغط «إسناد نشر» بنفسك.'), miss.length ? 'warn' : 'ok');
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
      if (!['admin', 'principal', 'deputy'].includes(r.role)) return say(bar, 'اربط الأداة بحساب المدير أو الوكيل في تطبيق الغياب.', 'warn');
      say(bar, 'اجعل بداية التغيب ونهايته نفس اليوم، ثم اضغط «جلب الانتظار».', '');
      if (location.hash === '#ghwait') $('.gh-get').click();
    });
  }
  /* ---------- صفحة «إدارة بيانات المعلمين»: المعلمون الغائبون اليوم في تطبيق الغياب، وزر يفتح معالج الانتظار لكل منهم ---------- */
  if (/\/SchoolManagment\/Teachers\/?$/i.test(location.pathname)) teachersPage();
  /* صفحة جدول المعلم: إذا جاءت من زر الأداة (#ghwait) تفتح «تسجيل عدم توافر المعلم» مباشرة */
  if (/\/SchoolManagment\/Lessons\/TimeTable\//i.test(location.pathname) && location.hash === '#ghwait') {
    const go = () => { const a = document.querySelector('a[href*="TeacherStatusWizard"]'); if (a) { location.href = a.href.split('#')[0] + '#ghwait'; return true; } return false; };
    if (!go()) { let n = 0; const t = setInterval(() => { if (go() || ++n > 20) clearInterval(t); }, 300); }
  }

  function teachersPage() {
    const esc = t => String(t == null ? '' : t).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
    const norm = s => String(s || '').replace(/[\u064B-\u0652\u0640]/g, '').replace(/[أإآ]/g, 'ا').replace(/ى/g, 'ي').replace(/ة(?=\s|$)/g, 'ه')
      .replace(/(^|\s)(بن|ابن|بنت)(?=\s)/g, ' ').replace(/(^|\s)عبد\s+/g, '$1عبد').replace(/\s+/g, ' ').trim();
    const score = (a, b) => {
      const x = norm(a).split(' ').filter(Boolean), y = norm(b).split(' ').filter(Boolean);
      if (!x.length || !y.length || x[0] !== y[0]) return 0;
      if (x.join(' ') === y.join(' ')) return 1;
      const yy = y.slice(); let c = 0; x.forEach(w => { const i = yy.indexOf(w); if (i >= 0) { c++; yy.splice(i, 1); } });
      return Math.min(c / Math.max(x.length, y.length) + (x[x.length - 1] === y[y.length - 1] ? 0.15 : 0), 0.99);
    };
    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>الغائبون اليوم في تطبيق الغياب</b><span class="gh-msg">جارٍ الجلب…</span><div class="gh-tl" style="width:100%;display:flex;flex-direction:column;gap:6px"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const read = d => [...d.querySelectorAll('.card')].map(c => { const a = c.querySelector('a[href*="/Lessons/TimeTable/"]'), t = c.querySelector('.card-title'); return a && t ? { name: t.textContent.trim(), href: a.href } : null; }).filter(Boolean);
    (async () => {
      const r = await api('madWait', {});
      if (r.error) return say(bar, r.error, 'err');
      if (!r.list.length) return say(bar, `لا يوجد معلم غائب اليوم (${r.date}) في تطبيق الغياب.`, 'ok');
      let cards = read(document);
      const pages = [...new Set([...document.querySelectorAll('.pagination a')].map(a => a.href).filter(h => /[?&]Page=\d+/i.test(h)))];
      for (const u of pages) { try { const h = await fetch(u, { credentials: 'same-origin' }).then(x => x.text()); cards = cards.concat(read(new DOMParser().parseFromString(h, 'text/html'))); } catch (e) {} }
      const seen = new Set(); cards = cards.filter(c => !seen.has(c.href) && seen.add(c.href));
      $tl.innerHTML = r.list.map(t => {
        const best = cards.map(c => [c, score(t.name, c.name)]).sort((a, b) => b[1] - a[1])[0];
        const ok = best && best[1] >= 0.5, subs = t.rows.filter(x => x.sub).length;
        return `<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;background:#fff;border:1px solid #cde;border-radius:8px;padding:6px 10px"><b style="min-width:180px">${esc(t.name)}</b><span style="color:#556">${t.rows.length} حصة، المُسند انتظارها في التطبيق ${subs}</span>`
          + (ok ? `<span style="color:#556">في مدرستي: ${esc(best[0].name)}</span><a href="${esc(best[0].href.split('#')[0])}#ghwait" style="margin-inline-start:auto;background:#0E8C8C;color:#fff;border-radius:8px;padding:5px 12px;text-decoration:none">تسجيل الغياب والانتظار</a>`
            : '<span style="color:#b3261e;margin-inline-start:auto">لم أجده في مدرستي بالاسم، افتح جدوله يدوياً</span>') + '</div>';
      }).join('');
      say(bar, `${r.list.length} معلم غائب اليوم (${r.date}). الزر يفتح «تسجيل عدم توافر المعلم» له، ثم تكمل من الشريط هناك.`, 'ok');
    })();
    const $tl = bar.querySelector('.gh-tl');
  }
})();
