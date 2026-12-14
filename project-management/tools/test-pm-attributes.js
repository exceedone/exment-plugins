#!/usr/bin/env node
// ExmentPM: the custom attributes of the issues on the screen.
//
//   node project-management/tools/test-pm-attributes.js
//
// The pure helpers of resources/js/src/attributes.js, read out of the source
// and run with small stand-ins: the JSON a save sends, how a value reads, the
// filter, the sort, the bulk edit. The views are read as text.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const SRC = path.join(PM, 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const view = (name) => fs.readFileSync(path.join(PM, 'resources', 'views', name), 'utf8');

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
// extra: names the prelude declares, handed back too
function load(source, names, prelude, extra) {
    const body = (prelude || '') + '\n' + names.map((n) => functionSource(source, n)).join('\n') +
        '\nreturn {' + names.concat(extra || []).join(',') + '};';
    return new Function(body)();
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

const at = read('attributes.js');
const list = read('list.js');

const DEFS = [
    { id: 12, l: 'OS', t: 'select', o: ['Linux', 'Windows'], r: false, u: '', d: 0, mx: 0 },
    { id: 13, l: '工数', t: 'number', o: [], r: true, u: '時間', d: 2, mx: 0 },
    { id: 14, l: '納期', t: 'date', o: [], r: false, u: '', d: 0, mx: 0 },
    { id: 15, l: '環境', t: 'multi_select', o: ['a', 'b', 'c'], r: false, u: '', d: 0, mx: 0 },
    { id: 16, l: '確認者', t: 'user', o: [], r: false, u: '', d: 0, mx: 0 },
    { id: 17, l: 'メモ', t: 'text', o: [], r: false, u: '', d: 0, mx: 1000 }
];
const STUBS = `
    var D = { project: { attributes: ${JSON.stringify(DEFS)} }, users: { '7': { n: '山田' }, '9': { n: 'Ann' } } };
    var SORT_COLS = {};
    var SORT_DEF = { by: 'dd', dir: 'asc' };
    var SORT = { by: 'at13', dir: 'asc' };
    var COLL = new Intl.Collator('ja');
    function own(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k) ? o[k] : undefined; }
`;
const A = load(at + '\n' + list, [
    'atDefs', 'atDef', 'atEmpty', 'atDecode', 'atNormalize', 'atJson', 'atNumber', 'atChoice', 'atChoices', 'atText', 'atUserName',
    'atSortValue', 'atSortCol', 'atSortRegister', 'atFilterParse', 'atFilterString', 'atFilterKeep', 'atMatch',
    'atRowMatch', 'atBulkValue', 'cmpText', 'sortBlank', 'sortCmp', 'atProps', 'atUnsetHtml', 'atQfDef', 'atQfValue',
    'atQfSize', 'atQfJson'
], STUBS + 'var L = { attributes: { unset: "未設定", unset_required: "未設定（必須）" } }; function esc(s) { return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;"); }'
    + ' function setSort(by, dir) { SORT.by = by; SORT.dir = dir; } function cols() { return SORT_COLS; }', ['setSort', 'cols']);
const def = (id) => DEFS.filter((d) => d.id === id)[0];
const name = (id) => ({ 7: '山田', 9: 'Ann' })[id] || '#' + id;

/* ---------------------------------------------------- the save ------ */
test('the column holds the JSON of the values, keys as strings in order, empties left out', () => {
    const json = A.atJson(DEFS, {}, { 15: ['c', 'a'], 12: 'Linux', 13: '3.50', 14: '', 16: ['9', '7', '9'], 17: '  x  ' });
    assert.strictEqual(json, '{"12":"Linux","13":3.5,"15":["a","c"],"16":[9,7],"17":"x"}');
    const back = JSON.parse(json);
    Object.keys(back).forEach((k) => assert.strictEqual(typeof k, 'string'));
});
test('nothing set is an empty string, not {}', () => {
    assert.strictEqual(A.atJson(DEFS, {}, { 12: '', 13: '', 15: [], 16: [], 17: '   ' }), '');
    assert.strictEqual(A.atJson(DEFS, { 12: 'Linux' }, { 12: '' }), '');
});
test('a value the form does not show (a deleted attribute) is kept as it was', () => {
    const json = A.atJson(DEFS, { 99: 'old', 12: 'Linux' }, { 12: 'Windows' });
    assert.strictEqual(json, '{"12":"Windows","99":"old"}');
});
test('an unchanged form gives back the same string, so the diff leaves it out', () => {
    const stored = '{"12":"Linux","13":3.5,"15":["a","c"],"16":[7]}';
    const base = A.atDecode(stored);
    const json = A.atJson(DEFS, base, { 12: 'Linux', 13: '3.5', 14: '', 15: ['a', 'c'], 16: ['7'], 17: '' });
    assert.strictEqual(json, stored);
});
test('a number that is not one is sent as typed (the server words the error)', () => {
    assert.strictEqual(A.atNormalize(def(13), 'abc'), 'abc');
    assert.strictEqual(A.atNormalize(def(13), ' 2 '), 2);
});
test('the stored JSON is read back: a string, an object, [] or rubbish', () => {
    assert.deepStrictEqual(A.atDecode('{"12":"Linux","x":1,"13":""}'), { 12: 'Linux' });
    assert.deepStrictEqual(A.atDecode({ 15: ['a'], 16: [] }), { 15: ['a'] });
    assert.deepStrictEqual(A.atDecode([]), {});
    assert.deepStrictEqual(A.atDecode(''), {});
    assert.deepStrictEqual(A.atDecode('{oops'), {});
});

/* ---------------------------------------------------- how it reads -- */
test('a number reads with its decimals, its thousands and its unit', () => {
    assert.strictEqual(A.atText(def(13), 1234.5, name), '1,234.50 時間');
    assert.strictEqual(A.atText(Object.assign({}, def(13), { u: '', d: 0 }), 3, name), '3');
    assert.strictEqual(A.atText(def(13), -1234567, name), '-1,234,567.00 時間');
});
test('the choices of a multi-select and the users are joined with 、', () => {
    assert.strictEqual(A.atText(def(15), ['a', 'c'], name), 'a、c');
    assert.strictEqual(A.atText(def(16), [7, 9, 3], name), '山田、Ann、#3');
    assert.strictEqual(A.atUserName(9), 'Ann');
    assert.strictEqual(A.atUserName(4), '#4');
});
test('an empty value reads as nothing (the detail says 未設定 instead)', () => {
    assert.strictEqual(A.atText(def(12), undefined, name), '');
    assert.strictEqual(A.atText(def(15), [], name), '');
    assert.strictEqual(A.atText(def(17), 'メモ', name), 'メモ');
});

test('a choice reads in the language of the reader when the settings gave it one, the value stays as kept', () => {
    // on: kept => shown, from PortalAttributes::payload() for the reader's language
    const os = Object.assign({}, def(12), { on: { Windows: 'ウィンドウズ' } });
    assert.strictEqual(A.atChoice(os, 'Windows'), 'ウィンドウズ');
    assert.strictEqual(A.atChoice(os, 'Linux'), 'Linux');
    assert.strictEqual(A.atChoice(def(12), 'Windows'), 'Windows');
    assert.strictEqual(A.atChoice(Object.assign({}, def(12), { on: { Windows: '' } }), 'Windows'), 'Windows');
    assert.deepStrictEqual(A.atChoices(os), [['Linux', 'Linux'], ['Windows', 'ウィンドウズ']]);
    assert.strictEqual(A.atText(os, 'Windows', name), 'ウィンドウズ');
    const env = Object.assign({}, def(15), { on: { a: 'A', c: 'C' } });
    assert.strictEqual(A.atText(env, ['a', 'b', 'c'], name), 'A、b、C');
    // what is saved and filtered is the kept choice
    assert.strictEqual(A.atJson([os], {}, { 12: 'Windows' }), '{"12":"Windows"}');
    assert.strictEqual(A.atMatch(os, 'Windows', 'Windows'), true);
});

/* ---------------------------------------------------- the detail --- */
test('the info box has a row for every attribute: 未設定 when empty, a required one marked', () => {
    const rows = A.atProps({ at: { 12: 'Linux', 15: ['a'] } });
    assert.deepStrictEqual(rows.map((r) => r[0]), ['at12', 'at13', 'at14', 'at15', 'at16', 'at17'], 'all, in their order');
    assert.strictEqual(rows[0][2], 'Linux');
    assert.ok(/class="pp-at-unset req"/.test(rows[1][2]) && rows[1][2].indexOf('未設定（必須）') > 0, 'the required one, empty');
    assert.strictEqual(rows[2][2], '<span class="pp-at-unset">未設定</span>');
    assert.ok(A.atProps({ at: [] }).every((r) => r[2] !== ''), 'a row with no values (packed as []) shows them all');
});
test('the editor in place: its definition by the row key, its value, its room', () => {
    assert.strictEqual(A.atQfDef('at13').l, '工数');
    assert.strictEqual(A.atQfDef('at88'), null);
    assert.strictEqual(A.atQfDef('pr'), null);
    assert.strictEqual(A.atQfDef('at0'), null);
    assert.deepStrictEqual(A.atQfValue({ at: { 16: [7, 9] } }, def(16)), ['7', '9']);
    assert.strictEqual(A.atQfValue({ at: { 13: 2.5 } }, def(13)), '2.5');
    assert.strictEqual(A.atQfValue({}, def(12)), '');
    assert.strictEqual(A.atQfSize(def(14)), 'w-date');
    assert.strictEqual(A.atQfSize(def(16)), 'w-full');
});
test('a save in place writes the whole column, the other values (hidden ones too) kept', () => {
    const i = { at: { 12: 'Linux', 99: 'hidden' } };
    assert.strictEqual(A.atQfJson(i, def(13), '2'), '{"12":"Linux","13":2,"99":"hidden"}');
    assert.strictEqual(A.atQfJson(i, def(12), ''), '{"99":"hidden"}', 'emptied');
    assert.strictEqual(A.atQfJson({ at: [] }, def(16), ['9']), '{"16":[9]}');
});

/* ---------------------------------------------------- the filters --- */
test('text: contains, either case', () => {
    assert.ok(A.atMatch(def(17), 'Hello World', 'world'));
    assert.ok(!A.atMatch(def(17), 'Hello', 'x'));
    assert.ok(!A.atMatch(def(17), undefined, 'x'));
    assert.ok(A.atMatch(def(17), undefined, ''));
});
test('number and date: from and to, either end open; an empty value is out', () => {
    assert.ok(A.atMatch(def(13), 3, ['1', '5']));
    assert.ok(A.atMatch(def(13), 5, ['', '5']));
    assert.ok(!A.atMatch(def(13), 6, ['', '5']));
    assert.ok(!A.atMatch(def(13), 0.5, ['1', '']));
    assert.ok(!A.atMatch(def(13), undefined, ['1', '']));
    assert.ok(A.atMatch(def(14), '2026-12-01', ['2026-12-01', '2026-12-31']));
    assert.ok(!A.atMatch(def(14), '2027-01-01', ['', '2026-12-31']));
});
test('select, multi-select and user: one value', () => {
    assert.ok(A.atMatch(def(12), 'Linux', 'Linux'));
    assert.ok(!A.atMatch(def(12), 'Windows', 'Linux'));
    assert.ok(A.atMatch(def(15), ['a', 'b'], 'b'));
    assert.ok(!A.atMatch(def(15), ['a'], 'b'));
    assert.ok(A.atMatch(def(16), [7, 9], '9'));
    assert.ok(!A.atMatch(def(16), [7], '9'));
});
test('a row passes every filter; one of an attribute not defined here is ignored', () => {
    const f = A.atFilterParse('{"12":"Linux","13":["1",""],"88":"x"}');
    assert.ok(A.atRowMatch({ at: { 12: 'Linux', 13: 2 } }, DEFS, f));
    assert.ok(!A.atRowMatch({ at: { 12: 'Linux' } }, DEFS, f));
    assert.ok(!A.atRowMatch({ at: [] }, DEFS, f), 'a row with no values (packed as []) has none');
});
test('the filter is one string: empties dropped, keys in order, rubbish ignored', () => {
    assert.strictEqual(A.atFilterString({ 17: 'x', 12: '', 13: ['', ''], 14: ['2026-01-01', ''] }), '{"14":["2026-01-01",""],"17":"x"}');
    assert.strictEqual(A.atFilterString({}), '');
    assert.deepStrictEqual(A.atFilterParse('nope'), {});
    assert.deepStrictEqual(A.atFilterParse('{"toString":"x","12":{"a":1}}'), {});
    assert.strictEqual(A.atFilterKeep('{"12":"Linux","88":"x"}'), '{"12":"Linux"}', 'from another project, only ours');
});

/* ---------------------------------------------------- the sort ------ */
test('sorting: numbers as numbers, dates as strings, text collated, blanks last either way', () => {
    A.atSortRegister();
    const rows = [
        { id: 1, at: { 13: 10, 14: '2026-12-05', 17: 'い' } },
        { id: 2, at: [] },
        { id: 3, at: { 13: 9, 14: '2026-11-30', 17: 'あ' } },
        { id: 4, at: { 13: 100, 17: 'う' } }
    ];
    const order = (by, dir) => {
        A.setSort(by, dir);
        return rows.slice().sort(A.sortCmp()).map((r) => r.id);
    };
    assert.ok(A.cols().at13 && A.cols().at17, 'a column for each attribute');
    assert.deepStrictEqual(order('at13', 'asc'), [3, 1, 4, 2]);
    assert.deepStrictEqual(order('at13', 'desc'), [4, 1, 3, 2]);
    assert.deepStrictEqual(order('at14', 'asc'), [3, 1, 2, 4]);
    assert.deepStrictEqual(order('at17', 'asc'), [3, 1, 4, 2]);
    assert.strictEqual(A.atSortValue(def(16), [9, 7], name), 'Ann', 'users by the first name');
});

// A click on the header of an attribute column (events.js applySort, bound on the head of the
// list, so a header made later answers too): the column sorts, again the other way.
test('the header of an attribute column sorts it, and again the other way; an unknown one does nothing', () => {
    const H = load([at, list, read('events.js')].join(String.fromCharCode(10)), ['atDefs', 'atSortValue', 'atSortCol', 'atSortRegister', 'cmpText', 'sortBlank', 'applySort'],
        STUBS + 'var changed = 0; function afterFilterChange() { changed++; } function state() { return { by: SORT.by, dir: SORT.dir, changed: changed }; }', ['state']);
    H.atSortRegister();
    H.applySort('at14');
    assert.deepStrictEqual(H.state(), { by: 'at14', dir: 'asc', changed: 1 });
    H.applySort('at14');
    assert.deepStrictEqual(H.state(), { by: 'at14', dir: 'desc', changed: 2 });
    H.applySort('at999');
    assert.deepStrictEqual(H.state(), { by: 'at14', dir: 'desc', changed: 2 });
});

/* ---------------------------------------------------- the bulk edit - */
test('bulk: nothing, a value, a choice as a list, or __none__ to empty it', () => {
    assert.strictEqual(A.atBulkValue(def(17), '', false), undefined);
    assert.strictEqual(A.atBulkValue(def(17), ' x ', false), 'x');
    assert.strictEqual(A.atBulkValue(def(17), 'x', true), '__none__');
    assert.deepStrictEqual(A.atBulkValue(def(15), 'b', false), ['b']);
    assert.deepStrictEqual(A.atBulkValue(def(16), '7', false), ['7']);
    assert.strictEqual(A.atBulkValue(def(12), '__none__', false), '__none__');
});

/* ---------------------------------------------------- wiring -------- */
test('the form never shows the raw column, and the description cannot be it', () => {
    const form = read('form.js');
    assert.ok(/nedIsHiddenColumn[\s\S]*?col\.name === nedAtColumnName\(\)/.test(functionSource(form, 'nedIsHiddenColumn')));
    assert.ok(functionSource(form, 'nedPickDescColumn').indexOf('nedAtColumnName()') > 0);
    assert.ok(functionSource(read('form-fields.js'), 'nedRenderForm').indexOf('nedAtMount(slots)') > 0);
});
test('the views and the build know the attributes', () => {
    const index = view('index.blade.php');
    assert.ok(index.indexOf("$lang['attributes'] = \\App\\Plugins\\ExmentPM\\PortalDefinition::trans('attributes');") > 0);
    assert.ok(index.indexOf('id="pp-f-at"') > 0 && index.indexOf('id="pp-bk-at"') > 0);
    const settings = view('_settings.blade.php');
    assert.ok(/attributes: paneAttributes/.test(settings));
    assert.ok(settings.indexOf("'at' => PortalDefinition::trans('attributes')") > 0);
    assert.ok(settings.indexOf("['attributes', $st('tab_attributes'), 'fa-tags']") > 0);
    assert.ok(settings.indexOf('AT.shared') > 0, "a project's pane names the shared ones");
    // 「共通のカスタム属性」 on the portal's settings (system administrators)
    const portal = view('settings.blade.php');
    assert.ok(portal.indexOf('id="pp-shared-at"') > 0 && portal.indexOf("@if(!empty($shared_attributes))") > 0);
    assert.ok(portal.indexOf("api('POST', urls.shared_attributes, body)") > 0);
    const config = JSON.parse(fs.readFileSync(path.join(PM, 'config.json'), 'utf8'));
    const routes = JSON.stringify(config);
    assert.ok(routes.indexOf('"uri":"settings/shared-attributes","function":"postSharedAttributes"') > 0);
    assert.ok(routes.indexOf('settings/shared-attributes') < routes.indexOf('{id}/attributes'), 'before the project routes that would take "settings" for an id');
    // the info box's editor writes the column through QE_COLS
    assert.ok(/at: 'attributes'/.test(functionSource(read('issue-detail.js'), 'qfOpen') + read('issue-detail.js')));
    assert.ok(functionSource(read('writes.js'), 'qeRowValue').indexOf("key === 'at'") > 0);
    const build = fs.readFileSync(path.join(__dirname, 'build-pm-script.js'), 'utf8');
    assert.ok(build.indexOf("'attributes.js'") > build.indexOf("'errors.js'") && build.indexOf("'attributes.js'") < build.indexOf("'list.js'"));
    assert.ok(/FILTER_FIELDS = \[[^\]]*'at'/.test(list), 'the filter rides with the others');
});

/* ------------------- the names in other languages on the settings (schema 35) -------- */
// The list of priorities / reasons on settings.blade.php: a field per language of
// 「このサイトで使う言葉」, saved back into the one JSON column (name_i18n) whole.
function settingsTr() {
    const src = view('settings.blade.php');
    const from = src.indexOf('function trParse(');
    const to = src.indexOf('// row: the row the cell is of');
    assert.ok(from > 0 && to > from, 'the helpers of the JSON column are in settings.blade.php');
    return new Function('function Section(spec) { this.spec = spec; }\n' + src.slice(from, to) +
        '\nreturn { trParse: trParse, trOfRow: trOfRow, trText: trText, Section: Section };')();
}
test('settings: a field per language reads the JSON column, under it the column of schema 34', () => {
    const t = settingsTr();
    const row = { name: '高', name_i18n: '{"de":"Hoch","en":"High (35)"}', name_en: 'High (34)', name_vi: 'Cao' };
    const field = { json: 'name_i18n', locale: 'de', legacies: { en: 'name_en', vi: 'name_vi' } };
    assert.deepStrictEqual(t.trOfRow(row, field), { de: 'Hoch', en: 'High (35)', vi: 'Cao' });
    assert.deepStrictEqual(t.trParse('not json'), {});
    assert.deepStrictEqual(t.trParse(''), {});
    assert.strictEqual(t.trText({ vi: 'Cao', en: 'High' }), '{"en":"High","vi":"Cao"}');
    assert.strictEqual(t.trText({}), '');
});
test('settings: a save writes the JSON column whole, the languages not shown kept', () => {
    const t = settingsTr();
    const fields = [
        { name: 'name', role: 'name' },
        { name: 'name_i18n:de', json: 'name_i18n', locale: 'de', legacy: null, legacies: { en: 'name_en' } },
        { name: 'name_i18n:en', json: 'name_i18n', locale: 'en', legacy: 'name_en', legacies: { en: 'name_en' } },
    ];
    const s = new t.Section({ fields: fields });
    const row = { name: '高', name_i18n: '{"de":"Hoch","fr":"Haute","ko":"높음"}', name_en: '' };
    // de emptied (taken off), en typed (and its column of 34 too); fr and ko are not on screen: kept
    const out = s.pack({ name: '高!', 'name_i18n:de': '  ', 'name_i18n:en': ' Very  high ' }, row);
    assert.deepStrictEqual(out, { name: '高!', name_en: 'Very high', name_i18n: '{"en":"Very high","fr":"Haute","ko":"높음"}' });
    // a new row: only what was typed
    assert.deepStrictEqual(s.pack({ name: 'すぐ', 'name_i18n:de': 'Sofort', 'name_i18n:en': '' }, null), { name: 'すぐ', name_en: '', name_i18n: '{"de":"Sofort"}' });
    // the shared attributes' fields keep the languages not shown too
    assert.ok(/Object\.keys\(values \|\| \{\}\)\.forEach\(function \(k\) \{\s*if \(!inputs\[k\]/.test(functionSource(view('settings.blade.php'), 'trInputs')));
});
test('settings: 「このサイトで使う言葉」 is saved through its own route', () => {
    const portal = view('settings.blade.php');
    assert.ok(portal.indexOf("api('POST', urls.languages, { locales: locales })") > 0);
    assert.ok(portal.indexOf('data-pp-lang') > 0);
    const routes = JSON.stringify(JSON.parse(fs.readFileSync(path.join(PM, 'config.json'), 'utf8')));
    assert.ok(routes.indexOf('"uri":"settings/languages","function":"postLanguages"') > 0);
    assert.ok(routes.indexOf('settings/languages') < routes.indexOf('"{id}"'), 'before the project routes that would take "settings" for an id');
    assert.ok(fs.readFileSync(path.join(PM, 'PluginPage.php'), 'utf8').indexOf('public function postLanguages()') > 0);
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall passed');
