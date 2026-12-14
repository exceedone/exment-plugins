#!/usr/bin/env node
// The bars to write and save at the bottom of a page carry data-exment-fab-avoid: a floating button
// at the bottom right of the screen (as a chat launcher) reads the attribute and moves up above the
// bar instead of covering its Send / Save button. Without such a button the attribute does nothing.
//
//   node .github/ci/check-fab-avoid.js
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const ROOT = path.join(__dirname, '..', '..');
const read = (file) => fs.readFileSync(path.join(ROOT, file), 'utf8');

// [file, the opening tag of the bar (the attribute is added to it), what it is]
const BARS = [
    ['groupware/ExmentGroupware/resources/views/chat.blade.php',
        '<form class="gwc-comp" id="gwc-comp" data-exment-fab-avoid hidden>', 'Groupware chat: the box to write and Send'],
    ['groupware/ExmentGroupware/resources/views/mail.blade.php',
        '<div class="gwm-cfoot" data-exment-fab-avoid>', 'Groupware mail: Send of the new message'],
    ['groupware/ExmentGroupware/resources/views/mail.blade.php',
        '<div class="gwm-chead" data-act="comp-min" data-exment-fab-avoid>', 'Groupware mail: the folded new message'],
    ['project-management/ExmentPM/resources/views/index.blade.php',
        '<button type="button" class="bl-dockbar" id="pp-dockbar" data-exment-fab-avoid ', 'ExmentPM: the comment bar of an issue'],
    ['project-management/ExmentPM/resources/views/index.blade.php',
        '<div class="bl-dockfoot" data-exment-fab-avoid>', 'ExmentPM: Cancel and Send of the comment'],
    ['project-management/ExmentPM/resources/views/index.blade.php',
        '<div class="pp-ne-foot" data-exment-fab-avoid hidden>', 'ExmentPM: Save of the issue editor'],
    ['support-desk/ExmentSupportDesk/resources/views/settings.blade.php',
        '<div class="sd-savebar" data-exment-fab-avoid>', 'Support desk: Save of the settings'],
];

let failed = 0;
for (const [file, tag, what] of BARS) {
    try {
        const source = read(file);
        assert.strictEqual(source.split(tag).length - 1, 1, 'once in ' + file);
        console.log('ok - ' + what);
    } catch (error) {
        failed++;
        console.log('not ok - ' + what + ': ' + error.message);
    }
}

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall passed');
