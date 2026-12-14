// ExmentPM in a browser: an issue opened over the list it was clicked in (the panel from the right).
//
//   node pm-issue-panel.e2e.js <project code> [out dir]
//
// The dashboard (its 「自分が担当」 tab needs two rows or more) and the issue list of the project
// (two issues or more). For each: a plain click opens the panel over the page, the address takes
// the issue's hash, next shows the next row, Esc and Back close it and the page under it is
// still there. Then a phone's width. Screenshots go to the out dir when one is given.
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const CODE = process.argv[2];
const OUT = process.argv[3] || '';
if (!CODE) { console.error('usage: node pm-issue-panel.e2e.js <project code> [out dir]'); process.exit(2); }

let bad = 0;
const check = (name, ok, extra) => { console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok ? '' : '  ' + JSON.stringify(extra))); if (!ok) { bad++; } };

(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const page = await (await browser.newContext({ viewport: { width: 1440, height: 900 } })).newPage();
  let requests = [];
  page.on('request', (r) => { if (/\/plugins\/exment_pm/.test(r.url()) && !/\.(js|css)(\?|$)/.test(r.url())) { requests.push(r.method() + ' ' + r.url().replace(BASE, '') + (r.frame() === page.mainFrame() ? '' : ' [frame]')); } });
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin');
  await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);

  const shown = async () => { await page.waitForSelector('.pp-ipanel.on .pp-ipanel-frame.on', { timeout: 20000 }); await page.waitForTimeout(500); };
  const state = () => page.evaluate(() => ({
    open: !!window.PmIssuePanel && window.PmIssuePanel.isOpen(), hash: location.hash, path: location.pathname,
    pos: (document.querySelector('.pp-ipanel-pos') || {}).textContent,
    screen: (document.querySelector('#pmportal .bl-screen.on') || {}).id,
  }));
  const shot = async (name) => { if (OUT) { await page.screenshot({ path: OUT.replace(/[\\/]+$/, '') + '/' + name + '.png' }); } };
  const frameTitle = () => {
    const f = page.frames().find((fr) => fr !== page.mainFrame() && /exment_pm/.test(fr.url()));
    return f ? f.evaluate(() => (document.querySelector('.bl-dtitle') || {}).textContent || '') : '';
  };

  // the dashboard
  requests = [];
  await page.goto(BASE + '/plugins/exment_pm', { waitUntil: 'networkidle' });
  check('the dashboard asks for nothing more than its page', requests.length === 1, requests);
  await page.click('[data-tab="assigned"]');
  const rows = await page.evaluate(() => Array.from(document.querySelectorAll('[data-body="assigned"] a.pp-row')).map((a) => a.getAttribute('href')));
  requests = [];
  await page.locator('[data-body="assigned"] a.pp-row').first().click();
  await shown();
  let s = await state();
  check('dashboard: a row opens the panel, the address has the hash', s.open && s.hash === '#' + rows[0].split('#')[1] && s.pos === '1 / ' + rows.length, s);
  // the light page of the issue (the project's page with that issue alone), and nothing read ahead
  const framePages = requests.filter((r) => /^GET .*\[frame\]$/.test(r));
  check('dashboard: one request for the frame: the light page of the issue', framePages.length === 1 && /\?pp_issue=/.test(framePages[0]) && rows[0].split('#')[0].indexOf(framePages[0].replace(/^GET | \[frame\]$/g, '').split('?')[0]) >= 0, requests);
  check('dashboard: the frame shows the issue', (await frameTitle()).length > 0, null);
  await shot('dashboard-panel');
  await page.click('.pp-ipanel [data-act="next"]');
  await page.waitForTimeout(300);
  await shown();
  s = await state();
  check('dashboard: next is the second row', s.hash === '#' + rows[1].split('#')[1] && s.pos === '2 / ' + rows.length, s);
  await page.keyboard.press('Escape');
  await page.waitForTimeout(500);
  s = await state();
  check('dashboard: Esc closes it, the hash is gone', !s.open && s.hash === '', s);
  await page.locator('[data-body="assigned"] a.pp-row').first().click();
  await shown();
  await page.goBack();
  await page.waitForTimeout(500);
  s = await state();
  check('dashboard: Back closes it, the dashboard stays', !s.open && /\/plugins\/exment_pm$/.test(s.path), s);

  // the issue list of a project
  await page.goto('about:blank');
  await page.goto(BASE + '/plugins/exment_pm/' + CODE + '#issues', { waitUntil: 'networkidle' });
  const keys = await page.evaluate(() => Array.from(document.querySelectorAll('#pp-issue-rows tr[data-issue] a.bl-key')).map((a) => a.getAttribute('href')));
  await page.locator('#pp-issue-rows tr[data-issue] a.bl-key').first().click();
  await shown();
  s = await state();
  check('list: a row opens the panel over the list', s.open && s.screen === 'pp-issues' && s.hash === keys[0], s);
  await shot('list-panel');
  requests = [];
  await page.click('.pp-ipanel [data-act="next"]');
  await page.waitForTimeout(800);
  s = await state();
  check('list: next is the second row, with one request (the inside of its light page)', s.hash === keys[1] && requests.filter((r) => /^GET .*\[frame\]$/.test(r) && !/stamp|\/data/.test(r)).length === 1 && requests.some((r) => /pp_part=1/.test(r)), [s, requests]);
  await page.goBack();
  await page.waitForTimeout(800);
  s = await state();
  check('list: Back closes it, the list is on the screen', !s.open && s.screen === 'pp-issues' && /^#issues/.test(s.hash), s);
  // the address of an issue on the project's page is the issue's own screen, as it always was
  await page.goto('about:blank');
  await page.goto(BASE + '/plugins/exment_pm/' + CODE + keys[0], { waitUntil: 'networkidle' });
  s = await state();
  check('the address of an issue: its own screen, no panel', !s.open && s.screen === 'pp-issue', s);

  // a phone
  await page.setViewportSize({ width: 390, height: 800 });
  await page.goto(BASE + '/plugins/exment_pm', { waitUntil: 'networkidle' });
  await page.click('[data-tab="assigned"]');
  await page.locator('[data-body="assigned"] a.pp-row').first().click();
  await shown();
  const box = await page.evaluate(() => { const r = document.querySelector('.pp-ipanel-box').getBoundingClientRect(); return { x: r.left, w: r.width, h: r.height, vw: innerWidth, vh: innerHeight }; });
  check('a phone: the panel is the whole screen', box.x === 0 && box.w === box.vw && box.h === box.vh, box);
  await shot('dashboard-panel-phone');

  await browser.close();
  console.log(bad ? bad + ' failed' : 'all passed');
  process.exit(bad ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
