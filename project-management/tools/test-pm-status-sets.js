#!/usr/bin/env node
// ExmentPM: a project that holds its status list twice (two 未対応 ... two 完了, PortalStatusSets).
//   The status tabs show each status once and count the copies with it, 「終わっていないもの」
//   hides the 完了 of both copies (and still shows 処理済み), the pickers offer each status once.
//
//   node project-management/tools/test-pm-status-sets.js
//
// The functions are read out of resources/js/src/ and run with small stand-ins for what they use.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');
const core = read('core.js');
const list = read('list.js');
const errors = read('errors.js');
const listEvents = read('list-events.js');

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
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.stack || e).split('\n').slice(0, 6).join('\n     '));
    }
}

// The payload of such a project: the server marks each copy with "same" (PortalStatusSets::same).
const NAMES = ['未対応', '処理中', 'レビュー中', '処理済み', '完了'];
function statuses(marked) {
    const out = [];
    NAMES.forEach(function (name, n) {
        [86, 91].forEach(function (base) {
            const s = { k: String(base + n), l: name, c: '#888', done: n >= 3 };
            if (marked && base === 91) { s.same = String(86 + n); }
            out.push(s);
        });
    });
    return out;
}

function load(D) {
    const body = [
        'var D = arguments[0];',
        'var ST = {}; (D.statuses || []).forEach(function (s) { ST[s.k] = s; });',
        functionSource(core, 'own'), functionSource(core, 'stSame'), functionSource(core, 'stOwn'), functionSource(core, 'stKeys'),
        functionSource(errors, 'isDone'),
        "var ST_NOT_DONE = '!done';",
        functionSource(list, 'finalDoneStatus'), functionSource(list, 'stMatch'), functionSource(list, 'stRanks'),
        'var BULK_ON = true;',
        functionSource(listEvents, 'edOptions'),
        'return { stSame: stSame, stOwn: stOwn, stKeys: stKeys, stMatch: stMatch, finalDoneStatus: finalDoneStatus, stRanks: stRanks, edOptions: edOptions };'
    ].join('\n');
    // eslint-disable-next-line no-new-func
    return new Function(body)(D);
}

// 11 issues in the second 未対応 (91), one in the first 完了 (90), one in the second 処理済み (94)
const ISSUES = [];
for (let n = 0; n < 11; n++) { ISSUES.push({ id: 100 + n, st: '91' }); }
ISSUES.push({ id: 200, st: '90' });
ISSUES.push({ id: 300, st: '94' });

test('「終わっていないもの」 hides an issue in the 完了 of either copy', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    const shown = ISSUES.filter((i) => f.stMatch(i.st, '!done')).map((i) => i.id);
    assert.ok(shown.indexOf(200) < 0, 'the issue in the first 完了 is on the list');
    assert.strictEqual(f.stMatch('95', '!done'), false);
    assert.ok(shown.indexOf(300) >= 0, '処理済み stays visible, as before');
    assert.strictEqual(shown.length, 12);
});

test('the final status is the 完了 of the first copy', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    assert.strictEqual(f.finalDoneStatus(), '90');
});

test('the tabs: each status once, the copies counted with it', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    const tabs = f.stOwn().map((s) => s.l + ' ' + ISSUES.filter((i) => f.stMatch(i.st, s.k)).length);
    assert.deepStrictEqual(tabs, ['未対応 11', '処理中 0', 'レビュー中 0', '処理済み 1', '完了 1']);
    assert.deepStrictEqual(f.stKeys('86'), ['86', '91']);
});

test('a filter that names a copy (an older address) finds the issues of both', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    assert.strictEqual(ISSUES.filter((i) => f.stMatch(i.st, '91')).length, 11);
    assert.strictEqual(ISSUES.filter((i) => f.stMatch(i.st, '86')).length, 11);
    assert.strictEqual(f.stSame('95'), '90');
    assert.strictEqual(f.stSame('nothing'), 'nothing');
});

test('a copy sorts with the first of its name', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    const rank = f.stRanks();
    assert.strictEqual(rank['91'], rank['86']);
    assert.strictEqual(rank['95'], rank['90']);
    assert.ok(rank['86'] < rank['87']);
});

test('the picker of a cell offers each status once', () => {
    const f = load({ statuses: statuses(true), issues: ISSUES });
    assert.deepStrictEqual(f.edOptions('st').map((o) => o[1]), NAMES);
});

test('a project with one list works as before', () => {
    const one = statuses(false).filter((s) => Number(s.k) < 91);
    const f = load({ statuses: one, issues: [{ id: 1, st: '89' }, { id: 2, st: '90' }] });
    assert.strictEqual(f.finalDoneStatus(), '90');
    assert.strictEqual(f.stMatch('89', '!done'), true);
    assert.strictEqual(f.stMatch('90', '!done'), false);
    assert.strictEqual(f.stMatch('87', '87'), true);
    assert.strictEqual(f.stMatch('87', '88'), false);
    assert.strictEqual(f.stOwn().length, 5);
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
