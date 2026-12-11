#!/usr/bin/env node
// ExmentPM: the time on the start date of an issue (schema 33) in the portal's script -
// shown beside the start date, sorted with it, set in the quick edit and in place, and laid
// out in the form under the start date.
//
//   node project-management/tools/test-pm-start-time.js
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (f) => fs.readFileSync(path.join(SRC, f), 'utf8');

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

// One function of a source file, by its name, cut at the closing brace of its indentation.
function fnOf(src, name) {
    const at = src.indexOf('    function ' + name + '(');
    assert.ok(at >= 0, name + ' not found');
    const end = src.indexOf('\n    }\n', at);
    const one = src.indexOf('\n', at);
    // a one-line function
    const body = src.slice(at, one).trim().endsWith('}') ? src.slice(at, one) : src.slice(at, end + 6);
    return body;
}

const errors = read('errors.js');
const writes = read('writes.js');
const detail = read('issue-detail.js');
const list = read('list.js');
const form = read('form.js');

// eslint-disable-next-line no-new-func
const startText = new Function('D', fnOf(errors, 'dateShort') + '\n' + fnOf(errors, 'startText') + '\nreturn startText;')({ today: '2026-12-11' });
// eslint-disable-next-line no-new-func
const qeRowValue = new Function('atDecode', fnOf(writes, 'qeRowValue') + '\nreturn qeRowValue;')(function (v) { return v; });

test('the start date with its time', () => {
    assert.strictEqual(startText({ sd: '2026-12-10', stm: '09:30' }), '12/10 09:30');
    assert.strictEqual(startText({ sd: '2026-12-10', stm: '' }), '12/10');
    // nothing in the list's cell (the info box says — itself); the year only when it is not this year's
    assert.strictEqual(startText({ sd: '', stm: '09:30' }), '');
    assert.strictEqual(startText({ sd: '2027-01-05', stm: '09:30' }), '2027/01/05 09:30');
});

test('a stored start time in the shape of the rows: HH:MM, midnight is none', () => {
    assert.strictEqual(qeRowValue('stm', '9:05:00'), '09:05');
    assert.strictEqual(qeRowValue('stm', '00:00'), '');
    assert.strictEqual(qeRowValue('stm', null), '');
    assert.strictEqual(qeRowValue('dt', '15:00'), '15:00');
});

test('the list shows and sorts the start with its time', () => {
    assert.ok(list.includes("edAttr('sd') + '>' + esc(startText(i)) + edPen()"), 'the cell');
    assert.ok(list.includes("sd: { t: false, v: function (i) { return i.sd ? i.sd + ' ' + (i.stm || '00:00') : ''; } },"), 'the sort');
});

test('the quick edit and the in-place edit carry the start time', () => {
    assert.ok(detail.includes("sd: 'start', stm: 'start_time', dd: 'due', dt: 'due_time'"), 'the column map');
    assert.ok(detail.includes("sd: i.sd || '', stm: i.stm || '',"), 'the base');
    assert.ok(detail.includes("if (qeCol('start_time')) {"), 'only where the column is there');
    assert.ok(detail.includes("if (field === 'sd') { return qeCol('start_time') ? ['sd', 'stm'] : ['sd']; }"), 'the start date opens with its time');
    assert.ok(detail.includes("['sd', L.col_sd, i.sd ? esc(startText(i)) : '—'],"), 'the info box');
});

test('the form puts the two times under the two dates', () => {
    assert.ok(form.includes('[x.start_time || null, x.due_time || null]'), 'edit');
    assert.ok(form.includes('[c.start || null, x.start_time || null]'), 'new (folded with the start date)');
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
