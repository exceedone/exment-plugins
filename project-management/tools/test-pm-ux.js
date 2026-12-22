#!/usr/bin/env node
// ExmentPM: the screens made easier to use (the UX proposal, S and M items).
//
//   node project-management/tools/test-pm-ux.js
//
// Each block names the items it covers. The functions are read out of
// resources/js/src/ and run with small stand-ins for what they use; the
// stylesheet and the views are read as text.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = path.join(PM, 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const view = (name) => fs.readFileSync(path.join(PM, 'resources', 'views', name), 'utf8');
// the top bar: its view, and its script and style (cached assets since they left the view)
const topbarAll = () => [
    view('_topbar.blade.php'),
    fs.readFileSync(path.join(PM, 'resources', 'js', 'topbar.js'), 'utf8'),
    fs.readFileSync(path.join(PM, 'resources', 'css', 'topbar.css'), 'utf8'),
].join('\n');
const langJa = fs.readFileSync(path.join(PM, 'resources', 'lang', 'ja', 'pmportal.php'), 'utf8');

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
// Several functions of one source, run together over the given stand-ins.
function load(source, names, prelude) {
    const body = (prelude || '') + '\n' + names.map((n) => functionSource(source, n)).join('\n') +
        '\nreturn {' + names.join(',') + '};';
    return new Function(body)();
}
// A ja key's value, as the lang file has it.
function ja(key) {
    const m = new RegExp("'" + key + "' => '([^']*)'").exec(langJa);
    return m ? m[1] : undefined;
}

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.message || e).split('\n').join('\n     '));
    }
}

const detail = read('issue-detail.js');
const style = view('style.blade.php');
const index = view('index.blade.php');

/* ---------------------------------------------- UX-C: the issue screen -- */
const STUBS = `
    var D = { issue_cols: { assignees: 'as_col', priority: 'pr_col', milestone: 'ms_col', category: 'cat_col', start: 'sd_col',
        due: 'dd_col', due_time: 'dt_col', progress: 'pg_col', estimate: 'eh_col' }, issue_extra_on: { reviewers: 1, attributes: 1 },
        issue_extra_cols: { reviewers: 'rv_col', attributes: 'pm_attributes' }, urls: { projects: '/admin/plugins/exment_pm' },
        project: { name: 'Web <b>', manager: 1, attributes: [
            { id: 12, l: '工程', t: 'select', o: ['設計', 'テスト'], r: true, u: '', d: 0, mx: 0, s: true },
            { id: 31, l: '確認者', t: 'user', o: [], r: false, u: '', d: 0, mx: 0, s: false }] },
        today: '2026-11-30' };
    var L = { tab_issues: '課題', bc_root: 'プロジェクト管理', bc_label: 'here', lbl_reviewers: 'レビュアー', lbl_difficulty: '難易度' };
    var QF_ROLES = [['sa', 'sub_assignees', 'lbl_sub_assignees'], ['mg', 'managers', 'lbl_managers'], ['rv', 'reviewers', 'lbl_reviewers']];
    function own(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }
    function esc(s) { return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
    function qeCol(key) { return own(D.issue_cols, key) || (xOn(key) ? String(own(D.issue_extra_cols, key) || '') : '') || ''; }
    function xOn(role) { return !!(D.issue_extra_on && own(D.issue_extra_on, role)); }
    function qfPeople(ids) { return (ids || []).join(',') || '—'; }
    function crumbParents() { return ''; }
    function crumbAncestors() { return []; }
    function atEmpty(v) { return v === null || v === undefined || v === '' || (Array.isArray(v) && !v.length); }
    function atDefs() { return D.project.attributes; }
    function atDef(id) { return atDefs().filter(function (d) { return String(d.id) === String(id); })[0] || null; }
` + ['atQfDef', 'atQfValue'].map((n) => functionSource(read('attributes.js'), n)).join('\n');
const ux = load(detail, ['qfField', 'qfKeys', 'qfValue', 'qfDayFrom', 'propsShown', 'crumbs', 'qfRoleProps'], STUBS);

test('S19: the trail names the portal, the project and its issues, each a link', () => {
    const html = ux.crumbs({ key: 'WEB-1' });
    assert.ok(html.indexOf('href="/admin/plugins/exment_pm">プロジェクト管理</a>') > 0);
    assert.ok(html.indexOf('href="#home" title="Web &lt;b&gt;">Web &lt;b&gt;</a>') > 0, 'the project name is escaped, in full in its tooltip');
    assert.ok(html.indexOf('href="#issues">課題</a>') > 0);
    assert.ok(/aria-current="page">WEB-1</.test(html));
    assert.ok(functionSource(detail, 'buildDetail').indexOf('crumbs(i)') > 0, 'drawn above the issue');
    assert.ok(functionSource(detail, 'buildDetail').indexOf('bl-dback') < 0, 'no green back button on the issue');
    assert.ok(index.indexOf('bl-dback-foot') < 0, 'and none at its foot');
});

test('M1: only an editable issue and a column the table has get an editor', () => {
    const res = { editable: true };
    assert.strictEqual(ux.qfField('as', res), 'as');
    assert.strictEqual(ux.qfField('dd', res), 'dd');
    assert.strictEqual(ux.qfField('time', res), 'time');
    assert.strictEqual(ux.qfField('rv', res), 'rv', 'a role that is on');
    assert.strictEqual(ux.qfField('mg', res), '', 'a role that is off');
    assert.strictEqual(ux.qfField('st', res), '', 'the status goes through the comment');
    assert.strictEqual(ux.qfField('by', res), '');
    assert.strictEqual(ux.qfField('as', { editable: false }), '', 'not for somebody who may not edit');
    assert.deepStrictEqual(ux.qfKeys('dd'), ['dd', 'dt'], 'the due time with its date');
    assert.deepStrictEqual(ux.qfKeys('time'), ['eh', 'ah']);
    assert.deepStrictEqual(ux.qfKeys('pr'), ['pr']);
    // a custom attribute, the empty ones too, while the issue table has their column
    assert.strictEqual(ux.qfField('at12', res), 'at12');
    assert.strictEqual(ux.qfField('at31', res), 'at31');
    assert.strictEqual(ux.qfField('at99', res), '', 'an attribute the project does not show');
    assert.strictEqual(ux.qfField('at12', { editable: false }), '', 'not for somebody who may not edit');
    assert.deepStrictEqual(ux.qfKeys('at12'), ['at12']);
});

test('M1: a custom attribute without its column gets no editor', () => {
    const off = load(detail, ['qfField'], STUBS.replace("attributes: 1 }", "attributes: 0 }"));
    assert.strictEqual(off.qfField('at12', { editable: true }), '');
});

test('M1: the values as the widgets read them back', () => {
    assert.deepStrictEqual(ux.qfValue({ as: [3, 5] }, 'as'), ['3', '5']);
    assert.deepStrictEqual(ux.qfValue({}, 'cat'), []);
    assert.strictEqual(ux.qfValue({ pr: 2 }, 'pr'), '2');
    assert.strictEqual(ux.qfValue({ dd: null }, 'dd'), '');
    assert.strictEqual(ux.qfValue({ at: { 12: '設計' } }, 'at12'), '設計');
    assert.strictEqual(ux.qfValue({ at: {} }, 'at12'), '', 'empty');
    assert.deepStrictEqual(ux.qfValue({ at: { 31: [4, 5] } }, 'at31'), ['4', '5']);
    assert.deepStrictEqual(ux.qfValue({}, 'at31'), []);
});

test('M1: today, tomorrow and next week count from the server\'s today', () => {
    assert.strictEqual(ux.qfDayFrom(0), '2026-11-30');
    assert.strictEqual(ux.qfDayFrom(1), '2026-12-01');
    assert.strictEqual(ux.qfDayFrom(7), '2026-12-07');
});

test('S1: the info box keeps the top rows, drops the unset ones, lists what may be set', () => {
    const props = [
        ['st', 'S', '<span>open</span>', 'top'], ['as', 'A', '—', 'top'], ['dd', 'D', '—', 'top'], ['pr', 'P', '—', 'pr'],
        ['rv', 'R', '—', 'role'],
        ['ms', 'M', '—'], ['cat', 'C', 'Design'], ['sd', 'SD', '—'], ['rc', 'RC', '—'],
        ['time', 'T', '— h / — h'], ['pg', 'PG', '—'], ['by', 'BY', ''], ['notify', 'N', 'x'],
    ];
    const out = ux.propsShown(props, { pg: null }, { editable: true });
    const keys = out.rows.map((p) => p[0]);
    assert.deepStrictEqual(keys, ['st', 'as', 'dd', 'pr', 'rv', 'cat', 'time', 'notify']);
    assert.deepStrictEqual(out.unset.map((p) => p[0]), ['ms', 'sd', 'pg'], 'unset but editable: offered to set');
    assert.strictEqual(out.rest, 4, 'cat, time, notify and the list of unset ones');
    assert.strictEqual(out.phone, 2, 'the priority and the role');
    const ro = ux.propsShown(props, { pg: null }, { editable: false });
    assert.deepStrictEqual(ro.unset, [], 'nothing to set for a reader');
    // a progress of 0 is a value (the list says 0%): a row, not one of the fields to set
    const zero = ux.propsShown(props, { pg: 0 }, { editable: true });
    assert.ok(zero.rows.some((p) => p[0] === 'pg') && !zero.unset.some((p) => p[0] === 'pg'));
    assert.deepStrictEqual(ux.qfRoleProps({ rv: [4] }).map((p) => p[0] + ':' + p[3]), ['rv:role']);
});

test('S1: the info column from 1200px, the strip without its fields beside it', () => {
    assert.ok(/@media \(min-width:1200px\)\{\s*\.pmportal \.bl-detail\.pp-two\{display:grid/.test(style), 'two columns from 1200px');
    assert.ok(style.indexOf('@media (min-width:1800px){\n  .pmportal .bl-detail.pp-two') < 0, 'not from 1800px any more');
    assert.ok(style.indexOf('.pmportal .bl-detail.pp-two .bl-dsum [data-sum]{display:none;}') > 0);
    const b = functionSource(detail, 'buildDetail');
    ['st', 'pr', 'as', 'dd'].forEach((k) => assert.ok(b.indexOf('data-sum="' + k + '"') > 0, 'strip item ' + k));
    assert.ok(functionSource(detail, 'qfSummary').indexOf('data-sum="role"') > 0);
});

test('S2: a phone reads the comments right after the text, the side boxes folded', () => {
    assert.ok(/\.bl-detail > #pp-d-tlbox\{order:2;\}/.test(style));
    assert.ok(/\.bl-detail > #pp-d-side\{order:3;\}/.test(style));
    assert.ok(/stored === null && side && PHONE && PHONE\.matches/.test(detail), 'folded unless the reader opened one');
    assert.ok(index.indexOf('id="pp-d-propsum"') > 0 && index.indexOf('id="pp-d-relsum"') > 0, 'counts on the heads');
});

test('S17: the dock keeps the status open and folds the other fields', () => {
    const rq = functionSource(detail, 'renderQuickEdit');
    assert.ok(/getElementById\('pp-cmt-st'\)/.test(rq), 'the status row lives beside the comment');
    assert.ok(/if \(!same\) \{ qeFold\(false\); \}/.test(rq), 'closed for each new issue');
    assert.ok(/qeFold\(true\)/.test(rq), 'open again when carried work is in it');
    assert.ok(/pp-qe-due/.test(rq) && /pp-qe-dt/.test(rq), 'the due time beside the due date');
    assert.ok(index.indexOf('id="pp-cmt-st"') > 0 && index.indexOf('class="bl-boxhead pp-qe-toggle"') > 0);
    assert.strictEqual(ja('dock_edit'), 'ほかの項目も変える');
    assert.strictEqual(ja('box_props'), '課題の情報');
});

test('M1: a value saves through qeSaveFields, with an undo in the toast', () => {
    assert.ok(/qfApply\(issueId, changed, undo, /.test(functionSource(detail, 'qfOpen')));
    const apply = functionSource(detail, 'qfApply');
    assert.ok(/qeSaveFields\(issueId, changed, version\)/.test(apply));
    assert.ok(/label: L\.qf_undo/.test(apply) && /qfApply\(issueId, undo, null/.test(apply), 'undo writes the old values back');
    const toast = new Function('var toastTimer = null;' + functionSource(read('review-reactions.js'), 'toast') + '; return toast;')();
    const made = [];
    const el = { style: {}, children: [], appendChild(c) { this.children.push(c); } };
    global.document = {
        getElementById: () => el,
        createElement: () => { const b = { listeners: {}, addEventListener(t, f) { this.listeners[t] = f; } }; made.push(b); return b; },
        createTextNode: (t) => ({ text: t }),
        body: { appendChild() {} },
    };
    let ran = 0;
    global.setTimeout = () => 1;
    global.clearTimeout = () => {};
    toast('saved', false, { label: 'undo', run: () => { ran++; } });
    assert.strictEqual(made.length, 1);
    assert.strictEqual(made[0].textContent, 'undo');
    made[0].listeners.click();
    assert.strictEqual(ran, 1);
    assert.strictEqual(el.style.display, 'none', 'pressed: the toast goes');
    delete global.document;
});

test('a cold landing on an unread issue marks the newest comment of somebody else', () => {
    const f = load(detail, ['landingComment'], 'var D = { me: 1 }; var currentIssue = 7; var ppLandOn = "7";');
    const res = { timeline: [{ tp: 'cmt', cid: 3, by: 2 }, { tp: 'cmt', cid: 9, by: 1 }, { tp: 'chg', by: 2 }, { tp: 'cmt', cid: 5, by: 4 }] };
    assert.strictEqual(f.landingComment(res), 5, 'the newest not written by the reader');
    assert.strictEqual(f.landingComment(res), null, 'asked once');
    const g = load(detail, ['landingComment'], 'var D = { me: 1 }; var currentIssue = 7; var ppLandOn = "7";');
    assert.strictEqual(g.landingComment({ timeline: null }), null, 'not while the timeline is still loading');
    assert.strictEqual(g.landingComment(res), 5, '...which keeps it for the full answer');
    assert.ok(/bootRow && bootRow\.unread/.test(detail), 'only for an issue that was unread');
    assert.ok(/!\/\[\?&\]c=\/\.test\(PP_BOOT_HASH\)/.test(detail), 'not when a comment is named');
});

test('UX-C: every new ja key is defined', () => {
    ['bc_label', 'bc_root', 'qf_click', 'qf_unset', 'qf_undo', 'qf_undone', 'qf_today', 'qf_tomorrow', 'qf_next_week', 'qf_assign_me']
        .forEach((k) => {
            assert.ok(ja(k), k);
            assert.ok(index.indexOf("'" + k + "'") > 0, k + ' reaches the script');
        });
    assert.ok(langJa.indexOf('// UX-C') > 0);
});

/* ---------------------------------------------- UX-D: navigation ------- */
const topbar = topbarAll();
const settingsView = view('_settings.blade.php');

test('S3: the active tab is scrolled into the middle of a sideways row', () => {
    const row = { scrollWidth: 600, clientWidth: 300, scrollLeft: 0, querySelector: () => tab };
    const tab = { offsetLeft: 420, offsetWidth: 80 };
    const f = load(read('routing.js'), ['tabIntoView'], 'var document = { getElementById: function () { return row; } };'.replace('row', 'globalThis.__row'));
    globalThis.__row = row;
    f.tabIntoView();
    assert.strictEqual(row.scrollLeft, 300, 'clamped to the end of the row');
    tab.offsetLeft = 200;
    f.tabIntoView();
    assert.strictEqual(row.scrollLeft, 90, 'centred');
    row.scrollWidth = 300; row.scrollLeft = 5;
    f.tabIntoView();
    assert.strictEqual(row.scrollLeft, 5, 'a row that fits is left alone');
    assert.ok(/flex-wrap:nowrap;overflow-x:auto/.test(style), 'one row that scrolls on a phone');
    delete globalThis.__row;
});

test('S5: one 課題の追加, in the top bar; a adds to this project', () => {
    assert.ok(index.indexOf('bl-addissue') < 0, 'no second button in the tab row');
    assert.ok(/class="pp-top-addmain" href="#new"/.test(topbar), 'inside a project it opens the form at once');
    assert.ok(/\$topbarCurAdd \? ' split' : ''/.test(topbar), 'with ▾ for the others');
    assert.ok(/querySelector\('#pp-top \.pp-top-addmain'\)/.test(read('boot.js')), 'key a presses it');
});

test('S7, S8: 通知の受け取り方 with its own icon, 全体の設定, 使うタブ second', () => {
    // TOP-1: under the gear, with its own icon
    assert.ok(/<div class="pp-top-gh"><i class="fa fa-sliders"><\/i> \{\{ PortalDefinition::trans\('teams\.menu_title'\)/.test(topbar));
    assert.ok(/'menu' => '通知の受け取り方'/.test(langJa));
    assert.ok(/trans\('global_settings'\)/.test(topbar) && ja('global_settings') === '全体の設定');
    assert.ok(topbar.indexOf('>設定<') < 0 && topbar.indexOf('>すべて開く<') < 0, 'no Japanese written in the view');
    assert.strictEqual(ja('tab_features'), '使うタブ');
    const order = settingsView.slice(settingsView.indexOf("$setSections = [['basic'"), settingsView.indexOf("$setSections[] = ['people'"));
    assert.ok(order.indexOf("['features'") > 0, '使うタブ before 参加ユーザー');
    assert.ok(/data-scr="gantt"><i class="fa fa-align-left">/.test(index), 'the gantt tab no longer shares the sliders icon');
});

test('M2: a phone keeps the bar on one line; a desktop puts its right part on a second line rather than past the edge', () => {
    assert.ok(/class="pp-top-burger"/.test(topbar) && /class="pp-top-stgl"/.test(topbar));
    assert.ok(/\.pp-top \.pp-top-pjdd\{order:1;flex:1 1 0;min-width:0;\}/.test(topbar), 'the project shrinks before the row wraps');
    // from 761px nothing keeps the bar on one line when it does not fit (it ran past the edge, the buttons cut off)
    const barCss = topbar.slice(topbar.indexOf('.pp-top{'));
    assert.ok(/^\.pp-top\{[^}]*flex-wrap:wrap;/.test(barCss) && !/\.pp-top\{[^}]*flex-wrap:nowrap/.test(barCss), 'the bar wraps');
    assert.ok(/\.pp-top \.pp-top-right \.pp-top-search\{flex:1 1 110px;width:110px;min-width:110px;/.test(topbar), 'the search box gives up width first');
    const bar = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', '_topbar.blade.php'), 'utf8');
    const right = bar.slice(bar.indexOf('<div class="pp-top-right">'), bar.indexOf('</nav>'));
    ['pp-top-search', 'pp-top-quick', 'pp-top-addwrap', 'pp-top-gear', 'pp-top-upgrade'].forEach((c) => assert.ok(right.indexOf(c) > 0, c + ' is in the right part'));
    // one bell per screen: the portal's (its list), Exment's hidden inside the portal
    assert.ok(/\.main-header \.navbar-notify\{display:none !important;\}/.test(topbar), "Exment's bell hidden in the portal");
    assert.ok(/class="pp-top-menu pp-top-menu-r pp-top-notices" data-notices=/.test(topbar), "the portal's bell opens its list");
});

test('S4, M3: the project head on one line, the name opens the project list', () => {
    const home = read('home.js');
    assert.ok(/class="bl-projname pp-pjswitch"/.test(home));
    assert.ok(/window\.ppTopOpenProjects\(\)/.test(home) && /window\.ppTopOpenProjects = function/.test(topbar));
    assert.ok(/class="bl-projmore"/.test(home));
    assert.ok(/\.bl-projhead:not\(\.info-open\) \.bl-projmeta/.test(style));
    ['global_settings', 'top_menu', 'top_bell', 'add_other', 'pj_open_all', 'pj_close_all', 'pj_switch', 'proj_info'].forEach((k) => assert.ok(ja(k), k));
    assert.ok(langJa.indexOf('// UX-D') > 0);
});

/* ---------------------------------------------- UX-E: list, board ------ */
const listSrc = read('list.js');
const embeds = read('embeds.js');
const listView = view('list.blade.php');

test('S11, M7: a pencil in each editable cell; one press opens the double-click editor', () => {
    const f = load(listSrc, ['edPen'], 'var BULK_ON = true; var L = { ed_pen: "x" }; function esc(s) { return String(s); }');
    assert.ok(/class="pp-ed-pen"/.test(f.edPen()));
    const g = load(listSrc, ['edPen'], 'var BULK_ON = false; var L = {}; function esc(s) { return String(s); }');
    assert.strictEqual(g.edPen(), '', 'none for a reader');
    ['ty', 'st', 'pr', 'ms', 'cat', 'sd', 'dd'].forEach((k) => assert.ok(listSrc.split(String.fromCharCode(10)).some((l) => l.indexOf("edAttr('" + k + "')") >= 0 && l.indexOf('edPen()') > 0), k));
    assert.ok(/new MouseEvent\('dblclick'/.test(listSrc), 'the pencil hands over to the existing editor');
    assert.ok(/id="pp-ed-hint" hidden/.test(index) && /pmportal\.edhint/.test(listSrc), 'the hint is shown once');
});

test('S18: 自分が担当, with the way to every project', () => {
    assert.strictEqual(ja('f_mine'), '自分が担当');
    assert.ok(/'card_mine' => '自分が担当 :count'/.test(langJa));
    const f = load(listSrc, ['mineAllLink'], 'var FILTER = { q: "mine" }; var D = { urls: { projects: "/pm" } }; var L = { mine_all: "all" }; function esc(s) { return String(s); }');
    assert.ok(/href="\/pm"/.test(f.mineAllLink()));
    const g = load(listSrc, ['mineAllLink'], 'var FILTER = { q: "" }; var D = { urls: { projects: "/pm" } }; var L = {}; function esc(s) { return String(s); }');
    assert.strictEqual(g.mineAllLink(), '', 'only while 自分が担当 is on');
});

test('S9, M4: board aids - sideways buttons, the quick add on hover, a phone column at a time', () => {
    assert.ok(/if \(kind === 'board'\) \{ kbWatch\(host\); \}/.test(embeds));
    const f = load(embeds, ['kbCols'], 'function own(o, k) { return Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }');
    const col = (id, title, n) => ({ getAttribute: () => id, querySelector: (q) => (q === '.kb-col-count' ? { textContent: String(n) } : { textContent: title }) });
    const scroll = { querySelectorAll: () => [col('1', '未対応', 2), col('2', '処理中', 0), col('1', '未対応', 3)] };
    assert.deepStrictEqual(f.kbCols(scroll).map((c) => c.id + ':' + c.l + ':' + c.n), ['1:未対応:5', '2:処理中:0'], 'one chip per status, counted over the lanes');
    assert.ok(/\.kb-col:not\(:hover\):not\(:focus-within\) \.kb-quickadd\{opacity:0;\}/.test(style));
    assert.ok(/scroll-snap-type:x mandatory/.test(style) && /\.pp-kb-wrap \.kb-col\{scroll-snap-align:start/.test(style), 'only inside the portal');
});

test('S10: a phone gantt says it scrolls and offers the list by due date', () => {
    assert.ok(/class="pp-gantt-hint"/.test(index));
    assert.ok(/href="#issues\?st=%21done&amp;so=dd&amp;sd=asc"/.test(index));
});

test('S12: the dashboard names fit, and each number says what it counts', () => {
    assert.ok(/\.pp-dash \.pp-pjlist \.cd\{flex:none;width:104px;/.test(listView));
    ['progress', 'open', 'overdue', 'mine'].forEach((k) => {
        assert.ok(listView.indexOf("trans('dash_help_" + k + "')") > 0, k);
        assert.ok(ja('dash_help_' + k), k);
    });
});

test('M8: the status menu offers every status and sends through the comment', () => {
    assert.ok(/postComment\(b\.getAttribute\('data-st'\)\)/.test(functionSource(detail, 'stMenuOpen')));
    assert.ok(/stBtn\(i, res\)/.test(functionSource(detail, 'buildDetail')));
    assert.ok(/k === 's' && window\.ppStMenuFromKey/.test(read('boot.js')), 'key s');
    ['ed_hint', 'ed_pen', 'mine_all', 'gantt_hint', 'gantt_list', 'kb_prev', 'kb_next', 'kb_cols', 'st_menu'].forEach((k) => {
        assert.ok(ja(k), k);
        assert.ok(index.indexOf("'" + k + "'") > 0, k + ' reaches the script');
    });
    assert.ok(langJa.indexOf('// UX-E') > 0);
});

/* ---------------------------------------------- UX-F: labels, colors -- */
const boot = read('boot.js');
const home = read('home.js');

test('S13: one word for one thing (ja)', () => {
    const want = { add_issue: '課題を追加', col_dd: '期限', lbl_author: '作成者', submit: '送信', rf_button: '最新にする', col_up: '更新日時',
        cmt_save: '保存', tab_settings: 'プロジェクトの設定', issue_more: 'ほかの操作', ned_more: 'ほかの項目', box_timeline: 'コメントと履歴',
        to_comments: 'コメント', notify_to: '知らせる人', reads: '読んだ人', lbl_eh: '予定時間 / 実績時間',
        stat_overdue: '期限切れ' };
    Object.keys(want).forEach((k) => assert.strictEqual(ja(k), want[k], k));
    const listView2 = view('list.blade.php');
    ['ドラッグで並べ替え', 'メニューを開く', '>すべて開く<', "'開く' : '閉じる'"].forEach((w) => assert.ok(listView2.indexOf(w) < 0 && topbar.indexOf(w) < 0, w + ' is in lang now'));
});

test('S14, M9: the colours are variables, Exment Modern first, the green after', () => {
    assert.ok(/--bl-accent:var\(--exm-ui-accent,#4caf93\)/.test(style));
    assert.ok(/--bl-accent-d:var\(--exm-ui-accent-strong,#3d9a80\)/.test(style));
    ['style.blade.php', '_topbar.blade.php', 'list.blade.php', 'ranking.blade.php', 'settings.blade.php'].forEach((f) => {
        const src = view(f).replace(/var\(--[a-z-]+,#[0-9a-fA-F]{6}\)/g, '');
        assert.ok(!/#4ca[ef]93|#3d9a80|#2c6e5b|#bfe3d6|#f2f8f5/i.test(src), f + ' has no green of its own left');
    });
    assert.ok(/\.pmportal \.bl-dback\{[^}]*background:var\(--bl-box\)/.test(style), 'a way back is a grey button');
});

test('S16: ? lists the keys; j k o move and open in the list; [ ] e c on an issue', () => {
    assert.ok(/ev\.key !== '\?'/.test(boot) && /function keyHelp\(show\)/.test(boot));
    const f = load(boot, ['kbdRow'], `
        var hashes = []; var location = { set hash(v) { hashes.push(v); } };
        // the panel an issue opens in (src/panel.js): none on this page at first
        var PP_FRAME = false; var opened = [];
        function ppPanelOpenFromList(id) { if (!globalThis.__panel) { return false; } opened.push(id); return true; }
        ${functionSource(read('panel.js'), 'ppHashGo')}
        globalThis.__opened = opened;
        function issueHash(id) { return 'issue-' + id; }
        function row(id) { return { id: id, cls: {}, classList: { contains: function (c) { return !!this.o[c]; }, add: function (c) { this.o[c] = 1; }, remove: function (c) { delete this.o[c]; }, o: {} },
            getAttribute: function () { return id; }, scrollIntoView: function () {} }; }
        var rows = [row('1'), row('2'), row('3')];
        var document = { querySelectorAll: function () { return rows; } };
        globalThis.__rows = rows; globalThis.__hashes = hashes;`);
    assert.strictEqual(f.kbdRow(0), false, 'nothing marked: o does nothing');
    f.kbdRow(1); f.kbdRow(1);
    assert.ok(globalThis.__rows[1].classList.contains('pp-kbd-cur'));
    f.kbdRow(-1);
    assert.ok(globalThis.__rows[0].classList.contains('pp-kbd-cur'));
    f.kbdRow(-1);
    assert.ok(globalThis.__rows[0].classList.contains('pp-kbd-cur'), 'stays on the first');
    f.kbdRow(0);
    assert.deepStrictEqual(globalThis.__hashes, ['issue-1']);
    // with the panel on the page, o opens the issue over the list: the address is the panel's
    globalThis.__panel = true;
    f.kbdRow(0);
    assert.deepStrictEqual(globalThis.__opened, ['1']);
    assert.deepStrictEqual(globalThis.__hashes, ['issue-1'], 'no move to the issue screen');
    delete globalThis.__panel; delete globalThis.__opened;
    assert.ok(/'\[': '\.bl-inav a:first-child:not\(\.off\)'/.test(boot) && /k === 'c'/.test(boot));
    ['kh_title', 'kh_move', 'kh_updown', 'kh_open', 'kh_comment', 'kh_status', 'kh_prevnext'].forEach((k) => assert.ok(ja(k), k));
    delete globalThis.__rows; delete globalThis.__hashes;
});

test('S15, M5: 「最近の更新」 is read after the page, ten at a time', () => {
    assert.ok(/\$feed = null;/.test(fs.readFileSync(path.join(PM, 'PmPortalController.php'), 'utf8')), 'not built with the page');
    assert.ok(fs.readFileSync(path.join(PM, 'PmPortalController.php'), 'utf8').indexOf('function buildFeed(') < 0);
    assert.ok(/"uri": "\{id\}\/feed", "function": "projectFeed"/.test(fs.readFileSync(path.join(PM, 'config.json'), 'utf8')));
    assert.ok(/public function projectFeed\(\$id\)/.test(fs.readFileSync(path.join(PM, 'PluginPage.php'), 'utf8')));
    const trait = fs.readFileSync(path.join(PM, 'PortalFeedTrait.php'), 'utf8');
    // the issues are named only for a project of few of them (FEED_IN_MAX), and one page is read at
    // a time (feedTake), never the ids of every match first (takeSorted: 9-33 s on ex1task, 1.13.1)
    assert.ok(/\$only = count\(\$issue_ids\) <= static::FEED_IN_MAX \? array_keys\(\$issue_ids\) : null;/.test(trait), 'issues named only for a small project');
    assert.ok(/if \(\$only !== null\) \{\s*\$q->whereIn\('revisionable_id', \$only\);/.test(trait), 'the issue history names the issues only behind the limit');
    assert.ok(!/takeSorted/.test(trait.replace(/\/\*\*[\s\S]*?\*\//g, '')), 'the feed reads one page at a time (feedTake)');
    assert.ok(/pmCached\('feed'/.test(trait));
    assert.ok(/params\.before = FEED\.next/.test(functionSource(home, 'feedLoad')));
    assert.ok(/Array\.isArray\(D\.feed\)/.test(functionSource(home, 'renderFeed')), 'an old payload with the feed still shows');
    assert.ok(/<details class="pp-fmore">/.test(listView), 'the dashboard shows ten, the rest behind もっと見る');
});

test('M10: empty project, empty filter result, first steps', () => {
    assert.ok(/id="pp-home-empty"/.test(index) && /function renderFirstSteps/.test(home));
    assert.ok(/pp-empty-clear/.test(listSrc) && /anyFilter\(\)/.test(listSrc));
    assert.ok(/id="pp-first"/.test(listView) && /pmportal\.firststeps/.test(listView));
    ['empty_issues', 'empty_filtered', 'first_steps', 'fs_add_issue', 'fs_invite', 'fs_new_project', 'empty_projects', 'f_clear_all'].forEach((k) => assert.ok(ja(k), k));
    assert.ok(langJa.indexOf('// UX-F') > 0);
});

/* ---------------------------------------------- UX-H: the form -------- */
test('M11: a new issue asks for who, by when and how urgent first; the rest folds and can be searched', () => {
    const form = read('form.js');
    const f = load(form, ['nedIssueLayout'], `
        var NED = { mode: 'create', table: 'pm_issue' };
        var D = { issue_table: 'pm_issue', issue_cols: { status: 'st', assignees: 'as', priority: 'pr', milestone: 'ms', category: 'cat', start: 'sd', due: 'dd', type: 'ty', parent: 'pa', estimate: 'eh' },
            issue_extra_cols: { due_time: 'dt' } };`);
    const lay = f.nedIssueLayout();
    assert.deepStrictEqual(lay.rows, [['as', 'dd'], ['pr', 'dt']]);
    assert.deepStrictEqual(lay.more.slice(0, 3), [['st', 'ms'], ['cat', null], ['sd', null]]);
    const g = load(form, ['nedIssueLayout'], `
        var NED = { mode: 'edit', table: 'pm_issue' };
        var D = { issue_table: 'pm_issue', issue_cols: { status: 'st', assignees: 'as', priority: 'pr', milestone: 'ms', due: 'dd' }, issue_extra_cols: {} };`);
    assert.deepStrictEqual(g.nedIssueLayout().rows[0], ['st', 'as'], 'the edit form keeps its rows');
    const fields = read('form-fields.js');
    assert.ok(/col && col\.required && !col\.readonly\) \{ slots\.grid\.appendChild\(fg\)/.test(fields), 'a required field is never folded');
    assert.ok(/className = 'pp-ne-more-find'/.test(fields) && ja('ned_more_find'));
});

test('S6: on a phone the form head wraps so 保存 stays on screen', () => {
    assert.ok(/\.pp-nedit \.pp-ne-head-top\{flex-wrap:wrap;/.test(style));
});

test('M12: who to tell - assignees and author first, then the recent picks, none switched on', () => {
    const f = load(detail, ['notifyOrder']);
    const order = f.notifyOrder({ as: [5], by: 7 }, [1, 2, 5, 7, 9], ['9', '2']);
    assert.deepStrictEqual(order, [5, 7, 9, 2, 1]);
    assert.ok(/notifyRecentSave\(notifyUsers\)/.test(read('writes.js')), 'the picks of a sent comment are remembered');
    assert.ok(/var on = keepNotify && keepNotify\.indexOf/.test(functionSource(detail, 'buildDetail')), 'nothing on by itself');
    assert.ok(langJa.indexOf('// UX-H') > 0);
});

test('FIX-1: phone menus of the list stay on screen, the key copy button on the row in focus', () => {
    assert.ok(/\.pmportal \.pp-sf-menu,\.pmportal \.pp-oc-menu\{left:0;right:auto;\}/.test(style));
    assert.ok(/@media \(hover:hover\)\{\s*\.pmportal #pp-issue-rows tr \.pp-ikcopy\{opacity:0;/.test(style));
});

test('TOP-1: 通知の受け取り方, 全体の設定 and マニュアル in one menu under the gear', () => {
    const gear = topbar.slice(topbar.indexOf('<div class="pp-top-dd pp-top-gear">'), topbar.indexOf('</nav>'));
    assert.ok(gear.length > 0);
    ['data-notify-by=', 'pp-notify-by', 'pp-top-mi pp-top-settings', 'pp-top-mi pp-top-manual'].forEach((c) => assert.ok(gear.indexOf(c) > 0, c));
    assert.ok(gear.indexOf('pp-notify-by') < gear.indexOf('pp-top-settings') && gear.indexOf('pp-top-settings') < gear.indexOf('pp-top-manual'));
    assert.ok(topbar.indexOf('pp-top-notifywrap') < 0, 'no second menu for the notices');
    assert.ok(/PortalDefinition::trans\('top_gear'\)/.test(gear) && ja('top_gear') && ja('top_gear_tip'));
    assert.ok(langJa.indexOf('// TOP-1') > 0);
});

test('LIST-1: the list\'s ⋯ menu holds the downloads and the bulk change', () => {
    assert.ok(/id="pp-f-csv"[^>]*hidden>/.test(index), 'the old download link is out of sight');
    assert.ok(/id="pp-l-more"/.test(index));
    const items = functionSource(listSrc, 'listMoreItems');
    ["exportIssues('xlsx', 'all')", "exportIssues('xlsx', 'screen')", "exportIssues('csv', 'all')", "exportIssues('csv', 'screen')", 'pp-chk-all'].forEach((c) => assert.ok(items.indexOf(c) > 0, c));
    ['l_more', 'l_more_tip', 'l_bulk_pick'].forEach((k) => { assert.ok(ja(k), k); assert.ok(index.indexOf("'" + k + "'") > 0, k); });
    assert.ok(langJa.indexOf('// LIST-1') > 0);
});

test('HELP-1: the ? box says what the buttons of this screen do', () => {
    const bootSrc = read('boot.js');
    const f = new Function("var L = { sh_issue_1: 'a', sh_issue_2: 'b', sh_title: 'T', sh_palette: 'P' }; function esc(s) { return String(s); } " +
        functionSource(bootSrc, 'screenHelpLines') + functionSource(bootSrc, 'screenHelpHtml') + 'return { lines: screenHelpLines, html: screenHelpHtml };')();
    assert.deepStrictEqual(f.lines('issue'), ['a', 'b']);
    assert.deepStrictEqual(f.lines('nothing'), []);
    assert.strictEqual(f.html('nothing'), '');
    assert.ok(f.html('issue').indexOf('<li>a</li><li>b</li>') > 0);
    assert.ok(/screenHelpHtml\(currentScreen\)/.test(functionSource(bootSrc, 'keyHelp')));
    assert.ok(/L\.sh_title/.test(read('palette.js')), 'in the palette too');
    ['home', 'issues', 'board', 'gantt', 'wiki', 'files', 'issue'].forEach((scr) => {
        assert.ok(ja('sh_' + scr + '_1'), scr);
        assert.ok(index.indexOf("'sh_" + scr + "_1'") > 0, scr + ' passed to the script');
    });
    assert.ok(langJa.indexOf('// HELP-1') > 0);
});

test('HELP-1 fix: the ? box and the palette start under the fixed header', () => {
    const bootSrc = read('boot.js');
    const safe = functionSource(bootSrc, 'ppTopSafe');
    assert.ok(/portal\.getBoundingClientRect\(\)\.top/.test(safe) && /\.main-header/.test(safe), 'below the top of the portal, or the header');
    const f = new Function('root', 'document', safe + 'return ppTopSafe();');
    const portal = { getBoundingClientRect: () => ({ top: 63 }) };
    const fakeRoot = { closest: () => portal };
    assert.strictEqual(f(fakeRoot, { querySelector: () => ({ getBoundingClientRect: () => ({ bottom: 50 }) }) }), 63);
    assert.strictEqual(f(fakeRoot, { querySelector: () => ({ getBoundingClientRect: () => ({ bottom: 100 }) }) }), 100);
    assert.strictEqual(f({ closest: () => ({ getBoundingClientRect: () => ({ top: -400 }) }) }, { querySelector: () => null }), 0, 'never above 0');
    assert.ok(/ppPlaceBox\(box\);/.test(functionSource(bootSrc, 'keyHelp')), 'the ? box');
    assert.ok(/ppPlaceBox\(box\);/.test(functionSource(read('palette.js'), 'palOpen')), 'the palette, the same helper');
    assert.ok(/addEventListener\('resize'/.test(functionSource(bootSrc, 'ppPlaceBox')));
    assert.ok(style.indexOf('.pmportal .pp-keyhelp{align-items:flex-start;padding:calc(var(--pp-top-safe, 0px) + 8px) 16px 16px;z-index:1100;}') > 0);
    assert.ok(style.indexOf('.pmportal .pp-keyhelp .in{max-height:calc(100vh - var(--pp-top-safe, 0px) - 24px);overflow:auto;}') > 0);
});

test('HINT-1: hints shown once, only where they fit', () => {
    const homeSrc = read('home.js');
    const f = new Function('var HINT_MANY_DUES = 10; var HINT_LONG_LIST = 50; var D = { me: 3 }; var store = {};' +
        'var localStorage = { getItem: function (k) { return store[k] || null; }, setItem: function (k, v) { store[k] = v; } };' +
        functionSource(homeSrc, 'hintKey') + functionSource(homeSrc, 'hintSeen') + functionSource(homeSrc, 'hintDone') + functionSource(homeSrc, 'hintWants') +
        'return { seen: hintSeen, done: hintDone, wants: hintWants };')();
    assert.ok(f.wants('remind', { reminderUrl: '/r', openWithDue: 10 }));
    assert.ok(!f.wants('remind', { reminderUrl: '', openWithDue: 99 }), 'no reminders on the site, or not the manager: no hint');
    assert.ok(!f.wants('remind', { reminderUrl: '/r', openWithDue: 9 }));
    assert.ok(f.wants('saved', { matched: 50, saved: 0 }));
    assert.ok(!f.wants('saved', { matched: 80, saved: 1 }), 'has a saved condition already');
    assert.ok(!f.seen('saved'));
    f.done('saved');
    assert.ok(f.seen('saved'), 'once');
    assert.ok(/hintHome\(\);/.test(functionSource(homeSrc, 'renderHome')));
    assert.ok(/hintList\(nMatched, savedList\(\)\.length\);/.test(functionSource(listSrc, 'renderIssues')));
    assert.ok(/data-reminder-url="\{\{ \$reminder_url \?\? '' \}\}"/.test(index));
    ['hint_remind', 'hint_remind_go', 'hint_saved', 'hint_saved_go'].forEach((k) => { assert.ok(ja(k), k); assert.ok(index.indexOf("'" + k + "'") > 0, k); });
    assert.ok(langJa.indexOf('// HINT-1') > 0);
});

test('HINT-1 fix: the list hint is above the table and its link opens 保存した条件', () => {
    assert.ok(index.indexOf('id="pp-hint-list"') < index.indexOf('id="pp-bulk"') && index.indexOf('id="pp-hint-list"') < index.indexOf('<table class="bl-list">'));
    const show = functionSource(read('home.js'), 'hintShow');
    assert.ok(/ev\.stopPropagation\(\);/.test(show) && /setTimeout\(go, 0\)/.test(show));
});

test('QE-SA / QE-ROLES: the dock changes 副担当者, 管理者, レビュアー and 難易度, where the table has them', () => {
    const qe = functionSource(detail, 'renderQuickEdit');
    assert.ok(/QF_ROLES\.forEach\(function \(r\) \{/.test(qe));
    assert.ok(/if \(!qeCol\(QE_COLS\[r\[0\]\]\)\) \{ return; \}/.test(qe), 'only where the column is there');
    assert.ok(/qeChips\(r\[0\], people, QE\.base\[r\[0\]\], named, true\)/.test(qe), 'the assignees picker');
    assert.ok(/if \(qeCol\(QE_COLS\.df\)\) \{\s*box\.appendChild\(qeRow\(L\.lbl_difficulty, qeSelect\('df'/.test(qe));
    assert.ok(qe.indexOf("qeChips('as'") < qe.indexOf('QF_ROLES.forEach') && qe.indexOf('QF_ROLES.forEach') < qe.indexOf("qeChips('cat'"), 'right under the assignees');
    assert.ok(/var QF_ROLES = \[\['sa', 'sub_assignees', 'lbl_sub_assignees'\], \['mg', 'managers', 'lbl_managers'\], \['rv', 'reviewers', 'lbl_reviewers'\]\];/.test(detail));
    assert.ok(/sa: 'sub_assignees', mg: 'managers', rv: 'reviewers', df: 'difficulty', nu: 'notified_users'/.test(detail), 'saved by the same column map');
    ['lbl_sub_assignees', 'lbl_managers', 'lbl_reviewers', 'lbl_difficulty'].forEach((k) => assert.ok(index.indexOf("'" + k + "'") > 0, k));
});

test('POS-1: one 課題の追加 in a project (its header row), the project settings at the right of the tabs', () => {
    const homeSrc = read('home.js');
    assert.ok(/pp-projadd" href="#new"/.test(homeSrc) && /CAN_ADD_ISSUE && !p\.archived/.test(homeSrc));
    assert.ok(/@if\(\(\$addable \|\| !\$open\) && \$topbarCur === null\)/.test(topbar), 'the top bar has none inside a project');
    assert.ok(/#pp-projhead \.pp-projadd/.test(read('boot.js')) && /#pp-projhead \.pp-projadd/.test(read('palette.js')), 'the a key and Ctrl+K');
    assert.ok(index.indexOf('pp-tab-set') > index.indexOf('data-scr="files"'), 'settings after the tabs, at the right end');
    assert.ok(index.indexOf('pp-jump') < 0 && index.indexOf('bl-tabsearch') < 0, 'no second search box in the tabs row (the keyword filter, and the bar search)');
    assert.strictEqual(ja('top_gear'), '全体の設定');
    assert.ok(ja('pos_add_tip') && langJa.indexOf('// POS-1') > 0);
    assert.ok(/プロジェクト名の行の右/.test(ja('sh_home_1')));
});

test('POS-1 fix: at 390 the name row stays one line', () => {
    assert.ok(style.indexOf('.pmportal .bl-projhead:not(.info-open):not(.note-open){flex-wrap:nowrap;gap:6px;}') > 0);
    assert.ok(style.indexOf('.pmportal .bl-projhead:not(.info-open):not(.note-open) .bl-projinfo{flex:1 1 0;min-width:0;}') > 0);
    assert.ok(/\.pp-projadd,\.pmportal \.bl-projhead \.bl-dback-proj\{flex:none;\}/.test(style));
});

test('BC-1: the parents in the trail above an issue', () => {
    const f = new Function("var L = { bc_hidden: '閲覧できない課題', bc_more: '…' }; function esc(s) { return String(s); } function issueHash(id) { return 'issue-' + id; }" +
        functionSource(detail, 'crumbParents') + 'return crumbParents;')();
    assert.strictEqual(f([]), '');
    const one = f([{ id: 3, key: 'WEB-3', s: '親', ok: true }]);
    assert.ok(one.indexOf('href="#issue-3"') > 0 && one.indexOf('title="WEB-3 親"') > 0 && one.indexOf('pp-crumb-anc last') > 0);
    const three = f([{ id: 1, key: 'WEB-1', s: 'a', ok: true }, { id: 2, ok: false }, { id: 3, key: 'WEB-3', s: 'c', ok: true }]);
    assert.ok(/pp-crumb-ancs folded/.test(three) && /pp-crumb-more/.test(three), 'more than two: the middle folds');
    assert.ok(three.indexOf('閲覧できない課題') > 0 && three.indexOf('href="#issue-2"') < 0, 'one the reader may not open: no link');
    const far = f([{ id: 7, key: 'OPS-7', s: 'far', ok: true, u: 'https://pm.example.invalid/pm/OPS#issue-OPS-7' }, { id: 3, key: 'WEB-3', s: 'near', ok: true }]);
    assert.ok(far.indexOf('href="https://pm.example.invalid/pm/OPS#issue-OPS-7"') > 0 && far.indexOf('href="#issue-7"') < 0, 'a parent in another project: its own page there');
    assert.ok(far.indexOf('href="#issue-3"') > 0, 'one of this project: as before');
    assert.ok(/crumbParents\(crumbAncestors\(i\)\)/.test(functionSource(detail, 'crumbs')));
    const ctl = fs.readFileSync(path.join(PM, 'PmPortalController.php'), 'utf8');
    assert.ok(/'anc' => \$ancestors\[intval\(\$issue->id\)\] \?\? \[\]/.test(ctl) && /function ancestorsOf\(/.test(ctl));
    assert.ok(ja('bc_hidden') && langJa.indexOf('// BC-1') > 0);
});

test('ROW-1: child rows are white, unread is ● + bold + edge, hover and ticked rows have their own colours', () => {
    assert.ok(!/tr\.pp-tkid td:first-child\{box-shadow:inset 3px/.test(style), 'no edge at the left of a child: that is the unread mark');
    assert.ok(!/tr\.pp-tkid(\.pp-td\d)? td\{background:/.test(style), 'a child row is not tinted (grey or accent)');
    assert.ok(/tr\.pp-tkid \.pp-tind\{background:linear-gradient\(var\(--bl-line\)/.test(style), 'the thin tree guide');
    assert.ok(!/tr\.pp-unread\{background:/.test(style) && !/tr\.pp-tkid\.pp-unread td\{background:/.test(style), 'unread has no tint');
    assert.ok(/tr\.pp-unread td\.sub::before\{content:"\\25CF";color:var\(--bl-unread\)/.test(style), 'the blue ●');
    assert.ok(/tr\.pp-unread td\.sub\{font-weight:700;\}/.test(style), 'bold');
    assert.ok(/tr\.pp-unread > td:first-child\{box-shadow:inset 3px 0 0 var\(--bl-unread\);\}/.test(style), 'the unread edge');
    assert.ok(/tbody tr:hover\{background:var\(--bl-row-hover\);\}/.test(style) && /--bl-row-hover:color-mix\(in srgb, var\(--bl-ink\) 5%, var\(--bl-box\)\)/.test(style), 'hover: a neutral grey from the PM colours');
    assert.ok(/tbody tr\.sel\{background:var\(--bl-row-sel\);\}/.test(style), 'a ticked row: its own colour');
    // round 3: the dot itself says it (a tooltip, and read out)
    assert.ok(/i\.unread \? '<span class="pp-udot" role="img" title="' \+ esc\(L\.row_unread\) \+ '" aria-label="' \+ esc\(L\.row_unread\)/.test(listSrc), 'said in words: its tooltip, and read out');
    assert.ok(ja('row_unread') && index.indexOf("'row_unread'") > 0);
});

test('the issue screen says "Back": one step of the history when that is where it was opened from, else the list', () => {
    const routing = read('routing.js');
    const make = (o) => new Function('o', `
        var PP_FRAME = !!o.frame; var D = { urls: { projects: 'https://pm.example.invalid/admin/plugins/exment_pm' } };
        var window = { history: { length: o.length }, ppPrevPm: o.prev };
        var history = window.history; var location = { host: 'pm.example.invalid' };
        var document = { referrer: o.referrer || '', createElement: function () { var a = { set href(v) { var u = v ? new URL(v) : null; a.host = u ? u.host : ''; a.pathname = u ? u.pathname : ''; } }; return a; } };
        var L = { back_btn: 'Back', back_list: 'Issues', back_tip: 'Back to %s' };
        function esc(s) { return String(s); } function backListQuery() { return ''; }
        ${functionSource(routing, 'ppCameFromPortal')}
        var BACK = { from: 'issues', flash: null, step: false, came: ppCameFromPortal() };
        ${functionSource(routing, 'backFrom')}
        ${functionSource(routing, 'backTarget')}
        ${functionSource(routing, 'backByHistory')}
        ${functionSource(routing, 'backButton')}
        return { BACK: BACK, by: backByHistory, button: backButton, left: window };`)(o);
    const P = 'https://pm.example.invalid/admin/plugins/exment_pm';
    // read whole: where it came from decides
    assert.strictEqual(make({ length: 3, referrer: P }).BACK.came, true, 'from the dashboard');
    assert.strictEqual(make({ length: 3, referrer: P + '/issues/assignees?as=3' }).BACK.came, true, 'from a list of the portal');
    assert.strictEqual(make({ length: 3, referrer: 'https://pm.example.invalid/admin/data/user' }).BACK.came, false, 'from the admin outside the portal');
    assert.strictEqual(make({ length: 3, referrer: 'https://pm.example.invalid/admin/plugins/exment_pmx' }).BACK.came, false, 'a path that only starts alike');
    assert.strictEqual(make({ length: 3, referrer: 'https://other.example.invalid/admin/plugins/exment_pm' }).BACK.came, false, 'another site');
    assert.strictEqual(make({ length: 3, referrer: '' }).BACK.came, false, 'an address typed, a bookmark');
    assert.strictEqual(make({ length: 1, referrer: P }).BACK.came, false, 'a new tab: nothing to go back to');
    assert.strictEqual(make({ length: 3, referrer: P, frame: true }).BACK.came, false, 'the frame of the panel');
    // through the admin's page loading: the page left says whether it was the portal's
    const viaPjax = make({ length: 3, prev: true });
    assert.strictEqual(viaPjax.BACK.came, true);
    assert.strictEqual(viaPjax.left.ppPrevPm, null, 'said once');
    assert.strictEqual(make({ length: 3, prev: false, referrer: P }).BACK.came, false, 'the page left was not of the portal');
    // the button
    const direct = make({ length: 3, referrer: '' });
    assert.ok(!direct.by() && /href="#issues" title="Back to Issues"/.test(direct.button('')) && /<span class="tx"> Back<\/span>/.test(direct.button('')), 'to the list, its tip says so');
    direct.BACK.step = true;
    assert.ok(direct.by() && /title="Back to Issues"/.test(direct.button('')), 'opened from the list of this page: a step back, to the list');
    const came = make({ length: 3, referrer: P });
    assert.ok(came.by() && /title="Back" aria-label="Back"/.test(came.button('')), 'from another page of the portal: just "Back"');
    // which state the screens leave
    const show = functionSource(routing, 'show');
    assert.ok(/if \(currentScreen !== null && currentScreen !== 'issue'\) \{ BACK\.step = true; BACK\.came = false; \}/.test(show), 'from a screen of this page');
    assert.ok(/else if \(currentScreen === 'issue'\) \{ BACK\.step = false; BACK\.came = false; \}/.test(show), 'on from the issue: the list again');
    assert.ok(/if \(!backByHistory\(\)\) \{ return; \}\s*ev\.preventDefault\(\);\s*history\.back\(\);/.test(routing));
    assert.ok(/back\.classList\.contains\('pp-wback'\) \|\| ev\.defaultPrevented \|\| ev\.button \|\| ev\.ctrlKey/.test(routing), 'a plain click only; the wiki has its own');
    ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'].forEach((lang) => {
        assert.ok(fs.readFileSync(path.join(PM, 'resources', 'lang', lang, 'pmportal.php'), 'utf8').indexOf("    'back_btn' => '") > 0, lang);
    });
    assert.ok(index.indexOf("'back_btn'") > 0);
});

test('BACK-1: an issue goes back where it was opened from', () => {
    const routing = read('routing.js');
    const f = new Function("var L = { back_list: '課題一覧', back_board: 'ボード', back_gantt: 'ガント', back_home: 'ホーム', back_tip: '%s に戻る' }; function backListQuery() { return ''; }" +
        functionSource(routing, 'backFrom') + functionSource(routing, 'backTarget') + 'return { from: backFrom, target: backTarget };')();
    assert.strictEqual(f.from('board'), 'board');
    assert.strictEqual(f.from('wiki'), 'issues', 'elsewhere: the list');
    assert.strictEqual(f.from(null), 'issues', 'opened from a link or another page: the list');
    assert.deepStrictEqual(f.target('gantt'), { hash: '#gantt', label: 'ガント', tip: 'ガント に戻る' });
    assert.strictEqual(f.target('issue').hash, '#issues');
    const show = functionSource(routing, 'show');
    assert.ok(/if \(scr === 'issue' && currentScreen !== 'issue'\) \{ BACK\.from = backFrom\(currentScreen\); \}/.test(show), 'kept across ‹ › between issues');
    assert.ok(/BACK\.flash = String\(currentIssue\)/.test(show));
    assert.ok(/if \(scr === 'issues'\) \{ backFlash\(\); \}/.test(show), 'the issue lit up in the list once it is on screen');
    assert.ok(/backButton\(''\) \+ crumbs\(i\)/.test(detail) && /backButton\('pp-dbar-back'\)/.test(detail), 'before the trail and in the bar on scroll');
    ['back_list', 'back_board', 'back_gantt', 'back_home', 'back_tip'].forEach((k) => { assert.ok(ja(k), k); assert.ok(index.indexOf("'" + k + "'") > 0, k); });
    assert.ok(langJa.indexOf('// BACK-1') > 0);
});

test('BACK-2: the back button is filled with the accent, darker on hover, a circle on a phone', () => {
    assert.ok(/\.pmportal \.pp-back,\.pmportal \.bl-btn-sub\.pp-back\{background:var\(--bl-accent-fill,var\(--bl-accent\)\);border:1px solid var\(--bl-accent-fill,var\(--bl-accent\)\);color:var\(--bl-on-accent\);/.test(style));
    assert.ok(/\.pp-back:hover,\.pmportal \.bl-btn-sub\.pp-back:hover\{background:var\(--bl-accent-fill-d,var\(--bl-accent-d\)\)/.test(style));
    assert.ok(/\.pp-back:focus-visible,\.pmportal \.bl-btn-sub\.pp-back:focus-visible\{outline:2px solid var\(--bl-accent-d\)/.test(style), 'a focus ring');
    assert.ok(/\.bl-btn-sub\.pp-back\{width:44px;height:44px;min-height:44px;padding:0;justify-content:center;border-radius:50%;\}/.test(style), 'a filled circle on a phone');
    assert.ok(/--bl-on-accent:var\(--exm-ui-on-accent,#fff\)/.test(style));
    assert.ok(/backButton\(''\) \+ crumbs\(i\)/.test(detail), 'left of the trail');
});

test('BACK-3: back to the list: the issue lit up, the last conditions after a reload, the ← on a phone', () => {
    const routing = read('routing.js');
    // (a) lit up when the list is shown again, not on its next render (going back does not render it)
    assert.ok(!/backFlash\(\);/.test(functionSource(listSrc, 'renderIssues')), 'not left waiting for a render');
    const show = functionSource(routing, 'show');
    assert.ok(show.indexOf('window.scrollTo(0, want);') < show.indexOf("if (scr === 'issues') { backFlash(); }"), 'after the scroll back to where the list was');
    // the row: lit up, and moved only when it is out of sight
    const rows = {};
    let scrolled = null;
    const mkRow = (top) => ({ cls: [], classList: { add(c) { this.o.cls.push(c); }, remove(c) { this.o.cls = this.o.cls.filter((x) => x !== c); } },
        getBoundingClientRect() { return { top: top, bottom: top + 30 }; }, scrollIntoView(o) { scrolled = o; } });
    rows.inView = mkRow(300); rows.inView.classList.o = rows.inView;
    rows.above = mkRow(10); rows.above.classList.o = rows.above;
    let pick = 'inView';
    const timers = [];
    const fb = new Function('BACK', 'document', 'window', 'setTimeout', 'ppStickTop', functionSource(routing, 'backFlash') + 'return backFlash;');
    const doc = { querySelector: (q) => { assert.ok(/tr\[data-issue="12"\]/.test(q), q); return rows[pick]; }, documentElement: { clientHeight: 800 } };
    const B = { flash: '12' };
    fb(B, doc, { innerHeight: 800 }, (fn) => timers.push(fn), () => 50)();
    assert.deepStrictEqual(rows.inView.cls, ['pp-back-flash']);
    assert.strictEqual(scrolled, null, 'in sight: not moved');
    assert.strictEqual(B.flash, null, 'once');
    timers[0]();
    assert.deepStrictEqual(rows.inView.cls, [], 'the light goes');
    pick = 'above'; B.flash = '12';
    fb(B, doc, { innerHeight: 800 }, (fn) => timers.push(fn), () => 50)();
    assert.deepStrictEqual(scrolled, { block: 'center' }, 'under the pinned header: brought to the middle');
    // (b) the last conditions, per person and per project
    assert.ok(/var LIST_LAST_KEY = userKey\('lq'\);/.test(listSrc));
    assert.ok(/listLastSave\(q\);/.test(functionSource(listSrc, 'filterToUrl')), 'saved whenever the list writes its address');
    const store = {};
    const ls = { getItem: (k) => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); } };
    const mk = (storage) => new Function('localStorage', "var LIST_LAST_KEY = 'pmportal.lq.u1.5'; var LIST_SEEN = false;" +
        functionSource(listSrc, 'listLastSave') + functionSource(listSrc, 'listLastQuery') + functionSource(routing, 'backListQuery') +
        'return { save: listLastSave, query: backListQuery, seen: function () { return LIST_SEEN; } };')(storage);
    let b = mk(ls);
    assert.strictEqual(b.query(), '', 'nothing kept: the list as before');
    b.save('st=3&so=pr&sd=desc&p=2');
    assert.strictEqual(store['pmportal.lq.u1.5'], 'st=3&so=pr&sd=desc&p=2');
    assert.strictEqual(b.query(), '', 'the list seen in this page: what is in memory');
    b = mk(ls);
    assert.strictEqual(b.query(), '?st=3&so=pr&sd=desc&p=2', 'a reload or a new tab: the last conditions');
    b.save('');
    b = mk(ls);
    assert.strictEqual(b.query(), '?p=1', 'left with no conditions: none, not the personal default');
    const broken = { getItem() { throw new Error('denied'); }, setItem() { throw new Error('denied'); } };
    b = mk(broken);
    assert.strictEqual(b.query(), '', 'storage refused: the list as before');
    b.save('st=1');
    assert.strictEqual(b.seen(), true);
    assert.ok(/hash: '#' \+ to \+ \(to === 'issues' \? backListQuery\(\) : ''\)/.test(functionSource(routing, 'backTarget')), 'only the list takes the conditions');
    // (c) the bar that stays on scroll is on a phone too, with the ← in it
    assert.ok(style.indexOf('@media (max-width:760px){.pmportal .pp-dbar{display:none !important;}}') < 0, 'not hidden on a phone');
    assert.ok(/\.pmportal \.pp-dbar \.bl-pill,\.pmportal \.pp-dbar \.pp-tocmt\{display:none;\}/.test(style), 'only the ←, the key and the title there');
    assert.ok(/\.pmportal \.pp-dbar\{height:52px;/.test(style), 'room for the 44px circle');
});


test('PHONE-2: the taps left under 44px on a phone, less height above the content, nothing on a wide screen', () => {
    // the block of a view that starts with the given comment, up to the end of its @media
    const block = (src, mark) => {
        const at = src.indexOf(mark);
        assert.ok(at >= 0, 'no block: ' + mark);
        const open = src.indexOf('{', src.indexOf('@media', at));
        let depth = 0;
        for (let i = open; i < src.length; i++) {
            if (src[i] === '{') { depth++; }
            if (src[i] === '}' && --depth === 0) { return src.slice(src.indexOf('@media', at), i + 1); }
        }
        throw new Error('the block does not end: ' + mark);
    };
    const s = block(style, '/* Phone polish 2:');
    assert.ok(s.startsWith('@media (max-width:760px){'), 'a phone only');
    const has = (re, why) => assert.ok(re.test(s), why);
    // the project head
    has(/\.bl-projhead\{padding-top:4px;padding-bottom:4px;margin-bottom:4px;\}/, 'a lower project head');
    has(/\.bl-tabs\{margin-bottom:4px;\}/, 'a smaller gap under the tabs');
    has(/\.pp-pjswitch\{min-height:44px;\}/, 'the project switcher');
    has(/\.pp-projadd\{min-width:44px;min-height:44px;/, '課題を追加');
    // the issue
    has(/\.bl-dhead \.bl-btn-main,\.pmportal \.bl-dhead \.bl-btn-sub\{[^}]*min-height:44px;/, 'the next status, 編集 and ⋯');
    has(/\.bl-dsum \.pp-st-btn\{min-height:44px;/, 'the status');
    has(/\.bl-inav a\{[^}]*min-width:44px;min-height:44px;/, 'previous and next');
    has(/\.bl-dhead \.pp-ikcopy\{[^}]*min-width:44px;min-height:44px;/, 'copy the key');
    has(/\.bl-dhead \.pp-al-set\{[^}]*min-width:44px;min-height:44px;/, 'the alias');
    has(/\.bl-dsum \.pp-tocmt\{[^}]*min-height:44px;\}/, 'コメント');
    has(/\.bl-dsum \.pp-dmode\{min-height:44px;\}/, 'かんたん');
    has(/\.bl-tlfilter button\{min-height:44px;/, 'すべて表示 / コメントのみ');
    // the comment sheet
    has(/\.bl-cmtdock \.bl-cmttools\{flex-wrap:nowrap;overflow-x:auto;/, 'the format buttons in one row');
    has(/\.bl-cmtdock \.bl-cmttools > button\{flex:none;min-width:44px;min-height:44px;/, 'the format buttons');
    has(/\.pp-md-tabs\{flex:none;position:sticky;right:0;/, '書く / プレビュー stay in view');
    has(/\.pp-md-tabs > button\{min-height:44px;/, '書く / プレビュー');
    has(/\.bl-cmtdock \.bl-qe-in\{height:44px;/, 'the status select');
    has(/\.pp-notify-mail\{min-height:44px;\}/, 'the notify boxes');
    has(/\.pp-notify-mail input\{width:20px;height:20px;\}/, 'the notify ticks');
    has(/\.bl-dockfoot \.bl-btn-main,\.pmportal \.bl-dockfoot \.bl-btn-sub\{min-height:44px;\}/, 'cancel and send');
    // the trail: one line, beside the ←
    has(/\.pp-backrow \.pp-crumbs\{[^}]*flex-wrap:nowrap;[^}]*overflow-x:auto;/, 'the trail in one line');
    has(/\.pp-backrow \.pp-crumbs a\{flex:0 1 auto;min-width:3em;max-width:11em;[^}]*min-height:44px;line-height:44px;[^}]*overflow:hidden;text-overflow:ellipsis;/, 'its links: they give way and end in "…", so the key stays in view');
    has(/\.pp-backrow \.pp-crumbs\{[^}]*padding-right:18px;\}/, 'room to scroll past the fade');
    has(/\.pp-backrow \.pp-crumbs,\.pmportal \.bl-pillrow\{\s*-webkit-mask-image:linear-gradient\(to right,#000 calc\(100% - 18px\),transparent\);mask-image:/, 'the right end fades: there is more');
    has(/\.bl-cmtform textarea\{font-size:16px;\}/, 'no iOS zoom on the comment box');
    // the project's list
    has(/\.bl-pillrow\{flex-wrap:nowrap;overflow-x:auto;/, 'the status tabs and chips in one row');
    has(/\.bl-pillrow\{[^}]*padding-right:18px;\}/, 'room to scroll past the fade');
    has(/\.bl-pillrow \.bl-sttab,\.pmportal \.bl-pillrow \.bl-qchip\{[^}]*min-height:44px;/, 'the status tabs and chips');
    has(/\.bl-filters > select,\.pmportal \.bl-filters > input,[^{]*\{min-height:44px;/, 'the keyword and the selects');
    // what is already there stays: the 44px ← circle (BACK-2) and the 52px bar (BACK-3)
    assert.ok(!/\.pp-back[,{]/.test(s) && !/\.pp-dbar/.test(s), 'the ← and the bar are left alone');
    assert.ok(/\.bl-btn-sub\.pp-back\{width:44px;height:44px;min-height:44px;/.test(style));
    // the top bar, the dashboard and all issues
    const top = topbarAll();
    const m2 = block(top, '/* M2: a phone keeps one line');
    assert.ok(/\/\* phone polish 2: [^*]*\*\/\s*\.pp-top\{margin-bottom:6px;\}/.test(m2), 'a smaller gap under the top bar, on a phone');
    assert.ok(/\.pp-top \.pp-top-search input\{font-size:16px;\}/.test(m2), 'no iOS zoom on the search box');
    const dash = block(view('list.blade.php'), '/* Phone polish 2:');
    assert.ok(dash.startsWith('@media (max-width:760px){'));
    assert.ok(/\.pp-dash \.pp-ph\{flex-wrap:wrap;/.test(dash), 'the panel heads wrap');
    assert.ok(/\.pp-dash \.pp-pjh\{height:auto;min-height:24px;/.test(dash), 'the captions grow');
    assert.ok(/\.pp-dash \.pp-pjlist \.mi\{width:40px;\}/.test(dash), '自分の担当 has room');
    const all = block(view('all-issues.blade.php'), '/* Phone polish 2:');
    assert.ok(all.startsWith('@media (max-width: 767px){'), 'the page\'s own break');
    assert.ok(/#pp-a-clear,\.pp-all #pp-a-save\{min-height:44px;/.test(all), '条件をクリア / 条件を保存');
    assert.ok(/\.pp-a-dl a\{white-space:normal;/.test(all), 'a long download name wraps');
    assert.ok(/td\.sub a::after\{content:"";position:absolute;inset:0;\}/.test(all) && /tbody tr\{position:relative;\}/.test(all), 'the whole row opens the issue');
    assert.ok(/\.pp-all \.pp-a-bar input\.q,\.pp-all \.pp-a-bar select,\.pp-all \.pp-a-pop input\[type=search\]\{font-size:16px;\}/.test(all), 'no iOS zoom on the keyword, the selects and the pickers');
});

test('A11Y: white text on the accent: a darker fill when the accent is too light (4.5:1)', () => {
    const topbarSrc = topbarAll();
    const f = new Function(['ppRgb', 'ppLum', 'ppContrast', 'ppAccentFill'].map((n) => functionSource(topbarSrc, n)).join('\n') +
        'return { rgb: ppRgb, contrast: ppContrast, fill: ppAccentFill };')();
    const white = [255, 255, 255];
    assert.deepStrictEqual(f.rgb('rgb(76, 175, 147)'), [76, 175, 147]);
    assert.deepStrictEqual(f.rgb('rgba(0, 0, 0, 0.5)'), [0, 0, 0]);
    assert.strictEqual(f.rgb('oklch(0.6 0.1 160)'), null, 'a colour it cannot read: left as it is');
    assert.ok(Math.abs(f.contrast([76, 175, 147], white) - 2.67) < 0.01, 'the classic green: 2.67:1');
    const g = f.fill([76, 175, 147], white);
    assert.ok(g, 'the classic green gets a darker fill');
    assert.ok(f.contrast(g.fill, white) >= 4.5, 'at least 4.5:1');
    assert.ok(f.contrast(g.fill, white) < 5.2, 'just dark enough: still the green');
    assert.ok(g.fill[1] > g.fill[0] && g.fill[1] > g.fill[2], 'still a green');
    assert.ok(f.contrast(g.hover, white) > f.contrast(g.fill, white), 'darker again under the pointer');
    ['#2563eb', '#b45309', '#008548', '#605ca8', '#d03b2b', '#334155'].forEach((hex) => {
        const c = [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
        assert.strictEqual(f.fill(c, white), null, hex + ' (Exment Modern) reads well: left as it is');
    });
    const dark = f.fill([120, 200, 255], [20, 20, 20]);
    assert.ok(dark === null || f.contrast(dark.fill, [20, 20, 20]) >= 4.5, 'dark text: lighter, not darker');
    const lightOnDark = f.fill([90, 90, 90], [20, 20, 20]);
    assert.ok(lightOnDark && f.contrast(lightOnDark.fill, [20, 20, 20]) >= 4.5 && lightOnDark.fill[0] > 90, 'dark text on a dull accent: mixed toward white');
    // only the buttons with text on the accent take the fill; with no script, the accent as before
    const F = 'var(--bl-accent-fill,var(--bl-accent))', FD = 'var(--bl-accent-fill-d,var(--bl-accent-d))';
    ['.pmportal .bl-btn-main{background:' + F, '.pmportal .bl-btn-main:hover:not([disabled]){background:' + FD,
        '.pmportal .bl-addissue{margin-left:auto;background:' + F, '.pmportal .bl-app .btn-primary{background:' + F,
        '.pmportal .bl-tlfilter button.on{background:' + F].forEach((r) => assert.ok(style.indexOf(r) >= 0, r));
    assert.ok(view('_settings.blade.php').indexOf('.pmportal .pp-set-btn.main{background:' + F) >= 0, '保存 in the settings');
    assert.ok(topbarSrc.indexOf('.pp-top .pp-top-addwrap>button{background:var(--bl-accent-fill,var(--bl-accent,') >= 0, '＋ 課題を追加');
    assert.ok(/--bl-accent-fill/.test(style) && !/--bl-accent-fill:/.test(style), 'set by the script only, so the fallback is the accent');
    assert.ok(/html\.setProperty\('--bl-accent-fill'/.test(functionSource(topbarSrc, 'ppAccentFit')), 'on the page');
    assert.ok(/\.pmportal \.bl-btn-sub:hover\{border-color:var\(--bl-accent\);/.test(style), 'other hovers and borders as they were');
});

test('PJAX: the top bar of a page swapped in by pjax is started (1.13.0-1.13.1 left it dead)', () => {
    // pjax does not run a script file it has read already: the file defines a boot the page runs
    const file = fs.readFileSync(path.join(PM, 'resources', 'js', 'topbar.js'), 'utf8');
    assert.ok(/^\(window\.PmTopbarBoot = function \(\) \{/m.test(file), 'the file runs as a named boot');
    assert.ok(/if \(!bar \|\| bar\.getAttribute\('data-pp-booted'\) === '1'\) \{ return; \}\s*bar\.setAttribute\('data-pp-booted', '1'\);/.test(file), 'once per bar');
    const view = fs.readFileSync(path.join(PM, 'resources', 'views', '_topbar.blade.php'), 'utf8');
    const src = view.indexOf("assetUrl('topbar_script')");
    const boot = view.indexOf('<script>if (window.PmTopbarBoot) { window.PmTopbarBoot(); }</script>');
    assert.ok(src > 0 && boot > src, 'the page starts its bar after the file');
    // and the portal itself, as before
    assert.ok(/window\.PmPortalBoot\(\)/.test(fs.readFileSync(path.join(PM, 'resources', 'views', 'index.blade.php'), 'utf8')));
});

test('BLADE: no "," inside @json( ... ) (Laravel cuts its argument at the commas)', () => {
    // Laravel's @json splits its argument at every ",": the 2nd part becomes the flags, the 3rd the
    // depth, the rest is dropped. #357 (an array of five items) broke every page with the top bar;
    // an array of two items "worked" but lost JSON_HEX_TAG (its 2nd item became the flags).
    // Make the value in @php and write @json($name), or json_encode(..., flags) in {!! !!}.
    const dir = path.join(PM, 'resources', 'views');
    const bad = [];
    fs.readdirSync(dir).filter((f) => f.endsWith('.blade.php')).forEach((f) => {
        const s = fs.readFileSync(path.join(dir, f), 'utf8');
        let at = s.indexOf('@json(');
        while (at >= 0) {
            let depth = 0;
            let j = at + 5;
            for (; j < s.length; j++) {
                if (s[j] === '(') { depth++; }
                else if (s[j] === ')') { depth--; if (depth === 0) { break; } }
            }
            const arg = s.slice(at + 6, j);
            // flags written on purpose (JSON_...) are the one use of a comma
            if (arg.indexOf(',') >= 0 && arg.indexOf('JSON_') < 0) {
                bad.push(f + ':' + s.slice(0, at).split('\n').length);
            }
            at = s.indexOf('@json(', j);
        }
    });
    assert.deepStrictEqual(bad, [], 'make the value in @php, then @json($name)');
    assert.ok(topbar.indexOf('@json($topbarData)') >= 0, 'the top bar sends its data made in @php');
});

test('LIST: the select-all box is named without a :count left in it; unread and late rows show both lines', () => {
    const box = index.match(/<input[^>]*id="pp-chk-all"[^>]*>/);
    assert.ok(box, 'the select-all box is in the list');
    const key = (box[0].match(/aria-label="\{\{ \$lang\['(\w+)'\] \}\}"/) || [])[1];
    assert.ok(key, 'the select-all box has a label from the words of the screen');
    fs.readdirSync(path.join(PM, 'resources', 'lang')).forEach((l) => {
        const words = fs.readFileSync(path.join(PM, 'resources', 'lang', l, 'pmportal.php'), 'utf8');
        const line = words.match(new RegExp("'" + key + "' => '([^']*)'"));
        assert.ok(line, l + ': ' + key + ' is there');
        assert.ok(line[1].indexOf(':') < 0, l + ': ' + key + ' has no placeholder (nothing fills it in a label)');
    });
    // a row both unread and late: the red edge alone hid the blue unread line
    ['.pmportal .bl-list tbody tr.pp-unread:has(.bl-due.over) > td:first-child',
        '.pmportal #pp-issues .bl-list tbody tr.pp-unread:has(.bl-due.over) > td:first-child'].forEach((sel) => {
        const at = style.lastIndexOf(sel + '{');
        assert.ok(at >= 0, sel + ' is styled');
        const rule = style.slice(at, style.indexOf('}', at));
        assert.ok(rule.indexOf('var(--bl-red)') >= 0 && rule.indexOf('var(--bl-unread)') >= 0, sel + ' draws both lines');
    });
    assert.ok(style.lastIndexOf('.pmportal #pp-issues .bl-list tbody tr.pp-unread:has(.bl-due.over)') >
        style.lastIndexOf('.pmportal #pp-issues .bl-list tbody tr:has(.bl-due.over) > td:first-child{'), 'the rule for both comes after the late one');
});

/* ---- the issue list, less space wasted (round 2) ---- */
const errorsSrc = read('errors.js');
test('round 2: dates without the year of this year, with any other', () => {
    const { dateShort } = load(errorsSrc, ['dateShort']);
    assert.strictEqual(dateShort('2026-12-11', '2026-12-11'), '12/11');
    assert.strictEqual(dateShort('2026-01-05', '2026-12-11'), '01/05');
    assert.strictEqual(dateShort('2027-01-05', '2026-12-11'), '2027/01/05', 'next year keeps its year');
    assert.strictEqual(dateShort('2025-12-31', '2026-01-01'), '2025/12/31', 'last year keeps its year');
    assert.strictEqual(dateShort('2026/12/11 09:30', '2026-12-11'), '12/11 09:30', 'the update time');
    assert.strictEqual(dateShort('2025/03/02 18:05', '2026-12-11'), '2025/03/02 18:05');
    assert.strictEqual(dateShort('', '2026-12-11'), '');
    assert.strictEqual(dateShort(null, '2026-12-11'), '');
    assert.strictEqual(dateShort('tomorrow', '2026-12-11'), 'tomorrow', 'not a date: as it came');
    const { dueText } = load(errorsSrc, ['dateShort', 'dueText'], 'var D = { today: "2026-12-11" };');
    assert.strictEqual(dueText({ dd: '2026-12-20', dt: '15:00' }), '12/20 15:00');
    assert.strictEqual(dueText({ dd: '2027-02-01', dt: '' }), '2027/02/01');
});

test('round 2: the progress on one line; the whole for a parent; 0% the bar alone; none empty', () => {
    const { pgLine } = load(errorsSrc, ['pgLine'],
        'var L = { rollup: "全体", rollup_tip: "子 %s 件の平均" };' +
        'function esc(s) { return String(s).replace(/[&<>"\']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", "\\"": "&quot;", "\'": "&#39;" }[c]; }); }' +
        'function fmt(t) { var a = Array.prototype.slice.call(arguments, 1), i = 0; return String(t).replace(/%s/g, function () { return a[i++]; }); }');
    assert.strictEqual(pgLine(null), '');
    assert.strictEqual(pgLine(''), '');
    assert.strictEqual(pgLine('x'), '');
    const half = pgLine(50);
    assert.ok(/class="pp-pg"/.test(half) && half.indexOf('width:50%') > 0 && half.indexOf('<small>50%</small>') > 0, half);
    assert.ok(half.indexOf('<div') < 0, 'one line: no block inside');
    const zero = pgLine(0);
    assert.ok(/class="pp-pg zero"/.test(zero) && zero.indexOf('<small>') < 0 && zero.indexOf('class="pp-sr">0%') > 0, '0%: the faint bar, the number for a reader only');
    const whole = pgLine(10, { pg: 75, n: 4 });
    assert.ok(whole.indexOf('width:75%') > 0 && whole.indexOf('<small>75%</small>') > 0 && whole.indexOf('10%') < 0, 'a parent: only the whole');
    assert.ok(whole.indexOf('title="全体 75% - 子 4 件の平均"') > 0, 'the tip says it is the whole');
    assert.ok(pgLine(150).indexOf('width:100%') > 0, 'clamped');
});

test('round 2: the list markup - no tree column, the subject on one line, no dashes', () => {
    assert.ok(index.indexOf('pp-tcol-head') < 0 && listSrc.indexOf('pp-tcol') < 0, 'the tree column is gone');
    assert.ok(listSrc.indexOf("'<td class=\"sub\"><div class=\"pp-sline\" title=\"' + esc(i.subject + (i.sub ? ' / ' + i.sub : '')) + '\">' + ind +") > 0,
        'the indent and ▼/▶ at the start of the subject cell, the whole subject on hover');
    assert.ok(listSrc.indexOf("(i.sub ? '<span class=\"pp-subsub\">' + esc(i.sub) + '</span>' : '')") > 0, '件名サブ on the same line');
    assert.ok(listSrc.indexOf("'<span class=\"pp-tsp\"></span>'") > 0, 'a leaf at the top keeps the slot, so a level starts at one place');
    assert.ok(listSrc.indexOf("(i.dd ? dueCell(i) : '')") > 0, 'no due date: an empty cell');
    assert.ok(listSrc.indexOf("pgLine(i.pg, ru['i' + i.id]) + xkidsBadge(i.id)") > 0, 'the progress on one line');
    assert.ok(listSrc.indexOf('esc(dateShort(i.up, D.today))') > 0, 'the update time without this year');
    assert.ok(listSrc.indexOf('rollupBadge(ru, i.id)') < 0, 'the own progress and the whole no longer on two lines');
    // the unread ● moved into the line (after the indent)
    assert.ok(style.indexOf('.pmportal .bl-list tbody tr.pp-unread td.sub::before{content:none;}') > 0 &&
        style.indexOf('.pmportal .bl-list tbody tr.pp-unread td.sub .pp-sline::before{content:none;}') > 0 &&
        style.indexOf('.pmportal .bl-list .pp-udot::before{content:"\\25CF";}') > 0, 'the ● in the line, an element of its own (round 3)');
});

test('round 2: 件名を折り返す in 表示, kept in this browser', () => {
    const ev = read('events.js');
    assert.ok(index.indexOf("<input type=\"checkbox\" id=\"pp-lv-wrap\"> {{ $lang['lv_wrap'] ?? '件名を折り返す' }}") > 0, 'the switch in the menu');
    assert.ok(index.indexOf("{{ $lang['lv_menu'] ?? '表示' }}") > 0, 'the menu is 表示');
    assert.ok(/<span class="pp-oc-wrap" id="pp-oc-wrap">/.test(index), 'the menu is always there');
    assert.strictEqual(ja('lv_wrap'), '件名を折り返す');
    assert.strictEqual(ja('lv_menu'), '表示');
    fs.readdirSync(path.join(PM, 'resources', 'lang')).forEach((l) => {
        const words = fs.readFileSync(path.join(PM, 'resources', 'lang', l, 'pmportal.php'), 'utf8');
        ['lv_menu', 'lv_wrap'].forEach((k) => assert.ok(new RegExp("'" + k + "' => '[^']+'").test(words), l + ': ' + k));
    });
    // the state: read, saved and put on the section
    const store = {};
    const ls = { getItem: (k) => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = String(v); }, removeItem: (k) => { delete store[k]; } };
    const cls = new Set();
    const box = { checked: false };
    const sec = { classList: { toggle: (c, on) => { if (on) { cls.add(c); } else { cls.delete(c); } } } };
    const doc = { getElementById: (id) => (id === 'pp-issues' ? sec : id === 'pp-lv-wrap' ? box : null) };
    const at = listSrc.indexOf("var WRAP_KEY = 'pmportal.listwrap';");
    assert.ok(at > 0, 'kept under its own key');
    const decl = listSrc.slice(at, listSrc.indexOf('function listWrapSave', at));
    // eslint-disable-next-line no-new-func
    const run = new Function('localStorage', 'document', decl + functionSource(listSrc, 'listWrapSave') + functionSource(listSrc, 'listWrapApply') +
        '; return { save: listWrapSave, apply: listWrapApply, on: function () { return LIST_WRAP; } };');
    let w = run(ls, doc);
    assert.strictEqual(w.on(), false, 'off at first: one line');
    w.save(true); w.apply();
    assert.ok(cls.has('pp-wrapsub') && box.checked === true && store['pmportal.listwrap'] === '1');
    w = run(ls, doc);
    assert.strictEqual(w.on(), true, 'remembered for the next visit');
    w.save(false); w.apply();
    assert.ok(!cls.has('pp-wrapsub') && box.checked === false && !('pmportal.listwrap' in store));
    assert.ok(ev.indexOf("if (ev.target && ev.target.id === 'pp-lv-wrap') {") > 0 && ev.indexOf('listWrapSave(!!ev.target.checked);') > 0, 'the tick');
});

test('round 2: the sizes - desktop only, the phone keeps its 44px', () => {
    const at = style.indexOf('/* ==== the issue list, less space wasted (round 2) ====');
    assert.ok(at > 0);
    const r2 = style.slice(at);
    const desk = r2.slice(r2.indexOf('@media (min-width:761px){'));
    [
        '.pmportal .bl-tabs .bl-tab{padding-top:5px;padding-bottom:5px;}',
        'height:24px;padding:0 10px;font-size:12px;line-height:22px;',
        '.pmportal #pp-issues .bl-pillrow{flex-wrap:nowrap;',
        '.pp-f-at input:not([type=checkbox]):not([type=radio]){height:28px;',
        '.pmportal #pp-issues .bl-fright .pp-open-switch{min-height:28px;height:28px;',
        '.pmportal #pp-issues .bl-list th{padding-top:4px;padding-bottom:4px;line-height:18px;}',
        '.pmportal #pp-issues .bl-list td{padding-top:4px;padding-bottom:4px;line-height:20px;}',
        '.pmportal #pp-issues .bl-list td.sub{width:100%;max-width:0;font-size:13px;}',
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap;overflow-wrap:normal;',
        '.pmportal #pp-issues.pp-wrapsub .bl-list td.sub{width:auto;max-width:none;}',
        '.pmportal #pp-issues .bl-list .bl-tag{box-shadow:none;font-weight:600;',
        '.pmportal #pp-issues .bl-list td .bl-av{width:22px;height:22px;',
        '.pmportal #pp-issues .bl-list td .bl-av + .bl-av{margin-left:-6px;}',
        '.pmportal #pp-issues .bl-list th[data-sort="ty"]{width:56px;}',
        '.pmportal #pp-issues .bl-list th[data-sort="st"]{width:80px;}',
        '.pmportal #pp-issues .bl-list th[data-sort="pr"]{width:56px;}',
        '.pmportal #pp-issues .bl-list th[data-sort="pg"]{width:90px;}',
        '.pmportal #pp-issues .bl-tablewrap > .bl-pager{box-sizing:border-box;min-height:30px;',
        '.pmportal #pp-issues .bl-list th[data-sort]:not(.sorted),.pmportal #pp-issues .bl-list th[data-sort]:not(.sorted):hover{color:var(--bl-faint);}',
    ].forEach((rule) => assert.ok(desk.indexOf(rule) >= 0, 'desktop: ' + rule));
    assert.ok(r2.indexOf('font-size:9px;') > 0, 'the ▶ is 9px');
    // the earlier phone rules stay as they were: the 44px of the buttons at the right of the filters
    assert.ok(style.indexOf('.pmportal #pp-issues .bl-fright .pp-open-switch{min-height:44px;}') > 0, 'the phone keeps 44px');
    const bar = fs.readFileSync(path.join(PM, 'resources', 'css', 'topbar.css'), 'utf8');
    const tb = bar.indexOf('@media (min-width:761px){\n    #app > .content:has(.pp-top){padding-top:8px;}');
    assert.ok(tb > 0 && bar.indexOf('.pp-top .pp-top-home,.pp-top .pp-top-dd>button{height:34px;}', tb) > 0, 'the bar: 34px + its border = 36px, 8px under Exment\'s');
    assert.ok(bar.indexOf('flex:none;width:44px;height:44px;') > 0, 'the phone bar keeps 44px');
});

test('round 2: all-issues - the same parts the same way', () => {
    const all = view('all-issues.blade.php');
    const desk = all.slice(all.indexOf('@media (min-width: 768px){'));
    ['.pp-all th{padding-top:4px;padding-bottom:4px;line-height:18px;}', '.pp-all td{padding-top:4px;padding-bottom:4px;line-height:20px;',
        '.pp-all th.sorted{', '.pp-all th.c-ty{width:56px;}', '.pp-all th.c-st{width:80px;}', '.pp-all th.c-pr{width:56px;}',
        '.pp-all .chip.lt{box-shadow:none;font-weight:600;', '.pp-all td.sub{width:100%;max-width:0;min-width:200px;font-size:13px;}']
        .forEach((rule) => assert.ok(desk.indexOf(rule) >= 0, rule));
    assert.ok(all.indexOf('esc(dateShort(r.due, D.today))') > 0 && all.indexOf('esc(dateShort(r.up, D.today))') > 0, 'the dates');
    assert.ok(all.indexOf("title=\"' + esc(r.subject) + '\"") > 0, 'the whole subject on hover');
    const trait = fs.readFileSync(path.join(PM, 'PortalAllIssuesTrait.php'), 'utf8');
    assert.ok(trait.indexOf("'today' => PortalTime::today(),") > 0, 'the page knows today');
    // its own copy of dateShort answers as the portal's
    const s = all.slice(all.indexOf('function dateShort('));
    // eslint-disable-next-line no-new-func
    const mine = new Function(functionSource(s, 'dateShort') + '; return dateShort;')();
    const { dateShort } = load(errorsSrc, ['dateShort']);
    ['2026-12-11', '2027-01-05', '2026/03/02 18:05', '2025/03/02 18:05', ''].forEach((v) => assert.strictEqual(mine(v, '2026-12-11'), dateShort(v, '2026-12-11'), v));
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall passed');
