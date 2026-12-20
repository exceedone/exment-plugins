    /* ------------------------------------------------ issue panel ------- */
    // An issue clicked in a list opens over the list, in the panel from the
    // right (resources/js/issue-panel.js, loaded by the top bar on every
    // page). The panel shows this same page in a frame, so this script runs
    // on both sides of it:
    //   - under the panel (the page that was clicked): hands the panel the
    //     order of its list, and keeps its own screen while the address names
    //     the issue in the panel;
    //   - inside the frame (PP_FRAME): shows only the issue, and tells the
    //     page above what it shows, when it leaves the issue, and Esc / [ ].
    var PP_FRAME = false;
    try { PP_FRAME = !!(window.frameElement && window.frameElement.hasAttribute('data-pp-issue-frame')); } catch (e) { PP_FRAME = false; }
    // The hash of this page under the panel, while the panel is open over
    // it: the address bar names the issue then, the screen is still this one.
    var PP_UNDER = null;
    // The issue whose row gets the focus once the list under the panel is
    // drawn again (closing the panel routes back to the list).
    var PP_REFOCUS = null;
    // A save in the panel makes the page under it read its data again: the timer of that.
    var PP_CHANGED_TIMER = null;
    // In the frame: when a save was last told to the page above.
    var PP_TOLD_AT = 0;

    function ppPanelApi() {
        var api = window.PmIssuePanel;
        return (!PP_FRAME && api && !api.framed && typeof api.open === 'function') ? api : null;
    }
    // Said to the page that holds the panel (same origin: called directly).
    function ppPanelTell(type, data) {
        if (!PP_FRAME) { return false; }
        try {
            var top = window.parent && window.parent.PmIssuePanel;
            if (!top || typeof top.fromFrame !== 'function') { return false; }
            top.fromFrame(window, type, data || {});
            return true;
        } catch (e) { return false; }
    }
    // A change of the hash. In the frame it replaces the address instead of
    // adding to the history: the history is the window's, and Back has to
    // close the panel, not walk through what was clicked inside it.
    function ppHashGo(hash) {
        var h = String(hash);
        if (PP_FRAME) { location.replace('#' + h.replace(/^#/, '')); return; }
        location.hash = h;
    }
    // The address of an issue of another project of this portal (<portal>/<code>#issue-<key>);
    // not its editor's (?edit), which is a page of its own.
    function ppPanelOtherIssue(url) {
        var m = String(url || '').match(/^([^?#]+)#issue-[^?&#]+(\?.*)?$/);
        if (!m || /[?&]edit(=|&|$)/.test(m[2] || '')) { return false; }
        var here = pageUrl().replace(/[?#].*$/, '').replace(/\/+$/, '');
        var there = m[1].replace(/\/+$/, '');
        var up = function (p) { return p.slice(0, p.lastIndexOf('/') + 1); };
        return there !== here && up(there) === up(here);
    }
    // st, as: the status and the assignees as the list shows them, said by the panel while the
    // issue's page is on its way (issue-panel.js)
    function ppPanelItem(i) {
        var st = own(ST, stSame(i.st));
        return {
            url: pageUrl() + '#issue-' + keyRef(i), key: String(i.key || ''), subject: String(i.subject || ''),
            st: st ? String(st.l || '') : '',
            as: (Array.isArray(i.as) ? i.as : []).map(function (u) { return String(user(u).n || ''); }).filter(function (n) { return n !== '' && n !== '?'; }).join(', ')
        };
    }
    // The issues of the list as it is on the screen: filtered and sorted,
    // every page of it (the order ‹ › of the issue's own page follows too).
    function ppPanelListOrder() {
        var list = filteredIssues();
        if (TREE_ON) { list = treeRows(list, true).map(function (e) { return e.i; }); }
        return list;
    }
    // The issues a screen shows by their ids, in the order of its markup
    // (the cards of the board, the bars of the chart).
    function ppPanelDomOrder(host) {
        var ids = [];
        var seen = {};
        if (!host) { return ids; }
        var base = D.urls && D.urls.data_base ? D.urls.data_base + '/' + D.issue_table + '/' : '';
        Array.prototype.forEach.call(host.querySelectorAll('.kb-card[data-id], [data-issue], a[href]'), function (el) {
            if (el.offsetParent === null && !(el.getClientRects && el.getClientRects().length)) { return; }
            var id = el.getAttribute('data-id') || el.getAttribute('data-issue') || '';
            if (!id && base && el.tagName === 'A') {
                var href = String(el.href || '');
                var m = href.indexOf(base) === 0 ? href.slice(base.length).match(/^(\d+)\/?(?:[?#].*)?$/) : null;
                id = m ? m[1] : '';
            }
            if (!/^\d+$/.test(id) || seen[id] || !issueById(id)) { return; }
            seen[id] = true;
            ids.push(id);
        });
        return ids;
    }
    // Opens the issue in the panel. rows: the issues ‹ › walk through (rows
    // of D.issues), from: what gets the focus back. False when there is no
    // panel on this page (the caller then opens the issue's own screen).
    function ppPanelOpen(id, rows, from) {
        var api = ppPanelApi();
        var issue = issueById(id);
        if (!api || !issue) { return false; }
        ppPanelHook();
        var list = (rows || []).filter(function (r) { return !!r; });
        var index = -1;
        list.forEach(function (r, n) { if (String(r.id) === String(id)) { index = n; } });
        if (index < 0) { list = [issue]; index = 0; }
        return api.open({ items: list.map(ppPanelItem), index: index, from: from || null }) === true;
    }
    // After the list was drawn again: the focus back on the row the panel
    // was opened from (drawing the rows again took it away).
    function ppPanelRefocus() {
        if (PP_REFOCUS === null) { return; }
        var id = PP_REFOCUS;
        PP_REFOCUS = null;
        var tr = currentScreen === 'issues' ? ppPanelListRow(id) : null;
        var a = tr ? tr.querySelector('a.bl-key') : null;
        var at = document.activeElement;
        if (!a || (at && at !== document.body && document.documentElement.contains(at) && at.tagName !== 'IFRAME')) { return; }
        try { a.focus({ preventScroll: true }); } catch (e) { a.focus(); }
    }
    // The switch between the panel and the issue's own page, where it is seen when the panel is
    // off: on the issue's own screen and in the toolbar of the list (the bar's settings menu has
    // it too, but nobody looks there). The panel's script keeps every such box in step and
    // saves the choice with the user's settings.
    function ppPanelSwitch(kind) {
        var api = ppPanelApi();
        if (!api || typeof api.words !== 'function' || typeof api.mode !== 'function') { return ''; }
        var words = api.words();
        var text = kind === 'list' ? words.list : words.mode;
        if (!text) { return ''; }
        return '<label class="pp-open-switch"><input type="checkbox" class="pp-issue-open-check"' + (api.mode() === 'panel' ? ' checked' : '') + '> ' + esc(text) + '</label>';
    }
    function ppPanelListSwitch() {
        var slot = document.getElementById('pp-open-switch');
        if (slot && !slot.firstChild) { slot.innerHTML = ppPanelSwitch('list'); }
    }
    function ppPanelListRow(id) {
        return document.querySelector('#pp-issue-rows tr[data-issue="' + String(id).replace(/[^0-9]/g, '') + '"]');
    }
    // From a row of the issue list. The focus comes back to the row's key
    // (the list may have been drawn again meanwhile: found again by the id).
    function ppPanelOpenFromList(id) {
        return ppPanelOpen(id, ppPanelListOrder(), function (item) {
            var hit = item ? resolveIssueRef(String(item.ref || '')) : null;
            var tr = ppPanelListRow(hit === null ? id : hit);
            return tr ? tr.querySelector('a.bl-key') : null;
        });
    }
    // From the board or the chart (their cards and bars are not links).
    function ppPanelOpenFromScreen(scr, id) {
        var host = document.getElementById('pp-' + scr);
        var ids = ppPanelDomOrder(host);
        if (ids.indexOf(String(id)) < 0) { ids = [String(id)]; }
        var card = host ? host.querySelector('.kb-card[data-id="' + String(id).replace(/[^0-9]/g, '') + '"]') : null;
        return ppPanelOpen(id, ids.map(issueById), function () {
            return card && document.documentElement.contains(card) ? card : null;
        });
    }

    // This page answers for the links to its own issues. The panel's script
    // may be read after this one (a page that came through pjax reads a new
    // script file in its own time), so this is tried again until it is there.
    var PP_HOOKED = false;
    function ppPanelHook() {
        if (PP_HOOKED || PP_FRAME || !ppPanelApi()) { return; }
        PP_HOOKED = true;
        // A link to an issue of this project, clicked on this page: the list
        // gives its whole order; the issue's own screen and the editor keep
        // their links as they were (they lead from one issue to the next).
        ppPanelApi().addResolver(function (a, hit) {
            if (!alive()) { return 'gone'; }
            if (hit.page !== pageUrl().replace(/\/+$/, '')) { return undefined; }
            var id = resolveIssueRef(String(hit.ref));
            if (id === null || !issueById(id)) { return false; }
            if (root.contains(a) && !a.closest('#pp-top')) {
                if (currentScreen === 'issue' || a.closest('#pp-issue, .pp-nedit, .pp-fmodal')) { return false; }
                if (a.closest('#pp-issue-rows')) {
                    var rows = ppPanelListOrder();
                    var at = -1;
                    rows.forEach(function (r, n) { if (String(r.id) === String(id)) { at = n; } });
                    if (at >= 0) {
                        return {
                            items: rows.map(ppPanelItem), index: at,
                            from: function (item) {
                                var now = item ? resolveIssueRef(String(item.ref || '')) : null;
                                var tr = ppPanelListRow(now === null ? id : now);
                                return tr ? tr.querySelector('a.bl-key') : null;
                            }
                        };
                    }
                }
            } else if (currentScreen === 'issue') {
                // the bar's search on an issue's own screen: on to that issue, as before
                return false;
            }
            return undefined;
        });
    }
    if (!PP_FRAME) {
        ppPanelHook();
        ppAfterPaint(ppPanelHook);
        ppAfterSettle(ppPanelHook);
        ppPanelListSwitch();
        ppAfterPaint(ppPanelListSwitch);
        ppAfterSettle(ppPanelListSwitch);
        document.addEventListener('pp:issue-panel', function onPpPanel(ev) {
            if (!alive()) { document.removeEventListener(ev.type, onPpPanel); return; }
            var d = /** @type {any} */ (ev).detail || {};
            if (d.type === 'open') { PP_UNDER = String(d.under || '#' + (currentScreen || 'home')); return; }
            var mine = d.page === pageUrl().replace(/\/+$/, '') || (d.item && d.item.page === pageUrl().replace(/\/+$/, ''));
            if (d.type === 'shown' && mine) {
                // read in the frame: the row here is no longer bold
                var id = resolveIssueRef(String(d.ref || ''));
                var row = id === null ? null : issueById(id);
                if (row) {
                    READ_SENT[String(id)] = true;
                    readLocal(id, true);
                    row.unread = false;
                    paintUnread(id);
                }
                return;
            }
            if (d.type === 'changed') {
                // Saved in the panel, in this project: the data of this page is read again at
                // once (not after asking whether anything moved), a moment after the last save
                // of a run of them. The list is right when the panel closes.
                if (d.page !== pageUrl().replace(/\/+$/, '')) { return; }
                clearTimeout(PP_CHANGED_TIMER);
                PP_CHANGED_TIMER = setTimeout(function () {
                    PP_CHANGED_TIMER = null;
                    if (!alive()) { return; }
                    // In the background line: the whole project is built for this, and the reader is
                    // in the panel - the next issue asked for there does not run beside it (on a
                    // small server the two made each other several times slower).
                    ppQueue(function () {
                        if (!alive()) { return null; }
                        return new Promise(function (resolve) { refreshData(true, function () { resolve(); }); });
                    }, true).catch(function () { /* dropped with its page */ });
                }, 250);
                return;
            }
            if (d.type === 'close') {
                PP_UNDER = null;
                if (d.how === 'stay') { return; }
                // the issue just left, lit up in the list; and what was changed in the
                // panel is asked for (one small request, as after any move here)
                var last = d.item && mine ? resolveIssueRef(String(d.item.ref || '')) : null;
                if (last !== null && currentScreen === 'issues') { BACK.flash = String(last); backFlash(); PP_REFOCUS = String(last); }
                // about to be read again after a save in the panel: nothing more to ask
                if (PP_CHANGED_TIMER !== null) { return; }
                LIVE.checked = 0;
                checkStamp(1);
            }
        });
    }

    if (PP_FRAME) {
        // The page above hides the admin's header, the bar and the tabs of
        // this one (its style, put into this document).
        ppPanelTell('boot');
        // The page above asks this before it shows another issue of the
        // project here without loading the page again.
        window.ppPanelFrameReady = true;
        // The same issue asked for again: it may have changed since.
        window.ppPanelFrameWake = function () {
            if (!alive()) { return; }
            LIVE.checked = 0;
            checkStamp(1);
        };
        // A save made here (anything sent that is not a read, but for the mark of having read
        // the issue) is told to the page above once the server has answered: its list is
        // drawn from data that is now old.
        // (through window: a light page starts this script again for the next issue, and the
        // fetch below is wrapped once for the document)
        var ppFrameSaved = window.ppPanelFrameSaved = function (method, url) {
            var type = String(method || 'GET').toUpperCase();
            if (!alive() || type === 'GET' || type === 'HEAD' || /\/(read|reads|read-all|lock)(\?|$)/.test(String(url || ''))) { return; }
            PP_TOLD_AT = Date.now();
            ppPanelTell('changed', { page: pageUrl().replace(/\/+$/, '') });
        };
        if (window.jQuery) {
            window.jQuery(document).on('ajaxSuccess.pppanel', function (ev, xhr, opts) {
                ppFrameSaved(opts && (opts.type || opts.method), opts && opts.url);
            });
        }
        // the fields changed in place and the editor save with fetch
        if (window.fetch && !/** @type {any} */ (window.fetch).ppPanel) {
            var ppFetch = window.fetch;
            window.fetch = function (input, init) {
                var sent = ppFetch.apply(this, arguments);
                var method = (init && init.method) || (input && typeof input === 'object' && /** @type {any} */ (input).method) || 'GET';
                var url = typeof input === 'string' ? input : (input && /** @type {any} */ (input).url) || '';
                sent.then(function (res) { if (res && res.ok && window.ppPanelFrameSaved) { window.ppPanelFrameSaved(method, url); } }, function () { /* the caller's own */ });
                return sent;
            };
            /** @type {any} */ (window.fetch).ppPanel = true;
        }
        // Asked before the panel closes or shows another issue: an editor
        // open here with unsaved work asks about it, as on the issue's own
        // screen (false: keep editing).
        window.ppPanelFrameLeave = function () {
            if (!alive()) { return true; }
            return nedClose() !== false;
        };
        // Esc closes the panel - unless it has something of its own to close
        // first (a menu, the comment box, a form, a field being typed in).
        // Asked before the other handlers run: after them the menu is gone
        // and the same key would close the panel too.
        window.addEventListener('keydown', function onPpFrameEsc(ev) {
            if (!alive()) { window.removeEventListener('keydown', onPpFrameEsc, true); return; }
            if (!ppEscKey(ev) || ev.ctrlKey || ev.metaKey || ev.altKey) { return; }
            if (ppPanelFrameBusy(ev.target)) { return; }
            ev.preventDefault();
            ev.stopPropagation();
            ppPanelTell('close');
        }, true);
        // A link that leaves the issue for another page of the site is the
        // window's, not the frame's: the admin's page loading would put that
        // page into the panel.
        if (window.jQuery) {
            window.jQuery(document).on('pjax:click.pppanel', function (ev) {
                var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
                if (!a) { return; }
                ev.preventDefault();
                a.setAttribute('target', '_top');
            });
        }
        // A link to another place of this page (#...): followed without a
        // new entry in the history. After every other handler, so a link a
        // handler answered itself is left alone.
        window.addEventListener('click', function onPpFrameLink(ev) {
            if (!alive()) { window.removeEventListener('click', onPpFrameLink); return; }
            if (ev.defaultPrevented || ev.button || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.altKey) { return; }
            var a = /** @type {HTMLAnchorElement} */ (ev.target && ev.target.closest ? ev.target.closest('a[href]') : null);
            var href = a ? String(a.getAttribute('href') || '') : '';
            if (!a || (a.target && a.target !== '_self')) { return; }
            // an issue of another project (a parent there): the page above reads it into the
            // panel, as the next of the list - not that project's whole page in this frame
            if (ppPanelOtherIssue(a.href)) {
                ev.preventDefault();
                if (window.ppPanelFrameLeave && window.ppPanelFrameLeave() === false) { return; }
                ppPanelTell('open', { url: a.href });
                return;
            }
            if (!/^#.+/.test(href)) { return; }
            ev.preventDefault();
            // another screen of the project (the trail's way to the list): the
            // window goes there, the panel has only the issue
            if (!/^#(issue-|comment-|new$)/.test(href)) { ppPanelTell('goto', { url: pageUrl() + href }); return; }
            ppHashGo(href);
        });
    }
    // A light page (D.light: one issue, in the panel's frame) does not have the project's
    // issues. What needs them all - the list # offers while a comment is written - reads them
    // then, once, and adds them to the ones here; the screen is not drawn again.
    function ppLightFull() {
        if (!D.light || D.light.full || D.light.busy || !(D.urls && D.urls.data_full)) { return; }
        var light = D.light;
        light.busy = true;
        $.ajax({ url: D.urls.data_full, dataType: 'json', cache: false }).done(function (res) {
            if (!alive() || D.light !== light || !res || !res.ok || !res.payload) { return; }
            unpackRows(res.payload);
            var have = {};
            (D.issues || []).forEach(function (row) { have[String(row.id)] = true; });
            (res.payload.issues || []).forEach(function (row) { if (!have[String(row.id)]) { D.issues.push(row); } });
            $.extend(D.users, res.payload.users || {});
            light.full = true;
        }).always(function () { light.busy = false; });
    }
    // A light page that is not in the panel's frame: the issue's own page reached from
    // another page of the portal (the panel off), or a light page opened by itself. It shows
    // its issue, the project's head and the tabs; the project's issues, wiki, files and
    // settings pane are not in it, and nothing of them is read while the reader stays on the
    // issue. A move to another screen of the project (a tab, the trail, the list after a
    // delete, an issue this page does not hold) reads the project's whole page at that
    // address - once, through the admin's page loading when it is there.
    var PP_WHOLE = false;
    function ppLightWhole() {
        if (PP_WHOLE) { return; }
        PP_WHOLE = true;
        var url = pageUrl() + String(location.hash || '');
        if (document.getElementById('pjax-container') && $.pjax) {
            try { $.pjax({ url: url, container: '#pjax-container', replace: true }); return; } catch (e) { /* the document then */ }
        }
        if (location.origin + location.pathname + location.search === pageUrl()) { location.reload(); return; }
        location.replace(url);
    }
    // An issue this page has by name alone (the parent of its own, a related one): that
    // issue's own page, read as a list reads it - the admin's page loading with the issue
    // named in X-PP-First (the server answers with that issue alone and what it names: every
    // one of its children). Where that page loading is not there, the whole page.
    function ppLightOther(ref) {
        if (PP_WHOLE) { return; }
        if (document.getElementById('pjax-container') && $.pjax) {
            PP_WHOLE = true;
            try {
                $.pjax({ url: pageUrl() + String(location.hash || ''), container: '#pjax-container', replace: true,
                    headers: { 'X-PP-First': encodeURIComponent(String(ref)) } });
                // A move from an issue to an issue: the issue's "Back" leads to the list, as it
                // does when the next issue is shown from this page's own data - not one step
                // back to the issue left. The page loading has just said (pjax:send, inside
                // the call above: issue-panel.js) that the next page comes from a page of the
                // portal, which would make that button a step back in the history.
                window.ppPrevPm = false;
                return;
            } catch (e) { PP_WHOLE = false; }
        }
        ppLightWhole();
    }
    // The page in a frame nobody is looking at - the panel is closed, or this
    // frame is one kept or read ahead beside the one on the screen: it stays
    // for the next issue of the project, and asks the server nothing until then.
    // This page has the panel open over it (not the page inside the panel).
    function ppPanelOver() {
        if (PP_FRAME) { return false; }
        var api = ppPanelApi();
        try { return !!(api && typeof api.isOpen === 'function' && api.isOpen()); } catch (e) { return false; }
    }
    function ppPanelFrameIdle() {
        if (!PP_FRAME) { return false; }
        try {
            var top = window.parent.PmIssuePanel;
            return !top.isOpen() || (typeof top.frameIsCurrent === 'function' && !top.frameIsCurrent(window));
        } catch (e) { return false; }
    }
    // The data of the page in the frame was read again because something moved (a save
    // through the editor, somebody else's change): the page above is told, unless a save
    // just told it.
    function ppPanelFrameMoved() {
        if (!PP_FRAME || Date.now() - PP_TOLD_AT < 5000) { return; }
        ppPanelTell('changed', { page: pageUrl().replace(/\/+$/, '') });
    }
    // Something of the issue's screen is open, or a field has the cursor.
    function ppPanelFrameBusy(target) {
        var t = target || document.activeElement;
        if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) { return true; }
        if ((typeof NED !== 'undefined' && NED.el && !NED.el.hidden) || (typeof FM !== 'undefined' && FM.el && !FM.el.hidden)) { return true; }
        if (typeof ppDockIsOpen === 'function' && ppDockIsOpen()) { return true; }
        var open = '.pp-more > .m:not([hidden]), .pp-st-menu, #pp-ctx, .pp-pal, .pp-keyhelp, .pp-mailbox, .pp-aed, #pp-pv, .pp-officebox, .pp-ib, ' +
            '.pp-md-sheet, #pp-issue .pp-qf, .pp-fpick, .pp-rxpick, #pp-d-timeline .cedit, .pp-move:not([hidden]), .modal.in, .modal.show, .swal2-container, ' +
            // a date or time picker that is open: its Escape closes only the picker
            '.flatpickr-calendar.open, .bootstrap-datetimepicker-widget';
        return Array.prototype.some.call(document.querySelectorAll(open), function (el) {
            return el.offsetParent !== null || (el.getClientRects && el.getClientRects().length > 0);
        });
    }
