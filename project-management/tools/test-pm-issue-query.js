#!/usr/bin/env node
// ExmentPM: a link to an issue that went through the sign-in page.
//
//   node project-management/tools/test-pm-issue-query.js
//
// A link to an issue is <project>?issue=KEY#issue-KEY (PortalDefinition::issueLinkUrl()).
// The browser never sends the part after the #, so a reader who signs in first comes back
// with ?issue=KEY alone. core.js (ppIssueQueryMove) turns that back into #issue-KEY before
// the screens read the address; a # that already names an issue is kept. The links the
// screen copies (issue-move.js issuePageUrl) carry the key in the query too.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');
const { execFileSync } = require('child_process');

const JS = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js');
const read = (file) => fs.readFileSync(file, 'utf8').replace(/\r\n/g, '\n');
const src = (name) => read(path.join(JS, 'src', name));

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

const CORE = src('core.js');
const move = vm.runInNewContext('(' + functionSource(CORE, 'ppIssueQueryMove') + ')');
const go = (search, hash) => {
    const out = move(search, hash);
    return out === null ? null : out.search + out.hash;
};

test('node --check reads the changed files and the built script', () => {
    for (const f of [path.join(JS, 'src', 'core.js'), path.join(JS, 'src', 'issue-move.js'), path.join(JS, 'script.js')]) {
        execFileSync(process.execPath, ['--check', f], { stdio: 'pipe' });
    }
});

test('back from the sign-in: ?issue=KEY becomes #issue-KEY', () => {
    assert.strictEqual(go('?issue=TK03120', ''), '#issue-TK03120');
    assert.strictEqual(go('?issue=TK03120', '#'), '#issue-TK03120');
    assert.strictEqual(go('issue=PROJ-12', ''), '#issue-PROJ-12', 'without the ?');
    assert.strictEqual(go('?issue=42', ''), '#issue-42', 'an id');
});

test('a comment: ?issue=KEY&c=12 becomes #issue-KEY?c=12 (the comment is scrolled to)', () => {
    assert.strictEqual(go('?issue=TK03120&c=12', ''), '#issue-TK03120?c=12');
    assert.strictEqual(go('?c=12&issue=TK03120', ''), '#issue-TK03120?c=12', 'in either order');
});

test('both: the # that names an issue is kept, the query is taken out', () => {
    assert.strictEqual(go('?issue=TK03120', '#issue-TK03120'), '#issue-TK03120');
    assert.strictEqual(go('?issue=TK03120&c=12', '#issue-TK03120?c=12'), '#issue-TK03120?c=12');
    assert.strictEqual(go('?issue=TK03120&c=12', '#issue-TK03120'), '#issue-TK03120?c=12', 'the comment of the query joins the #');
    assert.strictEqual(go('?issue=A-1', '#issue-A-2?edit'), '#issue-A-2?edit', 'the # wins');
});

test('another screen on the # is replaced by the issue of the query', () => {
    assert.strictEqual(go('?issue=A-1', '#home'), '#issue-A-1');
    assert.strictEqual(go('?issue=A-1', '#issues?st=open'), '#issue-A-1');
});

test('the rest of the query stays', () => {
    assert.strictEqual(go('?x=1&issue=A-1&y=a%20b', ''), '?x=1&y=a%20b#issue-A-1');
});

test('no issue in the query: nothing changes (the panel\'s ?pp_issue, a bare page)', () => {
    assert.strictEqual(move('', '#issue-A-1'), null);
    assert.strictEqual(move('?pp_issue=A-1', '#issue-A-1'), null);
    assert.strictEqual(move('?c=12', '#issue-A-1?c=12'), null);
    assert.strictEqual(move(null, null), null);
});

test('only an issue key or an id: nothing else goes into the # (no markup, no second query)', () => {
    for (const bad of ['%3Cimg%20src%3Dx%20onerror%3Dalert(1)%3E', 'a%23b', 'a%3Fedit', 'A-1%26c%3D2', '', 'javascript:alert(1)', 'x'.repeat(65), '%E8%AA%B2%E9%A1%8C', '%ZZ']) {
        const out = move('?issue=' + bad, '');
        assert.strictEqual(JSON.stringify(out), JSON.stringify({ search: '', hash: '' }), 'issue=' + bad + ' is dropped: ' + JSON.stringify(out));
    }
    assert.strictEqual(go('?issue=%3Cb%3E', '#issue-A-1'), '#issue-A-1', 'the # stays');
    assert.strictEqual(go('?issue=A-1&c=1%3Cb%3E', ''), '#issue-A-1', 'a comment that is not a number is dropped');
    assert.strictEqual(go('?issue=A-1&c=', ''), '#issue-A-1');
});

test('the address is rewritten before anything reads it (before the boot hash of issue-detail.js)', () => {
    const built = read(path.join(JS, 'script.js'));
    const call = built.indexOf('var moved = ppIssueQueryMove(location.search, location.hash);');
    assert.ok(call > 0, 'the call is in script.js');
    assert.ok(built.indexOf('history.replaceState(history.state, \'\', location.pathname + moved.search + moved.hash);') > call, 'replaceState, no new history entry');
    assert.ok(call < built.indexOf('var D = JSON.parse('), 'before the data is read');
    assert.ok(call < built.indexOf('var PP_BOOT_HASH = String(location.hash || \'\');'), 'before issue-detail.js keeps the first hash');
    assert.ok(call < built.indexOf('\nroute();\n'), 'before the first route'); // script.js has no indentation (compact())
});

test('a link the screen copies has the key in the query too', () => {
    const MOVE = src('issue-move.js');
    const ctx = {
        D: { urls: { page: 'https://pm.example.invalid/admin/plugins/exment_pm/WEB' } },
        location: { origin: 'https://pm.example.invalid', pathname: '/x' },
        issueHash: (id) => 'issue-' + ({ 1: 'WEB-1', 2: 'TK00002', 3: 'Ünï' }[id] || String(id)),
    };
    vm.createContext(ctx);
    vm.runInContext(functionSource(MOVE, 'pageUrl') + '\n' + functionSource(MOVE, 'issuePageUrl'), ctx);
    const page = 'https://pm.example.invalid/admin/plugins/exment_pm/WEB';
    assert.strictEqual(ctx.issuePageUrl(1), page + '?issue=WEB-1#issue-WEB-1');
    assert.strictEqual(ctx.issuePageUrl(2, 15), page + '?issue=TK00002&c=15#issue-TK00002?c=15', 'a comment');
    assert.strictEqual(ctx.issuePageUrl(3), page + '#issue-Ünï', 'a key that cannot stand in the query: the # alone, as before');
    assert.ok(/copyText\(issuePageUrl\(currentIssue, cid\), L\.cmt_copied\)/.test(MOVE), 'the comment link');
    // the address read back is the same issue and comment
    const back = move('?issue=TK00002&c=15', '');
    assert.strictEqual(back.hash, '#issue-TK00002?c=15');
});

console.log(failed === 0 ? '\nall passed' : '\n' + failed + ' failed');
process.exit(failed === 0 ? 0 : 1);
