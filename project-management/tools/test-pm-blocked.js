#!/usr/bin/env node
// ExmentPM: an answer refused before it reached Exment (a firewall, a proxy).
//
//   node project-management/tools/test-pm-blocked.js
//
// A firewall in front of the site answers a save with a page of its own: a 403
// and no JSON, or a sign-in page with 200. Exment 7.3 shows its notice of the
// block (ExmentBlockedNotice); the forms of the dashboard (a new project) and
// of the settings said "no permission" under it, from the 403. They now ask
// Exment's check (ExmentBlockedNotice.isBlockedXhr) and say the save was
// refused on its way. Without Exment's check (an older Exment) a 403 that is
// not JSON is taken as a block.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const VIEWS = path.join(__dirname, '..', 'ExmentPM', 'resources', 'views');
const FILES = ['list.blade.php', '_settings.blade.php', 'settings.blade.php'];
const source = {};
for (const f of FILES) { source[f] = fs.readFileSync(path.join(VIEWS, f), 'utf8'); }

let failed = 0;
async function test(name, fn) {
    try {
        await fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.message || e).split('\n').join('\n     '));
    }
}

// A function of a view, from "function <name>(" to the line that closes it at the same indentation.
function fn(file, name) {
    const src = source[file];
    const m = new RegExp('^([ \\t]*)function ' + name + '\\(', 'm').exec(src);
    assert.ok(m, 'no function ' + name + ' in ' + file);
    const end = src.indexOf('\n' + m[1] + '}', m.index);
    assert.ok(end > 0, 'no end of ' + name + ' in ' + file);
    return src.slice(m.index, end + m[1].length + 2);
}
function dedent(text) {
    const lines = text.split('\n');
    const pad = Math.min(...lines.filter((l) => l.trim() !== '').map((l) => l.match(/^ */)[0].length));
    return lines.map((l) => l.slice(pad)).join('\n');
}

// The rule of Exment 7.3 (public/vendor/exment/js/blocked_notice.js, isBlockedXhr), as a stand-in
// of the page's window.ExmentBlockedNotice: no X-Exment header, and a firewall's status that is not
// JSON, or a page that is not JSON where JSON was asked.
const STATUSES = [400, 403, 405, 406, 411, 413, 414, 415, 418, 429, 431, 451];
function looksJson(text) {
    const head = String(text || '').replace(/^\s+/, '').charAt(0);
    if (head !== '{' && head !== '[') { return false; }
    try { JSON.parse(String(text)); return true; } catch (e) { return false; }
}
function exmentNotice(calls) {
    return {
        isBlockedXhr(xhr, expectsJson) {
            if (calls) { calls.push({ status: xhr.status, text: xhr.responseText, expectsJson }); }
            if (!xhr || !xhr.status) { return false; }
            if (xhr.getResponseHeader('X-Exment')) { return false; }
            const text = typeof xhr.responseText === 'string' ? xhr.responseText : '';
            const json = looksJson(text);
            if (!json && STATUSES.indexOf(Number(xhr.status)) >= 0) { return true; }
            return !!expectsJson && !json && xhr.status >= 200 && xhr.status < 300 && text.trim() !== '';
        },
    };
}

// A fetch Response, enough of it.
function response(status, text, headers) {
    const h = {};
    Object.keys(headers || {}).forEach((k) => { h[k.toLowerCase()] = headers[k]; });
    return {
        status,
        ok: status >= 200 && status < 300,
        headers: { get(name) { const v = h[String(name).toLowerCase()]; return v === undefined ? null : v; } },
        text() { return Promise.resolve(text); },
        json() { return Promise.resolve(text).then((t) => JSON.parse(t)); },
    };
}
const WAF_PAGE = '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>Request blocked</h1></body></html>';
const SIGN_IN = '<!DOCTYPE html><html><body><form action="/sso/login"><input name="user"></form></body></html>';
const EXMENT_403 = JSON.stringify({ ok: false, error: 'forbidden', message: 'この操作を行う権限がありません。' });
const MESSAGES = { forbidden: 'この操作を行う権限がありません。', blocked: '保存が通信の途中でことわられました（ファイアウォール）。', other: '処理に失敗しました。' };
const HTTP = { messages: MESSAGES, status: { 0: 'network', 403: 'forbidden', 500: 'server' } };

function notExment(file, window) {
    const ctx = vm.createContext({ window, JSON, String });
    vm.runInContext(fn(file, 'ppNotExment'), ctx);
    return ctx.ppNotExment;
}

(async () => {
    await test('the three views have the same check', async () => {
        const one = dedent(fn(FILES[0], 'ppNotExment'));
        for (const f of FILES.slice(1)) {
            assert.strictEqual(dedent(fn(f, 'ppNotExment')), one, f + ' differs from ' + FILES[0]);
        }
        assert.ok(/ExmentBlockedNotice/.test(one) && /isBlockedXhr/.test(one), 'not Exment\'s check');
    });

    for (const file of FILES) {
        await test(file + ': asks Exment\'s check with the answer as an XHR, JSON expected', async () => {
            const calls = [];
            const check = notExment(file, { ExmentBlockedNotice: exmentNotice(calls) });
            assert.strictEqual(check(response(403, WAF_PAGE), WAF_PAGE), true, 'a firewall\'s 403 page');
            assert.deepStrictEqual(calls[0], { status: 403, text: WAF_PAGE, expectsJson: true });
            assert.strictEqual(check(response(200, SIGN_IN), SIGN_IN), true, 'a proxy\'s sign-in page where JSON was asked');
            assert.strictEqual(check(response(406, WAF_PAGE), WAF_PAGE), true, 'another status of a firewall');
            assert.strictEqual(check(response(403, EXMENT_403, { 'X-Exment': '1' }), EXMENT_403), false, 'Exment\'s own 403');
            assert.strictEqual(check(response(403, EXMENT_403), EXMENT_403), false, 'a JSON answer without the mark is Exment\'s');
            assert.strictEqual(check(response(200, '{"ok":true}'), '{"ok":true}'), false, 'a saved answer');
            assert.strictEqual(check(response(500, WAF_PAGE, { 'X-Exment': '1' }), WAF_PAGE), false, 'an error page of Exment');
        });

        await test(file + ': without Exment\'s check (an older Exment), a 403 that is not JSON', async () => {
            const check = notExment(file, {});
            assert.strictEqual(check(response(403, WAF_PAGE), WAF_PAGE), true);
            assert.strictEqual(check(response(403, ''), ''), true, 'an empty 403');
            assert.strictEqual(check(response(403, EXMENT_403), EXMENT_403), false);
            assert.strictEqual(check(response(200, SIGN_IN), SIGN_IN), false);
            assert.strictEqual(check(response(500, WAF_PAGE), WAF_PAGE), false);
        });

        await test(file + ': a check that throws falls back to the rule', async () => {
            const check = notExment(file, { ExmentBlockedNotice: { isBlockedXhr() { throw new Error('x'); } } });
            assert.strictEqual(check(response(403, WAF_PAGE), WAF_PAGE), true);
            assert.strictEqual(check(response(403, EXMENT_403), EXMENT_403), false);
        });
    }

    // _settings.blade.php: every call reads its answer with readJson, and words a failure with errText.
    await test('_settings.blade.php: a blocked save is said as a block, not "no permission"', async () => {
        const f = '_settings.blade.php';
        const ctx = vm.createContext({ window: { ExmentBlockedNotice: exmentNotice() }, JSON, String, HTTP });
        vm.runInContext([fn(f, 'errText'), fn(f, 'ppNotExment'), fn(f, 'readJson')].join('\n'), ctx);
        let res = await ctx.readJson(response(403, WAF_PAGE));
        assert.strictEqual(ctx.errText(res.status, res.body, 'fallback'), MESSAGES.blocked);
        res = await ctx.readJson(response(200, SIGN_IN));
        assert.ok(!(res.body && res.body.ok), 'a sign-in page is no saved answer');
        assert.strictEqual(ctx.errText(res.status, res.body, 'fallback'), MESSAGES.blocked);
        res = await ctx.readJson(response(403, EXMENT_403, { 'X-Exment': '1' }));
        assert.strictEqual(ctx.errText(res.status, res.body, 'fallback'), MESSAGES.forbidden, 'Exment\'s refusal is still said as it is');
        res = await ctx.readJson(response(200, '{"ok":true,"id":3}', { 'X-Exment': '1' }));
        assert.deepStrictEqual(JSON.parse(JSON.stringify(res.body)), { ok: true, id: 3 });
    });

    // settings.blade.php: every call goes through api(), and a failure is worded by failure().
    await test('settings.blade.php: a blocked save is said as a block, not "no permission"', async () => {
        const f = 'settings.blade.php';
        let answer = null;
        const ctx = vm.createContext({
            window: { ExmentBlockedNotice: exmentNotice() }, JSON, String, Promise,
            httpErrors: HTTP, token: 't', text: { error: 'エラー' },
            fetch() { return Promise.resolve(answer); },
        });
        vm.runInContext([fn(f, 'ppNotExment'), fn(f, 'api'), fn(f, 'failure')].join('\n'), ctx);
        answer = response(403, WAF_PAGE);
        let res = await ctx.api('POST', '/x', { value: {} });
        assert.strictEqual(res.ok, false);
        assert.strictEqual(ctx.failure(res), MESSAGES.blocked);
        answer = response(200, SIGN_IN);
        res = await ctx.api('PATCH', '/x', { value: {} });
        assert.strictEqual(res.ok, false, 'a sign-in page is no saved answer');
        assert.strictEqual(ctx.failure(res), MESSAGES.blocked);
        answer = response(403, EXMENT_403, { 'X-Exment': '1' });
        res = await ctx.api('DELETE', '/x');
        assert.strictEqual(ctx.failure(res), MESSAGES.forbidden, 'Exment\'s refusal is still said as it is');
        answer = response(200, '{"ok":true,"rows":[]}', { 'X-Exment': '1' });
        res = await ctx.api('GET', '/x');
        assert.strictEqual(res.ok, true);
        assert.deepStrictEqual(JSON.parse(JSON.stringify(res.json)), { ok: true, rows: [] });
        answer = response(500, 'not json', { 'X-Exment': '1' });
        res = await ctx.api('GET', '/x');
        assert.deepStrictEqual(JSON.parse(JSON.stringify(res.json)), {}, 'a body that is not JSON is {} as before');
    });

    // list.blade.php: the new project form reads its answer in place.
    await test('list.blade.php: the new project form gives a blocked answer as the sentence of a block', async () => {
        const src = source['list.blade.php'];
        const at = src.indexOf('fetch(API, {');
        assert.ok(at > 0, 'no fetch of the new project form');
        const block = src.slice(at, src.indexOf('}).then(function (res) {', at));
        assert.ok(/r\.text\(\)/.test(block) && /ppNotExment\(r, text\)/.test(block), 'the answer is not checked');
        assert.ok(/messages \|\| \{\}\)\.blocked/.test(block), 'not the sentence of a block');
        // run the reading of the answer on its own
        const reader = block.slice(block.indexOf('function (r) {'), block.lastIndexOf('}, function () {') + 1);
        const ctx = vm.createContext({ window: { ExmentBlockedNotice: exmentNotice() }, JSON, String, LANG: { http: HTTP } });
        vm.runInContext(fn('list.blade.php', 'ppNotExment') + '\nvar read = ' + reader.trim().replace(/,\s*$/, '') + ';', ctx);
        let res = await ctx.read(response(403, WAF_PAGE));
        assert.strictEqual(res.body.ok, false);
        assert.strictEqual(res.body.message, MESSAGES.blocked);
        res = await ctx.read(response(403, EXMENT_403, { 'X-Exment': '1' }));
        assert.strictEqual(res.body.error, 'forbidden', 'Exment\'s refusal is kept');
        res = await ctx.read(response(200, '{"ok":true,"id":5}', { 'X-Exment': '1' }));
        assert.strictEqual(res.body.id, 5);
        res = await ctx.read(response(500, 'oops', { 'X-Exment': '1' }));
        assert.strictEqual(res.body, null, 'a body that is not JSON is null as before');
    });

    if (failed) {
        console.log(failed + ' failed');
        process.exit(1);
    }
    console.log('all ok');
})();
