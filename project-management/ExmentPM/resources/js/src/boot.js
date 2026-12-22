    /* ------------------------------------------------ printing --------- */
    // The pictures are read when they come into view (loading="lazy"): before printing, all of them, so a
    // printed issue has every picture of it. Unhooks itself once the page is replaced (pjax).
    window.addEventListener('beforeprint', function onPpPrint() {
        if (!alive()) { window.removeEventListener('beforeprint', onPpPrint); return; }
        Array.prototype.forEach.call(document.querySelectorAll('img[loading="lazy"]'), function (img) { img.loading = 'eager'; });
    });

    /* ------------------------------------------------ shortcuts --------- */
    // Backlog's single-key jumps. A held modifier, focus in any field, or an
    // open form or modal all mean the key belongs to someone else. Clicks go
    // through the tab itself, so feature gating and routing stay in one
    // place; a tab hidden by a feature switch reports no offsetParent and
    // its key does nothing. Unhooks itself once the page is replaced (pjax).
    var SHORTCUT_TABS = { h: 'home', b: 'board', f: 'issues', g: 'gantt', u: 'burndown', w: 'wiki' };
    // With the quick add on, g is also the start of g t / g u / g i (the top bar goes to 今日,
    // 近日, 受信箱): the Gantt tab then waits a moment for a second key.
    var goTimer = null;
    document.addEventListener('keydown', function onPpShortcut(ev) {
        if (!alive()) { document.removeEventListener('keydown', onPpShortcut); return; }
        var k = String(ev.key || '').toLowerCase();
        if (goTimer) {
            clearTimeout(goTimer);
            goTimer = null;
            if (k === 't' || k === 'u' || k === 'i') { return; }
            // another key: the g was the Gantt tab after all
            var waited = root.querySelector('.bl-tab[data-scr="gantt"]');
            if (waited) { waited.click(); }
        }
        if (ev.ctrlKey || ev.metaKey || ev.altKey || ev.shiftKey || ev.defaultPrevented) { return; }
        var t = ev.target;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return; }
        if (FM.el && !FM.el.hidden) { return; }
        if (NED.el && !NED.el.hidden) { return; }
        if (k === 'g' && document.getElementById('pp-qa')) {
            var gantt = root.querySelector('.bl-tab[data-scr="gantt"]');
            if (gantt && gantt.offsetParent !== null) {
                ev.preventDefault();
                goTimer = setTimeout(function () { goTimer = null; gantt.click(); }, 700);
            }
            return;
        }
        if (SHORTCUT_TABS[k]) {
            var tab = root.querySelector('.bl-tab[data-scr="' + SHORTCUT_TABS[k] + '"]');
            if (tab && tab.offsetParent !== null) { ev.preventDefault(); tab.click(); }
            return;
        }
        if (k === 'a') {
            // S5: the top bar's 課題の追加, which adds to this project.
            var add = document.querySelector('#pp-projhead .pp-projadd') || document.querySelector('#pp-top .pp-top-addmain');
            if (add) { ev.preventDefault(); add.click(); }
            return;
        }
        // M8: s opens the status menu of the issue on screen.
        if (k === 's' && window.ppStMenuFromKey) {
            if (window.ppStMenuFromKey()) { ev.preventDefault(); }
            return;
        }
        // S16: the list - j / k move, o or Enter opens.
        if (String(currentScreen) === 'issues' && (k === 'j' || k === 'k' || k === 'o' || (ev.key === 'Enter' && document.activeElement === document.body))) {
            if (kbdRow(k === 'j' ? 1 : (k === 'k' ? -1 : 0))) { ev.preventDefault(); }
            return;
        }
        // S16: the issue - [ ] the one before / after in the list, e edit,
        // c write a comment.
        if (String(currentScreen) === 'issue') {
            var issueKey = { '[': '.bl-inav a:first-child:not(.off)', ']': '.bl-inav a:last-child:not(.off)', e: '.bl-dhead .pp-mlink' };
            // in the panel the one before / after is the panel's (the order of the list it was opened from)
            if (PP_FRAME && (k === '[' || k === ']')) { ev.preventDefault(); ppPanelTell(k === '[' ? 'prev' : 'next'); return; }
            if (own(issueKey, k)) {
                var hit = document.querySelector('#pp-d-main ' + issueKey[k]);
                if (hit) { ev.preventDefault(); hit.click(); }
                return;
            }
            if (k === 'c' && typeof ppDockOpen === 'function') {
                var dock = document.getElementById('pp-cmtdock');
                if (dock && !dock.hidden) { ev.preventDefault(); ppDockOpen(true); }
                return;
            }
        }
        // / : the keyword filter of the issue list while the list is shown; on the other
        // screens the top bar's search has it (topbar.js), which finds issues of every project.
        if (ev.key === '/') {
            var kw = document.getElementById('pp-f-kw');
            if (kw && kw.offsetParent !== null) { ev.preventDefault(); kw.focus(); kw.select(); }
        }
    });

    // S16: j / k move a mark down and up the rows of the list (step 0: open
    // the marked row). Answers whether it did anything.
    function kbdRow(step) {
        var rows = Array.prototype.slice.call(document.querySelectorAll('#pp-issue-rows tr[data-issue]'));
        if (!rows.length) { return false; }
        var at = -1;
        rows.forEach(function (r, n) { if (r.classList.contains('pp-kbd-cur')) { at = n; } });
        if (step === 0) {
            if (at < 0) { return false; }
            // as a click on the row: over the list
            if (!ppPanelOpenFromList(rows[at].getAttribute('data-issue'))) { ppHashGo(issueHash(rows[at].getAttribute('data-issue'))); }
            return true;
        }
        var next = at < 0 ? (step > 0 ? 0 : rows.length - 1) : Math.max(0, Math.min(rows.length - 1, at + step));
        if (at >= 0) { rows[at].classList.remove('pp-kbd-cur'); }
        rows[next].classList.add('pp-kbd-cur');
        try { rows[next].scrollIntoView({ block: 'nearest' }); } catch (e) { rows[next].scrollIntoView(false); }
        return true;
    }
    // S16: ? shows the keys (Shift is part of typing ?, so it has its own
    // listener; the same rules about fields and open forms apply).
    var KEY_HELP = [
        ['kh_move', [['h', 'tab_home'], ['b', 'tab_board'], ['f', 'tab_issues'], ['g', 'tab_gantt'], ['u', 'tab_burndown'], ['w', 'tab_wiki']]],
        ['kh_list', [['a', 'add_issue'], ['/', 'kh_search'], ['j k', 'kh_updown'], ['o', 'kh_open']]],
        ['kh_issue', [['e', 'edit'], ['c', 'kh_comment'], ['s', 'kh_status'], ['[ ]', 'kh_prevnext']]],
        ['kh_other', [['Ctrl+K', 'kh_palette'], ['Ctrl+Enter', 'kh_send'], ['Esc', 'kh_close'], ['?', 'kh_help']]]
    ];
    // the keys of every portal page, while the quick add is on (the top bar has it): q, g t, g u, g i
    if (document.getElementById('pp-qa')) {
        KEY_HELP.push(['kh_portal', [['q', 'kh_quick'], ['g t', 'kh_go_today'], ['g u', 'kh_go_upcoming'], ['g i', 'kh_go_inbox']]]);
    }
    // HELP-1: what the buttons of this screen do, above the keys. The lines
    // are lang keys sh_<screen>_1, _2, ... (as many as the screen has).
    function screenHelpLines(scr) {
        var out = [];
        for (var n = 1; n <= 9; n++) {
            var line = L['sh_' + String(scr || '') + '_' + n];
            if (!line) { break; }
            out.push(line);
        }
        return out;
    }
    function screenHelpHtml(scr) {
        var lines = screenHelpLines(scr);
        if (!lines.length) { return ''; }
        return '<div class="grp pp-sh"><div class="gt">' + esc(L.sh_title) + '</div><ul>' +
            lines.map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul>' +
            '<div class="pp-sh-tip">' + esc(L.sh_palette) + '</div></div>';
    }
    // Where a box over the page may start: below the top of the portal
    // itself (Exment's bar is above it - in the modern design the bar is not
    // fixed, the page scrolls inside .wrapper and the bar is drawn on top),
    // or below Exment's header when that reaches lower. Never above 0.
    function ppTopSafe() {
        var out = 0;
        var portal = root.closest('.pmportal') || root;
        try { out = Math.max(out, Math.round(portal.getBoundingClientRect().top)); } catch (e) { /* none */ }
        var head = document.querySelector('.main-header');
        if (head) {
            try { out = Math.max(out, Math.round(head.getBoundingClientRect().bottom)); } catch (e) { /* none */ }
        }
        return Math.max(0, out);
    }
    // One helper for the ? box and the palette: set on open, and again when
    // the window changes size while the box is there.
    function ppPlaceBox(box) {
        var set = function () { box.style.setProperty('--pp-top-safe', ppTopSafe() + 'px'); };
        set();
        var onResize = function () {
            if (!box.isConnected) { window.removeEventListener('resize', onResize); return; }
            set();
        };
        window.addEventListener('resize', onResize);
    }
    function keyHelp(show) {
        var box = document.getElementById('pp-keyhelp');
        if (!show) { if (box) { box.remove(); } return; }
        if (box) { return; }
        box = document.createElement('div');
        box.id = 'pp-keyhelp';
        box.className = 'pp-keyhelp';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-modal', 'true');
        box.setAttribute('aria-label', L.kh_title);
        box.innerHTML = '<div class="in"><div class="hd"><span>' + esc(L.kh_title) + '</span>' +
            '<button type="button" class="x" aria-label="' + esc(L.m_close) + '">&times;</button></div>' +
            screenHelpHtml(currentScreen) +
            KEY_HELP.map(function (/** @type {any} */ g) {
                return '<div class="grp"><div class="gt">' + esc(L[g[0]]) + '</div>' + g[1].map(function (k) {
                    return '<div class="kr">' + String(k[0]).split(' ').map(function (x) { return '<kbd>' + esc(x) + '</kbd>'; }).join(' ') +
                        '<span>' + esc(L[k[1]] || k[1]) + '</span></div>';
                }).join('') + '</div>';
            }).join('') + '</div>';
        box.addEventListener('click', function (ev) {
            if (ev.target === box || (ev.target.closest && ev.target.closest('.x'))) { keyHelp(false); }
        });
        (root.closest('.pmportal') || root).appendChild(box);
        ppPlaceBox(box);
        var x = box.querySelector('.x');
        if (x) { x.focus(); }
    }
    document.addEventListener('keydown', function onPpKeyHelp(ev) {
        if (!alive()) { document.removeEventListener('keydown', onPpKeyHelp); return; }
        if (ppEscKey(ev) && document.getElementById('pp-keyhelp')) { ev.preventDefault(); keyHelp(false); return; }
        if (ev.key !== '?' || ev.ctrlKey || ev.metaKey || ev.altKey || ev.defaultPrevented) { return; }
        var t = ev.target;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return; }
        if ((FM.el && !FM.el.hidden) || (NED.el && !NED.el.hidden)) { return; }
        ev.preventDefault();
        keyHelp(!document.getElementById('pp-keyhelp'));
    });

    // Escape closes the dock. Bound on its own rather than added to the
    // shortcut handler above, which ignores every key pressed inside a field
    // - and the dock is nothing but fields.
    document.addEventListener('keydown', function onPpDockKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onPpDockKey); return; }
        if (!ppEscKey(ev) || ev.defaultPrevented) { return; }
        if (NED.el && !NED.el.hidden) { return; }
        if (!ppDockIsOpen()) { return; }
        ev.preventDefault();
        ppDockOpen(false);
    });

    /* ------------------------------------------------ boot --------------- */
    // Old-exment style flash: nedSave sets a sessionStorage flag right
    // before reloading. On boot, if the flag is present, surface it as a
    // one-shot toast so the user sees "Saved" on the reloaded page
    // instead of on the pre-reload frame that would flash for 100ms and
    // vanish. Wrapped in try/catch because private-mode Safari throws
    // on any sessionStorage access.
    try {
        var savedFlash = sessionStorage.getItem('pp-ne-saved-flash');
        if (savedFlash) {
            sessionStorage.removeItem('pp-ne-saved-flash');
            setTimeout(function () { toast(savedFlash); }, 60);
        }
    } catch (e) { /* ignore */ }
    renderHead();
    renderFormStyleMenu();
    renderFormStyleBadge();
    renderHome();
    renderIssues();
    renderBurndownSelect();
    renderWiki();
    renderFiles();
    syncUploadUi();
    nedDraftPurge();
    // The projects opened lately, per person: the short project list of the dashboard reads them
    // (no request; ids only).
    try {
        var recentPjKey = 'pp_recent_pj.u' + String(D.me || 0);
        var recentPj = JSON.parse(localStorage.getItem(recentPjKey) || '[]');
        var thisPj = String((D.project && D.project.id) || '');
        if (!Array.isArray(recentPj)) { recentPj = []; }
        if (thisPj !== '') {
            recentPj = recentPj.filter(function (x) { return String(x) !== thisPj; });
            recentPj.unshift(thisPj);
            localStorage.setItem(recentPjKey, JSON.stringify(recentPj.slice(0, 8)));
        }
    } catch (e) { /* full or blocked */ }
    // A bare address (the project list, the dashboard, the top bar) opens the
    // tab last used. A hash is a link to somewhere and is followed as it is.
    if (!location.hash || location.hash === '#') {
        var startTab = lastTab();
        if (startTab && startTab !== 'home' && !screenOff(startTab)
            && document.getElementById('pp-' + startTab) && history.replaceState) {
            history.replaceState(null, '', location.pathname + location.search + '#' + startTab);
        }
    }
    route();
    // Whatever the page we just replaced wanted to warm up is not worth a
    // request any more; this page's own data goes first.
    // (not from the panel's frame: the line is the page's above, and its work is its own)
    if (!PP_FRAME) { ppQueue.dropLow(); }
    // The extras of this page wait for it to be drawn (ppAfterPaint): see core.js.
    ppPhaseStart();
    // a paged project (exment.pmportal.paged_issues): the rest of its list, once the page has settled
    pagedStart();
    // Nothing is asked of the server on the chance that it will be wanted. Opening a
    // project used to queue, one after another, the screens of the issues around the open
    // one, the form for a new issue, the project's own form and the form of the issue the
    // address named: four requests behind the ones the reader was waiting for, each a whole
    // start of the framework on the server (measured on a live site: the last one ended nine
    // seconds after the page). An issue's screen is read when it is opened, and a form when
    // its button is pointed at or pressed (events.js) - the same requests, only for what is
    // used.
    // Warm the heavy tabs in the background so the first click on them
    // draws immediately. Kicked off after the detail prefetch and the form
    // warm so it never fights them for the network.
    // the gantt is no longer embedded in advance either; it loads
    // when its tab is opened (ensureEmbed).
