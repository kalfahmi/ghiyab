const $ = id => document.getElementById(id);
const msg = m => new Promise(r => chrome.runtime.sendMessage(m, r));
async function show() {
  const s = await msg({ type: 'status' });
  $('in').hidden = s.linked; $('out').hidden = !s.linked;
  $('who').textContent = s.name || ''; $('base').value = s.base;
  if (!s.linked) loadNames();
}
async function loadNames() {
  const r = await msg({ type: 'names', base: $('base').value.trim() });
  const sel = $('u'); sel.innerHTML = '';
  if (r.error) { sel.innerHTML = '<option value="">تعذر تحميل الأسماء</option>'; $('e').textContent = r.error; return; }
  sel.add(new Option('اختر اسمك', ''));
  r.list.forEach(x => sel.add(new Option(x.name + (x.role ? ' – ' + x.role : ''), x.u)));
}
$('base').onchange = loadNames;
$('li').onclick = async () => {
  $('e').textContent = '';
  const r = await msg({ type: 'login', u: $('u').value, pw: $('pw').value, base: $('base').value.trim() });
  $('pw').value = '';
  if (r.error) $('e').textContent = r.error; else show();
};
$('lo').onclick = async () => { await msg({ type: 'logout' }); show(); };
show();
