#!/usr/bin/env node
// ExmentGroupware: the 保存 button of the Office page (resources/views/office.blade.php).
//
//   node groupware/tools/test-gw-office-save.js
//
// The page's script is read out of the view: it must parse, and its helpers run alone - when the
// button is on, the editor's Save key (Ctrl+S, ⌘S on a Mac), the element of the editor that reads
// the keys, and that a key the editor took (cancelled) is told apart from one it did not.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const VIEW = path.join(__dirname, '..', 'ExmentGroupware', 'resources', 'views', 'office.blade.php');
const blade = fs.readFileSync(VIEW, 'utf8');
const open = '<script type="module">';
const script = blade.slice(blade.indexOf(open) + open.length, blade.lastIndexOf('</script>'));
// the settings written by PHP: an object for the parse
const source = script.replace(/\{!![\s\S]*?!!\}/g, '{}');

function functionSource(src, name) {
    const start = src.indexOf('function ' + name + '(');
    assert.ok(start >= 0, 'function ' + name + ' is not in the view');
    let depth = 0;
    for (let i = src.indexOf('{', start); i < src.length; i++) {
        if (src[i] === '{') { depth++; }
        if (src[i] === '}' && --depth === 0) { return src.slice(start, i + 1); }
    }
    throw new Error('function ' + name + ' does not end');
}
function load(names, prelude) {
    const body = (prelude || '') + '\n' + names.map((n) => functionSource(source, n)).join('\n') + '\nreturn {' + names.join(',') + '};';
    return new Function(body)();
}

let failed = 0;
function check(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + ': ' + (e && e.message ? e.message : e));
    }
}

check('the page script parses', () => {
    new vm.Script('(async () => {\n' + source + '\n})', { filename: 'office.blade.php' });
});

check('the button is in the bar of the attachment and of the file, not of the preview', () => {
    const bar = blade.slice(blade.indexOf('<div class="gw-bar">'), blade.indexOf('</div>', blade.indexOf('<div class="gw-bar">')));
    const buttons = bar.match(/<button type="button" class="gw-btn" data-gw="save" disabled hidden>\{\{ \$t\('save'\) \}\}<\/button>/g) || [];
    assert.strictEqual(buttons.length, 2);
    const preview = bar.slice(bar.indexOf('@elseif ($view)'), bar.indexOf('@else\n'));
    assert.ok(!preview.includes('data-gw="save"'), 'the preview has no 保存');
    // next to ダウンロード
    const dl = bar.indexOf('data-gw="download"');
    assert.ok(bar.indexOf('data-gw="save"', dl) - dl < 200);
});

check('the editor and the button save the same way, the dirty event updates the button', () => {
    assert.ok(/saveFile\(\{ bytes, baseVersion \}\) \{\s*return postSave\(bytes, baseVersion\);/.test(source));
    assert.ok(/event\.type === 'dirty'[\s\S]{0,400}refreshSaveButton\(\);/.test(source));
    assert.ok(!/autoSaveSeconds/.test(source), 'no automatic save');
});

const h = load(['saveButtonEnabled', 'isMacBrowser', 'saveKeyInit', 'editorKeyTarget', 'pressEditorSave']);

check('on only when editable, changed and not saving', () => {
    assert.strictEqual(h.saveButtonEnabled({ editable: true, dirty: true, saving: false }), true);
    assert.strictEqual(h.saveButtonEnabled({ editable: true, dirty: false, saving: false }), false);
    assert.strictEqual(h.saveButtonEnabled({ editable: true, dirty: true, saving: true }), false);
    assert.strictEqual(h.saveButtonEnabled({ editable: false, dirty: true, saving: false }), false);
    assert.strictEqual(h.saveButtonEnabled(null), false);
});

check('Ctrl+S, ⌘S on a Mac', () => {
    assert.strictEqual(h.isMacBrowser({ platform: 'MacIntel', userAgent: '' }), true);
    assert.strictEqual(h.isMacBrowser({ platform: '', userAgent: 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)' }), true);
    assert.strictEqual(h.isMacBrowser({ platform: 'Win32', userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' }), false);
    const win = h.saveKeyInit(false);
    assert.deepStrictEqual([win.key, win.ctrlKey, win.metaKey, win.cancelable, win.bubbles], ['s', true, false, true, true]);
    const mac = h.saveKeyInit(true);
    assert.deepStrictEqual([mac.key, mac.ctrlKey, mac.metaKey], ['s', false, true]);
});

class FakeKey {
    constructor(type, init) { this.type = type; Object.assign(this, init); }
}
function fakeFrame(children, cancelSave) {
    const sent = [];
    const textarea = {
        tagName: 'TEXTAREA',
        dispatchEvent(e) {
            sent.push(e);
            const cancelled = cancelSave && e.type === 'keydown' && e.key === 's' && (e.ctrlKey || e.metaKey);
            return !cancelled;
        },
    };
    const kids = children.map((k) => (k === 'textarea' ? textarea : { tagName: k.toUpperCase() }));
    return { sent, frame: { contentDocument: { body: { children: kids } }, contentWindow: { KeyboardEvent: FakeKey } } };
}

check('the element that reads the keys is the textarea of the body', () => {
    const { frame } = fakeFrame(['canvas', 'textarea']);
    assert.strictEqual(h.editorKeyTarget(frame).tagName, 'TEXTAREA');
    assert.strictEqual(h.editorKeyTarget(fakeFrame(['canvas']).frame), null);
    // another address: the frame's document cannot be read
    const other = {};
    Object.defineProperty(other, 'contentDocument', { get() { throw new Error('SecurityError'); } });
    assert.strictEqual(h.editorKeyTarget(other), null);
    assert.strictEqual(h.editorKeyTarget({ contentDocument: null }), null);
});

check('a Save the editor took', () => {
    const { frame, sent } = fakeFrame(['canvas', 'textarea'], true);
    assert.strictEqual(h.pressEditorSave(frame, false), true);
    assert.deepStrictEqual(sent.map((e) => e.type + ':' + e.key), ['keydown:s', 'keyup:s', 'keyup:Control']);
    assert.ok(sent[0] instanceof FakeKey, 'the event of the frame');
    assert.strictEqual(sent[2].ctrlKey, undefined, 'the modifier is let go');
    const mac = fakeFrame(['textarea'], true);
    assert.strictEqual(h.pressEditorSave(mac.frame, true), true);
    assert.deepStrictEqual(mac.sent.map((e) => e.type + ':' + e.key), ['keydown:s', 'keyup:s', 'keyup:Meta']);
    assert.strictEqual(mac.sent[0].metaKey, true);
});

check('a Save the editor did not take, or no editor to press it in', () => {
    assert.strictEqual(h.pressEditorSave(fakeFrame(['canvas', 'textarea'], false).frame, false), false);
    assert.strictEqual(h.pressEditorSave(fakeFrame(['canvas']).frame, false), false);
});

if (failed) {
    console.log(failed + ' failed');
    process.exit(1);
}
console.log('all passed');
