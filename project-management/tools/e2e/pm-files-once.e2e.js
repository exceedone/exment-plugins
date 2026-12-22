// ExmentPM in a browser: the /files requests when an issue is opened, by file and by address.
//
//   PM_BASE=http://localhost:8107 node pm-files-once.e2e.js <project code>
//
// The project needs an issue whose subject has "twenty attachments" (pictures, csv, xlsx, docx, pdf, text) and
// comments with pictures. Printed for: the issue's own address (#issue-), after scrolling to the end; the list
// (the panel's frame made ahead), a pointer resting on the row, the issue opened in the panel, after scrolling
// it to the end. Each file should be asked for at most once, and nothing before the issue is shown.
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const CODE = process.argv[2] || 'LAZYIMG';
(async () => {
  const browser = await chromium.launch({ channel: process.env.PM_CHANNEL || 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin'); await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  let reqs = [];
  ctx.on('request', (r) => { const u = r.url(); if (/\/files\//.test(u)) { reqs.push({ m: r.method(), u: u.replace(BASE, ''), f: r.frame() === page.mainFrame() ? 'page' : 'frame' }); } });
  const report = (label) => {
    const byUuid = {}; const byAddr = {};
    reqs.forEach((r) => {
      const id = (r.u.match(/([0-9a-f]{8}-[0-9a-f-]{27})/) || [])[1] || r.u;
      byUuid[id] = (byUuid[id] || 0) + 1;
      const a = r.m + ' ' + r.u.replace(/[0-9a-f]{8}-[0-9a-f-]{27}/, '<uuid>');
      byAddr[a] = (byAddr[a] || 0) + 1;
    });
    const twice = Object.values(byUuid).filter((n) => n > 1).length;
    console.log(label + ': ' + reqs.length + ' requests, ' + Object.keys(byUuid).length + ' files, ' + twice + ' asked more than once; by address '
      + JSON.stringify(byAddr) + '; where ' + JSON.stringify(reqs.reduce((o, r) => { o[r.f] = (o[r.f] || 0) + 1; return o; }, {})));
  };
  const scrollAll = async (target) => {
    await target.evaluate(async () => {
      const el = document.scrollingElement || document.documentElement;
      for (let y = 0; y <= el.scrollHeight; y += 300) { el.scrollTo(0, y); await new Promise((r) => setTimeout(r, 150)); }
    });
  };
  await page.goto(BASE + '/plugins/exment_pm/' + CODE, { waitUntil: 'networkidle' });
  const href = await page.evaluate(() => {
    const a = Array.from(document.querySelectorAll('a[href*="#issue-"]')).find((x) => /twenty attachments/.test(x.textContent));
    return a ? a.getAttribute('href') : null;
  });
  const key = href ? href.split('#issue-')[1] : null;
  console.log('issue', key);
  // A: the issue's own address, opened by itself (a new tab)
  await page.goto('about:blank');
  reqs = [];
  await page.goto(BASE + '/plugins/exment_pm/' + CODE + '#issue-' + key, { waitUntil: 'networkidle' });
  await page.waitForTimeout(3000);
  report('A  #issue- opened');
  await scrollAll(page);
  await page.waitForTimeout(3000);
  report('A+ after scrolling to the end');
  // B: from the list, in the panel (a fresh context: nothing cached)
  const ctx2 = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const p2 = await ctx2.newPage();
  await p2.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await p2.fill('input[name=username]', 'admin'); await p2.fill('input[name=password]', 'adminadmin');
  await Promise.all([p2.waitForNavigation({ waitUntil: 'networkidle' }), p2.click('button[type=submit]')]);
  ctx2.on('request', (r) => { const u = r.url(); if (/\/files\//.test(u)) { reqs.push({ m: r.method(), u: u.replace(BASE, ''), f: r.frame() === p2.mainFrame() ? 'page' : 'frame' }); } });
  reqs = [];
  await p2.goto(BASE + '/plugins/exment_pm/' + CODE + '#issues', { waitUntil: 'networkidle' });
  await p2.waitForTimeout(2500);
  report('B0 the list (the panel\'s frame made ahead)');
  reqs = [];
  const row = p2.locator('a[href*="#issue-' + key + '"]').first();
  await row.hover();
  await p2.waitForTimeout(2000);
  report('B1 a pointer resting on the row (read ahead)');
  reqs = [];
  await row.click();
  await p2.waitForSelector('.pp-ipanel.on .pp-ipanel-frame.on', { timeout: 20000 }).catch(() => {});
  await p2.waitForTimeout(3500);
  report('B2 opened in the panel');
  const fr = p2.frames().find((f) => f !== p2.mainFrame() && /exment_pm/.test(f.url()));
  if (fr) { await scrollAll(fr); }
  await p2.waitForTimeout(3000);
  report('B3 after scrolling the panel to the end');
  await browser.close();
})();
