// E2E of ExmentPM's key search (see README.md): in project B's list, an issue of project A by its issue
// key, by A's key-number, by the number alone, and from the URL (#issues?kw=). Usage:
//   node pm_keysearch.js '<json from pm_e2e_setup.php>' <out dir>
const { chromium } = require('playwright-core');
const fs = require('fs');
const path = require('path');
const info = JSON.parse(process.argv[2]);
const OUT = process.argv[3];
fs.mkdirSync(OUT, { recursive: true });
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const abs = (u) => (u.startsWith('http') ? u : BASE + u).replace(/^http:\/\/localhost(?!:)/, BASE);
(async () => {
  const browser = await chromium.launch({ channel: 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 860 }, locale: 'ja-JP' });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push(String(e)));
  page.on('console', (m) => { if (m.type() === 'error') { errors.push(m.text()); } });
  const calls = [];
  page.on('response', (r) => { if (r.url().includes('/search?')) { calls.push(r.status() + ' ' + r.url().replace(BASE, '')); } });
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin');
  await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  const results = [];
  const check = async (label, how, word) => {
    if (how === 'url') {
      await page.goto(abs(info.b) + '#issues?kw=' + encodeURIComponent(word), { waitUntil: 'networkidle' });
    } else {
      await page.goto(abs(info.b) + '#issues', { waitUntil: 'networkidle' });
      await page.fill('#pp-f-kw', '');
      await page.type('#pp-f-kw', word, { delay: 30 });
    }
    await page.waitForTimeout(1800);
    const box = await page.evaluate(() => { const b = document.getElementById('pp-xpj'); return b ? { hidden: b.hidden, text: b.textContent, exists: true } : { exists: false }; });
    const ok = box.exists && !box.hidden && (box.text || '').includes(info.key);
    await page.screenshot({ path: path.join(OUT, label + '.png') });
    results.push({ label, word, ok, box });
  };
  await check('1-issue-key', 'type', info.ik);
  await check('2-project-key', 'type', info.key);
  await check('3-number', 'type', String(info.id));
  await check('4-url-kw', 'url', info.ik);
  // the bar's search: the issue first
  await page.goto(abs(info.b), { waitUntil: 'networkidle' });
  await page.fill('#pp-top-q', info.ik);
  await page.waitForTimeout(1500);
  const top = await page.evaluate(() => { const a = document.querySelector('.pp-top-res a'); return a ? a.textContent : null; });
  results.push({ label: '5-top-search', word: info.ik, ok: !!top && top.includes(info.key), top });
  console.log(JSON.stringify({ results, calls, errors: errors.slice(0, 8) }, null, 1));
  await browser.close();
  process.exit(results.every((r) => r.ok) ? 0 : 1);
})();
