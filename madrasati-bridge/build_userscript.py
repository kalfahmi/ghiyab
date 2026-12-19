"""يبني jisr.user.js (نسخة الجوال) من content.js و content.css.
الناتج ASCII فقط (الحروف العربية \\uXXXX) حتى لا يفسد الترميز إن خدمه الخادم بلا charset."""
import pathlib, re, json
d = pathlib.Path(__file__).parent
core = (d / 'content.js').read_text('utf-8')
css = (d / 'content.css').read_text('utf-8') + ".gh-link{display:flex;flex-wrap:wrap;gap:6px;width:100%}.gh-link select,.gh-link input{flex:1 1 160px;padding:7px;border:1px solid #9bb;border-radius:8px;font:inherit;font-size:16px}\n.gh-chip{position:fixed;bottom:8px;left:8px;z-index:99999;background:#0E8C8C;color:#fff;font:12px Tahoma,sans-serif;padding:3px 8px;border-radius:10px;opacity:.85;pointer-events:none}\n"
adapter = (d / 'us_adapter.js').read_text('utf-8')
start = core.index("  const api = (action, p)"); end = core.index("  function ctx(form)")
body = core[:start] + adapter + core[end:]
body = body.replace("(() => {", "(() => {\n  const st = document.createElement('style'); st.textContent = " + json.dumps(css) + "; document.head.appendChild(st);\n  const chip = document.createElement('div'); chip.className = 'gh-chip'; chip.textContent = 'جسر الغياب يعمل'; document.body.appendChild(chip);", 1)
ver = json.loads((d / 'manifest.json').read_text('utf-8'))['version']
head = f"""// ==UserScript==
// @name         Jisr Alghiyab - Madrasati bridge
// @namespace    https://kalfahmi.com/ghiyab
// @version      {ver}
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
"""
esc = re.sub(r'[^\x00-\x7f]', lambda m: '\\u%04x' % ord(m.group(0)), body)
(d / 'jisr.user.js').write_text(head + esc, 'ascii')
print('ok', ver)
