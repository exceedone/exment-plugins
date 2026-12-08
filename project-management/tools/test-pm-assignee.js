#!/usr/bin/env node
// ExmentPM: the page of the open issues by assignee (resources/views/by-assignee.blade.php).
// Its script is inside the view: read here as JavaScript (a mistake in it leaves the page empty),
// and no Blade inside it.
//
//   node project-management/tools/test-pm-assignee.js
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const view = fs.readFileSync(path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', 'by-assignee.blade.php'), 'utf8').replace(/\r\n/g, '\n');
let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
}

const start = view.lastIndexOf('<script>');
const end = view.lastIndexOf('</script>');
const script = view.slice(start + '<script>'.length, end);

test('the script of the page is there and reads as JavaScript', () => {
    assert.ok(start > 0 && end > start && script.length > 2000);
    new vm.Script(script, { filename: 'by-assignee.blade.php (script)' });
});
test('no Blade inside the script (what the server knows comes in the JSON block)', () => {
    assert.ok(!/\{\{|\{!!|@json|@php/.test(script));
    assert.ok(/<script type="application\/json" id="pp-g-boot">\{!! json_encode\(\['boot' => \$boot, 'L' => \$texts\], JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_AMP \| JSON_HEX_QUOT\) !!\}<\/script>/.test(view));
});
test('what the list shows goes through esc(); a colour is a hex colour or grey', () => {
    const draw = script.slice(script.indexOf('function drawList()'), script.indexOf('function draw()'));
    ['r.project', 'r.key', 'r.subject', 'r.url', 'g.name', 'r.due_label', 'r.up'].forEach((v) => {
        assert.ok(draw.indexOf('esc(' + v) >= 0, v + ' is escaped');
        assert.ok(draw.indexOf('+ ' + v + ' +') < 0 && draw.indexOf('+ ' + v + ')') < 0, v + ' is never put in raw');
    });
    assert.ok(/function color\(c\) \{ return \/\^#\[0-9a-fA-F\]\{3,8\}\$\/\.test/.test(script));
});
test('the address carries who, the filters, the grouping and the meeting view; the file gets the same filters', () => {
    const q = script.slice(script.indexOf('function query('), script.indexOf('function toUrl()'));
    ["p.set('as'", "p.set('st'", "p.set('due'", "p.set('group'", "p.set('meeting'"].forEach((k) => assert.ok(q.indexOf(k) >= 0, k));
    assert.ok(script.indexOf("D.export_url + '?' + query(true)") > 0 && script.indexOf("D.data_url + '?' + query(true)") > 0);
    assert.ok(script.indexOf("history.replaceState(history.state, '', location.pathname + '?' + query() + location.hash)") > 0, 'the panel\'s hash and state are kept');
});
test('everyone / nobody in the list of people; the overdue count whatever the grouping; a group of no rows', () => {
    assert.ok(script.indexOf("S.as = b.getAttribute('data-pick') === 'all' ? ids.slice(0, D.max) : [String(D.me)];") > 0, 'at most the limit; never nobody (the viewer)');
    assert.ok(script.indexOf("limitNote = b.getAttribute('data-pick') === 'all' && ids.length > D.max;") > 0 && script.indexOf('L.pick_limit') > 0, 'said when only the first were taken');
    assert.ok(script.indexOf("late = typeof list.late === 'number' ? list.late : late;") > 0 && script.indexOf("(late ? '<span class=\"late\">") > 0);
    assert.ok(script.indexOf("(!g.rows.length ? '</section>' : '<table>") > 0);
});
test('Esc leaves the meeting view only when no issue is open over the list', () => {
    assert.ok(/if \(S\.meeting && !\(window\.PmIssuePanel && window\.PmIssuePanel\.isOpen\(\)\)\) \{ meeting\(false\); \}/.test(script));
});

console.log(failed ? '\n' + failed + ' failed' : '\nall passed');
process.exit(failed ? 1 : 0);
