#!/usr/bin/env node
/**
 * ExmentLine: the script of its screens (public/js/line.js), with node and a small fake page:
 *   node line/tools/test-line-ui.js
 * - node --check on every script of the plugin
 * - the characters of a text as LINE counts them (an emoji is one)
 * - a form with data-line-confirm: asked first, not sent when the answer is no, never twice
 */
'use strict';
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');

let bad = 0;
let ok = 0;
function check(name, cond, extra) {
    console.log((cond ? 'OK  ' : 'NG  ') + name + (cond || extra === undefined ? '' : '  ' + JSON.stringify(extra)));
    cond ? ok++ : bad++;
}

const dir = path.join(__dirname, '..', 'ExmentLine', 'public', 'js');
const scripts = fs.readdirSync(dir).filter((f) => f.endsWith('.js'));
check('the plugin has its script', scripts.includes('line.js'), scripts);
for (const f of scripts) {
    let passed = true;
    try {
        execFileSync(process.execPath, ['--check', path.join(dir, f)], { stdio: 'pipe' });
    } catch (e) {
        passed = false;
    }
    check('node --check ' + f, passed);
}

const line = require(path.join(dir, 'line.js'));
check('countChars: plain text', line.countChars('こんにちは') === 5);
check('countChars: an emoji is one', line.countChars('ok\u{1F600}') === 3);
check('countChars: nothing', line.countChars(null) === 0 && line.countChars('') === 0);

// a small page: the listeners the script adds, a form, a confirm that says yes or no
const listeners = {};
const doc = {
    addEventListener(type, fn) {
        (listeners[type] = listeners[type] || []).push(fn);
    },
    getElementById(id) {
        return id === 'count' ? counter : null;
    },
};
const counter = { textContent: '' };
let answer = false;
let asked = 0;
global.confirm = function () {
    asked++;
    return answer;
};
line.bind(doc);
function form(attrs) {
    return {
        attrs: Object.assign({}, attrs),
        getAttribute(name) {
            return Object.prototype.hasOwnProperty.call(this.attrs, name) ? this.attrs[name] : null;
        },
        setAttribute(name, value) {
            this.attrs[name] = String(value);
        },
    };
}
function submit(target) {
    const event = { target, prevented: false, preventDefault() { this.prevented = true; } };
    listeners.submit.forEach((fn) => fn(event));
    return !event.prevented;
}
const f1 = form({ 'data-line-confirm': 'Send to 3 friends?' });
answer = false;
check('the answer no: not sent', submit(f1) === false && asked === 1);
answer = true;
check('the answer yes: sent', submit(f1) === true && asked === 2);
check('a second click: not sent again (without asking)', submit(f1) === false && asked === 2);
check('a form without data-line-confirm: sent, nothing asked', submit(form({})) === true && asked === 2);
const area = { value: 'abc\u{1F600}', getAttribute: (n) => (n === 'data-line-count' ? 'count' : null) };
listeners.input.forEach((fn) => fn({ target: area }));
check('the counter shows the characters', counter.textContent === '4');

console.log('\n' + (bad === 0 ? 'all passed (' + ok + ')' : bad + ' failed, ' + ok + ' passed'));
process.exit(bad === 0 ? 0 : 1);
