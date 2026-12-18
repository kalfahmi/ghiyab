const $ = id => document.getElementById(id);
const msg = m => new Promise(r => chrome.runtime.sendMessage(m, r));
async function show() {
  const s = await msg({ type: 'status' });
  $('in').hidden = s.linked; $('out').hidden = !s.linked;
  $('who').textContent = s.name || ''; $('base').value = s.base;
}
$('li').onclick = async () => {
  $('e').textContent = '';
  const r = await msg({ type: 'login', u: $('u').value.trim(), pw: $('pw').value, base: $('base').value.trim() });
  $('pw').value = '';
  if (r.error) $('e').textContent = r.error; else show();
};
$('lo').onclick = async () => { await msg({ type: 'logout' }); show(); };
show();
