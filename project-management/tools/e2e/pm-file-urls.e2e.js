// ExmentPM in a browser: the pictures of an issue by Exment's short-lived addresses (POST files/urls), and
// what happens when the entry answers otherwise.
//
//   PM_BASE=http://localhost:8107 PM_MODE=ok node pm-file-urls.e2e.js <project code>
//
// The project needs an issue whose subject has "twenty attachments" with pictures (attachments and in comments).
// PM_MODE names what the entry is made to answer on the test site (a stub there): ok, some (a third of the files
// left out), 404, 422, slow (answers after 5 s), broken (addresses that have ended), none (no entry: Exment 7.3, or
// the entry switched off: exment.file_urls_batch false), real (Exment's own entry: one request; what its disk signs).
// The issue is opened by its own address and scrolled to the end; then every picture must be shown, each file
// asked for once at most by its short address and once more by its own only where the mode says so.
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const CODE = process.argv[2] || 'LAZYIMG';
const MODE = process.env.PM_MODE || 'ok';

let bad = 0;
const check = (name, ok, extra) => { console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok ? '' : '  ' + JSON.stringify(extra))); if (!ok) { bad++; } };

(async () => {
  const browser = await chromium.launch({ channel: process.env.PM_CHANNEL || 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin'); await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  await page.goto(BASE + '/plugins/exment_pm/' + CODE, { waitUntil: 'networkidle' });
  const href = await page.evaluate(() => {
    const a = Array.from(document.querySelectorAll('a[href*="#issue-"]')).find((x) => /twenty attachments/.test(x.textContent));
    return a ? a.getAttribute('href') : null;
  });
  const key = href.split('#issue-')[1];
  const reqs = [];
  ctx.on('request', (r) => { if (/\/files(-ended)?\//.test(r.url())) { reqs.push(r.method() + ' ' + r.url().replace(BASE, '')); } });
  await page.goto('about:blank');
  const started = Date.now();
  await page.goto(BASE + '/plugins/exment_pm/' + CODE + '#issue-' + key, { waitUntil: 'networkidle' });
  await page.waitForTimeout(MODE === 'slow' ? 4500 : 2500);
  await page.evaluate(async () => {
    const el = document.scrollingElement;
    for (let y = 0; y <= el.scrollHeight; y += 300) { el.scrollTo(0, y); await new Promise((r) => setTimeout(r, 150)); }
  });
  await page.waitForTimeout(MODE === 'slow' ? 4500 : 3000);
  const shown = await page.evaluate(() => {
    const imgs = Array.from(document.querySelectorAll('#pp-d-files img, #pp-d-timeline img, .bl-md img'));
    return {
      all: imgs.length,
      loaded: imgs.filter((i) => i.complete && i.naturalWidth > 0).length,
      waiting: imgs.filter((i) => i.getAttribute('data-pp-fsrc')).length,
      shortLinks: Array.from(document.querySelectorAll('a[href]')).filter((a) => /sig=/.test(a.getAttribute('href'))).length,
      inStorage: Object.keys(localStorage).filter((k) => /sig=/.test(localStorage.getItem(k) || '')).length,
    };
  });
  const posts = reqs.filter((r) => /^POST .*files\/urls/.test(r)).length;
  const short = reqs.filter((r) => /sig=/.test(r)).length;
  const own = reqs.filter((r) => /^GET \/files\/[0-9a-f-]{36}$/.test(r)).length;
  console.log('mode ' + MODE + ': ' + reqs.length + ' requests (POST files/urls ' + posts + ', short ' + short + ', own ' + own + '); pictures ' + JSON.stringify(shown) + ' in ' + (Date.now() - started) + ' ms');
  check('every picture shown', shown.all > 0 && shown.loaded === shown.all && shown.waiting === 0, shown);
  check('no short-lived address in a link or in localStorage', shown.shortLinks === 0 && shown.inStorage === 0, shown);
  if (MODE === 'ok') { check('one request for the addresses, every picture by its short one', posts === 1 && own === 0, { posts, own }); }
  if (MODE === 'some') { check('the files missing in the answer by their own address, the others by the short one', posts === 1 && own > 0 && short > 0, { posts, own, short }); }
  if (MODE === '404' || MODE === '422' || MODE === 'slow') { check('the entry fails: every picture by its own address', posts >= 1 && short === 0 && own > 0, { posts, own, short }); }
  if (MODE === 'broken') { check('an address that has ended: back to the picture\'s own once', posts === 1 && own > 0, { posts, own, short }); }
  if (MODE === 'real') { check('Exment\'s entry: one request for the addresses of the issue', posts === 1, { posts, own, short }); }
  if (MODE === 'none') { check('no entry: nothing asked of it, every picture by its own address', posts === 0 && short === 0, { posts, own }); }
  await browser.close();
  console.log(bad === 0 ? 'all ok' : bad + ' failed');
  process.exit(bad === 0 ? 0 : 1);
})();
