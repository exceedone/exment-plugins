#!/usr/bin/env node
// ExmentGroupware: the names lit in a message of the chat.
//
//   node groupware/tools/test-gw-chat-names.js
//
// textHtml() of resources/views/chat.blade.php, read out of the view and run alone.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const blade = fs.readFileSync(path.join(__dirname, '..', 'ExmentGroupware', 'resources', 'views', 'chat.blade.php'), 'utf8').replace(/\r\n/g, '\n');
const esc = /^function esc\(s\).*$/m.exec(blade);
const from = blade.indexOf('var AT = null;'), to = blade.indexOf('function renderRooms()');
assert.ok(esc && from > 0 && to > from, 'the functions are not in the view');
const textHtml = new Function('B', esc[0] + '\n' + blade.slice(from, to) + '\nreturn textHtml;')({
    users: { 1: '山田', 2: '山田 太郎', 3: 'Anna (QA) O\'Neil', 4: 'a.b' },
});

let failed = 0;
function is(text, html) {
    const got = textHtml(text);
    console.log((got === html ? 'ok   ' : 'FAIL ') + text + (got === html ? '' : '\n     ' + got));
    if (got !== html) { failed++; }
}
const at = (n) => '<span class="at">@' + n + '</span>';

is('@山田 太郎 お願いします', at('山田 太郎') + ' お願いします');
is('@山田 お願いします', at('山田') + ' お願いします');
is('確認は @山田 太郎、@山田。', '確認は ' + at('山田 太郎') + '、@山田。');
is('@Anna (QA) O\'Neil please', at('Anna (QA) O&#39;Neil') + ' please');
is('@全員 @all', at('全員') + ' ' + at('all'));
is('@山田 太郎 @山田 太郎', at('山田 太郎') + ' ' + at('山田 太郎'));
is('x@example.com', 'x@example.com');
is('@<b>', '@&lt;b&gt;');

if (failed) {
    console.log(failed + ' failed');
    process.exit(1);
}
console.log('all passed');
