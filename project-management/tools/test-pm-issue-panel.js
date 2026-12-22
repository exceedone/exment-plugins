#!/usr/bin/env node
// ExmentPM: an issue opened over the list it was clicked in (the panel from the right).
//
//   node project-management/tools/test-pm-issue-panel.js
//
// resources/js/issue-panel.js is run with a small fake browser: which links open the panel,
// the order ‹ › follow, the address (the issue's hash while it is open, Back closes it), what
// the page in the frame tells it. Then the project page's side (resources/js/src/panel.js):
// the order of the issue list, the frame's way of changing the hash, and the places that hand
// a click to the panel.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const { execFileSync } = require('child_process');

const PM = path.join(__dirname, '..', 'ExmentPM');
const JS = path.join(PM, 'resources', 'js');
const read = (file) => fs.readFileSync(file, 'utf8').replace(/\r\n/g, '\n');
const src = (name) => read(path.join(JS, 'src', name));
const PANEL = read(path.join(JS, 'issue-panel.js'));

let failed = 0;
const waiting = [];
function test(name, fn) {
    const bad = (e) => { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); };
    try {
        const out = fn();
        // a test that waits (a save that fails later): its line comes when it is done
        if (out && typeof out.then === 'function') { waiting.push(out.then(() => console.log('ok   ' + name), bad)); return; }
        console.log('ok   ' + name);
    } catch (e) { bad(e); }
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

const ORIGIN = 'https://pm.example.invalid';
const BASE = '/admin/plugins/exment_pm';

/* ------------------------------------------------ a small fake browser -- */
// Elements answer querySelector with one element per selector (made when first asked for):
// enough for a script that builds its markup as a string and then reads parts of it back.
function makeBrowser(opts) {
    opts = opts || {};
    const listeners = { window: {}, document: {} };
    const on = (map) => (type, fn) => { (map[type] = map[type] || []).push(fn); };
    const fire = (map, type, ev) => (map[type] || []).slice().forEach((fn) => fn(ev || { type }));
    const doc = { readyState: 'complete', activeElement: null };

    function el(tag) {
        const parts = {};
        const attrs = {};
        const classes = new Set();
        const handlers = {};
        const node = {
            tagName: String(tag || 'div').toUpperCase(), hidden: false, disabled: false, textContent: '', title: '', children: [], parentNode: null,
            classList: { add: (c) => classes.add(c), remove: (c) => classes.delete(c), contains: (c) => classes.has(c), toggle: (c, v) => { v ? classes.add(c) : classes.delete(c); } },
            setAttribute: (k, v) => { attrs[k] = String(v); },
            getAttribute: (k) => (k in attrs ? attrs[k] : null),
            hasAttribute: (k) => k in attrs,
            removeAttribute: (k) => { delete attrs[k]; },
            addEventListener: (type, fn) => { (handlers[type] = handlers[type] || []).push(fn); },
            fire: (type, ev) => (handlers[type] || []).forEach((fn) => fn(ev)),
            querySelector: (sel) => (parts[sel] = parts[sel] || el('span')),
            querySelectorAll: () => [],
            appendChild: (child) => { node.children.push(child); child.parentNode = node; return child; },
            removeChild: (child) => { node.children = node.children.filter((c) => c !== child); child.parentNode = null; },
            contains: (other) => other === node || node.children.some((c) => c.contains(other)) || Object.keys(parts).some((k) => parts[k] === other),
            closest: () => null,
            focus: () => { doc.activeElement = node; },
            offsetParent: {},
        };
        Object.defineProperty(node, 'innerHTML', { set() {}, get() { return ''; } });
        Object.defineProperty(node, 'className', { set(v) { classes.clear(); String(v).split(/\s+/).filter(Boolean).forEach((c) => classes.add(c)); }, get() { return Array.from(classes).join(' '); } });
        if (node.tagName === 'A') {
            let href = '';
            Object.defineProperty(node, 'href', { set(v) { href = new URL(String(v), ORIGIN + loc.pathname).href; }, get() { return href; } });
            Object.defineProperty(node, 'pathname', { get() { return new URL(href).pathname; } });
            Object.defineProperty(node, 'origin', { get() { return new URL(href).origin; } });
        }
        return node;
    }

    // the address and its history: an entry is { state, url }
    const entries = [{ state: null, url: opts.url || BASE }];
    let at = 0;
    const loc = {
        origin: ORIGIN,
        get pathname() { return entries[at].url.split(/[?#]/)[0]; },
        get search() { const m = entries[at].url.match(/\?[^#]*/); return m ? m[0] : ''; },
        get hash() { const i = entries[at].url.indexOf('#'); return i < 0 ? '' : entries[at].url.slice(i); },
        assigned: [],
        assign(u) { loc.assigned.push(u); },
    };
    const history = {
        get state() { return entries[at].state; },
        get length() { return entries.length; },
        pushState(state, t, url) { entries.splice(at + 1); entries.push({ state, url }); at = entries.length - 1; },
        replaceState(state, t, url) { entries[at] = { state, url }; },
        back() { if (at > 0) { at--; fire(listeners.window, 'popstate', { type: 'popstate' }); } },
    };

    const bar = el('nav');
    bar.setAttribute('data-search-url', ORIGIN + BASE + '/search');
    const data = el('script');
    data.textContent = JSON.stringify({ panel: { pos: '%s / %s', missing: 'not found', mode: opts.mode || 'panel', mode_url: ORIGIN + BASE + '/issue-open' } });
    const posted = [];
    const fetched = [];
    const timers = [];
    // what waits for a moment (reading ahead waits, then waits for a quiet one): run when a test says so
    const runTimers = () => { for (let n = 0; n < 3; n++) { timers.splice(0).forEach((fn) => { if (fn) { fn(); } }); } };
    // the timers set so far, once (what they set waits: a frame let go after ten minutes)
    const runOnce = () => { timers.splice(0).forEach((fn) => { if (fn) { fn(); } }); };
    const ids = { 'pp-top': bar, 'pp-topbar-data': data };
    if (opts.portal) { ids.pmportal = el('div'); }
    const events = [];
    Object.assign(doc, {
        body: el('body'),
        documentElement: Object.assign(el('html'), { contains: () => true }),
        getElementById: (id) => ids[id] || null,
        createElement: (tag) => el(tag),
        querySelectorAll: () => [],
        querySelector: () => null,
        addEventListener: on(listeners.document),
        dispatchEvent: (ev) => { events.push(ev.detail); fire(listeners.document, ev.type, ev); },
    });
    const win = {
        document: doc, location: loc, history, frameElement: opts.frameElement || null,
        addEventListener: on(listeners.window),
        dispatchEvent: (ev) => fire(listeners.window, ev.type, ev),
        requestAnimationFrame: (fn) => fn(),
        setTimeout: (fn) => { timers.push(fn); return timers.length; }, clearTimeout: (id) => { if (id) { timers[id - 1] = null; } },
        CustomEvent: function (type, init) { this.type = type; this.detail = init.detail; },
        HashChangeEvent: function (type) { this.type = type; },
        fetch: (url, init) => {
            // a GET: the inside of a light page read ahead
            if (!init || !init.body) {
                fetched.push(String(url));
                return opts.fetchFails ? Promise.reject(new Error('x')) : Promise.resolve({ ok: true, headers: { get: (k) => (k === 'X-PP-Light' ? '1' : null) }, text: () => Promise.resolve('part ' + url) });
            }
            posted.push([url, JSON.parse(init.body)]); return opts.fetchFails ? Promise.reject(new Error('x')) : Promise.resolve({ ok: true });
        },
    };
    win.window = win;
    const pjaxOn = {};
    if (opts.jquery) {
        const chain = { on: (type, fn) => { (pjaxOn[String(type).split('.')[0]] = pjaxOn[String(type).split('.')[0]] || []).push(fn); return chain; } };
        win.jQuery = () => chain;
    }
    vm.runInNewContext(PANEL, Object.assign(win, { console, JSON, URL, Array, Object, String, Number, Math }));
    return { win, doc, loc, history, entries, events, el, posted, fetched, runTimers, runOnce, docFire: (type, ev) => fire(listeners.document, type, ev), move: (ev) => fire(listeners.document, 'mousemove', ev), out: (ev) => fire(listeners.document, 'mouseout', ev), focus: (ev) => fire(listeners.document, 'focusin', ev), pjax: (type, ...args) => (pjaxOn[type] || []).forEach((fn) => fn({ type }, ...args)), api: win.PmIssuePanel, click: (ev) => fire(listeners.document, 'click', ev), change: (ev) => fire(listeners.document, 'change', ev), key: (ev) => fire(listeners.document, 'keydown', ev) };
}
// A list of links as a page has them, and a click on one of them.
function makeList(b, hrefs, extra) {
    const list = { querySelectorAll: () => links };
    const links = hrefs.map((href, n) => {
        const a = b.el('a');
        a.href = href;
        a.target = '';
        a.textContent = 'Subject ' + (n + 1);
        a.querySelector = () => null;
        a.closest = (sel) => (sel === 'a[href]' ? a : (sel.indexOf('[data-body]') >= 0 ? list : null));
        Object.assign(a, (extra && extra[n]) || {});
        return a;
    });
    return links;
}
function clickEvent(target, more) {
    return Object.assign({ target, button: 0, defaultPrevented: false, preventDefault() { this.defaultPrevented = true; } }, more || {});
}
const U = (code, key) => ORIGIN + BASE + '/' + code + '#issue-' + key;
// the light page of an issue: what the frame reads
const LU = (code, key) => ORIGIN + BASE + '/' + code + '?pp_issue=' + key + '#issue-' + key;
// The page in the frame, as far as the panel looks at it.
function frameWin(b, page) {
    const replaced = [];
    const w = {
        ppPanelFrameReady: true,
        document: { getElementById: (id) => (id === 'pmportal' ? {} : null), documentElement: { classList: { add() {} } }, head: null },
        location: { origin: ORIGIN, pathname: page.replace(ORIGIN, ''), hash: '', replace(u) { replaced.push(u); this.hash = u.slice(u.indexOf('#')); } },
        replaced,
    };
    b.api._state.frame.contentWindow = w;
    return w;
}

/* ------------------------------------------------ the panel ------------ */
test('node --check reads the panel\'s script', () => {
    execFileSync(process.execPath, ['--check', path.join(JS, 'issue-panel.js')], { stdio: 'pipe' });
});

test('an address names an issue of a project: the project\'s page and the key', () => {
    const b = makeBrowser();
    const p = b.api._parse;
    const hit = p(U('WEB', 'TK00012'), BASE, ORIGIN);
    assert.deepStrictEqual([hit.page, hit.ref, hit.hash], [ORIGIN + BASE + '/WEB', 'TK00012', 'issue-TK00012']);
    assert.strictEqual(p(U('WEB', 'TK00012') + '?c=7', BASE, ORIGIN).url, U('WEB', 'TK00012') + '?c=7', 'a link to a comment keeps the comment');
    assert.strictEqual(p(U('WEB', 'TK00012') + '?edit', BASE, ORIGIN), null, 'the editor\'s address is not the panel\'s');
    assert.strictEqual(p(ORIGIN + BASE + '/WEB#issues', BASE, ORIGIN), null, 'the list');
    assert.strictEqual(p(ORIGIN + BASE + '#issue-TK00012', BASE, ORIGIN), null, 'no project');
    assert.strictEqual(p(ORIGIN + '/admin/data/pm_issue/3#issue-1', BASE, ORIGIN), null, 'not a page of the portal');
    assert.strictEqual(p('https://other.example.invalid' + BASE + '/WEB#issue-TK00012', BASE, ORIGIN), null, 'another site');
});

test('a plain click on a link to an issue opens the panel; the links around it are its list', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('OPS', 'TK00002'), U('WEB', 'TK00001'), U('WEB', 'TK00003'), ORIGIN + BASE + '/WEB#issues']);
    const ev = clickEvent(links[1]);
    b.click(ev);
    assert.ok(ev.defaultPrevented, 'the link is not followed');
    assert.ok(b.api.isOpen());
    const s = b.api._state;
    assert.deepStrictEqual(Array.from(s.items, (i) => i.ref), ['TK00001', 'TK00002', 'TK00003'], 'each issue once, in the order of the screen');
    assert.strictEqual(s.index, 1);
    assert.strictEqual(b.loc.hash, '#issue-TK00002', 'the address follows the issue');
    assert.strictEqual(b.history.length, 2, 'one entry of the history');
    assert.strictEqual(s.frame.src, LU('OPS', 'TK00002'), 'the frame reads the light page of the issue');
    assert.strictEqual(s.frame.getAttribute('data-pp-issue-frame'), '1');
    assert.strictEqual(s.el.querySelector('.pp-ipanel-pos').textContent, '2 / 3');
    const box = s.el.querySelector('.pp-ipanel-box');
    assert.strictEqual(b.doc.activeElement, box, 'the focus moves into the panel');
    assert.deepStrictEqual(b.events.map((e) => e.type), ['open']);
    assert.strictEqual(b.events[0].under, '', 'the page under it is told the hash it had');
});

test('a list a page marked as one (several tables) is one list for previous / next', () => {
    const b = makeBrowser();
    const first = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    const second = makeList(b, [U('OPS', 'TK00003'), U('WEB', 'TK00001')]);
    const whole = { querySelectorAll: () => first.concat(second) };
    first.concat(second).forEach((a) => {
        const table = a.closest;
        a.closest = (sel) => (sel === '[data-pp-issue-list]' ? whole : table(sel));
    });
    b.click(clickEvent(second[0]));
    const s = b.api._state;
    assert.deepStrictEqual(Array.from(s.items, (i) => i.ref), ['TK00001', 'TK00002', 'TK00003'], 'every table of the list, each issue once');
    assert.strictEqual(s.index, 2);
});

test('the head names the issue by its subject, never by the whole text of a row', () => {
    const b = makeBrowser();
    // a line of the feed: a link with several parts (who, when, the project, the key and the label)
    const feed = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')], [
        { textContent: 'AB Somebody added an issue 2026/12/08 14:46 Project WEB-1 The real subject', children: [{}, {}] },
        { textContent: 'AB Somebody commented Project WEB-2 Another', children: [{}, {}] },
    ]);
    feed[1].setAttribute('data-pp-subject', 'Another');
    b.click(clickEvent(feed[0]));
    const s = b.api._state;
    const title = () => s.el.querySelector('.pp-ipanel-title .s').textContent;
    assert.strictEqual(title(), '', 'nothing until the issue says its subject');
    assert.strictEqual(s.items[1].subject, 'Another', 'a row may say its subject (data-pp-subject)');
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'The real subject' });
    assert.strictEqual(title(), 'The real subject');
    // closed, and the same issue opened again from another row: the page in the frame is the
    // same and does not say "shown" again - the head keeps the subject it gave
    b.api.close();
    w.location.hash = '#issue-TK00001';
    const again = makeList(b, [U('WEB', 'TK00001')], [{ textContent: 'a whole row of words', children: [{}] }]);
    b.click(clickEvent(again[0]));
    assert.strictEqual(title(), 'The real subject');
    assert.strictEqual(s.el.querySelector('.pp-ipanel-title .k').textContent, 'WEB-1');
    // a link that is only text is its subject
    b.api.close();
    const plain = makeList(b, [U('OPS', 'TK00005')], [{ textContent: 'Plain subject' }]);
    b.click(clickEvent(plain[0]));
    assert.strictEqual(title(), 'Plain subject');
});

test('Ctrl, Cmd, Shift, the middle button, another target: left to the browser', () => {
    [{ ctrlKey: true }, { metaKey: true }, { shiftKey: true }, { altKey: true }, { button: 1 }, { defaultPrevented: true }].forEach((more) => {
        const b = makeBrowser();
        const links = makeList(b, [U('WEB', 'TK00001')]);
        const ev = clickEvent(links[0], more);
        const was = ev.defaultPrevented;
        b.click(ev);
        assert.ok(!b.api.isOpen() && ev.defaultPrevented === was, JSON.stringify(more));
    });
    const b = makeBrowser();
    const blank = makeList(b, [U('WEB', 'TK00001')], [{ target: '_blank' }]);
    b.click(clickEvent(blank[0]));
    assert.ok(!b.api.isOpen(), 'target="_blank"');
    const off = makeList(b, [U('WEB', 'TK00001')]);
    const closest = off[0].closest;
    off[0].closest = (sel) => (sel === '[data-pp-panel="off"]' ? {} : closest(sel));
    b.click(clickEvent(off[0]));
    assert.ok(!b.api.isOpen(), 'a part of the page that keeps its links');
});

test('next and previous follow the list; the address is replaced, so Back closes at once', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002'), U('OPS', 'TK00003')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const first = s.frame;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'First' });
    assert.strictEqual(s.el.querySelector('.pp-ipanel-title .k').textContent, 'WEB-1', 'the issue names itself in the head');
    assert.ok(s.el.querySelector('[data-act="prev"]').disabled && !s.el.querySelector('[data-act="next"]').disabled);
    // the next issue is of the project in the frame: its page shows it, no new page
    s.el.fire('click', { target: { closest: (sel) => (sel === '[data-act]' ? { getAttribute: () => 'next' } : null) }, preventDefault() {} });
    assert.strictEqual(s.index, 1);
    assert.strictEqual(s.frame, first, 'the same frame');
    assert.deepStrictEqual(w.replaced, [LU('WEB', 'TK00002')], 'its address is replaced (nothing added to the history)');
    assert.strictEqual(b.loc.hash, '#issue-TK00002');
    // the first issue drawn once more (a refresh) while the second is on its way: not a step back
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'First' });
    assert.strictEqual(s.index, 1);
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00002'), key: 'WEB-2', subject: 'Second' });
    assert.strictEqual(s.el.querySelector('.pp-ipanel-title .k').textContent, 'WEB-2');
    // the one after is of another project: a new frame with that project's page
    b.key({ key: ']', target: {}, preventDefault() {} });
    assert.strictEqual(s.index, 2);
    assert.strictEqual(s.frame, first, 'the same frame for another project too');
    assert.deepStrictEqual(w.replaced, [LU('WEB', 'TK00002'), LU('OPS', 'TK00003')]);
    assert.ok(s.el.querySelector('[data-act="next"]').disabled, 'the last of the list');
    b.key({ key: ']', target: {}, preventDefault() {} });
    assert.strictEqual(s.index, 2, 'no step past the end');
    b.key({ key: '[', target: { tagName: 'INPUT' }, preventDefault() {} });
    assert.strictEqual(s.index, 2, 'a key typed into a field is the field\'s');
    assert.strictEqual(b.history.length, 2, 'still one entry: next and previous replace it');
    b.history.back();
    assert.ok(!b.api.isOpen(), 'Back closes the panel');
    assert.strictEqual(b.loc.hash, '');
    assert.strictEqual(b.events[b.events.length - 1].type, 'close');
    assert.strictEqual(b.events[b.events.length - 1].how, 'keep');
});

test('Esc, the button and a click outside close it: the entry is left by going back, the focus returns', () => {
    [(b, s) => b.key({ key: 'Escape', preventDefault() {} }),
        (b, s) => s.el.fire('click', { target: { closest: (sel) => (sel === '[data-act]' ? { getAttribute: () => 'close' } : null) }, preventDefault() {} }),
        (b, s) => s.el.fire('click', { target: { closest: (sel) => (sel === '.pp-ipanel-back' ? {} : null) }, preventDefault() {} }),
    ].forEach((how, n) => {
        const b = makeBrowser({ url: BASE + '#recent' });
        const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
        b.click(clickEvent(links[1]));
        how(b, b.api._state);
        assert.ok(!b.api.isOpen(), 'way ' + n);
        assert.strictEqual(b.loc.hash, '#recent', 'the address is the one before');
        assert.strictEqual(b.doc.activeElement, links[1], 'the focus is back on the clicked row');
        assert.ok(b.api._state.el.hidden);
    });
});

test('the page in the frame: shown (an unread row can go), not found, Esc and [ ] from inside', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame({}, 'shown', { url: U('WEB', 'TK00002') });
    assert.strictEqual(s.index, 0, 'only the panel\'s own frame is listened to');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'First', id: 5 });
    const shown = b.events[b.events.length - 1];
    assert.deepStrictEqual([shown.type, shown.page, shown.ref, shown.id], ['shown', ORIGIN + BASE + '/WEB', 'TK00001', 5]);
    // a link inside the issue led to an issue that is not in the list: it joins after this one
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00009'), key: 'WEB-9', subject: 'Linked' });
    assert.deepStrictEqual(Array.from(s.items, (i) => i.ref), ['TK00001', 'TK00009', 'TK00002']);
    assert.strictEqual(b.loc.hash, '#issue-TK00009');
    b.api.fromFrame(w, 'next');
    assert.strictEqual(s.index, 2);
    b.api.fromFrame(w, 'prev');
    assert.strictEqual(s.index, 1);
    // an older form of the address (the number): the page answers with the key, and it is the same row
    b.api.fromFrame(w, 'next');
    assert.strictEqual(s.items[s.index].ref, 'TK00002');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'WEB-2'), key: 'WEB-2', subject: 'Second' });
    assert.deepStrictEqual(Array.from(s.items, (i) => i.ref), ['TK00001', 'TK00009', 'WEB-2'], 'no row is added for it');
    assert.strictEqual(b.loc.hash, '#issue-WEB-2');
    b.api.fromFrame(w, 'prev');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00009') });
    b.api.fromFrame(w, 'missing');
    assert.strictEqual(s.el.querySelector('.pp-ipanel-msg').textContent, 'not found');
    assert.ok(!s.el.querySelector('.pp-ipanel-msg').hidden);
    b.api.fromFrame(w, 'close');
    assert.ok(!b.api.isOpen(), 'Esc inside the issue');
});

test('a list hands over its own order; a page can keep a link, or answer for it', () => {
    const b = makeBrowser();
    assert.strictEqual(b.api.open({ items: [] }), false, 'nothing to open');
    assert.strictEqual(b.api.open({ items: [{ url: ORIGIN + '/admin/data/x/1' }] }), false, 'not an issue');
    const focus = b.el('a');
    assert.strictEqual(b.api.open({ items: [{ url: U('WEB', 'A-1'), key: 'A-1', subject: 'one' }, { url: U('OPS', 'B-2'), key: 'B-2', subject: 'two' }], index: 1, from: () => focus }), true);
    assert.strictEqual(b.api.current().key, 'B-2');
    b.api.close();
    assert.strictEqual(b.doc.activeElement, focus, 'the focus goes where the list says, found when the panel closes');

    const c = makeBrowser();
    const links = makeList(c, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    let answer = false;
    c.api.addResolver(() => answer);
    const kept = clickEvent(links[0]);
    c.click(kept);
    assert.ok(!c.api.isOpen() && !kept.defaultPrevented, 'the page keeps this link');
    answer = { items: [{ url: U('WEB', 'TK00005') }, { url: U('WEB', 'TK00001') }, { url: U('WEB', 'TK00007') }], index: 1 };
    c.click(clickEvent(links[0]));
    assert.deepStrictEqual(Array.from(c.api._state.items, (i) => i.ref), ['TK00005', 'TK00001', 'TK00007'], 'the page\'s own order');
    c.api.close();
    answer = 'gone';
    c.click(clickEvent(links[0]));
    assert.strictEqual(c.api._state.items.length, 2, 'a page that is gone no longer answers: the links around');
});

test('a link the server leads on to an issue (a notice): the frame says which issue it is', () => {
    const b = makeBrowser({ url: BASE + '/WEB#issues', portal: true });
    const url = ORIGIN + '/admin/notify_navbar/rowdetail/31';
    const list = { querySelectorAll: () => [a] };
    const a = b.el('a');
    a.href = url;
    a.target = '';
    a.setAttribute('data-pp-issue-follow', '1');
    a.querySelector = () => null;
    a.closest = (sel) => (sel === 'a[href]' ? a : (sel.indexOf('.pp-ntc-list') >= 0 ? list : null));
    const plainLink = b.el('a');
    plainLink.href = ORIGIN + '/admin/notify_navbar/32';
    plainLink.target = '';
    plainLink.closest = (sel) => (sel === 'a[href]' ? plainLink : null);
    b.click(clickEvent(plainLink));
    assert.ok(!b.api.isOpen(), 'a notice of no issue is followed as before');
    b.click(clickEvent(a));
    const s = b.api._state;
    assert.ok(b.api.isOpen());
    assert.strictEqual(s.frame.src, url);
    assert.strictEqual(b.loc.hash, '#issues', 'the address waits for the issue');
    const w = frameWin(b, ORIGIN + BASE + '/OPS');
    b.api.fromFrame(w, 'shown', { url: U('OPS', 'TK00040'), key: 'OPS-40', subject: 'From a notice' });
    assert.strictEqual(s.items.length, 1);
    assert.strictEqual(s.items[0].url, U('OPS', 'TK00040'));
    assert.strictEqual(b.loc.hash, '#issue-TK00040');
    b.api.close();
    assert.strictEqual(b.loc.hash, '#issues');
});

test('inside the panel\'s frame nothing opens a panel', () => {
    const b = makeBrowser({ frameElement: { hasAttribute: (k) => k === 'data-pp-issue-frame' } });
    assert.strictEqual(b.api.framed, true);
    assert.strictEqual(b.api.open({ items: [{ url: U('WEB', 'TK00001') }] }), false);
    const links = makeList(b, [U('WEB', 'TK00001')]);
    const ev = clickEvent(links[0]);
    b.click(ev);
    assert.ok(!ev.defaultPrevented);
});

test('"open in its own page" on the project\'s page: the address stays, the page reads it again', () => {
    const b = makeBrowser({ url: BASE + '/WEB#issues?st=open', portal: true });
    let hashchange = 0;
    b.win.addEventListener('hashchange', () => { hashchange++; });
    const links = makeList(b, [U('WEB', 'TK00001')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const own = { href: U('WEB', 'TK00001') };
    s.el.fire('click', { target: { closest: (sel) => (sel === '.pp-ipanel-own' ? own : null) }, preventDefault() {} });
    assert.ok(!b.api.isOpen());
    assert.strictEqual(b.loc.hash, '#issue-TK00001');
    assert.strictEqual(hashchange, 1, 'the page is told to read its address');
    assert.strictEqual(b.events[b.events.length - 1].how, 'stay');
    assert.deepStrictEqual(b.loc.assigned, []);
    // from another page of the portal the window goes to the issue
    const d = makeBrowser();
    const more = makeList(d, [U('WEB', 'TK00001')]);
    d.click(clickEvent(more[0]));
    d.api._state.el.fire('click', { target: { closest: (sel) => (sel === '.pp-ipanel-own' ? own : null) }, preventDefault() {} });
    assert.deepStrictEqual(d.loc.assigned, [U('WEB', 'TK00001')]);
});

/* ------------------------------------------------ the project page ----- */
const panel = src('panel.js');

test('a change of the hash: in the frame the address is replaced, on the page it is set', () => {
    const run = (frame) => new Function('var replaced = []; var set = []; var PP_FRAME = ' + frame + ';' +
        'var location = { replace: function (u) { replaced.push(u); }, set hash(v) { set.push(v); } };' +
        functionSource(panel, 'ppHashGo') + '; ppHashGo("issue-A-1"); ppHashGo("#issues"); return { replaced: replaced, set: set };')();
    assert.deepStrictEqual(run(true), { replaced: ['#issue-A-1', '#issues'], set: [] });
    assert.deepStrictEqual(run(false), { replaced: [], set: ['issue-A-1', '#issues'] });
    // no screen of the project writes location.hash on its own any more
    fs.readdirSync(path.join(JS, 'src')).filter((f) => f !== 'panel.js').forEach((f) => {
        assert.ok(!/\blocation\.hash\s*=[^=]/.test(src(f)), f + ' sets location.hash itself');
    });
});

test('the issue list hands the panel its whole order (filtered, sorted, the tree\'s when it is on)', () => {
    const f = new Function('opened', `
        var PP_FRAME = false; var TREE_ON = false;
        var rows = [{ id: 3, key: 'WEB-3', ik: 'TK00003', subject: 'c' }, { id: 1, key: 'WEB-1', ik: 'TK00001', subject: 'a' }, { id: 2, key: 'WEB-2', ik: '', subject: 'b' }];
        var window = { PmIssuePanel: { open: function (o) { opened.push(o); return true; } } };
        function filteredIssues() { return rows.slice(); }
        function treeRows(list) { return list.slice().reverse().map(function (i) { return { i: i }; }); }
        function issueById(id) { return rows.filter(function (r) { return String(r.id) === String(id); })[0] || null; }
        function pageUrl() { return '${ORIGIN + BASE}/WEB'; }
        function keyRef(i) { return i.ik || i.key; }
        function resolveIssueRef() { return null; }
        function ppPanelHook() {}
        var ST = {};
        function own(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }
        function stSame(k) { return String(k); }
        function user() { return { n: '?' }; }
        var document = { querySelector: function () { return null; } };
        ${['ppPanelApi', 'ppPanelItem', 'ppPanelListOrder', 'ppPanelOpen', 'ppPanelListRow', 'ppPanelOpenFromList'].map((n) => functionSource(panel, n)).join('\n')}
        return { open: ppPanelOpenFromList, tree: function (on) { TREE_ON = on; }, none: function () { window.PmIssuePanel = null; }, framed: function () { window.PmIssuePanel = { framed: true, open: function () { return true; } }; } };`);
    const opened = [];
    const api = f(opened);
    assert.strictEqual(api.open(1), true);
    assert.deepStrictEqual(opened[0].items.map((i) => i.url), [U('WEB', 'TK00003'), U('WEB', 'TK00001'), U('WEB', 'WEB-2')]);
    assert.deepStrictEqual([opened[0].index, opened[0].items[1].key, opened[0].items[1].subject], [1, 'WEB-1', 'a']);
    api.tree(true);
    api.open(3);
    assert.deepStrictEqual(opened[1].items.map((i) => i.key), ['WEB-2', 'WEB-1', 'WEB-3'], 'the order of the tree');
    assert.strictEqual(opened[1].index, 2);
    assert.strictEqual(api.open(99), false, 'an issue the page does not have');
    api.framed();
    assert.strictEqual(api.open(1), false, 'the page in the frame opens no panel');
    api.none();
    assert.strictEqual(api.open(1), false, 'no panel on the page: the caller opens the issue\'s own screen');
});

test('the board and the chart: the order of their cards', () => {
    const f = new Function(`
        var D = { urls: { data_base: '${ORIGIN}/admin/data' }, issue_table: 'pm_issue' };
        function issueById(id) { return Number(id) < 90 ? { id: id } : null; }
        ${functionSource(panel, 'ppPanelDomOrder')}
        return ppPanelDomOrder;`)();
    const node = (o) => Object.assign({ offsetParent: {}, tagName: 'DIV', getAttribute: (k) => (o.attrs || {})[k] || null }, o);
    const host = { querySelectorAll: () => [
        node({ attrs: { 'data-id': '7' } }), node({ attrs: { 'data-id': '4' } }), node({ attrs: { 'data-id': '7' } }),
        node({ attrs: { 'data-id': '5' }, offsetParent: null }),
        node({ tagName: 'A', href: ORIGIN + '/admin/data/pm_issue/9' }), node({ tagName: 'A', href: ORIGIN + '/admin/data/pm_issue/9/edit' }),
        node({ tagName: 'A', href: ORIGIN + '/admin/data/other/3' }), node({ attrs: { 'data-id': '95' } }),
    ] };
    assert.deepStrictEqual(f(host), ['7', '4', '9'], 'once each, the ones on the screen, the issues of this project');
    assert.deepStrictEqual(f(null), []);
});

test('under the panel the page keeps its screen: the address names the issue, the hash read is the one before', () => {
    const routing = src('routing.js');
    const parse = new Function('under', 'hash', 'var PP_UNDER = under; var location = { hash: hash };' + functionSource(routing, 'parseHash') + '; return parseHash();');
    assert.deepStrictEqual(parse(null, '#issue-TK00001'), { path: 'issue-TK00001', query: '' });
    assert.deepStrictEqual(parse('#issues?st=open', '#issue-TK00001'), { path: 'issues', query: 'st=open' });
    assert.deepStrictEqual(parse('', '#issue-TK00001'), { path: 'home', query: '' }, 'no hash before: the first screen');
    assert.ok(/d\.type === 'open'\) \{ PP_UNDER = /.test(panel) && /d\.type === 'close'\) \{\s*PP_UNDER = null;/.test(panel));
});

test('the places that hand a click to the panel, and what the frame tells the page above', () => {
    const events = src('events.js');
    const boot = src('boot.js');
    const save = src('form-save.js');
    const routing = src('routing.js');
    const detail = src('issue-detail.js');
    assert.ok(/var held = ev\.ctrlKey \|\| ev\.metaKey \|\| ev\.shiftKey \|\| ev\.altKey;/.test(events), 'a row with a key held: as before');
    assert.ok(/if \(held \|\| !ppPanelOpenFromList\(rowId\)\) \{ ppHashGo\(hash\); \}/.test(events), 'a row of the list');
    assert.ok(/if \(!ppPanelOpenFromList\(rows\[at\]\.getAttribute\('data-issue'\)\)\)/.test(boot), 'o on the marked row');
    assert.ok(/if \(ppPanelOpenFromScreen\(scr, id\)\) \{ return; \}\s*goEditOver\(scr, id\);/.test(save), 'a card of the board');
    assert.ok(/if \(ppPanelOpenFromScreen\('gantt', id\)\) \{ return; \}\s*goEditOver\('gantt', id\);/.test(save), 'a bar of the chart');
    assert.ok(/if \(id === null && ppPanelTell\('missing'\)\)/.test(routing), 'an issue the project does not have');
    assert.ok(/if \(PP_FRAME && !\/\^issue-\/\.test\(path\) && path !== 'new'\) \{ ppPanelTell\('leave'\); \}/.test(routing), 'a move away from the issue');
    assert.ok(/ppPanelTell\('shown', \{ id: i\.id, key: i\.key, subject: i\.subject, url: pageUrl\(\) \+ '#issue-' \+ keyRef\(i\) \}\)/.test(detail), 'the issue on the screen');
    assert.ok(/PP_FRAME && \(k === '\[' \|\| k === '\]'\)/.test(boot), '[ and ] in the frame are the panel\'s');
    assert.ok(!/prefetchDetails|nedPrewarm|warmAllowed/.test(boot), 'nothing is warmed up, in the frame or on the page');
    assert.ok(/if \(PP_FRAME\) \{ return; \}/.test(functionSource(src('list.js'), 'lastTabSave')), 'the frame is not a visit to the tabs');
    // the panel's script may be read after this one (pjax): the page offers its order again later
    assert.ok(/ppPanelHook\(\);\s*ppAfterPaint\(ppPanelHook\);\s*ppAfterSettle\(ppPanelHook\);/.test(panel));
    // read in the frame: the row of the page under it is no longer unread
    assert.ok(/d\.type === 'shown' && mine/.test(panel) && /row\.unread = false;\s*paintUnread\(id\);/.test(panel));
    // the frame's Esc asks first whether the issue's screen has something of its own to close
    const busy = new Function('target', 'open', `
        var NED = { el: { hidden: true } }; var FM = { el: null };
        function ppDockIsOpen() { return open === 'dock'; }
        var document = { activeElement: null, querySelectorAll: function () { return open === 'menu' ? [{ offsetParent: {} }] : []; } };
        ${functionSource(panel, 'ppPanelFrameBusy')}
        return ppPanelFrameBusy(target);`);
    assert.strictEqual(busy({ tagName: 'DIV' }, ''), false);
    assert.strictEqual(busy({ tagName: 'TEXTAREA' }, ''), true, 'a field has the cursor');
    assert.strictEqual(busy({ tagName: 'DIV' }, 'dock'), true, 'the comment box is open');
    assert.strictEqual(busy({ tagName: 'DIV' }, 'menu'), true, 'a menu is open');
});

test('a status on its way shows it; the help chat of the site is not over the comment box in the panel', () => {
    const detail = src('issue-detail.js');
    const busy = functionSource(detail, 'cmtSetBusy');
    assert.ok(/if \(on\) \{ b\.setAttribute\('aria-busy', 'true'\); \} else \{ b\.removeAttribute\('aria-busy'\); \}/.test(busy));
    assert.ok(detail.indexOf("(cmtBusy ? ' disabled aria-busy=\"true\"' : '')") > 0, 'a button drawn again while busy is still busy');
    const style = read(path.join(PM, 'resources', 'views', 'style.blade.php'));
    assert.ok(style.indexOf('.pmportal .pp-next-status[aria-busy="true"]::before') > 0 && style.indexOf('@keyframes pp-turn') > 0);
    assert.ok(PANEL.indexOf("html.pp-in-panel .chat-icon,html.pp-in-panel .chat-window{display:none !important;}") > 0);
});

test('a back button at the left end of the head: the same as the x and Esc', () => {
    const head = PANEL.slice(PANEL.indexOf('<div class="pp-ipanel-head">'), PANEL.indexOf('<div class="pp-ipanel-body">'));
    const back = head.indexOf('class="pp-ipanel-return" data-act="close"');
    assert.ok(back > 0 && back < head.indexOf('data-act="prev"') && head.indexOf('pp-ipanel-x" data-act="close"') > back, 'before the arrows; the x stays at the right');
    assert.ok(/\['\.pp-ipanel-return', t\.back\]/.test(PANEL), 'its words are its label and its tip');
    const css = read(path.join(PM, 'resources', 'css', 'topbar.css'));
    assert.ok(/\.pp-ipanel-return\{[^}]*min-width:40px;height:40px;/.test(css), 'large enough to hit');
    // filled in the colour of the main buttons, white on it; a hover and a focus that show
    const rule = css.slice(css.indexOf('.pp-ipanel-return{'), css.indexOf('.pp-ipanel-btn:hover'));
    assert.ok(rule.indexOf('background:var(--bl-accent-fill,var(--bl-accent,var(--exm-ui-accent,#2563eb)));color:#fff;') > 0);
    assert.ok(rule.indexOf('.pp-ipanel-return:hover{background:') > 0 && rule.indexOf('.pp-ipanel-return:focus-visible{outline:3px solid') > 0);
    assert.ok(css.indexOf('body.exm-dark .pp-ipanel-return') < 0, 'the same in a dark theme');
    // it closes the panel the way the x does: back over the history entry, the focus on the row
    const b = makeBrowser({ url: BASE + '#recent' });
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    s.el.fire('click', { target: { closest: (sel) => (sel === '[data-act]' ? { getAttribute: () => 'close' } : null) }, preventDefault() {} });
    assert.ok(!b.api.isOpen());
    assert.strictEqual(b.loc.hash, '#recent');
    assert.strictEqual(b.doc.activeElement, links[0]);
    assert.strictEqual(b.history.length, 2);
});

test('each person chooses: an issue opens in the panel (the default) or on its own page as before', async () => {
    // the choice comes with the page (kept with the user's settings on the server)
    const off = makeBrowser({ mode: 'page' });
    assert.strictEqual(off.api.mode(), 'page');
    const links = makeList(off, [U('WEB', 'TK00001')]);
    const ev = clickEvent(links[0]);
    off.click(ev);
    assert.ok(!off.api.isOpen() && !ev.defaultPrevented, 'the link is followed to its own page');
    assert.strictEqual(off.api.open({ items: [{ url: U('WEB', 'TK00001') }] }), false, 'a list that asks is told no: it goes the old way (the board: its editor)');
    // switched on again from the bar's settings menu: saved, and it holds at once
    const item = { closest: (sel) => (sel === '.pp-issue-open' ? item : null) };
    const sw = clickEvent(item);
    off.click(sw);
    assert.ok(sw.defaultPrevented);
    assert.strictEqual(off.api.mode(), 'panel');
    assert.deepStrictEqual(off.posted, [[ORIGIN + BASE + '/issue-open', { issue_open: 'panel' }]]);
    off.click(clickEvent(links[0]));
    assert.ok(off.api.isOpen());

    // the default; switched off in the panel's head: this panel stays, the next click is the page
    const b = makeBrowser();
    assert.strictEqual(b.api.mode(), 'panel');
    const more = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.click(clickEvent(more[0]));
    b.api.setMode('page');
    assert.ok(b.api.isOpen(), 'the open panel is not taken away');
    assert.deepStrictEqual(b.posted[0][1], { issue_open: 'page' });
    b.api.close();
    const next = clickEvent(more[1]);
    b.click(next);
    assert.ok(!b.api.isOpen() && !next.defaultPrevented);
    b.api.setMode('page');
    assert.strictEqual(b.posted.length, 1, 'nothing is sent when nothing changes');

    // not saved: the switch goes back
    const f = makeBrowser({ fetchFails: true });
    f.api.setMode('page');
    assert.strictEqual(f.api.mode(), 'page');
    await new Promise((r) => setImmediate(r));
    assert.strictEqual(f.api.mode(), 'panel');
});

test('the fields of the issue in the panel: the column beside the text when wide, an open box under the title when narrow', () => {
    const css = read(path.join(PM, 'resources', 'css', 'topbar.css'));
    assert.ok(css.indexOf('.pp-ipanel-box{position:absolute;top:0;right:0;bottom:0;width:min(1280px,calc(100vw - 72px));') > 0, 'wide enough for the page to put the column beside the text (from 1200px)');
    const style = read(path.join(PM, 'resources', 'views', 'style.blade.php'));
    const at = style.indexOf('html.pp-in-panel .pmportal .bl-detail > #pp-d-side{order:2;}');
    assert.ok(at > 0 && style.lastIndexOf('@media (max-width:1199px){', at) > 0, 'narrow: the box before the comments');
    assert.ok(style.indexOf('html.pp-in-panel .pmportal .bl-detail.pp-simple #pp-d-propbox{display:block !important;}') > 0, 'also when the issue screen is set to simple');
    assert.ok(style.indexOf('html.pp-in-panel .pmportal .bl-props .row[data-top]{display:flex;}') > 0, 'the status, assignees, due date and priority are its rows (changed in place)');
    assert.ok(src('issue-detail.js').indexOf("if (PP_FRAME && card.id === 'pp-d-propbox') { return; }") > 0, 'not folded at first');
    // the user's choice of how an issue opens: saved with the user's settings, a switch in the bar's menu
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    assert.ok(ctl.indexOf("public const ISSUE_OPEN_SETTING = 'pmportal.issue_open';") > 0 && ctl.indexOf("return $value === 'page' ? 'page' : 'panel';") > 0, 'the panel unless the user chose the page');
    assert.ok(ctl.indexOf("if (!in_array($choice, ['panel', 'page'], true)) {") > 0);
    const bar = read(path.join(PM, 'resources', 'views', '_topbar.blade.php'));
    assert.ok(bar.indexOf('class="pp-top-mi pp-issue-open"') > 0 && bar.indexOf("'mode_url' => strval($topbar['issue_open_url'] ?? '')") > 0);
    const config = JSON.parse(read(path.join(PM, 'config.json')));
    assert.ok(config.route.some((r) => r.method === 'post' && r.uri === 'issue-open' && r.function === 'postIssueOpen'));
});

test('the switch back to the panel is where it is seen: the own screen of the issue and the toolbar of the list', () => {
    const f = new Function('api', `
        var PP_FRAME = false; var window = { PmIssuePanel: api };
        function esc(s) { return String(s).replace(/</g, '&lt;'); }
        ${functionSource(panel, 'ppPanelApi')}
        ${functionSource(panel, 'ppPanelSwitch')}
        return ppPanelSwitch;`);
    const api = (mode) => ({ open() {}, mode: () => mode, words: () => ({ mode: 'Open in the panel', list: 'Open issues <in> the panel' }) });
    assert.strictEqual(f(api('page'))('issue'), '<label class="pp-open-switch"><input type="checkbox" class="pp-issue-open-check"> Open in the panel</label>');
    assert.ok(/class="pp-issue-open-check" checked> Open issues &lt;in> the panel/.test(f(api('panel'))('list')), 'ticked while the panel is on; the words as text');
    assert.strictEqual(f(null)('issue'), '', 'no panel on the page: no switch');
    assert.strictEqual(f({ open() {} })('issue'), '', 'an older copy of the script of the panel: no switch');
    assert.ok(src('issue-detail.js').indexOf("crumbs(i) + (PP_FRAME ? '' : ppPanelSwitch('issue')) + '</div>'") > 0, 'at the right of the trail, not inside the panel');
    assert.ok(read(path.join(PM, 'resources', 'views', 'index.blade.php')).indexOf('<span id="pp-open-switch"></span>') > 0, 'a place in the toolbar of the list');
    // a box of that class anywhere is the setting: ticking it saves, and every box follows
    const b = makeBrowser({ mode: 'page' });
    const box = { checked: false, classList: { contains: (c) => c === 'pp-issue-open-check' } };
    b.doc.querySelectorAll = (sel) => (sel === 'input.pp-issue-open-check' ? [box] : []);
    box.checked = true;
    b.change({ target: box });
    assert.strictEqual(b.api.mode(), 'panel');
    assert.deepStrictEqual(b.posted[0][1], { issue_open: 'panel' });
    b.api.setMode('page');
    assert.strictEqual(box.checked, false, 'the box follows a change made elsewhere');
    assert.deepStrictEqual(Object.keys(b.api.words()), ['mode', 'list']);
});

test('a save in the panel: the page under it reads its data again at once; a progress of 0 is a value', () => {
    // the frame tells it, the panel passes it on to the page
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001')]);
    b.click(clickEvent(links[0]));
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'changed', { page: ORIGIN + BASE + '/WEB' });
    const told = b.events[b.events.length - 1];
    assert.deepStrictEqual([told.type, told.page], ['changed', ORIGIN + BASE + '/WEB']);
    assert.ok(panel.indexOf("ppPanelTell('changed', { page: pageUrl()") > 0 && panel.indexOf("on('ajaxSuccess.pppanel'") > 0, 'after the server answered a save');
    assert.ok(panel.indexOf('window.fetch = function (input, init) {') > 0 && panel.indexOf('if (res && res.ok && window.ppPanelFrameSaved) { window.ppPanelFrameSaved(method, url); }') > 0, 'a save sent with fetch too (the fields changed in place)');
    assert.ok(panel.indexOf("type === 'GET' || type === 'HEAD' ||") > 0, 'a read is not a save');
    const at = panel.indexOf("if (d.type === 'changed') {");
    assert.ok(at > 0 && panel.indexOf('refreshData(true, function () { resolve(); });', at) > at && panel.indexOf('refreshData(true, function () { resolve(); });', at) < panel.indexOf("if (d.type === 'close') {", at), 'the data, not the question whether anything moved (in the background line)');
    assert.ok(panel.indexOf('if (PP_CHANGED_TIMER !== null) { return; }') > 0, 'not asked a second time while that is on its way');
    assert.ok(src('list.js').indexOf("if (String(next.stamp || '') !== LIVE.stamp) { ppPanelFrameMoved(); }") > 0, 'a save through the editor (the data read again) tells it too');
    // the progress
    const shown = functionSource(src('issue-detail.js'), 'propsShown');
    assert.ok(shown.indexOf("show = (i.pg !== null && i.pg !== undefined && i.pg !== '' && isFinite(Number(i.pg)))") > 0);
    const f = new Function(`function qeCol() { return true; } function qfField() { return 'pg'; }
        ${shown}
        return function (pg) { var out = propsShown([['pg', 'Progress', 'bar']], { pg: pg }, {}); return out.rows.length ? 'row' : 'unset'; };`)();
    assert.deepStrictEqual([f(0), f('0'), f(40), f(null), f(''), f(undefined)], ['row', 'row', 'row', 'unset', 'unset', 'unset']);
});

test('opened from the address (no entry of its own in the history): closing does not go back', () => {
    [(b) => b.key({ key: 'Escape', preventDefault() {} }),
        (b) => b.api._state.el.fire('click', { target: { closest: (sel) => (sel === '[data-act]' ? { getAttribute: () => 'close' } : null) }, preventDefault() {} }),
        (b) => b.api.close(),
    ].forEach((how) => {
        const b = makeBrowser({ url: BASE + '#issue-TK00001' });
        assert.strictEqual(b.api.open({ items: [{ url: U('WEB', 'TK00001') }], index: 0, replace: true }), true);
        assert.strictEqual(b.history.length, 1, 'no entry added: the address already names the issue');
        assert.strictEqual(b.api._state.pushed, false);
        let popped = 0;
        b.win.addEventListener('popstate', () => { popped++; });
        how(b);
        assert.ok(!b.api.isOpen());
        assert.strictEqual(popped, 0, 'no step back in the history (that would leave the page, or read it again)');
        assert.strictEqual(b.history.length, 1);
        assert.strictEqual(b.loc.hash, '', 'the hash is taken off in place');
        assert.strictEqual(b.loc.pathname, BASE);
        assert.deepStrictEqual(b.loc.assigned, []);
    });
    // next / previous after such an open still replace, and closing is still in place
    const c = makeBrowser({ url: BASE + '#issue-TK00001' });
    c.api.open({ items: [{ url: U('WEB', 'TK00001') }, { url: U('WEB', 'TK00002') }], index: 0, replace: true });
    c.key({ key: ']', target: {}, preventDefault() {} });
    assert.strictEqual(c.loc.hash, '#issue-TK00002');
    c.api.close();
    assert.ok(c.history.length === 1 && c.loc.hash === '');
});

test('the light page: one request for each issue shown; the next of the list read ahead; the next issue is swapped into the page in the frame', async () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('OPS', 'TK00002'), U('WEB', 'TK00003')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const first = s.frame;
    assert.strictEqual(first.src, LU('WEB', 'TK00001'));
    // the light page in the frame offers to swap the next issue in
    const went = [];
    let fail = false;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    w.ppLightGo = (url) => { went.push(url); return fail ? Promise.reject(new Error('x')) : Promise.resolve(); };
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'One' });
    b.runTimers();
    assert.strictEqual(b.doc.body.children.length, 1);
    assert.strictEqual(s.el.querySelector('.pp-ipanel-body').children.length, 1, 'one frame');
    // the next of the list, its inside alone, marked as read ahead (the server marks nothing as read)
    assert.deepStrictEqual(b.fetched, [ORIGIN + BASE + '/OPS?pp_issue=TK00002&pp_part=1&pp_pre=1']);
    // next (another project): asked of the page in the frame; the head and the turning mark at once
    b.key({ key: ']', target: {}, preventDefault() {} });
    assert.deepStrictEqual(went, [LU('OPS', 'TK00002')]);
    assert.deepStrictEqual(w.replaced, [], 'the page itself is not read again');
    assert.strictEqual(s.frame, first);
    assert.strictEqual(s.el.querySelector('.pp-ipanel-load').hidden, false);
    assert.ok(!first.classList.contains('on'), 'the issue before is not left standing');
    assert.strictEqual(s.el.querySelector('.pp-ipanel-title .s').textContent, 'Subject 2');
    w.location.pathname = BASE + '/OPS';
    b.api.fromFrame(w, 'shown', { url: U('OPS', 'TK00002'), key: 'OPS-2', subject: 'Two' });
    assert.ok(first.classList.contains('on') && s.el.querySelector('.pp-ipanel-load').hidden);
    // the swap fails: the light page itself is read into the frame
    fail = true;
    b.key({ key: ']', target: {}, preventDefault() {} });
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(w.replaced, [LU('WEB', 'TK00003')]);
    // closed and the same issue opened again: no request at all (the page looks for changes)
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00003'), key: 'WEB-3', subject: 'Three' });
    w.location.pathname = BASE + '/WEB';
    w.location.hash = '#issue-TK00003';
    let woke = 0;
    w.ppPanelFrameWake = () => { woke++; };
    b.api.close();
    went.length = 0;
    b.click(clickEvent(links[2]));
    assert.ok(woke === 1 && went.length === 0 && w.replaced.length === 1);
    assert.strictEqual(s.el.querySelector('.pp-ipanel-title .s').textContent, 'Three');
});

test('while the issue\'s page is on its way: its key and subject in the head, its status and assignees from the list in the body', () => {
    const b = makeBrowser();
    b.api.open({ items: [{ url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'One', st: '処理中', as: '山田, 鈴木' }, { url: U('WEB', 'TK00002'), key: 'WEB-2', subject: 'Two' }], index: 0 });
    const el = b.api._state.el;
    assert.strictEqual(el.querySelector('.pp-ipanel-title .k').textContent, 'WEB-1');
    assert.strictEqual(el.querySelector('.pp-ipanel-title .s').textContent, 'One');
    assert.strictEqual(el.querySelector('.pp-ipanel-pre').textContent, '処理中 \u30fb 山田, 鈴木');
    assert.strictEqual(el.querySelector('.pp-ipanel-pre').hidden, false);
    assert.strictEqual(el.querySelector('.pp-ipanel-load').hidden, false, 'on its way');
    b.key({ key: ']', target: {}, preventDefault() {} });
    assert.strictEqual(el.querySelector('.pp-ipanel-pre').hidden, true, 'nothing known of the next: nothing said');
    // the project page's list hands them (panel.js)
    const item = new Function('ST', 'D', 'pageUrl', 'keyRef', 'own', 'user', functionSource(src('core.js'), 'stSame') + functionSource(src('panel.js'), 'ppPanelItem') + 'return ppPanelItem;')(
        { s1: { k: 's1', l: '処理中' } }, {}, () => ORIGIN + BASE + '/WEB', (i) => i.key, (o, k) => (o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined),
        (u) => ({ 1: { n: '山田' }, 2: { n: '鈴木' } })[u] || { n: '?' });
    assert.deepStrictEqual(item({ key: 'TK00001', subject: 'One', st: 's1', as: [1, 2, 9] }),
        { url: ORIGIN + BASE + '/WEB#issue-TK00001', key: 'TK00001', subject: 'One', st: '処理中', as: '山田, 鈴木' });
});

test('read ahead: a pointer resting on an issue reads its light page\'s inside and makes the frame; the click takes both', async () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    const s = b.api._state;
    // passing over a link: nothing
    b.move({ type: 'mousemove', target: links[0] });
    b.out({ type: 'mouseout', target: links[0], relatedTarget: null });
    b.runOnce();
    assert.deepStrictEqual(b.fetched, []);
    assert.strictEqual(s.frame, null);
    // resting on it: the inside of its light page (pp_pre=1) and the frame, an empty light page
    b.move({ type: 'mousemove', target: links[0] });
    b.move({ type: 'mousemove', target: links[0] });
    b.runOnce();
    const part = ORIGIN + BASE + '/WEB?pp_issue=TK00001&pp_part=1';
    assert.deepStrictEqual(b.fetched, [part + '&pp_pre=1']);
    assert.ok(s.frame && s.frame.src === ORIGIN + BASE + '/WEB?pp_shell=1', 'the frame made ahead');
    assert.strictEqual(s.open, false, 'nothing is shown');
    // resting on it again: no second request
    b.out({ type: 'mouseout', target: links[0], relatedTarget: null });
    b.move({ type: 'mousemove', target: links[0] });
    b.runOnce();
    assert.strictEqual(b.fetched.length, 1);
    // the click: the frame made ahead takes the issue (ppLightGo), no new frame
    const first = s.frame;
    const went = [];
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    w.ppLightGo = (url) => { went.push(url); return Promise.resolve(); };
    b.click(clickEvent(links[0]));
    assert.strictEqual(s.frame, first);
    assert.deepStrictEqual(went, [LU('WEB', 'TK00001')]);
    // what the frame asks for that address: the copy read ahead, once
    const copy = b.api.takeLight(part);
    assert.ok(copy && typeof copy.then === 'function');
    assert.strictEqual(await copy, 'part ' + part + '&pp_pre=1');
    assert.strictEqual(b.api.takeLight(part), null, 'taken once');
    assert.strictEqual(b.api.takeLight(ORIGIN + BASE + '/WEB?pp_issue=TK00002&pp_part=1'), null, 'nothing for an issue not read ahead');
});

test('read ahead: a click while the empty light page is still loading waits for it (not the whole light page in its place)', async () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    const s = b.api._state;
    b.move({ type: 'mousemove', target: links[0] });
    b.runOnce();
    const first = s.frame;
    assert.ok(first && first.src === ORIGIN + BASE + '/WEB?pp_shell=1');
    // the frame's page is on its way: its script (ppLightGo) is not there yet
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    delete w.ppPanelFrameReady;
    b.click(clickEvent(links[0]));
    assert.strictEqual(s.open, true);
    assert.strictEqual(s.frame, first, 'the same frame');
    assert.deepStrictEqual(w.replaced, [], 'the empty light page is not replaced');
    // it is there: the issue goes into it, with the copy read ahead
    const went = [];
    w.ppLightGo = (url) => { went.push(url); return Promise.resolve(); };
    first.contentDocument = { documentElement: { classList: { add() {} }, hasAttribute: (k) => k === 'data-pp-shell' }, getElementById: () => null, head: null };
    first.fire('load');
    assert.deepStrictEqual(went, [LU('WEB', 'TK00001')]);
    assert.strictEqual(s.frame, first);
    assert.ok(b.api.takeLight(ORIGIN + BASE + '/WEB?pp_issue=TK00001&pp_part=1'), 'the copy read ahead is still there for it');
    // the empty light page did not come (a sign-in page): the issue's own light page in a new frame
    const c = makeBrowser();
    const other = makeList(c, [U('WEB', 'TK00003')]);
    c.move({ type: 'mousemove', target: other[0] });
    c.runOnce();
    const shell = c.api._state.frame;
    const cw = frameWin(c, ORIGIN + BASE + '/WEB');
    delete cw.ppPanelFrameReady;
    c.click(clickEvent(other[0]));
    shell.contentDocument = { documentElement: { classList: { add() {} }, hasAttribute: () => false }, getElementById: () => null, head: null, createElement: () => ({}) };
    shell.fire('load');
    assert.notStrictEqual(c.api._state.frame, shell);
    assert.strictEqual(c.api._state.frame.src, LU('WEB', 'TK00003'));
});

test('read ahead: the empty light page that does not come at all (a request that hangs): the issue\'s own light page in a new frame, and the late page draws nothing', () => {
    assert.ok(/var PP_SHELL_WAIT_MS = 15000;/.test(PANEL), 'the wait is 15 s: only a request that hangs, not a slow server');
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    const s = b.api._state;
    b.move({ type: 'mousemove', target: links[0] });
    b.runOnce();
    const shell = s.frame;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    delete w.ppPanelFrameReady;
    b.click(clickEvent(links[0]));
    assert.strictEqual(s.frame, shell, 'waits for it first');
    // the wait is over, nothing came: the old way
    b.runOnce();
    assert.notStrictEqual(s.frame, shell, 'a new frame');
    assert.strictEqual(s.frame.src, LU('WEB', 'TK00001'), 'the issue\'s own light page');
    assert.strictEqual(shell.parentNode, null, 'the empty light page is let go');
    const own = s.frame;
    // the empty light page comes after all: nothing is drawn from it
    const went = [];
    w.ppLightGo = (url) => { went.push(url); return Promise.resolve(); };
    shell.contentDocument = { documentElement: { classList: { add() {} }, hasAttribute: (k) => k === 'data-pp-shell' }, getElementById: () => null, head: null };
    shell.fire('load');
    assert.deepStrictEqual(went, [], 'the late page takes nothing');
    assert.strictEqual(s.frame, own, 'the issue\'s own light page stays');
    // in time: no new frame (the timer finds the page loaded)
    const c = makeBrowser();
    const other = makeList(c, [U('WEB', 'TK00003')]);
    c.move({ type: 'mousemove', target: other[0] });
    c.runOnce();
    const sh = c.api._state.frame;
    const cw = frameWin(c, ORIGIN + BASE + '/WEB');
    delete cw.ppPanelFrameReady;
    c.click(clickEvent(other[0]));
    const got = [];
    cw.ppLightGo = (url) => { got.push(url); return Promise.resolve(); };
    sh.contentDocument = { documentElement: { classList: { add() {} }, hasAttribute: (k) => k === 'data-pp-shell' }, getElementById: () => null, head: null };
    sh.fire('load');
    c.runOnce();
    assert.deepStrictEqual(got, [LU('WEB', 'TK00003')]);
    assert.strictEqual(c.api._state.frame, sh, 'the same frame after the wait would have ended');
});

test('a slow server (every answer about 3 s), four issues opened one after another: the frame made ahead is asked for once, no whole light page (?pp_issue= without pp_part) is ever asked for', async () => {
    const b = makeBrowser();
    // a clock: what waits runs when its time comes
    let now = 0;
    let seq = 0;
    let due = [];
    b.win.setTimeout = (fn, ms) => { const id = ++seq; due.push({ id, at: now + (Number(ms) || 0), fn }); return id; };
    b.win.clearTimeout = (id) => { due = due.filter((t) => t.id !== id); };
    const advance = async (ms) => {
        const end = now + ms;
        for (;;) {
            due.sort((x, y) => x.at - y.at);
            const t = due[0];
            if (!t || t.at > end) { break; }
            due.shift();
            now = t.at;
            t.fn();
            await Promise.resolve();
        }
        now = end;
        await Promise.resolve();
    };
    const frames = [];
    const make = b.doc.createElement;
    b.doc.createElement = (tag) => { const e = make(tag); if (String(tag).toLowerCase() === 'iframe') { frames.push(e); } return e; };
    const keys = ['TK00001', 'TK00002', 'TK00003', 'TK00004'];
    const links = makeList(b, keys.map((k) => U('WEB', k)));
    const s = b.api._state;
    // a pointer rests on the first issue: the frame made ahead and its inside read ahead
    b.move({ type: 'mousemove', target: links[0] });
    await advance(150);
    assert.strictEqual(frames.length, 1);
    const shell = frames[0];
    assert.strictEqual(shell.src, ORIGIN + BASE + '/WEB?pp_shell=1');
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    delete w.ppPanelFrameReady;
    // the click, while the empty light page takes its 3 s
    b.click(clickEvent(links[0]));
    await advance(2850);
    const went = [];
    w.ppLightGo = (url) => {
        went.push(url);
        const key = url.match(/pp_issue=([^&#]+)/)[1];
        return new Promise((resolve) => {
            b.win.setTimeout(() => { resolve(); b.api.fromFrame(w, 'shown', { url: U('WEB', key), key: key, subject: key }); }, 3000);
        });
    };
    shell.contentDocument = { documentElement: { classList: { add() {} }, hasAttribute: (k) => k === 'data-pp-shell' }, getElementById: () => null, head: null };
    shell.fire('load');
    await advance(3500);
    // the next three, each answered in 3 s
    for (let n = 1; n < keys.length; n++) {
        b.api.fromFrame(w, 'next');
        await advance(3500);
    }
    assert.strictEqual(s.open, true);
    assert.strictEqual(frames.length, 1, 'one frame for the whole page view');
    assert.strictEqual(s.frame, shell, 'the frame made ahead, used for every issue');
    assert.deepStrictEqual(went, keys.map((k) => LU('WEB', k)), 'each issue goes into it (its inside)');
    assert.deepStrictEqual(w.replaced, [], 'the frame\'s page is never replaced by a whole light page');
    assert.ok(frames.every((f) => !/[?&]pp_issue=/.test(f.src)), 'no frame reads a whole light page');
    assert.ok(b.fetched.length > 0 && b.fetched.every((u) => /[?&]pp_part=1/.test(u) && /[?&]pp_pre=1/.test(u)), 'read ahead: insides only (' + b.fetched.join(', ') + ')');
});

test('read ahead: the panel and its head are there with the click (no slide the body would come before)', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.move({ type: 'mousemove', target: links[0] });
    b.runOnce();
    const raf = [];
    b.win.requestAnimationFrame = (fn) => { raf.push(fn); };
    b.click(clickEvent(links[0]));
    const el = b.api._state.el;
    assert.ok(el.classList.contains('on') && el.classList.contains('pp-ipanel-now'), 'shown at once, without the slide');
    assert.strictEqual(el.querySelector('.pp-ipanel-title .s').textContent, 'Subject 1');
    raf.splice(0).forEach((fn) => fn());
    raf.splice(0).forEach((fn) => fn());
    assert.ok(el.classList.contains('on') && !el.classList.contains('pp-ipanel-now'), 'the slide again for the next opening');
    // not read ahead: the panel slides in on the next frame, as before
    const c = makeBrowser();
    const other = makeList(c, [U('WEB', 'TK00003')]);
    const raf2 = [];
    c.win.requestAnimationFrame = (fn) => { raf2.push(fn); };
    c.click(clickEvent(other[0]));
    const el2 = c.api._state.el;
    assert.ok(!el2.classList.contains('on') && !el2.classList.contains('pp-ipanel-now'));
    raf2.splice(0).forEach((fn) => fn());
    assert.ok(el2.classList.contains('on'));
});

// the frame made at rest: a page whose list shows these issues
function restingPage(opts, hrefs) {
    const b = makeBrowser(opts);
    const links = makeList(b, hrefs || [U('WEB', 'TK00001'), U('APP', 'TK00009')]);
    b.doc.querySelectorAll = (sel) => (sel === 'a[href*="#issue-"]' ? links : []);
    return { b, links, s: b.api._state };
}

test('the frame made at rest: once the page is loaded and the browser at rest, the empty light page of the first issue shown; nothing of an issue read; once; the first click takes it', () => {
    const { b, links, s } = restingPage();
    assert.strictEqual(s.frame, null, 'not while the page loads');
    b.runTimers();
    assert.ok(s.frame && s.frame.src === ORIGIN + BASE + '/WEB?pp_shell=1', 'the empty light page of the first issue\'s project');
    assert.deepStrictEqual(b.fetched, [], 'nothing of an issue read');
    assert.strictEqual(s.open, false, 'nothing shown');
    const first = s.frame;
    // the page at rest again, ten minutes on, the tab on the screen with its list: the same frame, no other
    b.runTimers();
    assert.strictEqual(s.frame, first, 'kept while the list is on the screen');
    // the first click, no pointer resting before it: the issue goes into the frame made at rest
    const went = [];
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    w.ppLightGo = (url) => { went.push(url); return Promise.resolve(); };
    b.click(clickEvent(links[0]));
    assert.strictEqual(s.open, true);
    assert.strictEqual(s.frame, first, 'no new frame');
    assert.deepStrictEqual(went, [LU('WEB', 'TK00001')]);
});

test('the frame made at rest: not with the panel off, not on a connection that saves data or is slow, not without an issue on the screen (looked for a few times)', () => {
    const off = restingPage({ mode: 'page' });
    off.b.runTimers();
    assert.strictEqual(off.s.frame, null, 'the panel off');
    const save = restingPage();
    save.b.win.navigator = { connection: { saveData: true } };
    save.b.runTimers();
    assert.strictEqual(save.s.frame, null, 'saving data');
    const slow = restingPage();
    slow.b.win.navigator = { connection: { effectiveType: 'slow-2g' } };
    slow.b.runTimers();
    assert.strictEqual(slow.s.frame, null, 'a slow connection');
    const none = restingPage({}, []);
    none.b.runTimers();
    none.b.runTimers();
    none.b.runTimers();
    assert.strictEqual(none.s.frame, null, 'no issue on the screen');
    // the list drawn late (the second look): made then
    const late = restingPage({}, []);
    const links = makeList(late.b, [U('WEB', 'TK00001')]);
    late.b.runOnce();
    late.b.runOnce();
    late.b.doc.querySelectorAll = (sel) => (sel === 'a[href*="#issue-"]' ? links : []);
    late.b.runTimers();
    assert.ok(late.s.frame && late.s.frame.src === ORIGIN + BASE + '/WEB?pp_shell=1', 'a list drawn after the first look');
});

test('the frame made at rest: a tab put aside waits for its return; let go after ten minutes only in a tab put aside, and made again when it is back', () => {
    const { b, s } = restingPage();
    b.doc.visibilityState = 'hidden';
    b.runTimers();
    assert.strictEqual(s.frame, null, 'a tab put aside: nothing made');
    b.doc.visibilityState = 'visible';
    b.docFire('visibilitychange', { type: 'visibilitychange' });
    b.runTimers();
    assert.ok(s.frame && s.frame.src === ORIGIN + BASE + '/WEB?pp_shell=1', 'made when the tab is back');
    // ten minutes on in a tab put aside: let go
    b.doc.visibilityState = 'hidden';
    b.runOnce();
    assert.strictEqual(s.frame, null, 'let go in a tab put aside');
    // back: made again at rest
    b.doc.visibilityState = 'visible';
    b.docFire('visibilitychange', { type: 'visibilitychange' });
    b.runTimers();
    assert.ok(s.frame && s.frame.src === ORIGIN + BASE + '/WEB?pp_shell=1', 'made again');
    // a page loaded through the admin's page loading: its own frame at rest
    const p = restingPage({ jquery: true });
    p.b.runTimers();
    const before = p.s.frame;
    p.b.pjax('pjax:send');
    assert.strictEqual(p.s.frame, null, 'let go with the page left');
    p.b.pjax('pjax:end');
    p.b.runTimers();
    assert.ok(p.s.frame && p.s.frame !== before, 'made again for the new page');
});

test('read ahead: one request at a time, the latest wish next; the focus on a link too; a save lets the copies go', async () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002'), U('WEB', 'TK00003')]);
    b.focus({ type: 'focusin', target: links[0] });
    b.runTimers();
    b.focus({ type: 'focusin', target: links[1] });
    b.runTimers();
    b.focus({ type: 'focusin', target: links[2] });
    b.runTimers();
    const P = (key) => ORIGIN + BASE + '/WEB?pp_issue=' + key + '&pp_part=1&pp_pre=1';
    assert.deepStrictEqual(b.fetched, [P('TK00001')], 'one at a time');
    await new Promise((r) => setImmediate(r));
    await new Promise((r) => setImmediate(r));
    assert.deepStrictEqual(b.fetched, [P('TK00001'), P('TK00003')], 'then the latest wish; the one in between is dropped');
    // a save in the panel: what was read ahead may be older than it
    b.click(clickEvent(links[0]));
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'changed', { page: ORIGIN + BASE + '/WEB' });
    assert.strictEqual(b.api.takeLight(ORIGIN + BASE + '/WEB?pp_issue=TK00003&pp_part=1'), null);
});

test('read ahead: nothing with the panel off, nothing for a link that leaves the panel out', () => {
    const b = makeBrowser({ mode: 'page' });
    const links = makeList(b, [U('WEB', 'TK00001')]);
    b.move({ type: 'mousemove', target: links[0] });
    b.runTimers();
    assert.deepStrictEqual(b.fetched, []);
    assert.strictEqual(b.api._state.frame, null);
    const c = makeBrowser();
    const off = makeList(c, [U('WEB', 'TK00001')], [{ closest: function (sel) { return sel === 'a[href]' ? this : (sel === '[data-pp-panel="off"]' ? {} : null); } }]);
    c.move({ type: 'mousemove', target: off[0] });
    c.runTimers();
    assert.deepStrictEqual(c.fetched, []);
});

test('a link inside the issue to one its light page does not hold: that issue is read as the next of the list', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'One' });
    b.api.fromFrame(w, 'open', { url: U('WEB', 'TK00077') });
    assert.deepStrictEqual(Array.from(s.items, (i) => i.ref), ['TK00001', 'TK00077', 'TK00002']);
    assert.strictEqual(s.index, 1);
    assert.strictEqual(b.loc.hash, '#issue-TK00077');
    assert.deepStrictEqual(w.replaced, [LU('WEB', 'TK00077')]);
    b.api.fromFrame(w, 'open', { url: ORIGIN + '/admin/data/x/1' });
    assert.strictEqual(s.items.length, 3, 'only an issue of the portal');
    b.api.fromFrame({}, 'open', { url: U('WEB', 'TK00099') });
    assert.strictEqual(s.items.length, 3, 'only the panel\'s own frame is listened to');
});

test('a link inside the issue to one of another project (its parent there): the panel stays and shows it', () => {
    const b = makeBrowser();
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002')]);
    b.click(clickEvent(links[0]));
    const s = b.api._state;
    const w = frameWin(b, ORIGIN + BASE + '/WEB');
    b.api.fromFrame(w, 'shown', { url: U('WEB', 'TK00001'), key: 'WEB-1', subject: 'One' });
    b.api.fromFrame(w, 'open', { url: U('OPS', 'TK00007') });
    assert.strictEqual(b.api.isOpen(), true);
    assert.deepStrictEqual(Array.from(s.items, (i) => i.page.split('/').pop() + ' ' + i.ref), ['WEB TK00001', 'OPS TK00007', 'WEB TK00002']);
    assert.deepStrictEqual(w.replaced, [LU('OPS', 'TK00007')], 'read from its own project');
    // which links of the frame are asked of the page above
    const other = new Function('pageUrl', functionSource(src('panel.js'), 'ppPanelOtherIssue') + 'return ppPanelOtherIssue;')(() => ORIGIN + BASE + '/WEB');
    assert.strictEqual(other(U('OPS', 'TK00007')), true);
    assert.strictEqual(other(U('OPS', 'TK00007') + '?c=12'), true);
    assert.strictEqual(other(U('WEB', 'TK00001')), false, 'this project: the hash, as before');
    assert.strictEqual(other(U('OPS', 'TK00007') + '?edit'), false, 'the editor is a page of its own');
    assert.strictEqual(other(ORIGIN + BASE + '/OPS#board'), false);
    assert.strictEqual(other('https://other.example.invalid' + BASE + '/OPS#issue-TK00007'), false);
    assert.strictEqual(other(ORIGIN + '/admin/data/x/1'), false);
    // the click itself, with unsaved work asked about first
    const panel = src('panel.js');
    const click = panel.slice(panel.indexOf('function onPpFrameLink('));
    const ask = click.indexOf('window.ppPanelFrameLeave() === false');
    assert.ok(ask > 0 && ask < click.indexOf("ppPanelTell('open', { url: a.href });"));
    // an issue that is not there: said in the panel, not a move to the list (which closes it)
    const get = functionSource(src('issue-detail.js'), 'fetchDetails');
    const gone = get.indexOf("if (ppPanelTell('missing')) { return; }");
    assert.ok(gone > 0 && gone < get.indexOf("ppHashGo('issues')"));
});

test('the light page on the server: one issue and the ones it names, a plain document, the same view and script', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    assert.ok(ctl.indexOf("$lightRef = $request->query('pp_issue');") > 0 && ctl.indexOf("return $this->lightIssuePage($project, trim(strval($lightRef)), $request->query('pp_part') === '1');") > 0, 'the project\'s own address, with pp_issue');
    const light = ctl.slice(ctl.indexOf('protected function lightIssue('), ctl.indexOf('protected function lightIssuePage('));
    assert.ok(light.indexOf("intval($issue->parent_id) !== intval($project->id)") > 0 && light.indexOf('$issue->enableAccess() !== true') > 0, 'an issue of this project the user may read');
    const page = ctl.slice(ctl.indexOf('protected function lightIssuePage('), ctl.indexOf('protected static function lightScripts('));
    assert.ok(page.indexOf("view(PortalDefinition::view('index'), [") > 0 && page.indexOf("'light' => true,") > 0, 'the project\'s own view');
    assert.ok(page.indexOf('$this->AdminContent(') < 0, 'not inside the admin\'s layout');
    assert.ok(page.indexOf("'X-PP-Light' => '1'") > 0 && page.indexOf('if ($part) {') > 0, 'the inside alone for a page already in the frame');
    const build = ctl.slice(ctl.indexOf('protected function buildPayload($project, ?int $light = null)'));
    assert.ok(build.indexOf('$issues = $this->lightIssues($project, $light);') > 0, 'not the project\'s issues');
    assert.ok(build.indexOf("($features['wiki'] && $light === null)") > 0 && build.indexOf("($features['file'] && $light === null)") > 0 && build.indexOf("($features['gantt'] && $light === null)") > 0, 'no wiki, files or chart data');
    assert.ok(build.indexOf("'light' => $light !== null ? ['id' => $light] : null,") > 0 && build.indexOf("'data_full' => PortalDefinition::url($project->id, 'data'),") > 0);
    const index = read(path.join(PM, 'resources', 'views', 'index.blade.php'));
    assert.ok(index.indexOf("@if($canManage && empty($light))") > 0 && index.indexOf("@if(!empty($light) && $light !== 'own')") > 0, 'without the bar and the settings pane');
    const view = read(path.join(PM, 'resources', 'views', 'light.blade.php'));
    assert.ok(view.indexOf('{!! Admin::css() !!}') > 0 && view.indexOf('<script src="{{ Admin::jQuery() }}"></script>') > 0 && view.indexOf('{!! Admin::js() !!}') < 0, 'the admin\'s styles and jQuery, not its scripts');
    assert.ok(view.indexOf('window.ppLightGo = function (url) {') > 0 && view.indexOf("ask.searchParams.set('pp_part', '1');") > 0 && view.indexOf("history.replaceState(null, '', to.pathname + to.search + hash);") > 0);
    // the copy the page above read ahead, once; the frame made ahead says it is empty until an issue comes
    assert.ok(view.indexOf("panel.takeLight(ask.href)") > 0 && view.indexOf('(ahead ? ahead.then(null, read) : read())') > 0, 'the copy read ahead, else the request');
    assert.ok(view.indexOf('data-pp-shell="1"') > 0 && view.indexOf("document.documentElement.removeAttribute('data-pp-shell');") > 0);
    assert.ok(ctl.indexOf("if ($request->query('pp_shell') === '1') {") > 0 && ctl.indexOf('protected function lightShellPage($project)') > 0, 'the empty light page');
    const lightPage = ctl.slice(ctl.indexOf('protected function lightIssuePage('), ctl.indexOf('protected function lightShellPage('));
    assert.ok(lightPage.indexOf("$ahead = $part && request()->query('pp_pre') === '1';") > 0 && lightPage.indexOf('if (isset($issue) && !$ahead) {') > 0, 'read ahead: nothing marked as read');
    // the script of the swap reads as JavaScript
    const js = view.slice(view.lastIndexOf('<script>') + 8, view.lastIndexOf('</script>'));
    new vm.Script(js, { filename: 'light.blade.php (script)' });
    // the page in the frame: an issue it does not hold is asked of the page above; none at all is "not found"
    const routing = src('routing.js');
    assert.ok(routing.indexOf("ppPanelTell(D.light.id ? 'open' : 'missing', { url: pageUrl() + '#issue-' + m[1] + (h.query ? '?' + h.query : '') });") > 0);
    assert.ok(routing.indexOf("if (D.light.id && lightOwn.toUpperCase() === String(m[1]).toUpperCase()) {") > 0, 'its own issue under a name only the server knows');
    assert.ok(src('typeahead.js').indexOf('ppLightFull();') > 0 && panel.indexOf('function ppLightFull() {') > 0, 'the list # offers reads the project\'s issues then, once');
    assert.ok(panel.indexOf('window.ppPanelFrameSaved = function (method, url) {') > 0 && panel.indexOf('window.ppPanelFrameSaved(method, url)') > 0, 'a save is still told after the script started again');
});

test('the issue\'s own page (the panel off): the page loading names the issue in a header, nothing in the address, nothing ahead', () => {
    const b = makeBrowser({ mode: 'page', jquery: true });
    const links = makeList(b, [U('WEB', 'TK00001'), U('WEB', 'TK00002'), ORIGIN + BASE + '/WEB#issues']);
    const sent = (url) => { const heads = {}; b.pjax('pjax:beforeSend', { setRequestHeader: (k, v) => { heads[k] = v; } }, { url: url }); return heads; };
    // nothing is said before a click
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB?_pjax=%23pjax-container'), {});
    const ev = clickEvent(links[0]);
    b.click(ev);
    assert.ok(!ev.defaultPrevented && !b.api.isOpen(), 'the link is followed as it is: its address is the real one');
    assert.strictEqual(b.api._state.frame, null, 'no frame, nothing read by the click itself');
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB?_pjax=%23pjax-container'), { 'X-PP-First': 'TK00001' });
    // once: the next page loading (Back, another link) says nothing
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB?_pjax=%23pjax-container'), {});
    // the page loading of another address is not this issue's
    b.click(clickEvent(links[1]));
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/OTHER'), {});
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB'), {}, 'and the note is gone with it');
    // a link that names no issue; Ctrl+click (a new tab: the whole page)
    b.click(clickEvent(links[2]));
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB'), {});
    b.click(clickEvent(links[0], { ctrlKey: true }));
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB'), {});
    // a key with letters of another script travels encoded
    const ja = makeList(b, [ORIGIN + BASE + '/WEB#issue-' + encodeURIComponent('課題-1')]);
    b.click(clickEvent(ja[0]));
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB'), { 'X-PP-First': encodeURIComponent('課題-1') });
    // a link the admin's page loading does not follow (the whole document is read)
    const whole = makeList(b, [U('WEB', 'TK00001')], [{ hasAttribute: (k) => k === 'data-nopjax' }]);
    b.click(clickEvent(whole[0]));
    assert.deepStrictEqual(sent(ORIGIN + BASE + '/WEB'), {});

    // on the project's own page an issue of that project is a change of the hash: no page is read
    const own = makeBrowser({ mode: 'page', jquery: true, portal: true, url: BASE + '/WEB#issues' });
    const mine = makeList(own, [U('WEB', 'TK00001'), U('APP', 'TK00009')]);
    const heads = (url) => { const h = {}; own.pjax('pjax:beforeSend', { setRequestHeader: (k, v) => { h[k] = v; } }, { url: url }); return h; };
    own.click(clickEvent(mine[0]));
    assert.deepStrictEqual(heads(ORIGIN + BASE + '/WEB'), {});
    // another project's issue from there is
    own.click(clickEvent(mine[1]));
    assert.deepStrictEqual(heads(ORIGIN + BASE + '/APP'), { 'X-PP-First': 'TK00009' });

    // the panel on: the click is the panel's, no header
    const on = makeBrowser({ jquery: true });
    const rows = makeList(on, [U('WEB', 'TK00001')]);
    on.click(clickEvent(rows[0]));
    assert.ok(on.api.isOpen());
    const none = {};
    on.pjax('pjax:beforeSend', { setRequestHeader: (k, v) => { none[k] = v; } }, { url: ORIGIN + BASE + '/WEB' });
    assert.deepStrictEqual(none, {});
});

test('the light page costs the same on a project of any size: nothing of it reads the project\'s issues, or the site\'s', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    // an issue by its key: through the index of the key's column (asked as value->column, MariaDB read every issue of the site)
    const byKey = ctl.slice(ctl.indexOf('protected function issueByKey(string $key)'), ctl.indexOf('// an alias, or a key the issue had before it was moved'));
    assert.ok(byKey.indexOf('$model->where($this->dashboardQueryKey($column), $key)->first()') > 0, 'by the indexed column');
    assert.ok(byKey.indexOf("where('value->'") < 0, 'not by the JSON path');
    // the children in other projects: only of the issues the light page holds
    const build = ctl.slice(ctl.indexOf('protected function buildPayload($project, ?int $light = null)'));
    // (read before the answer is put together, for the Server-Timing)
    assert.ok(build.indexOf("$xkids = (object) $this->crossProjectChildren($project, $light !== null ? $issue_ids : null);") > 0);
    assert.ok(build.indexOf("'xkids' => $xkids,") > 0);
    const kids = ctl.slice(ctl.indexOf('protected function crossProjectChildren($project, ?array $only = null): array'), ctl.indexOf('protected function crossChildrenOf('));
    assert.ok(kids.indexOf('$parentIds = $only !== null') > 0 && kids.indexOf('? collect($only)') > 0, 'the ids handed over: the project\'s are not read');
    assert.ok(kids.indexOf('$this->crossChildrenOf($project, $key, $chunk)') > 0);
    // by the index of the parent column, named; as before where it cannot be named
    const of = ctl.slice(ctl.indexOf('protected function crossChildrenOf('), ctl.indexOf('protected function crossProjectRelatives('));
    assert.ok(of.indexOf("call_user_func([$query->getQuery(), 'forceIndex'], 'index_' . $key);") > 0, 'the index is named');
    assert.ok(of.indexOf("strpos($key, 'value->') !== 0") > 0 && of.indexOf("method_exists($base, 'forceIndex')") > 0, 'only a column that has one, on a framework that can name it');
    assert.ok(of.indexOf('catch (\\Illuminate\\Database\\QueryException $e)') > 0 && of.indexOf('return $build(false)->get();') > of.indexOf('catch ('), 'refused: asked as before');
    assert.ok(of.indexOf("->where('parent_id', '<>', $project->id)") > 0 && of.indexOf('->whereIn($key, $parentIds)') > 0 && of.indexOf("->whereNull('deleted_at')") > 0);
    // the light page runs none of the page's timed work (reminders, schedules, digests)
    const light = ctl.slice(ctl.indexOf('protected function lightIssuePage('), ctl.indexOf('protected static function lightScripts('));
    assert.ok(light.indexOf('::tick()') < 0 && light.indexOf('ticksAfterResponse') < 0);
});

test('the timed work of the portal runs after the page is sent, not before it', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    const show = ctl.slice(ctl.indexOf('public function show(Request $request, Content $content, $id = null)'), ctl.indexOf('public function embed('));
    const index = ctl.slice(ctl.indexOf('public function index(Request $request, Content $content)'), ctl.indexOf('public function show(Request $request, Content $content, $id = null)'));
    assert.ok(show.indexOf('$this->ticksAfterResponse();') > 0 && show.indexOf('::tick()') < 0, 'the project page');
    assert.ok(index.indexOf('$this->ticksAfterResponse();') > 0 && index.indexOf('::tick()') < 0, 'the list of projects');
    const ticks = ctl.slice(ctl.indexOf('protected function ticksAfterResponse(): void'), ctl.indexOf('public function index(Request $request, Content $content)'));
    assert.ok(ticks.indexOf('app()->terminating(function () {') > 0, 'the framework runs it once the answer has gone');
    ['PortalRecurrence::tick();', 'PortalSchedule::tick();', 'PortalReminder::tick();', 'PortalDigest::tick();'].forEach((t) => {
        assert.ok(ticks.indexOf(t) > ticks.indexOf('app()->terminating('), t);
    });
});

test('the issue\'s own page reached from another page: the light page\'s content under the bar, one request, the whole page only for another screen', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    const show = ctl.slice(ctl.indexOf('public function show(Request $request, Content $content, $id = null)'), ctl.indexOf('public function embed('));
    assert.ok(show.indexOf('$own = $this->ownIssue($request, $project);') > 0 && show.indexOf('return $this->ownLightPage($content, $project, $own);') > 0);
    assert.ok(show.indexOf('$this->ownLightPage(') < show.indexOf('$this->ticksAfterResponse();'), 'before anything of the whole page');
    assert.ok(show.indexOf('list($payload, $payloadJson, $payloadEtag) = $this->wholePayload($project);') > 0, 'the whole page reads the whole project');
    const own = ctl.slice(ctl.indexOf('protected function ownIssue('), ctl.indexOf('protected function ownLightPage('));
    assert.ok(own.indexOf("$request->header('X-PP-First')") > 0 && own.indexOf('!$request->pjax()') > 0, 'only for a page loading of the admin that names an issue');
    assert.ok(own.indexOf('$this->lightIssue($project, trim(rawurldecode($ref)))') > 0, 'the same check as the light page: an issue of this project the user may read');
    assert.ok(own.indexOf('first_issue_min') < 0 && ctl.indexOf('FIRST_MIN') < 0, 'for a project of any size');
    const page = ctl.slice(ctl.indexOf('protected function ownLightPage('), ctl.indexOf('protected function lightIssuePage('));
    assert.ok(page.indexOf('$payload = $this->buildPayload($project, $issueId);') > 0, 'the light page\'s data: the issue and what it names');
    assert.ok(page.indexOf("'light' => 'own',") > 0 && page.indexOf("'topbar' => $topbar,") > 0 && page.indexOf('return $this->AdminContent($content)->body($html);') > 0, 'under the portal\'s bar, in the admin\'s layout');
    assert.ok(page.indexOf('::tick()') < 0 && page.indexOf('ticksAfterResponse') < 0, 'none of the timed work');
    const index = read(path.join(PM, 'resources', 'views', 'index.blade.php'));
    assert.ok(index.indexOf("@if(!empty($light) && $light !== 'own')") > 0 && index.indexOf("@if($canManage && empty($light))") > 0, 'the bar, not the settings pane');
    const build = ctl.slice(ctl.indexOf('protected function buildPayload($project, ?int $light = null)'));
    assert.ok(build.indexOf("'data' => PortalDefinition::url($project->id, 'data') . ($light !== null ? '?pp_issue=' . $light : ''),") > 0, 'read again as it was read: light');

    // the page: nothing of the project is read while the reader stays on the issue
    const panel = read(path.join(PM, 'resources', 'js', 'src', 'panel.js'));
    assert.ok(panel.indexOf('function ppFirstFull') < 0 && read(path.join(PM, 'resources', 'js', 'src', 'boot.js')).indexOf('ppFirstFull') < 0, 'no data of the project behind the issue');
    const whole = panel.slice(panel.indexOf('function ppLightWhole() {'), panel.indexOf('function ppPanelFrameIdle() {'));
    assert.ok(whole.indexOf("$.pjax({ url: url, container: '#pjax-container', replace: true });") > 0 && whole.indexOf('if (PP_WHOLE) { return; }') > 0, 'the whole page once, through the admin\'s page loading');
    assert.ok(whole.indexOf('location.reload();') > 0 && whole.indexOf('location.replace(url);') > 0, 'or the document');
    const routing = read(path.join(PM, 'resources', 'js', 'src', 'routing.js'));
    assert.ok(routing.indexOf("if (!PP_FRAME && D.light && !/^issue-/.test(path) && path !== 'new') { ppLightWhole(); return; }") > 0, 'another screen of the project');
    assert.ok(routing.indexOf('if (id === null && lightFirst && D.light.id) { id = String(D.light.id); }') > 0 && routing.indexOf('else if (id === null) { ppLightWhole(); return; }') > 0, 'its own issue under the name the server knew; an issue it does not hold');
    const detail = read(path.join(PM, 'resources', 'js', 'src', 'issue-detail.js'));
    assert.ok(detail.indexOf("if (D.light) { return ''; }") > detail.indexOf('function issueNav(current) {'), 'no place in a list the page does not have');
});

// A parent opened from its child's light page showed only the children that page held
test('a light page shows from its own data only the issues it holds whole: a parent (or a related issue) is read with all of its children', () => {
    const routing = src('routing.js');
    // P(1) has three children (10, 11, 12); 10 has a child (20); 30 is related to 10
    const P = { id: 1, parent: null };
    const kid = (id, parent) => ({ id: id, parent: parent });
    const holds = (D) => new Function('D', 'function issueById(id) { var f = null; (D.issues || []).forEach(function (i) { if (String(i.id) === String(id)) { f = i; } }); return f; }' +
        functionSource(routing, 'lightHolds') + '; return lightHolds;')(D);
    // the light page of the child 10, as lightIssues() makes it: 10, its parent, its child, its related one
    const ofChild = holds({ light: { id: 10 }, issues: [kid(10, 1), P, kid(20, 10), kid(30, null)] });
    assert.strictEqual(ofChild('10'), true, 'its own issue');
    assert.strictEqual(ofChild('20'), true, 'an issue under it: its children were read');
    assert.strictEqual(ofChild('1'), false, 'the parent: here by name, without its other children (11, 12)');
    assert.strictEqual(ofChild('30'), false, 'a related issue: here by name');
    // the light page of the parent: every child is under it
    const ofParent = holds({ light: { id: 1 }, issues: [P, kid(10, 1), kid(11, 1), kid(12, 1), kid(20, 10)] });
    ['1', '10', '11', '12', '20'].forEach((id) => assert.strictEqual(ofParent(id), true, id));
    // the last level the server read has no children with it: level 5 is not whole, level 4 is
    const deep = holds({ light: { id: 1 }, issues: [P, kid(2, 1), kid(3, 2), kid(4, 3), kid(5, 4), kid(6, 5)] });
    assert.strictEqual(deep('5'), true);
    assert.strictEqual(deep('6'), false);
    // as many issues as the server reads at most: some may be missing
    const many = [P];
    for (let n = 2; n <= 200; n++) { many.push(kid(n, 1)); }
    assert.strictEqual(holds({ light: { id: 1 }, issues: many })('2'), false);
    assert.strictEqual(holds({ light: { id: 1 }, issues: many })('1'), true);
    // not a light page, or one that has read the project's issues: every issue is whole
    assert.strictEqual(holds({ light: null, issues: [P] })('1'), true);
    assert.strictEqual(holds({ light: { id: 10, full: true }, issues: [kid(10, 1), P] })('1'), true);
    // the limits are the server's
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    const issues = ctl.slice(ctl.indexOf('protected function lightIssues('), ctl.indexOf('/** How the data of a page is written into the page'));
    assert.ok(ctl.indexOf('const LIGHT_MAX = 200;') > 0 && issues.indexOf('for ($n = 0; $n < 5 && !empty($front)') > 0, 'five levels, 200 issues');
    assert.ok(routing.indexOf('if ((D.issues || []).length >= 200) { return false; }') > 0 && routing.indexOf('level <= 4; level++') > 0);
    // route(): in the panel such an issue is asked of the page above (its own light page);
    // on the issue's own page it is read through the admin's page loading, named in X-PP-First
    const route = functionSource(routing, 'route');
    const part = route.indexOf('var lightPart = id !== null && !lightHolds(id);');
    assert.ok(part > route.indexOf('var id = resolveIssueRef(m[1]);') && route.indexOf('if (lightPart && PP_FRAME) { id = null; }') > part);
    assert.ok(route.indexOf('if (lightPart && PP_FRAME) { id = null; }') < route.indexOf("ppPanelTell(D.light.id ? 'open' : 'missing'"), 'the panel: as an issue the page does not hold');
    const ask = 'else if (lightPart && !lightFirst) { ppLightOther(m[1]); return; }';
    assert.ok(route.indexOf(ask) > route.indexOf('else if (id === null) { ppLightWhole(); return; }') && route.indexOf(ask) < route.indexOf("show('issue', id);"), 'the own page: before the issue is shown');
    // the own page's part of route(), run: what is asked for, on the first route and after
    const start = route.indexOf('if (!PP_FRAME && D.light) {', route.indexOf('var lightPart'));
    let end = start, depth = 0;
    for (let i = route.indexOf('{', start); i < route.length; i++) {
        if (route[i] === '{') { depth++; }
        if (route[i] === '}' && --depth === 0) { end = i + 1; break; }
    }
    const ownPart = (routed, id, lightPart) => new Function('PP_LIGHT_ROUTED', 'id', 'lightPart', 'var PP_FRAME = false, D = { light: { id: 10 } }, m = ["", "TK00001"], asked = [];' +
        'function ppLightWhole() { asked.push("whole"); } function ppLightOther(ref) { asked.push("other " + ref); }' +
        'var out = (function () { ' + route.slice(start, end) + ' return "show " + id; })(); return asked.concat(out === undefined ? [] : [out]);')(routed, id, lightPart);
    assert.deepStrictEqual(ownPart(true, '1', true), ['other TK00001'], 'an issue here by name, after the first route: read');
    assert.deepStrictEqual(ownPart(false, '1', true), ['show 1'], 'on the first route: never read again for the address the page was just read for');
    assert.deepStrictEqual(ownPart(true, '20', false), ['show 20'], 'an issue held whole: shown');
    assert.deepStrictEqual(ownPart(false, null, false), ['show 10'], 'its own issue under the name the server has for it');
    assert.deepStrictEqual(ownPart(true, null, false), ['whole']);
    // ppLightOther(): one request for the issue alone; the whole page where pjax is not there
    const calls = [];
    const other = (pjax, box) => {
        calls.length = 0;
        const jq = {};
        if (pjax) { jq.pjax = (o) => { calls.push(o); }; }
        new Function('$', 'document', 'location', 'pageUrl', 'ppLightWhole', 'var window = {}, PP_WHOLE = false;' + functionSource(src('panel.js'), 'ppLightOther') + '; ppLightOther("TK 1"); ppLightOther("TK 1");')(
            jq, { getElementById: () => box }, { hash: '#issue-TK00001' }, () => 'https://pm.example.invalid/p/WEB', () => { calls.push('whole'); });
        return calls.slice();
    };
    assert.deepStrictEqual(other(true, {}), [{ url: 'https://pm.example.invalid/p/WEB#issue-TK00001', container: '#pjax-container', replace: true, headers: { 'X-PP-First': 'TK%201' } }], 'once');
    assert.deepStrictEqual(other(false, {}), ['whole', 'whole']);
    assert.deepStrictEqual(other(true, null), ['whole', 'whole']);
    // the issue's "Back" on the page read: to the list, not a step back to the issue left. The
    // page loading says "from a page of the portal" while it sends (issue-panel.js, inside
    // $.pjax); that is taken back after the call.
    assert.ok(PANEL.indexOf("window.ppPrevPm = !!document.getElementById('pp-top');") > PANEL.indexOf("on('pjax:send.ppipanel'"));
    const prev = (pjax) => {
        const win = { ppPrevPm: null };
        const jq = pjax ? { pjax: () => { win.ppPrevPm = true; } } : {};
        new Function('$', 'window', 'document', 'location', 'pageUrl', 'ppLightWhole', 'var PP_WHOLE = false;' + functionSource(src('panel.js'), 'ppLightOther') + '; ppLightOther("1");')(
            jq, win, { getElementById: () => ({}) }, { hash: '#issue-1' }, () => 'https://pm.example.invalid/p/WEB', () => {});
        return win.ppPrevPm;
    };
    assert.strictEqual(prev(true), false, 'after the page loading has sent');
    assert.strictEqual(prev(false), null, 'the whole page: left as it was');
    const came = functionSource(routing, 'ppCameFromPortal');
    assert.ok(came.indexOf('if (window.ppPrevPm === false) { return false; }') > 0, 'the page read then does not step back');
    // the server answers that header with the issue alone, by the same check as the light page
    const own = ctl.slice(ctl.indexOf('protected function ownIssue('), ctl.indexOf('protected function ownLightPage('));
    assert.ok(own.indexOf("$request->header('X-PP-First')") > 0 && own.indexOf('$this->lightIssue($project, trim(rawurldecode($ref)))') > 0);
    // and that issue's page has its children by the parent's id (not from what another page held)
    assert.ok(issues.indexOf("$kids = $lean()->whereIn($this->dashboardQueryKey($parent), array_map('strval', $front))") > 0);
});

test('the related issues of other projects come with the page; the card is for a pointer moved onto a link; the read mark waits', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    const rel = ctl.slice(ctl.indexOf('protected function buildRelations($project, $issues)'), ctl.indexOf('protected function relationFarCards('));
    assert.ok(rel.indexOf("$meta['far'] = $this->relationFarCards($far_rows);") > 0 && rel.indexOf('$this->dashboardLean($this->issue_table->getValueModel()->query())') > 0, 'read through the user\'s scope, in the query that checked them');
    const cards = ctl.slice(ctl.indexOf('protected function relationFarCards('), ctl.indexOf('protected function projectIssueQuery('));
    assert.ok(cards.indexOf("'key' =>") > 0 && cards.indexOf("'subject' =>") > 0 && cards.indexOf("'st_l' =>") > 0 && cards.indexOf('static::REL_FAR_MAX') > 0);
    assert.ok(ctl.indexOf("'rel_far' => (object) $related_meta['far'],") > 0);
    const detail = read(path.join(PM, 'resources', 'js', 'src', 'issue-detail.js'));
    const fill = detail.slice(detail.indexOf('function relFarFill(a) {'), detail.indexOf('var relAdding = false;'));
    assert.ok(fill.indexOf('if (!REL_FAR[id] && D.rel_far && own(D.rel_far, String(id))) { REL_FAR[id] = D.rel_far[String(id)]; }') < fill.indexOf("hcFetch('issue', id"), 'no request for what came with the page');
    const events = read(path.join(PM, 'resources', 'js', 'src', 'events.js'));
    const hover = events.slice(events.indexOf('var HC_WAIT = 350;'), events.indexOf("window.addEventListener('scroll', function onHcScroll() {"));
    assert.ok(hover.indexOf("root.addEventListener('mousemove', function (ev) {") > 0 && hover.indexOf('if (!card || card !== HC.over || HC.armed === card) { return; }') > 0, 'armed by a move of the pointer on the link');
    const over = hover.slice(hover.indexOf("root.addEventListener('mouseover'"), hover.indexOf("root.addEventListener('mousemove'"));
    assert.ok(over.indexOf('setTimeout') < 0 && over.indexOf('hcShow') < 0, 'a mouseover alone (a link drawn under a still pointer) opens nothing');
    assert.ok(hover.indexOf('HC.over = null;') > hover.indexOf("root.addEventListener('mouseout'"), 'leaving cancels');
    const reads = read(path.join(PM, 'resources', 'js', 'src', 'read-receipts.js'));
    assert.ok(reads.indexOf('READ_TIMER = setTimeout(readFlush, READ_WAIT);') > 0 && reads.indexOf('}, true, true).then(function (res) {') > 0 && reads.indexOf("window.addEventListener('pagehide', readBeacon);") > 0, 'in the background line, kept when the page is replaced; sent as the page goes if it goes first');
});

test('one line of requests for a page and the panel over it; what is not waited for goes one at a time', async () => {
    const core = read(path.join(PM, 'resources', 'js', 'src', 'core.js'));
    // the queue itself, as the page builds it
    const from = core.indexOf('window.ppQueue = (function () {');
    const body = core.slice(from, core.indexOf('})();', from) + 5);
    const timers = [];
    const win = { setTimeout: (fn) => { timers.push(fn); return timers.length; }, clearTimeout: (id) => { if (id) { timers[id - 1] = null; } } };
    const run = () => { for (let n = 0; n < 4; n++) { timers.splice(0).forEach((fn) => { if (fn) { fn(); } }); } };
    vm.runInNewContext(body, Object.assign(win, { window: win, Promise, Error, console }));
    const q = win.ppQueue;
    const started = [];
    const ends = {};
    const job = (name) => () => { started.push(name); return new Promise((resolve) => { ends[name] = resolve; }); };
    const settle = () => new Promise((r) => setImmediate(r));
    // two the reader waits for: one at a time
    q(job('a')); q(job('b'));
    assert.deepStrictEqual(started, ['a']);
    // background work: not beside a request the reader waits for, and one at a time
    const dropped = q(job('bg1'), true); dropped.catch(() => {});
    q(job('mark'), true, true);
    run();
    assert.deepStrictEqual(started, ['a']);
    ends.a(); await settle(); run();
    assert.deepStrictEqual(started, ['a', 'b'], 'the next of the reader\'s first');
    ends.b(); await settle(); run();
    assert.deepStrictEqual(started, ['a', 'b', 'bg1'], 'then one of the background');
    run();
    assert.deepStrictEqual(started, ['a', 'b', 'bg1'], 'the second waits for the first');
    // the page is replaced: what was only worth it for that page is dropped, a kept job (a read mark) is not
    const gone = q(job('bg2'), true); let rejected = false; gone.catch(() => { rejected = true; });
    q.dropLow();
    await settle();
    assert.ok(rejected, 'dropped');
    ends.bg1(); await settle(); run();
    assert.deepStrictEqual(started, ['a', 'b', 'bg1', 'mark'], 'the kept job still goes');

    // the page in the panel's frame uses the line of the page above
    assert.ok(core.indexOf("window.frameElement.hasAttribute('data-pp-issue-frame')") > 0 && core.indexOf('window.ppQueue = window.parent.ppQueue;') > 0 && core.indexOf('window.ppQueue = window.parent.ppQueue;') < from);
    assert.ok(read(path.join(PM, 'resources', 'js', 'src', 'boot.js')).indexOf('if (!PP_FRAME) { ppQueue.dropLow(); }') > 0, 'and leaves that page\'s work alone');
    // "did anything change?" in the background line; not from a page with the panel open over it
    const list = read(path.join(PM, 'resources', 'js', 'src', 'list.js'));
    const stamp = list.slice(list.indexOf('function checkStamp(gap) {'), list.indexOf('function listMoreItems() {'));
    assert.ok(stamp.indexOf('if (ppPanelOver()) { return; }') > 0 && /ppQueue\(function \(\) \{[\s\S]{0,200}url: D\.urls\.stamp[\s\S]{0,80}\}, true\)\.then\(/.test(stamp));
    // the card of a hovered link in the line of the reader's requests
    const events = read(path.join(PM, 'resources', 'js', 'src', 'events.js'));
    assert.ok(/return ppQueue\(function \(\) \{\s+return fetch\(url, \{ credentials: 'same-origin', headers: \{ 'Accept': 'application\/json' \} \}\);\s+\}\);/.test(events));
});

test('a light page is marked as read by the request that brings it: no request for that after', () => {
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    const light = ctl.slice(ctl.indexOf('protected function lightIssuePage('), ctl.indexOf('protected function markLightRead('));
    assert.ok(light.indexOf('$this->markLightRead(intval($issue->id));') > 0 && light.indexOf('$this->markLightRead(intval($issue->id));') < light.indexOf('$payload = $this->buildPayload('), 'before its data is read, which then says so');
    assert.ok(light.indexOf("$payload['light']['read'] = true;") > 0);
    const own = ctl.slice(ctl.indexOf('protected function ownLightPage('), ctl.indexOf('protected function lightIssuePage('));
    assert.ok(own.indexOf('$this->markLightRead($issueId);') > 0 && own.indexOf("$payload['light']['read'] = true;") > 0);
    const mark = ctl.slice(ctl.indexOf('protected function markLightRead('), ctl.indexOf('protected static function lightScripts('));
    assert.ok(mark.indexOf('Star::markRead($this->issue_table->table_name, $issueId, \\Exment::getUserId(), true);') > 0 && mark.indexOf('catch (\\Throwable $e)') > 0);
    const data = ctl.slice(ctl.indexOf('public function projectData(Request $request, $id)'), ctl.indexOf('public function bulkUpdate('));
    assert.ok(data.indexOf('markLightRead') < 0, 'the data of a light page read again marks nothing');
    const reads = read(path.join(PM, 'resources', 'js', 'src', 'read-receipts.js'));
    assert.ok(reads.indexOf('if (D.light && D.light.read && D.light.id) { READ_SENT[String(D.light.id)] = true; }') > 0);
});

test('what a request costs before its own work is in the Server-Timing header; the words and the names are kept', () => {
    const timing = read(path.join(PM, 'PortalTiming.php'));
    assert.ok(timing.indexOf("static::$marks[] = ['boot', max(0.0, (microtime(true) - floatval(LARAVEL_START)) * 1000), 0];") > 0);
    // the parts and the total on the steady clock (a wall clock set back gave a total of -1172 ms)
    assert.ok(timing.indexOf("return hrtime(true) / 1e9;") > 0 && timing.indexOf("(static::now() - static::$start) * 1000") > 0);
    const ctl = read(path.join(PM, 'PmPortalController.php'));
    ['public function issueDetails(Request $request, $id)', 'public function issueRead(Request $request, $id, $issue_id)', 'public function projectData(Request $request, $id)'].forEach((fn) => {
        const body = ctl.slice(ctl.indexOf(fn), ctl.indexOf('    }\n\n', ctl.indexOf(fn)));
        assert.ok(body.indexOf('PortalTiming::start();') > 0 && body.indexOf('PortalTiming::send();') > 0, fn);
    });
    const def = read(path.join(PM, 'PortalDefinition.php'));
    const many = def.slice(def.indexOf('public static function transMany(array $keys): array'), def.indexOf('public static function localesFor('));
    assert.ok(many.indexOf('filesize($file)') > 0 && many.indexOf('filemtime') < 0 && many.indexOf("__DIR__ . '|'") < 0 && many.indexOf("'pmportal_lang:'") > 0 && many.indexOf('return $read();') > 0, 'by language, the plugin and the size of its lang file - not where or when the file was written; read as before without a cache');
    assert.ok(read(path.join(PM, 'resources', 'views', 'index.blade.php')).indexOf('$lang = \\App\\Plugins\\ExmentPM\\PortalDefinition::transMany([') > 0);
    const i18n = read(path.join(PM, 'PortalI18n.php'));
    const names = i18n.slice(i18n.indexOf('public static function masterNames(): array'), i18n.indexOf('protected static function readMasterNames(): array'));
    assert.ok(names.indexOf('strval(\\Exment::getUserId())') > 0 && names.indexOf('static::locale()') > 0, 'a reader\'s own copy, for a language');
    assert.ok(names.indexOf("' as pm_i, count(*) as pm_n, max(updated_at) as pm_at, max(deleted_at) as pm_del')") > 0 && names.indexOf('addMinutes(10)') > 0, 'a change of a master table is seen at once');
    // the master tables in one query (UNION ALL), the issues' columns in one: two queries, not six
    assert.ok(names.indexOf('->unionAll($query)') > 0 && names.indexOf("selectRaw('count(*) as pm_n, max(updated_at) as pm_at')") > 0
        && names.indexOf('->count()') < 0 && names.indexOf("->max('updated_at')") < 0, 'the stamp of the names in two queries');
    assert.ok(ctl.indexOf("config('exment.pmportal.embed_details', 0)") > 0, 'the page carries no issue screen (description, comments): the list asks for those of its rows');
});

test('the script is one of the portal\'s assets, read by the top bar before its own; the words in every language', () => {
    const def = read(path.join(PM, 'PortalDefinition.php'));
    assert.ok(/'panel_script' => \['file' => 'resources\/js\/issue-panel\.js', 'tag' => 'script'/.test(def));
    const bar = read(path.join(PM, 'resources', 'views', '_topbar.blade.php'));
    const at = bar.indexOf("assetUrl('panel_script')");
    assert.ok(at > 0 && at < bar.indexOf("assetUrl('topbar_script')"));
    assert.ok(/'panel' => \[/.test(bar) && /'missing' => strval\(PortalDefinition::trans\('panel\.missing'\)\)/.test(bar));
    ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'].forEach((lang) => {
        const text = read(path.join(PM, 'resources', 'lang', lang, 'pmportal.php'));
        const block = text.match(/\n    'panel' => \[\n([\s\S]*?)\n    \],/);
        assert.ok(block, lang + ': panel');
        ['back', 'mode', 'mode_menu', 'mode_list', 'title', 'own', 'missing'].forEach((k) => assert.ok(new RegExp("'" + k + "' => '[^']+',").test(block[1]), lang + ': panel.' + k));
    });
    const build = read(path.join(__dirname, 'build-pm-script.js'));
    assert.ok(build.indexOf("'errors.js'") < build.indexOf("'panel.js'") && build.indexOf("'panel.js'") < build.indexOf("'attributes.js'"), 'panel.js is built in before the screens');
    // the dashboard: an issue read in the panel leaves the 未読 tab, with the code of 既読にする
    const dash = read(path.join(PM, 'resources', 'views', 'list.blade.php'));
    const listen = dash.slice(dash.indexOf("document.addEventListener('pp:issue-panel'"));
    assert.ok(/d\.type !== 'shown'/.test(listen) && /gone\(row\); less\(1\);/.test(listen.slice(0, 1500)));
    assert.ok(/id="pp-my-body" data-pp-issue-list/.test(read(path.join(PM, 'resources', 'views', 'my-tasks.blade.php'))), 'today / upcoming: one list');
    const top = read(path.join(JS, 'topbar.js'));
    assert.ok(/if \(it\.issue\) \{ a\.setAttribute\('data-pp-issue-follow', '1'\); \}/.test(top), 'a notice of an issue');
    const css = read(path.join(PM, 'resources', 'css', 'topbar.css'));
    assert.ok(/@media \(max-width:760px\)\{\s*\.pp-ipanel-box\{width:100vw;/.test(css), 'a phone: the whole screen');
});

Promise.all(waiting).then(() => {
    console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
    process.exit(failed ? 1 : 0);
});
