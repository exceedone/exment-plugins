    /* ------------------------------------------------ project head ------ */
    function renderHead() {
        var p = D.project;
        var people = [p.manager].concat(p.members || [], p.viewers || []).filter(function (v, i, a) {
            return v && a.indexOf(v) === i;
        });
        document.getElementById('pp-projhead').innerHTML =
            // Back to the list of projects, shaped and placed like the issue
            // detail's 課題一覧へ, so the two read as one kind of button.
            // On a phone only its arrow shows (S4).
            (D.urls.projects ? '<a class="bl-dback bl-dback-s bl-dback-proj" href="' + esc(D.urls.projects) + '" title="' + esc(L.back_projects) + '" aria-label="' + esc(L.back_projects) + '">' +
                '<i class="fa fa-angle-left"></i> <span class="tx">' + esc(L.back_projects) + '</span></a>' : '') +
            '<div class="bl-projicon"><i class="fa fa-folder-open"></i></div>' +
            // One line: name, then dates / manager / note beside it. The note
            // is cut to what fits and opens in place on a click
            // (the header took a third of the screen).
            // M3: the name opens the list of projects (the top bar's), to
            // go to another one on the same tab.
            '<div class="bl-projinfo"><span class="bl-projttl"><button type="button" class="bl-projname pp-pjswitch" title="' + esc(L.pj_switch) + '" aria-haspopup="true">' +
                '<span class="nm" title="' + esc(p.name) + '">' + esc(p.name) + '</span><i class="fa fa-caret-down"></i></button>' +
            (p.key ? '<span class="bl-projkey">' + esc(p.key) + '</span>' : '') +
            (p.status ? '<span class="bl-pill" style="background:' + ppColor(p.status.c) + ';">' + esc(p.status.l) + '</span>' : '') +
            // the project's settings beside its name: a phone only, which has no
            // 設定 tab (a wide screen has it at the right end of the tabs)
            (D.can && D.can.manage ? '<a class="bl-projset" href="#settings" title="' + esc(L.proj_settings) + '" aria-label="' + esc(L.proj_settings) + '">' +
                '<i class="fa fa-cog"></i><span class="tx">' + esc(L.proj_settings) + '</span></a>' : '') +
            // S4: the dates, the manager and the note wait behind this ⓘ, so the
            // head is one line (on a phone the people too).
            '<button type="button" class="bl-projmore" aria-expanded="false" aria-controls="pp-projmeta" title="' + esc(L.proj_info) + '" aria-label="' + esc(L.proj_info) + '"><i class="fa fa-info-circle"></i></button>' +
            '</span><div class="bl-projmeta" id="pp-projmeta"><span class="mi"><i class="fa fa-calendar"></i>' +
            esc(p.start || '—') + ' 〜 ' + esc(p.end || '—') + '</span>' +
            '<span class="mi"><i class="fa fa-user"></i>' + esc(L.role_pm) + ': ' + esc(user(p.manager).n) + '</span>' +
            (p.note ? '<a class="bl-projnote" href="javascript:void(0);" aria-expanded="false" title="' + esc(p.note) + '">' +
                '<i class="fa fa-info-circle"></i><span class="tx">' + esc(p.note) + '</span></a>' : '') + '</div></div>' +
            // avatars, fetched-at and the refresh button wrap as one group
            // the first five, then "+N" (the others' names on it)
            '<div class="bl-projside"><div class="bl-avatars">' + headAvatars(people, 5) + '</div>' +
            // A check that finds nothing changed is silent, which reads exactly
            // like a check that never ran. The time the data on screen was
            // fetched is what tells the two apart.
            '<span class="pp-freshat">' + esc(String(L.rf_at).replace(':time', String(D.now || ''))) + '</span>' +
            // ⟳ alone (its word in its tooltip and read out)
            '<a class="bl-btn-sub pp-refresh" href="javascript:void(0);" role="button" title="' + esc(L.rf_button) + '" aria-label="' + esc(L.rf_button) + '">' +
            '<i class="fa fa-refresh" aria-hidden="true"></i><span class="tx"> ' + esc(L.rf_button) + '</span></a></div>' +
            // POS-1: the one 課題の追加 inside a project, at the right of its
            // name's row (the top bar's is for the pages across projects).
            (CAN_ADD_ISSUE && !p.archived ? '<a class="bl-btn-main pp-projadd" href="#new" title="' + esc(L.pos_add_tip) + '">' +
                '<i class="fa fa-plus"></i><span class="tx"> ' + esc(L.add_issue) + '</span></a>' : '');
        var head = document.getElementById('pp-projhead');
        if (head && !head._ppHeadBound) {
            head._ppHeadBound = true;
            head.addEventListener('click', function (ev) {
                var more = ev.target.closest('.bl-projmore');
                if (more) {
                    more.setAttribute('aria-expanded', head.classList.toggle('info-open') ? 'true' : 'false');
                    return;
                }
                if (ev.target.closest('.pp-pjswitch') && window.ppTopOpenProjects) {
                    ev.preventDefault();
                    ev.stopPropagation();
                    window.ppTopOpenProjects();
                }
            });
        }
    }

    // The people of the project in the head: the first `max`, then "+N" with the
    // others' names in its tooltip.
    function headAvatars(people, max) {
        var list = people || [];
        if (list.length <= max) { return avlist(list); }
        var rest = list.slice(max);
        var names = rest.map(function (u) { return user(u).n; }).join('、');
        return avlist(list.slice(0, max)) +
            '<span class="bl-av pp-av-more" title="' + esc(names) + '" aria-label="' + esc(names) + '">+' + rest.length + '</span>';
    }
    // The ⓘ's box closes on a click outside it, and with Esc (a wide screen: on a
    // phone it opens in the head itself and stays until ⓘ is pressed again).
    document.addEventListener('click', function onPpProjInfo(ev) {
        if (!alive()) { document.removeEventListener('click', onPpProjInfo); return; }
        var head = document.getElementById('pp-projhead');
        if (!head || !head.classList.contains('info-open')) { return; }
        if (ev.target.closest && ev.target.closest('.bl-projmore, .bl-projmeta')) { return; }
        if (window.matchMedia && !window.matchMedia('(min-width: 761px)').matches) { return; }
        projInfoClose(head);
    });
    document.addEventListener('keydown', function onPpProjInfoKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onPpProjInfoKey); return; }
        var head = document.getElementById('pp-projhead');
        if (head && head.classList.contains('info-open') && ppEscKey(ev)) { projInfoClose(head); }
    });
    function projInfoClose(head) {
        head.classList.remove('info-open');
        var more = head.querySelector('.bl-projmore');
        if (more) { more.setAttribute('aria-expanded', 'false'); }
    }

    /* ------------------------------------------------ home -------------- */
    function renderHome() {
        hintHome();
        var open = (D.issues || []).filter(function (i) { return !isDone(i.st); });
        var overdue = open.filter(function (i) { return dueOver(i); });
        var soon = open.filter(function (i) { return i.dd && !dueOver(i) && daysTo(i.dd) <= 3; });
        // a paged project still being read: the numbers of all its issues (pagedTally, D.paged.counts)
        var tally = pagedTally();
        var pgc = tally ? (D.paged.counts || {}) : null;
        if (tally) {
            open = { length: tally.open };
            overdue = { length: tally.overdue };
            soon = { length: tally.soon };
        }
        document.getElementById('pp-stats').innerHTML =
            '<div class="bl-stat"><div class="n">' + (pagedAll() + arCount()) + '</div><div class="l"><i class="fa fa-tasks"></i>' + L.stat_all + '</div></div>' +
            '<div class="bl-stat"><div class="n">' + open.length + '</div><div class="l"><i class="fa fa-folder-open-o"></i>' + L.stat_open + '</div></div>' +
            '<div class="bl-stat' + (overdue.length ? ' warn' : '') + '"><div class="n">' + overdue.length + '</div><div class="l"><i class="fa fa-exclamation-circle"></i>' + L.stat_overdue + '</div></div>' +
            '<div class="bl-stat"><div class="n">' + soon.length + '</div><div class="l"><i class="fa fa-clock-o"></i>' + L.stat_soon + '</div></div>';

        var stack = '', leg = '';
        stOwn().forEach(function (s) {
            var n = (pgc ? stKeys(s.k).reduce(function (m, k) { return m + (Number(own(pgc, k)) || 0); }, 0)
                : D.issues.filter(function (i) { return stSame(i.st) === String(s.k); }).length) +
                stKeys(s.k).reduce(function (m, k) { return m + arIn('by_status', k); }, 0);
            if (n) { stack += '<i style="flex:' + n + ';background:' + ppColor(s.c) + '" title="' + esc(s.l) + ' ' + n + '"></i>'; }
            leg += '<span><span class="sw" style="background:' + ppColor(s.c) + '"></span>' + esc(s.l) + ' <b>' + n + '</b>' + L.unit_cnt + '</span>';
        });
        document.getElementById('pp-stack').innerHTML = stack;
        document.getElementById('pp-leg').innerHTML = leg;

        var ms = '';
        Object.keys(D.milestones || {}).forEach(function (k) {
            var m = D.milestones[k];
            var all = D.issues.filter(function (i) { return i.ms === k; });
            // Archived issues are finished ones.
            var arN = arIn('by_ms', k);
            var done = all.filter(function (i) { return isDone(i.st); });
            // a paged project still being read: of all its issues
            var msN = tally ? own(tally.ms, k) : undefined;
            if (tally) {
                all = { length: msN ? Number(msN[0]) || 0 : 0 };
                done = { length: msN ? Number(msN[1]) || 0 : 0 };
            }
            if (!all.length && !arN) { return; }
            done = { length: done.length + arN };
            all = { length: all.length + arN };
            var pct = Math.round(done.length * 100 / all.length);
            // the days to the date, or past it; none for a finished one
            var left = m.due && done.length < all.length ? daysTo(m.due) : null;
            ms += '<div class="row"><span class="nm"><i class="fa fa-flag-checkered" style="color:#8e44ad;margin-right:6px;"></i>' + esc(m.l) + '</span>' +
                '<span class="bl-pbar"><i style="width:' + pct + '%"></i></span>' +
                '<span class="cnt">' + done.length + '/' + all.length + esc(L.unit_cnt) +
                (left !== null ? esc(L.sep_dot + (left < 0 ? fmt(L.ms_over, -left) : fmt(L.ms_left, left))) : '') + '</span></div>';
        });
        document.getElementById('pp-ms').innerHTML = ms || ('<div style="color:var(--bl-faint);">' + esc(L.empty) + '</div>');

        var p = D.project;
        var members = '<div class="bl-member">' + avname(p.manager) + '<span class="role">' + L.role_pm + '</span></div>';
        (p.members || []).forEach(function (u) {
            if (u === p.manager) { return; }
            members += '<div class="bl-member">' + avname(u) + '<span class="role">' + L.role_member + '</span></div>';
        });
        (p.viewers || []).forEach(function (u) {
            members += '<div class="bl-member">' + avname(u) + '<span class="role">' + L.role_viewer + '</span></div>';
        });
        document.getElementById('pp-members').innerHTML = members;

        renderFeed(true);
        renderFirstSteps();
    }
    // M10: a project with no issue yet says what to do first.
    function renderFirstSteps() {
        var box = document.getElementById('pp-home-empty');
        if (!box) { return; }
        var none = !(D.issues || []).length && !arCount();
        box.hidden = !none;
        if (!none) { box.innerHTML = ''; return; }
        var steps = [];
        if (CAN_ADD_ISSUE) { steps.push(['#new', 'fa-plus', L.fs_add_issue]); }
        if (D.can && D.can.manage) {
            steps.push(['#settings', 'fa-user-plus', L.fs_invite]);
            steps.push(['#settings', 'fa-list-ol', L.fs_statuses]);
        }
        box.innerHTML = '<div class="t"><i class="fa fa-lightbulb-o"></i> ' + esc(L.empty_issues) + '</div>' +
            (steps.length ? '<ol>' + steps.map(function (st) {
                return '<li><a class="bl-btn-sub" href="' + esc(st[0]) + '"><i class="fa ' + st[1] + '"></i> ' + esc(st[2]) + '</a></li>';
            }).join('') + '</ol>' : '');
    }

    /* ------------------------------------------------ recent updates ---- */
    // S15, M5: 「最近の更新」 is not in the page; it is read after it, ten at a
    // time, and もっと見る reads the next ten (?before=). A server that still
    // sends it with the page (D.feed an array) is shown ten at a time too.
    var FEED = { rows: [], next: '', more: false, busy: false, seq: 0, shown: 10, local: false, loaded: false };
    function feedRowHtml(f) {
        var ic = own(FEED_IC, f.tp) || FEED_IC.chg;
        var link;
        if (f.kind === 'issue') {
            link = '<a class="bl-issuelink" href="#' + esc(issueHash(f.id)) + '">' + esc(f.key) + ' ' + esc(f.label) + '</a>';
        } else if (f.kind === 'wiki') {
            link = '<a class="bl-issuelink pp-wikilink" href="#wiki" data-wiki="' + esc(f.id) + '">' + esc(f.label) + '</a>';
        } else if (f.kind === 'file') {
            link = '<a class="bl-issuelink" href="#files">' + esc(f.label) + '</a>';
        } else {
            link = esc(f.label);
        }
        var verb = own({ add: L.feed_add, chg: L.feed_chg, cmt: L.feed_cmt, file: L.feed_file, wiki: L.feed_wiki, wiki_add: L.feed_wiki_add }, f.tp) || L.feed_chg;
        if (f.kind === 'project') { verb = L.feed_project; }
        return '<div class="item"><span class="ic" style="background:' + ppColor(ic.c) + '"><i class="fa ' + ic.i + '"></i></span>' +
            '<div><div class="tx"><span class="who">' + esc(user(f.by).n) + '</span> ' + fmt(esc(verb), link) +
            (f.extra ? '<span class="ex">' + esc(f.extra) + '</span>' : '') + '</div>' +
            '<div class="tm"><i class="fa fa-clock-o"></i> ' + esc(f.at) + '</div></div></div>';
    }
    function paintFeed() {
        var box = document.getElementById('pp-feed');
        if (!box) { return; }
        var rows = FEED.local ? FEED.rows.slice(0, FEED.shown) : FEED.rows;
        var more = FEED.local ? FEED.rows.length > FEED.shown : FEED.more;
        box.innerHTML = (rows.map(feedRowHtml).join('') || ('<div style="color:var(--bl-faint);">' + esc(L.empty) + '</div>')) +
            (more ? '<button type="button" class="bl-btn-sub pp-feed-more"' + (FEED.busy ? ' disabled' : '') + '>' +
                (FEED.busy ? '<i class="fa fa-spinner fa-spin"></i> ' : '') + esc(L.feed_more) + '</button>' : '');
    }
    // fresh: the page's data was (re)read - the first page is asked again
    // (the server keeps it until something changes, so this is cheap).
    function renderFeed(fresh) {
        var box = document.getElementById('pp-feed');
        if (!box) { return; }
        if (Array.isArray(D.feed)) {
            FEED.local = true;
            FEED.rows = D.feed;
            FEED.loaded = true;
            paintFeed();
            return;
        }
        FEED.local = false;
        if (!FEED.loaded) { box.innerHTML = skel(3); }
        if (fresh || !FEED.loaded) { feedWant(); }
    }
    // The feed sits on ホーム only, below the numbers: it is asked for once
    // ホーム is on the screen and the page has been drawn (ppAfterPaint), not
    // with the page itself. A switch that lands on 課題 or the board asks for
    // no feed at all until ホーム is opened (show() calls feedPendingRun).
    function feedWant() {
        FEED.pending = true;
        ppAfterPaint(feedPendingRun);
    }
    function feedPendingRun() {
        if (!FEED.pending || !alive() || currentScreen !== 'home') { return; }
        FEED.pending = false;
        feedLoad(false);
    }
    function feedLoad(older) {
        if (!(D.urls && D.urls.base)) { return; }
        if (older && (FEED.busy || !FEED.next)) { return; }
        var seq = ++FEED.seq;
        var params = { limit: 10 };
        if (older) { params.before = FEED.next; }
        FEED.busy = !!older;
        if (older) { paintFeed(); }
        // In the normal lane: it is on the screen (the slow lane is dropped
        // when the page boots, and this is asked for while it does).
        ppQueue(function () {
            // still waiting in the line when this page was replaced: not asked
            if (!alive()) { return null; }
            return $.getJSON(D.urls.base + '/feed', params);
        }).then(function (res) {
            if (!alive() || seq !== FEED.seq) { return; }
            FEED.busy = false;
            if (!res || !res.ok || !Array.isArray(res.feed)) { if (!FEED.loaded) { feedFailed(); } else { paintFeed(); } return; }
            FEED.rows = older ? FEED.rows.concat(res.feed) : res.feed;
            FEED.next = String(res.next || '');
            FEED.more = !!res.more;
            FEED.loaded = true;
            paintFeed();
        }).catch(function (e) {
            if (window.console && e && e.message) { window.console.warn('pmportal feed:', e.message); }
            if (!alive() || seq !== FEED.seq) { return; }
            FEED.busy = false;
            if (!FEED.loaded) { feedFailed(); } else { paintFeed(); }
        });
    }
    function feedFailed() {
        var box = document.getElementById('pp-feed');
        if (box) { box.innerHTML = '<div style="color:var(--bl-faint);">' + esc(L.hc_fail) + '</div>'; }
    }
    (function () {
        var box = document.getElementById('pp-feed');
        if (!box) { return; }
        box.addEventListener('click', function (ev) {
            if (!(ev.target.closest && ev.target.closest('.pp-feed-more'))) { return; }
            ev.preventDefault();
            if (FEED.local) { FEED.shown += 10; paintFeed(); return; }
            feedLoad(true);
        });
    }());

    /* ------------------------------------------------ archive ----------- */
    // issues finished more than D.archive.days days ago are not in
    // the page. D.archive counts them (per status, milestone, parent) so the
    // numbers still cover the whole project; the rows come on request.
    var AR = { loaded: false, show: false, busy: null };
    function arOn() { return !!(D.archive && D.archive.count > 0); }
    // What D.issues is missing: nothing once the rows are here.
    function arCount() { return arOn() && !AR.loaded ? Number(D.archive.count) || 0 : 0; }
    function arIn(map, k) { return arOn() && !AR.loaded ? Number((D.archive[map] || {})[String(k)] || 0) : 0; }
    function loadArchived() {
        if (!arOn() || AR.loaded) { return $.Deferred().resolve().promise(); }
        if (AR.busy) { return AR.busy; }
        AR.busy = $.getJSON(D.archive.url).then(function (res) {
            if (!alive() || !res || !res.ok) { return; }
            $.extend(D.users, res.users || {});
            var have = {};
            (D.issues || []).forEach(function (i) { have[String(i.id)] = true; });
            (res.issues || []).forEach(function (r) {
                if (!have[String(r.id)]) { r.ar = true; D.issues.push(r); }
            });
            AR.loaded = true;
        }).always(function () { AR.busy = null; });

        return AR.busy;
    }
    function showArchived(on) {
        AR.show = !!on;
        if (!on) { PAGE.no = 1; renderIssues(); return; }
        var note = document.getElementById('pp-ar-note');
        if (note) { note.textContent = L.ar_loading; }
        loadArchived().then(function () {
            if (!alive()) { return; }
            PAGE.no = 1;
            renderIssues();
        }, function () { toast(L.ar_fail, true); renderIssues(); });
    }
    /* ------------------------------------------------ hints (once) ------ */
    // HINT-1: a short hint where it fits the project, each shown once per
    // person: closed with ✕ or used, it does not come back (kept in this
    // browser). A hint that does not fit is not shown at all.
    var HINT_MANY_DUES = 10;
    var HINT_LONG_LIST = 50;
    function hintKey(id) { return 'pmportal.hint.' + id + '.u' + String(D.me || 0); }
    function hintSeen(id) {
        try { return localStorage.getItem(hintKey(id)) === '1'; } catch (e) { return true; }
    }
    function hintDone(id) {
        try { localStorage.setItem(hintKey(id), '1'); } catch (e) { /* shown again next time */ }
    }
    // Whether a hint fits: plain data in, so it is tested without a page.
    function hintWants(id, facts) {
        if (id === 'remind') { return !!facts.reminderUrl && facts.openWithDue >= HINT_MANY_DUES; }
        if (id === 'saved') { return facts.matched >= HINT_LONG_LIST && facts.saved === 0; }
        return false;
    }
    function hintShow(box, id, text, goLabel, go) {
        if (!box) { return; }
        if (hintSeen(id)) { box.hidden = true; return; }
        box.innerHTML = '<i class="fa fa-lightbulb-o"></i> <span>' + esc(text) + '</span>' +
            (goLabel ? ' <a href="javascript:void(0);" class="go">' + esc(goLabel) + '</a>' : '') +
            '<button type="button" class="x" aria-label="' + esc(L.m_close) + '" title="' + esc(L.m_close) + '">&times;</button>';
        box.hidden = false;
        box.onclick = function (ev) {
            var x = ev.target.closest && ev.target.closest('.x');
            var g = ev.target.closest && ev.target.closest('.go');
            if (!x && !g) { return; }
            ev.preventDefault();
            // the same click must not reach a menu's close-on-outside-click
            // (保存した条件 opens below and would close at once)
            ev.stopPropagation();
            hintDone(id);
            box.hidden = true;
            if (g && go) { setTimeout(go, 0); }
        };
    }
    // The project home: many due dates and reminders there to be used - for
    // the manager, who is the one given the reminders' page.
    function hintHome() {
        var box = document.getElementById('pp-hint-home');
        if (!box) { return; }
        var url = box.getAttribute('data-reminder-url') || '';
        var open = (D.issues || []).filter(function (i) { return !isDone(i.st) && i.dd; }).length;
        if (!hintWants('remind', { reminderUrl: url, openWithDue: open })) { box.hidden = true; return; }
        hintShow(box, 'remind.p' + String((D.project && D.project.id) || 0), L.hint_remind, L.hint_remind_go, function () { location.href = url; });
    }
    // The issue list: a long list and no saved condition yet.
    function hintList(matched, saved) {
        var box = document.getElementById('pp-hint-list');
        if (!box) { return; }
        if (!hintWants('saved', { matched: matched, saved: saved })) { box.hidden = true; return; }
        // in the 保存した条件 menu itself: no link to it
        hintShow(box, 'saved', L.hint_saved, '', null);
    }
