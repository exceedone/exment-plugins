#!/usr/bin/env node
// ExmentPM: every $lang['key'] that index.blade.php prints is in the list it asks
// PortalDefinition::transMany() for. A key missing from the list falls back to the
// Japanese text after "??" in every language (the "表示" menu stayed Japanese in
// English, found in the review of the denser issue list).
//
//   node project-management/tools/test-pm-blade-lang-keys.js
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const view = path.join(__dirname, '..', 'ExmentPM', 'resources', 'views', 'index.blade.php');
const src = fs.readFileSync(view, 'utf8');

const start = src.indexOf('PortalDefinition::transMany([');
assert.ok(start >= 0, 'index.blade.php asks transMany() for its keys');
const end = src.indexOf(']', start + 'PortalDefinition::transMany(['.length);
const listed = new Set();
for (const m of src.slice(start, end).matchAll(/'([A-Za-z0-9_.]+)'/g)) {
    listed.add(m[1]);
}
assert.ok(listed.size > 50, 'the list of keys is read (' + listed.size + ')');
// keys the view fills itself ($lang['ai'] = ..., the masters, the HTTP errors)
for (const m of src.matchAll(/\$lang\['([A-Za-z0-9_.]+)'\]\s*=(?!=)/g)) {
    listed.add(m[1]);
}

const used = new Set();
for (const m of src.matchAll(/\$lang\['([A-Za-z0-9_.]+)'\]/g)) {
    used.add(m[1]);
}
const missing = [...used].filter((key) => !listed.has(key)).sort();
assert.deepStrictEqual(missing, [], 'keys printed but not asked for: ' + missing.join(', '));

console.log('test-pm-blade-lang-keys: OK (' + used.size + ' keys used, all listed)');
