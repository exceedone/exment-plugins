    /* ------------------------------------------------ the filter bar ---- */
    // The issue list's bar, with fewer things at a glance (round 2 of the list):
    // - ＋条件: the keyword, 担当者, 種別 and 優先度 always stand in the row; the
    //   other filters wait in the ＋条件 menu, and stand in the row while they are
    //   in use, so nothing that narrows the list is ever out of sight. The number
    //   on ＋条件 is how many of those other filters are in use (each custom
    //   attribute with a value counts once): the ones standing in the row because
    //   of it, said once more on the button that holds them.
    // - the conditions line right above the table: the count, each condition in use
    //   with its ×, and すべて外す (the reset 条件をクリア was).
    // - the chips: a chip with nothing to show is left out (unless it is the one on),
    //   and 自分が作成 waits in ほか▾.
    // Only where things are shown changes: FILTER, the address, the saved conditions
    // and the default of the list hold every filter as before.
    var FBAR_MORE = [
        { k: 'ms', id: 'pp-f-ms' }, { k: 'cat', id: 'pp-f-cat' }, { k: 'rd', id: 'pp-f-rd' },
        { k: 'rl', id: 'pp-f-rl' }, { k: 'df', id: 'pp-f-df' }, { k: 'at', id: 'pp-f-at' }
    ];
    // Which of the other filters stand in the row (in use), which wait in the menu,
    // and the number on the button. offered: the filters this project has (key ->
    // true); atN: how many custom attributes have a value in the filter.
    function fbarPlan(filter, offered, atN) {
        var plan = { out: [], menu: [], n: 0 };
        FBAR_MORE.forEach(function (f) {
            if (!offered[f.k]) { return; }
            var used = f.k === 'at' ? atN > 0 : (filter[f.k] !== '' && filter[f.k] != null);
            (used ? plan.out : plan.menu).push(f.k);
            if (used) { plan.n += f.k === 'at' ? atN : 1; }
        });

        return plan;
    }
    function fbarOffered() {
        var out = {};
        FBAR_MORE.forEach(function (f) {
            if (f.k === 'at') { out.at = atDefs().length > 0; return; }
            var el = document.getElementById(f.id);
            out[f.k] = !!el && !el.hidden;
        });

        return out;
    }
    // the custom attributes of this project with a value in the filter
    function fbarAtCount() {
        var f = FILTER.at ? atFilterParse(FILTER.at) : {};
        return atDefs().filter(function (d) { return own(f, String(d.id)) !== undefined; }).length;
    }
    // While the menu is open nothing moves under the pointer (a filter set in it, a
    // text typed into it): it is laid out again when the menu closes.
    var FBAR = { open: false };
    // el before `before` in parent, moved only when it is not there already (a
    // focused select moved in the document loses its focus)
    function fbarPut(el, parent, before) {
        if (el.parentNode === parent && el.nextElementSibling === before) { return; }
        parent.insertBefore(el, before);
    }
    function fbarLayout() {
        var wrap = document.getElementById('pp-fm-wrap');
        var menu = document.getElementById('pp-fm-menu');
        var btn = document.getElementById('pp-fm-btn');
        var row = wrap ? /** @type {HTMLElement} */ (wrap.parentNode) : null;
        if (!wrap || !menu || !btn || !row) { return; }
        var plan = fbarPlan(FILTER, fbarOffered(), fbarAtCount());
        var n = document.getElementById('pp-fm-n');
        if (n) { n.textContent = plan.n ? ' (' + plan.n + ')' : ''; }
        btn.classList.toggle('on', plan.n > 0);
        if (FBAR.open) { return; }
        var el = function (k) {
            var f = FBAR_MORE.filter(function (x) { return x.k === k; })[0];
            return f ? document.getElementById(f.id) : null;
        };
        // in the row, in the order of FBAR_MORE, right before ＋条件; the custom
        // attributes on a line of their own under the row
        var before = /** @type {Element} */ (wrap);
        plan.out.slice().reverse().forEach(function (k) {
            var e = el(k);
            if (!e || k === 'at') { return; }
            fbarPut(e, row, before);
            before = e;
        });
        var at = el('at');
        if (at && plan.out.indexOf('at') >= 0 && row.parentNode) {
            if (!(at.parentNode === row.parentNode && at.previousElementSibling === row)) {
                row.parentNode.insertBefore(at, row.nextSibling);
            }
        }
        // the rest in the menu, in the same order
        var next = null;
        plan.menu.slice().reverse().forEach(function (k) {
            var e = el(k);
            if (!e) { return; }
            fbarPut(e, menu, next);
            next = e;
        });
        // a filter the project does not have goes back into the menu (hidden there)
        FBAR_MORE.forEach(function (f) {
            if (plan.out.indexOf(f.k) >= 0 || plan.menu.indexOf(f.k) >= 0) { return; }
            var e = document.getElementById(f.id);
            if (e && e.parentNode !== menu) { menu.appendChild(e); }
        });
        // nothing left to offer: no button
        wrap.hidden = !plan.menu.length;
    }
    function fbarMenu(open) {
        var menu = document.getElementById('pp-fm-menu');
        var btn = document.getElementById('pp-fm-btn');
        if (!menu || !btn) { return; }
        if (!open && menu.hidden) { return; }
        FBAR.open = !!open;
        menu.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            // one menu of the bar open at a time
            sfMenu(false);
            ocMenuClose();
            var first = /** @type {HTMLElement|null} */ (menu.querySelector('select:not([hidden]), input'));
            if (first) { try { first.focus({ preventScroll: true }); } catch (e) { first.focus(); } }
            return;
        }
        fbarLayout();
    }
    (function () {
        var btn = document.getElementById('pp-fm-btn');
        var menu = document.getElementById('pp-fm-menu');
        if (!btn || !menu) { return; }
        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            fbarMenu(menu.hidden);
        });
        menu.addEventListener('click', function (ev) { ev.stopPropagation(); });
        document.addEventListener('click', function onPpFm(ev) {
            if (!alive()) { document.removeEventListener('click', onPpFm); return; }
            if (menu.hidden) { return; }
            // the calendar of a date and the picker of several values belong to the menu
            var t = /** @type {Element|null} */ (ev.target);
            if (t && t.closest && t.closest('.pp-date-host, #pp-fpick')) { return; }
            fbarMenu(false);
        });
        document.addEventListener('keydown', function onPpFmKey(ev) {
            if (!alive()) { document.removeEventListener('keydown', onPpFmKey); return; }
            if (menu.hidden || !ppEscKey(ev) || document.getElementById('pp-fpick')) { return; }
            fbarMenu(false);
            btn.focus();
        });
    }());

    /* ---- the conditions line ---- */
    // The name a column of the list goes by.
    function sortName(by) {
        var oc = OCOLS.filter(function (c) { return c.k === by; })[0];
        if (oc) { return String(L[oc.l] || by); }
        var m = /^at(\d+)$/.exec(String(by));
        if (m) { var d = atDef(m[1]); return d ? String(d.l) : String(by); }
        if (by === 'al') { return String(L.col_alias || by); }
        return String(L['col_' + by] || by);
    }
    // A custom attribute's filter as it reads: a range, or the value
    function atCondText(d, v) {
        if (Array.isArray(v)) { return String(v[0] || '') + '〜' + String(v[1] || ''); }
        return atText(d, v, atUserName) || String(v);
    }
    // Every condition in use, one each: { k: the filter, l: what it reads, sub: the
    // custom attribute's id }. In the order of the bar: the status, the chip, the
    // keyword, the filters, the sort.
    function condTokens() {
        var out = [];
        var push = function (k, label, sub) { out.push({ k: k, l: String(label), sub: sub == null ? '' : String(sub) }); };
        var names = function (v, nameOf) { return String(v).split(',').filter(Boolean).map(nameOf).join('、'); };
        // a person the list does not know (a value typed in the address): the value as it is, not "?"
        var personName = function (u) { var p = own(D.users, u); return p && p.n ? String(p.n) : String(u); };
        var meta = function (map) {
            return function (k) { var o = own(map, k); return o && typeof o === 'object' ? String(o.l) : (o != null ? String(o) : String(k)); };
        };
        if (FILTER.st) {
            push('st', FILTER.st === ST_NOT_DONE ? L.f_not_done : ((own(ST, FILTER.st) || {}).l || FILTER.st));
        }
        if (FILTER.q) {
            var chip = QCHIPS.filter(function (c) { return c.k === FILTER.q; })[0];
            push('q', chip ? L[chip.l] : FILTER.q);
        }
        if (FILTER.kw) { push('kw', L.cond_kw + ': ' + FILTER.kw); }
        if (FILTER.as) {
            push('as', L.f_as + ': ' + names(FILTER.as, function (u) {
                return (D.me && String(u) === String(D.me)) ? L.cond_me : personName(u);
            }));
        }
        if (FILTER.ty) { push('ty', L.f_ty + ': ' + names(FILTER.ty, meta(D.types))); }
        if (FILTER.pr) { push('pr', L.f_pr + ': ' + names(FILTER.pr, meta(D.priorities))); }
        if (FILTER.ms) { push('ms', L.f_ms + ': ' + names(FILTER.ms, meta(D.milestones))); }
        if (FILTER.cat) { push('cat', L.f_cat + ': ' + names(FILTER.cat, meta(D.categories))); }
        if (FILTER.rd) { push('rd', L.f_rd + ': ' + (FILTER.rd === 'unread' ? L.f_rd_unread : L.f_rd_read)); }
        if (FILTER.rl) {
            var rv = String(FILTER.rl), at = rv.indexOf(':');
            var role = at > 0 ? OCOLS.filter(function (c) { return c.k === rv.slice(0, at); })[0] : null;
            push('rl', role ? L[role.l] + ': ' + personName(rv.slice(at + 1)) : L.f_rl + ': ' + rv);
        }
        if (FILTER.df) { push('df', L.lbl_difficulty + ': ' + (L['df_' + FILTER.df] || FILTER.df)); }
        if (FILTER.at) {
            var f = atFilterParse(FILTER.at);
            atDefs().forEach(function (d) {
                var v = own(f, String(d.id));
                if (v !== undefined) { push('at', d.l + ': ' + atCondText(d, v), d.id); }
            });
        }
        if (sortActive()) { push('so', L.cond_sort + ': ' + sortName(SORT.by) + (SORT.dir === 'desc' ? ' ↓' : ' ↑')); }

        return out;
    }
    // One condition taken off (the caller draws the list again).
    function condDrop(tok) {
        if (!tok) { return; }
        if (tok.k === 'so') { SORT.by = SORT_DEF.by; SORT.dir = SORT_DEF.dir; return; }
        if (tok.k === 'at') {
            var f = atFilterParse(FILTER.at);
            delete f[String(tok.sub)];
            FILTER.at = atFilterString(f);
            return;
        }
        if (FILTER_FIELDS.indexOf(tok.k) >= 0) { FILTER[tok.k] = ''; }
    }
    var COND_TOKENS = [];
    function renderCond(matched) {
        var box = document.getElementById('pp-cond');
        if (!box) { return; }
        COND_TOKENS = condTokens();
        var all = (D.issues || []).length + arCount();
        var html = '<span class="pp-cond-n">' + esc(String(L.cond_cnt).replace(':n', String(matched)).replace(':all', String(all))) + '</span>';
        html += COND_TOKENS.map(function (t, n) {
            var rm = String(L.cond_rm).replace(':name', t.l);
            return '<span class="pp-ctok">' + esc(t.l) + '<button type="button" class="x" data-ctok="' + n + '" title="' + esc(rm) +
                '" aria-label="' + esc(rm) + '">&times;</button></span>';
        }).join('');
        if (anyFilter()) { html += '<button type="button" class="pp-cond-clear">' + esc(L.cond_clear) + '</button>'; }
        box.innerHTML = html;
    }
    (function () {
        var box = document.getElementById('pp-cond');
        if (!box) { return; }
        box.addEventListener('click', function (ev) {
            var t = /** @type {Element} */ (ev.target);
            if (t.closest('.pp-cond-clear')) { filtersReset(); return; }
            var x = t.closest('[data-ctok]');
            if (!x) { return; }
            var n = parseInt(x.getAttribute('data-ctok'), 10);
            condDrop(COND_TOKENS[n]);
            afterFilterChange();
            // the focus on the next condition's ×, or on the keyword when none is left
            var xs = box.querySelectorAll('[data-ctok]');
            var to = /** @type {HTMLElement|null} */ (xs[Math.min(n, xs.length - 1)] || document.getElementById('pp-f-kw'));
            if (to) { try { to.focus({ preventScroll: true }); } catch (e) { to.focus(); } }
        });
    }());

    /* ---- the chips ---- */
    // in ほか▾ unless it is the one on
    var QCHIP_MORE = ['created'];
    // Which chips stand in the row and which wait in ほか▾: a chip with nothing to
    // show is left out, the one on always stands. counts: key -> issues.
    function chipPlan(counts, active) {
        var plan = { row: [], more: [] };
        QCHIPS.forEach(function (c) {
            var on = active === c.k;
            if (!on && !counts[c.k]) { return; }
            if (!on && QCHIP_MORE.indexOf(c.k) >= 0) { plan.more.push(c.k); return; }
            plan.row.push(c.k);
        });

        return plan;
    }
    var QCHIP_COUNTS = {};
    function qchipMoreItems() {
        var plan = chipPlan(QCHIP_COUNTS, FILTER.q);
        return plan.more.map(function (k) {
            var c = QCHIPS.filter(function (x) { return x.k === k; })[0];
            return { l: L[c.l] + ' ' + (QCHIP_COUNTS[k] || 0), i: c.i, f: function () { FILTER.q = k; afterFilterChange(); } };
        });
    }
