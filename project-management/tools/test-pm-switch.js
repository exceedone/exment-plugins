#!/usr/bin/env node
// ExmentPM: what a project page asks the server for when it opens (switching
// projects is one such page each time).
//
//   node project-management/tools/test-pm-switch.js
//
// The screen's data comes inside the page. The rest waits: the feed, the
// avatars and the hover cards until the page is drawn (ppAfterPaint), the
// warm-ups of forms and details until the reader stays (ppAfterSettle). The
// top bar takes the bell's count from Exment's bell when that one is on the
// page, and the list does not ask "anything new?" right after it opened.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const JS = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js');
const SRC = path.join(JS, 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8').replace(/\r\n/g, '\n');

// The body of a function declared in a source file, by counting braces.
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
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + e.message); }
}

const core = read('core.js');
const errors = read('errors.js');
const home = read('home.js');

// The phases, run with a clock and an idle callback the test turns by hand.
function phases() {
    const timers = [];
    const idles = [];
    const ctx = {
        pageAlive: true,
        console: console,
        setTimeout: (fn, ms) => { timers.push({ fn, ms }); return timers.length; },
    };
    ctx.window = {
        requestAnimationFrame: (fn) => fn(),
        requestIdleCallback: (fn) => { idles.push(fn); return idles.length; },
        console: console,
    };
    vm.createContext(ctx);
    vm.runInContext('function alive() { return alive_flag(); }\n'
        + 'var PP_SETTLE_MS = 2500;\nvar PP_PHASE = { painted: false, settled: false, paint: [], settle: [] };\n'
        + ['ppPhaseRun', 'ppAfterPaint', 'ppAfterSettle', 'ppPhaseStart'].map((n) => functionSource(core, n)).join('\n'), ctx);
    ctx.alive_flag = () => ctx.pageAlive;
    return {
        ctx,
        idle() { idles.splice(0, idles.length).forEach((fn) => fn()); },
        tick(ms) { timers.splice(0, timers.length).forEach((t) => { assert.strictEqual(t.ms, ms); t.fn(); }); },
    };
}

test('the extras wait for the page to be drawn, the warm-ups for the reader to stay', () => {
    const p = phases();
    const ran = [];
    vm.runInContext('ppAfterPaint(function () { log.push("feed"); }); ppAfterSettle(function () { log.push("warm"); });', Object.assign(p.ctx, { log: ran }));
    assert.deepStrictEqual(ran, [], 'nothing before the page starts its phases');
    vm.runInContext('ppPhaseStart();', p.ctx);
    assert.deepStrictEqual(ran, [], 'nothing in the same moment as the drawing');
    p.idle();
    assert.deepStrictEqual(ran, ['feed']);
    p.tick(2500);
    p.idle();
    assert.deepStrictEqual(ran, ['feed', 'warm']);
    vm.runInContext('ppAfterPaint(function () { log.push("late"); });', p.ctx);
    assert.deepStrictEqual(ran, ['feed', 'warm', 'late'], 'after the paint, at once');
});

test('a page replaced before it settled sends none of its warm-ups', () => {
    const p = phases();
    const ran = [];
    vm.runInContext('ppAfterSettle(function () { log.push("warm"); }); ppPhaseStart();', Object.assign(p.ctx, { log: ran }));
    p.idle();
    p.ctx.pageAlive = false;         // the next project's page came in
    p.tick(2500);
    p.idle();
    assert.deepStrictEqual(ran, []);
});

test('avatars: held until the page is drawn, at once when this window has shown them', () => {
    const p = phases();
    const imgs = [];
    Object.assign(p.ctx, {
        own: (m, k) => Object.prototype.hasOwnProperty.call(m, k),
        esc: (s) => String(s),
        // no entry of Exment for short-lived addresses: the avatar by its own address (signed-files.js)
        sfEntry: () => null,
        sfId: () => null,
        sfWatch: () => {},
        sfImgAttrs: (url) => ' src="' + url + '" loading="lazy" decoding="async"',
        document: { querySelectorAll: () => imgs },
    });
    const avBlock = errors.slice(errors.indexOf('var AV_SEEN'), errors.indexOf('ppAfterPaint(avRelease);') + 'ppAfterPaint(avRelease);'.length);
    vm.runInContext(avBlock, p.ctx);
    const early = vm.runInContext('avImg({ a: "/files/a1" })', p.ctx);
    assert.ok(/data-pp-src="\/files\/a1"/.test(early) && / hidden /.test(early) && !/ src=/.test(early), early);
    assert.strictEqual(vm.runInContext('avImg({ a: "" })', p.ctx), '');
    // what the page drew: one element carrying the held address
    const attrs = { 'data-pp-src': '/files/a1' };
    imgs.push({ hidden: true, getAttribute: (k) => attrs[k], removeAttribute: (k) => { delete attrs[k]; } });
    vm.runInContext('ppPhaseStart();', p.ctx);
    p.idle();
    assert.strictEqual(imgs[0].src, '/files/a1');
    assert.strictEqual(imgs[0].hidden, false);
    assert.ok(!('data-pp-src' in attrs));
    assert.ok(/ src="\/files\/a1"/.test(vm.runInContext('avImg({ a: "/files/a1" })', p.ctx)));
    // the window remembers it for the next page (a pjax switch keeps window)
    assert.strictEqual(p.ctx.window.ppAvSeen['/files/a1'], true);
});

test('the feed is asked for only with ホーム on the screen', () => {
    const p = phases();
    const asked = [];
    Object.assign(p.ctx, { FEED: {}, currentScreen: 'issues', feedLoad: (older) => asked.push(older) });
    vm.runInContext(functionSource(home, 'feedWant') + '\n' + functionSource(home, 'feedPendingRun'), p.ctx);
    vm.runInContext('feedWant(); ppPhaseStart();', p.ctx);
    p.idle();
    assert.deepStrictEqual(asked, [], 'on 課題: no feed');
    p.ctx.currentScreen = 'home';
    vm.runInContext('ppAfterPaint(feedPendingRun);', p.ctx);   // what show("home") does
    assert.deepStrictEqual(asked, [false]);
    vm.runInContext('ppAfterPaint(feedPendingRun);', p.ctx);
    assert.deepStrictEqual(asked, [false], 'once');
});

test('show() releases the feed on ホーム and any held avatar', () => {
    const show = functionSource(read('routing.js'), 'show');
    assert.ok(/if \(scr === 'home'\) \{ ppAfterPaint\(feedPendingRun\); \}/.test(show));
    assert.ok(/avRelease\(\);/.test(show));
});

test('boot: nothing is asked of the server ahead of the reader (no warm-ups when a project opens)', () => {
    const boot = read('boot.js');
    assert.ok(/ppPhaseStart\(\);/.test(boot));
    assert.ok(!/prefetchDetails|nedPrewarmCreateForm|nedPrewarmEditForm|schedulePrewarmOnLoad|warmAllowed/.test(boot), 'no screens of other issues, no forms');
    const detail = read('issue-detail.js');
    assert.ok(!/function prefetchDetails/.test(detail));
    const fetchOne = detail.slice(detail.indexOf('function fetchDetails(id, low, epoch, more) {'), detail.indexOf('function ppListWarm() {'));
    assert.ok(/var want = \[id\]\.concat\(more \|\| \[\]\);/.test(fetchOne) && !/want\.push/.test(fetchOne), 'the screen of the issue asked for; no neighbours of its own accord');
    // the list asks for the screens of the rows it shows: one request, on the list's own screen only
    const warm = detail.slice(detail.indexOf('function ppListWarm() {'), detail.indexOf('function buildDetail(res) {'));
    assert.ok(/if \(PP_FRAME \|\| D\.light \|\| !\(D\.features && D\.features\.prefetch\)\) \{ return; \}/.test(warm), 'not in the panel, not on a light page, not when switched off');
    assert.ok(/String\(currentScreen\) !== 'issues'/.test(warm) && /document\.hidden/.test(warm) && /#pp-issue-rows tr\[data-issue\]/.test(warm) && /ids\.length >= LIST_WARM_MAX/.test(warm), 'the rows on the screen, at most thirty');
    assert.ok(/fetchDetails\(ids\[0\], true, undefined, ids\.slice\(1\)\);/.test(warm) && /own\(listWarmAsked, listWarmKey\(id\)\)/.test(warm), 'one request in the background, a row asked for once (again once it changed)');
    // not with the panel on (its frame reads the issue's light page), only the rows within the window
    assert.ok(/panel\.mode\(\) === 'panel'\) \{ return; \}/.test(warm) && /box\.bottom < 0 \|\| box\.top > high/.test(warm), 'not with the panel on; the rows within the window');
    // the panel off: the row a pointer rests on (a move arms it) or the focus is on, one issue in the background line
    const rowWarm = functionSource(detail, 'ppRowWarmOn');
    assert.ok(/fetchDetails\(id, true\);/.test(rowWarm) && /panel\.mode\(\) === 'panel'\) \{ return; \}/.test(rowWarm) && /ROW_WARM_WAIT/.test(rowWarm));
    assert.ok(/root\.addEventListener\('mousemove', ppRowWarmOn\);/.test(detail) && /root\.addEventListener\('focusin', ppRowWarmOn\);/.test(detail));
    assert.ok(/ppListWarm\(\);/.test(read('list.js')) && /if \(scr === 'issues'\) \{ ppListWarm\(\); \}/.test(read('routing.js')));
    assert.ok(/function nedWarmNewOn\(ev\) \{/.test(read('events.js')) && (read('events.js').match(/if \(nedWarmNewOn\(ev\)\) \{ return; \}/g) || []).length === 2, 'the form for a new issue: when its button is pointed at or pressed');
    // a form is read when its button is pointed at or pressed
    const events = read('events.js');
    assert.ok(/root\.addEventListener\('mouseover'[\s\S]{0,1500}nedPrewarmCreateForm\(nedHit\.create\)/.test(events) && /root\.addEventListener\('mousedown'[\s\S]{0,700}nedPrewarmEditForm\(nedHit\.edit\.table, nedHit\.edit\.id\)/.test(events));
});

test('the list does not ask "anything new?" right after the page brought its data', () => {
    assert.ok(/var LIVE = \{ stamp: String\(D\.stamp \|\| ''\), busy: false, checked: Date\.now\(\)/.test(read('list.js')));
});

test('hover cards and queued reads wait for the page / skip a replaced page', () => {
    assert.ok(/new Promise\(function \(resolve\) \{ ppAfterPaint\(resolve\); \}\)/.test(functionSource(read('events.js'), 'hcFetch')));
    assert.ok(/if \(!alive\(\)\) \{ return null; \}/.test(functionSource(home, 'feedLoad')));
    assert.ok(/if \(!alive\(\)\) \{ return null; \}/.test(functionSource(read('issue-detail.js'), 'fetchDetails')));
});

test('top bar: the bell count from Exment\'s bell, else once a minute; push state kept 10 minutes', () => {
    const tb = fs.readFileSync(path.join(JS, 'topbar.js'), 'utf8');
    assert.ok(/if \(document\.querySelector\('\.navbar-notify \.container-notify'\)\) \{ return; \}/.test(tb));
    assert.ok(/var hit = ntcCountRead\(url\);/.test(tb));
    assert.ok(/ntcCountWrite\(menu\.getAttribute\('data-notices'\), 0\);/.test(tb), 'read all writes 0');
    assert.ok(/sessionStorage\.removeItem\(ntcCountKey\(menu\.getAttribute\('data-notices'\)\)\)/.test(tb), 'opening a notice forgets the count');
    assert.ok(/'pp-push-on:' \+ url \+ ':' \+ sub\.endpoint/.test(tb));
});

test('the board / gantt warm-up wants the pointer to rest on the tab, after the paint', () => {
    const ev = read('events.js');
    const at = ev.indexOf('TAB_WARM.timer = setTimeout(');
    assert.ok(at > 0, 'a timer');
    const body = ev.slice(at, ev.indexOf('}, 250);', at));
    assert.ok(body.indexOf('ppAfterPaint(') >= 0 && body.indexOf('ensureEmbed(scr)') >= 0, body);
    assert.ok(ev.indexOf("if (scr === 'board' || scr === 'gantt') { ensureEmbed(scr); }") < 0, 'no warm-up on the mere passing');
});

test('top bar: a project list younger than a minute is used without asking again', () => {
    const tb = fs.readFileSync(path.join(JS, 'topbar.js'), 'utf8');
    assert.ok(tb.indexOf('var PJ_FRESH_MS = 60 * 1000;') >= 0);
    const load = functionSource(tb, 'loadProjects');
    assert.ok(/Date\.now\(\) - cached\.t < PJ_FRESH_MS\) \{\s+pjState\.done = true;\s+return;/.test(load), load);
    assert.ok(functionSource(tb, 'saveOrder').indexOf("sessionStorage.removeItem(pjCacheKey(bar.getAttribute('data-projects-url')))") >= 0, 'a new order forgets the kept list');
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
