// ExmentSupportDesk: the reply box of the desk (send() of desk.blade.php) after a reply that was not saved because a
// file could not be stored ("kept"): the text and its draft stay. After one that was saved the box is emptied.
//   node support-desk/tools/test-desk-reply-kept.js
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const page = fs.readFileSync(path.join(__dirname, '../ExmentSupportDesk/resources/views/desk.blade.php'), 'utf8');
const start = page.indexOf('function send() {');
const source = page.slice(start, page.indexOf('\n}\n', start) + 2);
assert.ok(start > 0 && source.length > 200 && source.length < 4000, 'send() is in the page');

async function run(answer) {
    const span = {};
    const box = { 'd-body': { value: 'my words' }, 'd-files': { files: [{ name: 'a.txt' }] }, 'd-after': { value: '' }, 'd-min': { value: '' }, 'd-send': { querySelector: () => span } };
    const said = { toasts: [], removed: 0, opened: 0, kind: 0 };
    const context = {
        $: (id) => box[id], S: { sel: 1, kind: 'reply' }, SDL: {}, FormData: class { append() {} }, u: () => '', draftKey: (id) => 'k' + id,
        api: () => Promise.resolve(answer), toast: (m, e) => said.toasts.push([m, e]), setKind: () => said.kind++, load() {}, openTicket: () => said.opened++,
        localStorage: { removeItem: () => said.removed++ },
    };
    vm.runInNewContext(source + '\nsend();', context);
    await new Promise((r) => setTimeout(r, 5));
    return { box, said };
}

(async () => {
    const kept = await run({ ok: false, kept: true, message: 'a.txt' });
    assert.strictEqual(kept.box['d-body'].value, 'my words');
    assert.strictEqual(kept.said.removed, 0, 'the draft stays');
    assert.strictEqual(kept.said.opened, 0, 'the box is not drawn again (the chosen files stay)');
    assert.strictEqual(kept.box['d-send'].disabled, false);
    assert.strictEqual(kept.said.kind, 1, 'the button has its words again');
    assert.deepStrictEqual(kept.said.toasts, [['a.txt', true]]);
    const sent = await run({ ok: true, message: 'sent' });
    assert.strictEqual(sent.box['d-body'].value, '');
    assert.strictEqual(sent.said.opened, 1);
    const unmailed = await run({ ok: false, message: 'saved, not mailed' });
    assert.strictEqual(unmailed.box['d-body'].value, '', 'saved: the box is emptied');
    console.log('all passed');
})().catch((e) => { console.log(e.message); process.exit(1); });
