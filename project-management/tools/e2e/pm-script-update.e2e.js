// E2E on 8107: the project page boots the script it asks for; with an older copy left in the tab
// (as through pjax after an update), the inline call reads the page's own script.
//   node pm_script_update.js <project url path>
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const page = await (await browser.newContext({ viewport: { width: 1280, height: 800 } })).newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin');
  await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  const loads = [];
  page.on('request', (r) => { if (/exment-pm\/script\.|\/asset\/script/.test(r.url())) { loads.push(r.url()); } });
  await page.goto(BASE + '/' + process.argv[2].replace(/^\/+/, ''), { waitUntil: 'networkidle' });
  const first = await page.evaluate(() => {
    const tag = Array.from(document.scripts).find((s) => /exment-pm\/script\.|\/asset\/script/.test(s.src));
    return { want: tag && tag.src, have: window.PmPortalScriptSrc, bound: !!(document.getElementById('pmportal') || {}).dataset && document.getElementById('pmportal').dataset.ppBound === '1' };
  });
  const r1 = first.want && first.have === first.want && first.bound && loads.length === 1;
  // an older copy in the tab: its address differs and its boot does nothing
  const second = await page.evaluate(async () => {
    window.PmPortalScriptSrc = 'http://old.example/script.old.js';
    window.PmPortalBoot = function () { window.__oldBootRan = true; };
    const root = document.getElementById('pmportal');
    delete root.dataset.ppBound;
    const inline = Array.from(document.scripts).find((s) => !s.src && s.textContent.indexOf('PmPortalScriptSrc === want') >= 0);
    (0, eval)(inline.textContent);
    await new Promise((res) => setTimeout(res, 2500));
    return { have: window.PmPortalScriptSrc, oldRan: !!window.__oldBootRan, bound: root.dataset.ppBound === '1' };
  });
  const r2 = second.have === first.want && !second.oldRan && second.bound;
  console.log(JSON.stringify({ first, loads, second, ok1: r1, ok2: r2, errors: errors.slice(0, 5) }, null, 1));
  await browser.close();
  process.exit(r1 && r2 ? 0 : 1);
})();
