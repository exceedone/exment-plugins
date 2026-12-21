#!/usr/bin/env node
// ExmentPM CP-1: an issue's comments a page at a time (the script of the page). The issue's screen
// comes with its latest 50 comments and res.more (how many earlier ones, the comment they come
// before); 「前のコメントをもっと見る」 reads the 50 before them (GET .../issue/<id>/comments?before=),
// a link to an older comment (#issue-KEY?c=<id>) reads down to it (&to=<id>) and shows it, and a
// fresh copy of the issue reads again down to what the reader had opened. The read receipts and
// the list's 確認待ち are not lost with the comments not sent.
//
//   node project-management/tools/test-pm-comment-paging.js
//
// The functions are read out of resources/js/src/ and run over small stand-ins (a document of
// elements by id, $.getJSON answered by the test).
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = path.join(PM, 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const detail = read('issue-detail.js');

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
const queue = [];
function test(name, fn) { queue.push([name, fn]); }

// A page: elements by id (each with its place on the screen), $.getJSON answered by hand.
function makePage(opts) {
    opts = opts || {};
    const els = {};
    const calls = { json: [], render: [], toast: [], scroll: [], hl: [] };
    const pending = [];
    function el(id, top, attrs) {
        const e = {
            id: id, top: top || 0, attrs: attrs || {}, textContent: '', parentElement: null,
            classList: {
                set: new Set(),
                add(c) { this.set.add(c); calls.hl.push(id + ':' + c); },
                remove(c) { this.set.delete(c); },
                contains(c) { return this.set.has(c); },
            },
            getAttribute(k) { return this.attrs[k]; },
            getBoundingClientRect() { return { top: this.top }; },
            scrollIntoView() { calls.scroll.push('into:' + id); },
        };
        els[id] = e;
        return e;
    }
    const document = {
        body: {}, documentElement: {},
        getElementById(id) {
            if (id === 'pp-d-timeline') {
                return { querySelector: (q) => (q === '.pp-cgone' ? els.gone || null : null), insertAdjacentHTML: (w, h) => { if (h) { el('gone', 0).textContent = h; } } };
            }
            return els[id] || null;
        },
        querySelector(sel) {
            const m = /data-before="([^"]*)"\]\[data-after="([^"]*)"/.exec(sel);
            return Object.keys(els).map((k) => els[k]).find((e) => /^gap/.test(e.id) &&
                (m ? e.attrs['data-before'] === m[1] && e.attrs['data-after'] === m[2] : e.classList.contains('busy'))) || null;
        },
    };
    const window = { scrollBy(x, y) { calls.scroll.push('by:' + y); } };
    const $ = {
        extend: Object.assign,
        getJSON(url, data) {
            calls.json.push({ url: url, data: data });
            let ok, bad;
            const p = { then(a, b) { ok = a; bad = b; return p; } };
            pending.push({ answer: (res) => ok(res), fail: (status) => bad({ status: status || 500 }) });
            return p;
        },
    };
    const L = { cmt_older: '前のコメントをもっと見る（あと %s 件）', cmt_gap: '（%s 件のコメント）もっと見る', cmt_older_busy: '読んでいます',
        cmt_older_fail: '読めませんでした', cmt_not_found: 'コメントが見つかりません' };
    const env = {
        document, window, $, L, calls, els, el, pending,
        D: { me: 1, urls: { base: '/admin/plugins/exment_pm/9' }, users: {} },
        DET: {}, currentIssue: opts.issue || 7, hash: opts.hash || '',
    };
    const names = ['cmtGoneHtml', 'cmtGone', 'cmtGaps', 'cmtHasGap', 'cmtGapHtml', 'cmtGapAt', 'cmtScrollBy', 'cmtSplice', 'cmtRedraw', 'cmtAsk', 'cmtFill', 'cmtAround', 'cmtKeep',
        'highlightLinkedComment', 'fmt', 'esc', 'parseQuery'];
    const sources = { fmt: read('errors.js'), parseQuery: read('routing.js'), esc: read('core.js') };
    const body = [
        'var OLDER = { prev: null, busy: null, tried: null, quiet: false, keeps: 0, gone: null };',
        'function alive() { return true; }',
        'function detailCurrent(id) { return String(env.currentIssue) === String(id); }',
        'function own(map, key) { return Object.prototype.hasOwnProperty.call(map, key) ? map[key] : undefined; }',
        'function toast(m, bad) { env.calls.toast.push(m); }',
        'function parseHash() { var h = env.hash; var q = h.indexOf("?"); return { path: "x", query: q < 0 ? "" : h.slice(q + 1) }; }',
        'function getComputedStyle() { return { overflowY: "visible" }; }',
        'function setTimeout(f) { f(); }',
        // what renderTimeline does that matters here (the same calls in the same order): the gaps, the
        // copy kept, the rows on the screen one under the other, then the linked comment
        'function renderTimeline(res) { cmtGaps(res); cmtKeep(res); env.calls.render.push({ quiet: OLDER.quiet, n: res.timeline.length });',
        '  Object.keys(env.els).forEach(function (k) { delete env.els[k]; });',
        '  var gone = cmtGoneHtml(); if (gone) { env.el("gone", 0).textContent = gone; }',
        '  var top = 100; res.timeline.forEach(function (e, i) {',
        '    if (e.tp === "gap") { env.el("gap" + i, top, { "data-before": String(e.before || ""), "data-after": String(e.after || "") }).textContent = cmtGapHtml(e); }',
        '    if (e.tp === "cmt") { env.el("pp-c" + e.cid, top); } top += 50; });',
        '  highlightLinkedComment(null, res); }',
        'var D = env.D, L = env.L, $ = env.$, DET = env.DET;',
    ].join('\n') + '\n' + names.map((n) => functionSource(sources[n] || detail, n)).join('\n') +
        '\nreturn { OLDER: OLDER, renderTimeline: renderTimeline, ' + names.join(',') + ' };';
    env.fns = new Function('env', 'document', 'window', body)(env, document, window);
    return env;
}
// comments from..to
function comments(from, to) {
    const out = [];
    for (let c = from; c <= to; c++) { out.push({ tp: 'cmt', cid: c, by: c % 3, at: '', text: 'c' + c }); }
    return out;
}
// The server over an issue of comments 1..total (in order; history 'chg' after every 100th): the
// answers of issueComments, worked out as PortalCommentPagingTrait does.
function server(total, gone) {
    gone = gone || {};
    const ids = [];
    for (let c = 1; c <= total; c++) { if (!gone[c]) { ids.push(c); } }
    const pos = (id) => ids.indexOf(Number(id));
    const line = (c) => [{ tp: 'cmt', cid: c }].concat(c % 100 === 0 ? [{ tp: 'chg', rid: c }] : []);
    return function (q) {
        const page = 50;
        if ((q.before && pos(q.before) < 0) || (q.after && pos(q.after) < 0)) { return { status: 409 }; }
        const lo = q.after ? pos(q.after) + 1 : 0;
        const hi = q.before ? pos(q.before) : ids.length;   // the gap: [lo, hi)
        let from, to;
        if (q.around) {
            const t = pos(q.around);
            if (t < 0) { return { status: 409 }; }
            if (t < lo || t >= hi) { return { ok: true, out: true }; }
            from = Math.max(lo, t - 25); to = Math.min(hi, t + 26);
        } else if (q.to && String(q.to).split(',').some((t) => pos(t) >= 0 && pos(t) < hi)) {
            const t = String(q.to).split(',').find((x) => pos(x) >= 0);
            from = Math.max(lo, pos(t)); to = hi;
        } else if (q.after) {
            from = lo; to = Math.min(hi, lo + page);
        } else {
            from = Math.max(lo, hi - page); to = hi;
        }
        const part = ids.slice(from, to);
        let timeline = [];
        part.forEach((c) => { timeline = timeline.concat(line(c)); });
        return { ok: true, timeline: timeline, first: part[0], last: part[part.length - 1], older: from - lo, newer: hi - to,
            more: from - lo > 0 ? { n: from - lo, before: part[0] } : null, users: {} };
    };
}
// What the server's first answer is: the latest 50.
function firstCopy(srv, total) {
    const r = srv({ before: 0 });
    return { issue: { id: 7 }, cmt_n: total, timeline: r.timeline, more: r.more };
}
// Answer every request still open from the server, until none is left (a part may ask for another).
function settle(p, srv) {
    for (let n = 0; n < 50 && p.pending.length > p.done; n++) {
        const at = p.done++;
        const q = Object.assign({}, p.calls.json[at].data);
        Object.keys(q).forEach((k) => { q[k] = k === 'to' ? String(q[k]) : Number(q[k]); });
        const r = srv(q);
        if (r.status) { p.pending[at].fail(r.status); } else { p.pending[at].answer(r); }
    }
}
// The comments on the screen and the gaps between them, as a line of text.
function shape(res) {
    const out = [];
    res.timeline.forEach((e) => {
        if (e.tp === 'gap') { out.push('[' + e.n + ']'); } else if (e.tp === 'cmt') {
            const last = out[out.length - 1];
            if (last && /^\d+-\d+$/.test(last) && Number(last.split('-')[1]) === e.cid - 1) { out[out.length - 1] = last.split('-')[0] + '-' + e.cid; } else { out.push(e.cid + '-' + e.cid); }
        }
    });
    return out.join(' ');
}
function open(opts, total, gone) {
    const p = makePage(opts);
    p.done = 0;
    const srv = server(total, gone);
    const res = firstCopy(srv, total);
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    return { p, srv, res };
}

test('the issue\'s screen: the gap above the latest comments says how many earlier ones there are', () => {
    const { res, p } = open({}, 2000);
    assert.strictEqual(shape(res), '[1950] 1951-2000');
    assert.ok(p.els.gap0.textContent.indexOf('前のコメントをもっと見る（あと 1950 件）') > 0, p.els.gap0.textContent);
    assert.ok(p.els.gap0.textContent.indexOf('data-before="1951" data-after=""') > 0);
    const one = open({}, 30);
    assert.strictEqual(shape(one.res), '1-30', 'no gap when all were sent');
    // drawn again: the gap is not put in twice
    p.fns.renderTimeline(res);
    assert.strictEqual(shape(res), '[1950] 1951-2000');
});

test('もっと見る: the 50 before are read and put above, in order; the screen stays on the comment that was first', () => {
    const { res, p, srv } = open({}, 120);
    const firstTop = p.els['pp-c71'].top;
    p.fns.cmtFill(res, '71', '');
    assert.strictEqual(p.calls.json[0].url, '/admin/plugins/exment_pm/9/issue/7/comments');
    assert.deepStrictEqual(p.calls.json[0].data, { before: '71' });
    assert.strictEqual(p.els.gap0.textContent, '読んでいます', 'the link says it is reading');
    p.fns.cmtFill(res, '71', '');
    assert.strictEqual(p.calls.json.length, 1, 'pressed again while it reads: no second request');
    settle(p, srv);
    assert.strictEqual(shape(res), '[20] 21-120');
    assert.strictEqual(p.calls.render[p.calls.render.length - 1].quiet, true, 'drawn without jumping to a linked comment');
    assert.ok(p.calls.scroll.indexOf('by:' + (p.els['pp-c71'].top - firstTop)) >= 0, p.calls.scroll.join(','));
    p.fns.cmtFill(res, '21', '');
    settle(p, srv);
    assert.strictEqual(shape(res), '1-120', 'the gap is closed');
    assert.ok(res.timeline.filter((e) => e.tp === 'chg').length === 1, 'the history of their time came with them');
});

test('a link to a comment 10,000 back: that comment with 25 on each side at once, shown and marked; the gaps fill with nothing twice or left out', () => {
    const { res, p, srv } = open({ hash: '#issue-PJ-7?c=10000' }, 20201);
    assert.strictEqual(p.calls.json.length, 1, 'asked for at once');
    assert.deepStrictEqual(p.calls.json[0].data, { around: '10000', before: '20152' });
    settle(p, srv);
    assert.strictEqual(shape(res), '[9974] 9975-10025 [10126] 20152-20201');
    assert.ok(p.calls.hl.indexOf('pp-c10000:hl') >= 0 && p.calls.scroll.indexOf('into:pp-c10000') >= 0, 'shown and marked');
    assert.ok(p.els.gap0.textContent.indexOf('（あと 9974 件）') > 0);
    const mid = Object.keys(p.els).filter((k) => /^gap/.test(k) && k !== 'gap0').map((k) => p.els[k])[0];
    assert.ok(mid && mid.textContent.indexOf('（10126 件のコメント）もっと見る') > 0, mid && mid.textContent);
    // the gap under the part: 50 after it
    p.fns.cmtFill(res, '20152', '10025');
    assert.deepStrictEqual(p.calls.json[1].data, { after: '10025', before: '20152' });
    settle(p, srv);
    assert.strictEqual(shape(res), '[9974] 9975-10075 [10076] 20152-20201');
    // fill everything: the same as the whole list
    for (let n = 0; n < 1000 && res.timeline.some((e) => e.tp === 'gap'); n++) {
        const g = res.timeline.find((e) => e.tp === 'gap');
        p.fns.cmtFill(res, String(g.before || ''), String(g.after || ''));
        settle(p, srv);
    }
    assert.strictEqual(shape(res), '1-20201');
    const cids = res.timeline.filter((e) => e.tp === 'cmt').map((e) => e.cid);
    assert.strictEqual(new Set(cids).size, 20201, 'nothing twice');
    assert.strictEqual(res.timeline.filter((e) => e.tp === 'chg').length, 202, 'the history once each');
});

test('a link to a comment just above the latest ones: the part meets them (no gap of 0)', () => {
    const { res, p, srv } = open({ hash: '#issue-PJ-7?c=140' }, 200);
    settle(p, srv);
    assert.strictEqual(shape(res), '[114] 115-200');
});

test('a link to a comment that is gone (deleted): said so (the toast and .pp-cgone above the timeline), asked once', () => {
    const { p, srv, res } = open({ hash: '#issue-PJ-7?c=500' }, 2000, { 500: true });
    settle(p, srv);
    assert.deepStrictEqual(p.calls.toast, ['コメントが見つかりません']);
    assert.ok(p.els.gone && p.els.gone.textContent.indexOf('class="pp-cgone" role="status"') > 0 && p.els.gone.textContent.indexOf('コメントが見つかりません') > 0, 'the notice above the timeline');
    p.fns.renderTimeline(res);
    assert.ok(p.els.gone, 'still said when drawn again');
    p.hash = '#issue-PJ-7';
    p.fns.renderTimeline(res);
    assert.ok(!p.els.gone, 'not once the address names it no more');
    p.fns.renderTimeline(res);
    assert.strictEqual(p.calls.json.length, 1, 'not asked again');
    // all comments on the screen and the one named is not there: said so without a request
    const all = open({ hash: '#issue-PJ-7?c=99' }, 30);
    assert.strictEqual(all.p.calls.json.length, 0);
    assert.deepStrictEqual(all.p.calls.toast, ['コメントが見つかりません']);
});

test('a link to a comment in a gap between parts (a second link): the top gap says out, the next one has it', () => {
    const { res, p, srv } = open({ hash: '#issue-PJ-7?c=100' }, 2000);
    settle(p, srv);
    assert.strictEqual(shape(res), '[74] 75-125 [1825] 1951-2000');
    p.hash = '#issue-PJ-7?c=1000';
    p.fns.renderTimeline(res);
    settle(p, srv);
    assert.deepStrictEqual(p.calls.json.slice(1).map((c) => c.data), [{ around: '1000', before: '75' }, { around: '1000', before: '1951', after: '125' }]);
    assert.strictEqual(shape(res), '[74] 75-125 [849] 975-1025 [925] 1951-2000');
    assert.ok(p.calls.hl.indexOf('pp-c1000:hl') >= 0);
});

test('a link to a comment already on the screen asks nothing', () => {
    const { p } = open({ hash: '#issue-PJ-7?c=1980' }, 2000);
    assert.strictEqual(p.calls.json.length, 0);
    assert.ok(p.calls.hl.indexOf('pp-c1980:hl') >= 0);
});

test('a fresh copy of the issue (a comment posted): what was read is kept, the part next to the latest read again', () => {
    const { res, p, srv } = open({}, 2000);
    p.fns.cmtFill(res, '1951', '');
    settle(p, srv);
    assert.strictEqual(shape(res), '[1900] 1901-2000');
    // comment 2001 posted: the answer is the latest 50 again (1952..2001)
    const srv2 = server(2001);
    const fresh = firstCopy(srv2, 2001);
    p.DET['7'] = fresh;
    p.fns.renderTimeline(fresh);
    assert.deepStrictEqual(p.calls.json[1].data, { before: '1952', to: '1901,1902,1903' });
    settle(p, srv2);
    assert.strictEqual(shape(fresh), '[1900] 1901-2001', 'no gap, nothing twice');
    // the same with a part around a linked comment above: kept as it was
    const two = open({ hash: '#issue-PJ-7?c=300' }, 2000);
    settle(two.p, two.srv);
    two.p.fns.cmtFill(two.res, '1951', '325');
    settle(two.p, two.srv);
    assert.strictEqual(shape(two.res), '[274] 275-375 [1575] 1951-2000');
    const fresh2 = firstCopy(srv2, 2001);
    two.p.DET['7'] = fresh2;
    two.p.hash = '';
    two.p.fns.renderTimeline(fresh2);
    settle(two.p, srv2);
    assert.strictEqual(shape(fresh2), '[274] 275-375 [1575] 1951-2001');
    // another issue opened: nothing of this one is read for it
    const n = two.p.calls.json.length;
    const other = { issue: { id: 8 }, timeline: comments(1, 50), more: { n: 10, before: 1 } };
    two.p.currentIssue = 8;
    two.p.DET['8'] = other;
    two.p.fns.renderTimeline(other);
    assert.strictEqual(two.p.calls.json.length, n);
});

test('post, edit, delete one after the other: what was read stays every time (delete included)', () => {
    const { res, p, srv } = open({}, 2000);
    for (let n = 0; n < 9; n++) {
        const g = res.timeline.find((e) => e.tp === 'gap');
        p.fns.cmtFill(res, String(g.before), '');
        settle(p, srv);
    }
    assert.strictEqual(shape(res), '[1500] 1501-2000');
    const step = (srvN, total, label, want) => {
        const fresh = firstCopy(srvN, total);
        p.DET['7'] = fresh;
        p.fns.renderTimeline(fresh);
        settle(p, srvN);
        assert.strictEqual(shape(fresh), want, label);
        return fresh;
    };
    step(server(2001), 2001, 'posted', '[1500] 1501-2001');
    step(server(2001), 2001, 'edited', '[1500] 1501-2001');
    step(server(2000), 2000, 'the posted one deleted', '[1500] 1501-2000');
    step(server(2000, { 1990: true }), 1999, 'one of the latest deleted', '[1500] 1501-1989 1991-2000');
    step(server(2000, { 1990: true, 1700: true }), 1998, 'an older one deleted', '[1500] 1501-1699 1701-1989 1991-2000');
    step(server(2000, { 1990: true, 1700: true, 1501: true }), 1997, 'the first one read deleted', '[1500] 1502-1699 1701-1989 1991-2000');
    // a fresh copy while the one before is still being filled in (a second save at once): from what was shown
    const srvA = server(2000, { 1990: true, 1700: true, 1501: true });
    const a = firstCopy(srvA, 1997);
    p.DET['7'] = a;
    p.fns.renderTimeline(a);
    const b = firstCopy(srvA, 1997);
    p.DET['7'] = b;
    p.fns.renderTimeline(b);
    settle(p, srvA);
    assert.strictEqual(shape(b), '[1500] 1502-1699 1701-1989 1991-2000', 'kept through two copies at once');
});

test('an answer for an issue no longer on the screen is kept, not drawn', () => {
    const { res, p, srv } = open({}, 100);
    p.fns.cmtFill(res, '51', '');
    p.currentIssue = 8;
    const renders = p.calls.render.length;
    settle(p, srv);
    assert.strictEqual(p.calls.render.length, renders, 'not drawn over the other issue');
    assert.strictEqual(shape(res), '1-100', 'kept in the issue\'s copy');
});

test('a failed read: the link is back, the reader is told (not for the reading again)', () => {
    const { res, p } = open({}, 100);
    p.fns.cmtFill(res, '51', '');
    p.pending[0].fail(500);
    assert.strictEqual(p.els.gap0.textContent, '前のコメントをもっと見る（あと 50 件）');
    assert.deepStrictEqual(p.calls.toast, ['読めませんでした']);
    p.fns.cmtFill(res, '51', '');
    assert.strictEqual(p.calls.json.length, 2, 'can be pressed again');
});

test('the number of comments on the screen is all of them (cmt_n), not the ones sent', () => {
    const src = functionSource(detail, 'renderTimeline');
    assert.ok(/typeof res\.cmt_n === 'number' \? res\.cmt_n :/.test(src), 'cmt_n');
    assert.ok(src.indexOf("if (e.tp === 'gap') { return cmtGapHtml(e); }") > 0, 'the gaps among the rows');
    assert.ok(src.indexOf("e.tp === 'cmt' || e.tp === 'gap'") > 0, 'the gaps stay with the comments-only filter');
    assert.ok(src.indexOf('highlightLinkedComment(landingComment(res), res)') > 0);
    assert.ok(src.indexOf('cmtGaps(res);\n        cmtKeep(res);') > 0);
});

test('確認待ち: a confirmation asked on an earlier comment (not sent) still counts (res.more.rv)', () => {
    const typeahead = read('typeahead.js');
    assert.ok(typeahead.indexOf('res.issue.my_rv = rvPending(res) || !!(res.more && res.more.rv);') > 0);
});

test('read receipts: reading earlier comments marks nothing; opening the issue still marks it read', () => {
    const p = makePage();
    ['cmtAsk', 'cmtFill', 'cmtAround', 'cmtKeep'].forEach((n) => assert.ok(functionSource(detail, n).indexOf('markRead') < 0, n + ' marks nothing'));
    // the issue opened marks it read, as before (renderDetail)
    assert.ok(/currentIssue = id;\s*markRead\(id, true\);/.test(functionSource(detail, 'renderDetail')));
    // the server's earlier part neither (no Star::markRead in it)
    const trait = fs.readFileSync(path.join(PM, 'PortalCommentPagingTrait.php'), 'utf8');
    assert.ok(trait.indexOf('markRead') < 0);
    assert.ok(trait.indexOf("'Cache-Control' => 'no-store, private'") > 0, 'the earlier part is not kept by the browser');
    assert.ok(p.calls.toast.length === 0);
});

test('the words: in every language, and handed to the script', () => {
    const index = fs.readFileSync(path.join(PM, 'resources', 'views', 'index.blade.php'), 'utf8');
    ['cmt_older', 'cmt_older_fail', 'cmt_older_busy', 'cmt_gap'].forEach((k) => {
        assert.ok(index.indexOf("'" + k + "'") > 0, k + ' handed to the script');
        fs.readdirSync(path.join(PM, 'resources', 'lang')).forEach((lg) => {
            const t = fs.readFileSync(path.join(PM, 'resources', 'lang', lg, 'pmportal.php'), 'utf8');
            const m = new RegExp("'" + k + "' => '([^']*)'").exec(t);
            assert.ok(m && m[1], k + ' in ' + lg);
            if (k === 'cmt_older' || k === 'cmt_gap') { assert.strictEqual((m[1].match(/%s/g) || []).length, 1, k + ' in ' + lg + ' has the number'); }
        });
    });
});

test('the route of the earlier part, with its method', () => {
    const config = JSON.parse(fs.readFileSync(path.join(PM, 'config.json'), 'utf8'));
    const routes = JSON.stringify(config);
    assert.ok(routes.indexOf('"uri":"{id}/issue/{issue_id}/comments","function":"issueComments"') > 0);
    assert.ok(/function issueComments\(\$id, \$issue_id\)/.test(fs.readFileSync(path.join(PM, 'PluginPage.php'), 'utf8')));
});

for (const [name, fn] of queue) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').slice(0, 4).join('\n     '));
    }
}
if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall passed');
