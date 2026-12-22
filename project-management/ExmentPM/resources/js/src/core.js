    // A link to a stored file never goes through the admin's page loading (pjax): pjax would read
    // the file and put it into the page. Marked at the click, before pjax's own handler (capture).
    if (!window.__ppFileLinks) {
        window.__ppFileLinks = true;
        document.addEventListener('click', function (ev) {
            var a = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
            if (a && /\/(files|tmpfiles)\//.test(a.getAttribute('href') || '') && !a.hasAttribute('data-nopjax')) {
                a.setAttribute('data-nopjax', '');
                if (!a.getAttribute('target')) { a.setAttribute('target', '_blank'); a.setAttribute('rel', 'noopener'); }
            }
        }, true);
    }
    var root = document.getElementById('pmportal');
    if (!root || root.dataset.ppBound) { return; }
    root.dataset.ppBound = '1';

    // Exment swaps admin pages through pjax, which replaces #pmportal but
    // leaves everything this run bound to window/document alive, closures
    // and all. A leftover route() from the previous project cannot resolve
    // the new project's issue keys, so it would bounce every #issue-KEY
    // click straight back to #issues - which is exactly what a portal that
    // has been navigated between projects used to do. Every handler and
    // timer that outlives the root therefore opens with this check and
    // retires itself the moment its page is gone.
    function alive() { return document.getElementById('pmportal') === root; }
    // A link to an issue is <project>?issue=KEY#issue-KEY (PortalDefinition::issueLinkUrl()).
    // The # never reaches the server, so a reader sent to sign in first comes back with
    // ?issue=KEY alone (and &c=<comment> for a comment). Before anything reads the address,
    // the query is turned back into the # form the screens route by, and taken out of the
    // address. A # that already names an issue is kept as it is.
    // Returns { search, hash } for the address, or null when the query names no issue.
    function ppIssueQueryMove(search, hash) {
        var s = String(search || '').replace(/^\?/, '');
        if (s === '') { return null; }
        var key = null;
        var cid = '';
        var rest = [];
        s.split('&').forEach(function (pair) {
            var eq = pair.indexOf('=');
            var name = eq < 0 ? pair : pair.slice(0, eq);
            var value = eq < 0 ? '' : pair.slice(eq + 1);
            try { value = decodeURIComponent(value.replace(/\+/g, ' ')); } catch (e) { value = ''; }
            if (name === 'issue') { key = value; }
            else if (name === 'c') { cid = value; }
            else if (pair !== '') { rest.push(pair); }
        });
        if (key === null) { return null; }
        // only what PortalDefinition::issueAnchor() writes: an issue key or an id
        var okKey = /^[A-Za-z0-9_-]{1,64}$/.test(key);
        var okCid = /^[0-9]{1,20}$/.test(cid);
        var h = String(hash || '');
        if (okKey && !/^#issue-./.test(h)) {
            h = '#issue-' + key + (okCid ? '?c=' + cid : '');
        } else if (okKey && okCid && h.indexOf('?') < 0) {
            h += '?c=' + cid;
        }
        if (!okKey && cid !== '') { rest.push('c=' + encodeURIComponent(cid)); }

        return { search: rest.length ? '?' + rest.join('&') : '', hash: h };
    }
    (function () {
        var moved = ppIssueQueryMove(location.search, location.hash);
        if (moved && history.replaceState) {
            history.replaceState(history.state, '', location.pathname + moved.search + moved.hash);
        }
    })();
    // Escape, and not the one that cancels a Japanese (IME) conversion: that
    // keydown comes with isComposing (keyCode 229 on some browsers) and only
    // ends the conversion - a box or dialog must not close on it.
    function ppEscKey(ev) {
        return !!ev && ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229;
    }

    var D = JSON.parse(document.getElementById('pmportal-data').textContent);
    // The page sends its list rows packed (PmPortalController::packRows):
    // put back what was left out before anything reads them, so every row
    // looks exactly like one from the API. The payload a refresh fetches is
    // packed the same way (adoptPayload), so it goes through here as well.
    function unpackRows(data) {
        // When this data arrived: the clock of nowHM counts on from here.
        if (data) { data._at = Date.now(); }
        var pk = data && data.row_pack;
        if (!pk) { return; }
        var defs = pk.defaults || {};
        (data.issues || []).forEach(function (r) {
            Object.keys(defs).forEach(function (k) {
                if (!(k in r)) { r[k] = Array.isArray(defs[k]) ? [] : defs[k]; }
            });
            if (!('url' in r)) { r.url = pk.url + '/' + r.id; }
            if (!('edit_url' in r)) { r.edit_url = pk.url + '/' + r.id + '/edit'; }
            if (!('key' in r)) { r.key = pk.key + '-' + r.id; }
            if (!('up' in r)) { r.up = r.ua ? String(r.ua).slice(0, 16).replace(/-/g, '/') : ''; }
        });
    }
    unpackRows(D);
    var L =JSON.parse(document.getElementById('pmportal-lang').textContent);
    var CSRF = $('meta[name="csrf-token"]').attr('content');

    /* ------------------------------------------------ request queue ----- */
    // One request at a time, on purpose. Every call below boots the whole
    // framework on the server, and a small server has only a few PHP workers
    // and CPUs for everyone (Laravel's sessions do not lock: the server would
    // run them side by side, each slower), so firing six at once does not make
    // them arrive sooner - it makes all six slower and leaves the one the user
    // is really waiting for at the back of the line. Opening this page used to do
    // exactly that: ten requests, six of them in flight together.
    //
    // Two lanes. Whatever the user is waiting for runs first; speculative
    // work (form prewarms, background embeds) waits for a quiet gap and
    // stands aside the moment real work appears. Published on window so the
    // settings pane and the top bar queue into the same line, and built once
    // per document so a pjax swap does not start a second queue beside it.
    // The page in the panel's frame queues into the line of the page above it: a frame is a
    // document of its own, and with a line of its own its requests ran beside that page's.
    if (!window.ppQueue) {
        try {
            if (window.parent !== window && window.frameElement && window.frameElement.hasAttribute('data-pp-issue-frame')
                && typeof window.parent.ppQueue === 'function') {
                window.ppQueue = window.parent.ppQueue;
            }
        } catch (e) { /* another origin above: a line of its own */ }
    }
    if (!window.ppQueue) {
        window.ppQueue = (function () {
            var hi = [];
            var lo = [];
            var runHi = 0;
            var runLo = 0;
            var gap = null;
            var held = false;
            var GAP_MS = 700;
            // The reader waits for something that does not come through this line (the panel's
            // frame and the inside of an issue's light page, read with fetch by issue-panel.js;
            // the screen of #issue-KEY): queue.userWait. Until it is there no background job
            // starts (the parts of a big project's list, paged: on a server of under two CPUs a
            // part read beside the panel's request made the first panel take 2 s, not 0.3-0.65),
            // and a request of the reader's queued meanwhile goes to the front of its lane.
            // waits: the ones not over yet; a wait the caller forgets ends by itself (WAIT_MAX_MS).
            var waits = 0;
            var WAIT_MAX_MS = 15000;

            function start(job) {
                job.started = true;
                if (job.low) { runLo++; } else { runHi++; }
                var done = function () {
                    if (job.low) { runLo--; } else { runHi--; }
                    pump();
                };
                var p;
                try { p = job.task(); }
                catch (e) { job.reject(e); done(); return; }
                Promise.resolve(p).then(
                    function (v) { job.resolve(v); done(); },
                    function (e) { job.reject(e); done(); }
                );
            }
            // One of the user's requests at a time, and one background one at
            // a time. Counted separately on purpose: strict single file would
            // mean a background request the server is slow to answer holds up
            // the click that comes after it, which is the opposite of what
            // this is for. Two in flight is the worst case, not the norm.
            function pump() {
                // a background job not sent yet stays where it is while the reader waits
                if (waits && gap) { clearTimeout(gap); gap = null; }
                if (hi.length && !runHi) {
                    if (gap) { clearTimeout(gap); gap = null; }
                    start(hi.shift());
                }
                // Speculative work waits for a clear line: nothing of the
                // user's running or queued, plus a moment of quiet after it.
                if (held || waits || !lo.length || gap || runLo || runHi || hi.length) { return; }
                gap = setTimeout(function () {
                    gap = null;
                    if (held || waits || runLo || runHi || hi.length) { pump(); return; }
                    var bg = lo.shift();
                    if (bg) { start(bg); }
                }, GAP_MS);
            }
            // keep: a background job that is not dropped when the page is replaced (a read
            // mark: the issue was read, whatever page comes next).
            // front: a request the reader waits for right now (the issue the panel or the address
            // opens): before the others of its lane. So is any of the reader's queued while a
            // userWait is on (the page in the panel's frame asks through this same line).
            function queue(task, low, keep, front) {
                var job = { task: task, started: false, low: !!low, keep: !!keep };
                var p = new Promise(function (resolve, reject) {
                    job.resolve = resolve;
                    job.reject = reject;
                });
                // Carried on the promise so a click can promote the very job
                // a prewarm queued a moment earlier instead of waiting it out.
                /** @type {any} */ (p).ppJob = job;
                if (low) { lo.push(job); } else if (front || waits) { hi.unshift(job); } else { hi.push(job); }
                pump();
                return p;
            }
            // The reader waits for p (a promise, or nothing: then until the function this answers
            // is called): no background job starts until it is settled, and then only after the
            // quiet gap (GAP_MS) the line keeps anyway. Answers the function that ends the wait
            // (once; it also ends after maxMs, WAIT_MAX_MS by default).
            queue.userWait = function (p, maxMs) {
                var over = false;
                var timer = null;
                var end = function () {
                    if (over) { return; }
                    over = true;
                    if (timer) { clearTimeout(timer); }
                    waits--;
                    pump();
                };
                waits++;
                if (gap) { clearTimeout(gap); gap = null; }
                timer = setTimeout(end, maxMs > 0 ? maxMs : WAIT_MAX_MS);
                if (p && typeof p.then === 'function') { p.then(end, end); }
                return end;
            };
            queue.userWaiting = function () { return waits > 0; };
            queue.promote = function (p) {
                var job = p && p.ppJob;
                if (!job || job.started) { return p; }
                var i = lo.indexOf(job);
                if (i >= 0) { lo.splice(i, 1); job.low = false; hi.push(job); pump(); }
                return p;
            };
            // A pjax swap replaced the page: nothing the old one wanted to
            // warm up is worth a request now.
            queue.dropLow = function () {
                var kept = [];
                lo.splice(0, lo.length).forEach(function (job) {
                    if (job.keep) { kept.push(job); return; }
                    job.reject(new Error('pp-queue-dropped'));
                });
                kept.forEach(function (job) { lo.push(job); });
            };
            queue.waiting = function () { return hi.length + lo.length + runHi + runLo; };
            // While the next page is on its way (a pjax click), nothing
            // speculative starts, and what the old page queued is dropped
            // at once: its warm-ups name the project being left (8107: an
            // edit form of the old project went out 0.2 s into the switch,
            // beside the page itself - on a server of six workers, one of
            // them spent on a page nobody will open).
            queue.hold = function (on) {
                held = !!on;
                if (held) {
                    if (gap) { clearTimeout(gap); gap = null; }
                    queue.dropLow();
                } else {
                    pump();
                }
            };
            if (window.jQuery) {
                window.jQuery(document)
                    .on('pjax:send.ppqueue', function () { queue.hold(true); })
                    .on('pjax:end.ppqueue pjax:error.ppqueue', function () { queue.hold(false); });
            }

            return queue;
        })();
    }
    var ppQueue = window.ppQueue;

    /* ------------------------------------------------ after the first paint */
    // Opening a project (or switching to another one) is one page; what the
    // screen shows first comes inside it (#pmportal-data). Every other request
    // costs a whole framework boot on the server, and on a server of a few
    // PHP workers the ones fired together wait for each other: switching used
    // to fire about fifteen at once. So the extras come in two steps:
    //   ppAfterPaint  - what is on the screen but below the fold or decoration
    //                   (the feed of 最近の動き, the avatars): once the browser
    //                   is idle after drawing the page;
    //   ppAfterSettle - what only warms things up for a later click (edit and
    //                   create forms, issue details): once the reader has
    //                   stayed on the project a moment. Someone clicking
    //                   through projects sends none of it.
    // Both run once per page and not at all for a page that has been replaced.
    var PP_SETTLE_MS = 2500;
    var PP_PHASE = { painted: false, settled: false, paint: [], settle: [] };
    function ppPhaseRun(list) {
        list.splice(0, list.length).forEach(function (fn) {
            if (!alive()) { return; }
            try { fn(); } catch (e) { if (window.console) { window.console.warn('pmportal:', e && e.message); } }
        });
    }
    function ppAfterPaint(fn) {
        if (PP_PHASE.painted) { if (alive()) { fn(); } return; }
        PP_PHASE.paint.push(fn);
    }
    function ppAfterSettle(fn) {
        if (PP_PHASE.settled) { if (alive()) { fn(); } return; }
        PP_PHASE.settle.push(fn);
    }
    // Called by boot.js once the first screen is drawn.
    function ppPhaseStart() {
        var idle = window.requestIdleCallback
            ? function (fn, ms) { return window.requestIdleCallback(fn, { timeout: ms }); }
            : function (fn) { return setTimeout(fn, 50); };
        // a frame for the browser to paint what boot drew, then the first quiet moment
        window.requestAnimationFrame(function () {
            idle(function () {
                PP_PHASE.painted = true;
                ppPhaseRun(PP_PHASE.paint);
            }, 800);
        });
        setTimeout(function () {
            if (!alive()) { return; }
            idle(function () {
                // the paint step first, should the browser have been too busy for it
                PP_PHASE.painted = true;
                ppPhaseRun(PP_PHASE.paint);
                PP_PHASE.settled = true;
                ppPhaseRun(PP_PHASE.settle);
            }, 1000);
        }, PP_SETTLE_MS);
    }

    /* ------------------------------------------------ page title -------- */
    // Every screen here shares one URL path and differs only by the hash, so
    // the title is the only thing a bookmark, a history entry or a crowded tab
    // strip has to tell them apart by. Left alone, all of them are saved under
    // the project's name and become indistinguishable the moment there are two.
    // Captured once so whatever Exment put there stays as the suffix.
    var BASE_TITLE = document.title;
    function setTitle(lead) {
        document.title = lead ? lead + ' | ' + BASE_TITLE : BASE_TITLE;
    }

    /* ---- form styles (only affects the framed admin form) ------------- */
    // A form style applies inside the framed admin form only: it reshapes
    // the .box / .form-group markup the admin ships with, and touches none
    // of the portal's own screens.
    var CUR_FORM_STYLE = (D.form_styles && D.form_style && D.form_styles[D.form_style])
        ? D.form_style
        : (D.form_styles ? Object.keys(D.form_styles)[0] : 'card');
    function applyFormStyle(id, save) {
        if (!D.form_styles || !D.form_styles[id]) { return; }
        CUR_FORM_STYLE = id;
        if (FM && FM.el) {
            [FM.frame, FM.warm].forEach(function (frame) {
                if (!frame || !frame.dataset.ready) { return; }
                try { themeFrame(frame.contentDocument); } catch (e) { /* ignore */ }
            });
        }
        renderFormStyleMenu();
        renderFormStyleBadge();
        if (save) {
            $.ajax({ url: D.urls.form_style, type: 'POST', data: { style: id }, headers: { 'X-CSRF-TOKEN': CSRF } })
                .done(function () { toast(L.form_style_saved); });
        }
    }
    function renderFormStyleMenu() {
        var menu = FM.el && FM.el.querySelector('.pp-fm-style-menu');
        if (!menu) { return; }
        menu.innerHTML = Object.keys(D.form_styles || {}).map(function (id) {
            var style = D.form_styles[id];
            return '<a class="pp-fm-style-item' + (id === CUR_FORM_STYLE ? ' on' : '') + '" data-style="' + esc(id) + '">' +
                '<span class="ic pp-fm-style-swatch pp-fm-style-swatch-' + esc(id) + '"></span>' +
                '<span><span class="lbl">' + esc(style.label || id) + '</span>' +
                (style.description ? '<span class="desc">' + esc(style.description) + '</span>' : '') +
                '</span>' + (id === CUR_FORM_STYLE ? '<i class="fa fa-check"></i>' : '') + '</a>';
        }).join('');
    }
    function renderFormStyleBadge() {
        var badge = FM.el && FM.el.querySelector('.pp-fm-style-label');
        if (!badge) { return; }
        var style = (D.form_styles || {})[CUR_FORM_STYLE] || {};
        badge.textContent = style.label || CUR_FORM_STYLE;
    }

    var ST = {};
    (D.statuses || []).forEach(function (s) { ST[s.k] = s; });
    // A project can hold its status list twice (two 完了, PortalStatusSets): a copy carries
    // "same", the key of the first status of its name. The screens show and offer each status
    // once (stOwn), and an issue in a copy is counted and filtered with the first (stSame).
    function stSame(k) {
        var s = own(ST, k);
        return s && s.same ? String(s.same) : (k === undefined || k === null ? '' : String(k));
    }
    function stOwn() {
        return (D.statuses || []).filter(function (s) { return !s.same; });
    }
    // the keys of a status and of its copies
    function stKeys(k) {
        return (D.statuses || []).filter(function (s) { return stSame(s.k) === String(k); }).map(function (s) { return String(s.k); });
    }
    var ARROWS = {
        dd: 'M6 0l4 5H8v2H4V5H2zM6 6l4 5H8v3H4v-3H2z',
        up: 'M6 1l5 6H8v6H4V7H1z',
        right: 'M13 7l-6 5V9H1V5h6V2z',
        down: 'M6 13L1 7h3V1h4v6h3z'
    };
    var FEED_IC = {
        add: { i: 'fa-plus', c: '#4caf93' }, chg: { i: 'fa-pencil', c: '#4488c5' },
        cmt: { i: 'fa-comment', c: '#eda62a' }, file: { i: 'fa-paperclip', c: '#7f95a8' },
        wiki: { i: 'fa-book', c: '#8e44ad' }, wiki_add: { i: 'fa-book', c: '#8e44ad' }
    };

    /* ------------------------------------------------ tiny helpers ------ */
    function esc(s) {
        // The apostrophe is escaped in hex rather than the usual &#39;.
        // Exment's pjax layer runs the fragment through a decoder that turns
        // every DECIMAL numeric entity back into its character before the
        // browser sees it, and it does not skip script bodies - so a literal
        // '&#39;' here came back as ''', which is a syntax error that killed
        // this whole file and left the portal blank after a pjax navigation.
        // The hex form escapes the same character and the decoder ignores it.
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#x27;' }[c];
        });
    }
    // Colours from the status / type / priority master tables are dropped into
    // style attributes. Escaping is not enough on its own: a value like
    // "#fff;position:fixed;inset:0" never closes the attribute yet still paints
    // a full-screen overlay, so only a plain hex colour is let through and
    // anything else becomes a neutral grey. Colours are also checked on save;
    // this is the render-time backstop that holds even for a row saved another
    // way.
    function ppColor(v, fallback) {
        return /^#[0-9a-fA-F]{3}([0-9a-fA-F]{3})?$/.test(String(v == null ? '' : v)) ? String(v) : (fallback || '#95a5a6');
    }
    // An entry of a map that is keyed by data. A status, a sort column or a
    // user id arrives from the payload, the address bar or a stored filter,
    // and "constructor" or "__proto__" would otherwise answer with whatever
    // Object.prototype keeps under that name - truthy, and nothing like the
    // entry the caller went on to read from.
    function own(map, key) {
        return (map && Object.prototype.hasOwnProperty.call(map, key)) ? map[key] : undefined;
    }

