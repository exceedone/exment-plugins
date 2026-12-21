#!/usr/bin/env node
// compact() of build-pm-script.js: what script.js is made smaller with. It takes out comments,
// indentation, blank lines and runs of spaces, and nothing else: strings, template literals and
// regular expressions stay as they are, and so does every line break between two tokens.
//   node project-management/tools/test-pm-compact.js
'use strict';

const assert = require('assert');
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { compact } = require('./build-pm-script.js');

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e.message).split('\n').join('\n     '));
    }
}
// runs the code and gives what it leaves in `r`
function run(code) {
    const ctx = {};
    vm.createContext(ctx);
    vm.runInContext(code + '\n;this.__r = r;', ctx);
    return ctx.__r;
}
function same(code) {
    const small = compact(code);
    assert.strictEqual(JSON.stringify(run(small)), JSON.stringify(run(code)), 'not the same result:\n' + small);
    assert.strictEqual(compact(small), small, 'a second compact() changes it');
    return small;
}

test('comments, indentation and blank lines go; the code stays', () => {
    const small = same([
        '// a comment',
        'var r = [];',
        '',
        '    /* a block',
        '       comment */',
        '    r.push(1);   // after',
        '        r.push(2 /* in */ + 3);',
        '',
    ].join('\n'));
    assert.strictEqual(small, 'var r = [];\nr.push(1);\nr.push(2 + 3);\n');
});

test('strings keep what looks like comments and spaces', () => {
    const small = same("var r = ['// no', \"/* no */\", 'a  \\'  b', \"   lead\"];\n");
    assert.ok(small.includes("'// no'") && small.includes('"/* no */"') && small.includes("'a  \\'  b'") && small.includes('"   lead"'));
});

test('template literals: lines, indentation and ${} kept, also nested', () => {
    const code = [
        'var x = 2;',
        'var r = `line one',
        '    // not a comment',
        '',
        '    ${x > 1 ? `in ${x /* gone */} {}` : \'no\'} } end`;',
    ].join('\n');
    const small = same(code);
    assert.ok(small.includes('`line one\n    // not a comment\n\n    ${'), small);
    assert.ok(small.includes('`in ${x } {}`'), small);
});

test('regular expressions and division', () => {
    same([
        'var a = 10, b = 2, g = 5;',
        'var r = [a / b / g, /\\/\\/ not a comment/.test("// x"), /[/*]+/.source, "x/*y".replace(/\\/\\*/g, "-")];',
        'r.push(typeof /a/ === "object", (a) / 2, [a][0] / 2);',
        'function f() { return /b+/g.exec("abbb")[0]; }',
        'r.push(f());',
        'var i = 4; i++ / 2; r.push(i-- / 2);',
    ].join('\n'));
});

test('a /** @type */ comment stays for tsc', () => {
    const small = compact('var el = /** @type {HTMLElement} */ (document.body); // gone\n/** plain doc */\nvar n = 1;\n');
    assert.strictEqual(small, 'var el = /** @type {HTMLElement} */ (document.body);\nvar n = 1;\n');
});

test('line breaks between tokens stay (no automatic semicolon changes)', () => {
    same('var a = 1\nvar r = a\n++a\nr = [r, a]\n');
    same('function g() { return 1 }\nvar r = g()\n;(function () { r = r + 1 })()\n');
});

test('unclosed strings or comments fail the build', () => {
    assert.throws(() => compact('var a = "x\n";'));
    assert.throws(() => compact('var a = 1; /* never closed'));
    assert.throws(() => compact('var a = `x ${1'));
});

test('script.js is already compact (its first line, the "Built from" one, aside)', () => {
    const built = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'script.js'), 'utf8');
    assert.ok(!/^[ \t](?!\*)/m.test(built), 'no line of script.js starts with a space (but the lines of a kept /** @type */ comment)');
    const body = built.slice(built.indexOf('\n') + 1);
    assert.strictEqual(compact(body), body, 'compact() of script.js changes it');
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall passed');
