#!/usr/bin/env node
// ExmentPM: the pictures of a page by Exment's short-lived addresses (POST files/urls, signed-files.js).
//
//   node project-management/tools/test-pm-signed-files.js
//
// signed-files.js is run with a small fake document and a fake fetch. Checked: only /files/<uuid> of this site
// is asked for (by uuid; another form keeps its own address); the pictures that come into view and the others
// waiting on the page are asked for in one request, at most 50 each; a file missing in the answer, an error,
// 404 (the entry switched off), 422, 429 and no answer in 3 s give the picture its own address; after a failure
// the entry is not asked again for a while (404: not again by this page); what is kept lives at most 10 minutes
// (or what the answer says) in the memory of the page only; a short address that has ended goes back to the
// picture's own once; without the entry (7.3, switched off) nothing is asked.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'signed-files.js'), 'utf8');
const CTL = fs.readFileSync(path.join(PM, 'PmPortalController.php'), 'utf8');
const INDEX = fs.readFileSync(path.join(PM, 'resources', 'views', 'index.blade.php'), 'utf8');

let failed = 0;
async function test(name, fn) {
    try { await fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.stack ? e.stack.split('\n').slice(0, 2).join(' / ') : e)); }
}
const U = (n) => 'a385010c-0000-4000-8000-' + String(n).padStart(12, '0');
const ORIGIN = 'https://pm.example.com';

function page(opts) {
    opts = opts || {};
    const posts = [];
    const timers = [];
    const listeners = {};
    const imgs = [];
    let observed = [];
    function img(url) {
        const attrs = { 'data-pp-fsrc': url };
        const el = {
            tagName: 'IMG', src: '', __ppSf: false,
            getAttribute: (k) => (k in attrs ? attrs[k] : null), setAttribute: (k, v) => { attrs[k] = String(v); },
            removeAttribute: (k) => { delete attrs[k]; }, matches: (s) => s === 'img[data-pp-fsrc]' && 'data-pp-fsrc' in attrs,
            attrs,
        };
        imgs.push(el);
        return el;
    }
    const ctx = {
        esc: (s) => String(s),
        Date, Math, JSON, Promise, parseInt, Object, Array, String, Infinity, URL,
        setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
        clearTimeout: (id) => { if (timers[id - 1]) { timers[id - 1].fn = null; } },
        document: {
            getElementById: (id) => (id === 'pmportal' ? { getAttribute: () => (opts.entry === undefined ? '/files/urls' : opts.entry) } : null),
            querySelector: () => ({ getAttribute: () => 'token' }),
            querySelectorAll: (s) => (s === 'img[data-pp-fsrc]' ? imgs.filter((i) => 'data-pp-fsrc' in i.attrs) : []),
            addEventListener: (ev, fn) => { (listeners[ev] = listeners[ev] || []).push(fn); },
            documentElement: {},
        },
        IntersectionObserver: function (cb) { this.observe = (el) => observed.push(el); this.unobserve = () => {}; ctx.__see = (list) => cb(list.map((t) => ({ isIntersecting: true, target: t }))); },
        MutationObserver: function () { this.observe = () => {}; },
        AbortController: function () { this.signal = {}; this.abort = () => {}; },
        fetch: (url, init) => {
            const body = JSON.parse(init.body);
            posts.push({ url, files: body.files, csrf: init.headers['X-CSRF-TOKEN'], method: init.method });
            const answer = opts.answer ? opts.answer(body.files, posts.length) : { status: 200, urls: Object.fromEntries(body.files.map((f) => [f, { url: 'https://s3.example.com/' + f + '?X-Amz-Signature=x', expires_in: 600 }])) };
            if (answer === 'never') { return new Promise(() => {}); }
            return Promise.resolve({ ok: answer.status >= 200 && answer.status < 300, status: answer.status, json: () => Promise.resolve({ urls: answer.urls }) });
        },
    };
    ctx.window = { location: { origin: ORIGIN, href: ORIGIN + '/plugins/exment_pm/PJ' }, parent: null, AbortController: true, IntersectionObserver: true, MutationObserver: true,
        addEventListener: () => {} };
    ctx.window.parent = ctx.window;
    ctx.Event = function (name) { this.type = name; };
    vm.runInNewContext(SRC + '\nthis.sfImgAttrs = sfImgAttrs; this.sfId = sfId; this.SF = SF; this.sfWatch = sfWatch; this.sfUnsign = sfUnsign; this.sfCopy = sfCopy; this.sfPaste = sfPaste; this.sfDrag = sfDrag;', ctx);
    const run = async () => {
        for (let k = 0; k < 5; k++) {
            const due = timers.filter((t) => t.fn && t.ms <= 30);
            due.forEach((t) => { const f = t.fn; t.fn = null; f(); });
            await new Promise((r) => setImmediate(r));
        }
    };
    const timeout = async () => { timers.filter((t) => t.fn && t.ms >= 3000).forEach((t) => { const f = t.fn; t.fn = null; f(); }); await run(); };
    return {
        ctx, posts, imgs, img, run, timeout,
        see: async (list) => { list.forEach((i) => ctx.sfWatch(i)); ctx.__see(list); await run(); },
        error: (el) => (listeners.error || []).forEach((fn) => fn({ target: el })),
    };
}

(async function () {
    await test('only /files/<uuid> of this site is asked for, by its uuid', () => {
        const p = page();
        assert.strictEqual(p.ctx.sfId('/files/' + U(1)), U(1));
        assert.strictEqual(p.ctx.sfId(ORIGIN + '/files/' + U(1)), U(1));
        assert.strictEqual(p.ctx.sfId('/files/pm_issue/' + U(1)), null, '<table>/<name>: its own address');
        assert.strictEqual(p.ctx.sfId('https://other.example.com/files/' + U(1)), null);
        assert.strictEqual(p.ctx.sfId('/files/' + U(1) + '?dl=1'), null);
        assert.ok(/^ data-pp-fsrc=/.test(p.ctx.sfImgAttrs('/files/' + U(1))), 'waits for its short address');
        assert.ok(/^ src="\/files\/pm_issue\//.test(p.ctx.sfImgAttrs('/files/pm_issue/' + U(1))) && /loading="lazy"/.test(p.ctx.sfImgAttrs('/files/pm_issue/' + U(1))));
    });

    await test('without the entry (7.3, switched off): nothing asked, the picture by its own address, lazily', async () => {
        const p = page({ entry: '' });
        const a = p.ctx.sfImgAttrs('/files/' + U(1));
        assert.ok(/^ src="\/files\//.test(a) && /loading="lazy"/.test(a));
        assert.strictEqual(p.posts.length, 0);
    });

    await test('the pictures in view and the others waiting: one request (CSRF token), the short addresses shown', async () => {
        const p = page();
        const shown = [1, 2, 3].map((n) => p.img('/files/' + U(n)));
        const below = [4, 5].map((n) => p.img('/files/' + U(n)));
        await p.see(shown);
        assert.strictEqual(p.posts.length, 1);
        assert.deepStrictEqual(p.posts[0].files.sort(), [1, 2, 3, 4, 5].map(U).sort());
        assert.strictEqual(p.posts[0].csrf, 'token');
        assert.ok(shown.every((i) => /^https:\/\/s3\.example\.com\//.test(i.src) && i.getAttribute('data-pp-fnorm')));
        assert.ok(below.every((i) => i.src === ''), 'below the view: not read yet');
        await p.see(below);
        assert.strictEqual(p.posts.length, 1, 'scrolled to: from what is kept, nothing asked');
        assert.ok(below.every((i) => /s3\.example\.com/.test(i.src)));
    });

    await test('at most 50 files a request', async () => {
        const p = page();
        const many = Array.from({ length: 120 }, (_, n) => p.img('/files/' + U(n + 1)));
        await p.see(many);
        assert.deepStrictEqual(p.posts.map((x) => x.files.length), [50, 50, 20]);
    });

    await test('a file missing in the answer: its own address, not asked again', async () => {
        const p = page({ answer: (files) => ({ status: 200, urls: Object.fromEntries(files.filter((f, i) => i % 2).map((f) => [f, { url: 'https://s3.example.com/' + f, expires_in: 600 }])) }) });
        const list = [1, 2, 3, 4].map((n) => p.img('/files/' + U(n)));
        await p.see(list);
        assert.deepStrictEqual(list.map((i) => /s3/.test(i.src) ? 'short' : i.src === '/files/' + list.indexOf(i) ? '' : 'own'), ['own', 'short', 'own', 'short']);
        const again = p.img('/files/' + U(1));
        await p.see([again]);
        assert.strictEqual(p.posts.length, 1);
        assert.strictEqual(again.src, '/files/' + U(1));
    });

    for (const status of [500, 419, 422, 429]) {
        await test('the entry answers ' + status + ': every picture by its own address; not asked again for a while', async () => {
            const p = page({ answer: () => ({ status, urls: {} }) });
            const list = [1, 2].map((n) => p.img('/files/' + U(n)));
            await p.see(list);
            assert.ok(list.every((i) => i.src === i.attrs['data-pp-fnorm'] || /^\/files\//.test(i.src)));
            assert.ok(p.ctx.SF.offUntil > Date.now() && p.ctx.SF.offUntil < Infinity);
            assert.ok(/^ src="\/files\//.test(p.ctx.sfImgAttrs('/files/' + U(3))), 'the next pictures: their own address at once');
            assert.strictEqual(p.posts.length, 1);
        });
    }

    await test('404 (the entry switched off since the page was drawn): not asked again by this page', async () => {
        const p = page({ answer: () => ({ status: 404, urls: {} }) });
        await p.see([p.img('/files/' + U(1))]);
        assert.strictEqual(p.ctx.SF.offUntil, Infinity);
    });

    await test('no answer in 3 s: own addresses, the entry let be', async () => {
        const p = page({ answer: () => 'never' });
        const list = [1, 2].map((n) => p.img('/files/' + U(n)));
        await p.see(list);
        assert.ok(list.every((i) => i.src === ''), 'still waiting');
        await p.timeout();
        assert.ok(list.every((i) => i.src === '/files/' + U(list.indexOf(i) + 1)));
        assert.ok(p.ctx.SF.offUntil > Date.now());
    });

    await test('kept at most 10 minutes (less when the answer says so), a little before its end', async () => {
        const p = page({ answer: (files) => ({ status: 200, urls: { [files[0]]: { url: 'https://s3.example.com/a', expires_in: 900 }, [files[1]]: { url: 'https://s3.example.com/b', expires_in: 120 } } }) });
        const now = Date.now();
        await p.see([p.img('/files/' + U(1)), p.img('/files/' + U(2))]);
        const a = p.ctx.SF.map[U(1)].until - now;
        const b = p.ctx.SF.map[U(2)].until - now;
        assert.ok(a <= 570 * 1000 + 50 && a > 560 * 1000, String(a));
        assert.ok(b <= 90 * 1000 + 50 && b > 80 * 1000, String(b));
    });

    await test('a short address that has ended: back to the picture\'s own once, not asked again', async () => {
        const p = page();
        const i = p.img('/files/' + U(7));
        await p.see([i]);
        assert.ok(/s3/.test(i.src));
        p.error(i);
        assert.strictEqual(i.src, '/files/' + U(7));
        assert.strictEqual(i.getAttribute('data-pp-fback'), '1');
        assert.strictEqual(p.ctx.SF.map[U(7)].url, null);
        p.error(i);
        assert.strictEqual(i.src, '/files/' + U(7), 'its own address failing: nothing more');
    });

    await test('nothing in localStorage; the page asks the entry only when it is drawn with it (route there and switched on)', () => {
        assert.ok(!/(local|session)Storage\s*[.[]/.test(SRC), 'no storage of the browser is written or read');
        assert.ok(/!config\('exment\.file_urls_batch', false\)\s*\|\| !\\Illuminate\\Support\\Facades\\Route::has\('exment\.files_urls'\)/.test(CTL));
        assert.ok(INDEX.indexOf('data-pp-files-urls="{{ \\App\\Plugins\\ExmentPM\\PmPortalController::filesUrlsEntry() ?? \'\' }}"') > 0, 'drawn with the page, not in the kept data');
        assert.ok(CTL.indexOf("'files_urls' =>") < 0, 'not in the project\'s data (kept for 10 minutes)');
    });

    await test('a short address never goes into kept text: put back to the picture\'s own (raw and in HTML)', async () => {
        const p = page({ entry: ORIGIN + '/admin/files/urls', answer: (files) => ({ status: 200, urls: { [files[0]]: { url: 'https://s3.example.com/x?a=1&X-Amz-Signature=s', expires_in: 600 } } }) });
        await p.see([p.img('/files/' + U(9))]);
        const own = ORIGIN + '/admin/files/' + U(9);
        assert.strictEqual(p.ctx.sfUnsign('see https://s3.example.com/x?a=1&X-Amz-Signature=s end'), 'see ' + own + ' end');
        assert.strictEqual(p.ctx.sfUnsign('<img src="https://s3.example.com/x?a=1&amp;X-Amz-Signature=s">'), '<img src="' + own + '">');
        assert.strictEqual(p.ctx.sfUnsign('no address'), 'no address');
    });

    await test('pasted into a field of the page (an address copied by the browser\'s menu): its own address', async () => {
        const p = page({ entry: ORIGIN + '/admin/files/urls', answer: (files) => ({ status: 200, urls: { [files[0]]: { url: 'https://s3.example.com/y?X-Amz-Signature=s', expires_in: 600 } } }) });
        await p.see([p.img('/files/' + U(10))]);
        let put = null; let prevented = false; let events = 0;
        const area = { tagName: 'TEXTAREA', selectionStart: 0, selectionEnd: 0, setRangeText: (t) => { put = t; }, dispatchEvent: () => { events++; } };
        p.ctx.sfPaste({ target: area, clipboardData: { getData: () => '![p](https://s3.example.com/y?X-Amz-Signature=s)' }, preventDefault: () => { prevented = true; } });
        assert.ok(prevented && put === '![p](' + ORIGIN + '/admin/files/' + U(10) + ')' && events === 1, put);
        put = null; prevented = false;
        p.ctx.sfPaste({ target: area, clipboardData: { getData: () => 'plain words' }, preventDefault: () => { prevented = true; } });
        assert.ok(!prevented && put === null, 'other text: pasted as it is');
    });

    await test('a picture dragged out of the page carries its own address', () => {
        const p = page();
        const set = {};
        const img = { getAttribute: (k) => ({ 'data-pp-fnorm': '/files/' + U(11), alt: 'p' })[k] || null };
        p.ctx.sfDrag({ target: { closest: () => img }, dataTransfer: { setData: (k, v) => { set[k] = v; } } });
        assert.strictEqual(set['text/uri-list'], '/files/' + U(11));
        assert.ok(/^<img src="\/files\//.test(set['text/html']));
    });

    await test('what the editors of this page save goes through it (the issue\'s form, a comment, a comment edited)', () => {
        const read = (n) => fs.readFileSync(path.join(PM, 'resources', 'js', 'src', n), 'utf8');
        assert.ok(/return sfUnsign\(el\.value\);/.test(read('form-fields.js')));
        assert.ok(/var text = statusOnly \? '' : sfUnsign\(submittedBox\.value\);/.test(read('writes.js')));
        assert.ok(/var next = sfUnsign\(area\.value\)\.trim\(\);/.test(read('comments.js')));
        // copying from the page: the selection by own addresses (copy and cut), and a paste and a drag
        assert.ok(/addEventListener\('copy', sfCopy, true\)/.test(SRC) && /addEventListener\('cut', sfCopy, true\)/.test(SRC)
            && /addEventListener\('dragstart', sfDrag, true\)/.test(SRC) && /addEventListener\('paste', sfPaste, true\)/.test(SRC));
    });

    console.log(failed === 0 ? 'all passed' : failed + ' failed');
    process.exit(failed === 0 ? 0 : 1);
})();
