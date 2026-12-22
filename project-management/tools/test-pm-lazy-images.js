#!/usr/bin/env node
// ExmentPM: opening an issue asks for each file at most once, and for a picture only when it comes into view.
//
//   node project-management/tools/test-pm-lazy-images.js
//
// An issue of 20 attachments and 10 pictures in comments asked for all of them at once (each a whole start
// of Exment, 4-5 s when they queued), and the preview cards asked twice for each file (HEAD, then the file
// through the server: ?stream=1). Checked here: the pictures (the list of the issue's files, a picture in a
// comment, a picture in text written as HTML) carry loading="lazy" and decoding="async"; the thumbnails keep
// their box (width and height); a preview card reads its file once (no HEAD; a big file let go after its
// headers), a failure is not asked again by every drawing, a picture is shown from its own address (not
// through the server); every picture is read before printing. pvLoad (attach-preview.js) is run with a fake
// fetch.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8').replace(/\r\n/g, '\n');
const DETAIL = read('issue-detail.js');
const PREVIEW = read('attach-preview.js');
const BOOT = read('boot.js');

let failed = 0;
async function test(name, fn) {
    try { await fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
}
function functionSource(source, name) {
    const start = source.indexOf('function ' + name + '(');
    assert.ok(start >= 0, 'function ' + name + ' is not in the source');
    let depth = 0;
    for (let i = source.indexOf('{', start); i < source.length; i++) {
        if (source[i] === '{') { depth++; }
        if (source[i] === '}' && --depth === 0) { return source.slice(start, i + 1); }
    }
    throw new Error('function ' + name + ' does not end');
}

// pvLoad with a fake fetch: what it asked for, and answers by address
function loader(answers) {
    const asked = [];
    const ctx = {
        PV_MAX: 20 * 1024 * 1024,
        window: { AbortController: true },
        AbortController: function () { this.signal = {}; this.abort = () => { asked.push('abort'); }; },
        fetch: (url, init) => {
            asked.push((init && init.method ? init.method : 'GET') + ' ' + url);
            const a = answers[url] || { status: 200, length: 10 };
            return Promise.resolve({
                ok: a.status >= 200 && a.status < 300, status: a.status,
                headers: { get: (h) => (h === 'Content-Length' ? String(a.length) : null) },
                arrayBuffer: () => Promise.resolve({ byteLength: a.length }),
            });
        },
        Promise,
    };
    vm.runInNewContext('var PV_BUF = {}; var PV_FAILED = {};\n' + functionSource(PREVIEW, 'pvLoad') + '\nthis.pvLoad = pvLoad;', ctx);
    return { ctx, asked };
}
const settle = () => new Promise((r) => setImmediate(r));

(async function () {
    await test('the issue\'s files: a thumbnail is read when it comes into view, in its box (72 x 54)', () => {
        const fn = functionSource(DETAIL, 'renderIssueFiles');
        assert.ok(fn.indexOf('\'<img\' + sfImgAttrs(f.url) + \' alt="\' + esc(f.name) + \'" width="72" height="54">\'') > 0, fn);
        // the attributes: lazily by its own address without Exment's entry (signed-files.js)
        const attrs = new Function('esc', fs.readFileSync(path.join(SRC, 'signed-files.js'), 'utf8').match(/    function sfImgAttrs\(url\) \{[\s\S]*?\n    \}/)[0]
            + '\nfunction sfEntry() { return null; } function sfId() { return null; } function sfKept() { return null; }\nreturn sfImgAttrs;')((s) => String(s));
        assert.strictEqual(attrs('/files/u1'), ' src="/files/u1" loading="lazy" decoding="async"');
    });

    await test('a picture in a comment (markdown): loading="lazy" decoding="async", its address as written (one address)', () => {
        const fn = functionSource(DETAIL, 'renderCommentText');
        assert.ok(fn.indexOf('\'<img\' + sfImgAttrs(unesc(href)) + \' alt="\' + attrWords(alt) + \'"></a>\'') > 0);
    });

    await test('a picture in text written as HTML (description, wiki): lazy when shown, the stored text as it was', () => {
        const fn = functionSource(DETAIL, 'mdSanitizeNode');
        assert.ok(/if \(tag === 'img'\) \{\s*child\.setAttribute\('loading', 'lazy'\);\s*child\.setAttribute\('decoding', 'async'\);/.test(fn));
        // kept by the cleaning that runs until the text stops changing
        assert.ok(/var MD_ALLOW_ATTR = \{[^}]*loading: 1, decoding: 1[,} ]/.test(DETAIL));
        // the text that is saved is not touched: only what is shown (renderRichText) goes through it
        assert.ok(/function renderRichText\(text\) \{[\s\S]*?mdSanitizeHtml\(s\)/.test(DETAIL));
    });

    await test('a preview card reads its file once: no HEAD before it, one request through the server', async () => {
        assert.ok(PREVIEW.indexOf("method: 'HEAD'") < 0, 'no HEAD request any more');
        const { ctx, asked } = loader({});
        const a = ctx.pvLoad('/files/u1', 1024);
        const b = ctx.pvLoad('/files/u1', 1024);
        assert.strictEqual(a, b, 'the same request for the card and the window');
        await a;
        await ctx.pvLoad('/files/u1', 1024);
        assert.deepStrictEqual(asked, ['GET /files/u1?stream=1']);
    });

    await test('a file over the card\'s size: let go after its headers (folded); read whole only when opened', async () => {
        const { ctx, asked } = loader({ '/files/big?stream=1': { status: 200, length: 5 * 1024 * 1024 } });
        let err = null;
        await ctx.pvLoad('/files/big', 1024 * 1024).catch((e) => { err = e; });
        assert.strictEqual(err && err.message, 'fold');
        assert.deepStrictEqual(asked, ['GET /files/big?stream=1', 'abort']);
        await settle();
        const whole = await ctx.pvLoad('/files/big', 0, true);
        assert.strictEqual(whole.byteLength, 5 * 1024 * 1024, 'opened: read whole');
    });

    await test('a failure is not asked again by every drawing of the issue; a click asks again', async () => {
        const { ctx, asked } = loader({ '/files/gone?stream=1': { status: 404, length: 0 } });
        await ctx.pvLoad('/files/gone', 1024).catch(() => {});
        await settle();
        await ctx.pvLoad('/files/gone', 1024).catch(() => {});
        await ctx.pvLoad('/files/gone', 1024).catch(() => {});
        assert.deepStrictEqual(asked, ['GET /files/gone?stream=1'], 'drawn again: not asked again');
        await ctx.pvLoad('/files/gone', 0, true).catch(() => {});
        assert.strictEqual(asked.length, 2, 'opened by a click: asked again');
    });

    await test('a picture\'s preview is shown from its own address (the browser\'s one request), not through the server', () => {
        const fn = functionSource(PREVIEW, 'pvPicture');
        assert.ok(/el\.src = href;/.test(fn) && /el\.loading = 'lazy'/.test(fn));
        assert.ok(/if \(pvKind\(name\) === 'image'\) \{ pvPicture\(bd, href, name, false\); return; \}/.test(functionSource(PREVIEW, 'pvOpen')));
        assert.ok(/if \(pvKind\(name\) === 'image'\) \{ pvPicture\(bd, href, name, true\); return; \}/.test(functionSource(PREVIEW, 'pvCardFill')));
    });

    await test('a card is read when it is on the screen (no margin ahead)', () => {
        assert.ok(/\}, \{ rootMargin: '0px' \}\) : null;/.test(PREVIEW));
    });

    await test('before printing, every picture is read', () => {
        assert.ok(/window\.addEventListener\('beforeprint', function onPpPrint\(\) \{[\s\S]*?querySelectorAll\('img\[loading="lazy"\]'\)[\s\S]*?img\.loading = 'eager';/.test(BOOT));
    });

    console.log(failed === 0 ? 'all passed' : failed + ' failed');
    process.exit(failed === 0 ? 0 : 1);
})();
