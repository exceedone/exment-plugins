#!/usr/bin/env node
// ExmentPM: strengths and assignment proposals on the screens, run against a small DOM.
//
//   - the page (resources/views/strengths.blade.php): people x work types, the numbers of a cell, the queue
//     (Yes, No with a reason, skip, the keys, an answer refused)
//   - the issue screen (resources/js/src/assign-proposal.js): asked only for an issue without an assignee, nothing
//     sent without a press, No brings the next person, the page changed in between
//
//   node project-management/tools/test-pm-strengths.js
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const view = fs.readFileSync(path.join(PM, 'resources', 'views', 'strengths.blade.php'), 'utf8').replace(/\r\n/g, '\n');
const src = fs.readFileSync(path.join(PM, 'resources', 'js', 'src', 'assign-proposal.js'), 'utf8');
const lang = {};
const en = fs.readFileSync(path.join(PM, 'resources', 'lang', 'en', 'pmportal.php'), 'utf8');
const block = en.slice(en.indexOf("    'strengths' => ["), en.indexOf("    'quick' => ["));
for (const m of block.matchAll(/^ {8}'(\w+)' => '((?:[^'\\]|\\.)*)',$/gm)) { lang[m[1]] = m[2].replace(/\\'/g, "'"); }

let failed = 0;
const tests = [];
function test(name, fn) { tests.push([name, fn]); }

/* ---- a small DOM: what the two scripts use ---- */
class Node {
    constructor(tag) { this.tagName = String(tag || '').toUpperCase(); this.kids = []; this.attrs = {}; this.style = {}; this.on = {}; this.className = ''; this.parent = null; this.text = ''; this.disabled = false; this.hidden = false; this.value = ''; }
    appendChild(k) { k.parent = this; this.kids.push(k); return k; }
    set textContent(v) { this.kids = []; this.text = String(v); }
    get textContent() { return this.text + this.kids.map((k) => k.textContent).join(''); }
    setAttribute(k, v) { this.attrs[k] = String(v); }
    getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; }
    addEventListener(t, f) { (this.on[t] = this.on[t] || []).push(f); }
    contains(n) { for (let p = n; p; p = p.parent) { if (p === this) { return true; } } return false; }
    all(tag) { return this.kids.reduce((o, k) => o.concat(k.tagName === tag.toUpperCase() ? [k] : [], k.all(tag)), []); }
    querySelector(s) { return this.all(s)[0] || null; }
    querySelectorAll(s) { return this.all(s); }
    focus() { doc.activeElement = this; }
    click() { assert.ok(!this.disabled, 'a disabled button is not pressed: ' + this.textContent); (this.on.click || []).forEach((f) => f({ target: this })); }
}
let doc;
function newDoc(ids) {
    const byId = {};
    ids.forEach((id) => { byId[id] = new Node('div'); });
    doc = {
        byId, activeElement: null, on: {},
        getElementById: (id) => byId[id] || null,
        createElement: (t) => new Node(t),
        createTextNode: (t) => { const n = new Node('#text'); n.text = String(t); return n; },
        addEventListener: (t, f) => { (doc.on[t] = doc.on[t] || []).push(f); },
        removeEventListener: () => {},
        querySelectorAll: (s) => { const m = /^#([\w-]+) (\w+)$/.exec(s); return m && byId[m[1]] ? byId[m[1]].all(m[2]) : []; }
    };
    return doc;
}
const tick = () => new Promise((r) => setImmediate(r));
const settle = async () => { for (let i = 0; i < 8; i++) { await tick(); } };
const press = (root, label) => { const b = root.all('button').find((x) => x.textContent === label); assert.ok(b, 'a button "' + label + '" in: ' + root.textContent); b.click(); };

/* ---- the page ---- */
const start = view.lastIndexOf('<script>');
const script = view.slice(start + '<script>'.length, view.lastIndexOf('</script>'));
test('the script of the page reads as JavaScript, no Blade inside', () => {
    new vm.Script(script);
    assert.ok(!/\{\{|\{!!|@json|@php/.test(script));
    assert.ok(/id="pp-s-boot">\{!! json_encode\(.*JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_AMP \| JSON_HEX_QUOT\) !!\}<\/script>/.test(view));
    assert.ok(!/innerHTML/.test(script) && !/innerHTML/.test(src), 'every value goes in as text');
});
test('the bar has no entry of its own (no room for one more): in the menu of the projects, and beside the title of the issues by assignee', () => {
    const bar = fs.readFileSync(path.join(PM, 'resources', 'views', '_topbar.blade.php'), 'utf8');
    const links = bar.split('strengths_url').length - 1;
    const head = bar.slice(bar.indexOf('pp-pjm-head'), bar.indexOf('pp-pjm-sbox'));
    assert.strictEqual(head.split('strengths_url').length - 1, links);
    assert.ok(links > 0 && /@if\(!empty\(\$topbar\['strengths_url'\]\)\)<a class="pp-g-btn/.test(fs.readFileSync(path.join(PM, 'resources', 'views', 'by-assignee.blade.php'), 'utf8')));
});
test('the colour is the portal\'s own', () => {
    assert.ok(/--g-accent:var\(--exm-ui-accent,/.test(view) && /\.btn1\.yes\{background:var\(--g-accent\)/.test(view) && /aria-pressed=true\]\{background:var\(--g-accent\)/.test(view));
});
test('the page says what it is for', () => {
    assert.ok(/\$texts\['purpose'\]/.test(view) && /not for judging people/.test(lang.purpose));
});
function page(boot, answers, search) {
    const d = newDoc(['pp-s-boot', 'pp-s-bar', 'pp-s-main', 'pp-s-more']);
    d.byId['pp-s-boot'].text = JSON.stringify({ boot: Object.assign({ manages: true, data_url: '/st/data', issues_url: '/st/issues', queue_url: '/st/queue', base_url: '/pm', open_url: '/pm/issues/assignees',
        periods: [90, 180, 365], period: 180, min: 5, reasons: ['busy', 'other_person', 'training', 'other'], csrf: 'tok' }, boot), L: lang });
    const asked = [];
    const timers = [];
    const sandbox = {
        window: {}, document: d, JSON, String, Number, Math, Array, Object, Boolean, Error, encodeURIComponent, URLSearchParams,
        location: { search: search || '', pathname: '/st' }, history: { state: null, replaceState: (a, b, u) => { sandbox.address = u; } },
        setTimeout: (f) => { timers.push(f); },
        fetch: (url, o) => {
            asked.push([url, o && o.body ? JSON.parse(o.body) : null, o]);
            const a = answers(url, o && o.body ? JSON.parse(o.body) : null);
            return Promise.resolve({ ok: (a.status || 200) < 400, status: a.status || 200, json: () => Promise.resolve(a) });
        }
    };
    vm.runInNewContext(script, sandbox);
    return { d, asked, timers, main: d.byId['pp-s-main'], bar: d.byId['pp-s-bar'], more: d.byId['pp-s-more'], sandbox,
        key: (k) => doc.on.keydown.forEach((f) => f({ key: k, target: { tagName: 'BODY' }, preventDefault() {} })) };
}
const N = (n, share) => ({ n, ends: n, due_n: n, gap_n: 1, on_time: share, gap: null, reopened: share === null ? null : 0 });
const TABLE = { ok: true, days: 180, kinds: [{ k: 'c1', l: 'Screens' }, { k: 'c2', l: '<b>Reports</b>' }], more: 2, people: [
    { id: 3, n: 'Ann', all: N(9, 89), cells: [N(8, 88), N(1, null)], open: 2, late: 0 }, { id: 4, n: 'Ben', all: null, cells: [null, null], open: 5, late: 1 }] };

test('a member: only their own, no buttons for the people and the queue', async () => {
    const p = page({ manages: false }, () => TABLE, '?view=members');
    await settle();
    assert.deepStrictEqual(p.bar.all('button').map((b) => b.textContent), ['Me']);
    assert.strictEqual(p.asked[0][0], '/st/data?who=me&days=180', 'also when the address asks for the members');
});
test('people x work types: the count and the share, "not known yet" without one, an empty cell', async () => {
    const p = page({}, () => TABLE, '?view=members&days=365');
    await settle();
    assert.strictEqual(p.asked[0][0], '/st/data?who=members&days=365');
    const rows = p.main.all('tbody')[0].all('tr');
    const cells = rows[0].all('td').map((t) => t.textContent);
    assert.deepStrictEqual(p.main.all('thead')[0].all('th').map((x) => x.textContent), [lang.person, lang.open, lang.late, 'Screens', '<b>Reports</b>', lang.all], 'open now and overdue next to the name');
    assert.deepStrictEqual(cells, ['2', '0', '8 done88%', '1 doneNot known yet', '9 done89%']);
    assert.deepStrictEqual(rows[0].all('button').map((b) => b.className), ['l3', '', 'l3']);
    assert.deepStrictEqual(rows[1].all('td').map((t) => t.textContent), ['5', '1', '', '', '']);
    assert.strictEqual(rows[1].all('a')[1].href, '/pm/issues/assignees?as=4&due=overdue');
    assert.ok(p.main.textContent.includes('<b>Reports</b>') && p.main.textContent.includes('2 more work types.'));
});
test('the steps of the shade', () => {
    const f = page({}, () => TABLE).sandbox.window.ppStrengths.shade;
    assert.deepStrictEqual([null, undefined, 0, 59, 60, 74, 75, 89, 90, 100].map(f), ['', '', 'l1', 'l1', 'l2', 'l2', 'l3', 'l3', 'l4', 'l4']);
});
test('a cell opens its four numbers and its issues; an address that is a script is no link', async () => {
    const p = page({}, (url) => (url.startsWith('/st/issues') ? { ok: true, max: 100, issues: [
        { key: 'A-1', subject: 'one', url: 'https://x/a', project: 'P', done: '2026-01-02', due: '2026-01-01', on_time: false },
        { key: 'A-2', subject: 'two', url: 'javascript:alert(1)', project: 'P', done: '2026-01-02', due: null, on_time: null }] } : TABLE), '?view=members');
    await settle();
    p.main.all('tbody')[0].all('button')[0].click();
    await settle();
    assert.strictEqual(p.asked[1][0], '/st/issues?who=members&days=180&user=3&kind=c1');
    assert.deepStrictEqual(p.more.all('dt').map((x) => x.textContent), [lang.col_done, lang.col_on_time, lang.col_reopened], 'no gap to the estimate: nobody on the site has enough');
    assert.deepStrictEqual(p.more.all('dd').map((x) => x.textContent), ['8 done', '88% (counted from 8)', '0% (counted from 8)']);
    const links = p.more.all('a');
    assert.strictEqual(links[0].href, 'https://x/a');
    assert.strictEqual(links[1].href, undefined);
});
test('the gap to the estimate: shown when the site has enough (has_gap)', async () => {
    const p = page({}, (url) => (url.startsWith('/st/issues') ? { ok: true, max: 100, issues: [] } : Object.assign({}, TABLE, { has_gap: true })), '?view=members');
    await settle();
    p.main.all('tbody')[0].all('button')[0].click();
    await settle();
    assert.deepStrictEqual(p.more.all('dt').map((x) => x.textContent), [lang.col_done, lang.col_on_time, lang.col_gap, lang.col_reopened]);
    assert.deepStrictEqual(p.more.all('dd').map((x) => x.textContent), ['8 done', '88% (counted from 8)', 'Not known yet (counted from 1)', '0% (counted from 8)']);
});
test('the line on categories: only when half of the finished issues or more are counted by type', async () => {
    const without = page({}, () => TABLE);
    await settle();
    assert.ok(!without.main.textContent.includes(lang.kinds_hint));
    const by = page({}, () => Object.assign({}, TABLE, { by_type: true }));
    await settle();
    assert.ok(lang.kinds_hint && by.main.textContent.includes(lang.kinds_hint));
});
test('while the server reads the history the first time: said, and asked again', async () => {
    let n = 0;
    const p = page({}, () => (n++ ? TABLE : { ok: true, counting: true }));
    await settle();
    assert.ok(p.main.textContent.includes(lang.counting));
    p.timers[0]();
    await settle();
    assert.ok(p.main.textContent.includes('Ann'));
});

const ISSUE = (id) => ({ id, project_id: 7, key: 'P-' + id, subject: 'subject ' + id, url: '/pm/7#issue-' + id, project: 'P', priority: 'High', due: '2026-01-08', kinds: ['Screens'] });
const PROP = (user, name) => ({ user, name, why: ['Finished 8 of the same type (Screens), 88% on time', '2 open now'], updated_at: '2026-01-01 00:00:00' });
function queuePage(post) {
    let left = [11, 12];
    return page({}, (url, body) => {
        if (url.startsWith('/st/queue')) {
            const skip = url.split('skip=')[1].split(',').filter(Boolean).map(Number);
            const rest = left.filter((i) => !skip.includes(i));
            return rest.length ? { ok: true, left: rest.length, issue: ISSUE(rest[0]), proposal: PROP(3, 'Ann') } : { ok: true, left: 0, issue: null };
        }
        const a = post(body);
        if (a.assigned) { left = left.filter((i) => !url.includes('/issue/' + i + '/')); }
        return a;
    }, '?view=queue');
}
test('the queue: one person and the reason; nothing is sent until a button is pressed; Yes goes to the next issue', async () => {
    const p = queuePage((b) => ({ ok: true, assigned: { id: b.user, n: 'Ann' } }));
    await settle();
    assert.strictEqual(p.asked.length, 1);
    assert.ok(p.main.textContent.includes('Ask Ann to do it?') && p.main.textContent.includes('88% on time') && p.main.textContent.includes('P-11'));
    press(p.main, 'Yes');
    await settle();
    const [url, body, o] = p.asked[1];
    assert.strictEqual(url, '/pm/7/issue/11/proposal');
    assert.deepStrictEqual(body, { answer: 'yes', user: 3, reason: null, updated_at: '2026-01-01 00:00:00' });
    assert.strictEqual(o.headers['X-CSRF-TOKEN'], 'tok');
    assert.ok(p.main.textContent.includes('P-12') && p.main.textContent.includes('P-11: Ann is now the assignee.'));
});
test('No asks for a reason, which may be left out, and brings the next person', async () => {
    const sent = [];
    const p = queuePage((b) => { sent.push(b); return { ok: true, proposal: sent.length === 1 ? PROP(4, 'Ben') : null }; });
    await settle();
    press(p.main, 'No');
    assert.strictEqual(sent.length, 0, 'nothing sent yet');
    press(p.main, 'For training');
    await settle();
    assert.deepStrictEqual([sent[0].answer, sent[0].user, sent[0].reason], ['no', 3, 'training']);
    assert.ok(p.main.textContent.includes('Ask Ben to do it?'));
    press(p.main, 'No');
    press(p.main, lang.no_reason);
    await settle();
    assert.strictEqual(sent[1].reason, null);
    assert.ok(p.main.textContent.includes(lang.nobody));
});
test('the keys: s skips, n then y does not answer by accident, y is Yes', async () => {
    const sent = [];
    const p = queuePage((b) => { sent.push(b.answer); return { ok: true, assigned: { id: 3, n: 'Ann' } }; });
    await settle();
    p.key('s');
    await settle();
    assert.ok(p.asked[1][0].endsWith('skip=11') && p.main.textContent.includes('P-12'));
    p.key('n');
    p.key('y');
    await settle();
    assert.deepStrictEqual(sent, [], 'the reasons are shown: y is no answer to them');
    press(p.main, lang.no_reason);
    await settle();
    assert.deepStrictEqual(sent, ['no']);
});
test('a Yes refused by the server: its sentence is said, the issue is not asked again in a loop', async () => {
    const p = queuePage(() => ({ status: 409, ok: false, message: 'Somebody is already assigned.' }));
    await settle();
    press(p.main, 'Yes');
    await settle();
    assert.ok(p.main.textContent.includes('P-11: Somebody is already assigned.') && p.main.textContent.includes('P-12'));
});

/* ---- the issue screen ---- */
function screen(answer, over) {
    const d = newDoc(['pp-d-ap']);
    const asked = [], said = [], did = [];
    const box = d.byId['pp-d-ap'];
    const reply = (a) => ({ done(f) { if (!a.fail) { f(a); } return this; }, fail(f) { if (a.fail) { f(a); } return this; } });
    const env = Object.assign({
        D: { proposals: true, urls: { base: '/pm/7' } }, L: { strengths: lang }, ST: { 1: { l: 'Open' }, 9: { l: 'Done', done: true } }, CSRF: 'tok', currentIssue: 5, document: d,
        own: (m, k) => (Object.prototype.hasOwnProperty.call(m, k) ? m[k] : undefined), alive: () => true,
        ppQueue: (f) => Promise.resolve(f()), toast: (m, bad) => said.push([m, !!bad]), xhrErr: () => 'refused', setTimeout: (f) => did.push(['wait', f]),
        reloadIssue: (id) => did.push(['reload', id]), refreshData: () => did.push(['refresh']),
        $: { getJSON: (u) => { asked.push([u]); return answer(null); }, ajax: (o) => { asked.push([o.url, JSON.parse(o.data), o.headers]); return reply(answer(JSON.parse(o.data))); } }
    }, over);
    const names = Object.keys(env);
    const api = new Function(...names, src + '\nreturn { apRender: apRender, apForget: apForget, state: function () { return AP; } };')(...names.map((n) => env[n]));
    return Object.assign(api, { box, asked, said, did, env });
}
const FREE = { id: 5, st: '1', as: [] };
test('asked only for an issue without an assignee, not done, that the reader may change', async () => {
    for (const [i, res, over] of [[{ id: 5, st: '1', as: [3] }, { editable: true }], [{ id: 5, st: '9', as: [] }, { editable: true }], [FREE, { editable: false }],
        [FREE, { editable: true }, { D: { proposals: false, urls: { base: '/pm/7' } } }], [FREE, null]]) {
        const s = screen(() => ({ ok: true, proposal: PROP(3, 'Ann') }), over);
        s.apRender(i, res);
        await settle();
        assert.strictEqual(s.asked.length, 0);
        assert.strictEqual(s.box.hidden, true);
    }
});
test('one person and the reason; drawn again: not asked again; Yes saves, then the issue and the list are read', async () => {
    const s = screen((b) => (b ? { ok: true, assigned: { id: 3, n: 'Ann' } } : { ok: true, proposal: PROP(3, 'Ann') }));
    s.apRender(FREE, { editable: true });
    await settle();
    s.apRender(FREE, { editable: true });
    await settle();
    assert.strictEqual(s.asked.length, 1);
    assert.strictEqual(s.asked[0][0], '/pm/7/issue/5/proposal');
    assert.ok(s.box.textContent.includes('Ask Ann to do it?') && !s.box.hidden);
    press(s.box, 'Yes');
    assert.deepStrictEqual(s.asked[1][1], { answer: 'yes', user: 3, updated_at: '2026-01-01 00:00:00' });
    assert.deepStrictEqual(s.did, [['reload', '5'], ['refresh']]);
    assert.deepStrictEqual(s.said, [['Ann is now the assignee.', false]]);
    assert.strictEqual(s.box.hidden, true);
});
test('No, a reason: the next person; then nobody', async () => {
    const left = [PROP(4, 'Ben'), null];
    const s = screen((b) => ({ ok: true, proposal: b ? left.shift() : PROP(3, 'Ann') }));
    s.apRender(FREE, { editable: true });
    await settle();
    press(s.box, 'No');
    assert.strictEqual(s.asked.length, 1, 'nothing sent before the reason');
    press(s.box, 'Busy');
    assert.deepStrictEqual(s.asked[1][1], { answer: 'no', user: 3, reason: 'busy' });
    assert.ok(s.box.textContent.includes('Ask Ben to do it?'));
    press(s.box, 'No');
    press(s.box, lang.no_reason);
    assert.ok(s.box.textContent.includes(lang.nobody));
});
test('refused (changed in between): said, and the issue read again', async () => {
    const s = screen((b) => (b ? { fail: true } : { ok: true, proposal: PROP(3, 'Ann') }));
    s.apRender(FREE, { editable: true });
    await settle();
    press(s.box, 'Yes');
    assert.deepStrictEqual(s.said, [['refused', true]]);
    assert.deepStrictEqual(s.did[0], ['reload', '5']);
});
test('no answer for this issue any more: another issue is on the screen', async () => {
    const s = screen(() => ({ ok: true, proposal: PROP(3, 'Ann') }));
    s.apRender({ id: 6, st: '1', as: [] }, { editable: true });
    await settle();
    assert.ok(!s.box.textContent.includes('Ann'));
});

(async () => {
    for (const [name, fn] of tests) {
        try { await fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + String((e && e.stack) || e).split('\n').slice(0, 4).join('\n     ')); }
    }
    console.log(failed ? 'FAILED: ' + failed : 'all ok');
    process.exit(failed ? 1 : 0);
})();
