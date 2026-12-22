#!/usr/bin/env node
// ExmentPM: the Markdown of the description, the wiki and the comments.
//
//   node project-management/tools/test-pm-markdown.js
//
// The text is escaped first and every tag in the result is one the renderer
// wrote: what is checked here is what each rule makes, and that nothing a
// writer types can become markup or a script.
'use strict';

const fs = require('fs');
const path = require('path');
const assert = require('assert');

const SRC = path.join(__dirname, '..', 'ExmentPM', 'resources', 'js', 'src');
const read = (name) => fs.readFileSync(path.join(SRC, name), 'utf8');

// A function declared in a source file: from its name to the closing brace at
// its own indent (counting braces is fooled by the ones inside the regexes).
function functionSource(source, name) {
    const start = source.indexOf('function ' + name + '(');
    assert.ok(start >= 0, 'function ' + name + ' is not in the source');
    const lineStart = source.lastIndexOf('\n', start) + 1;
    const indent = source.slice(lineStart, start).replace(/[^ \t]/g, '');
    const one = source.slice(start, source.indexOf('\n', start));
    if (/\}\s*$/.test(one) && (one.match(/\{/g) || []).length === (one.match(/\}/g) || []).length) { return one; }
    const end = source.indexOf('\n' + indent + '}', start);
    assert.ok(end >= 0, 'function ' + name + ' does not end');
    return source.slice(start, end + indent.length + 2);
}

let failed = 0;
function test(name, fn) {
    try {
        fn();
        console.log('ok   ' + name);
    } catch (e) {
        failed++;
        console.log('FAIL ' + name + '\n     ' + String(e && e.message || e).split('\n').join('\n     '));
    }
}

const detail = read('issue-detail.js');
const core = read('core.js');
const errors = read('errors.js');
const code = [
    functionSource(core, 'esc'),
    functionSource(errors, 'reEsc'),
    functionSource(detail, 'unesc'),
    functionSource(detail, 'safeHref'),
    functionSource(detail, 'mdListItem'),
    functionSource(detail, 'mdBlocks'),
    functionSource(detail, 'renderCommentText'),
    // the pictures: by their own address, lazily (no entry of Exment for short-lived addresses here)
    functionSource(read('signed-files.js'), 'sfImgAttrs'),
    'function sfEntry() { return null; } function sfId() { return null; } function sfKept() { return null; }',
    // what the page knows: no mentions, no issues, files under /files/
    'var location = { href: "https://pm.example/admin/plugins/pm", origin: "https://pm.example" };',
    'var D = { project: { key: "PRJ" }, urls: { data_base: "https://pm.example/data" } };',
    detail.slice(detail.indexOf('    var IMG_PATHS = '), detail.indexOf('function imgSrcOk(')),
    functionSource(detail, 'imgSrcOk'),
    'function mentions() { return { re: null, by: {} }; }',
    'function issueByKeyNum() { return null; } function issueById() { return null; } function issueByIk() { return null; }',
    'function issueHash(id) { return "issue-" + id; }',
    'return renderCommentText;',
].join('\n');
const md = new Function(code)();

const has = (html, part) => assert.ok(html.indexOf(part) >= 0, 'missing ' + JSON.stringify(part) + ' in\n' + html);
const lacks = (html, part) => assert.ok(html.indexOf(part) < 0, 'unexpected ' + JSON.stringify(part) + ' in\n' + html);

// ---- what was there before -------------------------------------------------
test('headings, bold, italic, strike, code', () => {
    const h = md('# Title\n**bold** *it* ~~gone~~ `x < y`');
    has(h, '<h1>Title</h1>');
    has(h, '<b>bold</b>');
    has(h, '<i>it</i>');
    has(h, '<s>gone</s>');
    has(h, '<code>x &lt; y</code>');
});
test('a table needs its divider row', () => {
    has(md('| a | b |\n|---|---|\n| 1 | 2 |'), '<table><thead><tr><th>a</th><th>b</th></tr></thead><tbody><tr><td>1</td><td>2</td></tr></tbody></table>');
    lacks(md('| a | b |\n| 1 | 2 |'), '<table>');
});
test('a task list', () => {
    const h = md('- [ ] todo\n- [x] done');
    has(h, '<li class="task"><input type="checkbox" disabled> todo</li>');
    has(h, '<li class="task"><input type="checkbox" disabled checked> done</li>');
});
test('a list is closed, each item once', () => {
    assert.strictEqual(md('- a\n- b'), '<ul><li>a</li><li>b</li></ul>');
    assert.strictEqual(md('1. a\n2. b'), '<ol><li>a</li><li>b</li></ol>');
});

// ---- what was missing ------------------------------------------------------
test('a list inside an item', () => {
    assert.strictEqual(md('- a\n  - a1\n  - a2\n- b'), '<ul><li>a<ul><li>a1</li><li>a2</li></ul></li><li>b</li></ul>');
    assert.strictEqual(md('1. one\n   - sub\n2. two'), '<ol><li>one<ul><li>sub</li></ul></li><li>two</li></ol>');
    assert.strictEqual(md('- a\n    - deep\n- b'), '<ul><li>a<ul><li>deep</li></ul></li><li>b</li></ul>');
});
test('+ bullets, and a numbered list that starts later', () => {
    assert.strictEqual(md('+ a\n+ b'), '<ul><li>a</li><li>b</li></ul>');
    has(md('3. c\n4. d'), '<ol start="3">');
    has(md('1) a\n2) b'), '<ol><li>a</li>');
});
test('a quote of several lines, and one inside it', () => {
    assert.strictEqual(md('> one\n> two'), '<blockquote>one<br>two</blockquote>');
    assert.strictEqual(md('> out\n> > in\n> back'), '<blockquote>out<blockquote>in</blockquote>back</blockquote>');
});
test('the language of a fence is not a line of its code', () => {
    const h = md('```js\nvar a = 1;\n```');
    has(h, '<pre class="bl-code" data-lang="js">var a = 1;</pre>');
    has(md('```\nplain\n```'), '<pre class="bl-code">plain</pre>');
});
test('the underscore forms, not inside a word', () => {
    has(md('__bold__ and _it_'), '<b>bold</b> and <i>it</i>');
    has(md('***both***'), '<b><i>both</i></b>');
    has(md('snake_case_name and file_name_v2.txt'), 'snake_case_name and file_name_v2.txt');
});
test('a link with a title, and <address>', () => {
    has(md('[site](https://example.com "Example")'), '<a href="https://example.com" target="_blank" rel="noopener" title="Example">site</a>');
    has(md('see <https://example.com/a?b=1&c=2>'), '<a href="https://example.com/a?b=1&amp;c=2" target="_blank" rel="noopener">https://example.com/a?b=1&amp;c=2</a>');
    lacks(md('see <https://example.com/a>'), '&gt;"');
});
test('a bare address ends at a quote or an angle bracket', () => {
    has(md('"https://example.com"'), '<a href="https://example.com" target="_blank" rel="noopener">https://example.com</a>&quot;');
});
test('code right after a bare address is not lost', () => {
    has(md('open https://e.com/a`npm i` now'), '>https://e.com/a</a><code>npm i</code> now');
});
test('alignment of the table', () => {
    has(md('| l | c | r |\n|:--|:-:|--:|\n| 1 | 2 | 3 |'), '<td style="text-align:left">1</td><td style="text-align:center">2</td><td style="text-align:right">3</td>');
});
test('a backslash keeps a character as it is', () => {
    has(md('\\*not italic\\*'), '*not italic*');
    has(md('\\# not a heading'), '# not a heading');
    lacks(md('\\# not a heading'), '<h1>');
});

test('a link whose words are code, or a picture', () => {
    has(md('[`README`](https://e.com)'), '<a href="https://e.com" target="_blank" rel="noopener"><code>README</code></a>');
    has(md('[see `a` and `b`](https://e.com)'), '>see <code>a</code> and <code>b</code></a>');
    // the picture goes where the link around it goes: no link inside a link
    assert.strictEqual(md('[![p](/files/abc)](https://e.com)'),
        '<a href="https://e.com" target="_blank" rel="noopener"><img src="/files/abc" loading="lazy" decoding="async" alt="p"></a>');
    assert.strictEqual(md('[![Build](/admin/x.svg)](https://e.com)'),
        '<a href="https://e.com" target="_blank" rel="noopener">Build</a>');
});
test('a file written on Windows (CRLF)', () => {
    const h = md('# T\r\n\r\n- a\r\n  - b\r\n\r\n| x | y |\r\n|---|---|\r\n| 1 | 2 |\r\n\r\n```php\r\n$a = 1;\r\n```\r\n');
    has(h, '<h1>T</h1>');
    has(h, '<ul><li>a<ul><li>b</li></ul></li></ul>');
    has(h, '<tbody><tr><td>1</td><td>2</td></tr></tbody>');
    has(h, '<pre class="bl-code" data-lang="php">$a = 1;</pre>');
});

// ---- nothing typed becomes markup ------------------------------------------
test('html is text', () => {
    const h = md('<script>alert(1)</script><img src=x onerror=alert(1)>');
    lacks(h, '<script');
    lacks(h, '<img');
    has(h, '&lt;script&gt;');
});
test('a link to javascript: is not a link', () => {
    lacks(md('[x](javascript:alert(1))'), 'href="javascript');
    lacks(md('<javascript:alert(1)>'), '<a ');
    lacks(md('![x](javascript:alert(1))'), '<img');
});
test('a title cannot close its attribute', () => {
    // the quotes stay escaped inside the attribute: no attribute of its own opens
    const h = md('[x](https://e.com "a" onclick="b")');
    lacks(h, '" onclick');
    has(h, 'title="a&quot; onclick=&quot;b"');
});
test('a fence language cannot carry markup', () => {
    lacks(md('```js"><script>\nx\n```'), '<script');
});
test('every link opens apart from the page', () => {
    const h = md('[a](https://a.example) https://b.example <https://c.example>');
    assert.strictEqual((h.match(/<a /g) || []).length, 3);
    assert.strictEqual((h.match(/rel="noopener"/g) || []).length, 3);
});
// The attributes of every tag, read the way a browser reads them: a quote typed
// into an address or a title must not end it and start an attribute.
function attributeNames(html) {
    const names = [];
    (html.match(/<[a-z][^>]*>/gi) || []).forEach((tag) => {
        const re = /[\s/]([^\s/=>"']+)(?:=(?:"[^"]*"|'[^']*'|[^\s>]*))?/g;
        let m;
        while ((m = re.exec(tag.replace(/^<[a-z0-9]+/i, '').replace(/>$/, ''))) !== null) { names.push(m[1].toLowerCase()); }
    });
    return names;
}
test('a piece put back in the words of a link opens no attribute', () => {
    [
        '[a](/![x](/onmouseover=alert(1)//))',
        '[a](/`x`onmouseover=alert(1)//)',
        '[`a`](https://e.com "`b` onmouseover=alert(1)")',
        '[a](/![x](/files/onmouseover=alert(1)//))',
        '![`a` onerror=alert(1)](/files/abc)',
        '[![`a` onerror=alert(1)](/files/abc "`t` onload=alert(1)")](https://e.com "`u` onclick=alert(1)")',
        '[`<img src=x onerror=alert(1)>`](https://e.com)',
        // the marks of the renderer itself, typed in the text
        '[k](https://e.com/\u00010\u0001onmouseover=alert(1)//) `"`',
        '\u00010\u0001 [\u00010\u0001](https://e.com) \u00020\u0002',
    ].forEach((text) => {
        const bad = attributeNames(md(text)).filter((n) => /^on/.test(n));
        assert.deepStrictEqual(bad, [], JSON.stringify(text) + ' made ' + bad.join(', ') + ' in\n' + md(text));
        lacks(md(text), 'undefined');
    });
});
test('a picture only from the site\'s files (or https)', () => {
    has(md('![p](/files/abc)'), '<img src="/files/abc"');
    has(md('![p](https://e.com/p.png)'), '<img src="https://e.com/p.png"');
    lacks(md('![p](/admin/logout)'), '<img');
    lacks(md('![p](https://pm.example/admin/logout)'), '<img');
});
test('code in the alt or the title of a picture or a link is its text', () => {
    has(md('![`a` b](/files/abc "see `c`")'), ' title="see c"><img src="/files/abc" loading="lazy" decoding="async" alt="a b"></a>');
    has(md('[x](https://e.com "see `c < d`")'), ' title="see c &lt; d">x</a>');
    // the quotes of the code stay escaped: they do not end the attribute
    has(md('![`" onerror="alert(1)`](/files/abc)'), 'loading="lazy" decoding="async" alt="&quot; onerror=&quot;alert(1)">');
});

// ---- an attached .md file seen in place (attach-preview.js) ----------------
// pvRender draws a file into the card under its link (rows 10: the start) and into the window (rows 0).
function preview(name, text, rows) {
    const preview = read('attach-preview.js');
    const element = (tag) => {
        const el = { tag: tag, className: '', textContent: '', innerHTML: '', children: [], appendChild: (c) => { el.children.push(c); } };
        return el;
    };
    // what the page hands to the preview, as the source writes it
    const page = new Function('D', 'L', 'esc', 'renderCommentText', 'var window = {};\n' +
        preview.slice(preview.indexOf('window.__ppPv = {'), preview.indexOf('if (!window.__ppPvBound)')) + 'return window.__ppPv;')({}, {}, null, md);
    const run = new Function('document', 'P', [
        'var PV_ROWS = 2000, PV_COLS = 100, ' + preview.match(/PV_MD_CARD = \d+;/)[0],
        preview.slice(preview.indexOf('var PV_EXT = {'), preview.indexOf('function pvExt(')),
        ['pvExt', 'pvKind', 'pvText', 'pvCsv', 'pvTable', 'pvMd', 'pvMdStart', 'pvMdSlow', 'pvPre', 'pvRender', 'pvLines'].map((n) => functionSource(preview, n)).join('\n'),
        'return function (bd, buf, name, rows) { pvRender(bd, buf, pvKind(name), name, rows); };',
    ].join('\n'))({ createElement: element }, () => page);
    const bd = element('div');
    run(bd, new TextEncoder().encode(text).buffer, name, rows);
    return bd.children[0];
}
const report = '# Report\n\n' + 'line\n'.repeat(12) + '\n| a | b |\n|---|---|\n| 1 | 2 |\n\n```\ncode\n```\n';
test('a .md file is drawn as Markdown, not cut at 10 lines, in the card and in the window', () => {
    ['report.md', 'REPORT.MD', 'report.markdown'].forEach((name) => [10, 0].forEach((rows) => {
        const el = preview(name, report, rows);
        assert.strictEqual(el.className, 'bl-md');
        has(el.innerHTML, '<h1>Report</h1>');
        has(el.innerHTML, '<tbody><tr><td>1</td><td>2</td></tr></tbody>');
        has(el.innerHTML, '<pre class="bl-code">code</pre>');
    }));
});
test('a long .md file: its start in the card, all of it in the window', () => {
    const row = '| 123 | two |\n';
    const table = '| a | b |\n|---|---|\n' + row.repeat(5000);
    const card = preview('long.md', table, 10).innerHTML;
    const rows = (card.match(/<tr>/g) || []).length;
    assert.ok(rows > 1000 && rows < 2000, rows + ' rows in the card');
    // cut between two lines, and it says that there is more
    assert.strictEqual((card.match(/<td>two<\/td><\/tr>/g) || []).length, rows - 1);
    assert.ok(/<\/table>(?:<br>)*…$/.test(card), card.slice(-80));
    const win = preview('long.md', table, 0).innerHTML;
    assert.strictEqual((win.match(/<tr>/g) || []).length, 5001);
    lacks(win, '…');
    // a file that fits is not touched
    lacks(preview('short.md', report, 10).innerHTML, '…');
    // one line only, as long as the file
    const one = preview('one.md', 'x'.repeat(50000), 10).innerHTML;
    assert.ok(one.length < 21000 && /^x+(?:<br>)*…$/.test(one), one.length + ' characters');
    // not cut inside a character of two units
    assert.ok(!/[\uD800-\uDBFF](?![\uDC00-\uDFFF])/.test(preview('one.md', 'x' + '\u{1F600}'.repeat(20000), 10).innerHTML));
});
test('a code block cut in the card stays code', () => {
    const line = '# not a heading | **not bold**\n';
    ['\n', '\r\n'].forEach((nl) => {
        const text = ('# T\n\n```sh\nls\n```\n\n```sh\n' + line.repeat(2000) + '```\n').split('\n').join(nl);
        const card = preview('code.md', text, 10).innerHTML;
        assert.strictEqual((card.match(/<pre class="bl-code" data-lang="sh">/g) || []).length, 2);
        assert.strictEqual((card.match(/<h1>/g) || []).length, 1);
        lacks(card, '```');
        lacks(card, '<b>');
        assert.ok(/<\/pre>(?:<br>)*…$/.test(card), card.slice(-80));
    });
});
test('a ``` that nothing closes is text in the card too, as in the window', () => {
    const text = 'a block opens with ``` here\n\n' + '## Part\n\n**bold**\n\n'.repeat(2000);
    const card = preview('stray.md', text, 10).innerHTML;
    lacks(card, '<pre');
    assert.ok((card.match(/<h2>/g) || []).length > 500);
});
test('a .md file with the line ends of an old Mac (CR)', () => {
    assert.strictEqual(preview('cr.md', '# T\r\r- a\r- b', 0).innerHTML, '<h1>T</h1><ul><li>a</li><li>b</li></ul>');
});
test('a .md file made to hang the page is shown as text', () => {
    const n = 300000;
    ['['.repeat(n), '[a](b "'.repeat(n / 6), '<http://a'.repeat(n / 6), '```\n' + '\n'.repeat(n) + 'x```', 'https://e.com/' + '.'.repeat(n) + 'x'].forEach((text) => {
        const el = preview('slow.md', text, 0);
        assert.strictEqual(el.className, 'pp-pvpre', JSON.stringify(text.slice(0, 20)));
        assert.strictEqual(el.textContent, text);
    });
    // a long document, and one with a picture written into it, are not such a file
    assert.strictEqual(preview('long.md', report.repeat(5000), 0).className, 'bl-md');
    assert.strictEqual(preview('picture.md', '# T\n\n[image1]: <data:image/png;base64,' + 'iVBORw0K'.repeat(200000) + '>\n', 0).className, 'bl-md');
});
test('the window makes way when the page behind it moves (a link to an issue)', () => {
    const on = {};
    const removed = [];
    const open = { parentNode: { removeChild: (el) => { removed.push(el); } } };
    const window = { addEventListener: (type, fn) => { on[type] = fn; }, requestAnimationFrame: () => 1 };
    const document = { body: {}, addEventListener: () => {}, getElementById: (id) => id === 'pp-pv' ? open : null };
    new Function('window', 'document', 'D', 'L', 'esc', 'renderCommentText', 'ppEscKey', read('attach-preview.js'))(window, document, {}, {}, null, md, null);
    on.hashchange({});
    assert.deepStrictEqual(removed, [open]);
});
test('the preview in the editor of the file fetches no picture of another site either', () => {
    const draw = new Function('renderCommentText', functionSource(read('attach-edit.js'), 'attachMdHtml') + '\nreturn attachMdHtml;')(md);
    const h = draw('# T\n\n![p](/files/abc) ![far](https://e.com/p.png)');
    assert.deepStrictEqual(h.match(/<img [^>]*>/g), ['<img src="/files/abc" loading="lazy" decoding="async" alt="p">']);
    assert.ok(/^<div class="pmportal"><div class="bl-md"><h1>T<\/h1>/.test(h), h);
});
test('a .md file fetches no picture of another site', () => {
    [10, 0].forEach((rows) => {
        const h = preview('x.md', '![p](/files/abc) ![far `x`](https://e.com/p.png) ![](//e.com/q.png) [![Build](https://e.com/b.svg)](https://ci.example)', rows).innerHTML;
        assert.deepStrictEqual(h.match(/<img [^>]*>/g), ['<img src="/files/abc" loading="lazy" decoding="async" alt="p">']);
        has(h, '<a href="https://e.com/p.png" target="_blank" rel="noopener">far <code>x</code></a>');
        has(h, '<a href="https://ci.example" target="_blank" rel="noopener">Build</a>');
    });
});
test('html in a .md file is text', () => {
    const h = preview('x.md', '<script>alert(1)</script><img src=x onerror=alert(1)>\n[a](javascript:alert(1))', 0).innerHTML;
    lacks(h, '<script');
    lacks(h, '<img');
    lacks(h, 'href="javascript');
});
test('the other text files are drawn as before', () => {
    const card = preview('a.txt', report, 10);
    assert.strictEqual(card.className, 'pp-pvpre');
    assert.strictEqual(card.innerHTML, '');
    assert.strictEqual(card.textContent, report.split('\n').slice(0, 10).join('\n') + '\n…');
    assert.strictEqual(preview('a.json', '{"a": 1}', 0).textContent, '{"a": 1}');
    assert.strictEqual(preview('a.csv', 'a,b\n1,2', 10).className, 'pp-pvscroll');
});
test('the window wears the classes its styles hang on', () => {
    const element = () => {
        const el = { className: '', children: [], querySelector: () => element(), setAttribute: () => {}, addEventListener: () => {}, appendChild: (c) => { el.children.push(c); } };
        return el;
    };
    const document = { createElement: element, createTextNode: () => ({}), body: element() };
    new Function('document', 'P', 'function pvClose() {}\n' + functionSource(read('attach-preview.js'), 'pvBox') + '\npvBox("a.md", "/files/abc");')(
        document, () => ({ L: {}, esc: String }));
    // .pmportal: the window is a child of <body>, and the Markdown styles are .pmportal .bl-md
    const names = document.body.children[0].className.split(/\s+/);
    ['pmportal', 'pp-aed', 'pp-pv'].forEach((name) => assert.ok(names.indexOf(name) >= 0, name + ' is not in ' + names.join(' ')));
});

// ---- a long issue: the time of the description and its comments ------------
// An issue of 15-20 KB (headings, tables, lists, quotes, links) and five comments is drawn in a few
// milliseconds, and twice the text takes about twice the time (no rule that reads the text over and
// over). The budget is wide (a busy CI machine): what it catches is a rule gone quadratic.
test('a description of 20 KB with tables and lists, and five comments: drawn within the budget, in a time that grows with the text', () => {
    let body = '';
    for (let n = 1; body.length < 18000; n++) {
        body += '## 項目 ' + n + ' の確認\n\n説明の文です。**大事なところ**と `code` と https://example.com/path/' + n + ' があります。\n\n';
        body += '| 項目 | 状態 | 担当 | メモ |\n|---|:-:|--:|---|\n';
        for (let r = 0; r < 6; r++) { body += '| 行' + r + ' | 完了 | 山田 | [リンク](https://example.com/' + r + ') と *強調* |\n'; }
        body += '\n- 箇条書き 1\n  - 入れ子 a\n  - 入れ子 b\n- [ ] やること\n- [x] 済み\n1. 番号 1\n2. 番号 2\n\n> 引用の行\n> 二行目\n\n';
    }
    const comments = [0, 1, 2, 3, 4].map((c) => body.slice(0, 1500 + c * 300));
    const bytes = Buffer.byteLength(body);
    assert.ok(bytes >= 15000, bytes + ' bytes');
    const html = md(body);
    has(html, '<table>');
    has(html, '<ul><li>箇条書き 1<ul><li>入れ子 a</li>');
    const time = (fn, runs) => {
        fn();
        const start = process.hrtime.bigint();
        for (let k = 0; k < runs; k++) { fn(); }
        return Number(process.hrtime.bigint() - start) / 1e6 / runs;
    };
    const one = time(() => { md(body); comments.forEach((c) => md(c)); }, 20);
    const four = time(() => md(body + body + body + body), 5);
    const single = time(() => md(body), 20);
    console.log('     ' + bytes + ' bytes: ' + single.toFixed(2) + ' ms; with five comments ' + one.toFixed(2) + ' ms; four times the text ' + four.toFixed(2) + ' ms');
    assert.ok(one < 60, 'the description and five comments in ' + one.toFixed(1) + ' ms (budget 60 ms)');
    assert.ok(four < single * 4 * 3 + 5, 'four times the text in ' + four.toFixed(1) + ' ms, one in ' + single.toFixed(1) + ' ms: not linear');
});

if (failed) {
    console.log('\n' + failed + ' failed');
    process.exit(1);
}
console.log('\nall ok');
