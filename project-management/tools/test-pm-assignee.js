#!/usr/bin/env node
// ExmentPM: the page of the open issues by assignee (resources/views/by-assignee.blade.php).
// Its script is inside the view: read here as JavaScript (a mistake in it leaves the page empty),
// and no Blade inside it.
//
//   node project-management/tools/test-pm-assignee.js
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const view = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', 'by-assignee.blade.php'), 'utf8').replace(/\r\n/g, '\n');
let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
}

const start = view.lastIndexOf('<script>');
const end = view.lastIndexOf('</script>');
const script = view.slice(start + '<script>'.length, end);

test('the script of the page is there and reads as JavaScript', () => {
    assert.ok(start > 0 && end > start && script.length > 2000);
    new vm.Script(script, { filename: 'by-assignee.blade.php (script)' });
});
test('no Blade inside the script (what the server knows comes in the JSON block)', () => {
    assert.ok(!/\{\{|\{!!|@json|@php/.test(script));
    assert.ok(/<script type="application\/json" id="pp-g-boot">\{!! json_encode\(\['boot' => \$boot, 'L' => \$texts\], JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_AMP \| JSON_HEX_QUOT\) !!\}<\/script>/.test(view));
});
test('what the list shows goes through esc(); a colour is a hex colour or grey', () => {
    const draw = script.slice(script.indexOf('function drawList()'), script.indexOf('function draw()'));
    ['r.project', 'r.key', 'r.subject', 'r.url', 'g.name', 'r.due_label', 'r.up'].forEach((v) => {
        assert.ok(draw.indexOf('esc(' + v) >= 0, v + ' is escaped');
        assert.ok(draw.indexOf('+ ' + v + ' +') < 0 && draw.indexOf('+ ' + v + ')') < 0, v + ' is never put in raw');
    });
    assert.ok(/function color\(c\) \{ return \/\^#\[0-9a-fA-F\]\{3,8\}\$\/\.test/.test(script));
});
test('the address carries who, the filters, the grouping and the meeting view; the file gets the same filters', () => {
    const q = script.slice(script.indexOf('function query('), script.indexOf('function toUrl()'));
    ["p.set('as'", "p.set('st'", "p.set('due'", "p.set('group'", "p.set('meeting'"].forEach((k) => assert.ok(q.indexOf(k) >= 0, k));
    assert.ok(script.indexOf("D.export_url + '?' + query(true)") > 0 && script.indexOf("D.data_url + '?' + query(true)") > 0);
    assert.ok(script.indexOf("history.replaceState(history.state, '', location.pathname + '?' + query() + location.hash)") > 0, 'the panel\'s hash and state are kept');
});
test('everyone / nobody in the list of people; the overdue count whatever the grouping; a group of no rows', () => {
    assert.ok(script.indexOf("S.as = b.getAttribute('data-pick') === 'all' ? ids.slice(0, D.max) : [];") > 0, 'at most the limit; 「全員を外す」 is nobody');
    assert.ok(script.indexOf("limitNote = b.getAttribute('data-pick') === 'all' && ids.length > D.max;") > 0 && script.indexOf('L.pick_limit') > 0, 'said when only the first were taken');
    assert.ok(script.indexOf("late = typeof list.late === 'number' ? list.late : late;") > 0 && script.indexOf("(late ? '<span class=\"late\">") > 0);
    assert.ok(script.indexOf("(!g.rows.length ? '</section>' : '<table>") > 0);
});
test('nobody chosen: kept in the address (as=none), the last one can be taken off, the page asks to choose', () => {
    assert.ok(script.indexOf("p.set('as', S.as.length ? S.as.join(',') : 'none');") > 0, 'as=none in the address');
    assert.ok(script.indexOf('if (!keep.length) { t.checked = true; return; }') < 0, 'the last box can be unticked');
    assert.ok(script.indexOf('S.as.length > 1 ?') < 0, 'every chip has its button, the last one too');
    const draw = script.slice(script.indexOf('function drawList()'), script.indexOf('function draw()'));
    assert.ok(draw.indexOf("if (!S.as.length) {") >= 0 && draw.indexOf('esc(L.pick_people)') > 0, 'the empty state');
    assert.ok(view.indexOf("'pick_people'] as $k)") > 0, 'its text is given to the page');
});
// the page's script run against a small DOM: 「全員を外す」 leaves nobody and the empty state
test('「全員を外す」 in the page: nobody, as=none asked, 「担当者を選んでください」 shown', () => {
    const els = {};
    function el(id) {
        const e = els[id] || (els[id] = { id, innerHTML: '', style: {}, attrs: {}, children: [],
            getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; },
            setAttribute(k, v) { this.attrs[k] = String(v); },
            addEventListener(t, f) { (this.on = this.on || {})[t] = f; },
            querySelector() { return null; }, querySelectorAll() { return []; },
            appendChild(c) { this.children.push(c); } });
        return e;
    }
    const boot = { boot: { me: 7, people: [{ id: 3, n: 'Ken' }, { id: 7, n: 'Me' }], status: [], max: 30, data_url: '/d', export_url: '/x',
        list: { as: [7], groups: [], total: 0, names: { 7: 'Me' } } }, L: { pick_people: '担当者を選んでください', a_count: ':n', a_none: 'none', a_me: 'me' } };
    el('pp-g-boot').textContent = JSON.stringify(boot);
    const asked = [];
    const sandbox = {
        document: { getElementById: (id) => el(id), documentElement: { classList: { toggle() {}, remove() {} } }, addEventListener() {}, createElement: () => el('pop' + Math.random()) },
        location: { search: '', pathname: '/pm/issues/assignees', hash: '' },
        history: { state: null, replaceState(s, t, u) { asked.push(u); } },
        URLSearchParams, JSON, String, Array, Object, Math,
        fetch: (u) => { asked.push(u); return new Promise(() => {}); },
        window: {},
    };
    sandbox.window.history = sandbox.history;
    vm.runInNewContext(script, sandbox);
    // open the list of people and press 「全員を外す」
    const bar = el('pp-g-bar');
    let pop = null;
    sandbox.document.createElement = () => (pop = el('pop'));
    const f = { getAttribute: () => 'as', appendChild() {} };
    bar.on.click({ target: { closest: (sel) => (sel === '.pp-g-f' ? f : sel === '.pp-g-btn' ? {} : null) } });
    assert.ok(pop && pop.on && pop.on.click, 'the list of people opened');
    pop.on.click({ target: { closest: (sel) => (sel === '[data-pick]' ? { getAttribute: () => 'none' } : null) } });
    assert.ok(asked.some((u) => /^\/d\?as=none(&|$)/.test(u)), 'the list is asked for nobody: ' + asked.join(' '));
    assert.ok(/担当者を選んでください/.test(el('pp-g-list').innerHTML), 'the empty state while it loads: ' + el('pp-g-list').innerHTML);
    // a page opened with nobody (as=none, the server answered as: []): the empty state, no chip
    Object.keys(els).forEach((k) => delete els[k]);
    boot.boot.list = { as: [], groups: [], total: 0, names: {} };
    el('pp-g-boot').textContent = JSON.stringify(boot);
    asked.length = 0;
    vm.runInNewContext(script, sandbox);
    assert.ok(/pp-g-nobody/.test(el('pp-g-list').innerHTML) && /担当者を選んでください/.test(el('pp-g-list').innerHTML));
    assert.ok(el('pp-g-bar').innerHTML.indexOf('pp-g-chip') < 0, 'no chip');
    assert.ok(asked.some((u) => /\?as=none(&|$)/.test(u)), 'the address keeps nobody: ' + asked.join(' '));
});
test('Esc leaves the meeting view only when no issue is open over the list', () => {
    assert.ok(/if \(S\.meeting && !\(window\.PmIssuePanel && window\.PmIssuePanel\.isOpen\(\)\)\) \{ meeting\(false\); \}/.test(script));
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
