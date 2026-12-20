#!/usr/bin/env node
// ExmentPM: the parent issue on the rows of the lists across the projects, and 「親ごと」
// (担当者別 by-assignee, 今日 my-tasks, ダッシュボード list, すべてのプロジェクトの課題 all-issues,
// the search and 最近見た of the top bar). The scripts of the pages read as JavaScript, the
// grouping keeps the order of the rows, what comes from an issue goes through escaping or
// textContent, and the setting is kept per person.
//
//   node project-management/tools/test-pm-parents.js
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const read = (...p) => fs.readFileSync(path.join(PM, ...p), 'utf8').replace(/\r\n/g, '\n');
const view = (f) => read('resources', 'views', f);
let failed = 0;
function test(name, fn) {
    try { fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.message)); }
}

// the scripts of a view (Blade values as null, so the JavaScript around them can be read)
function scripts(src) {
    const out = [];
    const re = /<script>([\s\S]*?)<\/script>/g;
    let m;
    while ((m = re.exec(src)) !== null) {
        out.push(noBlade(m[1]));
    }
    return out;
}
// @json( ... ) (its brackets balanced) and {!! ... !!} as null
function noBlade(s) {
    let out = '';
    let at = 0;
    for (let i = s.indexOf('@json(', at); i >= 0; i = s.indexOf('@json(', at)) {
        let depth = 0;
        let j = i + 5;
        for (; j < s.length; j++) {
            if (s[j] === '(') { depth++; }
            if (s[j] === ')') { depth--; if (depth === 0) { break; } }
        }
        out += s.slice(at, i) + 'null';
        at = j + 1;
    }
    return (out + s.slice(at)).replace(/\{!![\s\S]*?!!\}/g, 'null');
}
// one function of a script, by its name, as text
function fnText(src, name) {
    const at = src.indexOf('function ' + name + '(');
    assert.ok(at >= 0, name + ' is there');
    let depth = 0;
    for (let i = src.indexOf('{', at); i < src.length; i++) {
        if (src[i] === '{') { depth++; }
        if (src[i] === '}') { depth--; if (depth === 0) { return src.slice(at, i + 1); } }
    }
    throw new Error(name + ' has no end');
}

const pages = {
    'by-assignee.blade.php': 'asg',
    'my-tasks.blade.php': 'today',
    'all-issues.blade.php': 'all',
};
const pa = (id) => ({ id: id, k: 'PM-' + id, s: 'P' + id, u: '/pm/1#issue-' + id });
const rows = [
    { id: 1, pa: pa(20) },
    { id: 2, pa: null },
    { id: 3, pa: pa(10) },
    { id: 4, pa: pa(20) },
    { id: 5 },
];

Object.keys(pages).forEach((f) => {
    const src = view(f);
    const all = scripts(src);
    const main = all.filter((s) => s.indexOf('byParent') >= 0)[0] || '';
    test(f + ': the script reads as JavaScript', () => {
        assert.ok(main.length > 1000);
        all.forEach((s, i) => new vm.Script(s, { filename: f + ' (script ' + i + ')' }));
    });
    test(f + ': 「親ごと」 groups in the order of the rows, 「親なし」 last', () => {
        const byParent = vm.runInNewContext('(' + fnText(main, 'byParent') + ')');
        const g = byParent(rows);
        assert.strictEqual(JSON.stringify(g.map((x) => (x.pa ? x.pa.id : null))), '[20,10,null]');
        assert.strictEqual(JSON.stringify(g.map((x) => x.rows.map((r) => r.id))), '[[1,4],[3],[2,5]]');
        assert.strictEqual(byParent([]).length, 0);
    });
    test(f + ': kept per person, for this list (pp_bypar.u<id>, "' + pages[f] + '")', () => {
        assert.ok(main.indexOf("'pp_bypar.u' + String(") >= 0);
        assert.ok(main.indexOf('v.' + pages[f] + ' = 1;') >= 0 && main.indexOf('delete v.' + pages[f] + ';') >= 0);
        assert.ok(main.indexOf('aria-pressed') >= 0, 'the button says whether it is on');
    });
    test(f + ': the parent goes through escaping; its link is beside the rows (data-pp-aside)', () => {
        const esc = f === 'my-tasks.blade.php' ? 'h' : 'esc';
        ['pa.u', 'pa.k', 'pa.s'].forEach((v) => {
            assert.ok(main.indexOf(esc + '(r.' + v) >= 0 || main.indexOf(esc + '(g.' + v) >= 0, v + ' is escaped');
            // anywhere else only inside esc( ... ) (the title: the word, the key and the subject together)
            assert.ok(main.indexOf("'>' + r." + v) < 0 && main.indexOf("'>' + g." + v) < 0, v + ' is never put in raw');
        });
        assert.ok(main.indexOf('data-pp-aside') >= 0);
        assert.ok(main.indexOf('pp-sr') >= 0 && src.indexOf('.pp-sr{position:absolute;width:1px;height:1px;') >= 0, 'a word for screen readers');
    });
    test(f + ': the words of the button and the groups are given to the page', () => {
        ['by_parent', 'by_parent_help', 'no_parent', 'parent'].forEach((k) => assert.ok(src.indexOf("'" + k + "'") >= 0 || src.indexOf("all." + k) >= 0, k));
    });
});

test('担当者別: 「親ごと」 draws again without asking the server; a group header spans the columns', () => {
    const main = scripts(view('by-assignee.blade.php')).filter((s) => s.indexOf('byParent') >= 0)[0];
    assert.ok(main.indexOf("if (ev.target.closest('#pp-g-bypa')) { S.byPa = !S.byPa; paSave(S.byPa); closePop(); draw(); return; }") >= 0);
    assert.ok(main.indexOf('var cols = 6 + (withAs ? 1 : 0) + (withPj ? 1 : 0);') >= 0 && main.indexOf('scope="colgroup"') >= 0);
});

test('ダッシュボード: rows carry their parent; 「親ごと」 moves the rows and puts them back', () => {
    const src = view('list.blade.php');
    assert.ok(src.indexOf('data-pa-id="{{ $pa[\'id\'] }}" data-pa-k="{{ $pa[\'k\'] }}" data-pa-s="{{ $pa[\'s\'] }}" data-pa-u="{{ $pa[\'u\'] }}"') >= 0);
    assert.ok(src.indexOf('<span class="k">{{ $pa[\'k\'] }}</span>{{ $pa[\'s\'] }}</a>') >= 0, 'escaped by Blade');
    // line 1 the project, the key and the subject only (the subject starts at one place in every
    // row); the parent a link of its own at the start of line 2, cut with … (the whole on hover)
    const rowAt = src.indexOf('<a class="pp-row"');
    assert.ok(src.slice(rowAt, src.indexOf('</a>', rowAt)).indexOf('class="pa"') < 0, 'no parent inside the row');
    assert.ok(src.indexOf('<div class="{{ $key === \'unread\' ? \'pp-uline\' : \'pp-pline\' }}">') >= 0, 'line 2: 未読 its meta line, the other tabs a line of their own');
    assert.ok(src.indexOf('@if($pa)<a class="pa" href="{{ $pa[\'u\'] }}" data-pp-aside data-pp-subject="{{ $pa[\'s\'] }}" title=') >= 0, 'the parent first on line 2, beside the rows');
    assert.ok(src.indexOf('.pp-dash .pp-uline .pa,.pp-dash .pp-pline .pa{flex:0 1 auto;max-width:45%;min-width:0;overflow:hidden;text-overflow:ellipsis;') >= 0, 'cut with …');
    const all = scripts(src);
    all.forEach((s, i) => new vm.Script(s, { filename: 'list.blade.php (script ' + i + ')' }));
    const main = all.filter((s) => s.indexOf("getElementById('pp-bypa')") >= 0)[0];
    assert.ok(main.indexOf("var KEY = 'pp_bypar.u' + String(ME);") >= 0 && main.indexOf('v.dash = 1;') >= 0);
    assert.ok(main.indexOf("it.setAttribute('data-pp-i', String(i))") >= 0, 'the order they came in is kept');
    // the 最近見た tab: the parent from the entry
    assert.ok(main.indexOf("a.setAttribute('data-pa-u', String(e.pu));") >= 0 && main.indexOf('pk.textContent = String(e.pk);') >= 0);
    assert.ok(main.indexOf("wrap.className = 'pp-prow';") >= 0 && main.indexOf("line.className = 'pp-pline';") >= 0, '最近見た: the parent on line 2 too');
    assert.ok(main.indexOf("c.classList.contains('pp-prow')") >= 0, '「親ごと」 moves a row with its parent line');
});

test('ダッシュボード: grouping run on a small DOM (order kept, 「親なし」 last, back again)', () => {
    const src = scripts(view('list.blade.php')).filter((s) => s.indexOf("getElementById('pp-bypa')") >= 0)[0];
    const start = src.indexOf('    // ---- 親ごと');
    const end = src.indexOf('    // ---- star');
    const part = src.slice(start, end);
    // a tiny DOM
    function node(tag, cls, attrs) {
        const n = {
            tagName: tag, children: [], attrs: Object.assign({}, attrs || {}), parentNode: null, textContent: '',
            className: cls || '',
            get classList() {
                const self = this;
                return {
                    contains(c) { return String(self.className).split(' ').indexOf(c) >= 0; },
                    toggle(c, on) { const l = String(self.className).split(' ').filter((x) => x && x !== c); if (on) { l.push(c); } self.className = l.join(' '); }
                };
            },
            getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; },
            setAttribute(k, v) { this.attrs[k] = String(v); },
            hasAttribute(k) { return k in this.attrs; },
            appendChild(c) { if (c.frag) { c.children.slice().forEach((x) => this.appendChild(x)); c.children = []; return c; } if (c.parentNode) { c.parentNode.removeChild(c); } c.parentNode = this; this.children.push(c); return c; },
            removeChild(c) { this.children = this.children.filter((x) => x !== c); c.parentNode = null; return c; },
            insertBefore(c, ref) { const list = c.frag ? c.children.slice() : [c]; if (c.frag) { c.children = []; } list.forEach((x) => { if (x.parentNode) { x.parentNode.removeChild(x); } x.parentNode = this; }); const at = ref ? this.children.indexOf(ref) : -1; if (at < 0) { this.children.push(...list); } else { this.children.splice(at, 0, ...list); } return c; },
            querySelector(sel) { if (sel === 'a.pp-row') { return this.children.filter((x) => x.tagName === 'A')[0] || null; } if (sel === ':scope > .pp-more') { return this.children.filter((x) => x.classList.contains('pp-more'))[0] || null; } return null; },
            querySelectorAll(sel) { if (sel === ':scope > .pp-pah') { return this.children.filter((x) => x.classList.contains('pp-pah')); } return []; },
            addEventListener(t, f) { this.on = f; }
        };
        return n;
    }
    const body = node('DIV', '', { 'data-body': 'assigned' });
    const row = (id, p) => node('A', 'pp-row', p ? { id: String(id), 'data-pa-id': String(p), 'data-pa-k': 'PM-' + p, 'data-pa-s': 'P' + p, 'data-pa-u': '/p#issue-' + p } : { id: String(id) });
    [row(1, 20), row(2), row(3, 10), row(4, 20)].forEach((r) => body.appendChild(r));
    const more = node('DIV', 'pp-more');
    body.appendChild(more);
    const btn = node('BUTTON', 'pp-bypa', { 'data-none': '親なし', 'data-parent': '親課題' });
    const store = {};
    const root = node('DIV', 'pp-dash');
    root.querySelectorAll = (sel) => (sel === '[data-body]' ? [body] : []);
    const document = {
        getElementById: (id) => (id === 'pp-bypa' ? btn : null),
        createElement: (t) => node(t.toUpperCase()),
        createDocumentFragment: () => Object.assign(node('#frag'), { frag: true }),
        createTextNode: (t) => ({ text: t, tagName: '#text', classList: { contains() { return false; } } }),
    };
    const localStorage = { getItem: (k) => (k in store ? store[k] : null), setItem: (k, v) => { store[k] = v; } };
    vm.runInNewContext(part, { document, localStorage, root, ME: 7, JSON, String, Number, Array, Object });
    const order = () => body.children.map((c) => (c.classList.contains('pp-pah') ? 'H' : c.classList.contains('pp-more') ? 'M' : c.attrs.id));
    assert.deepStrictEqual(order(), ['1', '2', '3', '4', 'M'], 'off: as it came');
    btn.on();
    assert.deepStrictEqual(order(), ['H', '1', '4', 'H', '3', 'H', '2', 'M'], 'on: by parent, 「親なし」 last, before 「もっと」');
    assert.strictEqual(JSON.parse(store['pp_bypar.u7']).dash, 1, 'kept per person');
    assert.strictEqual(btn.getAttribute('aria-pressed'), 'true');
    btn.on();
    assert.deepStrictEqual(order(), ['1', '2', '3', '4', 'M'], 'off again: the order it came in');
    assert.ok(!('dash' in JSON.parse(store['pp_bypar.u7'])));
});

test('the bar: the search and 最近見た show the parent as text (the line is the link to the issue)', () => {
    const tb = read('resources', 'js', 'topbar.js');
    const fn = fnText(tb, 'subjectWithParent');
    assert.ok(fn.indexOf('innerHTML') < 0, 'text only');
    assert.ok(tb.indexOf('a.appendChild(subjectWithParent(e.s, e.pk, e.ps));') >= 0, '最近見た');
    assert.ok(tb.indexOf('a.appendChild(subjectWithParent(it.s, it.pa && it.pa.k, it.pa && it.pa.s));') >= 0, 'the search');
    assert.ok(view('_topbar.blade.php').indexOf("'parent' => PortalDefinition::trans('all.parent'),") >= 0);
    assert.ok(read('resources', 'css', 'topbar.css').indexOf('.pp-top .pp-top-mi .nm.pp-top-wpa{display:flex;flex-direction:column;}') >= 0);
});

test('最近見た: the issue screen keeps the parent with the entry (when it is one of the project)', () => {
    const r = read('resources', 'js', 'src', 'routing.js');
    const fn = fnText(r, 'recentPush');
    assert.ok(fn.indexOf('var parent = i.parent ? issueById(i.parent) : null;') >= 0);
    ['entry.pk', 'entry.ps', 'entry.pu'].forEach((k) => assert.ok(fn.indexOf(k + ' = ') >= 0, k));
});

test('the issue panel: a parent link is not one of the list\'s issues (data-pp-aside); the subject of a menu line is its own part', () => {
    const p = read('resources', 'js', 'issue-panel.js');
    assert.ok(p.indexOf("var aside = !!(a.hasAttribute && a.hasAttribute('data-pp-aside'));") >= 0);
    assert.ok(p.indexOf("if (link !== a && link.hasAttribute && link.hasAttribute('data-pp-aside')) { return; }") >= 0);
    assert.ok(p.indexOf("if (s && s.querySelector && s.querySelector('.t')) { s = s.querySelector('.t'); }") >= 0);
});

if (failed) { console.log('\n' + failed + ' failed'); process.exit(1); }
console.log('\nall passed');
