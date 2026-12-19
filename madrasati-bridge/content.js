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
    const today = () => { const d = new Date(); return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
    const html = async (url, post) => {
      const r = await fetch(url, { method: post ? 'POST' : 'GET', headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
      if (!r.ok) throw new Error('مدرستي ردت بالرمز ' + r.status);
      const t = await r.text();
      if (/\/Auth/i.test(r.url)) throw new Error('انتهت جلسة مدرستي – سجّل الدخول مرة أخرى');
      try { const j = JSON.parse(t); return j.html || ''; } catch (e) { return t; }
    };
    const dom = h => new DOMParser().parseFromString(h, 'text/html');
    const stOf = s => /متأخر/.test(s) ? 'L' : /غائب/.test(s) ? (/بدون/.test(s) ? 'A' : (/بعذر/.test(s) ? 'AE' : 'A')) : 'P';

    const bar = document.createElement('div');
    bar.className = 'gh-bar';
    bar.innerHTML = '<b>تطبيق الغياب</b><button type="button" class="gh-run"></button><span class="gh-msg"></span><div class="gh-log" style="width:100%;font-size:12px;color:#556;max-height:110px;overflow:auto"></div>';
    const host = document.querySelector('main') || document.body;
    host.insertBefore(bar, host.firstChild);
    const btn = bar.querySelector('.gh-run'), log = bar.querySelector('.gh-log');
    const line = m => { const d = document.createElement('div'); d.textContent = new Date().toLocaleTimeString('ar-SA', { hour: '2-digit', minute: '2-digit' }) + ' – ' + m; log.prepend(d); while (log.children.length > 40) log.lastChild.remove(); };
    const draw = () => { const on = !!st().on; btn.textContent = on ? 'إيقاف المزامنة' : 'تشغيل المزامنة'; btn.style.background = on ? '#b3261e' : ''; };
    let timer = null, busy = false;

    async function cycle() {
      if (busy) return; busy = true;
      const S = st(); const date = today();
      if (S.date !== date) { S.date = date; S.done = {}; }
      S.done = S.done || {};
      let sent = 0, same = 0, errs = 0;
      try {
        say(bar, 'جارٍ قراءة رصد اليوم من مدرستي…');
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
            const ver = (txt.match(/آخر تعديل على الحصة:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [صم])/) || [])[1] || (txt.match(/الرصد الأولي:\s*([^ ]+ [0-9\/]+ - [0-9:]+ [صم])/) || [])[1] || '';
            if (k && k.ver === ver) { k.chk = now; same++; save(S); continue; }
            const teacher = ((txt.match(/معلم المادة:\s*(.+?)\s+(?:الرصد الأولي|آخر تعديل)/) || [])[1] || '').trim();
            const rows = [];
            for (let pg = 1; pg <= 5; pg++) {
              const ld = dom(await html(v('SearchURL') + '?classRoomId=' + v('ClassRoomId') + '&subjectId=' + v('SubjectId') + '&lectureId=' + v('LectureId') + '&studentAttendDateTicks=' + v('DateAttendTicks') + '&attendStatusId=&studentName=&pageNumber=' + pg, true));
              const trs = [...ld.querySelectorAll('tbody tr')].filter(tr => tr.cells.length >= 2);
              trs.forEach(tr => { const name = tr.cells[0].innerText.replace(/\s+/g, ' ').trim(); if (name && !rows.some(r => r.name === name)) rows.push({ mid: 'n:' + name, name, st: stOf(tr.cells[1].innerText) }); });
              if (trs.length < 20) break;
              await sleep(250);
            }
            const className = (c.cls.match(/-\s*(.+?)\s+(?:الأحد|الاثنين|الثلاثاء|الأربعاء|الخميس|الجمعة|السبت)?$/) || [])[1] || c.cls;
            const r = await api('madPush', { date: v('jDateVal'), period: Number(v('LectureId')), classroomId: v('ClassRoomId'), className, teacherName: teacher, rows });
            if (r.error) { errs++; line('✗ ' + className + ' ح' + v('LectureId') + ': ' + r.error); }
            else if (r.skipped) { same++; }
            else { S.done[c.href] = { ver, chk: now }; save(S); if (r.changed) { sent++; line('✓ ' + className + ' ح' + v('LectureId') + ' (' + (r.by || teacher) + '): غائب ' + r.absent + (r.late ? '، متأخر ' + r.late : '') + (r.unmatched && r.unmatched.length ? ' – لم يُعرف: ' + r.unmatched.join('، ') : '')); } else same++; }
          } catch (e) { errs++; line('✗ ' + e.message); }
          await sleep(400);
        }
        S.last = new Date().toLocaleTimeString('ar-SA', { hour: '2-digit', minute: '2-digit' }); save(S);
        say(bar, `آخر مزامنة ${S.last}: حصص مرصودة ${cells.length}، أُرسل جديد ${sent}` + (errs ? `، أخطاء ${errs}` : '') + '. التالية بعد 10 دقائق.', errs ? 'warn' : 'ok');
      } catch (e) { say(bar, '✗ ' + e.message, 'err'); }
      busy = false;
    }
    function start() { if (timer) clearInterval(timer); cycle(); timer = setInterval(cycle, 10 * 60 * 1000); }
    btn.addEventListener('click', () => { const S = st(); S.on = !S.on; save(S); draw(); if (S.on) start(); else { clearInterval(timer); timer = null; say(bar, 'المزامنة متوقفة.', ''); } });
    draw();
    api('madPing', {}).then(r => {
      if (r.error) { say(bar, r.error, 'err'); if (typeof linkUI === 'function' && r.nolink) linkUI(bar); return; }
      if (r.role === 'teacher') say(bar, 'اربط الأداة بحساب المدير أو الوكيل في تطبيق الغياب لتعمل المزامنة.', 'warn');
      else if (st().on) start(); else say(bar, 'اضغط «تشغيل المزامنة» واترك هذه الصفحة مفتوحة ليصل رصد كل المعلمين لتطبيق الغياب.', '');
    });
  }
})();
