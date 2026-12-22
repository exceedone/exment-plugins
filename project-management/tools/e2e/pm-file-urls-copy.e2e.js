// ExmentPM in a browser: a short-lived address of a picture never goes into text that is kept. The issue is opened,
// one of its pictures is given a short address as signed-files.js gives it (the address in the page's memory, the
// picture's own in data-pp-fnorm), and then: the issue's text is selected and copied (the clipboard's HTML and text
// carry the picture's own address), and the short address is pasted into the comment box (its own address goes in).
//
//   PM_BASE=http://localhost:8107 node pm-file-urls-copy.e2e.js <project code>
const { chromium } = require('playwright-core');
const BASE = process.env.PM_BASE || 'http://localhost:8107';
const CODE = process.argv[2] || 'LAZYIMG';

let bad = 0;
const check = (name, ok, extra) => { console.log((ok ? 'ok   ' : 'FAIL ') + name + (ok ? '' : '  ' + JSON.stringify(extra))); if (!ok) { bad++; } };

(async () => {
  const browser = await chromium.launch({ channel: process.env.PM_CHANNEL || 'msedge', headless: true });
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  await ctx.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE });
  const page = await ctx.newPage();
  await page.goto(BASE + '/auth/login', { waitUntil: 'networkidle' });
  await page.fill('input[name=username]', 'admin'); await page.fill('input[name=password]', 'adminadmin');
  await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle' }), page.click('button[type=submit]')]);
  await page.goto(BASE + '/plugins/exment_pm/' + CODE, { waitUntil: 'networkidle' });
  const href = await page.evaluate(() => {
    const a = Array.from(document.querySelectorAll('a[href*="#issue-"]')).find((x) => /twenty attachments/.test(x.textContent));
    return a ? a.getAttribute('href') : null;
  });
  await page.goto(BASE + '/plugins/exment_pm/' + CODE + '#issue-' + href.split('#issue-')[1], { waitUntil: 'networkidle' });
  await page.waitForTimeout(2500);
  const SHORT = 'https://storage.example.com/bucket/file?X-Amz-Expires=900&X-Amz-Signature=abc';
  const own = await page.evaluate((short) => {
    const img = document.querySelector('.bl-md img');
    const own = img.getAttribute('src') || img.getAttribute('data-pp-fsrc');
    const id = own.match(/[0-9a-f]{8}-[0-9a-f-]{27}/)[0];
    window.__ppSignedFiles.map[id] = { url: short, until: Date.now() + 600000 };
    img.removeAttribute('data-pp-fsrc');
    img.setAttribute('data-pp-fnorm', own);
    img.src = short;
    return own;
  }, SHORT);
  // copy the description (its picture) as a person selects it
  await page.evaluate(() => {
    const md = document.querySelector('.bl-md');
    const range = document.createRange();
    range.selectNodeContents(md);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
  });
  await page.keyboard.press('Control+C');
  const clip = await page.evaluate(async () => {
    const items = await navigator.clipboard.read();
    const out = {};
    for (const item of items) {
      for (const type of item.types) { out[type] = await (await item.getType(type)).text(); }
    }
    return out;
  });
  check('copied from the page: the HTML has the picture\'s own address, not the short one',
    (clip['text/html'] || '').indexOf(own) >= 0 && (clip['text/html'] || '').indexOf('X-Amz-Signature') < 0, clip);
  check('and the text has no short address', (clip['text/plain'] || '').indexOf('X-Amz-Signature') < 0, clip['text/plain']);
  // paste the short address (as copied by the browser's own menu) into the comment box: a paste event of the page
  // (the box sits in the dock, which may be folded here)
  await page.evaluate((short) => {
    const t = document.getElementById('pp-cmt-text');
    t.value = '';
    const dt = new DataTransfer();
    dt.setData('text/plain', '![p](' + short + ')');
    t.dispatchEvent(new ClipboardEvent('paste', { clipboardData: dt, bubbles: true, cancelable: true }));
  }, SHORT);
  const typed = await page.$eval('#pp-cmt-text', (t) => t.value);
  check('pasted into the comment box: the picture\'s own address goes in', typed.indexOf(own.replace(/^https?:\/\/[^/]+/, '')) >= 0 && typed.indexOf('X-Amz-Signature') < 0, typed);
  await browser.close();
  console.log(bad === 0 ? 'all ok' : bad + ' failed');
  process.exit(bad === 0 ? 0 : 1);
})();
