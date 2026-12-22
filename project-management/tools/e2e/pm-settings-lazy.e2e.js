// ExmentPM in a browser: the settings tab's pane is read when the tab is shown, not with the page.
//
//   node pm-settings-lazy.e2e.js <project code> [out dir]
//
// As the manager (admin / adminadmin): the page has no pane; the tab shows it (one request, show?pp_settings=1),
// its first section reads the project and can be switched; a direct link (#settings) shows it too, and so
// does a pointer resting on the tab ahead of the click. As a member who may not manage (PM_MEMBER /
// PM_MEMBER_PASSWORD): no tab, no pane, and the pane asked for alone is refused.
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const CODE = process.argv[2];
const OUT = process.argv[3] || '';
if (!CODE) { console.error('usage: node pm-settings-lazy.e2e.js <project code> [out dir]'); process.exit(2); }

let bad = 0;
const check = (name, ok, extra) => { console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok ? '' : '  ' + JSON.stringify(extra))); if (!ok) { bad++; } };

async function signIn(browser, user, password) {
  const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', user);
  await page.fill('input[name=password]', password);
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  return page;
}

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const page = await signIn(browser, 'admin', 'adminadmin');
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  let asked = [];
  page.on('request', (r) => { if (/pp_settings=1/.test(r.url())) { asked.push(r.url()); } });
  const url = BASE + '/plugins/exment_pm/' + CODE;
  const shot = async (name) => { if (OUT) { await page.screenshot({ path: OUT.replace(/[\\/]+$/, '') + '/' + name + '.png' }); } };

  await page.goto(url, { waitUntil: 'networkidle' });
  let s = await page.evaluate(() => ({ lazy: !!document.querySelector('#pp-settings[data-pp-lazy]'), nav: !!document.querySelector('.pp-set-nav'), bytes: document.documentElement.outerHTML.length }));
  check('the page: the settings tab without its pane, nothing asked for', s.lazy && !s.nav && asked.length === 0, { s, asked });
  console.log('     the page: ' + s.bytes + ' characters of HTML');

  await page.click('.bl-tab[data-scr="settings"]');
  await page.waitForSelector('#pp-settings.on .pp-set-nav', { timeout: 20000 });
  await page.waitForSelector('#pp-settings .pp-set-body:not([hidden])', { timeout: 20000 });
  s = await page.evaluate(() => ({
    hash: location.hash, lazy: !!document.querySelector('#pp-settings[data-pp-lazy]'),
    sections: Array.from(document.querySelectorAll('#pp-settings .pp-set-nav a[data-sec]')).map((a) => a.getAttribute('data-sec')),
    fields: document.querySelectorAll('#pp-settings .pp-set-body input, #pp-settings .pp-set-body textarea, #pp-settings .pp-set-body select').length,
    title: (document.querySelector('#pp-settings .pp-set-title') || {}).textContent,
  }));
  check('the tab: the pane read once and shown, its first section with its fields', asked.length === 1 && !s.lazy && s.sections.length > 2 && s.fields > 0 && /#settings/.test(s.hash), { s, asked });
  await shot('settings-basic');
  const second = s.sections[1];
  await page.click('#pp-settings .pp-set-nav a[data-sec="' + second + '"]');
  await page.waitForTimeout(800);
  s = await page.evaluate((sec) => ({ on: (document.querySelector('#pp-settings .pp-set-nav a.on') || {}).getAttribute ? document.querySelector('#pp-settings .pp-set-nav a.on').getAttribute('data-sec') : null, sec }), second);
  check('another section of the pane opens', s.on === second, s);
  await shot('settings-' + second);
  await page.click('.bl-tab[data-scr="issues"]');
  await page.click('.bl-tab[data-scr="settings"]');
  await page.waitForTimeout(500);
  check('the tab again: not read again', asked.length === 1, asked);

  // a direct link to the tab
  asked = [];
  await page.goto('about:blank');
  await page.goto(url + '#settings', { waitUntil: 'networkidle' });
  await page.waitForSelector('#pp-settings.on .pp-set-body:not([hidden])', { timeout: 20000 });
  check('a direct link (#settings): the pane read and shown', asked.length === 1, asked);
  await shot('settings-direct');

  // a pointer resting on the tab reads it ahead
  asked = [];
  await page.goto(url, { waitUntil: 'networkidle' });
  await page.hover('.bl-tab[data-scr="settings"]');
  await page.waitForTimeout(1500);
  const ahead = asked.length;
  await page.click('.bl-tab[data-scr="settings"]');
  await page.waitForSelector('#pp-settings.on .pp-set-body:not([hidden])', { timeout: 20000 });
  check('a pointer on the tab: read ahead, the click shows it without asking again', ahead === 1 && asked.length === 1, { ahead, asked });
  check('no error of the page\'s script', errors.length === 0, errors);

  // a member who may not manage
  if (process.env.PM_MEMBER) {
    const m = await signIn(browser, process.env.PM_MEMBER, process.env.PM_MEMBER_PASSWORD || '');
    await m.goto(url, { waitUntil: 'networkidle' });
    const ms = await m.evaluate(() => ({ tab: !!document.querySelector('.bl-tab[data-scr="settings"]'), pane: !!document.querySelector('#pp-settings') }));
    const r = await m.evaluate(async (u) => { const x = await fetch(u + '?pp_settings=1', { credentials: 'same-origin' }); return { status: x.status, mark: x.headers.get('X-PP-Settings'), len: (await x.text()).length }; }, url);
    check('a member who may not manage: no settings tab, no pane, the pane asked for alone is refused', !ms.tab && !ms.pane && r.status === 403 && r.len === 0, { ms, r });
  }

  await browser.close();
  console.log(bad === 0 ? 'all ok' : bad + ' failed');
  process.exit(bad === 0 ? 0 : 1);
})();
