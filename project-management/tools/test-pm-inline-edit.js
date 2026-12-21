#!/usr/bin/env node
// ExmentPM: the issue list's priority mark and the cells edited in place.
//   - the middle priority (中) shows in the list, as a quiet badge; the others as before
//   - one click (a tap) on an editable cell opens its picker there, in every column;
//     the subject opens the issue (the panel), the key is a link, a cell that cannot be
//     changed in place opens the issue; Ctrl+click opens the issue's own screen
//   - the pencil, a double-click, Enter (and Esc) on a focused cell; one picker at a time
//   - a reader who may not edit (no edit right: BULK_ON off) gets no pickers: a click opens the issue
//   - a select cell (status, type, priority, milestone, category) offers the project's
//     choices by their names, the current one chosen, with no row ticked for bulk edit
//   - choosing another one sends the save with that value, and the row shows it
//   - a redraw (the window coming back) does not take an open picker away
//
//   node project-management/tools/test-pm-inline-edit.js
//
// The functions are read out of resources/js/src/ and run against a small stand-in of the
// page (no browser): the events come in the order a browser sends them - click (and
// dblclick) on the cell, then on the picker mousedown, focus, (its list), change, and blur.
// The row's own click (events.js: the issue over the list) is the page's code too.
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
const events = read('events.js');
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
// the block `if (<head>...) { ... }` that follows `from` in the source, whole
function blockAfter(source, from, head) {
    const at = source.indexOf(from);
    assert.ok(at >= 0, from + ' is not in the source');
    const start = source.indexOf(head, at);
    assert.ok(start >= 0, head + ' is not in the source');
    let depth = 0;
    for (let i = source.indexOf('{', start); i < source.length; i++) {
        if (source[i] === '{') { depth++; }
        if (source[i] === '}' && --depth === 0) { return source.slice(at, i + 1); }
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
        if (sel.indexOf(',') >= 0) { return sel.split(',').some((x) => matches(el, x.trim())); }
        let m;
        if ((m = /^#([\w-]+) (.+)$/.exec(sel))) {
            if (!matches(el, m[2])) { return false; }
            for (let p = el.parentNode; p; p = p.parentNode) { if (p.id === m[1]) { return true; } }
            return false;
        }
        if ((m = /^\.([\w-]+)$/.exec(sel))) { return el.classList.contains(m[1]); }
        if ((m = /^(\w+)\[([\w-]+)\]$/.exec(sel))) { return el.tagName === m[1].toUpperCase() && el.hasAttribute(m[2]); }
        if ((m = /^(\w+)\[([\w-]+)="([^"]*)"\]$/.exec(sel))) { return el.tagName === m[1].toUpperCase() && el.getAttribute(m[2]) === m[3]; }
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
            captures: {},
            addEventListener(type, fn, capture) {
                const box = capture ? this.captures : this.listeners;
                (box[type] = box[type] || []).push(fn);
            },
            removeEventListener(type, fn) { this.listeners[type] = (this.listeners[type] || []).filter((f) => f !== fn); },
            dispatchEvent(ev) {
                ev.target = ev.target || this;
                // capture: from the top down to the parent; then the target and up
                const up = [];
                for (let e = this.parentNode; e; e = e.parentNode) { up.unshift(e); }
                for (const e of up) {
                    (e.captures[ev.type] || []).slice().forEach((fn) => fn.call(e, ev));
                    if (ev.stopped) { return !ev.defaultPrevented; }
                }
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
    const root = El('div');
    const table = El('table');
    const tbody = El('tbody');
    tbody.id = 'pp-issue-rows';
    doc.byId['pp-issue-rows'] = tbody;
    root.appendChild(table);
    table.appendChild(tbody);
    const D = payload(lang);
    const sent = [];
    const calls = { render: 0, refresh: 0, toast: [], panel: [], go: [], filtersReset: 0 };
    const timers = [];
    const bulkOn = opts.bulkOn !== false;
    let fns = null;
    // a row as the list draws it: the tick, the type, the key (a link), the subject,
    // the assignees, the status ... due; the editable ones marked by edAttr, with a pencil
    function drawRow() {
        tbody.textContent = '';
        const i = D.issues[0];
        const tr = El('tr');
        tr.setAttribute('data-issue', String(i.id));
        function cell(f, text, cls) {
            const td = El('td');
            if (cls) { td.className = cls; }
            const attr = f ? fns.edAttr(f) : '';
            const m = /data-ed="(\w+)"/.exec(attr);
            if (m) { td.setAttribute('data-ed', m[1]); }
            if (/tabindex="0"/.test(attr)) { td.setAttribute('tabindex', '0'); }
            td.textContent = text;
            if (m) {
                const pen = El('button');
                pen.className = 'pp-ed-pen';
                td.appendChild(pen);
            }
            tr.appendChild(td);
            return td;
        }
        if (bulkOn) {
            const chk = cell(null, '', 'chk');
            const box = El('input');
            box.className = 'pp-bchk';
            chk.appendChild(box);
        }
        cell('ty', 'ty:' + i.ty, 'c-ty');
        const keyTd = cell(null, '');
        const key = El('a');
        key.className = 'bl-key';
        key.setAttribute('href', '#issue-' + i.key);
        key.textContent = i.key;
        keyTd.appendChild(key);
        const sub = cell(null, '', 'sub');
        const stx = El('span');
        stx.className = 'pp-stx';
        stx.textContent = 'subject';
        sub.appendChild(stx);
        cell(null, 'assignee', 'c-as');
        ['st', 'pr', 'ms', 'cat', 'sd', 'dd'].forEach((f) => {
            cell(f, f + ':' + (f === 'cat' ? (i.cat || []).join(',') : String(i[f] == null ? '' : i[f])));
        });
        cell(null, '50%', 'pg');
        tbody.appendChild(tr);
    }
    const env = {
        document: doc, D, L: { bk_none: '（なし）', bk_fail: '保存できませんでした', ed_hint: 'hint' }, BULK_ON: bulkOn, CSRF: 't',
        FM: { el: null }, NED: { el: null }, currentScreen: 'issues', cmtBusy: false, QE: {}, COLL: null,
        root,
        issueHash: (id) => 'issue-' + id,
        ppPanelOpenFromList: (id) => { calls.panel.push(String(id)); return opts.noPanel ? false : true; },
        ppHashGo: (h) => { calls.go.push(h); },
        filtersReset: () => { calls.filtersReset++; },
        edHintSeen: () => {},
        MouseEvent: function (type, init) { return event(type, init); },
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
        functionSource(core, 'own'), functionSource(core, 'stOwn'), functionSource(core, 'esc'), functionSource(core, 'ppColor'), functionSource(core, 'ppEscKey'),
        statementSource(core, 'var ARROWS ='),
        functionSource(errors, 'prio'),
        functionSource(list, 'cmpText'), functionSource(list, 'metaRank'), functionSource(list, 'metaKeys'), functionSource(list, 'msSortKey'),
        functionSource(list, 'prioListMark'), functionSource(list, 'safeToRefresh'),
        functionSource(review, 'issueById'),
        'var ED_OPEN = null;',
        functionSource(listEvents, 'edAttr'), functionSource(listEvents, 'edOptions'), functionSource(listEvents, 'edCurrent'),
        functionSource(listEvents, 'edAdopt'), functionSource(listEvents, 'edBusy'), functionSource(listEvents, 'edFind'),
        functionSource(listEvents, 'edRefocus'), functionSource(listEvents, 'edFail'), functionSource(listEvents, 'edSave'),
        functionSource(listEvents, 'edCell'),
        // the list's own handlers, as the page attaches them: double-click, click, Enter
        statementSource(listEvents, "document.getElementById('pp-issue-rows').addEventListener('dblclick', function (ev) {\n        if (!BULK_ON)"),
        statementSource(listEvents, "document.getElementById('pp-issue-rows').addEventListener('click', function (ev) {\n        if (!BULK_ON)"),
        statementSource(listEvents, "document.getElementById('pp-issue-rows').addEventListener('keydown', function (ev) {\n        if (!BULK_ON"),
        // the pencil (list.js: a capture listener on the rows, before the row's own click)
        "var rows = document.getElementById('pp-issue-rows');",
        statementSource(list, "rows.addEventListener('click', function (ev) {\n            if (ev.target.closest && ev.target.closest('.pp-empty-clear'))"),
        // the row's own click (events.js): the issue over the list
        "root.addEventListener('click', function (ev) {\n" +
            blockAfter(events, "var row = ev.target.closest('tr[data-issue]');", 'if (row && ') + '\n});'
    ];
    const names = Object.keys(env);
    const body = parts.join('\n') + '\nreturn { prioListMark, prio, edOptions, safeToRefresh, edCell, edAttr };';
    // eslint-disable-next-line no-new-func
    fns = new Function(...names, body)(...names.map((n) => env[n]));
    drawRow();
    function runTimers() { while (timers.length) { const t = timers.shift(); t.fn(); } }
    function cell(f) { return tbody.children[0].children.find((td) => td.getAttribute('data-ed') === f); }
    function cls(c) { return tbody.children[0].children.find((td) => td.classList.contains(c)); }
    function openPicker() { return tbody.querySelector('.pp-ed-in'); }
    return { doc, event, D, tbody, sent, calls, fns, runTimers, cell, cls, openPicker, El };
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

// ---- one click opens the picker; the subject opens the issue ----
const ALL_EDIT = ['st', 'ty', 'pr', 'ms', 'cat', 'sd', 'dd'];
ALL_EDIT.forEach((f) => {
    test('one click on the ' + f + ' cell opens its picker there, and not the issue', () => {
        const page = loadPage('ja');
        const td = page.cell(f);
        assert.ok(td, f + ': the cell is editable');
        assert.strictEqual(td.getAttribute('tabindex'), '0', f + ': the cell takes the focus');
        td.dispatchEvent(page.event('click'));
        const ed = td.querySelector('.pp-ed-in');
        assert.ok(ed, f + ': the picker is in the cell');
        assert.strictEqual(ed.tagName, f === 'sd' || f === 'dd' ? 'INPUT' : 'SELECT');
        assert.strictEqual(page.doc.activeElement, ed, f + ': with the focus');
        assert.deepStrictEqual(page.calls.panel, [], f + ': the issue is not opened');
        assert.deepStrictEqual(page.calls.go, []);
        // the picker clicked into: still the picker, still no issue
        ed.dispatchEvent(page.event('click'));
        page.runTimers();
        assert.strictEqual(td.querySelector('.pp-ed-in'), ed);
        assert.deepStrictEqual(page.calls.panel, []);
    });
});

test('one click, then a choice, saves it (no double-click needed)', () => {
    const page = loadPage('ja');
    const td = page.cell('st');
    td.dispatchEvent(page.event('click'));
    const sel = td.querySelector('.pp-ed-in');
    assert.deepStrictEqual(sel.options.map((o) => o.textContent), ['未対応', '処理中', '完了']);
    sel.value = '2';
    sel.dispatchEvent(page.event('change'));
    sel.blur();
    page.runTimers();
    assert.deepStrictEqual(page.sent[0].req.data, { ids: ['101'], set: { st: '2' } });
    page.sent[0].d({ ok: true, updated: 1 });
    assert.strictEqual(page.D.issues[0].st, '2');
    assert.strictEqual(page.openPicker(), null);
    assert.deepStrictEqual(page.calls.panel, []);
});

test('a tap (touch) on a cell opens its picker too', () => {
    const page = loadPage('ja');
    page.cell('pr').dispatchEvent(page.event('click', { pointerType: 'touch' }));
    assert.ok(page.cell('pr').querySelector('.pp-ed-in'));
    assert.deepStrictEqual(page.calls.panel, []);
});

test('the subject opens the issue (the panel), no picker', () => {
    const page = loadPage('ja');
    const stx = page.cls('sub').children[0];
    stx.dispatchEvent(page.event('click'));
    assert.deepStrictEqual(page.calls.panel, ['101']);
    assert.deepStrictEqual(page.calls.go, [], 'over the list, not the issue\'s own screen');
    assert.strictEqual(page.openPicker(), null);
    // with no panel on the page: the issue's own screen
    const solo = loadPage('ja', { noPanel: true });
    solo.cls('sub').dispatchEvent(solo.event('click'));
    assert.deepStrictEqual(solo.calls.go, ['issue-101']);
});

test('the key is a link: followed as it is, no picker, the row does not open it twice', () => {
    const page = loadPage('ja');
    const key = page.tbody.children[0].children.find((td) => td.querySelector('.bl-key')).querySelector('.bl-key');
    const ev = page.event('click');
    key.dispatchEvent(ev);
    assert.strictEqual(ev.defaultPrevented, false, 'the link is followed');
    assert.deepStrictEqual(page.calls.panel, []);
    assert.strictEqual(page.openPicker(), null);
});

test('a cell that cannot be changed in place opens the issue as before', () => {
    ['c-as', 'pg'].forEach((c) => {
        const page = loadPage('ja');
        page.cls(c).dispatchEvent(page.event('click'));
        assert.deepStrictEqual(page.calls.panel, ['101'], c);
        assert.strictEqual(page.openPicker(), null, c);
    });
});

test('the tick box ticks: no picker, no issue', () => {
    const page = loadPage('ja');
    const box = page.cls('chk').children[0];
    box.dispatchEvent(page.event('click'));
    assert.deepStrictEqual(page.calls.panel, []);
    assert.strictEqual(page.openPicker(), null);
});

test('Ctrl / Cmd / Shift + click on a cell opens the issue\'s own screen, as before', () => {
    ['ctrlKey', 'metaKey', 'shiftKey'].forEach((k) => {
        const page = loadPage('ja');
        page.cell('pr').dispatchEvent(page.event('click', { [k]: true }));
        assert.strictEqual(page.openPicker(), null, k);
        assert.deepStrictEqual(page.calls.go, ['issue-101'], k);
    });
});

test('a link inside an editable cell is followed, not turned into a picker', () => {
    const page = loadPage('ja');
    const a = page.El('a');
    a.setAttribute('href', '#x');
    page.cell('ms').appendChild(a);
    a.dispatchEvent(page.event('click'));
    assert.strictEqual(page.openPicker(), null);
    assert.deepStrictEqual(page.calls.panel, []);
});

test('the pencil and a double-click still open the same picker', () => {
    let page = loadPage('ja');
    const pen = page.cell('ty').querySelector('.pp-ed-pen');
    pen.dispatchEvent(page.event('click'));
    assert.ok(page.cell('ty').querySelector('.pp-ed-in'), 'the pencil');
    assert.deepStrictEqual(page.calls.panel, []);
    page = loadPage('ja');
    const td = page.cell('cat');
    td.dispatchEvent(page.event('click'));
    const first = td.querySelector('.pp-ed-in');
    td.dispatchEvent(page.event('click'));
    td.dispatchEvent(page.event('dblclick'));
    assert.strictEqual(td.querySelector('.pp-ed-in'), first, 'the double-click keeps the one picker');
    assert.deepStrictEqual(page.calls.panel, []);
});

test('Enter on a focused cell opens its picker; Esc puts the cell back with the focus on it', () => {
    const page = loadPage('ja');
    let td = page.cell('pr');
    td.focus();
    const ev = page.event('keydown', { key: 'Enter' });
    td.dispatchEvent(ev);
    assert.ok(ev.defaultPrevented);
    const sel = td.querySelector('.pp-ed-in');
    assert.ok(sel, 'the picker');
    assert.strictEqual(page.doc.activeElement, sel);
    // Enter inside the picker is the picker's, not a second open
    sel.dispatchEvent(page.event('keydown', { key: 'Enter' }));
    assert.strictEqual(page.cell('pr').querySelector('.pp-ed-in'), sel);
    sel.dispatchEvent(page.event('keydown', { key: 'Escape' }));
    td = page.cell('pr');
    assert.strictEqual(td.querySelector('.pp-ed-in'), null, 'back');
    assert.strictEqual(page.doc.activeElement, td, 'the focus is on the cell again');
    assert.strictEqual(page.sent.length, 0);
    // F2 too; other keys do nothing
    td.dispatchEvent(page.event('keydown', { key: 'a' }));
    assert.strictEqual(page.openPicker(), null);
    td.dispatchEvent(page.event('keydown', { key: 'F2' }));
    assert.ok(page.cell('pr').querySelector('.pp-ed-in'));
});

test('Enter, a choice: saved, and the focus is back on the cell', () => {
    const page = loadPage('ja');
    page.cell('ms').focus();
    page.cell('ms').dispatchEvent(page.event('keydown', { key: 'Enter' }));
    const sel = page.cell('ms').querySelector('.pp-ed-in');
    sel.value = '22';
    sel.dispatchEvent(page.event('change'));
    page.sent[0].d({ ok: true, updated: 1 });
    assert.strictEqual(page.D.issues[0].ms, '22');
    assert.strictEqual(page.doc.activeElement, page.cell('ms'));
});

test('a click on another cell closes the open picker: one at a time', () => {
    const page = loadPage('ja');
    page.cell('st').dispatchEvent(page.event('click'));
    const first = page.cell('st').querySelector('.pp-ed-in');
    // the mousedown on the next cell takes the focus away, then its click
    first.blur();
    page.cell('pr').dispatchEvent(page.event('click'));
    const second = page.cell('pr').querySelector('.pp-ed-in');
    assert.ok(second, 'the second picker');
    assert.strictEqual(page.cell('st').querySelector('.pp-ed-in'), null, 'the first cell is back');
    // the first picker's late blur does not take the second away
    page.runTimers();
    assert.strictEqual(page.cell('pr').querySelector('.pp-ed-in'), second);
    assert.strictEqual(page.sent.length, 0);
});

test('a save coming back while another picker is open leaves that picker alone', () => {
    const page = loadPage('ja');
    page.cell('st').dispatchEvent(page.event('click'));
    const sel = page.cell('st').querySelector('.pp-ed-in');
    sel.value = '2';
    sel.dispatchEvent(page.event('change'));
    page.cell('pr').dispatchEvent(page.event('click'));
    const open = page.cell('pr').querySelector('.pp-ed-in');
    assert.ok(open);
    page.sent[0].d({ ok: true, updated: 1 });
    assert.strictEqual(page.D.issues[0].st, '2', 'the saved value is kept');
    assert.strictEqual(page.cell('pr').querySelector('.pp-ed-in'), open, 'the open picker stays');
    open.dispatchEvent(page.event('keydown', { key: 'Escape' }));
    assert.ok(page.cell('st').textContent.indexOf('st:2') === 0, 'the list then shows the saved status');
});

test('a cell being saved is not opened again', () => {
    const page = loadPage('ja');
    const td = page.cell('ty');
    td.classList.add('pp-ed-saving');
    td.dispatchEvent(page.event('click'));
    assert.strictEqual(page.openPicker(), null);
    assert.deepStrictEqual(page.calls.panel, [], 'and not the issue either');
});

test('a reader who may not edit: no editable cells, a click anywhere opens the issue', () => {
    const page = loadPage('ja', { bulkOn: false });
    assert.strictEqual(page.fns.edAttr('pr'), '', 'no data-ed, no tabindex');
    const tr = page.tbody.children[0];
    assert.ok(!tr.children.some((td) => td.hasAttribute('data-ed')), 'no cell marked');
    assert.ok(!tr.children.some((td) => td.querySelector('.pp-ed-pen')), 'no pencil');
    // the status, priority ... cells: the issue, as before
    tr.children.filter((td) => !td.querySelector('.bl-key')).forEach((td, n) => {
        td.dispatchEvent(page.event('click'));
        assert.strictEqual(page.calls.panel.length, n + 1, 'cell ' + n + ' opens the issue');
    });
    tr.children.forEach((td) => { td.dispatchEvent(page.event('dblclick')); td.dispatchEvent(page.event('keydown', { key: 'Enter' })); });
    assert.strictEqual(page.openPicker(), null, 'no picker by double-click or Enter either');
});

test('the row\'s own click no longer waits for a double-click', () => {
    assert.ok(events.indexOf('ED_NAV_TIMER') < 0 && listEvents.indexOf('ED_NAV_TIMER') < 0, 'no timer left');
    assert.ok(/if \(held \|\| !ppPanelOpenFromList\(rowId\)\) \{ ppHashGo\(hash\); \}/.test(events));
    assert.ok(/td\[data-ed\]\{cursor:pointer;\}/.test(style), 'the cell looks clickable');
    assert.ok(/td\[data-ed\]:focus-visible\{outline:/.test(style), 'the focused cell is seen');
});

test('the built script has the same code', () => {
    const built = fs.readFileSync(path.join(PM, 'resources', 'js', 'script.js'), 'utf8');
    // script.js is the sources made smaller (no comments, no indentation): compare the same way
    const { compact } = require('./build-pm-script.js');
    ['edOptions', 'edAdopt', 'edCell', 'edFind', 'edRefocus', 'prioListMark', 'safeToRefresh'].forEach((n) => {
        assert.ok(built.indexOf(compact(functionSource(n === 'prioListMark' || n === 'safeToRefresh' ? list : listEvents, n)).trim()) >= 0, n + ' is built');
    });
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\ntest-pm-inline-edit: OK');
