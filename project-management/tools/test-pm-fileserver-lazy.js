#!/usr/bin/env node
// ExmentPM: the file server's workspace (a whole page of Exment, ~100 KB) in the Files tab is read when
// that tab is shown - not with every page, and never in a light page (the issue panel's frame starts the
// portal's script again for every issue shown, and read the workspace once for each issue opened).
//
//   node project-management/tools/test-pm-fileserver-lazy.js
//
// renderFileServer (resources/js/src/files.js) is run with a small fake document; routing.js is read
// for the call that makes the frame when the tab is shown.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8').replace(/\r\n/g, '\n');
const FILES = read('files.js');
const ROUTING = read('routing.js');
const PANEL = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'issue-panel.js'), 'utf8').replace(/\r\n/g, '\n');

let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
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

function el(tag) {
    const attrs = {};
    const node = {
        tagName: tag, hidden: false, textContent: '', href: '', src: '', children: [], style: {},
        setAttribute: (k, v) => { attrs[k] = String(v); }, getAttribute: (k) => (k in attrs ? attrs[k] : null),
        addEventListener: () => {}, appendChild: (c) => { node.children.push(c); return c; },
    };
    Object.defineProperty(node, 'innerHTML', { set(v) { if (v === '') { node.children = []; } node._html = v; }, get() { return node._html || ''; } });
    return node;
}
function page(opts) {
    const ids = { 'pp-fs': el('div'), 'pp-files-title': el('h3'), 'pp-fs-body': el('div'), 'pp-fs-name': el('span'), 'pp-fs-open': el('a') };
    const made = [];
    const ctx = {
        D: { light: opts.light || null, fileserver: { on: true, workspace: { id: opts.ws || '63bef6a0-deac-11f1-8d95-fbdb5e2933dd', name: 'ws', url: '/admin/file_server/' + (opts.ws || '63bef6a0-deac-11f1-8d95-fbdb5e2933dd'), can_open: true } }, can: { manage: true } },
        L: {},
        currentScreen: opts.screen || null,
        document: { getElementById: (id) => ids[id] || null, createElement: (tag) => { const e = el(tag); if (tag === 'iframe') { made.push(e); } return e; } },
        esc: (s) => String(s), chromeCss: () => '',
    };
    vm.runInNewContext('var FS_FRAME = null;\n' + functionSource(FILES, 'renderFileServer') + '\nthis.run = renderFileServer;', ctx);
    return { ctx, made, ids };
}

test('a page on another tab does not read the workspace', () => {
    const p = page({ screen: 'issues' });
    p.ctx.run();
    assert.strictEqual(p.made.length, 0);
    assert.strictEqual(p.ids['pp-fs-open'].href, '/admin/file_server/63bef6a0-deac-11f1-8d95-fbdb5e2933dd', 'the link to it is there');
});
test('the Files tab shown: one frame with the workspace, kept while it is the same workspace', () => {
    const p = page({ screen: 'files' });
    p.ctx.run();
    p.ctx.run();
    assert.strictEqual(p.made.length, 1);
    assert.strictEqual(p.made[0].src, '/admin/file_server/63bef6a0-deac-11f1-8d95-fbdb5e2933dd');
    // the data read again on another tab: the frame stays
    p.ctx.currentScreen = 'issues';
    p.ctx.run();
    assert.strictEqual(p.made.length, 1);
    assert.strictEqual(p.ids['pp-fs-body'].children.length, 1, 'the workspace is not taken away');
});
test('a light page (the issue panel\'s frame) never reads the workspace, whatever the screen', () => {
    for (const screen of ['issue', 'files', null]) {
        const p = page({ light: { id: 5 }, screen });
        p.ctx.run();
        assert.strictEqual(p.made.length, 0, 'screen ' + screen);
    }
});
test('the tab shown makes the frame (routing.js)', () => {
    assert.ok(ROUTING.indexOf("if (scr === 'files') { renderFileServer(); }") > 0);
});
test('the panel reads ahead the inside of a light page only (pp_part=1), never a whole page', () => {
    const pre = functionSource(PANEL, 'prefetch');
    assert.ok(pre.indexOf('partUrl(item)') > 0 && pre.indexOf("ask.searchParams.set('pp_pre', '1')") > 0);
    assert.ok(functionSource(PANEL, 'partUrl').indexOf("u.searchParams.set('pp_part', '1')") > 0);
});
test('the frame made ahead is made once (none while there is one)', () => {
    assert.ok(functionSource(PANEL, 'warmFrame').indexOf('if (S.frame || S.open') > 0);
});

console.log(failed ? failed + ' failed' : 'all passed');
process.exit(failed ? 1 : 0);
