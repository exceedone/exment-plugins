#!/usr/bin/env node
// ExmentPM: the issue the reader opens goes before the parts of a big project's list.
//
//   node project-management/tools/test-pm-panel-before-paging.js
//
// A project over exment.pmportal.paged_issues reads the rest of its list in parts after the page
// has settled (list.js pagedStart), in the page's background line (core.js ppQueue). The panel's
// requests (its frame, the inside of an issue's light page, read with fetch by issue-panel.js)
// did not go through that line, so the line saw nothing of them and sent the next part beside
// them: on a server of under two CPUs the first panel took about 2 s instead of 0.3-0.65 s.
// Now the panel tells the line (ppQueue.userWait): no part starts while it waits, a request of
// the reader's queued meanwhile goes to the front, and the parts go on afterwards. The parts go
// one at a time with a pause between them, and none while the tab is put aside.
//
// The queue and pagedStart run here as the page builds them, on a clock of our own.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js');
const SRC = path.join(PM, 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const core = read('core.js');
const list = read('list.js');
const detail = read('issue-detail.js');
const panel = fs.readFileSync(path.join(PM, 'issue-panel.js'), 'utf8');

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

let failed = 0;
async function test(name, fn) {
    try {
        await fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').join('\n     '));
    }
}
const settle = () => new Promise((r) => setImmediate(r));

// A clock of our own: setTimeout / clearTimeout / requestIdleCallback, moved on by advance().
function clock() {
    let now = 0;
    let seq = 0;
    const timers = new Map();
    const api = {
        setTimeout: (fn, ms) => { const id = ++seq; timers.set(id, { at: now + (Number(ms) || 0), fn }); return id; },
        clearTimeout: (id) => { timers.delete(id); },
        requestIdleCallback: (fn) => api.setTimeout(fn, 1),
        now: () => now,
        async advance(ms) {
            const end = now + ms;
            for (;;) {
                await settle();
                let next = null;
                timers.forEach((t, id) => { if (t.at <= end && (!next || t.at < next.t.at || (t.at === next.t.at && id < next.id))) { next = { id, t }; } });
                if (!next) { break; }
                timers.delete(next.id);
                now = Math.max(now, next.t.at);
                next.t.fn();
            }
            now = end;
            await settle();
        },
    };
    return api;
}

// The page's line, as core.js builds it.
function makeQueue(c) {
    const from = core.indexOf('window.ppQueue = (function () {');
    const body = core.slice(from, core.indexOf('})();', from) + 5);
    const win = { setTimeout: c.setTimeout, clearTimeout: c.clearTimeout };
    vm.runInNewContext(body, Object.assign(win, { window: win, Promise, Error, console }));
    return win.ppQueue;
}

// A paged project's page: pagedStart over a fake server. Every request is logged in `sent`
// (what the server is asked for, in order) and answered after `latency` ms of the clock.
function pagedPage(opts) {
    const c = clock();
    const q = makeQueue(c);
    const total = opts.total;
    const latency = opts.latency || 100;
    const sent = [];
    const listeners = {};
    const document = {
        visibilityState: opts.hidden ? 'hidden' : 'visible',
        getElementById: () => null,
        addEventListener: (t, fn) => { (listeners[t] = listeners[t] || []).push(fn); },
        removeEventListener: (t, fn) => { listeners[t] = (listeners[t] || []).filter((f) => f !== fn); },
    };
    const window = { requestIdleCallback: c.requestIdleCallback };
    const rows = (from, n) => Array.from({ length: n }, (_, i) => ({ id: from + i + 1 }));
    const D = {
        issues: rows(0, opts.first),
        users: {},
        row_pack: null,
        paged: { url: '/pm/7/issues', first: opts.first, total, chunk: opts.chunk },
    };
    const answer = (value) => {
        let res;
        const p = new Promise((r) => { res = r; });
        c.setTimeout(() => res(value), latency);
        return p;
    };
    const $ = {
        getJSON(url, data) {
            sent.push({ url, data, at: c.now() });
            if (url === '/pm/7/issues') {
                const n = Math.max(0, Math.min(data.limit, total - data.offset));
                return answer({ ok: true, issues: rows(data.offset, n), users: {}, total });
            }
            return answer({ ok: true, details: {} });
        },
        extend: (t, ...more) => Object.assign(t, ...more),
    };
    const settleFns = [];
    const state = { D, redraws: 0, failed: false };
    const src = [
        'function alive() { return true; }',
        'function unpackRows() {}',
        'function renderHome() {}',
        'function renderIssues() {}',
        'function renderArchiveNote() {}',
        'function pagedListAnswer() { return null; }',
        'function pagedRedraw() { S.redraws++; }',
        'function pagedFailed() { S.failed = true; }',
        'function ppAfterSettle(fn) { settleFns.push(fn); }',
        'var D = S.D;',
        list.slice(list.indexOf('var PAGED = {'), list.indexOf('function pagedOn()')),
        functionSource(list, 'pagedOn'),
        functionSource(list, 'pagedStart'),
        'return { pagedStart: pagedStart };',
    ].join('\n');
    const api = new Function('S', 'settleFns', 'ppQueue', '$', 'document', 'window', 'setTimeout', 'clearTimeout', src)(
        state, settleFns, q, $, document, window, c.setTimeout, c.clearTimeout);
    return {
        c, q, D, sent, state, api, document,
        settled() { settleFns.splice(0).forEach((fn) => fn()); },
        show(visible) {
            document.visibilityState = visible ? 'visible' : 'hidden';
            (listeners.visibilitychange || []).slice().forEach((fn) => fn());
        },
        parts() { return sent.filter((s) => s.url === '/pm/7/issues'); },
    };
}

(async () => {
    await test('the line: no background job starts while the reader waits; the reader\'s request goes first', async () => {
        const c = clock();
        const q = makeQueue(c);
        const started = [];
        const ends = {};
        const job = (name) => () => { started.push(name); return new Promise((r) => { ends[name] = r; }); };
        q(job('part1'), true);
        // the panel is opened before the part was sent (the quiet gap of the line)
        const end = q.userWait(null);
        assert.strictEqual(q.userWaiting(), true);
        await c.advance(5000);
        assert.deepStrictEqual(started, [], 'the part is held, not sent');
        // the reader's requests queued meanwhile: the latest in front (it is what the panel asked for)
        q(job('page-own'));
        assert.deepStrictEqual(started, ['page-own']);
        q(job('panel-a'));
        q(job('panel-b'));
        ends['page-own'](); await c.advance(1);
        assert.deepStrictEqual(started, ['page-own', 'panel-b'], 'queued during the wait: to the front');
        ends['panel-b'](); await c.advance(1);
        ends['panel-a'](); await c.advance(1);
        // the issue is there: after the quiet gap the parts go on
        end();
        assert.strictEqual(q.userWaiting(), false);
        await c.advance(200);
        assert.ok(started.indexOf('part1') < 0, 'not at once: a quiet moment first');
        await c.advance(1000);
        assert.deepStrictEqual(started.slice(-1), ['part1'], 'then the part');
        end(); // ending twice changes nothing
        assert.strictEqual(q.userWaiting(), false);
    });

    await test('the line: front puts one request of the reader before the others; a forgotten wait ends by itself', async () => {
        const c = clock();
        const q = makeQueue(c);
        const started = [];
        const ends = {};
        const job = (name) => () => { started.push(name); return new Promise((r) => { ends[name] = r; }); };
        q(job('a')); q(job('b')); q(job('issue'), false, false, true);
        ends.a(); await c.advance(1);
        assert.deepStrictEqual(started, ['a', 'issue']);
        ends.issue(); await c.advance(1);
        ends.b(); await c.advance(1);
        // a wait on a promise ends with it; one that nobody ends, after its time
        q(job('bg'), true);
        let done;
        q.userWait(new Promise((r) => { done = r; }));
        q.userWait(null, 3000);
        await c.advance(2000);
        done(); await c.advance(1500);
        assert.ok(started.indexOf('bg') < 0, 'the second wait still holds');
        await c.advance(2000);
        assert.ok(started.indexOf('bg') >= 0, 'over after its time');
    });

    await test('a click while the list is read in parts: the panel goes first, the parts go on and finish', async () => {
        const p = pagedPage({ first: 500, total: 2000, chunk: 500, latency: 300 });
        p.api.pagedStart();
        p.settled();
        await p.c.advance(2000);
        assert.strictEqual(p.parts().length, 1, 'the first part (one at a time)');
        // the part is in; before the next one is sent the reader clicks an issue: the panel's
        // request (issue-panel.js: bgWait, its frame's request through the same line in front)
        await p.c.advance(400);
        const partsBefore = p.parts().length;
        const end = p.q.userWait(null);
        const panelAsk = p.q(() => { p.sent.push({ url: 'panel', at: p.c.now() }); return new Promise((r) => p.c.setTimeout(r, 300)); });
        await p.c.advance(5000);
        assert.strictEqual(p.parts().length, partsBefore, 'no part is sent while the panel waits');
        await panelAsk;
        end();   // the issue is shown
        await p.c.advance(30000);
        const order = p.sent.map((s) => s.url);
        assert.ok(order.indexOf('panel') >= 0);
        assert.strictEqual(p.parts().length, 3, 'all the parts after all');
        assert.ok(p.parts().every((s, n) => s.data.offset === 500 + n * 500), 'in order, none twice');
        assert.strictEqual(p.D.issues.length, 2000, 'every issue in the list');
        assert.strictEqual(p.D.paged.done, true);
        // a pause between the parts, none of them beside another
        const ats = p.parts().map((s) => s.at);
        for (let n = 1; n < ats.length; n++) { assert.ok(ats[n] - ats[n - 1] >= 300 + 400, 'part ' + n + ' waited for the last one and a pause'); }
    });

    await test('a part already queued when the panel opens is not sent before the panel\'s request', async () => {
        const p = pagedPage({ first: 500, total: 1500, chunk: 500, latency: 300 });
        p.api.pagedStart();
        p.settled();
        // the part is queued (the line's quiet gap is running) ...
        await p.c.advance(10);
        assert.strictEqual(p.parts().length, 0);
        // ... and the reader clicks: the panel's own request comes first
        const end = p.q.userWait(null);
        p.q(() => { p.sent.push({ url: 'panel', at: p.c.now() }); return new Promise((r) => p.c.setTimeout(r, 300)); });
        await p.c.advance(3000);
        assert.deepStrictEqual(p.sent.map((s) => s.url), ['panel']);
        end();
        await p.c.advance(20000);
        assert.deepStrictEqual(p.sent.map((s) => s.url), ['panel', '/pm/7/issues', '/pm/7/issues']);
        assert.strictEqual(p.D.issues.length, 1500);
    });

    await test('a tab put aside reads no parts; shown again, the reading goes on', async () => {
        const p = pagedPage({ first: 500, total: 2000, chunk: 500, latency: 100, hidden: true });
        p.api.pagedStart();
        p.settled();
        await p.c.advance(20000);
        assert.strictEqual(p.parts().length, 0, 'nothing while hidden');
        p.show(true);
        await p.c.advance(1500);
        assert.strictEqual(p.parts().length, 1);
        // put aside again after the first part
        p.show(false);
        await p.c.advance(20000);
        const n = p.parts().length;
        assert.ok(n <= 2, 'at most the part already on its way');
        p.show(true);
        await p.c.advance(20000);
        assert.strictEqual(p.parts().length, 3);
        assert.strictEqual(p.D.issues.length, 2000);
        assert.strictEqual(p.D.paged.done, true);
    });

    await test('the panel, the address and the details tell the line', async () => {
        // issue-panel.js: the hold while an issue is on its way, over when shown, missing or closed
        assert.ok(/function bgWait\(p, maxMs\) \{[\s\S]{0,200}q\.userWait\(p \|\| null, maxMs\)/.test(panel));
        assert.ok(/function load\(item\) \{\s+message\(''\);\s+S\.asked = true;\s+waitIssue\(\);/.test(panel), 'load holds');
        assert.ok(/function reveal\(\) \{\s+waitIssueOver\(\);/.test(panel), 'shown ends it');
        assert.ok(/if \(type === 'missing'\) \{\s+waitIssueOver\(\);/.test(panel), 'missing ends it');
        assert.ok(/S\.el\.hidden = true;\s+waitIssueOver\(\);/.test(panel), 'closing ends it');
        assert.ok(/f\._wait = bgWait\(null, 8000\);\s+f\.addEventListener\('load', function \(\) \{\s+f\._wait\(\);/.test(panel), 'the frame\'s page');
        assert.ok(/bgWait\(entry\.p, 5000\);/.test(panel), 'what is read ahead for a row');
        // list.js / issue-detail.js: the issue the address names
        const pi = functionSource(list, 'pagedIssue');
        assert.ok(/\}, false, false, true\);/.test(pi) && /ppQueue\.userWait\(got\)/.test(pi));
        const fd = functionSource(detail, 'fetchDetails');
        assert.ok(/if \(!low && typeof ppQueue\.userWait === 'function'\) \{ ppQueue\.userWait\(got\); \}/.test(fd));
    });

    if (failed) {
        console.log('\n' + failed + ' failed');
        process.exit(1);
    }
    console.log('\nall passed');
})();
