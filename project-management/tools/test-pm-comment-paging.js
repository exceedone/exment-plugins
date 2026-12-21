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
    const calls = { json: [], render: [], toast: [], scroll: [], hl: [], markRead: [] };
    const pending = [];
    function el(id, top) {
        const e = {
            id: id, top: top || 0, classList: {
                set: new Set(),
                add(c) { this.set.add(c); calls.hl.push(id + ':' + c); },
                remove(c) { this.set.delete(c); },
                contains(c) { return this.set.has(c); },
            },
            textContent: '',
            parentElement: null,
            getBoundingClientRect() { return { top: this.top }; },
            scrollIntoView() { calls.scroll.push('into:' + id); },
        };
        els[id] = e;
        return e;
    }
    const document = {
        body: {}, documentElement: {},
        getElementById(id) { return els[id] || null; },
        querySelector(sel) { return sel.indexOf('.pp-colder') >= 0 ? (els['colder'] || null) : null; },
    };
    const window = { scrollBy(x, y) { calls.scroll.push('by:' + y); } };
    const $ = {
        extend: Object.assign,
        getJSON(url, data) {
            calls.json.push({ url: url, data: data });
            let ok, bad;
            const p = { then(a, b) { ok = a; bad = b; return p; } };
            pending.push({ answer: (res) => ok(res), fail: () => bad({ status: 500 }) });
            return p;
        },
    };
    const L = { cmt_older: '前のコメントをもっと見る（あと %s 件）', cmt_older_busy: '読んでいます', cmt_older_fail: '読めませんでした' };
    const env = {
        document, window, $, L, calls, els, el, pending,
        D: { me: 1, urls: { base: '/admin/plugins/exment_pm/9' }, users: {} },
        DET: {}, currentIssue: opts.issue || 7, hash: opts.hash || '',
    };
    const names = ['cmtOlderLink', 'cmtOlderForget', 'cmtOlderKeep', 'cmtScrollBy', 'cmtOlder', 'highlightLinkedComment', 'fmt', 'esc', 'parseQuery'];
    const errors = read('errors.js');
    const routing = read('routing.js');
    const core = read('core.js');
    const sources = { fmt: errors, parseQuery: routing };
    const body = [
        'var OLDER = { issue: null, oldest: null, busy: null, tried: null, quiet: false };',
        'function alive() { return true; }',
        'function detailCurrent(id) { return String(env.currentIssue) === String(id); }',
        'function own(map, key) { return Object.prototype.hasOwnProperty.call(map, key) ? map[key] : undefined; }',
        'function toast(m, bad) { env.calls.toast.push(m); }',
        'function parseHash() { var h = env.hash; var q = h.indexOf("?"); return { path: "x", query: q < 0 ? "" : h.slice(q + 1) }; }',
        'function getComputedStyle() { return { overflowY: "visible" }; }',
        'function setTimeout(f) { f(); }',
        // what renderTimeline does with the timeline that matters here: the comments on the screen, the
        // link above them, then the linked comment and the reading again (as the real one)
        'function renderTimeline(res) { env.calls.render.push({ quiet: OLDER.quiet, n: res.timeline.length });',
        '  Object.keys(env.els).forEach(function (k) { if (/^pp-c/.test(k)) { delete env.els[k]; } });',
        '  var top = 100; if (cmtOlderLink(res)) { env.el("colder", 40); } else { delete env.els.colder; }',
        '  res.timeline.forEach(function (e) { if (e.tp === "cmt") { env.el("pp-c" + e.cid, top); top += 50; } });',
        '  highlightLinkedComment(null, res); cmtOlderKeep(res); }',
        'var D = env.D, L = env.L, $ = env.$, DET = env.DET;',
    ].join('\n') + '\n' + names.map((n) => functionSource(sources[n] || (n === 'esc' ? core : detail), n)).join('\n') +
        '\nreturn { OLDER: OLDER, renderTimeline: renderTimeline, ' + names.join(',') + ' };';
    const fns = new Function('env', 'document', 'window', body)(env, document, window);
    env.fns = fns;
    return env;
}
// comments 1..n (one a minute), the history between them
function comments(from, to) {
    const out = [];
    for (let c = from; c <= to; c++) { out.push({ tp: 'cmt', cid: c, by: c % 3, at: '', text: 'c' + c }); }
    return out;
}

test('the issue\'s screen: the link above the latest comments says how many earlier ones there are', () => {
    const p = makePage();
    const html = p.fns.cmtOlderLink({ more: { n: 1950, before: 51 } });
    assert.ok(html.indexOf('class="pp-colder"') > 0 && html.indexOf('data-before="51"') > 0, html);
    assert.ok(html.indexOf('前のコメントをもっと見る（あと 1950 件）') > 0, html);
    assert.strictEqual(p.fns.cmtOlderLink({ more: null }), '');
    assert.strictEqual(p.fns.cmtOlderLink({}), '');
    assert.strictEqual(p.fns.cmtOlderLink({ more: { n: 0, before: 3 } }), '');
});

test('もっと見る: the 50 before are read and put above, in order; the screen stays on the comment that was first', () => {
    const p = makePage();
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    const firstTop = p.els['pp-c51'].top;
    p.fns.cmtOlder(res, null, 'more');
    assert.strictEqual(p.calls.json.length, 1);
    assert.strictEqual(p.calls.json[0].url, '/admin/plugins/exment_pm/9/issue/7/comments');
    assert.deepStrictEqual(p.calls.json[0].data, { before: '51' });
    assert.strictEqual(p.els.colder.textContent, '読んでいます', 'the link says it is reading');
    // pressed again while it reads: no second request
    p.fns.cmtOlder(res, null, 'more');
    assert.strictEqual(p.calls.json.length, 1);
    p.pending[0].answer({ ok: true, before: 51, timeline: [{ tp: 'add', by: 1 }].concat(comments(1, 50)), more: null, users: { 2: { n: 'B' } } });
    assert.deepStrictEqual(res.timeline.filter((e) => e.tp === 'cmt').map((e) => e.cid), comments(1, 100).map((e) => e.cid), 'all 100, oldest first');
    assert.strictEqual(res.timeline[0].tp, 'add', 'the earlier history comes before');
    assert.strictEqual(res.more, null, 'nothing more to read');
    assert.ok(!p.els.colder, 'the link is gone with the last part');
    assert.strictEqual(p.D.users[2].n, 'B', 'the people of the earlier part are known');
    const last = p.calls.render[p.calls.render.length - 1];
    assert.strictEqual(last.quiet, true, 'drawn without jumping to a linked comment');
    // comment 51 was at firstTop, now below 50 comments: the screen scrolls by the difference
    assert.ok(p.calls.scroll.indexOf('by:' + (p.els['pp-c51'].top - firstTop)) >= 0, p.calls.scroll.join(','));
    assert.strictEqual(p.fns.OLDER.oldest, '1');
});

test('もっと見る several times: each reads the 50 before the first one shown', () => {
    const p = makePage();
    const res = { issue: { id: 7 }, timeline: comments(151, 200), more: { n: 150, before: 151 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    p.fns.cmtOlder(res, null, 'more');
    p.pending[0].answer({ ok: true, before: 151, timeline: comments(101, 150), more: { n: 100, before: 101 } });
    assert.ok(p.els.colder, 'the link stays while there are more');
    p.fns.cmtOlder(res, null, 'more');
    assert.deepStrictEqual(p.calls.json[1].data, { before: '101' });
    p.pending[1].answer({ ok: true, before: 101, timeline: comments(51, 100), more: { n: 50, before: 51 } });
    const ids = res.timeline.map((e) => e.cid);
    assert.deepStrictEqual(ids, comments(51, 200).map((e) => e.cid));
    assert.strictEqual(new Set(ids).size, ids.length, 'nothing twice');
    // an answer for a part already put in (a late second answer) changes nothing
    p.pending[0].answer({ ok: true, before: 151, timeline: comments(101, 150), more: { n: 100, before: 101 } });
    assert.strictEqual(res.timeline.length, 150);
});

test('a link to an old comment (#issue-KEY?c=12): read down to it, then it is shown and marked', () => {
    const p = makePage({ hash: '#issue-PJ-7?c=12' });
    const res = { issue: { id: 7 }, timeline: comments(951, 1000), more: { n: 950, before: 951 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    assert.strictEqual(p.calls.json.length, 1, 'the comment is not on the screen: it is asked for');
    assert.deepStrictEqual(p.calls.json[0].data, { before: '951', to: '12' });
    p.pending[0].answer({ ok: true, before: 951, timeline: comments(12, 950), more: { n: 11, before: 12 } });
    assert.ok(p.els['pp-c12'], 'the comment is on the screen');
    assert.ok(p.calls.hl.indexOf('pp-c12:hl') >= 0, 'marked');
    assert.ok(p.calls.scroll.indexOf('into:pp-c12') >= 0, 'scrolled to');
    assert.ok(p.els.colder, 'the earlier ones can still be read');
    assert.strictEqual(p.calls.render[p.calls.render.length - 1].quiet, false);
});

test('a link to a comment that is not found (deleted, another issue): asked once, no loop', () => {
    const p = makePage({ hash: '#issue-PJ-7?c=99999' });
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    assert.strictEqual(p.calls.json.length, 1);
    p.pending[0].answer({ ok: true, before: 51, timeline: comments(1, 50), more: null });
    p.fns.renderTimeline(res);
    assert.strictEqual(p.calls.json.length, 1, 'not asked again');
});

test('a link to a comment already on the screen asks nothing', () => {
    const p = makePage({ hash: '#issue-PJ-7?c=80' });
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    assert.strictEqual(p.calls.json.length, 0);
    assert.ok(p.calls.hl.indexOf('pp-c80:hl') >= 0);
});

test('a fresh copy of the issue (a comment posted): read again down to what the reader had opened', () => {
    const p = makePage();
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    p.fns.cmtOlder(res, null, 'more');
    p.pending[0].answer({ ok: true, before: 51, timeline: comments(11, 50), more: { n: 10, before: 11 } });
    // comment 101 posted: the answer is the latest 50 again (52..101)
    const fresh = { issue: { id: 7 }, timeline: comments(52, 101), more: { n: 51, before: 52 } };
    p.DET['7'] = fresh;
    p.fns.renderTimeline(fresh);
    assert.strictEqual(p.calls.json.length, 2);
    assert.deepStrictEqual(p.calls.json[1].data, { before: '52', to: '11' });
    p.pending[1].answer({ ok: true, before: 52, timeline: comments(11, 51), more: { n: 10, before: 11 } });
    assert.deepStrictEqual(fresh.timeline.map((e) => e.cid), comments(11, 101).map((e) => e.cid), 'no gap, nothing twice');
    // another issue opened: nothing of this one is read for it
    const other = { issue: { id: 8 }, timeline: comments(1, 50), more: { n: 10, before: 1 } };
    p.currentIssue = 8;
    p.DET['8'] = other;
    p.fns.renderTimeline(other);
    assert.strictEqual(p.calls.json.length, 2);
});

test('an answer for an issue no longer on the screen is kept, not drawn', () => {
    const p = makePage();
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.cmtOlder(res, null, 'more');
    p.currentIssue = 8;
    const renders = p.calls.render.length;
    p.pending[0].answer({ ok: true, before: 51, timeline: comments(1, 50), more: null });
    assert.strictEqual(p.calls.render.length, renders, 'not drawn over the other issue');
    assert.strictEqual(res.timeline.length, 100, 'kept in the issue\'s copy');
});

test('a failed read: the link is back, the reader is told (not for the reading again)', () => {
    const p = makePage();
    const res = { issue: { id: 7 }, timeline: comments(51, 100), more: { n: 50, before: 51 } };
    p.DET['7'] = res;
    p.fns.renderTimeline(res);
    p.fns.cmtOlder(res, null, 'more');
    p.pending[0].fail();
    assert.strictEqual(p.els.colder.textContent, '前のコメントをもっと見る（あと 50 件）');
    assert.deepStrictEqual(p.calls.toast, ['読めませんでした']);
    p.fns.cmtOlder(res, null, 'more');
    assert.strictEqual(p.calls.json.length, 2, 'can be pressed again');
    p.fns.OLDER.busy = null;
    p.fns.cmtOlder(res, 1, 'keep');
    p.pending[2].fail();
    assert.strictEqual(p.calls.toast.length, 1);
});

test('the number of comments on the screen is all of them (cmt_n), not the ones sent', () => {
    const src = functionSource(detail, 'renderTimeline');
    assert.ok(/typeof res\.cmt_n === 'number' \? res\.cmt_n :/.test(src), 'cmt_n');
    assert.ok(src.indexOf('cmtOlderLink(res) + rows.map') > 0, 'the link above the rows');
    assert.ok(src.indexOf('highlightLinkedComment(landingComment(res), res)') > 0);
    assert.ok(src.indexOf('cmtOlderKeep(res)') > 0);
});

test('確認待ち: a confirmation asked on an earlier comment (not sent) still counts (res.more.rv)', () => {
    const typeahead = read('typeahead.js');
    assert.ok(typeahead.indexOf('res.issue.my_rv = rvPending(res) || !!(res.more && res.more.rv);') > 0);
});

test('read receipts: reading earlier comments marks nothing; opening the issue still marks it read', () => {
    const p = makePage();
    const older = functionSource(detail, 'cmtOlder');
    assert.ok(older.indexOf('markRead') < 0, 'the earlier part marks nothing');
    // the issue opened marks it read, as before (renderDetail)
    assert.ok(/currentIssue = id;\s*markRead\(id, true\);/.test(functionSource(detail, 'renderDetail')));
    // the server's earlier part neither (no Star::markRead in it)
    const trait = fs.readFileSync(path.join(PM, 'PortalCommentPagingTrait.php'), 'utf8');
    assert.ok(trait.indexOf('markRead') < 0);
    assert.ok(trait.indexOf("'Cache-Control' => 'no-store, private'") > 0, 'the earlier part is not kept by the browser');
    assert.ok(p.calls.markRead.length === 0);
});

test('the words: in every language, and handed to the script', () => {
    const index = fs.readFileSync(path.join(PM, 'resources', 'views', 'index.blade.php'), 'utf8');
    ['cmt_older', 'cmt_older_fail', 'cmt_older_busy'].forEach((k) => {
        assert.ok(index.indexOf("'" + k + "'") > 0, k + ' handed to the script');
        fs.readdirSync(path.join(PM, 'resources', 'lang')).forEach((lg) => {
            const t = fs.readFileSync(path.join(PM, 'resources', 'lang', lg, 'pmportal.php'), 'utf8');
            const m = new RegExp("'" + k + "' => '([^']*)'").exec(t);
            assert.ok(m && m[1], k + ' in ' + lg);
            if (k === 'cmt_older') { assert.strictEqual((m[1].match(/%s/g) || []).length, 1, k + ' in ' + lg + ' has the number'); }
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
