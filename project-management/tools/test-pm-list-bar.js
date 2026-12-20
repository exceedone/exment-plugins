#!/usr/bin/env node
// ExmentPM: the issue list's bar with fewer things at a glance (round 3 of the list).
//   ＋条件 (which filters stand in the row, the number on it), the conditions line
//   (its conditions from a filter, one taken off, すべて外す), the chips (0 left out,
//   自分が作成 in ほか▾), the saved conditions still holding every filter, 表示, the head.
//
//   node project-management/tools/test-pm-list-bar.js
//
// The functions are read out of resources/js/src/ and run with small stand-ins for
// what they use; the views and the stylesheet are read as text.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = path.join(PM, 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const view = (name) => fs.readFileSync(path.join(PM, 'resources', 'views', name), 'utf8');
const bar = read('list-bar.js');
const list = read('list.js');
const index = view('index.blade.php');
const style = view('style.blade.php');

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
// a top-level `var NAME = ...;` of a source (one statement)
function varSource(source, name) {
    const start = source.indexOf('var ' + name + ' =');
    assert.ok(start >= 0, 'var ' + name + ' is not in the source');
    let depth = 0;
    for (let i = start; i < source.length; i++) {
        const c = source[i];
        if (c === '[' || c === '{' || c === '(') { depth++; }
        if (c === ']' || c === '}' || c === ')') { depth--; }
        if (c === ';' && depth === 0) { return source.slice(start, i + 1); }
    }
    throw new Error('var ' + name + ' does not end');
}
function load(prelude, parts, names) {
    const body = prelude + '\n' + parts.join('\n') + '\nreturn {' + names.join(',') + '};';
    return new Function(body)();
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

const ATTR = read('attributes.js');
// what condTokens / condDrop / fbarPlan use, with a project of two custom attributes
const STUBS = `
    var D = { me: 7, users: { 7: { n: '野呂' }, 9: { n: '田中' } }, issues: [{}, {}, {}], project: { attributes: [
            { id: 12, l: '工程', t: 'select', o: ['設計', 'テスト'] }, { id: 31, l: '見積', t: 'number', o: [], d: 0, u: 'h' }] },
        types: { 1: { l: 'バグ' }, 2: { l: 'タスク' } }, priorities: { 3: { l: '高' } }, milestones: { 5: { l: 'v1.0' } }, categories: { 8: 'UI' } };
    var L = { f_not_done: '終わっていないもの', q_overdue: '期限切れ', q_created: '自分が作成', f_mine: '自分が担当', cond_kw: 'キーワード', f_as: '担当者', cond_me: '自分',
        f_ty: '種別', f_pr: '優先度', f_ms: 'マイルストーン', f_cat: 'カテゴリー', f_rd: '既読・未読', f_rd_unread: '未読', f_rd_read: '既読', f_rl: '役割',
        lbl_sub_assignees: '副担当者', lbl_managers: '管理者', lbl_reviewers: 'レビュアー', lbl_difficulty: '難易度', df_hard: '難しい',
        cond_sort: '並び順', col_up: '更新日時', col_alias: '別名', cond_cnt: ':n 件（全 :all 件）', cond_rm: '「:name」を外す', cond_clear: 'すべて外す' };
    var ST = { 1: { l: '未対応' } };
    var ST_NOT_DONE = '!done';
    var FILTER_FIELDS = ['st', 'q', 'as', 'ty', 'pr', 'ms', 'cat', 'rd', 'rl', 'df', 'at', 'kw'];
    var FILTER = { st: '', kw: '', as: '', ty: '', pr: '', ms: '', cat: '', rd: '', q: '', rl: '', df: '', at: '' };
    var SORT_DEF = { by: 'dd', dir: 'asc' };
    var SORT = { by: 'dd', dir: 'asc' };
    var OCOLS = [{ k: 'sa', l: 'lbl_sub_assignees' }, { k: 'mg', l: 'lbl_managers' }, { k: 'rv', l: 'lbl_reviewers' }, { k: 'df', l: 'lbl_difficulty' }];
    var QCHIPS = [{ k: 'mine', l: 'f_mine', i: 'fa-user-o' }, { k: 'overdue', l: 'q_overdue', i: 'x' }, { k: 'soon', l: 'q_soon', i: 'x' },
        { k: 'created', l: 'q_created', i: 'fa-pencil' }, { k: 'watch', l: 'q_watch', i: 'x' }];
    function own(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }
    function user(id) { return own(D.users, id) || { n: '?' }; }
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function sortActive() { return SORT.by !== SORT_DEF.by || SORT.dir !== SORT_DEF.dir; }
    function arCount() { return 0; }
    function pagedAll() { return (D.issues || []).length; }
    function anyFilter() { if (sortActive()) { return true; } return FILTER_FIELDS.some(function (k) { return FILTER[k] !== ''; }); }
    function atNumber(v) { return String(v); }
`;
const AT_FNS = ['atDefs', 'atDef', 'atEmpty', 'atChoice', 'atChoices', 'atText', 'atUserName', 'atFilterParse', 'atFilterString'];
const atParts = AT_FNS.filter((n) => ATTR.indexOf('function ' + n + '(') >= 0).map((n) => functionSource(ATTR, n));
function barEnv(extra) {
    return load(STUBS + (extra || ''), atParts.concat([varSource(bar, 'FBAR_MORE'), varSource(bar, 'QCHIP_MORE'),
        functionSource(bar, 'fbarPlan'), functionSource(bar, 'sortName'), functionSource(bar, 'atCondText'),
        functionSource(bar, 'condTokens'), functionSource(bar, 'condDrop'), functionSource(bar, 'chipPlan'),
        'function getF() { return FILTER; } function getS() { return SORT; } function setF(f) { Object.keys(f).forEach(function (k) { FILTER[k] = f[k]; }); } function setS(s) { SORT.by = s.by; SORT.dir = s.dir; }']),
    ['fbarPlan', 'condTokens', 'condDrop', 'chipPlan', 'getF', 'getS', 'setF', 'setS']);
}
const ALL = { ms: true, cat: true, rd: true, rl: true, df: true, at: true };

/* ---------------------------------------------- 1. ＋条件 ---------------- */
test('＋条件: the keyword, 担当者, 種別 and 優先度 stay in the row; the others wait behind ＋条件', () => {
    // the markup: the four first, then the wrap holding the others
    const row = index.slice(index.indexOf('<div class="bl-filters" id="pp-filters">'), index.indexOf('<span class="bl-fright">'));
    const menu = row.slice(row.indexOf('<div class="pp-fm-menu" id="pp-fm-menu"'));
    const outside = row.slice(0, row.indexOf('<span class="pp-fm-wrap" id="pp-fm-wrap">'));
    ['pp-f-kw', 'pp-f-as', 'pp-f-ty', 'pp-f-pr'].forEach((id) => {
        assert.ok(outside.indexOf('id="' + id + '"') > 0, id + ' in the row');
        assert.ok(menu.indexOf('id="' + id + '"') < 0, id + ' not in the menu');
    });
    ['pp-f-ms', 'pp-f-cat', 'pp-f-rd', 'pp-f-rl', 'pp-f-df', 'pp-f-at'].forEach((id) => assert.ok(menu.indexOf('id="' + id + '"') > 0, id + ' in ＋条件'));
    assert.strictEqual((index.match(/id="pp-f-at"/g) || []).length, 1, 'one box of the custom attributes');
    assert.ok(/aria-haspopup="true" aria-expanded="false" aria-controls="pp-fm-menu"/.test(index), 'the button says it opens a box');
    // the plugin's word for the custom attributes in their row
    assert.ok(ATTR.indexOf("lead.textContent = (L.lbl_custom_fields || T.section || '') + ':';") > 0, '追加の項目, not カスタム属性');
    const ja = fs.readFileSync(path.join(PM, 'resources', 'lang', 'ja', 'pmportal.php'), 'utf8');
    assert.ok(ja.indexOf("'lbl_custom_fields' => '追加の項目',") > 0);
});

test('＋条件: nothing in use - all wait in the menu, no number', () => {
    const f = barEnv();
    assert.deepStrictEqual(f.fbarPlan(f.getF(), ALL, 0), { out: [], menu: ['ms', 'cat', 'rd', 'rl', 'df', 'at'], n: 0 });
});

test('＋条件: one in use stands in the row; the number counts the ones in use (each custom attribute once)', () => {
    const f = barEnv();
    f.setF({ ms: '5', rd: 'unread', at: '{"12":"設計","31":["1","8"]}' });
    const plan = f.fbarPlan(f.getF(), ALL, 2);
    assert.deepStrictEqual(plan.out, ['ms', 'rd', 'at']);
    assert.deepStrictEqual(plan.menu, ['cat', 'rl', 'df']);
    assert.strictEqual(plan.n, 4, 'ms + rd + two attributes');
});

test('＋条件: a filter the project does not have is neither in the row nor in the menu', () => {
    const f = barEnv();
    f.setF({ df: 'hard' });
    const plan = f.fbarPlan(f.getF(), { ms: true, cat: true, rd: true, rl: false, df: false, at: false }, 0);
    assert.deepStrictEqual(plan, { out: [], menu: ['ms', 'cat', 'rd'], n: 0 });
});

test('＋条件: nothing moves while the box is open; a select is moved only when it is not in place', () => {
    const layout = functionSource(bar, 'fbarLayout');
    assert.ok(/if \(FBAR\.open\) \{ return; \}/.test(layout), 'laid out when it closes');
    assert.ok(/function fbarMenu\(open\)[\s\S]*fbarLayout\(\);/.test(bar), 'closing lays it out');
    assert.ok(/el\.parentNode === parent && el\.nextElementSibling === before/.test(functionSource(bar, 'fbarPut')));
    assert.ok(/renderAtFilters\(\);\s*\/\/[^\n]*\n\s*fbarLayout\(\);/.test(list), 'laid out on every drawing of the list');
    // the box stays open for the calendar of a date and the picker of several values
    assert.ok(bar.indexOf("t.closest('.pp-date-host, #pp-fpick')") > 0);
});

// A small stand-in for the elements fbarLayout moves.
function fakeDom() {
    const byId = {};
    function el(id, hidden) {
        const n = { id: id, hidden: !!hidden, parentNode: null, kids: [], classList: { on: {}, toggle(c, v) { this.on[c] = !!v; } }, textContent: '' };
        n.insertBefore = function (child, before) {
            if (child.parentNode) { child.parentNode.kids.splice(child.parentNode.kids.indexOf(child), 1); }
            const at = before ? n.kids.indexOf(before) : -1;
            if (at < 0) { n.kids.push(child); } else { n.kids.splice(at, 0, child); }
            child.parentNode = n;
            n.moves = (n.moves || 0) + 1;
            return child;
        };
        n.appendChild = (child) => n.insertBefore(child, null);
        Object.defineProperty(n, 'nextElementSibling', { get() { const p = n.parentNode; return p ? p.kids[p.kids.indexOf(n) + 1] || null : null; } });
        Object.defineProperty(n, 'previousElementSibling', { get() { const p = n.parentNode; return p ? p.kids[p.kids.indexOf(n) - 1] || null : null; } });
        Object.defineProperty(n, 'nextSibling', { get() { return n.nextElementSibling; } });
        if (id) { byId[id] = n; }
        return n;
    }
    const toolbar = el('toolbar');
    const row = el('pp-filters');
    toolbar.appendChild(row);
    ['pp-f-kw', 'pp-f-as', 'pp-f-ty', 'pp-f-pr'].forEach((id) => row.appendChild(el(id)));
    const wrap = el('pp-fm-wrap');
    row.appendChild(wrap);
    wrap.appendChild(el('pp-fm-btn'));
    wrap.appendChild(el('pp-fm-n'));
    const menu = el('pp-fm-menu', true);
    wrap.appendChild(menu);
    ['pp-f-ms', 'pp-f-cat', 'pp-f-rd'].forEach((id) => menu.appendChild(el(id)));
    menu.appendChild(el('pp-f-rl', true));
    menu.appendChild(el('pp-f-df'));
    menu.appendChild(el('pp-f-at'));
    row.appendChild(el('fright'));
    toolbar.appendChild(el('pp-xpj'));
    // the ids shown (a hidden one is not seen, wherever it is)
    return { byId, row, menu, wrap, toolbar, ids: (n) => n.kids.filter((k) => !k.hidden).map((k) => k.id) };
}
function layoutEnv(dom) {
    globalThis.__dom = dom;
    return load(STUBS + 'var document = { getElementById: function (id) { return globalThis.__dom.byId[id] || null; } };',
        atParts.concat([varSource(bar, 'FBAR_MORE'), 'var FBAR = { open: false };', functionSource(bar, 'fbarPlan'), functionSource(bar, 'fbarOffered'),
            functionSource(bar, 'fbarAtCount'), functionSource(bar, 'fbarPut'), functionSource(bar, 'fbarLayout'),
            'function setF(f) { Object.keys(f).forEach(function (k) { FILTER[k] = f[k]; }); } function setOpen(v) { FBAR.open = v; }']),
        ['fbarLayout', 'setF', 'setOpen']);
}

test('＋条件 on the page: a filter in use moves into the row before ＋条件, back into the box when cleared', () => {
    const dom = fakeDom();
    const f = layoutEnv(dom);
    f.fbarLayout();
    assert.deepStrictEqual(dom.ids(dom.row), ['pp-f-kw', 'pp-f-as', 'pp-f-ty', 'pp-f-pr', 'pp-fm-wrap', 'fright']);
    assert.deepStrictEqual(dom.ids(dom.menu), ['pp-f-ms', 'pp-f-cat', 'pp-f-rd', 'pp-f-df', 'pp-f-at'], 'the one not offered stays hidden in the box');
    assert.strictEqual(dom.byId['pp-fm-n'].textContent, '');
    f.setF({ cat: '8', ms: '5', at: '{"12":"設計"}' });
    f.fbarLayout();
    assert.deepStrictEqual(dom.ids(dom.row), ['pp-f-kw', 'pp-f-as', 'pp-f-ty', 'pp-f-pr', 'pp-f-ms', 'pp-f-cat', 'pp-fm-wrap', 'fright'], 'in the order of the bar');
    assert.deepStrictEqual(dom.ids(dom.toolbar), ['pp-filters', 'pp-f-at', 'pp-xpj'], 'the custom attributes on a line under the row');
    assert.deepStrictEqual(dom.ids(dom.menu), ['pp-f-rd', 'pp-f-df']);
    assert.strictEqual(dom.byId['pp-fm-n'].textContent, ' (3)');
    assert.strictEqual(dom.byId['pp-fm-btn'].classList.on.on, true);
    // drawn again with nothing changed: nothing is moved (a focused select keeps its focus)
    const moves = [dom.row.moves, dom.menu.moves, dom.toolbar.moves];
    f.fbarLayout();
    assert.deepStrictEqual([dom.row.moves, dom.menu.moves, dom.toolbar.moves], moves);
    // set while the box is open: nothing moves until it closes
    f.setF({ rd: 'unread' });
    f.setOpen(true);
    f.fbarLayout();
    assert.ok(dom.ids(dom.menu).indexOf('pp-f-rd') >= 0, 'still in the open box');
    assert.strictEqual(dom.byId['pp-fm-n'].textContent, ' (4)', 'the number follows at once');
    f.setOpen(false);
    f.fbarLayout();
    assert.ok(dom.ids(dom.row).indexOf('pp-f-rd') > 0);
    // cleared: back in the box, in their order
    f.setF({ cat: '', ms: '', rd: '', at: '' });
    f.fbarLayout();
    assert.deepStrictEqual(dom.ids(dom.row), ['pp-f-kw', 'pp-f-as', 'pp-f-ty', 'pp-f-pr', 'pp-fm-wrap', 'fright']);
    assert.deepStrictEqual(dom.ids(dom.menu), ['pp-f-ms', 'pp-f-cat', 'pp-f-rd', 'pp-f-df', 'pp-f-at']);
    assert.strictEqual(dom.wrap.hidden, false);
    delete globalThis.__dom;
});

test('＋条件 on the page: every other filter in use - no button left', () => {
    const dom = fakeDom();
    const f = layoutEnv(dom);
    f.setF({ ms: '5', cat: '8', rd: 'read', df: 'hard', at: '{"31":["1","2"]}' });
    f.fbarLayout();
    assert.strictEqual(dom.wrap.hidden, true);
    delete globalThis.__dom;
});

/* ---------------------------------------------- 3. the conditions line --- */
test('the conditions line: one condition each, in words', () => {
    const f = barEnv();
    f.setF({ st: '!done', q: 'overdue', kw: 'ログイン', as: '7,9', ty: '1', ms: '5', rd: 'unread', rl: 'sa:9', df: 'hard', at: '{"12":"設計","31":["1",""]}' });
    f.setS({ by: 'up', dir: 'desc' });
    const toks = f.condTokens();
    assert.deepStrictEqual(toks.map((t) => t.l), [
        '終わっていないもの', '期限切れ', 'キーワード: ログイン', '担当者: 自分、田中', '種別: バグ', 'マイルストーン: v1.0',
        '既読・未読: 未読', '副担当者: 田中', '難易度: 難しい', '工程: 設計', '見積: 1〜', '並び順: 更新日時 ↓']);
    assert.deepStrictEqual(toks.map((t) => t.k), ['st', 'q', 'kw', 'as', 'ty', 'ms', 'rd', 'rl', 'df', 'at', 'at', 'so']);
    assert.deepStrictEqual(toks.filter((t) => t.k === 'at').map((t) => t.sub), ['12', '31']);
});

test('the conditions line: a person the list does not know reads as the value, not "?"', () => {
    const f = barEnv();
    f.setF({ as: 'me', rl: 'sa:999' });
    const toks = f.condTokens();
    assert.deepStrictEqual(toks.map((t) => t.l), ['担当者: me', '副担当者: 999']);
});

test('the conditions line: nothing in use, nothing said', () => {
    const f = barEnv();
    assert.deepStrictEqual(f.condTokens(), []);
});

test('the conditions line: × takes one condition off and leaves the others', () => {
    const f = barEnv();
    f.setF({ st: '!done', as: '7', at: '{"12":"設計","31":["1","8"]}' });
    f.setS({ by: 'up', dir: 'desc' });
    let toks = f.condTokens();
    f.condDrop(toks.find((t) => t.k === 'as'));
    assert.strictEqual(f.getF().as, '');
    assert.strictEqual(f.getF().st, '!done');
    toks = f.condTokens();
    f.condDrop(toks.find((t) => t.k === 'at' && t.sub === '12'));
    assert.strictEqual(f.getF().at, '{"31":["1","8"]}', 'one custom attribute off, the other kept');
    f.condDrop(f.condTokens().find((t) => t.k === 'so'));
    assert.deepStrictEqual(f.getS(), { by: 'dd', dir: 'asc' }, 'the sort back to the default');
    f.condDrop(f.condTokens().find((t) => t.k === 'at'));
    assert.strictEqual(f.getF().at, '', 'the last attribute off: no filter left');
    assert.deepStrictEqual(f.condTokens().map((t) => t.k), ['st']);
});

test('the conditions line: drawn with the count, a × per condition and すべて外す', () => {
    const box = { innerHTML: '' };
    const f = load(STUBS + 'var document = { getElementById: function () { return globalThis.__box; } };',
        atParts.concat([functionSource(bar, 'sortName'), functionSource(bar, 'atCondText'), functionSource(bar, 'condTokens'),
            'var COND_TOKENS = [];', functionSource(bar, 'renderCond'), 'function setF(f) { Object.keys(f).forEach(function (k) { FILTER[k] = f[k]; }); }']),
        ['renderCond', 'setF']);
    globalThis.__box = box;
    f.setF({ st: '!done', as: '7' });
    f.renderCond(2);
    assert.ok(box.innerHTML.indexOf('<span class="pp-cond-n">2 件（全 3 件）</span>') === 0, 'the count first: ' + box.innerHTML);
    assert.ok(box.innerHTML.indexOf('<span class="pp-ctok">担当者: 自分<button type="button" class="x" data-ctok="1" title="「担当者: 自分」を外す" aria-label="「担当者: 自分」を外す">&times;</button></span>') > 0);
    assert.ok(/<button type="button" class="pp-cond-clear">すべて外す<\/button>$/.test(box.innerHTML));
    f.setF({ st: '', as: '' });
    f.renderCond(3);
    assert.strictEqual(box.innerHTML, '<span class="pp-cond-n">3 件（全 3 件）</span>', 'no condition: the count alone');
    delete globalThis.__box;
});

test('the conditions line: right above the table; すべて外す is the reset of 条件をクリア', () => {
    assert.ok(index.indexOf('id="pp-cond"') > index.indexOf('id="pp-bk-failed"') && index.indexOf('id="pp-cond"') < index.indexOf('<div class="bl-tablewrap">'));
    assert.ok(index.indexOf('id="pp-f-clear"') < 0, 'no second reset in the toolbar');
    const ev = read('events.js');
    const reset = functionSource(ev, 'filtersReset');
    assert.ok(/FILTER_FIELDS\.forEach\(function \(k\) \{ FILTER\[k\] = ''; \}\);/.test(reset) && /SORT\.by = SORT_DEF\.by;/.test(reset));
    assert.ok(/localStorage\.removeItem\(FILTER_KEY\); localStorage\.removeItem\(SORT_KEY\);/.test(reset), 'the default of the list goes with it, as before');
    assert.ok(/if \(t\.closest\('\.pp-cond-clear'\)\) \{ filtersReset\(\); return; \}/.test(bar));
    assert.ok(/\.pp-empty-clear'\)\) \{[\s\S]{0,120}filtersReset\(\);/.test(list), 'the empty list\'s button too');
    // after drawing the rows, with the number of rows that passed the filters
    assert.ok(/renderCond\(nMatched\);/.test(list));
});

test('すべて外す: every filter (the hidden ones too), the sort and the saved default go', () => {
    const store = { 'k.f': '{"ms":"5"}', 'k.s': '{"by":"up"}' };
    const f = load(STUBS + `
        var FILTER_KEY = 'k.f', SORT_KEY = 'k.s';
        var localStorage = { removeItem: function (k) { delete globalThis.__store[k]; } };
        var after = 0; function afterFilterChange() { after++; } function toast() {}
        function getF() { return FILTER; } function getS() { return SORT; } function setF(x) { Object.keys(x).forEach(function (k) { FILTER[k] = x[k]; }); }
        function afterN() { return after; }`, [functionSource(read('events.js'), 'filtersReset')], ['filtersReset', 'getF', 'getS', 'setF', 'afterN']);
    globalThis.__store = store;
    f.setF({ ms: '5', cat: '8', rd: 'read', rl: 'sa:9', df: 'hard', at: '{"12":"設計"}', kw: 'x', q: 'mine', st: '!done' });
    f.getS().by = 'up';
    f.filtersReset();
    assert.ok(Object.values(f.getF()).every((v) => v === ''), JSON.stringify(f.getF()));
    assert.deepStrictEqual(f.getS(), { by: 'dd', dir: 'asc' });
    assert.deepStrictEqual(store, {});
    assert.strictEqual(f.afterN(), 1);
    delete globalThis.__store;
});

/* ---------------------------------------------- 4. the chips ------------- */
test('the chips: one with nothing to show is left out, the one on always stands, 自分が作成 waits in ほか', () => {
    const f = barEnv();
    const counts = { mine: 4, overdue: 0, soon: 2, created: 3, watch: 0 };
    assert.deepStrictEqual(f.chipPlan(counts, ''), { row: ['mine', 'soon'], more: ['created'] });
    assert.deepStrictEqual(f.chipPlan(counts, 'overdue'), { row: ['mine', 'overdue', 'soon'], more: ['created'] }, 'on with 0: stays');
    assert.deepStrictEqual(f.chipPlan(counts, 'created'), { row: ['mine', 'soon', 'created'], more: [] }, 'on: out of ほか');
    assert.deepStrictEqual(f.chipPlan({ mine: 1, created: 0 }, ''), { row: ['mine'], more: [] }, 'nothing for ほか: no ほか');
    assert.ok(/class="bl-qchip pp-qmore" data-qmore="1" aria-haspopup="true"/.test(list), 'ほか▾ among the chips');
    assert.ok(/data-qmore'\)\) \{[\s\S]{0,200}ctxOpen\(r\.left, r\.bottom \+ 2, qchipMoreItems\(\)(, b)?\);/.test(read('events.js')), 'opens as a menu');
});

/* ---------------------------------------------- saved conditions --------- */
test('saved conditions: saved and opened again with every filter, the ones behind ＋条件 too', () => {
    const store = {};
    const f = load(STUBS + `
        var SAVED_KEY = 'sf', SAVED_MAX = 20;
        var localStorage = { getItem: function (k) { return Object.prototype.hasOwnProperty.call(globalThis.__store, k) ? globalThis.__store[k] : null; },
            setItem: function (k, v) { globalThis.__store[k] = String(v); } };
        var input = { value: '' };
        var document = { getElementById: function (id) { return id === 'pp-sf-name' ? input : null; } };
        var SORT_COLS = { dd: {}, up: {} };
        function renderSaved() {} function toast() {} function sfMenu() {} function afterFilterChange() {}
        function name(n) { input.value = n; }
        function getF() { return FILTER; } function getS() { return SORT; } function setF(x) { Object.keys(x).forEach(function (k) { FILTER[k] = x[k]; }); }`,
    ['savedList', 'savedWrite', 'savedAdd', 'savedApply'].map((n) => functionSource(list, n)), ['savedAdd', 'savedApply', 'name', 'getF', 'getS', 'setF']);
    globalThis.__store = store;
    const want = { st: '!done', q: 'watch', kw: 'API', as: '7', ty: '1', pr: '3', ms: '5', cat: '8', rd: 'unread', rl: 'mg:9', df: 'hard', at: '{"12":"設計"}' };
    f.setF(want);
    f.getS().by = 'up'; f.getS().dir = 'desc';
    f.name('いつもの');
    f.savedAdd();
    f.setF({ st: '', q: '', kw: '', as: '', ty: '', pr: '', ms: '', cat: '', rd: '', rl: '', df: '', at: '' });
    f.getS().by = 'dd'; f.getS().dir = 'asc';
    f.savedApply(0);
    assert.deepStrictEqual(Object.assign({}, f.getF()), want);
    assert.deepStrictEqual(Object.assign({}, f.getS()), { by: 'up', dir: 'desc' });
    delete globalThis.__store;
});

/* ---------------------------------------------- 2. 表示 ------------------ */
test('表示: 親子で表示 (with すべて開く / すべて閉じる), 横に開く, 件名を折り返す and the columns in one menu', () => {
    const menu = index.slice(index.indexOf('<div class="pp-oc-menu" id="pp-oc-menu" hidden>'), index.indexOf('<span class="pp-sf-wrap">'));
    ['<input type="checkbox" id="pp-tree-btn">', 'id="pp-tree-open"', 'id="pp-tree-close"', '<span id="pp-open-switch"></span>',
        'id="pp-lv-wrap"', 'id="pp-oc-cols"'].forEach((s) => assert.ok(menu.indexOf(s) > 0, s + ' in 表示'));
    const fright = index.slice(index.indexOf('<span class="bl-fright">'), index.indexOf('<div class="pp-oc-menu"'));
    assert.ok(fright.indexOf('bl-treebtn') < 0, 'no tree button in the toolbar');
    assert.strictEqual((index.match(/id="pp-open-switch"/g) || []).length, 1, 'one place for 横に開く');
    // the box follows the tree, and the switch inside the menu is not drawn as a toolbar button
    assert.ok(/btn\.checked !== TREE_ON\) \{ btn\.checked = TREE_ON; \}/.test(functionSource(list, 'syncTreeControls')));
    assert.ok(style.indexOf('.pmportal #pp-issues .bl-fright .pp-oc-menu .pp-open-switch{display:flex;') > 0);
});

/* ---------------------------------------------- 5. the head, the rows ---- */
test('the head: ⓘ holds the dates, the manager and the note; the first five people then +N; ⟳ alone', () => {
    const home = read('home.js');
    const f = load(`
        var D = { users: {} }; for (var i = 1; i <= 8; i++) { D.users[i] = { n: 'u' + i }; }
        function own(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }
        function user(id) { return own(D.users, id) || { n: '?' }; }
        function esc(s) { return String(s); }
        function avlist(ids) { return ids.map(function (i) { return '[' + i + ']'; }).join(''); }`, [functionSource(home, 'headAvatars')], ['headAvatars']);
    assert.strictEqual(f.headAvatars([1, 2, 3], 5), '[1][2][3]');
    assert.strictEqual(f.headAvatars([1, 2, 3, 4, 5], 5), '[1][2][3][4][5]');
    assert.strictEqual(f.headAvatars([1, 2, 3, 4, 5, 6, 7, 8], 5), '[1][2][3][4][5]<span class="bl-av pp-av-more" title="u6、u7、u8" aria-label="u6、u7、u8">+3</span>');
    assert.ok(/class="bl-projmore" aria-expanded="false" aria-controls="pp-projmeta"/.test(home));
    assert.ok(/<i class="fa fa-refresh" aria-hidden="true"><\/i><span class="tx"> ' \+ esc\(L\.rf_button\) \+ '<\/span>/.test(home));
    // a wide screen: the meta in a box under ⓘ, the gear only at the right end of the tabs
    assert.ok(/\.bl-projhead:not\(\.info-open\) \.bl-projmeta\{display:none;\}/.test(style));
    assert.ok(/\.bl-projhead\.info-open \.bl-projmeta\{position:absolute;/.test(style));
    assert.ok(style.indexOf('.pmportal .bl-projttl .bl-projset{display:none;}') > 0);
    assert.ok(index.indexOf('class="bl-tab pp-tab-set" data-scr="settings"') > 0);
});

test('the hint about saved conditions is in the 保存した条件 menu', () => {
    const menu = index.slice(index.indexOf('<div class="pp-sf-menu" id="pp-sf-menu" hidden>'), index.indexOf('<div class="pp-sf-list"'));
    assert.ok(menu.indexOf('id="pp-hint-list"') > 0);
    assert.strictEqual((index.match(/id="pp-hint-list"/g) || []).length, 1);
    assert.ok(/hintShow\(box, 'saved', L\.hint_saved, '', null\);/.test(read('home.js')), 'no link to the menu it is in');
});

test('the rows: 「親 425 ›」 as a link, ★ on hover only (unless on), the unread dot says 未読', () => {
    assert.ok(list.indexOf("'<a class=\"parent\" href=\"#issue-' + esc(keyRef(par)) + '\" title=\"' + esc(L.lbl_parent + ': ' + par.key + ' ' + par.subject) + '\">'") > 0);
    assert.ok(list.indexOf("esc(String(L.parent_pfx || ':n').replace(':n', keyNum(par))) + ' ›</a>'") > 0);
    assert.ok(list.indexOf(' &gt;</span>') < 0, 'no "KEY >" any more');
    assert.ok(style.indexOf('.pmportal #pp-issues .bl-list tbody tr:not(:hover):not(:focus-within) .bl-star:not(.on):has(> .ct:empty){opacity:0;}') > 0);
    assert.ok(/@media \(hover:hover\)\{\s*\.pmportal #pp-issues \.bl-list tbody tr:not\(:hover\)/.test(style), 'a touch screen keeps it');
});

test('all-issues: the conditions line and 「親 425 ›」', () => {
    const all = view('all-issues.blade.php');
    assert.ok(all.indexOf('<div class="pp-a-cond" id="pp-a-cond"') > 0 && all.indexOf('id="pp-a-cond"') < all.indexOf('<div id="pp-a-list">'));
    assert.ok(/function load\(\) \{\s*var my = \+\+seq;\s*drawCond\(\);/.test(all), 'drawn with every load');
    const f = load("var L = { parent_pfx: '親 :n' };", [functionSource(all, 'paShort')], ['paShort']);
    assert.strictEqual(f.paShort({ key: 'EXMENT_CORE-430', pa: { k: 'EXMENT_CORE-425' } }), '親 425');
    assert.strictEqual(f.paShort({ key: 'WEB-3', pa: { k: 'EXMENT_CORE-425' } }), '親 EXMENT_CORE-425', 'of another project: the whole key');
    // its tokens: each filter in use, removable; すべて外す = 条件をクリア
    const g = load(`
        var L = { projects: 'プロジェクト', status: '状態', open: '未完了', due: '期限', due_today: '今日', fav_only: 'お気に入り', cond_kw: 'キーワード' };
        var D = { projects: [{ id: 1, k: 'A', n: 'Alpha' }], status: [{ l: '処理中' }] };
        var F = { pj: ['1'], as: [], st: ['_open', '処理中'], pr: [], ty: [], due: 'today', q: 'abc', fav: '1' };
        ` + varSource(all, 'FILTERS') + varSource(all, 'DUES'), [functionSource(all, 'condTokens')], ['condTokens']);
    assert.deepStrictEqual(g.condTokens().map((t) => t.l), ['プロジェクト: A Alpha', '状態: 未完了、処理中', '期限: 今日', 'お気に入り', 'キーワード: abc']);
    assert.ok(/function clearAll\(\) \{\s*F = \{ pj: \[\], as: \[\], st: \[\], pr: \[\], ty: \[\], due: '', q: '', fav: '', sort: 'due', dir: 'asc', page: 1 \};/.test(all));
    assert.ok(/foreach \(\['cond_label', 'cond_rm', 'cond_clear', 'cond_kw', 'parent_pfx'\] as \$k\)/.test(all));
});

/* ---------------------------------------------- the words ---------------- */
test('the new words: in every language, asked for by the view', () => {
    const keys = ['f_more', 'f_more_tip', 'q_more', 'cond_label', 'cond_cnt', 'cond_rm', 'cond_clear', 'cond_kw', 'cond_me', 'cond_sort', 'parent_pfx'];
    const langs = fs.readdirSync(path.join(PM, 'resources', 'lang'));
    assert.strictEqual(langs.length, 7);
    langs.forEach((l) => {
        const words = fs.readFileSync(path.join(PM, 'resources', 'lang', l, 'pmportal.php'), 'utf8');
        keys.forEach((k) => assert.ok(new RegExp("\\n    '" + k + "' => '[^']+',").test(words), l + ': ' + k));
        ['cond_cnt'].forEach((k) => assert.ok(new RegExp("'" + k + "' => '[^']*:n[^']*:all").test(words), l + ': ' + k + ' has :n and :all'));
        assert.ok(new RegExp("'parent_pfx' => '[^']*:n").test(words), l + ': parent_pfx has :n');
        assert.ok(new RegExp("'cond_rm' => '[^']*:name").test(words), l + ': cond_rm has :name');
    });
    const ask = index.slice(index.indexOf('transMany(['), index.indexOf(']);'));
    keys.forEach((k) => assert.ok(ask.indexOf("'" + k + "'") > 0, k + ' asked for'));
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\ntest-pm-list-bar: OK');
