#!/usr/bin/env node
// ExmentPM: the settings tab's pane (its markup, words and script, about 200 KB, and the reads behind it) is
// read when the tab is first shown - or while a pointer rests on the tab - not with every page of a project
// its manager opens. A direct link to the tab (#settings) shows it as before: the router marks the screen,
// and the pane is read then.
//
//   node project-management/tools/test-pm-settings-lazy.js
//
// The loader in index.blade.php is run with a small fake document; the page, the controller and the pane
// are read for what decides who gets the pane.
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const assert = require('assert');

const PM = path.join(__dirname, '..', 'ExmentPM');
const read = (p) => fs.readFileSync(path.join(PM, p), 'utf8').replace(/\r\n/g, '\n');
const INDEX = read('resources/views/index.blade.php');
const SETTINGS = read('resources/views/_settings.blade.php');
const CTL = read('PmPortalController.php');

let failed = 0;
async function test(name, fn) {
    try { await fn(); console.log('ok   ' + name); } catch (e) { failed++; console.log('FAIL ' + name + '\n     ' + (e && e.stack ? e.stack.split('\n').slice(0, 3).join('\n     ') : e)); }
}

// the loader: the script right after the placeholder of the pane
function loaderSource() {
    const at = INDEX.indexOf('id="pp-settings" data-pp-lazy=');
    assert.ok(at > 0, 'the placeholder of the pane is in index.blade.php');
    const start = INDEX.indexOf('<script>', at) + '<script>'.length;
    const end = INDEX.indexOf('</script>', start);
    return INDEX.slice(start, end)
        .replace("@json(\\App\\Plugins\\ExmentPM\\PortalDefinition::trans('hc_fail'))", '"could not read"')
        .replace("@json($lang['m_loading'])", '"loading"');
}

// a small document: the placeholder section, the settings tab, the page's listeners
function page(opts) {
    opts = opts || {};
    const listeners = {};
    const classes = new Set(opts.on ? ['bl-screen', 'on'] : ['bl-screen']);
    const inserted = [];
    let observer = null;
    const node = (tag, text) => ({ tagName: tag, textContent: text || '', text: text || '' });
    const spin = { textContent: 'loading', innerHTML: '' };
    const host = {
        id: 'pp-settings', attrs: { 'data-pp-lazy': '/admin/plugins/exment_pm/PJ?pp_settings=1' }, kids: [spin],
        classList: { contains: (c) => classes.has(c), add: (c) => { classes.add(c); if (observer) { observer(); } } },
        getAttribute(k) { return k in this.attrs ? this.attrs[k] : null; },
        removeAttribute(k) { delete this.attrs[k]; },
        querySelector(sel) { return sel === '.pp-set-spin' && this.kids.indexOf(spin) >= 0 ? spin : null; },
        appendChild(c) {
            if (c.from) { c.from.firstChildren.splice(c.from.firstChildren.indexOf(c), 1); c.from = null; }
            this.kids.push(c);
            return c;
        },
        set innerHTML(v) { if (v === '') { this.kids = []; } },
        get innerHTML() { return ''; },
    };
    const parent = { insertBefore(n, ref) { inserted.push({ n, before: ref }); return n; } };
    host.parentNode = parent;
    const tabListeners = [];
    const tab = { addEventListener: (ev, fn) => tabListeners.push({ ev, fn }), closest: (s) => (s === '[data-scr="settings"]' ? tab : null) };
    const fetches = [];
    const ctx = {
        setTimeout: (fn) => fn(),
        document: {
            getElementById: (id) => (id === 'pp-settings' && !opts.gone ? host : null),
            querySelectorAll: (sel) => (sel === '[data-scr="settings"]' ? [tab] : []),
            addEventListener: (ev, fn) => { (listeners[ev] = listeners[ev] || []).push(fn); },
            removeEventListener: (ev, fn) => { listeners[ev] = (listeners[ev] || []).filter((f) => f !== fn); },
            createElement(tag) {
                if (tag === 'template') {
                    const tpl = { content: null };
                    Object.defineProperty(tpl, 'innerHTML', {
                        set(html) {
                            const styles = (html.match(/<style>[\s\S]*?<\/style>/g) || []).map((s) => node('STYLE', s));
                            const scripts = (html.match(/<script>([\s\S]*?)<\/script>/g) || []).map((s) => node('SCRIPT', s.replace(/<\/?script>/g, '')));
                            const sec = /<section[^>]*id="pp-settings"[^>]*>([\s\S]*?)<\/section>/.exec(html);
                            const pane = sec ? { firstChildren: [] } : null;
                            if (pane) {
                                const kid = node('DIV', sec[1]);
                                kid.from = pane;
                                pane.firstChildren.push(kid);
                                Object.defineProperty(pane, 'firstChild', { get() { return this.firstChildren[0] || null; } });
                            }
                            tpl.content = {
                                querySelector: (s) => (s === '#pp-settings' ? pane : null),
                                querySelectorAll: (s) => (s === 'style' ? styles : s === 'script' ? scripts : []),
                            };
                        },
                    });
                    return tpl;
                }
                return node(tag.toUpperCase(), '');
            },
        },
        MutationObserver: function (fn) { this.observe = () => { observer = fn; }; this.disconnect = () => { observer = null; }; },
        fetch: (url, init) => {
            fetches.push({ url, init });
            const r = opts.answers ? opts.answers.shift() : { status: 200, mark: '1', body: '<style>.pp-set{}</style><section class="bl-screen" id="pp-settings"><div class="pp-set">pane</div></section><script>window.booted = 1;</script>' };
            return Promise.resolve({ ok: r.status >= 200 && r.status < 300, status: r.status, headers: { get: (h) => (h === 'X-PP-Settings' ? (r.mark || null) : null) }, text: () => Promise.resolve(r.body || '') });
        },
    };
    vm.runInNewContext(loaderSource(), ctx);
    const settle = () => new Promise((resolve) => setImmediate(resolve));
    return {
        host, spin, fetches, inserted, settle,
        show: () => host.classList.add('on'),
        hover: () => tabListeners.filter((l) => l.ev === 'pointerenter').forEach((l) => l.fn()),
        clickTab: () => (listeners.click || []).forEach((fn) => fn({ target: tab })),
    };
}

(async function () {
    await test('the page without the tab shown: the pane is not read', async () => {
        const p = page();
        await p.settle();
        assert.strictEqual(p.fetches.length, 0);
    });

    await test('the tab shown: the pane is read once, with the session, and put in place (style before, script run after)', async () => {
        const p = page();
        p.show();
        await p.settle();
        assert.strictEqual(p.fetches.length, 1);
        assert.strictEqual(p.fetches[0].url, '/admin/plugins/exment_pm/PJ?pp_settings=1');
        assert.strictEqual(p.fetches[0].init.credentials, 'same-origin');
        assert.ok(p.host.kids.some((k) => /pane/.test(k.textContent)), 'the markup of the pane is in the section');
        assert.strictEqual(p.host.getAttribute('data-pp-lazy'), null, 'no longer waiting');
        assert.ok(p.inserted.some((i) => i.n.tagName === 'STYLE' && i.before === p.host), 'its style before the section');
        assert.ok(p.inserted.some((i) => i.n.tagName === 'SCRIPT' && /window\.booted = 1/.test(i.n.text)), 'its script, as a new script (it runs)');
        p.show();
        p.clickTab();
        await p.settle();
        assert.strictEqual(p.fetches.length, 1, 'shown again: not read again');
    });

    await test('a direct link to the tab (#settings): the screen is shown before the loader runs, the pane is read at once', async () => {
        const p = page({ on: true });
        await p.settle();
        assert.strictEqual(p.fetches.length, 1);
    });

    await test('a pointer resting on the tab reads the pane ahead (once)', async () => {
        const p = page();
        p.hover();
        p.hover();
        await p.settle();
        assert.strictEqual(p.fetches.length, 1);
        p.show();
        await p.settle();
        assert.strictEqual(p.fetches.length, 1, 'shown after: already there');
    });

    await test('refused (not the manager) or not the pane (a page of an error): nothing put in place, said so; a click on the tab tries again', async () => {
        const p = page({ answers: [{ status: 403 }, { status: 200, body: '<html>an error page</html>' }, { status: 200, mark: '1', body: '<section id="pp-settings">pane</section>' }] });
        p.show();
        await p.settle();
        assert.strictEqual(p.fetches.length, 1);
        assert.strictEqual(p.spin.textContent, 'could not read');
        assert.ok(p.host.getAttribute('data-pp-lazy'), 'still waiting');
        p.clickTab();
        await p.settle();
        assert.strictEqual(p.fetches.length, 2);
        assert.strictEqual(p.spin.textContent, 'could not read', 'an answer without X-PP-Settings is not the pane');
        p.clickTab();
        await p.settle();
        assert.strictEqual(p.fetches.length, 3);
        assert.strictEqual(p.host.getAttribute('data-pp-lazy'), null);
    });

    await test('the page: the placeholder only for the manager and never in a light page; the pane in the page when lazy_settings is off', () => {
        const block = INDEX.slice(INDEX.indexOf("@if($canManage && empty($light))"), INDEX.indexOf('{{-- in-portal form modal'));
        assert.ok(block.indexOf('@if(!empty($settings_url))') > 0 && block.indexOf('data-pp-lazy="{{ $settings_url }}"') > 0);
        assert.ok(block.indexOf("@else\n        @include(\\App\\Plugins\\ExmentPM\\PortalDefinition::view('_settings'))") > 0, 'off: the pane in the page, as before');
        assert.ok(/'settings_url' => static::settingsLazy\(\) \? PortalDefinition::projectUrl\(\$project\) \. '\?pp_settings=1' : null/.test(CTL));
        assert.ok(/config\('exment\.pmportal\.lazy_settings', true\)/.test(CTL));
    });

    await test('the pane alone (show?pp_settings=1): the manager only (403 for anybody else), marked, never kept by the browser', () => {
        const fn = CTL.slice(CTL.indexOf('protected function settingsPane('), CTL.indexOf('protected function settingsPane(') + 1400);
        assert.ok(/if \(!PortalMembership::canManage\(\$project\)\) \{\s*return response\('', 403/.test(fn));
        assert.ok(fn.indexOf("'X-PP-Settings' => '1'") > 0 && fn.indexOf("'Cache-Control' => 'no-store, private'") > 0);
        // asked through show(): after the project is found (its rights) and before the page is built
        const show = CTL.slice(CTL.indexOf('public function show('), CTL.indexOf('public function show(') + 3000);
        assert.ok(show.indexOf("$project = $this->findProject($id);") < show.indexOf("$request->query('pp_settings') === '1'"));
        assert.ok(show.indexOf("$request->query('pp_settings') === '1'") < show.indexOf('$this->wholePayload($project)'));
    });

    await test('the pane\'s script starts when it is run after the page was read (not only on DOMContentLoaded)', () => {
        assert.ok(/if \(document\.readyState === 'loading'\) \{\s*document\.addEventListener\('DOMContentLoaded', boot\);\s*\} else \{\s*boot\(\);\s*\}/.test(SETTINGS));
        assert.ok(/var host = document\.getElementById\('pp-settings'\);/.test(SETTINGS), 'it finds the section it was put in');
        assert.ok(SETTINGS.indexOf('maybeLoad();') > 0, 'and reads the project when the screen is open');
    });

    console.log(failed === 0 ? 'all passed' : failed + ' failed');
    process.exit(failed === 0 ? 0 : 1);
})();
