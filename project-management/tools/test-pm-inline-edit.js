#!/usr/bin/env node
// ExmentPM: the issue list's priority mark and the cells edited in place (double-click).
//   - the middle priority (中) shows in the list, as a quiet badge; the others as before
//   - a select cell (status, type, priority, milestone, category) offers the project's
//     choices by their names, the current one chosen, with no row ticked for bulk edit
//   - choosing another one sends the save with that value, and the row shows it
//   - a redraw (the window coming back) does not take an open picker away
//
//   node project-management/tools/test-pm-inline-edit.js
//
// The functions are read out of resources/js/src/ and run against a small stand-in of the
// page (no browser): the events come in the order a browser sends them - dblclick on the
// cell, then on the picker mousedown, focus, (its list), change, and blur.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = path.join(PM, 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const core = read('core.js');
const errors = read('errors.js');
const list = read('list.js');
const listEvents = read('list-events.js');
const review = read('review-reactions.js');
const style = fs.readFileSync(path.join(PM, 'resources', 'views', 'style.blade.php'), 'utf8');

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
// a top-level statement starting with `head` (up to its ; at depth 0)
function statementSource(source, head) {
    const start = source.indexOf(head);
    assert.ok(start >= 0, head + ' is not in the source');
    let depth = 0;
    for (let i = start; i < source.length; i++) {
        const c = source[i];
        if (c === '[' || c === '{' || c === '(') { depth++; }
        if (c === ']' || c === '}' || c === ')') { depth--; }
        if (c === ';' && depth === 0) { return source.slice(start, i + 1); }
    }
    throw new Error(head + ' does not end');
}

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').slice(0, 6).join('\n     '));
    }
}

// ---- a small stand-in of the DOM: elements, bubbling events, focus, selects ----
function makeDom() {
    const doc = { activeElement: null, byId: {} };
    function matches(el, sel) {
        let m;
        if ((m = /^\.([\w-]+)$/.exec(sel))) { return el.classList.contains(m[1]); }
        if ((m = /^(\w+)\[([\w-]+)\]$/.exec(sel))) { return el.tagName === m[1].toUpperCase() && el.hasAttribute(m[2]); }
        if ((m = /^#([\w-]+) \.([\w-]+)$/.exec(sel))) {
            if (!el.classList.contains(m[2])) { return false; }
            for (let p = el.parentNode; p; p = p.parentNode) { if (p.id === m[1]) { return true; } }
            return false;
        }
        throw new Error('selector not in the stand-in: ' + sel);
    }
    function El(tag) {
        const el = {
            tagName: tag.toUpperCase(), parentNode: null, children: [], attrs: {}, listeners: {}, id: '', _text: '',
            classList: {
                set: new Set(),
                add(c) { this.set.add(c); }, remove(c) { this.set.delete(c); }, contains(c) { return this.set.has(c); },
                toggle(c, on) { if (on === undefined ? !this.set.has(c) : on) { this.set.add(c); } else { this.set.delete(c); } }
            },
            set className(v) { this.classList.set = new Set(String(v).split(/\s+/).filter(Boolean)); },
            get className() { return Array.from(this.classList.set).join(' '); },
            setAttribute(k, v) { this.attrs[k] = String(v); },
            getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; },
            hasAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k); },
            appendChild(c) { c.parentNode = this; this.children.push(c); return c; },
            set textContent(v) { this.children.forEach((c) => { c.parentNode = null; }); this.children = []; this._text = String(v); },
            get textContent() { return this._text + this.children.map((c) => c.textContent).join(''); },
            closest(sel) { for (let e = this; e; e = e.parentNode) { if (e.tagName && matches(e, sel)) { return e; } } return null; },
            querySelector(sel) {
                for (const c of this.children) {
                    if (matches(c, sel)) { return c; }
                    const d = c.querySelector(sel);
                    if (d) { return d; }
                }
                return null;
            },
            addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
            removeEventListener(type, fn) { this.listeners[type] = (this.listeners[type] || []).filter((f) => f !== fn); },
            dispatchEvent(ev) {
                ev.target = ev.target || this;
                const bubbles = ev.bubbles !== false;
                for (let e = this; e; e = bubbles ? e.parentNode : null) {
                    (e.listeners[ev.type] || []).slice().forEach((fn) => fn.call(e, ev));
                    if (ev.stopped) { break; }
                }
                return !ev.defaultPrevented;
            },
            focus() {
                const was = doc.activeElement;
                if (was === this) { return; }
                doc.activeElement = this;
                if (was) { was.dispatchEvent(event('blur', { bubbles: false })); }
                this.dispatchEvent(event('focus', { bubbles: false }));
            },
            blur() { if (doc.activeElement === this) { doc.activeElement = null; this.dispatchEvent(event('blur', { bubbles: false })); } }
        };
        if (tag === 'select') {
            Object.defineProperty(el, 'options', { get() { return this.children.filter((c) => c.tagName === 'OPTION'); } });
            Object.defineProperty(el, 'value', {
                get() {
                    const o = this.options;
                    const s = o.find((x) => x.selected) || o[0];
                    return s ? s.value : '';
                },
                set(v) { this.options.forEach((x) => { x.selected = x.value === String(v); }); }
            });
        }
        if (tag === 'option') { el.value = ''; el.selected = false; }
        if (tag === 'input') { el.value = ''; }
        return el;
    }
    function event(type, extra) {
        return Object.assign({
            type, bubbles: true, defaultPrevented: false, stopped: false, target: null,
            preventDefault() { this.defaultPrevented = true; }, stopPropagation() { this.stopped = true; }
        }, extra || {});
    }
    doc.createElement = (tag) => El(tag);
    doc.getElementById = (id) => doc.byId[id] || null;
    doc.querySelector = (sel) => {
        for (const id of Object.keys(doc.byId)) {
            const root = doc.byId[id];
            if (root.tagName && root.closest && (() => { try { return matches(root, sel); } catch (e) { return false; } })()) { return root; }
            const hit = root.querySelector(sel);
            if (hit) { return hit; }
        }
        return null;
    };
    return { doc, El, event };
}

// The project of the page: four priorities stored as 1-4 (至急 高 中 低), as a select column hands them.
function payload(lang) {
    const ja = lang !== 'en';
    return {
        statuses: [{ k: '1', l: ja ? '未対応' : 'Open' }, { k: '2', l: ja ? '処理中' : 'In progress' }, { k: '4', l: ja ? '完了' : 'Closed', done: true }],
        types: { 7: { l: ja ? 'タスク' : 'Task', o: 0 }, 8: { l: ja ? 'バグ' : 'Bug', o: 1 } },
        priorities: {
            1: { l: ja ? '至急' : 'Urgent', c: '#e74c3c', o: 0, arrow: 'dd' },
            2: { l: ja ? '高' : 'High', c: '#e67e22', o: 1, arrow: 'up' },
            3: { l: ja ? '中' : 'Normal', c: '#3498db', o: 2, arrow: 'right' },
            4: { l: ja ? '低' : 'Low', c: '#27ae60', o: 3, arrow: 'down' }
        },
        milestones: { 21: { l: 'v1.0', due: '2026-01-10' }, 22: { l: 'v2.0', due: '2026-03-01' } },
        categories: { 31: 'UI', 32: 'API' },
        issues: [{ id: 101, key: 'TK-1', st: '1', ty: '7', pr: '3', ms: '21', cat: ['31'], sd: null, dd: null }],
        urls: { bulk: '/pm/bulk', data: '/pm/data' }
    };
}

// The page's functions with the stand-ins they use; `sent` records the save requests.
function loadPage(lang, opts) {
    opts = opts || {};
    const { doc, El, event } = makeDom();
    const tbody = El('tbody');
    tbody.id = 'pp-issue-rows';
    doc.byId['pp-issue-rows'] = tbody;
    const D = payload(lang);
    const sent = [];
    const calls = { render: 0, refresh: 0, toast: [] };
    const timers = [];
    // a row as the list draws it: one td per select column, each double-clickable
    function drawRow() {
        tbody.textContent = '';
        const i = D.issues[0];
        const tr = El('tr');
        tr.setAttribute('data-issue', String(i.id));
        ['st', 'ty', 'pr', 'ms', 'cat', 'dd'].forEach((f) => {
            const td = El('td');
            td.setAttribute('data-ed', f);
            td.textContent = f + ':' + (f === 'cat' ? (i.cat || []).join(',') : String(i[f] == null ? '' : i[f]));
            tr.appendChild(td);
        });
        tbody.appendChild(tr);
    }
    drawRow();
    const env = {
        document: doc, D, L: { bk_none: '（なし）', bk_fail: '保存できませんでした', ed_hint: '' }, BULK_ON: true, CSRF: 't',
        FM: { el: null }, NED: { el: null }, currentScreen: 'issues', cmtBusy: false, QE: {}, COLL: null,
        ED_NAV_TIMER: null,
        selIds: () => opts.ticked || [],
        renderIssues: () => { calls.render++; drawRow(); },
        refreshData: () => { calls.refresh++; },
        toast: (m, bad) => { calls.toast.push([m, bad]); },
        alive: () => true,
        xhrErr: (x, d) => d,
        setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
        clearTimeout: () => {},
        $: {
            ajax(req) {
                const p = { req, d: null, f: null };
                sent.push(p);
                const chain = { done(fn) { p.d = fn; return chain; }, fail(fn) { p.f = fn; return chain; } };
                return chain;
            }
        },
        window: {}
    };
    const parts = [
        functionSource(core, 'own'), functionSource(core, 'esc'), functionSource(core, 'ppColor'), functionSource(core, 'ppEscKey'),
        statementSource(core, 'var ARROWS ='),
        functionSource(errors, 'prio'),
        functionSource(list, 'cmpText'), functionSource(list, 'metaRank'), functionSource(list, 'metaKeys'), functionSource(list, 'msSortKey'),
        functionSource(list, 'prioListMark'), functionSource(list, 'safeToRefresh'),
        functionSource(review, 'issueById'),
        functionSource(listEvents, 'edAttr'), functionSource(listEvents, 'edOptions'), functionSource(listEvents, 'edCurrent'),
        functionSource(listEvents, 'edAdopt'), functionSource(listEvents, 'edFail'), functionSource(listEvents, 'edSave'),
        functionSource(listEvents, 'edCell'),
        // the list's own double-click handler, as the page attaches it
        statementSource(listEvents, "document.getElementById('pp-issue-rows').addEventListener('dblclick', function (ev) {\n        if (!BULK_ON)")
    ];
    const names = Object.keys(env);
    const body = parts.join('\n') + '\nreturn { prioListMark, prio, edOptions, safeToRefresh, edCell };';
    // eslint-disable-next-line no-new-func
    const fns = new Function(...names, body)(...names.map((n) => env[n]));
    function runTimers() { while (timers.length) { const t = timers.shift(); t.fn(); } }
    function cell(f) { return tbody.children[0].children.find((td) => td.getAttribute('data-ed') === f); }
    return { doc, event, D, tbody, sent, calls, fns, runTimers, cell };
}

// Double-click the cell, then pick `value` in its picker the way a browser does it.
function pickInCell(page, f, value) {
    const td = page.cell(f);
    td.dispatchEvent(page.event('click'));
    td.dispatchEvent(page.event('click'));
    td.dispatchEvent(page.event('dblclick'));
    const sel = td.querySelector('.pp-ed-in');
    assert.ok(sel && sel.tagName === 'SELECT', f + ': the cell turned into a picker');
    assert.strictEqual(page.doc.activeElement, sel, f + ': the picker has the focus');
    // opening the list: mousedown and focus on the picker (it already has the focus)
    sel.dispatchEvent(page.event('mousedown'));
    sel.focus();
    sel.dispatchEvent(page.event('click'));
    // a window focus / redraw check while the list is open does not take it away
    assert.strictEqual(page.fns.safeToRefresh(), false, f + ': no redraw while the picker is open');
    page.runTimers();
    assert.ok(td.querySelector('.pp-ed-in') === sel, f + ': the picker is still there while its list is open');
    // choosing: the option is selected, change, then the focus leaves
    sel.value = value;
    assert.strictEqual(sel.value, value, f + ': ' + value + ' is one of the choices');
    sel.dispatchEvent(page.event('change'));
    sel.blur();
    page.runTimers();
    return sel;
}

const PRIORITY_OF = (p) => (p.D.priorities);

test('the middle priority (中) shows in the list, as a quiet badge', () => {
    const page = loadPage('ja');
    const mid = page.fns.prioListMark('3');
    assert.ok(mid.indexOf('中') >= 0, '中 is written: ' + mid);
    assert.ok(/class="bl-prio pp-prio-mid"/.test(mid), 'the badge, grey: ' + mid);
    assert.ok(mid.indexOf('pp-sr') < 0, 'not for a screen reader only');
    assert.ok(mid.indexOf('<svg') >= 0, 'with its arrow');
    // the others as they were
    ['1', '2', '4'].forEach((k) => {
        assert.strictEqual(page.fns.prioListMark(k), page.fns.prio(k), k + ' as before');
        assert.ok(page.fns.prioListMark(k).indexOf(PRIORITY_OF(page)[k].l) >= 0);
    });
    assert.strictEqual(page.fns.prioListMark(''), '', 'no priority: nothing');
    assert.ok(/\.pmportal \.bl-prio\.pp-prio-mid\{color:var\(--bl-muted\);font-weight:400;\}/.test(style), 'the stylesheet has the grey badge');
});

test('the choices of each select cell are the names, in order, with no row ticked', () => {
    const page = loadPage('ja');
    assert.strictEqual(page.doc.getElementById('pp-bk-pr'), null, 'the bulk edit selects are not built');
    assert.deepStrictEqual(page.fns.edOptions('pr'), [['1', '至急'], ['2', '高'], ['3', '中'], ['4', '低']]);
    assert.deepStrictEqual(page.fns.edOptions('st'), [['1', '未対応'], ['2', '処理中'], ['4', '完了']]);
    assert.deepStrictEqual(page.fns.edOptions('ty'), [['7', 'タスク'], ['8', 'バグ']]);
    assert.deepStrictEqual(page.fns.edOptions('ms'), [['21', 'v1.0'], ['22', 'v2.0']]);
    assert.deepStrictEqual(page.fns.edOptions('cat'), [['32', 'API'], ['31', 'UI']]);
    const en = loadPage('en');
    assert.deepStrictEqual(en.fns.edOptions('pr').map((o) => o[1]), ['Urgent', 'High', 'Normal', 'Low'], 'in the reader\'s language');
});

test('the priority picker reads 中 for a stored 3, and the four names', () => {
    const page = loadPage('ja');
    const td = page.cell('pr');
    td.dispatchEvent(page.event('dblclick'));
    const sel = td.querySelector('.pp-ed-in');
    assert.deepStrictEqual(sel.options.map((o) => o.textContent), ['至急', '高', '中', '低']);
    const chosen = sel.options.find((o) => o.selected);
    assert.ok(chosen, 'one is chosen');
    assert.strictEqual(chosen.textContent, '中');
    assert.strictEqual(chosen.value, '3');
    assert.ok(!sel.options.some((o) => o.textContent === '3'), 'no option reads 3');
});

const CASES = [
    { f: 'st', to: '2', set: { st: '2' } },
    { f: 'ty', to: '8', set: { ty: '8' } },
    { f: 'pr', to: '1', set: { pr: '1' } },
    { f: 'pr', to: '4', set: { pr: '4' } },
    { f: 'ms', to: '22', set: { ms: '22' } },
    { f: 'ms', to: '', set: { ms: '' } },
    { f: 'cat', to: '32', set: { cat: ['32'] } },
    { f: 'cat', to: '', set: { cat: '' } }
];
[[], ['101']].forEach((ticked) => {
    CASES.forEach((c) => {
        test('choosing ' + c.f + ' = ' + JSON.stringify(c.to) + ' saves it' + (ticked.length ? ' (a row ticked)' : ''), () => {
            const page = loadPage('ja', { ticked });
            pickInCell(page, c.f, c.to);
            assert.strictEqual(page.sent.length, 1, 'one save request');
            const req = page.sent[0].req;
            assert.strictEqual(req.url, '/pm/bulk');
            assert.strictEqual(req.type, 'POST');
            assert.deepStrictEqual(req.data, { ids: ['101'], set: c.set });
            // the server says it is saved: the row shows the new value at once
            const before = page.calls.render;
            page.sent[0].d({ ok: true, updated: 1 });
            assert.ok(page.calls.render > before, 'the list is drawn again');
            assert.strictEqual(page.calls.refresh, 1, 'and read again');
            const i = page.D.issues[0];
            if (c.f === 'cat') { assert.deepStrictEqual(i.cat, c.to ? [c.to] : []); } else { assert.strictEqual(i[c.f], c.to); }
            assert.strictEqual(page.cell(c.f).querySelector('.pp-ed-in'), null, 'the cell is no longer a picker');
        });
    });
});

test('the same value again, Esc, or clicking away save nothing', () => {
    let page = loadPage('ja');
    pickInCell(page, 'pr', '3');
    assert.strictEqual(page.sent.length, 0, 'the same value');
    page = loadPage('ja');
    let td = page.cell('st');
    td.dispatchEvent(page.event('dblclick'));
    let sel = td.querySelector('.pp-ed-in');
    sel.dispatchEvent(page.event('keydown', { key: 'Escape' }));
    assert.strictEqual(page.sent.length, 0, 'Esc');
    assert.strictEqual(page.cell('st').querySelector('.pp-ed-in'), null);
    page = loadPage('ja');
    td = page.cell('ty');
    td.dispatchEvent(page.event('dblclick'));
    sel = td.querySelector('.pp-ed-in');
    sel.blur();
    page.runTimers();
    assert.strictEqual(page.sent.length, 0, 'away');
    assert.strictEqual(page.cell('ty').querySelector('.pp-ed-in'), null, 'the cell is back');
});

test('a refused save puts the cell back and says so', () => {
    const page = loadPage('ja');
    pickInCell(page, 'pr', '2');
    page.sent[0].d({ ok: true, updated: 0, failed: [{ message: '権限がありません' }] });
    assert.deepStrictEqual(page.calls.toast[0], ['権限がありません', true]);
    assert.strictEqual(page.D.issues[0].pr, '3', 'the row keeps its value');
});

test('a date cell saves its day too', () => {
    const page = loadPage('ja');
    const td = page.cell('dd');
    td.dispatchEvent(page.event('dblclick'));
    const inp = td.querySelector('.pp-ed-in');
    inp.value = '2026/12/24';
    inp.dispatchEvent(page.event('change'));
    assert.deepStrictEqual(page.sent[0].req.data, { ids: ['101'], set: { dd: '2026/12/24' } });
    page.sent[0].d({ ok: true, updated: 1 });
    assert.strictEqual(page.D.issues[0].dd, '2026-12-24');
});

test('the built script has the same code', () => {
    const built = fs.readFileSync(path.join(PM, 'resources', 'js', 'script.js'), 'utf8');
    ['edOptions', 'edAdopt', 'prioListMark', 'safeToRefresh'].forEach((n) => {
        assert.ok(built.indexOf(functionSource(n === 'prioListMark' || n === 'safeToRefresh' ? list : listEvents, n)) >= 0, n + ' is built');
    });
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\ntest-pm-inline-edit: OK');
