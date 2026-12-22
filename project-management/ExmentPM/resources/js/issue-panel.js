// ExmentPM: an issue opened over the list it was clicked in, in a panel that comes in from the
// right, instead of leaving the page. One per document (pjax keeps the document), loaded by the
// top bar, so every page of the portal has it.
//
// What the panel shows is the issue's screen of the project's page, in a frame: the same view,
// the same script, the same requests and the same checks on the server as when the issue is
// opened by its address. Nothing about an issue is drawn a second time here. The frame reads the
// light page of the issue (<project page>?pp_issue=<key>): that page with one issue alone, as a
// plain document without the admin's menu, header and scripts. One request for each issue shown -
// never when the page loads. A pointer resting on an issue (or the focus on its link) reads that
// issue ahead, one at a time and kept for a short while, and makes the frame (an empty light page)
// if there is none yet, so the click finds both ready (see "read ahead" below). The frame is also
// made once the page is loaded and the browser is at rest (see "the frame made at rest"): the
// first click of a page then does not wait for it either.
//
// A list opens it in one of two ways:
//   - a plain click on a link to an issue (<project page>#issue-<key>) is caught here; the other
//     links to issues around it, in the order they are on the screen, are what ‹ › walk through;
//   - window.PmIssuePanel.open({ items: [{ url, key, subject }, ...], index, from }) with the
//     list's own order (the issue list of a project does this: all its pages, filtered and sorted).
// Ctrl / Cmd / Shift + click and the middle button are left to the browser: the issue's own page.
//
// The address of the page takes the issue's hash (#issue-<key>) while the panel is open, so Back
// closes it. document gets the event "pp:issue-panel" (detail.type: open, shown, close) for the
// page under it: an unread row can go, a list can look for changes.
(function () {
    'use strict';
    if (window.PmIssuePanel) { return; }

    var FRAME_ATTR = 'data-pp-issue-frame';
    var FOLLOW_ATTR = 'data-pp-issue-follow';
    var EVENT = 'pp:issue-panel';
    var STATE_KEY = 'ppIssuePanel';
    var FRAME_IDLE_MS = 10 * 60 * 1000;
    // How long a click waits for the empty light page made ahead (still loading) before the issue's
    // own light page is read in a new frame instead: only for a request that hangs. A server that is
    // merely slow answers the empty page sooner than it would build a whole light page beside it -
    // after 2.5 s the frame was given up on a busy site and the issue built twice (207, production).
    var PP_SHELL_WAIT_MS = 15000;

    // The page inside the panel's frame: nothing opens from there (its script talks to the page
    // that holds the panel, see src/panel.js).
    var framed = false;
    try { framed = !!(window.frameElement && window.frameElement.hasAttribute(FRAME_ATTR)); } catch (e) { framed = false; }
    if (framed) {
        window.PmIssuePanel = {
            framed: true,
            open: function () { return false; },
            mode: function () { return 'panel'; },
            setMode: function () {},
            close: function () {},
            isOpen: function () { return false; },
            addResolver: function () {}
        };
        return;
    }

    /* ------------------------------------------------ addresses ---------- */
    // The address of the portal's pages (<admin>/plugins/exment_pm), from the top bar.
    function portalBase() {
        var bar = document.getElementById('pp-top');
        var search = bar ? String(bar.getAttribute('data-search-url') || '') : '';
        if (!search) { return ''; }
        var a = document.createElement('a');
        a.href = search;
        return a.pathname.replace(/\/search\/?$/, '');
    }
    // An address that names an issue of a project: { page, ref, hash, url } or null.
    // page: the project's page without the hash; hash: "issue-<key>" (with ?c=<comment> kept in url).
    function parseIssueUrl(href, base, origin) {
        var m = String(href || '').match(/^(https?:\/\/[^\/?#]+)([^?#]*)(\?[^#]*)?#issue-([^?&#]+)(\?.*)?$/);
        if (!m) { return null; }
        if (origin && m[1] !== origin) { return null; }
        var path = m[2].replace(/\/+$/, '');
        if (!base || path.indexOf(base + '/') !== 0) { return null; }
        var code = path.slice(base.length + 1);
        if (!code || code.indexOf('/') >= 0) { return null; }
        // the editor has an address of its own (#issue-<key>?edit): not the panel's
        if (m[5] && /(^\?|&)edit(=|&|$)/.test(m[5])) { return null; }
        var ref = m[4];
        try { ref = decodeURIComponent(ref); } catch (e) { /* as it is */ }
        return {
            page: m[1] + path,
            ref: ref,
            hash: 'issue-' + m[4],
            url: m[1] + path + '#issue-' + m[4] + (m[5] || '')
        };
    }
    function sameIssue(a, b) {
        return !!a && !!b && a.page === b.page && String(a.ref).toUpperCase() === String(b.ref).toUpperCase();
    }

    /* ------------------------------------------------ the list around a link */
    // Where a list ends: the links to issues inside the nearest of these are one list.
    var LIST_EDGE = '[data-pp-issue-list],[data-body],tbody,ul,ol,.pp-top-menu,.pp-ntc-list,.bl-screen,[data-panel]';
    function visible(el) {
        return !!(el && (el.offsetParent !== null || (el.getClientRects && el.getClientRects().length)));
    }
    function textOf(el) {
        return String((el && el.textContent) || '').replace(/\s+/g, ' ').trim();
    }
    // The key and the subject a row shows, for the panel's head until the issue itself says them.
    function labelOf(a, hit) {
        var k = a.querySelector ? a.querySelector('.key,.cd,.bl-key') : null;
        // the hash names the issue by its key, unless it is the bare number of an old link
        var key = k ? textOf(k) : (/^\d+$/.test(hit.ref) ? '' : hit.ref);
        // The subject from the part of the row that is the subject, or from what the row says it
        // is (data-pp-subject, title), or from a link that is nothing but text. Never the whole
        // text of a row with several parts (a line of the feed: who, when, the project ...): the
        // head then waits for the issue's own page to say its subject.
        var s = a.querySelector ? a.querySelector('.sub,.nm,.sj') : null;
        // a subject with its parent issue above it (the menus of the bar): the subject's own part
        if (s && s.querySelector && s.querySelector('.t')) { s = s.querySelector('.t'); }
        var plain = !a.children || !a.children.length;
        var subject = s ? textOf(s) : (String(a.getAttribute('data-pp-subject') || a.getAttribute('title') || '') || (plain ? textOf(a) : ''));
        if (subject === key || subject.toUpperCase() === String(hit.ref).toUpperCase()) { subject = ''; }
        return { key: key, subject: subject };
    }
    // The nearest thing around a link that holds a list: a marked edge, else the first parent
    // (a few steps up) that holds links to more than one issue.
    function edgeOf(a, base, origin) {
        // a list a page marked as one (several tables of one list) before the nearest table or tab
        var edge = a.closest ? (a.closest('[data-pp-issue-list]') || a.closest(LIST_EDGE)) : null;
        if (edge) { return edge; }
        var el = a.parentElement;
        for (var up = 0; el && el !== document.body && up < 5; up++, el = el.parentElement) {
            var seen = {};
            var n = 0;
            Array.prototype.forEach.call(el.querySelectorAll('a[href*="#issue-"]'), function (link) {
                var h = parseIssueUrl(link.href, base, origin);
                if (h && !seen[h.page + '#' + h.ref]) { seen[h.page + '#' + h.ref] = true; n++; }
            });
            if (n > 1) { return el; }
        }
        return null;
    }
    // The issues of the list the link is in, in the order of the screen: { items, index }.
    function listAround(a, hit, base, origin) {
        var edge = edgeOf(a, base, origin);
        // A link beside the rows (the parent issue over a row, data-pp-aside) is not one of the
        // list's issues: left out of the walk, and opened on its own.
        var aside = !!(a.hasAttribute && a.hasAttribute('data-pp-aside'));
        var links = edge && !aside ? Array.prototype.slice.call(edge.querySelectorAll('a[href]')) : [a];
        var items = [];
        var index = -1;
        links.forEach(function (link) {
            if (link !== a && !visible(link)) { return; }
            if (link !== a && link.hasAttribute && link.hasAttribute('data-pp-aside')) { return; }
            var h = link === a ? hit : parseIssueUrl(link.href, base, origin);
            if (!h) { return; }
            var at = -1;
            items.forEach(function (it, n) { if (sameIssue(it, h)) { at = n; } });
            if (at < 0) {
                var label = labelOf(link, h);
                items.push({ url: h.url, page: h.page, ref: h.ref, hash: h.hash, key: label.key, subject: label.subject, el: link });
                at = items.length - 1;
            } else if (!items[at].subject) {
                // a row with two links (the key, then the subject): the words of the second
                items[at].subject = labelOf(link, h).subject;
            }
            if (link === a) { index = at; }
        });
        if (index < 0) {
            var own = labelOf(a, hit);
            items = [{ url: hit.url, page: hit.page, ref: hit.ref, hash: hit.hash, key: own.key, subject: own.subject, el: a }];
            index = 0;
        }
        return { items: items, index: index, edge: edge };
    }
    // A link the server leads on to an issue (a notice of the bell: it is marked read on the
    // way): the links like it around, in their order. Which issue each is, the frame says.
    function followAround(a) {
        var edge = a.closest ? a.closest(LIST_EDGE) : null;
        var links = edge ? Array.prototype.slice.call(edge.querySelectorAll('a[' + FOLLOW_ATTR + ']')) : [a];
        var items = [];
        var index = 0;
        links.forEach(function (link) {
            if (link !== a && !visible(link)) { return; }
            var s = link.querySelector ? link.querySelector('.s,.sub,.nm') : null;
            if (link === a) { index = items.length; }
            items.push({ url: link.href, follow: true, key: '', subject: s ? textOf(s) : textOf(link), el: link });
        });
        return { items: items, index: index, edge: edge };
    }
    // Items given by a page: an address each, the rest filled in.
    function normalize(items, base, origin) {
        var out = [];
        (items || []).forEach(function (it) {
            if (it && it.follow && String(it.url || '').indexOf(origin + '/') === 0) {
                out.push({ url: String(it.url), page: '', ref: '', hash: '', follow: true, key: String(it.key || ''), subject: String(it.subject || ''), el: it.el || null });
                return;
            }
            var h = it && parseIssueUrl(it.url, base, origin);
            if (!h) { return; }
            out.push({ url: h.url, page: h.page, ref: h.ref, hash: h.hash, key: String(it.key || ''), subject: String(it.subject || ''), el: it.el || null,
                // what the list knows of it besides (its status, its assignees): said while its page is on its way
                st: String(it.st || ''), as: String(it.as || '') });
        });
        return out;
    }

    /* ------------------------------------------------ the panel ---------- */
    var S = {
        el: null,          // the panel's root, made at the first open
        frame: null,
        items: [],
        index: -1,
        open: false,
        from: null,        // what was clicked: the focus goes back to it
        edge: null,        // the list it is in, should the row be gone by then
        under: '',         // the hash of the page before the panel
        pushed: false,     // the panel's own entry is in the history
        asked: false,      // the frame was asked for the item and has not said "shown" yet
        loadTimer: null,
        idleTimer: null,   // the frame of a closed panel is let go after a while
        waitEnd: null      // ends the page's hold on its background requests (bgWait) while an issue is on its way
    };
    var resolvers = [];

    // The page's line of requests (src/core.js, window.ppQueue; a project's page only): while the
    // panel waits for an issue - its frame's page, the inside of its light page, what is read
    // ahead for a row about to be clicked - none of the page's background requests starts (the
    // parts of a big project's list, paged), and they go on once the issue is there (or the
    // panel is closed). Our requests do not go through that line, so the line is told. Answers
    // the function that ends the hold (nothing to end on a page without the line).
    function bgWait(p, maxMs) {
        try {
            var q = window.ppQueue;
            if (q && typeof q.userWait === 'function') { return q.userWait(p || null, maxMs); }
        } catch (e) { /* no line: nothing to hold */ }
        return function () {};
    }
    // The panel waits for its issue (load) until it is shown, missing, or the panel closed.
    function waitIssue() {
        if (!S.waitEnd) { S.waitEnd = bgWait(null, 10000); }
    }
    function waitIssueOver() {
        var end = S.waitEnd;
        S.waitEnd = null;
        if (end) { end(); }
    }

    // read once for each top bar (a page loaded through pjax brings its own): asked on every
    // movement of the pointer over a link (read ahead)
    var PAGE_DATA = { el: /** @type {any} */ (null), data: /** @type {any} */ ({}) };
    function pageData() {
        var el = document.getElementById('pp-topbar-data');
        if (el && el === PAGE_DATA.el) { return PAGE_DATA.data; }
        var data = {};
        try { data = JSON.parse((el && el.textContent) || '{}'); } catch (e) { data = {}; }
        PAGE_DATA.el = el;
        PAGE_DATA.data = data.panel || {};
        return PAGE_DATA.data;
    }
    // The user's choice: a click on an issue of a list opens it in the panel ('panel', the
    // default) or on the issue's own page as before the panel ('page'). Kept with the user's
    // settings on the server (it follows the person to another browser); each page brings it,
    // and a change made here holds for the pages this document shows after it.
    var chosenMode = null;
    function mode() {
        return chosenMode !== null ? chosenMode : (pageData().mode === 'page' ? 'page' : 'panel');
    }
    function paintMode() {
        var on = mode() === 'panel';
        Array.prototype.forEach.call(document.querySelectorAll('.pp-issue-open'), function (item) {
            item.setAttribute('aria-checked', on ? 'true' : 'false');
            var icon = item.querySelector('i');
            if (icon) { icon.className = 'fa ' + (on ? 'fa-check' : 'fa-fw'); }
        });
        var box = S.el ? S.el.querySelector('.pp-ipanel-mode input') : null;
        if (box) { box.checked = on; }
        // the same switch on a page (the issue's own screen, the toolbar of a list)
        Array.prototype.forEach.call(document.querySelectorAll('input.pp-issue-open-check'), function (c) { c.checked = on; });
    }
    function setMode(value) {
        var next = value === 'page' ? 'page' : 'panel';
        var was = mode();
        if (next === was) { paintMode(); return; }
        chosenMode = next;
        paintMode();
        var url = String(pageData().mode_url || '');
        var token = document.querySelector('meta[name="csrf-token"]');
        if (!url || !window.fetch) { return; }
        fetch(url, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.getAttribute('content') : '' },
            body: JSON.stringify({ issue_open: next })
        }).then(function (r) { if (!r.ok) { throw new Error(/** @type {any} */ (r.status)); } }).catch(function () {
            // not saved: the switch goes back, so it does not say what the next page will not do
            chosenMode = was;
            paintMode();
            if (window.toastr) { window.toastr.error('Error'); }
        });
    }
    function lang() {
        var L = pageData();
        return {
            title: L.title || 'Issue',
            prev: L.prev || 'Previous',
            next: L.next || 'Next',
            pos: L.pos || '%s / %s',
            own: L.own || 'Open in its own page',
            close: L.close || 'Close',
            back: L.back || 'Back',
            mode: L.mode_label || 'Open in the panel',
            loading: L.loading || 'Loading...',
            missing: L.missing || 'The issue was not found.'
        };
    }
    function emit(type, extra) {
        var detail = { type: type, item: S.items[S.index] || null, under: S.under };
        Object.keys(extra || {}).forEach(function (k) { detail[k] = extra[k]; });
        var ev;
        try {
            ev = new CustomEvent(EVENT, { detail: detail });
        } catch (e) {
            ev = document.createEvent('CustomEvent');
            ev.initCustomEvent(EVENT, false, false, detail);
        }
        document.dispatchEvent(ev);
    }
    function build() {
        if (S.el && S.el.parentNode) { return; }
        var t = lang();
        var el = document.createElement('div');
        el.className = 'pp-ipanel';
        el.hidden = true;
        el.innerHTML =
            '<div class="pp-ipanel-back"></div>' +
            '<span class="pp-ipanel-guard" data-edge="first" tabindex="0"></span>' +
            '<div class="pp-ipanel-box" role="dialog" aria-modal="true" aria-labelledby="pp-ipanel-title" tabindex="-1">' +
                '<div class="pp-ipanel-head">' +
                    // the way back to the list, where the hand already is (the left end); the same as the x and Esc
                    '<button type="button" class="pp-ipanel-return" data-act="close"><i class="fa fa-arrow-left" aria-hidden="true"></i><span></span></button>' +
                    '<button type="button" class="pp-ipanel-btn" data-act="prev"><i class="fa fa-angle-left" aria-hidden="true"></i></button>' +
                    '<span class="pp-ipanel-pos" aria-live="polite"></span>' +
                    '<button type="button" class="pp-ipanel-btn" data-act="next"><i class="fa fa-angle-right" aria-hidden="true"></i></button>' +
                    '<span class="pp-ipanel-title" id="pp-ipanel-title"><span class="k"></span><span class="s"></span></span>' +
                    '<label class="pp-ipanel-mode"><input type="checkbox" checked><span></span></label>' +
                    '<a class="pp-ipanel-own" data-pp-panel="off" data-nopjax><i class="fa fa-external-link" aria-hidden="true"></i><span></span></a>' +
                    '<button type="button" class="pp-ipanel-btn pp-ipanel-x" data-act="close"><i class="fa fa-times" aria-hidden="true"></i></button>' +
                '</div>' +
                '<div class="pp-ipanel-body">' +
                    '<div class="pp-ipanel-load" role="status"><i class="fa fa-spinner fa-spin" aria-hidden="true"></i> <span></span><div class="pp-ipanel-pre" hidden></div></div>' +
                    '<div class="pp-ipanel-msg" role="alert" hidden></div>' +
                '</div>' +
            '</div>' +
            '<span class="pp-ipanel-guard" data-edge="last" tabindex="0"></span>';
        var q = function (sel) { return el.querySelector(sel); };
        q('.pp-ipanel-return span').textContent = t.back;
        q('.pp-ipanel-mode span').textContent = t.mode;
        // off: from the next click on, an issue opens on its own page (this panel stays as it is)
        q('.pp-ipanel-mode input').addEventListener('change', function (ev) { setMode(ev.target.checked ? 'panel' : 'page'); });
        [['[data-act="prev"]', t.prev], ['[data-act="next"]', t.next], ['.pp-ipanel-x', t.close], ['.pp-ipanel-return', t.back]].forEach(function (b) {
            var btn = q(b[0]);
            btn.setAttribute('aria-label', b[1]);
            btn.title = b[1];
        });
        q('.pp-ipanel-own span').textContent = t.own;
        q('.pp-ipanel-own').title = t.own;
        q('.pp-ipanel-load span').textContent = t.loading;
        q('.pp-ipanel-box').setAttribute('aria-label', t.title);

        el.addEventListener('click', function (ev) {
            var act = ev.target.closest ? ev.target.closest('[data-act]') : null;
            if (act) {
                ev.preventDefault();
                var name = act.getAttribute('data-act');
                if (name === 'close') { close(); } else { step(name === 'prev' ? -1 : 1); }
                return;
            }
            if (ev.target.closest && ev.target.closest('.pp-ipanel-back')) { close(); return; }
            var own = ev.target.closest ? ev.target.closest('.pp-ipanel-own') : null;
            if (own && !(ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey || ev.button)) {
                ev.preventDefault();
                openOwnPage(own.href);
            }
        });
        // The focus stays in the panel: past its last control it comes round to the first, and
        // before the first it goes to the issue itself.
        el.addEventListener('focusin', function (ev) {
            var guard = ev.target.closest ? ev.target.closest('.pp-ipanel-guard') : null;
            if (!guard) { return; }
            if (guard.getAttribute('data-edge') === 'last') { firstControl().focus(); }
            else if (S.frame) { S.frame.focus(); }
            else { q('.pp-ipanel-x').focus(); }
        });
        document.body.appendChild(el);
        S.el = el;
    }
    function firstControl() {
        return S.el.querySelector('.pp-ipanel-return');
    }
    function fmt(pattern, a, b) {
        var n = 0;
        return String(pattern).replace(/%s/g, function () { n++; return n === 1 ? a : b; });
    }
    function paintHead() {
        var it = S.items[S.index];
        if (!S.el || !it) { return; }
        var t = lang();
        var many = S.items.length > 1;
        var prev = S.el.querySelector('[data-act="prev"]');
        var next = S.el.querySelector('[data-act="next"]');
        var pos = S.el.querySelector('.pp-ipanel-pos');
        prev.hidden = next.hidden = pos.hidden = !many;
        prev.disabled = S.index <= 0;
        next.disabled = S.index >= S.items.length - 1;
        pos.textContent = many ? fmt(t.pos, S.index + 1, S.items.length) : '';
        S.el.querySelector('.pp-ipanel-title .k').textContent = it.key || '';
        S.el.querySelector('.pp-ipanel-title .s').textContent = it.subject || '';
        // while the issue's page is on its way: its status and assignees as the list has them
        var pre = S.el.querySelector('.pp-ipanel-pre');
        var line = [it.st || '', it.as || ''].filter(function (v) { return v !== ''; }).join(' \u30fb ');
        pre.textContent = line;
        pre.hidden = line === '';
        S.el.querySelector('.pp-ipanel-own').href = it.url;
    }
    function loading(on) {
        if (!S.el) { return; }
        S.el.querySelector('.pp-ipanel-load').hidden = !on;
        S.el.classList.toggle('pp-ipanel-loading', !!on);
        if (S.loadTimer) { clearTimeout(S.loadTimer); S.loadTimer = null; }
    }
    function message(text) {
        var box = S.el.querySelector('.pp-ipanel-msg');
        box.hidden = !text;
        box.textContent = text || '';
        S.el.classList.toggle('pp-ipanel-none', !!text);
    }

    /* ------------------------------------------------ the frame ---------- */
    // What hides the admin's own header and menu, the portal's bar and the project's tabs in the
    // page the frame shows: only the issue is left. Put into the frame's document from here, so
    // an error page or a login page in the frame is dressed the same way.
    var FRAME_CSS =
        'html.pp-in-panel .main-header,html.pp-in-panel .main-sidebar,html.pp-in-panel .main-footer,' +
        'html.pp-in-panel #totop,html.pp-in-panel .pp-top,html.pp-in-panel #pp-projhead,html.pp-in-panel #pp-tabs,' +
        'html.pp-in-panel .pp-backrow .pp-back,html.pp-in-panel .bl-inav,html.pp-in-panel .pp-dbar .pp-dbar-back,' +
        'html.pp-in-panel .content-header{display:none !important;}' +
        // a help chat the site puts at the bottom right of every page: over the comment box here
        'html.pp-in-panel .chat-icon,html.pp-in-panel .chat-window{display:none !important;}' +
        'html.pp-in-panel .content-wrapper,html.pp-in-panel .main-footer{margin-left:0 !important;}' +
        'html.pp-in-panel .content-wrapper{padding-top:0 !important;min-height:100vh !important;transition:none !important;}' +
        'html.pp-in-panel body{padding-top:0 !important;}' +
        'html.pp-in-panel .wrapper{padding-top:0 !important;}' +
        'html.pp-in-panel section.content{padding:8px 10px !important;}';
    function dress(doc) {
        try {
            if (!doc || !doc.documentElement) { return; }
            doc.documentElement.classList.add('pp-in-panel');
            if (doc.getElementById('pp-in-panel-css') || !doc.head) { return; }
            var st = doc.createElement('style');
            st.id = 'pp-in-panel-css';
            st.textContent = FRAME_CSS;
            doc.head.appendChild(st);
        } catch (e) { /* another origin (a login elsewhere): shown as it is */ }
    }
    // The frame. It shows the light page of one issue (<project page>?pp_issue=<key>#issue-<key>):
    // the project's page with that issue alone, as a plain document - one request for each issue
    // shown, and nothing read ahead.
    function frameWindow() {
        try { return S.frame && S.frame.contentWindow ? S.frame.contentWindow : null; } catch (e) { return null; }
    }
    // The page in the frame, when it is a project's page.
    function framePage() {
        var w = frameWindow();
        try {
            if (!w || !w.document.getElementById('pmportal') || !w.ppPanelFrameReady) { return ''; }
            return w.location.origin + w.location.pathname.replace(/\/+$/, '');
        } catch (e) { return ''; }
    }
    function dropFrame() {
        if (S.frame && S.frame._wait) { S.frame._wait(); }
        if (S.frame && S.frame.parentNode) { S.frame.parentNode.removeChild(S.frame); }
        S.frame = null;
    }
    // The address the frame reads for an item: the light page of its issue. A link the server
    // leads on (a notice) is read as it is.
    function lightUrl(item) {
        if (!item.page) { return item.url; }
        var hash = item.url.indexOf('#') >= 0 ? item.url.slice(item.url.indexOf('#')) : '#' + item.hash;
        return item.page + '?pp_issue=' + encodeURIComponent(item.ref) + hash;
    }
    function reveal() {
        waitIssueOver();
        loading(false);
        // not over the words that say the issue was not found
        if (S.frame && S.el.querySelector('.pp-ipanel-msg').hidden) { S.frame.classList.add('on'); }
    }
    function newFrame(url) {
        var f = document.createElement('iframe');
        f.className = 'pp-ipanel-frame';
        f.setAttribute(FRAME_ATTR, '1');
        f.setAttribute('title', lang().title);
        f._shown = null;       // the issue its page says it is showing
        // the empty light page made ahead (pp_shell=1), not loaded yet, and the issue asked for
        // while it was on its way (load(): it goes into this page once it is there)
        f._shell = /[?&]pp_shell=1(&|#|$)/.test(String(url));
        f._loaded = false;
        f._queued = null;
        // the frame's page (its document and the portal's script) is a request the reader may wait for
        f._wait = bgWait(null, 8000);
        f.addEventListener('load', function () {
            f._wait();
            if (S.frame !== f) { return; }
            f._loaded = true;
            if (f._queueTimer) { clearTimeout(f._queueTimer); f._queueTimer = null; }
            var queued = f._queued;
            f._queued = null;
            var wanted = !!queued && S.open && S.items[S.index] === queued;
            var doc = null;
            try { doc = f.contentDocument; } catch (e) { doc = null; }
            dress(doc);
            // the frame made ahead (an empty light page): nothing to show until an issue comes into it
            var shell = false;
            try { shell = !!(doc && doc.documentElement.hasAttribute('data-pp-shell')); } catch (e) { shell = false; }
            if (shell) {
                // an issue clicked while it was loading: into it now (with what was read ahead)
                if (wanted) { load(queued); }
                return;
            }
            // the empty light page did not come (a sign-in, an error): the issue's own light page
            if (queued) {
                dropFrame();
                if (wanted) { newFrame(lightUrl(queued)); }
                return;
            }
            // Not a project's page (not found, no right, the login): what the server says is
            // shown as it is - the same words the issue's own page gives.
            var portal = false;
            try { portal = !!(doc && doc.getElementById('pmportal')); } catch (e) { portal = false; }
            if (!portal) {
                // its links (the way to the portal's top) are the window's, not the frame's
                try {
                    var b = doc.createElement('base');
                    b.target = '_top';
                    doc.head.appendChild(b);
                    var jq = f.contentWindow.jQuery;
                    if (jq) { jq(doc).on('pjax:click', function (e) { e.preventDefault(); }); }
                } catch (e) { /* shown as it is */ }
                reveal();
                return;
            }
            // a project's page says "shown" itself; should it not, the page is shown anyway
            if (S.loadTimer) { clearTimeout(S.loadTimer); }
            S.loadTimer = setTimeout(function () { S.loadTimer = null; if (S.frame === f) { reveal(); } }, 1500);
        });
        // The address before the frame is in the page: its first page then adds nothing to the
        // history, and Back still closes the panel.
        f.src = url;
        S.el.querySelector('.pp-ipanel-body').appendChild(f);
        S.frame = f;
        return f;
    }
    function load(item) {
        message('');
        S.asked = true;
        waitIssue();
        var f = S.frame;
        var w = frameWindow();
        if (f && w) {
            try {
                if (f._shown && item.page && sameIssue(f._shown, item) && framePage() === item.page && w.location.hash.slice(1).split('?')[0] === item.hash) {
                    // the same issue again (the panel was closed and opened on it): it may have changed since
                    if (w.ppPanelFrameWake) { w.ppPanelFrameWake(); }
                    S.asked = false;
                    // the page will not say "shown" again: the name it gave this issue before
                    if (f._shown.key) { item.key = f._shown.key; }
                    if (f._shown.subject !== undefined) { item.subject = f._shown.subject; }
                    paintHead();
                    reveal();
                    return;
                }
                // Another issue. The head already names it and the body says it is on its way.
                f.classList.remove('on');
                f._shown = null;
                loading(true);
                // The empty light page made ahead (a pointer rested on an issue) is still on its
                // way: the issue goes into it once it is there. Reading the issue's whole light
                // page in its place threw away that page and the inside read ahead, and the
                // server built the same issue twice (the first click of a page).
                if (item.page && f._shell && !f._loaded && typeof w.ppLightGo !== 'function') {
                    f._queued = item;
                    // not there in time (the request hangs): the issue's own light page in a new
                    // frame, as before; this one is let go, so its late load draws nothing
                    if (f._queueTimer) { clearTimeout(f._queueTimer); }
                    f._queueTimer = setTimeout(function () {
                        f._queueTimer = null;
                        if (S.frame !== f || f._loaded || f._queued !== item) { return; }
                        f._queued = null;
                        dropFrame();
                        if (S.open && S.items[S.index] === item) { newFrame(lightUrl(item)); }
                    }, PP_SHELL_WAIT_MS);
                    return;
                }
                // A light page is in the frame: it reads the inside of the next issue's light
                // page and puts it in place of its own (one request; the styles and the script
                // stay). Should that fail, the page itself is read.
                if (item.page && typeof w.ppLightGo === 'function') {
                    var url = lightUrl(item);
                    w.ppLightGo(url).then(null, function () {
                        if (S.frame === f && S.items[S.index] === item) { try { w.location.replace(url); } catch (e) { dropFrame(); newFrame(url); } }
                    });
                    return;
                }
                // not a light page in the frame (a notice was followed): the light page itself, read
                // into the same frame (the address is replaced: nothing is added to the history)
                w.location.replace(lightUrl(item));
                return;
            } catch (e) { /* a frame that cannot be told: a new one */ }
        }
        dropFrame();
        loading(true);
        newFrame(lightUrl(item));
    }
    // Called by the page in the frame (src/panel.js).
    function fromFrame(win, type, data) {
        if (!S.frame || win !== frameWindow()) { return; }
        var from = S.frame;
        data = data || {};
        if (type === 'boot') { dress(win.document); return; }
        if (!S.open) { return; }
        if (type === 'open') {
            // A link inside the issue to an issue its page does not hold (another one of the
            // project, a copy just made): that issue's own light page, as the next of the list.
            var want = parseIssueUrl(data.url, portalBase(), location.origin);
            if (!want) { return; }
            var pos = -1;
            S.items.forEach(function (it, n) { if (pos < 0 && it.page && sameIssue(it, want)) { pos = n; } });
            if (pos < 0) {
                S.items.splice(S.index + 1, 0, { url: want.url, page: want.page, ref: want.ref, hash: want.hash, key: '', subject: '', el: null });
                pos = S.index + 1;
            }
            S.index = pos;
            paintHead();
            setHash(S.items[pos].hash, true);
            load(S.items[pos]);
            return;
        }
        if (type === 'shown') {
            var base = portalBase();
            var hit = parseIssueUrl(data.url, base, location.origin);
            if (!hit) { return; }
            var at = -1;
            var cur = S.items[S.index];
            var adopt = function () {
                cur.url = hit.url; cur.page = hit.page; cur.ref = hit.ref; cur.hash = hit.hash;
                at = S.index;
            };
            if (cur && S.asked && !cur.page) {
                // a link the server led on (a notice): the item is this issue from now on
                adopt();
            } else {
                S.items.forEach(function (it, n) { if (at < 0 && it.page && sameIssue(it, hit)) { at = n; } });
                if (S.asked && at >= 0 && at !== S.index) {
                    // the issue shown before, drawn once more while the one asked for is on its way
                    return;
                }
                // The answer to what was asked for, by the name the issue's page gives it: an
                // older form of the address (the number where the page now writes the key).
                if (at < 0 && cur && S.asked && cur.page === hit.page) { adopt(); }
            }
            from._shown = { page: hit.page, ref: hit.ref };
            S.asked = false;
            if (at < 0) {
                // a link inside the issue led to another one: it joins the list after this one
                S.items.splice(S.index + 1, 0, { url: hit.url, page: hit.page, ref: hit.ref, hash: hit.hash, key: '', subject: '', el: null });
                at = S.index + 1;
            }
            S.index = at;
            // the issue's own page names it: its key and subject replace what the row said
            if (data.key) { S.items[at].key = String(data.key); }
            if (data.subject !== undefined && data.subject !== null) { S.items[at].subject = String(data.subject); }
            from._shown.key = S.items[at].key;
            from._shown.subject = S.items[at].subject;
            paintHead();
            setHash(S.items[at].hash, true);
            message('');
            reveal();
            emit('shown', { page: hit.page, ref: hit.ref, id: data.id === undefined ? null : data.id });
            // the next issue of the list, for ‹ › and ] (one request, after this one is on the screen)
            var after = S.items[at + 1];
            if (after && after.page) {
                setTimeout(function () { if (S.open && S.items[S.index + 1] === after) { prefetch(after); } }, 400);
            }
            return;
        }
        if (type === 'missing') {
            waitIssueOver();
            loading(false);
            if (S.frame) { S.frame.classList.remove('on'); }
            message(lang().missing);
            return;
        }
        if (type === 'changed') {
            // what was read ahead may be older than the save
            PRE.cache = {};
            // something was saved in the issue's page: the page under the panel may draw its
            // list again now, so it is right by the time the panel closes
            emit('changed', { page: String(data.page || '') });
            return;
        }
        if (type === 'close' || type === 'leave') { close(); return; }
        if (type === 'goto') {
            // a link of the issue that leads to another screen (the trail to the list):
            // the window goes there
            var to = String(data.url || '');
            if (to.indexOf(location.origin + '/') !== 0) { return; }
            finish('stay');
            location.assign(to);
            return;
        }
        if (type === 'prev') { step(-1); return; }
        if (type === 'next') { step(1); }
    }

    /* ------------------------------------------------ the address -------- */
    function setHash(hash, replace) {
        if (!window.history || !history.pushState) { return; }
        // no hash yet (a link the server leads on): the address as it is, until the issue is known
        var url = location.pathname + location.search + (hash ? '#' + hash : location.hash);
        var state = {};
        state[STATE_KEY] = 1;
        try {
            if (replace || S.pushed) { history.replaceState(state, '', url); }
            else { history.pushState(state, '', url); S.pushed = true; }
        } catch (e) { /* a page that may not write its history: the panel works without */ }
    }
    function ours() {
        try { return !!(history.state && history.state[STATE_KEY]); } catch (e) { return false; }
    }

    /* ------------------------------------------------ read ahead --------- */
    // A click on an issue waits for the inside of its light page (one request) and, at the first
    // issue of the page, for the frame's document too. Both are asked for a moment before: when a
    // pointer moves onto an issue's link or row and rests there (PRE_DWELL; not when it only passes
    // over it, nor for a row drawn under a pointer that stands still: a move arms it, as the hover
    // cards of the page do), or the focus comes to the link. The inside is read with pp_pre=1 (nothing marked as read: the page
    // marks it when it is shown), one request at a time (the latest wish waits, older ones are
    // dropped), kept PRE_TTL and taken once (ppLightGo of the frame, takeLight). The frame made
    // ahead is the empty light page (pp_shell=1): its styles and the portal's script are read, and
    // the issue clicked comes into it as an issue of an open panel does. After an issue is shown
    // the next one of the list is read ahead too (‹ › and ]).
    var PRE_DWELL = 120;
    var PRE_TTL = 20000;
    var PRE_KEEP = 8;
    var PRE = { cache: {}, busy: false, wait: null, timer: null, el: null };
    // The address the frame asks for an item's inside (light.blade.php, ppLightGo): the key of the copy.
    function partUrl(item) {
        if (!item || !item.page || !window.URL) { return ''; }
        try {
            var u = new URL(lightUrl(item), location.href);
            u.hash = '';
            u.searchParams.set('pp_part', '1');
            return u.href;
        } catch (e) { return ''; }
    }
    function preDrop(key, entry) {
        if (PRE.cache[key] === entry) { delete PRE.cache[key]; }
    }
    function prefetch(item) {
        if (mode() !== 'panel' || !window.fetch) { return; }
        var key = partUrl(item);
        if (!key) { return; }
        // the issue the frame shows already needs nothing
        if (S.frame && S.frame._shown && sameIssue(S.frame._shown, item)) { return; }
        var held = PRE.cache[key];
        if (held && Date.now() - held.at < PRE_TTL) { return; }
        if (PRE.busy) { PRE.wait = item; return; }
        PRE.busy = true;
        var ask = new URL(key);
        ask.searchParams.set('pp_pre', '1');
        var entry = { at: Date.now(), p: /** @type {any} */ (null) };
        entry.p = fetch(ask.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } }).then(function (res) {
            if (!res.ok || res.headers.get('X-PP-Light') !== '1') { throw new Error('light ' + res.status); }
            return res.text();
        });
        // the row about to be clicked: no part of the list beside it
        bgWait(entry.p, 5000);
        PRE.cache[key] = entry;
        var keys = Object.keys(PRE.cache);
        if (keys.length > PRE_KEEP) {
            keys.sort(function (a, b) { return PRE.cache[a].at - PRE.cache[b].at; });
            keys.slice(0, keys.length - PRE_KEEP).forEach(function (k) { delete PRE.cache[k]; });
        }
        entry.p.then(null, function () { preDrop(key, entry); }).then(function () {
            PRE.busy = false;
            var next = PRE.wait;
            PRE.wait = null;
            if (next) { prefetch(next); }
        });
    }
    // Whether the item's inside was read ahead (and is not too old): the click then waits for nothing.
    function preReady(item) {
        var entry = PRE.cache[partUrl(item)];
        return !!entry && Date.now() - entry.at < PRE_TTL;
    }
    // For the frame (light.blade.php): the copy read ahead for this address, once; null when there
    // is none (or it is too old) - the frame then asks itself.
    function takeLight(href) {
        var entry = PRE.cache[String(href || '')];
        if (!entry) { return null; }
        delete PRE.cache[String(href)];
        return Date.now() - entry.at < PRE_TTL ? entry.p : null;
    }
    // The empty light page of the item's project, the frame to come (none yet, the panel closed).
    function warmFrame(item) {
        if (S.frame || S.open || !item || !item.page || !document.body) { return; }
        build();
        newFrame(item.page + '?pp_shell=1');
        // let go after a while, as the frame of a closed panel is
        idleLater();
    }
    // The frame of a closed panel (or one made ahead) is let go after FRAME_IDLE_MS - but not while
    // the tab is on the screen with issues to open: then it waits another while. Let go in a tab
    // put aside, it is made again at rest once the tab is back (idleShellSoon).
    function idleLater() {
        if (S.idleTimer) { clearTimeout(S.idleTimer); }
        S.idleTimer = setTimeout(function () {
            S.idleTimer = null;
            if (S.open || !S.frame) { return; }
            if (tabShown() && firstIssueItem()) { idleLater(); return; }
            dropFrame();
            IDLE.done = false;
        }, FRAME_IDLE_MS);
    }

    /* ------------------------------------------------ the frame made at rest -- */
    // The first issue opened on a page waited for the frame as well - its document, the portal's
    // script read, parsed and started - unless a pointer had rested on an issue a moment before.
    // So once the page is loaded, its list drawn (IDLE_AFTER_MS, then a moment the browser has
    // nothing else to do) and issues are on the screen, the frame is made ahead (the empty light
    // page of the project of the first issue shown): once for a page, with the panel on, in a tab
    // on the screen, not on a connection that saves data or is slow. Nothing of an issue is read.
    var IDLE_AFTER_MS = 1500;
    var IDLE_WAIT_MS = 2000;
    var IDLE_TRIES = 3;
    var IDLE = { done: false, pending: false, tries: 0 };
    function tabShown() {
        return !document.visibilityState || document.visibilityState === 'visible';
    }
    function slowLink() {
        var nav = /** @type {any} */ (window.navigator || {});
        var c = nav.connection || nav.mozConnection || nav.webkitConnection;
        return !!c && (!!c.saveData || /(^|-)2g$/.test(String(c.effectiveType || '')));
    }
    // The first issue a list on the screen shows (as a click on it would open it), or null.
    function firstIssueItem() {
        var base = portalBase();
        if (!base) { return null; }
        var links = document.querySelectorAll('a[href*="#issue-"]');
        for (var i = 0; i < links.length; i++) {
            var a = /** @type {any} */ (links[i]);
            if ((S.el && S.el.contains(a)) || (a.closest && (a.closest('[data-pp-panel="off"]') || a.closest('#pp-top'))) || !visible(a)) { continue; }
            var hit = parseIssueUrl(a.href, base, location.origin);
            if (hit) { return hit; }
        }
        return null;
    }
    function idleShell() {
        IDLE.pending = false;
        if (IDLE.done || S.frame || S.open || mode() !== 'panel' || slowLink()) { return; }
        // a tab put aside: when it is back (visibilitychange)
        if (!tabShown()) { return; }
        var item = firstIssueItem();
        if (!item) {
            // the list is not drawn yet (or the page has none): looked for again a few times
            if (++IDLE.tries < IDLE_TRIES) { idleShellSoon(); }
            return;
        }
        IDLE.done = true;
        warmFrame(item);
    }
    function idleShellSoon() {
        if (IDLE.done || IDLE.pending) { return; }
        IDLE.pending = true;
        setTimeout(function () {
            if (typeof window.requestIdleCallback === 'function') {
                window.requestIdleCallback(idleShell, { timeout: IDLE_WAIT_MS });
            } else {
                setTimeout(idleShell, 0);
            }
        }, IDLE_AFTER_MS);
    }
    // The issue a link (or a row of a list, by its link) names, as the panel would open it; null else.
    function intentItem(target) {
        if (!target || !target.closest) { return null; }
        var a = target.closest('a[href]');
        if (!a) {
            var row = target.closest('tr[data-issue],li[data-issue],.kb-card');
            a = row ? row.querySelector('a.bl-key[href*="#issue-"],a[href*="#issue-"]:not([data-pp-aside])') : null;
        }
        if (!a || String(a.href || '').indexOf('#issue-') < 0 || mode() !== 'panel') { return null; }
        if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download') || a.closest('[data-pp-panel="off"]')) { return null; }
        if (S.el && S.el.contains(a)) { return null; }
        var hit = parseIssueUrl(a.href, portalBase(), location.origin);
        return hit ? { url: hit.url, page: hit.page, ref: hit.ref, hash: hit.hash, el: a } : null;
    }
    function preCancel() {
        if (PRE.timer) { clearTimeout(PRE.timer); PRE.timer = null; }
        PRE.el = null;
    }
    function preIntent(ev) {
        // the pointer moving inside what is already armed: nothing to look up
        if (ev.type === 'mousemove' && PRE.el && ev.target && PRE.el.contains && (PRE.el === ev.target || PRE.el.contains(ev.target))) { return; }
        var item = intentItem(ev.target);
        if (!item) { if (ev.type === 'focusin') { preCancel(); } return; }
        if (PRE.el === item.el) { return; }
        preCancel();
        PRE.el = item.el;
        PRE.timer = setTimeout(function () {
            PRE.timer = null;
            if (PRE.el !== item.el || S.open) { return; }
            warmFrame(item);
            prefetch(item);
        }, PRE_DWELL);
    }
    function preLeave(ev) {
        if (!PRE.el) { return; }
        var to = ev.relatedTarget;
        // still on the same row or link
        var row = PRE.el.closest ? PRE.el.closest('tr[data-issue],li[data-issue],.kb-card') : null;
        var box = row || PRE.el;
        if (to && box.contains && box.contains(to)) { return; }
        preCancel();
    }

    /* ------------------------------------------------ open, step, close -- */
    // opts: { items: [{ url, key, subject }], index, from (an element, or a function that
    // finds it when the panel closes), replace (the address already names the issue) }.
    // Answers false when nothing could be opened (the caller then goes the old way).
    function open(opts) {
        opts = opts || {};
        var base = portalBase();
        var items = normalize(opts.items, base, location.origin);
        if (!items.length || !document.body) { return false; }
        // the user chose the issue's own page: the caller goes there, as before the panel
        if (mode() === 'page' && !opts.force) { return false; }
        var index = Math.max(0, Math.min(items.length - 1, Number(opts.index) || 0));
        build();
        var was = S.open;
        if (S.idleTimer) { clearTimeout(S.idleTimer); S.idleTimer = null; }
        S.items = items;
        S.index = index;
        if (!was) {
            S.from = opts.from || items[index].el || document.activeElement || null;
            S.edge = opts.edge || null;
            S.under = location.hash || '';
            S.pushed = false;
            S.open = true;
            S.el.hidden = false;
            if (preReady(items[index])) {
                // The issue was read ahead: its page comes in a few tens of milliseconds, sooner
                // than the panel's slide (0.18 s) - which left the head fading in after the body.
                // The panel is there at once, the head painted with the click's own frame.
                S.el.classList.add('pp-ipanel-now');
                S.el.classList.add('on');
                window.requestAnimationFrame(function () { window.requestAnimationFrame(function () { if (S.el) { S.el.classList.remove('pp-ipanel-now'); } }); });
            } else {
                // the next frame: the panel comes in from the right
                window.requestAnimationFrame(function () { if (S.open) { S.el.classList.add('on'); } });
            }
        }
        paintHead();
        paintMode();
        if (opts.replace && !was) {
            // opened from the address: closing takes the hash away instead of going back
            S.under = '';
            setHash(items[index].hash, true);
        } else {
            setHash(items[index].hash, was);
        }
        load(items[index]);
        if (!was) {
            var box = S.el.querySelector('.pp-ipanel-box');
            try { box.focus({ preventScroll: true }); } catch (e) { box.focus(); }
            emit('open');
        }
        return true;
    }
    // The issue's screen may have an editor open with work that is not saved: it asks, as it does
    // on the issue's own page, and the panel stays when the answer is to keep editing.
    function frameLets() {
        var w = frameWindow();
        try { return !(w && typeof w.ppPanelFrameLeave === 'function') || w.ppPanelFrameLeave() !== false; } catch (e) { return true; }
    }
    function step(by) {
        if (!S.open) { return; }
        var to = S.index + by;
        if (to < 0 || to >= S.items.length) { return; }
        if (!frameLets()) { return; }
        S.index = to;
        paintHead();
        setHash(S.items[to].hash, true);
        load(S.items[to]);
    }
    // The panel off the screen. history: 'back' leaves the panel's entry by going back (Esc, the
    // button, a click outside), 'keep' when the browser already moved (Back), 'stay' when the
    // address is to stay as it is (the issue's own page comes next).
    function finish(how) {
        if (!S.open) { return; }
        S.open = false;
        var item = S.items[S.index] || null;
        loading(false);
        S.el.classList.remove('on');
        S.el.hidden = true;
        waitIssueOver();
        var under = S.under;
        if (how === 'back') {
            if (S.pushed && ours()) {
                // popstate comes next; nothing more to do when it does
                history.back();
            } else if (ours() && history.replaceState) {
                history.replaceState(null, '', location.pathname + location.search + (under || ''));
            }
        }
        S.pushed = false;
        var from = S.from;
        S.from = null;
        if (how !== 'stay') {
            var target = typeof from === 'function' ? from(item) : from;
            if (!(target && document.documentElement.contains(target) && visible(target)) && S.edge && document.documentElement.contains(S.edge)) {
                // the row is gone (an unread one, once read): the first link of its list
                target = Array.prototype.filter.call(S.edge.querySelectorAll('a[href],button:not([disabled])'), visible)[0] || null;
            }
            S.edge = null;
            if (target && target.focus && document.documentElement.contains(target)) {
                try { target.focus({ preventScroll: true }); } catch (e) { target.focus(); }
            }
        }
        emit('close', { item: item, how: how });
        // The frame stays for the next issue of the same project (shown at once, no page asked
        // for), but not for ever: a page nobody looks at is let go.
        idleLater();
    }
    function close() {
        if (S.open && !frameLets()) { return; }
        finish('back');
    }
    // The issue's own page: the address is already its own on a project's page, which only has
    // to be told to read it again; any other page goes there.
    function openOwnPage(url) {
        var hit = parseIssueUrl(url, portalBase(), location.origin);
        var here = location.origin + location.pathname.replace(/\/+$/, '');
        if (!hit || hit.page !== here || !document.getElementById('pmportal')) {
            finish('stay');
            location.assign(url);
            return;
        }
        finish('stay');
        if (history.replaceState) { history.replaceState(null, '', location.pathname + location.search + '#' + hit.hash); }
        var ev;
        try { ev = new HashChangeEvent('hashchange'); } catch (e) { ev = document.createEvent('Event'); ev.initEvent('hashchange', false, false); }
        window.dispatchEvent(ev);
    }

    /* ------------------------------------------------ what opens it ------ */
    // A page may answer for its own links: fn(a, hit) gives { items, index, from } (its order),
    // false (this link is not for the panel) or nothing (the links around it, as below).
    function addResolver(fn) {
        if (typeof fn === 'function') { resolvers.push(fn); }
    }
    function resolve(a, hit) {
        for (var i = resolvers.length - 1; i >= 0; i--) {
            var out;
            try { out = resolvers[i](a, hit); } catch (e) { out = undefined; }
            if (out === 'gone') { resolvers.splice(i, 1); continue; }
            if (out === false) { return false; }
            if (out && out.items) { return out; }
        }
        return null;
    }
    function plain(ev) {
        return !ev.defaultPrevented && !ev.button && !ev.ctrlKey && !ev.metaKey && !ev.shiftKey && !ev.altKey;
    }
    function onClick(ev) {
        if (!plain(ev)) { return; }
        // the switch in the bar's settings menu (reachable when the panel is off too)
        var sw = ev.target && ev.target.closest ? ev.target.closest('.pp-issue-open') : null;
        if (sw) { ev.preventDefault(); setMode(mode() === 'panel' ? 'page' : 'panel'); return; }
        var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
        if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download')) { return; }
        if (mode() === 'page' || a.closest('[data-pp-panel="off"]')) { noteFirst(a); return; }
        if (S.el && S.el.contains(a)) { return; }
        var base = portalBase();
        var hit = parseIssueUrl(a.href, base, location.origin);
        var plan = null;
        if (!hit) {
            if (!a.hasAttribute(FOLLOW_ATTR) || !base) { return; }
            plan = followAround(a);
        } else {
            plan = resolve(a, hit);
            if (plan === false) { return; }
            if (!plan) { plan = listAround(a, hit, base, location.origin); }
        }
        if (open({ items: plan.items, index: plan.index, from: plan.from || a, edge: plan.edge || null })) {
            // the browser does not follow the link, and neither does the admin's page loading
            ev.preventDefault();
        }
    }
    // The issue's own page (the panel is off, or the link is one that leaves the panel out): the
    // link is followed as it is, by the admin's page loading. The address names the issue
    // after its #, which the server is not sent - so the request of that page loading says it
    // in a header (X-PP-First), and the answer is that issue alone under the portal's bar (the
    // light page's content), not the project's whole page: one request, and nothing of the
    // project read after it. Nothing is asked ahead of the click, and the address is the
    // issue's real one; a new tab, a reload, Back and Forward send no header and get the whole
    // page as before.
    var FIRST = null;
    function noteFirst(a) {
        FIRST = null;
        var hit = parseIssueUrl(a.href, portalBase(), location.origin);
        if (!hit || a.hasAttribute('data-nopjax')) { return; }
        // an issue of the project's page that is open: its own script shows it, nothing is read
        if (document.getElementById('pmportal') && hit.page === location.origin + String(location.pathname).replace(/\/+$/, '')) { return; }
        FIRST = { page: hit.page, ref: hit.ref, at: Date.now() };
    }
    function sendFirst(xhr, options) {
        var first = FIRST;
        FIRST = null;
        if (!first || Date.now() - first.at > 3000 || !xhr || !options) { return; }
        var a = document.createElement('a');
        a.href = String(options.url || '');
        if (a.origin + String(a.pathname).replace(/\/+$/, '') !== first.page) { return; }
        try { xhr.setRequestHeader('X-PP-First', encodeURIComponent(first.ref)); } catch (e) { /* the whole page then */ }
    }
    function onKey(ev) {
        if (!S.open || ev.defaultPrevented) { return; }
        if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { ev.preventDefault(); close(); return; }
        var t = ev.target;
        if (t && /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName || '')) { return; }
        if (ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
        if (ev.key === '[') { ev.preventDefault(); step(-1); }
        if (ev.key === ']') { ev.preventDefault(); step(1); }
    }
    // Back (or Forward) moved the page: the panel follows the address.
    function onPop() {
        if (S.open && !ours()) { finish('keep'); }
    }
    // The focus does not leave the panel for the page under it.
    function onFocusIn(ev) {
        if (!S.open || !S.el || S.el.contains(ev.target)) { return; }
        var box = S.el.querySelector('.pp-ipanel-box');
        try { box.focus({ preventScroll: true }); } catch (e) { box.focus(); }
    }
    // A page whose address names an issue (a link somebody sent): the row of the page that has
    // it, else the portal's search for the key - one request, only for such an address. A
    // project's own page shows the issue itself, as it always did.
    function openFromAddress() {
        if (S.open || mode() === 'page' || document.getElementById('pmportal') || !document.getElementById('pp-top')) { return; }
        var base = portalBase();
        var m = String(location.hash || '').match(/^#issue-([^?&#]+)$/);
        if (!m || !base) { return; }
        var want = m[1].toUpperCase();
        var tries = 0;
        var look = function () {
            if (S.open || String(location.hash || '').toUpperCase() !== '#ISSUE-' + want) { return; }
            // a row on the screen first, else one of a tab that is not open
            var found = /** @type {any} */ (null);
            Array.prototype.forEach.call(document.querySelectorAll('a[href*="#issue-"]'), function (a) {
                if (found && found.seen) { return; }
                var h = parseIssueUrl(a.href, base, location.origin);
                if (h && h.ref.toUpperCase() === want && (!found || visible(a))) { found = { a: a, hit: h, seen: visible(a) }; }
            });
            if (found) {
                var plan = listAround(found.a, found.hit, base, location.origin);
                open({ items: plan.items, index: plan.index, from: found.a, replace: true });
                return;
            }
            if (++tries < 3) { setTimeout(look, 400); return; }
            var bar = document.getElementById('pp-top');
            var search = bar ? bar.getAttribute('data-search-url') : '';
            if (!search || !window.fetch) { return; }
            fetch(search + (search.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(m[1]), {
                credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
                if (S.open || !j || !Array.isArray(j.items)) { return; }
                var hitItem = null;
                j.items.forEach(function (it) {
                    var a = document.createElement('a');
                    a.href = String(it.u || '');
                    var h = parseIssueUrl(a.href, base, location.origin);
                    if (!hitItem && h && h.ref.toUpperCase() === want) { hitItem = { url: h.url, key: String(it.k || ''), subject: String(it.s || '') }; }
                });
                if (hitItem) { open({ items: [hitItem], index: 0, replace: true }); }
            }).catch(function () { /* the page stays as it is */ });
        };
        look();
    }

    // a switch a page shows (a checkbox with the class pp-issue-open-check): the same setting
    document.addEventListener('change', function (ev) {
        var t = ev.target;
        if (t && t.classList && t.classList.contains('pp-issue-open-check')) { setMode(t.checked ? 'panel' : 'page'); }
    });
    document.addEventListener('click', onClick, true);
    document.addEventListener('mousemove', preIntent);
    document.addEventListener('mouseout', preLeave);
    document.addEventListener('focusin', preIntent);
    document.addEventListener('keydown', onKey);
    document.addEventListener('focusin', onFocusIn);
    window.addEventListener('popstate', onPop);
    // an address with an issue's hash typed or pasted over the page that is open
    window.addEventListener('hashchange', function () { setTimeout(openFromAddress, 0); });
    // the frame made at rest: after the page's load, and again for a tab that comes back
    if (document.readyState === 'complete') {
        idleShellSoon();
    } else {
        window.addEventListener('load', idleShellSoon);
    }
    document.addEventListener('visibilitychange', function () { if (tabShown()) { IDLE.tries = 0; idleShellSoon(); } });
    if (window.jQuery) {
        // another page is on its way through the admin's page loading: the panel does not
        // stay over it, and the frame of the page left behind is let go
        window.jQuery(document).on('pjax:send.ppipanel', function () {
            // for the page that comes next: whether the one it comes from is a page of the portal
            // (an issue's own screen then goes back to it with its "Back")
            window.ppPrevPm = !!document.getElementById('pp-top');
            if (S.open) { finish('keep'); }
            dropFrame();
            preCancel();
            PRE.cache = {};
        }).on('pjax:end.ppipanel', function () {
            setTimeout(openFromAddress, 0);
            // a new page: its frame made at rest too
            IDLE.done = false;
            IDLE.tries = 0;
            idleShellSoon();
        })
            .on('pjax:beforeSend.ppipanel', function (ev, xhr, options) { sendFirst(xhr, options); });
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', openFromAddress);
    } else {
        setTimeout(openFromAddress, 0);
    }

    window.PmIssuePanel = {
        framed: false,
        open: open,
        mode: mode,
        setMode: setMode,
        // the words of the switch, for a page that shows it
        words: function () { var L = pageData(); return { mode: String(L.mode_label || ''), list: String(L.mode_list || '') }; },
        close: close,
        isOpen: function () { return S.open; },
        current: function () { return S.open ? (S.items[S.index] || null) : null; },
        addResolver: addResolver,
        fromFrame: fromFrame,
        // for the page in the frame: whether it is on the screen (a closed panel's asks nothing)
        frameIsCurrent: function (win) { return S.open && frameWindow() === win; },
        dress: dress,
        // for the frame: the inside of a light page read ahead (once)
        takeLight: takeLight,
        prefetch: function (item) { var n = normalize([item], portalBase(), location.origin); if (n.length) { prefetch(n[0]); } },
        EVENT: EVENT,
        // for the tests
        _parse: parseIssueUrl,
        _listAround: listAround,
        _state: S
    };
})();
