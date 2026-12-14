#!/usr/bin/env node
// ExmentPM: the ranking over time (resources/views/_ranking-series.blade.php). Its script is inside
// the view: read here as JavaScript, with no Blade inside it, and run against a small DOM - the
// scale, the arrows, the lines shown and their colours, one person alone, the file of the view.
//
//   node project-management/tools/test-pm-ranking-series.js
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const view = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', '_ranking-series.blade.php'), 'utf8').replace(/\r\n/g, '\n');
let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
}

const start = view.lastIndexOf('<script>');
const end = view.lastIndexOf('</script>');
const script = view.slice(start + '<script>'.length, end);

test('the script of the page is there and reads as JavaScript', () => {
    assert.ok(start > 0 && end > start && script.length > 2000);
    new vm.Script(script, { filename: '_ranking-series.blade.php (script)' });
});
test('no Blade inside the script (what the server knows comes in the JSON block)', () => {
    assert.ok(!/\{\{|\{!!|@json|@php/.test(script));
    assert.ok(/<script type="application\/json" id="pp-ts-boot">\{!! json_encode\(.*JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_AMP \| JSON_HEX_QUOT\) !!\}<\/script>/.test(view));
});

function el(id) {
    return { id, innerHTML: '', textContent: '', style: {}, attrs: {}, cls: {},
        classList: { toggle(c, on) { this.o[c] = !!on; }, o: {} },
        getAttribute(k) { return this.attrs[k] === undefined ? null : this.attrs[k]; },
        hasAttribute(k) { return this.attrs[k] !== undefined; },
        setAttribute(k, v) { this.attrs[k] = String(v); },
        addEventListener(t, f) { (this.on = this.on || {})[t] = f; },
        querySelectorAll(sel) { const a = sel.replace(/^\[|\]$/g, ''); return (this.kids || []).filter((k) => k.hasAttribute(a)); } };
}
function run(boot) {
    const els = {};
    ['pp-ts', 'pp-ts-boot', 'pp-ts-csv', 'pp-ts-pick', 'pp-ts-line', 'pp-ts-legend', 'pp-ts-bar-h', 'pp-ts-bars', 'pp-ts-table'].forEach((id) => { els[id] = el(id); });
    if (boot) { els['pp-ts-boot'].textContent = JSON.stringify(boot); } else { delete els['pp-ts-boot']; }
    const buttons = ['people', 'projects'].map((v) => { const b = el(); b.attrs['data-view'] = v; return b; })
        .concat(['5', '8'].map((v) => { const b = el(); b.attrs['data-top'] = v; return b; }));
    els['pp-ts'].kids = buttons;
    const sandbox = { window: {}, document: { getElementById: (id) => els[id] || null }, JSON, String, Number, Math, Array, Object };
    vm.runInNewContext(script, sandbox);
    return { F: sandbox.window.ppRankSeries, els, buttons,
        click(attrs) { const t = el(); Object.assign(t.attrs, attrs); els['pp-ts'].on.click({ target: { closest: () => t } }); } };
}
const F = run(null).F;
// values made in the page's own realm: compared as JSON
function same(a, b, m) { assert.strictEqual(JSON.stringify(a), JSON.stringify(b), m); }

test('the scale: whole steps of 1, 2 or 5 x 10^k, about four of them', () => {
    same(F.niceScale(0), { max: 4, step: 1 });
    same(F.niceScale(3), { max: 4, step: 1 });
    same(F.niceScale(7), { max: 8, step: 2 });
    same(F.niceScale(37), { max: 40, step: 10 });
    same(F.niceScale(1234), { max: 1500, step: 500 });
});
test('the arrows: up, down, same, new (nothing before); the difference with its sign', () => {
    assert.strictEqual(F.trend({ total: 5, prev: 2, diff: 3 }), 'up');
    assert.strictEqual(F.trend({ total: 1, prev: 4, diff: -3 }), 'down');
    assert.strictEqual(F.trend({ total: 4, prev: 4, diff: 0 }), 'same');
    assert.strictEqual(F.trend({ total: 4, prev: 0, diff: 4 }), 'new');
    assert.strictEqual(F.diffText(3), '+3');
    assert.strictEqual(F.diffText(-3), '−3');
    assert.strictEqual(F.diffText(0), '±0');
});
const rows = [
    { id: 3, n: 'Ken', pts: [1, 4, 6], total: 11, prev: 2, diff: 9, rank: 1 },
    { id: 5, n: '<b>Ann</b>', pts: [0, 5, 0], total: 5, prev: 9, diff: -4, rank: 2 },
    { id: 8, n: 'Cy', pts: [2, 2, 1], total: 5, prev: 5, diff: 0, rank: 2 },
    { id: 7, n: 'Bob', pts: [0, 0, 0], total: 0, prev: 4, diff: -4, rank: 4 },
];
test('the lines: the first with something, a colour by the place in the whole table', () => {
    const two = F.shownRows(rows, 2, null);
    same(two.map((l) => l.row.id), [3, 5]);
    const all = F.shownRows(rows, 8, null);
    same(all.map((l) => l.row.id), [3, 5, 8], 'nobody with 0 in the periods');
    assert.strictEqual(all[1].color, two[1].color, 'a line keeps its colour whatever the number shown');
    same(F.shownRows(rows, 2, 8).map((l) => [l.row.id, l.color]), [[8, F.colorAt(2)]], 'one picked: that one alone, in its colour');
    assert.strictEqual(F.colorAt(8), '#8a97a3', 'after the eight colours: grey, never a new hue');
});
test('labels under the chart: at most about 12', () => {
    assert.strictEqual(F.labelEvery(12), 1);
    assert.strictEqual(F.labelEvery(30), 3);
    assert.strictEqual(F.labelEvery(90), 8);
});
test('the charts: names escaped in the hover text, one path a line, one bar a period', () => {
    const svg = F.lineSvg(['11/23', '11/30', '12/7'], F.shownRows(rows, 2, null));
    assert.strictEqual((svg.match(/<path /g) || []).length, 2);
    assert.ok(svg.indexOf('<b>Ann') < 0 && svg.indexOf('&lt;b&gt;Ann&lt;/b&gt;: 5') > 0);
    const bars = F.barSvg(['a', 'b', 'c'], [3, 0, 7], 'var(--d-accent)');
    assert.strictEqual((bars.match(/<rect [^>]*style="fill:var\(--d-accent\)"/g) || []).length, 3, 'a CSS colour goes in style (an attribute does not read var())');
    assert.ok(F.lineSvg(['x'], F.shownRows(rows, 1, null)).indexOf('NaN') < 0, 'one period: no NaN');
});
test('the table: escaped names, the arrow and the difference, the picked row and mine', () => {
    const html = F.tableHtml(rows, 'people', 5, 8, { ts_col_name: 'Name', project: 'Project', ts_col_total: 'Total', ts_col_prev: 'Before', ts_col_diff: 'Diff', ts_pick: 'Pick', ts_new: 'New', ts_same: 'Same' });
    assert.ok(html.indexOf('&lt;b&gt;Ann&lt;/b&gt;') > 0 && html.indexOf('<b>Ann') < 0);
    assert.ok(/<tr data-pick="5" class="on "/.test(html) && /<tr data-pick="8" class="me"/.test(html));
    assert.ok(html.indexOf('class="up"') > 0 && html.indexOf('▲ +9') > 0 && html.indexOf('▼ −4') > 0 && html.indexOf('→ ±0') > 0);
});

const boot = { boot: { unit: 'week', category: 'total', buckets: [{ k: '2026-11-23', l: '11/23' }, { k: '2026-11-30', l: '11/30' }, { k: '2026-12-07', l: '12/7' }],
    people: rows, projects: [{ id: 10, n: 'Alpha', pts: [3, 11, 7], total: 21, prev: 20, diff: 1, rank: 1 }], totals: [3, 11, 7], prev_sum: 20, me: 3,
    export_url: '/pm/ranking/export?u=week&n=3' }, L: { ts_back: 'Back to all', ts_total_bar: 'Total per period', ts_empty: 'None', ts_col_name: 'Name', project: 'Project' } };
test('the page: people first, 5 lines, the bars of the sums, the file of the people', () => {
    const p = run(boot);
    assert.strictEqual((p.els['pp-ts-line'].innerHTML.match(/<path /g) || []).length, 3);
    assert.ok(p.els['pp-ts-bars'].innerHTML.indexOf('12/7: 7') > 0);
    assert.strictEqual(p.els['pp-ts-bar-h'].textContent, 'Total per period');
    assert.strictEqual(p.els['pp-ts-csv'].attrs.href, '/pm/ranking/export?u=week&n=3');
    assert.strictEqual(p.els['pp-ts-pick'].style.display, 'none');
    assert.ok(p.buttons[0].classList.o.on && !p.buttons[1].classList.o.on && p.buttons[2].classList.o.on);
});
test('a click on a person: that person alone, their bars, a way back', () => {
    const p = run(boot);
    p.click({ 'data-pick': '5' });
    assert.strictEqual((p.els['pp-ts-line'].innerHTML.match(/<path /g) || []).length, 1);
    assert.strictEqual(p.els['pp-ts-bar-h'].textContent, '<b>Ann</b>', 'textContent: not read as HTML');
    assert.ok(p.els['pp-ts-pick'].innerHTML.indexOf('&lt;b&gt;Ann') >= 0 && p.els['pp-ts-pick'].innerHTML.indexOf('data-back') > 0);
    assert.ok(p.els['pp-ts-bars'].innerHTML.indexOf('11/30: 5') > 0);
    p.click({ 'data-back': '1' });
    assert.strictEqual((p.els['pp-ts-line'].innerHTML.match(/<path /g) || []).length, 3);
    p.click({ 'data-pick': '3' });
    p.click({ 'data-pick': '3' });
    assert.strictEqual((p.els['pp-ts-line'].innerHTML.match(/<path /g) || []).length, 3, 'a second click puts the others back');
});
test('projects: their lines and the file of the projects', () => {
    const p = run(boot);
    p.click({ 'data-view': 'projects' });
    assert.strictEqual((p.els['pp-ts-line'].innerHTML.match(/<path /g) || []).length, 1);
    assert.ok(p.els['pp-ts-table'].innerHTML.indexOf('Alpha') > 0 && p.els['pp-ts-table'].innerHTML.indexOf('>Project<') > 0);
    assert.strictEqual(p.els['pp-ts-csv'].attrs.href, '/pm/ranking/export?u=week&n=3&by=projects');
});
test('nothing counted: says so', () => {
    const empty = JSON.parse(JSON.stringify(boot));
    empty.boot.people = [];
    const p = run(empty);
    assert.ok(p.els['pp-ts-line'].innerHTML.indexOf('None') > 0 && p.els['pp-ts-table'].innerHTML === '');
});

test('the charts fit their box: no bar over the numbers on the left (the 0), none past the right edge', () => {
    [1, 3, 12, 90].forEach((n) => {
        const labels = Array.from({ length: n }, (_, i) => '12/' + (i + 1));
        const values = labels.map((_, i) => (i * 7) % 11);
        const svg = F.barSvg(labels, values, 'red');
        const W = +svg.match(/viewBox="0 0 (\d+) /)[1];
        const numbers = [...svg.matchAll(/<text x="([\d.]+)"[^>]*text-anchor="end">/g)].map((m) => +m[1]);
        assert.ok(numbers.length > 1,n + ': the numbers on the left are there');
        const rects = [...svg.matchAll(/<rect x="([\d.-]+)" y="[\d.-]+" width="([\d.]+)"/g)].map((m) => [+m[1], +m[1] + +m[2]]);
        assert.strictEqual(rects.length, n);
        rects.forEach(([l, r]) => {
            assert.ok(l > Math.max(...numbers) + 4, n + ': a bar starts right of the numbers (' + l + ')');
            assert.ok(r <= W - 4, n + ': a bar ends inside the box (' + r + ' of ' + W + ')');
        });
        // the last label under the chart, about 6px a letter, half of it right of its middle
        const under = [...svg.matchAll(/<text x="([\d.]+)" y="[\d.]+" text-anchor="middle">([^<]*)</g)];
        const last = under[under.length - 1];
        assert.ok(+last[1] + last[2].length * 3.3 <= W, n + ': the last label under the chart fits');
    });
});

if (failed) { console.log(failed + ' failed'); process.exit(1); }
console.log('all passed');
