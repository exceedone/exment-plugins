#!/usr/bin/env node
// ExmentPM: the list of a paged project asked of the server while its rows are being read
// (exment.pmportal.paged_issues). The server (PortalIssueQuery) must find the same rows, in the same order,
// as the page's own filter and sort find among all of them (list.js filteredIssues, sortCmp).
//
//   node project-management/tools/test-pm-paged-query.js          (PHP 8.2+ with intl and mbstring on the PATH, or PHP=...)
//
// The page's functions are read out of resources/js/src/ and run over a set of rows made here (statuses with
// copies, unknown values, people of one name, Japanese, full-width and mixed-case text, empty cells); for
// each of many conditions (every filter, every sort both ways) the page works out what it sends
// (pagedQuery), PHP runs PortalIssueQuery over the same rows (tools/pm-paged-query-run.php), and the ids
// in order must be the page's. Without PHP (a machine without it) that part is skipped; in CI it fails.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');
const { execFileSync } = require('child_process');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8').replace(/\r\n/g, '\n');
const core = read('core.js');
const errors = read('errors.js');
const list = read('list.js');

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').slice(0, 8).join('\n     '));
    }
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
// "var NAME = <literal>;" with its [...] or {...} (or up to the ; of one line)
function varSource(source, name) {
    const start = source.indexOf('var ' + name + ' =');
    assert.ok(start >= 0, 'var ' + name + ' is not in the source');
    const eq = source.indexOf('=', start);
    let i = eq + 1;
    while (source[i] === ' ') { i++; }
    if (source[i] !== '[' && source[i] !== '{') { return source.slice(start, source.indexOf(';', i) + 1); }
    let depth = 0;
    let quote = null;
    for (; i < source.length; i++) {
        const c = source[i];
        if (quote) {
            if (c === '\\') { i++; } else if (c === quote) { quote = null; }
            continue;
        }
        if (c === '\'' || c === '"') { quote = c; continue; }
        if (c === '[' || c === '{' || c === '(') { depth++; }
        if ((c === ']' || c === '}' || c === ')') && --depth === 0) { return source.slice(start, source.indexOf(';', i) + 1); }
    }
    throw new Error('var ' + name + ' does not end');
}

// The page's functions over a D, the conditions set through FILTER, SORT, TREE_ON and AR.
function load(D) {
    const body = [
        'var D = arguments[0]; var window = globalThis;',
        'var ST = {}; (D.statuses || []).forEach(function (s) { ST[s.k] = s; });',
        'var AR = { show: false, loaded: false }; var TREE_ON = false;',
        'var AT_DEFS = []; function atDefs() { return AT_DEFS; } function atFilterParse() { return {}; } function atRowMatch() { return true; }',
        ['own', 'stSame', 'stOwn', 'stKeys', 'unpackRows'].map((n) => functionSource(core, n)).join('\n'),
        ['isDone', 'user', 'daysTo', 'nowHM', 'dueOver'].map((n) => functionSource(errors, n)).join('\n'),
        varSource(list, 'FILTER'), varSource(list, 'FILTER_FIELDS'), varSource(list, 'QCHIPS'),
        varSource(list, 'SORT_DEF'), varSource(list, 'SORT'), varSource(list, 'COLL'),
        varSource(list, 'ST_NOT_DONE'),
        ['qchipTest', 'cmpText', 'metaRank', 'metaKeys', 'stRanks', 'msSortKey', 'difficulties', 'rlMatch', 'sortBlank', 'sortCmp',
            'finalDoneStatus', 'stMatch', 'fHas', 'filteredIssues', 'pagedRanks', 'pagedQuery', 'pagedOn', 'pagedTally'].map((n) => functionSource(list, n)).join('\n'),
        'var ST_RANK = stRanks();',
        varSource(list, 'SORT_COLS'),
        varSource(list, 'PAGED_SORTS'), varSource(list, 'PAGED_RANKED'), varSource(list, 'PAGED_NOBODY'), varSource(list, 'PAGED_PEOPLE'),
        'return { FILTER: FILTER, SORT: SORT, AR: AR, setTree: function (v) { TREE_ON = v; }, setAt: function (v) { AT_DEFS = v; },',
        '  filteredIssues: filteredIssues, pagedQuery: pagedQuery, unpackRows: unpackRows, SORT_COLS: SORT_COLS,',
        '  pagedTally: pagedTally, QCHIPS: QCHIPS, isDone: isDone, dueOver: dueOver, daysTo: daysTo };'
    ].join('\n');
    // eslint-disable-next-line no-new-func
    return new Function(body)(D);
}

// ---- the rows (as the server builds them: issueRowsWith, lean) ----
let seed = 20261220;
function rnd(n) { seed = (seed * 1103515245 + 12345) % 2147483648; return seed % n; }
function pick(a) { return a[rnd(a.length)]; }

const NAMES = ['未対応', '処理中', 'レビュー中', '処理済み', '完了'];
const statuses = [];
NAMES.forEach(function (name, n) {
    [10, 20].forEach(function (base) {
        const s = { k: String(base + n), l: name, c: '#888', done: n >= 3 };
        if (base === 20) { s.same = String(10 + n); }
        statuses.push(s);
    });
});
const D = {
    me: 3,
    today: '2027-03-10',
    tz_differs: true,
    now: '12:00',
    _at: Date.now(),
    statuses: statuses,
    types: { 1: { l: 'バグ', o: 2 }, 2: { l: 'タスク', o: 1 }, 3: { l: '要望', o: 3 }, 4: { l: 'その他' } },
    priorities: { 7: { l: '高', o: 1 }, 8: { l: '中', o: 2 }, 9: { l: '低', o: 3 } },
    milestones: {
        31: { l: 'v1.0', due: '2027-01-31' }, 32: { l: 'v1.1', due: '2027-02-28' }, 33: { l: 'v2.0', due: '' },
        34: { l: 'ベータ', due: '2027-01-31' }, 35: { l: 'v1.0', due: '2027-01-31' }
    },
    categories: { 41: '画面', 42: 'API', 43: 'api', 44: '', 45: 'ドキュメント', 46: 'がめん' },
    users: {
        1: { n: '管理者' }, 2: { n: '鈴木 一郎' }, 3: { n: 'Suzuki' }, 4: { n: 'suzuki' }, 5: { n: '佐藤' },
        6: { n: '鈴木 一郎' }, 7: { n: '' }, 8: { n: 'Ａｂｅ' }, 9: { n: 'abe' }, 10: { n: 'ｻﾄｳ' }
    },
    issues: []
};
const SUBJECTS = ['Issue ABC', 'issue abc', 'ＡＢＣ の課題', 'İstanbul office', 'Straße repair', 'STRASSE', '課題 テスト', 'かだい', 'カダイ',
    'ﾃｽﾄ ｶﾀｶﾅ', '📌 pin it', '', 'Ω omega', 'élan', 'Elan', 'zeta', '2 apples', '10 apples', '漢字の件名', 'Ⅻ roman'];
const users = Object.keys(D.users).map(Number).concat([99]);
const stKeys = statuses.map((s) => s.k).concat(['zz', '']);
const serverRows = [];
for (let id = 1; id <= 400; id++) {
    const people = (n) => { const out = []; for (let k = 0; k < n; k++) { const u = pick(users); if (out.indexOf(u) < 0) { out.push(u); } } return out; };
    const dd = rnd(5) ? '2027-03-' + String(5 + rnd(10)).padStart(2, '0') : null;
    serverRows.push({
        id: id,
        ik: rnd(4) ? '' : 'K' + id,
        subject: pick(SUBJECTS) + (rnd(2) ? ' ' + id : ''),
        sub: rnd(3) ? '' : pick(['second line', 'サブ', 'ABC sub', '']),
        rc: '',
        ty: pick(['1', '2', '3', '4', '', '77']),
        st: pick(stKeys),
        pr: pick(['7', '8', '9', '']),
        as: people(rnd(3)),
        ms: pick(['31', '32', '33', '34', '35', '', '99']),
        cat: rnd(3) ? [] : [pick(['41', '42', '43', '44', '45', '46', '88'])],
        sd: rnd(3) ? '2027-02-' + String(1 + rnd(20)).padStart(2, '0') : null,
        dd: dd,
        dt: dd && !rnd(3) ? pick(['09:00', '12:00', '18:30']) : '',
        stm: rnd(4) ? '' : '10:00',
        pg: rnd(4) ? rnd(6) * 20 : null,
        eh: null,
        ah: null,
        parent: null,
        ua: '2026-12-' + String(1 + rnd(28)).padStart(2, '0') + ' ' + String(rnd(24)).padStart(2, '0') + ':' + String(rnd(60)).padStart(2, '0') + ':00',
        by: rnd(5) ? pick(users) : null,
        sa: people(rnd(2)),
        mg: people(rnd(2)),
        rv: people(rnd(2)),
        df: pick(['', 'easy', 'normal', 'hard', 'odd']),
        nu: [],
        at: [],
        my_rv: !rnd(5),
        star: 0,
        my_star: false,
        my_watch: !rnd(4),
        my_fav: false,
        al: pick(['', '', 'P1.2', 'P1.10', 'p1.3', 'P2', 'Ｐ１']),
        unread: !rnd(3)
    });
}
const clientRows = JSON.parse(JSON.stringify(serverRows));
const page = load(D);
page.unpackRows({ issues: clientRows, row_pack: { defaults: {}, url: '/data/issue', key: 'PRJ' } });
D.issues = clientRows;

// ---- the conditions ----
const FILTERS = {
    st: ['', '!done', '10', '20', '13', '24', 'zz', 'nope'],
    q: ['', 'mine', 'overdue', 'soon', 'created', 'watch', 'unread', 'review', 'nope'],
    as: ['', '3', '2,6', '99', '7'],
    ty: ['', '1', '2,3', '77'],
    pr: ['', '7', '8,9'],
    ms: ['', '31', '33,35', '99'],
    cat: ['', '42', '43,44', '88'],
    rd: ['', 'unread', 'read'],
    rl: ['', 'sa:3', 'mg:2', 'rv:99', 'xx:1', 'nocolon'],
    df: ['', 'easy', 'odd'],
    kw: ['', 'abc', 'ＡＢＣ', 'istanbul', 'İstanbul', 'strasse', 'カ', 'prj-1', 'prj-10', 'issue', ' ', 'k1', '📌', 'élan', 'sub', '1']
};
const combos = [];
// every value of each filter alone, under the default sort
Object.keys(FILTERS).forEach(function (f) {
    FILTERS[f].forEach(function (v) { const c = { f: {}, by: 'dd', dir: 'asc' }; c.f[f] = v; combos.push(c); });
});
// every sort both ways, without filters and with a few
const sorts = list.match(/var PAGED_SORTS = \[([^\]]*)\]/)[1].split(',').map((s) => s.trim().replace(/'/g, ''));
sorts.forEach(function (by) {
    ['asc', 'desc'].forEach(function (dir) {
        combos.push({ f: {}, by: by, dir: dir });
        for (let k = 0; k < 6; k++) {
            const f = {};
            Object.keys(FILTERS).forEach(function (name) { if (!rnd(3)) { f[name] = pick(FILTERS[name]); } });
            combos.push({ f: f, by: by, dir: dir });
        }
    });
});

function setUp(c) {
    Object.keys(page.FILTER).forEach(function (k) { page.FILTER[k] = ''; });
    Object.keys(c.f).forEach(function (k) { page.FILTER[k] = c.f[k]; });
    page.SORT.by = c.by;
    page.SORT.dir = c.dir;
}

test('the page sends the conditions of every combination (no tree, no archive shown, no custom attribute)', () => {
    combos.forEach(function (c) {
        setUp(c);
        const q = page.pagedQuery();
        assert.ok(q && typeof q === 'object', 'no conditions for ' + JSON.stringify(c));
        assert.ok(JSON.stringify(q).length < 8000, 'the conditions fit in an address');
    });
});

test('the tree, the archive shown and a custom attribute\'s filter stay on the page', () => {
    setUp({ f: {}, by: 'dd', dir: 'asc' });
    page.setTree(true);
    assert.strictEqual(page.pagedQuery(), null, 'tree');
    page.setTree(false);
    page.AR.show = true;
    assert.strictEqual(page.pagedQuery(), null, 'archive shown');
    page.AR.show = false;
    page.setAt([{ id: 1 }]);
    page.FILTER.at = '1:x';
    assert.strictEqual(page.pagedQuery(), null, 'custom attribute');
    page.setAt([]);
    page.FILTER.at = '';
    page.SORT.by = 'at5';
    assert.strictEqual(page.pagedQuery() === null || page.pagedQuery().by === 'dd', true, 'a column the server does not sort');
});

// ---- ほか▾ of the chips while the rows are read ----
const listBar = read('list-bar.js');
test('ほか▾ while the rows are read: its chips with the numbers of all the rows; the list is not drawn under the open menu', () => {
    const calls = [];
    let ctxOpen = false;
    let answer = null;
    const body = [
        'var D = arguments[0], calls = arguments[1], ctx = arguments[2], ans = arguments[3];',
        "var L = { f_mine: 'mine', q_created: 'created', q_overdue: 'overdue', q_soon: 'soon', q_watch: 'watch', q_unread: 'unread', q_review: 'review' };",
        "var FILTER = { q: '' }; var currentScreen = 'issues';",
        'var document = { getElementById: function (id) { return id === "pp-ctx" && ctx() ? {} : null; } };',
        'var setTimeout = function (f) { f(); };',
        'function alive() { return true; } function isDone() { return false; } function dueOver() { return false; } function daysTo() { return 9; }',
        'function own(m, k) { return (m && Object.prototype.hasOwnProperty.call(m, k)) ? m[k] : undefined; }',
        'function renderIssues() { calls.push("list"); } function renderArchiveNote() { calls.push("note"); }',
        'function afterFilterChange() { calls.push("filter:" + FILTER.q); }',
        'function pagedListAnswer() { return ans(); }',
        'var PAGED = { later: false };',
        varSource(list, 'QCHIPS'), varSource(listBar, 'QCHIP_MORE'), varSource(listBar, 'QCHIP_COUNTS'),
        ['pagedOn', 'pagedTally', 'pagedRedraw', 'pagedMenuClosed'].map((n) => functionSource(list, n)).join('\n'),
        ['chipPlan', 'qchipMoreItems'].map((n) => functionSource(listBar, n)).join('\n'),
        // the chips' numbers as renderIssueFilters counts them
        'function counts() { QCHIP_COUNTS = {}; var t = pagedTally(); QCHIPS.forEach(function (c) { QCHIP_COUNTS[c.k] = t && own(t.chips, c.k) !== undefined ? t.chips[c.k] : (D.issues || []).filter(c.t).length; }); }',
        'return { counts: counts, more: qchipMoreItems, redraw: pagedRedraw, closed: pagedMenuClosed, FILTER: FILTER };'
    ].join('\n');
    // 3 rows here, of 3,000: 自分が作成 is 1 of them, 1,999 of all
    const PD = { me: 3, light: false, issues: [{ id: 1, as: [], by: 3 }, { id: 2, as: [], by: 1 }, { id: 3, as: [], by: null }],
        paged: { total: 3000, sum: { chips: { mine: 10, created: 1999, watch: 0, unread: 52, review: 0 }, open: 1800, past: 0, near: {}, ms: {} } } };
    // eslint-disable-next-line no-new-func
    const m = new Function(body)(PD, calls, () => ctxOpen, () => answer);
    m.counts();
    const items = m.more();
    assert.strictEqual(items.length, 1, 'ほか▾ has 自分が作成');
    assert.strictEqual(items[0].l, 'created 1999', 'with the number of all the rows');
    // the menu open: a part and the server's answer do not draw the list (the note only)
    ctxOpen = true;
    m.redraw(false);
    m.redraw(true);
    assert.deepStrictEqual(calls, ['note', 'note']);
    // closed: drawn once; a chip of the menu sets the filter (asked of the server by renderIssues)
    ctxOpen = false;
    m.closed();
    assert.deepStrictEqual(calls, ['note', 'note', 'list']);
    items[0].f();
    assert.strictEqual(m.FILTER.q, 'created');
    assert.deepStrictEqual(calls.slice(-1), ['filter:created']);
    // a part under a list the server answers: the note only; the answer: the list
    calls.length = 0;
    answer = { rows: [] };
    m.redraw(false);
    m.redraw(true);
    answer = null;
    m.redraw(false);
    assert.deepStrictEqual(calls, ['note', 'list', 'list']);
});

test('a menu stays open when the row of its button is scrolled sideways to bring the button into view; other scrolls close it', () => {
    const rr = read('read-receipts.js');
    let closed = 0;
    const body = [
        'var document = arguments[0]; var onClose = arguments[1];',
        'function ctxClose() { onClose(); }',
        rr.match(/    var CTX_FROM = [^\n]*\n/)[0],
        ['ctxFrom', 'ctxScroll', 'ctxKeeps'].map((n) => functionSource(rr, n)).join('\n'),
        'return { from: ctxFrom, scroll: ctxScroll };'
    ].join('\n');
    const html = { scrollTop: 0, parentElement: null };
    const bodyEl = { scrollTop: 0, parentElement: html };
    const page = { scrollTop: 40, parentElement: bodyEl };
    const row = { scrollTop: 0, scrollLeft: 0, parentElement: page };
    const button = { parentElement: row };
    const list = { scrollTop: 0, parentElement: page };
    const doc = { body: bodyEl, documentElement: html };
    // eslint-disable-next-line no-new-func
    const m = new Function(body)(doc, () => { closed++; });
    m.from(button);
    row.scrollLeft = 369;
    m.scroll({ target: row });
    assert.strictEqual(closed, 0, 'the row brought into view sideways: open');
    m.scroll({ target: list });
    assert.strictEqual(closed, 1, 'the list scrolled: closed');
    m.scroll({ target: doc });
    assert.strictEqual(closed, 2, 'the page scrolled: closed');
    page.scrollTop = 80;
    m.scroll({ target: page });
    assert.strictEqual(closed, 3, 'a box around the button scrolled down: closed');
    m.from(null);
    m.scroll({ target: row });
    assert.strictEqual(closed, 4, 'a menu opened without its button: every scroll closes it');
});

// ---- the server's answers ----
const php = process.env.PHP || 'php';
let answer = null;
try {
    const queries = combos.map(function (c) { setUp(c); return page.pagedQuery(); });
    const out = execFileSync(php, [path.join(__dirname, 'pm-paged-query-run.php')], {
        input: JSON.stringify({
            rows: serverRows, prefix: 'PRJ', queries: queries,
            summary: { done: statuses.filter((s) => s.done).map((s) => s.k), me: String(D.me), today: D.today }
        }), maxBuffer: 64 * 1024 * 1024
    });
    answer = JSON.parse(String(out));
} catch (e) {
    if (process.env.CI) {
        failed++;
        console.log('FAIL PHP runs PortalIssueQuery\n     ' + String(e && e.message || e).split('\n').slice(0, 6).join('\n     '));
    } else {
        console.log('skip the server\'s answers (no PHP here: ' + String(e && e.message || e).split('\n')[0] + ')');
    }
}

if (answer) {
    test('PHP has intl and mbstring (the sort by subject and the keyword in small letters)', () => {
        assert.ok(answer.intl, 'intl');
        assert.ok(answer.mbstring, 'mbstring');
    });
    test('the server finds the page\'s rows in the page\'s order, for ' + combos.length + ' conditions', () => {
        let compared = 0;
        let nonEmpty = 0;
        const wrong = [];
        combos.forEach(function (c, n) {
            setUp(c);
            const want = page.filteredIssues().map((i) => i.id);
            const got = answer.results[n];
            if (got === null) { wrong.push('not answered: ' + JSON.stringify(c)); return; }
            compared++;
            if (want.length) { nonEmpty++; }
            if (JSON.stringify(got) !== JSON.stringify(want)) {
                let at = 0;
                while (at < want.length && got[at] === want[at]) { at++; }
                wrong.push(JSON.stringify(c) + ': ' + got.length + ' / ' + want.length + ' rows, first difference at ' + at + ': ' +
                    JSON.stringify(got.slice(at, at + 3)) + ' / ' + JSON.stringify(want.slice(at, at + 3)));
            }
        });
        assert.ok(wrong.length === 0, wrong.length + ' differ:\n     ' + wrong.slice(0, 8).join('\n     '));
        assert.ok(nonEmpty > combos.length / 2, 'most conditions match some rows (' + nonEmpty + ' of ' + compared + ')');
    });
    test('the numbers shown while the rows are read (chips, open, overdue, soon, milestones) are those of all the rows', () => {
        D.paged = { total: clientRows.length, first: 100, sum: answer.summary };
        const tally = page.pagedTally();
        assert.ok(tally, 'a tally');
        const rows = clientRows;
        const want = { chips: {} };
        page.QCHIPS.forEach(function (c) { want.chips[c.k] = rows.filter(c.t).length; });
        // as renderHome counts them (home.js)
        const open = rows.filter((i) => !page.isDone(i.st));
        want.open = open.length;
        want.overdue = open.filter((i) => page.dueOver(i)).length;
        want.soon = open.filter((i) => i.dd && !page.dueOver(i) && page.daysTo(i.dd) <= 3).length;
        want.ms = {};
        Object.keys(D.milestones).forEach(function (k) {
            const all = rows.filter((i) => i.ms === k);
            if (all.length) { want.ms[k] = [all.length, all.filter((i) => page.isDone(i.st)).length]; }
        });
        const got = { chips: tally.chips, open: tally.open, overdue: tally.overdue, soon: tally.soon, ms: {} };
        Object.keys(D.milestones).forEach(function (k) { if (tally.ms[k]) { got.ms[k] = tally.ms[k]; } });
        const norm = (o) => JSON.stringify(o, Object.keys(o).sort().concat(Object.keys(o.chips).sort(), Object.keys(o.ms).sort()));
        assert.strictEqual(norm(got), norm(want));
        assert.ok(want.overdue > 0 && want.soon > 0 && want.chips.soon > 0 && want.chips.mine > 0, 'the rows cover them: ' + JSON.stringify(want));
        delete D.paged;
    });
}

console.log(failed ? '\n' + failed + ' FAILED' : '\nall ok');
process.exit(failed ? 1 : 0);
