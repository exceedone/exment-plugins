#!/usr/bin/env node
// ExmentPM: the screen of the issue an address names (#issue-KEY), asked for by the page
// before its script.
//
//   node project-management/tools/test-pm-early-details.js
//
// The part after the # is not sent to the server, so a project's page opened on
// /plugins/exment_pm/<PROJECT>#issue-KEY comes without that issue's screen. The script asked
// for it only once it was read and started: the page, then the script, then the request, one
// after the other. The page now starts that request itself, at the top of the page
// (index.blade.php, window.__ppEarlyDetails); the script's fetchDetails takes its answer once
// (ppEarlyTake), and asks again when it failed. A project read in parts (pagedStart) whose part
// with the issue is not here yet reads the issue by its key (pagedIssue).
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const BLADE = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', 'index.blade.php'), 'utf8');
const CONTROLLER = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'PmPortalController.php'), 'utf8');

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
const wait = (ms) => new Promise((r) => setTimeout(r, ms));

const detail = read('issue-detail.js');
const list = read('list.js');
const core = read('core.js');

// The page's own script, as the blade writes it, with the server's values in place.
function earlyScript(base) {
    const m = BLADE.match(/@if\(!empty\(\$early_details\)\)[\s\S]*?<script>([\s\S]*?)<\/script>\s*@endif/);
    assert.ok(m, 'index.blade.php has the early script');
    return m[1].replace('@json($early_details)', JSON.stringify(base)).replace('@json(csrf_token())', JSON.stringify('tok'));
}

// One page: the early script run (or not) while the page is read, then the script's functions.
// latency: how long the server takes to answer; answer(url): what it says (or throws).
function page(opts) {
    const base = opts.base || '/admin/plugins/exment_pm/7';
    const calls = [];
    const answer = opts.answer || ((url) => ({ ok: true, details: { 101: { issue: { id: 101, ik: 'ISS00101' }, d: 'body' } }, users: {} }));
    const latency = opts.latency || 0;
    function respond(kind, url) {
        calls.push({ kind, url, at: Date.now() });
        return wait(latency).then(() => answer(url, kind));
    }
    const window = {};
    const ctx = {
        window,
        location: { hash: opts.hash || '' },
        document: { readyState: opts.readyState || 'loading', getElementById: () => ({ innerHTML: '' }) },
        Date, Promise, JSON, String, Number, Object, Array, encodeURIComponent, decodeURIComponent,
        fetch: (url, init) => respond('fetch', url).then((body) => {
            if (body instanceof Error) { return { ok: false, status: 500, json: () => Promise.reject(body) }; }
            ctx.lastInit = init;
            return { ok: true, status: 200, json: () => Promise.resolve(body) };
        }),
    };
    ctx.window.fetch = ctx.fetch;
    ctx.window.Promise = Promise;
    vm.createContext(ctx);
    if (opts.early !== false) { vm.runInContext(earlyScript(base), ctx); }
    // the script, read later: its functions over the page's state
    const shown = [];
    const state = {
        D: { urls: { base }, users: {}, issues: opts.issues || [], light: null },
        DET: {}, DET_SEQ: 0, PP_FRAME: false, currentIssue: null, detailEpoch: 0,
    };
    const src = [
        'var D = S.D, DET = S.DET, DET_SEQ = 0, PP_FRAME = false, currentIssue = S.currentIssue, detailEpoch = 0;',
        'var L = { post_fail: "fail" };',
        'var $ = { getJSON: function (url, data) { return respond("ajax", url + "?ids=" + encodeURIComponent(data.ids)); },',
        '          extend: function (t) { for (var i = 1; i < arguments.length; i++) { Object.assign(t, arguments[i] || {}); } return t; } };',
        'function ppQueue(task) { return Promise.resolve().then(task); }',
        'function alive() { return true; }',
        'function detailCurrent(id) { return String(id) === String(currentIssue); }',
        'function safeToRefresh() { return true; }',
        'function buildDetail(det) { shown.push(det); }',
        'function ppPanelTell() { return false; } function toast() {} function ppHashGo() {}',
        'function esc(s) { return s; } function xhrErr(x, d) { return d; }',
        'function issueById(id) { var r = null; (D.issues || []).forEach(function (i) { if (String(i.id) === String(id)) { r = i; } }); return r; }',
        functionSource(core, 'own'),
        functionSource(list, 'resolveIssueRef'),
        functionSource(list, 'detPut'),
        'var EARLY_DETAILS_MAX_MS = ' + (opts.maxMs || 30000) + ';',
        functionSource(detail, 'ppEarlyTake'),
        functionSource(detail, 'fetchDetails'),
        'var PAGED_ASKED = {};',
        functionSource(list, 'pagedIssue'),
        'return { fetchDetails: fetchDetails, pagedIssue: pagedIssue, open: function (id) { currentIssue = id; fetchDetails(id); } };',
    ].join('\n');
    const api = new Function('S', 'window', 'respond', 'shown', 'document', src)(state, window, respond, shown, ctx.document);
    return { ctx, window, calls, shown, state, api };
}

// (each answer comes after a timer: a few of them in a row)
const done = () => wait(50);

(async () => {
    await test('the controller passes the address of the project to the page, and issue_details reads keys', async () => {
        assert.ok(/'early_details' =>[\s\S]{0,200}PortalDefinition::url\(\$project->id\)/.test(CONTROLLER));
        assert.ok(/'base' => PortalDefinition::url\(\$project->id\)/.test(CONTROLLER), 'the same address as D.urls.base');
        assert.ok(/lightIssue\(\$project, \$v\)/.test(CONTROLLER), 'a key in ids is read as the issue it names');
    });

    await test('the early script passes node --check and starts the request for #issue-KEY', async () => {
        new vm.Script(earlyScript('/x'));
        const p = page({ hash: '#issue-ISS00101?c=5' });
        assert.strictEqual(p.calls.length, 1);
        assert.strictEqual(p.calls[0].url, '/admin/plugins/exment_pm/7/issue_details?ids=ISS00101');
        const e = p.window.__ppEarlyDetails;
        assert.strictEqual(e.key, 'ISS00101');
        assert.strictEqual(e.base, '/admin/plugins/exment_pm/7');
        await e.promise;
        const init = p.ctx.lastInit;
        assert.strictEqual(init.credentials, 'same-origin');
        assert.strictEqual(init.headers['X-Requested-With'], 'XMLHttpRequest', 'as jQuery asks');
        assert.strictEqual(init.headers['X-CSRF-TOKEN'], 'tok');
    });

    await test('no request for another address, nor for a page brought by pjax', async () => {
        for (const hash of ['', '#', '#issues', '#wiki-3', '#comment-12', '#issue-']) {
            const p = page({ hash });
            assert.strictEqual(p.calls.length, 0, hash);
            assert.ok(!p.window.__ppEarlyDetails, hash);
        }
        const pj = page({ hash: '#issue-ISS00101', readyState: 'complete' });
        assert.strictEqual(pj.calls.length, 0);
    });

    await test('fetchDetails takes the early answer once: no second request', async () => {
        const p = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }] });
        p.api.open('101');
        await done();
        assert.strictEqual(p.calls.length, 1, 'only the early request');
        assert.strictEqual(p.shown.length, 1);
        assert.strictEqual(p.shown[0].d, 'body');
        assert.strictEqual(p.window.__ppEarlyDetails, null, 'taken');
        // the same issue asked again (a refresh of the screen): a request of its own
        p.api.open('101');
        await done();
        assert.strictEqual(p.calls.length, 2);
        assert.strictEqual(p.calls[1].kind, 'ajax');
    });

    await test('the early request failed: fetchDetails asks again, as before', async () => {
        let n = 0;
        const p = page({
            hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }],
            answer: () => (++n === 1 ? new Error('500') : { ok: true, details: { 101: { issue: { id: 101 }, d: 'again' } } }),
        });
        p.api.open('101');
        await done();
        assert.deepStrictEqual(p.calls.map((c) => c.kind), ['fetch', 'ajax']);
        assert.strictEqual(p.shown.length, 1);
        assert.strictEqual(p.shown[0].d, 'again');
    });

    await test('an answer without the issue (not there, or not to be read): asked again, as before', async () => {
        let n = 0;
        const p = page({
            hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }],
            answer: () => (++n === 1 ? { ok: true, details: {} } : { ok: true, details: { 101: { issue: { id: 101 }, d: 'again' } } }),
        });
        p.api.open('101');
        await done();
        assert.deepStrictEqual(p.calls.map((c) => c.kind), ['fetch', 'ajax']);
        assert.strictEqual(p.shown[0].d, 'again');
    });

    await test('another issue does not take it; it stays for the one it is for', async () => {
        const p = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }, { id: 102, ik: 'ISS00102' }],
            answer: (url) => ({ ok: true, details: /102/.test(url) ? { 102: { issue: { id: 102 }, d: 'b' } } : { 101: { issue: { id: 101 }, d: 'a' } } }) });
        p.api.open('102');
        await done();
        assert.deepStrictEqual(p.calls.map((c) => c.kind), ['fetch', 'ajax']);
        assert.ok(p.window.__ppEarlyDetails, 'still there');
        p.api.open('101');
        await done();
        assert.strictEqual(p.calls.length, 2, 'the early one answered 101');
        assert.deepStrictEqual(p.shown.map((d) => d.d), ['b', 'a']);
    });

    await test('several issues at once (the list reading ahead) do not take it', async () => {
        const p = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }, { id: 102 }] });
        p.api.fetchDetails('101', true, undefined, ['102']);
        await done();
        assert.deepStrictEqual(p.calls.map((c) => c.kind), ['fetch', 'ajax']);
        assert.ok(p.window.__ppEarlyDetails);
    });

    await test('an old one, or one of another project, is not used', async () => {
        const old = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }], maxMs: -1 });
        old.api.open('101');
        await done();
        assert.deepStrictEqual(old.calls.map((c) => c.kind), ['fetch', 'ajax']);
        assert.strictEqual(old.window.__ppEarlyDetails, null);
        const other = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }] });
        other.state.D.urls.base = '/admin/plugins/exment_pm/8';
        other.api.open('101');
        await done();
        assert.deepStrictEqual(other.calls.map((c) => c.kind), ['fetch', 'ajax']);
    });

    await test('a project read in parts: the issue not in the first rows is read by its key, from the early answer', async () => {
        const p = page({ hash: '#issue-iss00101', issues: [{ id: 5, ik: 'ISS00005' }] });
        const found = await p.api.pagedIssue('iss00101');
        assert.strictEqual(found, '101');
        assert.strictEqual(p.calls.length, 1, 'no second request');
        assert.strictEqual(p.state.DET['101'].d, 'body');
        assert.strictEqual(p.state.D.issues.length, 1, 'the list gets its row with its part');
        // and without an early request: one by the key
        const q = page({ hash: '#issues', early: false, issues: [] });
        assert.strictEqual(await q.api.pagedIssue('ISS00101'), '101');
        assert.strictEqual(q.calls[0].url, '/admin/plugins/exment_pm/7/issue_details?ids=ISS00101');
        // not there: ''
        const r = page({ hash: '#issue-NOPE', answer: () => ({ ok: true, details: {} }) });
        assert.strictEqual(await r.api.pagedIssue('NOPE'), '');
        assert.strictEqual(r.calls.length, 2, 'the early answer lacked it: asked once more');
    });

    await test('routing reads a paged project\'s issue once per name, then goes on as before', async () => {
        const routing = read('routing.js');
        const at = routing.indexOf('pagedOn()) {');
        assert.ok(at > 0 && at < routing.indexOf('if (id === null && arOn() && !AR.loaded)'), 'before the archived rows');
        assert.ok(/PAGED_ASKED\[pagedRef\] = '';[\s\S]{0,200}pagedIssue\(m\[1\]\)/.test(routing));
    });

    // The wait this removes: the page read at 0, its script read and started at SCRIPT ms, the
    // server answering in LATENCY ms. Before, the request started when the script did.
    await test('measured: the issue is on the screen one request earlier', async () => {
        const SCRIPT = 120, LATENCY = 100;
        const run = async (early) => {
            const t0 = Date.now();
            const p = page({ hash: '#issue-ISS00101', issues: [{ id: 101, ik: 'ISS00101' }], latency: LATENCY, early });
            await wait(SCRIPT);
            p.api.open('101');
            while (!p.shown.length) { await wait(2); }
            return Date.now() - t0;
        };
        const before = await run(false);
        const after = await run(true);
        console.log('     page read -> issue on the screen: ' + before + ' ms before, ' + after + ' ms now'
            + ' (script ' + SCRIPT + ' ms, request ' + LATENCY + ' ms)');
        assert.ok(before >= SCRIPT + LATENCY - 5, 'before: script, then the request');
        assert.ok(after < before - 40, 'now: the request while the script is read');
    });

    if (failed) { console.log(failed + ' failed'); process.exit(1); }
    console.log('all passed');
})();
