    /* ------------------------------------------------ error wording ---- */
    // What a person reads when a request fails. The portal's own refusals
    // carry the sentence to show in `message`, beside a machine code in
    // `error` that is only ever branched on: the codes are English, and so is
    // whatever a proxy, the framework's own error page or the browser's
    // exception has to say. So, in this order: the portal's sentence, one
    // picked by the HTTP status (0 = no answer at all), the caller's own
    // fallback, the catch-all.
    function errText(status, body, fallback) {
        if (body && typeof body === 'object' && body.ok === false
            && typeof body.message === 'string' && body.message.trim() !== '') {
            return body.message;
        }
        var http = (L && L.http) || {};
        var said = http.messages || {};
        // A 403 that is not Exment's: a firewall in front of the site (AWS WAF) refused what was
        // sent - a body with localhost or ../ in it - and answered with its own page. Not a
        // permission, so not said as one.
        if (status === 403 && !body && own(said, 'blocked')) { return own(said, 'blocked'); }
        var known = typeof status === 'number' && isFinite(status);
        var key = known ? own(http.status, String(status)) : undefined;
        if (!key && known && status >= 500) { key = 'server'; }
        var text = key ? own(said, key) : '';
        if (typeof text === 'string' && text !== '') { return text; }

        return fallback || own(said, 'other') || '';
    }
    // The body of a failed jQuery request, when it was JSON. Read only to
    // find the portal's own sentence in it: the raw text is never shown.
    function xhrBody(xhr) {
        if (!xhr) { return null; }
        if (xhr.responseJSON && typeof xhr.responseJSON === 'object') { return xhr.responseJSON; }
        try {
            var parsed = JSON.parse(String(xhr.responseText || ''));
            return (parsed && typeof parsed === 'object') ? parsed : null;
        } catch (e) { return null; }
    }
    // The longest body, comment and wiki page the portal takes (PortalDefinition::MAX_BODY).
    function maxBody() {
        var n = Number(((L && L.http) || {}).max_body);
        return n > 0 ? n : 200000;
    }
    function tooLongText(max) {
        var said = ((L && L.http) || {}).messages || {};
        return String(own(said, 'too_long_text') || '').replace(':max', Number(max).toLocaleString());
    }
    function xhrErr(xhr, fallback) {
        return errText(xhr && typeof xhr.status === 'number' ? xhr.status : null, xhrBody(xhr), fallback);
    }
    // A fetch answer as one pair, whatever came back: the status, and the
    // body when it was JSON - null for a proxy's html page. ppNoAnswer is the
    // same pair for a request that got no answer at all (status 0), so a
    // failure is worded from the pair alone and never from the browser's
    // own English exception text.
    function ppJson(r) {
        return r.json().then(function (body) {
            return { status: r.status, body: body };
        }, function () {
            return { status: r.status, body: null };
        });
    }
    function ppNoAnswer() { return { status: 0, body: null }; }
    function fmt(tpl) {
        var args = Array.prototype.slice.call(arguments, 1), i = 0;
        return String(tpl).replace(/%s/g, function () { return args[i++]; });
    }
    // An SVG tooltip, built without ever writing the tag name as one literal.
    // Exment's pjax layer picks the page title out of the response by string
    // search, and older builds close it at the LAST </title> in the body, so a
    // second one anywhere - even inside this script - makes the pjax fragment
    // swallow the whole admin layout and render it twice. Assembling the tag
    // at runtime keeps the native tooltip and leaves that scan alone, which is
    // what lets the portal work on an install that has not been patched.
    var SVG_TIP = 'title';
    function svgTip(text) {
        return '<' + SVG_TIP + '>' + esc(text) + '</' + SVG_TIP + '>';
    }
    function user(id) { return own(D.users, id) || { n: '?', i: '?', c: '#95a5a6' }; }
    function reEsc(s) { return String(s).replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); }
    // Who can be written with an @. The autocomplete inserts the display name
    // as it stands - "@鈴木 課長" - so a character class can never match one:
    // the names are matched literally instead, longest first so "@鈴木 課長"
    // wins over a colleague who is just "@鈴木". Rebuilt only when the set of
    // people changes, since this runs once per comment on a long timeline.
    var MENTIONS = { key: null, re: null, by: {} };
    function mentions() {
        var ids = Object.keys(D.users || {});
        var key = ids.join(',');
        if (MENTIONS.key === key) { return MENTIONS; }
        var by = {}, names = [];
        ids.forEach(function (id) {
            var name = String(user(id).n || '').trim();
            if (!name || name === '?') { return; }
            // The text being scanned has already been escaped, so the name
            // has to be matched in the shape it now has on the page.
            var shown = esc(name);
            if (by[shown] === undefined) { by[shown] = id; names.push(shown); }
        });
        names.sort(function (a, b) { return b.length - a.length; });
        MENTIONS = {
            key: key,
            by: by,
            // The leading guard keeps the @ in an address out of it: the
            // "@example" in "someone@example.com" is not a mention.
            re: names.length ? new RegExp('(^|[^\\w@.])@(' + names.map(reEsc).join('|') + ')', 'g') : null
        };

        return MENTIONS;
    }
    // the avatar the user registered in Exment, laid over the
    // initial; if the image cannot load it removes itself and the initial shows.
    //
    // Each picture is a request to Exment (/files), a framework boot of its
    // own, so the ones of a page just opened wait until it is drawn
    // (ppAfterPaint): until then the initial shows, as it does while any
    // picture loads. A picture this window has shown already (an earlier
    // project, before a pjax switch) is in the browser and goes in at once.
    var AV_SEEN = window.ppAvSeen || (window.ppAvSeen = {});
    function avImg(u) {
        if (!(u && u.a)) { return ''; }
        if (PP_PHASE.painted || own(AV_SEEN, u.a)) {
            AV_SEEN[u.a] = true;
            return '<img class="bl-avimg"' + sfImgAttrs(u.a) + ' alt="" onerror="' + AV_ERR + '">';
        }
        return '<img class="bl-avimg" data-pp-src="' + esc(u.a) + '" hidden alt="" loading="lazy" onerror="' + AV_ERR + '">';
    }
    // a picture that does not come is taken away - unless it was a short-lived address, which goes back to the
    // picture's own one first (signed-files.js marks it data-pp-fback)
    var AV_ERR = "if(this.getAttribute('data-pp-fback')==='1'){this.removeAttribute('data-pp-fback');}else{this.remove();}";
    // also run by show(), for a piece of markup drawn early and put in later
    function avRelease() {
        if (!PP_PHASE.painted) { return; }
        document.querySelectorAll('img.bl-avimg[data-pp-src]').forEach(function (img) {
            var src = img.getAttribute('data-pp-src');
            img.removeAttribute('data-pp-src');
            AV_SEEN[src] = true;
            img.hidden = false;
            // by its short-lived address when Exment gives one (asked for with the other pictures in view)
            if (sfEntry() && sfId(src)) {
                img.setAttribute('data-pp-fsrc', src);
                sfWatch(img);
                return;
            }
            img.src = src;
        });
    }
    ppAfterPaint(avRelease);
    function av(id, lg) {
        var u = user(id);
        return '<span class="bl-av' + (lg ? ' lg' : '') + '" style="background:' + ppColor(u.c) + '" title="' + esc(u.n) + '">' + esc(u.i) + avImg(u) + '</span>';
    }
    function avname(id) { return '<span class="bl-avname">' + av(id) + esc(user(id).n) + '</span>'; }
    function avlist(ids) { return (ids || []).map(function (i) { return av(i); }).join(''); }
    function pill(st) {
        var s = own(ST, st);
        return '<span class="bl-pill" style="background:' + ppColor(s ? s.c : '#95a5a6') + '">' + esc(s ? s.l : st) + '</span>';
    }
    function tag(ty) {
        var t = own(D.types, ty);
        // the type's colour as a tint behind dark text (style.blade.php, .bl-tag)
        return t ? '<span class="bl-tag" style="--bl-tag-c:' + ppColor(t.c) + '">' + esc(t.l) + '</span>' : '';
    }
    function prio(p, iconOnly) {
        var o = own(D.priorities, p);
        if (!o) { return ''; }
        return '<span class="bl-prio" style="color:' + ppColor(o.c) + '" title="' + esc(o.l) + '">' +
            '<svg width="14" height="14" viewBox="0 0 14 14"><path fill="currentColor" d="' + (own(ARROWS, o.arrow) || ARROWS.right) + '"/></svg>' +
            (iconOnly ? '' : esc(o.l)) + '</span>';
    }
    function isDone(st) { var s = own(ST, st); return !!(s && s.done); }
    function d2(s) { return s ? String(s).replace(/^\d\d\d\d-/, '').replace('-', '/') : '—'; }
    // An hour count: the server sends a number or null, so 0 is a real
    // answer and shows as 0, and only a missing value reads as a dash.
    function hours(v) { return (v == null || v === '' ? '—' : String(v)) + ' h'; }
    function daysTo(s) {
        if (!s) { return null; }
        return Math.round((/** @type {any} */ (new Date(s + 'T00:00:00')) - /** @type {any} */ (new Date(D.today + 'T00:00:00'))) / 86400000);
    }
    // Schema 25: where an imported issue came from - its old key (a link
    // when the server vouched for the URL), and who raised and last changed
    // it there. '' for an issue made here, so the row stays away.
    function sourceHtml(src) {
        if (!src) { return ''; }
        var out = [];
        if (src.key || src.url) {
            var label = esc(src.key || src.url);
            out.push(src.url ? '<a href="' + esc(src.url) + '" target="_blank" rel="noopener noreferrer">' + label + ' <i class="fa fa-external-link"></i></a>' : label);
        }
        if (src.cby || src.cd) { out.push(esc(L.src_created) + ' ' + esc([src.cby, src.cd].filter(Boolean).join(' '))); }
        if (src.uby || src.ud) { out.push(esc(L.src_updated) + ' ' + esc([src.uby, src.ud].filter(Boolean).join(' '))); }
        if (src.asg) { out.push(esc(L.src_assignees) + ' ' + esc(src.asg)); }
        return out.join('<br>');
    }
    // A date (2026-12-11) or a date and time (2026/12/11 09:30) the short way: without the
    // year in the year of `today` (12/11, 12/11 09:30), with it otherwise (2027/01/05), so a
    // date of another year never reads as this year's. '' for nothing.
    function dateShort(s, today) {
        var m = /^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(.*)$/.exec(String(s || '').trim());
        if (!m) { return String(s || ''); }
        var md = ('0' + m[2]).slice(-2) + '/' + ('0' + m[3]).slice(-2) + m[4];
        return String(today || '').slice(0, 4) === m[1] ? md : m[1] + '/' + md;
    }
    // The due date with its time (schema 22), e.g. 11/20 15:00; the year only when it is
    // not this year's (dateShort).
    function dueText(iss) { return (iss.dd ? dateShort(iss.dd, D.today) : '—') + (iss.dd && iss.dt ? ' ' + iss.dt : ''); }
    // The start date with its time (schema 33), e.g. 11/20 9:00; '' for none (the list leaves
    // the cell empty, the issue's own box says — itself).
    function startText(iss) { return iss.sd ? dateShort(iss.sd, D.today) + (iss.stm ? ' ' + iss.stm : '') : ''; }
    // The clock now, HH:MM. On this computer - unless the user reads the
    // portal in a time zone that is not the site's: then it is the user's
    // clock, counted on from the time the server stamped into the data
    // (D.now), since the computer may be set to yet another zone. It stops
    // at the end of the day D.today names.
    function nowHM() {
        var n = new Date();
        var m = D.tz_differs ? /^(\d{1,2}):(\d{2})$/.exec(String(D.now || '')) : null;
        if (!m) { return ('0' + n.getHours()).slice(-2) + ':' + ('0' + n.getMinutes()).slice(-2); }
        var mins = Number(m[1]) * 60 + Number(m[2]) + Math.floor((Date.now() - (D._at || Date.now())) / 60000);
        mins = Math.min(Math.max(mins, 0), 1439);
        return ('0' + Math.floor(mins / 60)).slice(-2) + ':' + ('0' + (mins % 60)).slice(-2);
    }
    // Past due: a day before today, or today with a time that has gone by.
    // An issue without a time is due at the end of its day, as before.
    function dueOver(iss) {
        if (!iss || !iss.dd) { return false; }
        var days = daysTo(iss.dd);
        return days < 0 || (days === 0 && !!iss.dt && nowHM() > iss.dt);
    }
    function dueCell(iss) {
        if (!iss.dd) { return '<span class="bl-due">—</span>'; }
        var days = daysTo(iss.dd);
        if (!isDone(iss.st) && dueOver(iss)) {
            return '<span class="bl-due over"><span class="bl-due-part"><i class="fa fa-exclamation-circle"></i> ' + esc(dueText(iss)) + '</span> ' +
                '<span class="bl-due-part">(' + esc(fmt(L.overdue_d, Math.max(-days, 0))) + ')</span></span>';
        }
        if (!isDone(iss.st) && days <= 3) {
            return '<span class="bl-due soon"><span class="bl-due-part"><i class="fa fa-clock-o"></i> ' + esc(dueText(iss)) + '</span> ' +
                '<span class="bl-due-part">(' + esc(fmt(L.left_d, days)) + ')</span></span>';
        }
        return '<span class="bl-due">' + esc(dueText(iss)) + '</span>';
    }
    function pbar(pg) {
        if (pg === null || pg === undefined || pg === '') { return '—'; }
        // A number, not whatever arrived: it is written into a style and
        // into the cell, and only a number belongs in either.
        var n = Number(pg);
        if (!isFinite(n)) { return '—'; }
        return '<span class="bl-pbar" style="display:inline-block;width:70px;vertical-align:middle;"><i style="width:' + Math.max(0, Math.min(100, n)) + '%"></i></span>' +
            ' <small style="color:var(--bl-sub);">' + n + '%</small>';
    }
    // The progress in the issue list: the bar and the number on one line. An issue with
    // children shows only the progress of the whole (`ru`, its entry of rollupMap), the tip
    // saying so; 0% is the faint bar alone, and no progress at all an empty cell.
    function pgLine(pg, ru) {
        var whole = !!ru;
        if (!whole && (pg === null || pg === undefined || pg === '')) { return ''; }
        var n = Number(whole ? ru.pg : pg);
        if (!isFinite(n)) { return ''; }
        n = Math.max(0, Math.min(100, n));
        var tip = whole ? String(L.rollup || '') + ' ' + n + '%' + (L.rollup_tip ? ' - ' + fmt(L.rollup_tip, ru.n) : '') : n + '%';
        return '<span class="pp-pg' + (n === 0 ? ' zero' : '') + (whole ? ' whole' : '') + '" title="' + esc(tip) + '">' +
            '<span class="bl-pbar"><i style="width:' + n + '%"></i></span>' +
            (n === 0 ? '<span class="pp-sr">0%</span>' : '<small>' + n + '%</small>') + '</span>';
    }
    // The progress of what hangs under each issue (issues nest up to five
    // levels): the average of its descendant leaves, a leaf of a done status
    // counting 100 and one without a progress 0. Shown beside the issue's own
    // progress, never written back. id => {pg, n} for the issues with children.
    function rollupMap() {
        var has = Object.prototype.hasOwnProperty;
        var list = D.issues || [], byId = {}, kids = {}, out = {};
        list.forEach(function (i) { byId['i' + i.id] = i; });
        list.forEach(function (i) {
            var p = (i.parent === null || i.parent === undefined) ? '' : String(i.parent);
            if (p !== '' && p !== String(i.id) && has.call(byId, 'i' + p)) { (kids['i' + p] = kids['i' + p] || []).push(i); }
        });
        // the children in other projects (D.xkids, by the parent's id): leaves of their own; one
        // in a project the user may not open is left out
        var xk = D.xkids || {};
        Object.keys(xk).forEach(function (pid) {
            if (!has.call(byId, 'i' + pid)) { return; }
            (xk[pid] || []).forEach(function (x) {
                if (x.hidden) { return; }
                (kids['i' + pid] = kids['i' + pid] || []).push({ id: 'x' + x.id, xdone: !!x.done, pg: x.pg });
            });
        });
        var leafPg = function (i) {
            if (i.xdone) { return 100; }
            if (isDone(i.st)) { return 100; }
            var n = Number(i.pg);
            return isFinite(n) ? Math.max(0, Math.min(100, n)) : 0;
        };
        // sum and count of the leaves under each issue, walked once; a loop in old data stops
        var memo = {}, busy = {};
        var leaves = function (i) {
            var k = 'i' + i.id;
            if (has.call(memo, k)) { return memo[k]; }
            if (has.call(busy, k)) { return { s: 0, n: 0 }; }
            busy[k] = true;
            var r = { s: 0, n: 0 };
            if (!has.call(kids, k)) { r = { s: leafPg(i), n: 1 }; }
            else { kids[k].forEach(function (c) { var x = leaves(c); r.s += x.s; r.n += x.n; }); }
            delete busy[k];
            memo[k] = r;
            return r;
        };
        Object.keys(kids).forEach(function (k) {
            var r = leaves(byId[k]);
            if (r.n > 0) { out[k] = { pg: Math.round(r.s / r.n), n: r.n }; }
        });
        return out;
    }
    // The level of an issue: 1 without a parent. A loop of old data stops.
    function issueLevel(i) {
        var level = 1, seen = {}, at = i;
        while (at && at.parent && !seen['i' + at.id]) {
            seen['i' + at.id] = true;
            at = issueById(at.parent);
            if (!at) { break; }
            level++;
        }
        return level;
    }
    // Whether a child may be added under an issue (the server checks again).
    function childRoom(i) {
        var max = Number(D.issue_levels) || 5;
        return issueLevel(i) < max;
    }
    function rollupBadge(ru, id) {
        var r = ru && ru['i' + id];
        return (r ? '<div class="pp-rollup" title="' + esc(fmt(L.rollup_tip || '', r.n)) + '"><small style="color:var(--bl-sub);">' +
            esc(L.rollup || '') + ' ' + r.pg + '%</small></div>' : '') + xkidsBadge(id);
    }
    // The children of an issue that are in other projects: how many, their keys on the mark.
    function xkidsBadge(id) {
        var list = (D.xkids || {})[String(id)];
        if (!list || !list.length) { return ''; }
        var tip = list.map(function (x) { return x.hidden ? L.xrel_hidden : x.k + ' ' + x.s + ' (' + x.p + ')'; }).join('\n');
        return '<div class="pp-xkids" title="' + esc(tip) + '"><small style="color:var(--bl-sub);"><i class="fa fa-sitemap"></i> ' +
            esc(String(L.xkids_n || '').replace(':n', String(list.length))) + '</small></div>';
    }
    function starBtn(type, targetType, targetId, count, on, extraCls) {
        return '<span class="bl-star pp-star' + (on ? ' on' : '') + (extraCls ? ' ' + extraCls : '') +
            '" title="' + esc(on ? L.star_off_tip : L.star_on_tip) + '"' +
            ' data-star-type="' + esc(type) + '" data-target-type="' + esc(targetType) + '" data-target-id="' + esc(targetId) + '">' +
            '<i class="fa ' + (on ? 'fa-star' : 'fa-star-o') + '"></i><span class="ct">' + (count ? ' ' + esc(count) : '') + '</span></span>';
    }
