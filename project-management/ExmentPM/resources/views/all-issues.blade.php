{{-- The issue list across all projects: PortalAllIssuesTrait@allIssues --}}
@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $a = function ($key, $args = []) {
        return PortalDefinition::trans('all.' . $key, $args);
    };
    $texts = [];
    foreach (['projects', 'assignees', 'me', 'status', 'open', 'priority', 'type', 'due', 'due_any', 'due_overdue', 'due_today', 'due_week', 'due_none',
              'words', 'sort_due', 'sort_pr', 'sort_up', 'sort_key', 'count', 'none', 'loading', 'fail', 'prev', 'next', 'clear', 'save', 'save_ask',
              'saved', 'del', 'all', 'pick', 'fav_only', 'dl', 'dl_xlsx_all', 'dl_xlsx_screen', 'dl_csv_all', 'dl_csv_screen', 'col_key', 'col_subject', 'col_project', 'col_type', 'col_status', 'col_priority', 'col_as', 'col_due', 'col_up', 'archived', 'sep', 'parent', 'by_parent', 'by_parent_help', 'no_parent'] as $k) {
        $texts[$k] = strval($a($k));
    }
    // the conditions line above the list and the parent of a row, in the words of a project's list
    foreach (['cond_label', 'cond_rm', 'cond_clear', 'cond_kw', 'parent_pfx'] as $k) {
        $texts[$k] = strval(PortalDefinition::trans($k));
    }
@endphp
<style>
.pp-all{--a-line:#dfe5ea;--a-text:#33434f;--a-mute:#8a97a3;--a-accent:#4cae93;--a-red:#e5544b;--a-box:#fff;--a-soft:#f6f8fa;color:var(--a-text);}
.pp-all .pp-a-wrap{padding:12px 16px;}
.pp-all .pp-a-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-start;background:var(--a-box);border:1px solid var(--a-line);border-radius:7px;padding:10px 12px;}
.pp-all .pp-a-f{position:relative;}
.pp-all .pp-a-f>button{border:1px solid var(--a-line);background:var(--a-box);border-radius:5px;padding:5px 10px;font-size:12.5px;cursor:pointer;min-height:32px;}
.pp-all .pp-a-f>button.on{border-color:var(--a-accent);background:color-mix(in srgb, var(--a-accent) 10%, var(--a-box));font-weight:700;}
.pp-all .pp-a-pop{position:absolute;z-index:70;top:100%;left:0;margin-top:4px;background:var(--a-box);border:1px solid var(--a-line);border-radius:6px;
  box-shadow:0 6px 18px rgba(0,0,0,.12);padding:6px;min-width:220px;max-height:340px;overflow:auto;}
.pp-all .pp-a-pop input[type=search]{width:100%;margin-bottom:6px;padding:4px 6px;border:1px solid var(--a-line);border-radius:4px;}
.pp-all .pp-a-pop label{display:flex;align-items:center;gap:6px;padding:4px 6px;font-weight:400;font-size:12.5px;margin:0;cursor:pointer;border-radius:4px;}
.pp-all .pp-a-pop label:hover{background:var(--a-soft);}
.pp-all .pp-a-bar input.q{border:1px solid var(--a-line);border-radius:5px;padding:5px 8px;font-size:12.5px;min-height:32px;min-width:160px;}
.pp-all .pp-a-bar select{border:1px solid var(--a-line);border-radius:5px;padding:4px 6px;font-size:12.5px;min-height:32px;background:var(--a-box);}
.pp-all .pp-a-sv{display:flex;flex-wrap:wrap;gap:6px;margin:8px 0 0;font-size:12px;}
.pp-all .pp-a-sv a{color:var(--a-accent);font-weight:700;}
.pp-all .pp-a-sv .x{color:var(--a-mute);margin-left:2px;}
.pp-all .pp-a-head{display:flex;align-items:center;gap:10px;margin:12px 0 6px;font-size:12.5px;color:var(--a-mute);}
.pp-all .pp-a-head .pg{margin-left:auto;display:flex;gap:6px;align-items:center;}
.pp-all .pp-a-dl a{margin-left:10px;color:var(--a-accent);font-weight:700;white-space:nowrap;}
.pp-all .pp-a-head .pg button{border:1px solid var(--a-line);background:var(--a-box);border-radius:4px;padding:3px 9px;cursor:pointer;}
.pp-all .pp-a-head .pg button[disabled]{opacity:.4;cursor:default;}
.pp-all table{width:100%;border-collapse:collapse;background:var(--a-box);border:1px solid var(--a-line);border-radius:7px;overflow:hidden;font-size:12.5px;}
.pp-all th{background:var(--a-soft);text-align:left;font-weight:700;padding:7px 8px;border-bottom:1px solid var(--a-line);white-space:nowrap;}
.pp-all th[data-sort]{cursor:pointer;}
.pp-all th[data-sort]:hover{text-decoration:underline;}
.pp-all td{padding:6px 8px;border-bottom:1px solid var(--a-line);vertical-align:top;}
.pp-all tr:hover td{background:#f2f8f5;}
.pp-all td.key a{font-family:Menlo,Consolas,monospace;font-weight:700;color:#3c8dbc;white-space:nowrap;}
.pp-all td.sub a{color:var(--a-text);}
/* the parent issue, small beside (a phone: under) the subject; with 「親ごと」 a line of its own over its rows */
.pp-all .pp-sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
.pp-all td.sub .pa{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px;color:var(--a-mute);}
.pp-all td.sub a.pa{color:var(--a-mute);}
.pp-all td.sub a.pa:hover{color:var(--a-text);}
.pp-all td.sub .pa .k,.pp-all tr.pa-h th .k{font-family:Menlo,Consolas,monospace;font-weight:700;margin-right:4px;}
.pp-all tr.pa-h th{background:color-mix(in srgb, var(--a-soft) 60%, var(--a-box));font-size:12px;white-space:normal;padding:5px 8px;}
.pp-all tr.pa-h th a{color:inherit;}
.pp-all tr.pa-h th .k{color:#3c8dbc;}
.pp-all tr.pa-h th .n{font-weight:400;color:var(--a-mute);margin-left:6px;}
.pp-all tr.pa-h th .fa{color:var(--a-mute);margin-right:4px;}
.pp-all tr.pa-h:hover th{background:color-mix(in srgb, var(--a-soft) 60%, var(--a-box));}
.pp-all .pp-a-bypa{border:1px solid var(--a-line);background:var(--a-box);border-radius:4px;padding:3px 9px;cursor:pointer;font-size:12.5px;color:var(--a-text);}
.pp-all .pp-a-bypa.on{border-color:var(--a-accent);font-weight:700;background:color-mix(in srgb, var(--a-accent) 10%, var(--a-box));}
.pp-all .chip{display:inline-block;border-radius:9px;padding:1px 8px;color:#fff;font-size:11.5px;white-space:nowrap;}
/* the type: a light tint of its colour behind dark text (as in a project's list) */
.pp-all .chip.lt{border-radius:3px;font-weight:700;background:color-mix(in srgb, var(--chip-c) 15%, var(--a-box)) !important;
  color:color-mix(in srgb, var(--chip-c) 62%, var(--a-text));box-shadow:inset 0 0 0 1px color-mix(in srgb, var(--chip-c) 30%, transparent);}
.pp-all .late{color:var(--a-red);font-weight:700;}
/* the list easier to read: three text sizes (14 the subject, 13 the cells, 11.5 the small ones), rows of 9px,
   a late issue in red text with a red line at the left edge of its row */
.pp-all table{font-size:13px;}
.pp-all th{font-size:11.5px;}
.pp-all td{padding:9px 8px;}
.pp-all td.sub{font-size:14px;}
.pp-all td.sub .pa,.pp-all td.c-up{font-size:11.5px;}
.pp-all tr.is-late > td:first-child{box-shadow:inset 3px 0 0 var(--a-red);}
.pp-all .mute{color:var(--a-mute);}
/* the conditions in use, right above the list: each with its ×, then すべて外す (as in a project's list) */
.pp-all .pp-a-cond{display:flex;flex-wrap:wrap;align-items:center;row-gap:4px;margin:0 0 6px;font-size:12.5px;color:var(--a-mute);}
.pp-all .pp-a-cond:empty{display:none;}
.pp-all .pp-a-cond > * + *{margin-left:8px;padding-left:8px;border-left:1px solid var(--a-line);}
.pp-all .pp-a-cond .tok{display:inline-flex;align-items:center;gap:2px;color:var(--a-text);}
.pp-all .pp-a-cond .x{border:0;background:none;padding:0 4px;margin:0;color:var(--a-mute);font-size:15px;line-height:1;cursor:pointer;border-radius:3px;}
.pp-all .pp-a-cond .x:hover,.pp-all .pp-a-cond .x:focus-visible{color:var(--a-red);background:var(--a-soft);}
.pp-all .pp-a-cond .clr{border:0;background:none;padding:0 0 0 8px;color:var(--a-accent);font-weight:700;font-size:12.5px;cursor:pointer;}
.pp-all .pp-a-cond .clr:hover{text-decoration:underline;}
@media (max-width: 767px){
  .pp-all .pp-a-cond .x{min-width:44px;min-height:44px;}
  .pp-all .pp-a-cond .clr{min-height:44px;}
}
/* less space wasted (as in a project's list), a desktop only - a phone keeps its 44px taps:
   the filters 28px, the header 26px, rows of 4px around a 20px line, the subject 13px on one
   line cut with … (the whole on hover) and its parent right of it, lighter; the type without
   a border; only the sorted column's header in colour; 種別 56, 状態 80, 優先度 56 */
@media (min-width: 768px){
  .pp-all .pp-a-f>button,.pp-all .pp-a-bar input.q,.pp-all .pp-a-bar select{min-height:28px;height:28px;padding-top:0;padding-bottom:0;box-sizing:border-box;}
  .pp-all .pp-a-bar label{min-height:28px !important;}
  .pp-all th{padding-top:4px;padding-bottom:4px;line-height:18px;}
  .pp-all td{padding-top:4px;padding-bottom:4px;line-height:20px;vertical-align:middle;}
  .pp-all th[data-sort]:hover{text-decoration:underline;}
  .pp-all th.sorted{color:var(--exm-ui-accent-strong,#3c8dbc);}
  .pp-all th.c-ty{width:56px;}
  .pp-all th.c-st{width:80px;}
  .pp-all th.c-pr{width:56px;}
  .pp-all .chip{line-height:18px;padding:0 7px;}
  .pp-all .chip.lt{box-shadow:none;font-weight:600;padding:0 5px;}
  .pp-all td.sub{width:100%;max-width:0;min-width:200px;font-size:13px;}
  .pp-all td.sub .sl{display:flex;align-items:center;gap:8px;min-width:0;}
  .pp-all td.sub .sl > a.s{flex:0 1 auto;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
  .pp-all td.sub .sl > .pa{display:block;flex:0 1000 auto;min-width:0;}
}
/* Phone polish 2: 条件をクリア and 条件を保存 are 44px; the downloads never run past the right edge
   (a long name wraps); the whole row opens its issue (the key and the subject were the only links). */
@media (max-width: 767px){
  .pp-all #pp-a-clear,.pp-all #pp-a-save{min-height:44px;padding:0 10px;}
  .pp-all .pp-a-head .pp-a-dl{min-width:0;max-width:100%;}
  .pp-all .pp-a-head .pp-a-dl a{white-space:normal;overflow-wrap:anywhere;}
  .pp-all #pp-a-list tbody tr{position:relative;}
  .pp-all #pp-a-list td.sub a::after{content:"";position:absolute;inset:0;}
  .pp-all #pp-a-list td.sub a.pa{position:relative;z-index:1;padding:4px 0;}
  .pp-all #pp-a-list td.sub a.pa::after{content:none;}
  .pp-all .pp-a-bypa{min-height:44px;}
  /* iOS zooms into a field under 16px: the keyword, the selects and the pickers' search */
  .pp-all .pp-a-bar input.q,.pp-all .pp-a-bar select,.pp-all .pp-a-pop input[type=search]{font-size:16px;}
}
@media (max-width: 767px){
  .pp-all .pp-a-wrap{padding:8px;}
  .pp-all table thead{display:none;}
  .pp-all table,.pp-all tbody,.pp-all tr,.pp-all td{display:block;width:100%;}
  .pp-all tr{border-bottom:1px solid var(--a-line);padding:6px 0;}
  .pp-all td{border:0;padding:2px 8px;}
  .pp-all tr.pa-h{padding:0;}
  .pp-all tr.pa-h th{display:block;padding:8px;}
  .pp-all td.c-pj,.pp-all td.c-up{font-size:11.5px;color:var(--a-mute);}
  /* the downloads on a line of their own (they ran off the screen),
     taps of 44px for the filters, the pages and the favourites box */
  .pp-all .pp-a-head{flex-wrap:wrap;row-gap:4px;}
  .pp-all .pp-a-dl{order:3;flex:1 1 100%;display:flex;flex-wrap:wrap;gap:4px 14px;}
  .pp-all .pp-a-dl a{margin-left:0;display:inline-flex;align-items:center;min-height:36px;}
  .pp-all .pp-a-f>button,.pp-all .pp-a-bar input.q,.pp-all .pp-a-bar select{min-height:44px;}
  .pp-all .pp-a-bar input.q{min-width:0;flex:1 1 140px;}
  .pp-all .pp-a-head .pg button{min-width:44px;min-height:44px;}
  .pp-all #pp-a-fav{width:20px;height:20px;}
  .pp-all .pp-a-pop label{min-height:40px;}
  /* the parent under the subject, so the subject keeps its place at the top */
  .pp-all td.sub .sl{display:flex;flex-direction:column;}
}
</style>

<div class="pp-all">
    @include(PortalDefinition::view('_topbar'))
    <div class="pp-a-wrap">
        <h3 style="margin:4px 0 10px;font-size:18px;"><i class="fa fa-list-ul"></i> {{ $a('title') }}
            <a href="{{ PortalDefinition::url('issues', 'assignees') }}" style="margin-left:14px;font-size:12.5px;font-weight:400;"><i class="fa fa-users"></i> {{ PortalDefinition::trans('asg.link') }}</a></h3>
        <div class="pp-a-bar" id="pp-a-bar"></div>
        <div class="pp-a-sv" id="pp-a-sv"></div>
        <div class="pp-a-head"><span id="pp-a-count"></span>
            {{-- 「親ごと」: the rows of each parent issue together (kept per person in this browser) --}}
            <button type="button" class="pp-a-bypa" id="pp-a-bypa" aria-pressed="false" title="{{ $texts['by_parent_help'] }}"><i class="fa fa-sitemap"></i> {{ $texts['by_parent'] }}</button>
            {{-- the same list as a file --}}
            <span class="pp-a-dl" id="pp-a-dl"></span>
            <span class="pg" id="pp-a-pg"></span></div>
        {{-- the conditions in use, each with its ×, and すべて外す --}}
        <div class="pp-a-cond" id="pp-a-cond" role="group" aria-label="{{ $texts['cond_label'] }}"></div>
        <div id="pp-a-list"></div>
    </div>
</div>

<script type="application/json" id="pp-a-boot">{!! json_encode(['boot' => $boot, 'L' => $texts], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
<script>
(function () {
    'use strict';
    var B = JSON.parse(document.getElementById('pp-a-boot').textContent);
    var D = B.boot, L = B.L;
    var KEY = 'pmportal.all.u' + String(D.me || 0);
    // 「親ごと」: kept in this browser per person, for each list (pp_bypar.u<id>: asg, today, dash, all)
    var PA_KEY = 'pp_bypar.u' + String(D.me || 0);
    function paPrefs() { try { var v = JSON.parse(localStorage.getItem(PA_KEY) || '{}'); return v && typeof v === 'object' && !Array.isArray(v) ? v : {}; } catch (e) { return {}; } }
    function paSave(on) { var v = paPrefs(); if (on) { v.all = 1; } else { delete v.all; } try { localStorage.setItem(PA_KEY, JSON.stringify(v)); } catch (e) { /* full or blocked */ } }
    var byPa = !!paPrefs().all;
    var lastRes = null;
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function tx(k, n) { return String(L[k] || k).replace(':n', n); }

    // the filters: lists of values, each list one filter; also in the address, so a view can be bookmarked
    var F = { pj: [], as: [], st: [], pr: [], ty: [], due: '', q: '', fav: '', sort: 'due', dir: 'asc', page: 1 };
    var FILTERS = [
        { k: 'pj', l: L.projects, items: function () { return D.projects.map(function (p) { return { v: p.id, l: (p.k ? p.k + ' ' : '') + p.n + (p.ar ? L.archived : '') }; }); }, search: true },
        { k: 'as', l: L.assignees, items: function () { return [{ v: 'me', l: L.me }].concat(D.users.map(function (u) { return { v: String(u.id), l: u.n }; })); }, search: true },
        { k: 'st', l: L.status, items: function () { return [{ v: '_open', l: L.open }].concat(D.status.map(function (s) { return { v: s.v || s.l, l: s.l }; })); } },
        // v: the name the address keeps (as before a translation was given), l: the one shown
        { k: 'pr', l: L.priority, items: function () { return D.priority.map(function (s) { return { v: s.v || s.l, l: s.l }; }); } },
        { k: 'ty', l: L.type, items: function () { return D.type.map(function (s) { return { v: s.v || s.l, l: s.l }; }); } }
    ];
    function fromUrl() {
        var p = new URLSearchParams(location.search);
        var any = false;
        ['pj', 'as', 'st', 'pr', 'ty'].forEach(function (k) { if (p.has(k)) { F[k] = p.get(k).split(',').filter(Boolean); any = true; } });
        ['due', 'q', 'fav', 'sort', 'dir'].forEach(function (k) { if (p.has(k)) { F[k] = p.get(k); any = true; } });
        if (p.has('page')) { F.page = Math.max(1, parseInt(p.get('page'), 10) || 1); }
        if (!any) { F.as = ['me']; F.st = ['_open']; }
    }
    function query(withPage) {
        var p = new URLSearchParams();
        ['pj', 'as', 'st', 'pr', 'ty'].forEach(function (k) { if (F[k].length) { p.set(k, F[k].join(',')); } });
        ['due', 'q', 'fav'].forEach(function (k) { if (F[k]) { p.set(k, F[k]); } });
        if (F.sort !== 'due') { p.set('sort', F.sort); }
        if (F.dir !== 'asc') { p.set('dir', F.dir); }
        if (withPage && F.page > 1) { p.set('page', String(F.page)); }
        return p.toString();
    }

    var bar = document.getElementById('pp-a-bar');
    function labelOf(f) {
        var n = F[f.k].length;
        return esc(f.l) + (n ? ' (' + n + ')' : '');
    }
    function drawBar() {
        bar.innerHTML = FILTERS.map(function (f) {
            return '<div class="pp-a-f" data-f="' + f.k + '"><button type="button" class="' + (F[f.k].length ? 'on' : '') + '" aria-haspopup="true">' + labelOf(f) + ' <i class="fa fa-caret-down"></i></button></div>';
        }).join('') +
            '<select id="pp-a-due" aria-label="' + esc(L.due) + '">' + [['', L.due_any], ['overdue', L.due_overdue], ['today', L.due_today], ['week', L.due_week], ['none', L.due_none]].map(function (o) {
                return '<option value="' + o[0] + '"' + (F.due === o[0] ? ' selected' : '') + '>' + esc(L.due + ': ' + o[1]) + '</option>';
            }).join('') + '</select>' +
            '<label style="display:flex;align-items:center;gap:5px;font-weight:400;font-size:12.5px;margin:0;min-height:32px;"><input type="checkbox" id="pp-a-fav"' + (F.fav === '1' ? ' checked' : '') + '> <i class="fa fa-bookmark"></i> ' + esc(L.fav_only) + '</label>' +
            '<input type="search" class="q" id="pp-a-q" placeholder="' + esc(L.words) + '" value="' + esc(F.q) + '">' +
            '<select id="pp-a-sort">' + [['due', L.sort_due], ['pr', L.sort_pr], ['up', L.sort_up], ['key', L.sort_key]].map(function (o) {
                return '<option value="' + o[0] + '"' + (F.sort === o[0] ? ' selected' : '') + '>' + esc(o[1]) + '</option>';
            }).join('') + '</select>' +
            '<select id="pp-a-dir"><option value="asc"' + (F.dir === 'asc' ? ' selected' : '') + '>↑</option><option value="desc"' + (F.dir === 'desc' ? ' selected' : '') + '>↓</option></select>' +
            '<button type="button" id="pp-a-clear" style="border:0;background:none;color:var(--a-mute);text-decoration:underline;cursor:pointer;">' + esc(L.clear) + '</button>' +
            '<button type="button" id="pp-a-save" style="border:0;background:none;color:var(--a-accent);font-weight:700;cursor:pointer;"><i class="fa fa-bookmark-o"></i> ' + esc(L.save) + '</button>';
    }
    function clearAll() {
        F = { pj: [], as: [], st: [], pr: [], ty: [], due: '', q: '', fav: '', sort: 'due', dir: 'asc', page: 1 };
        drawBar(); load();
    }
    var DUES = { overdue: 'due_overdue', today: 'due_today', week: 'due_week', none: 'due_none' };
    // Every condition in use, one each: { k: the filter, l: what it reads }
    function condTokens() {
        var out = [];
        FILTERS.forEach(function (f) {
            if (!F[f.k].length) { return; }
            var names = {};
            f.items().forEach(function (it) { names[String(it.v)] = it.l; });
            out.push({ k: f.k, l: f.l + ': ' + F[f.k].map(function (v) { return Object.prototype.hasOwnProperty.call(names, v) ? names[v] : v; }).join('、') });
        });
        if (F.due && DUES[F.due]) { out.push({ k: 'due', l: L.due + ': ' + L[DUES[F.due]] }); }
        if (F.fav) { out.push({ k: 'fav', l: L.fav_only }); }
        if (F.q) { out.push({ k: 'q', l: L.cond_kw + ': ' + F.q }); }
        return out;
    }
    var condList = [];
    function drawCond() {
        condList = condTokens();
        document.getElementById('pp-a-cond').innerHTML = condList.length ? condList.map(function (t, n) {
            var rm = String(L.cond_rm).replace(':name', t.l);
            return '<span class="tok">' + esc(t.l) + '<button type="button" class="x" data-ctok="' + n + '" title="' + esc(rm) + '" aria-label="' + esc(rm) + '">&times;</button></span>';
        }).join('') + '<button type="button" class="clr">' + esc(L.cond_clear) + '</button>' : '';
    }
    document.getElementById('pp-a-cond').addEventListener('click', function (ev) {
        if (ev.target.closest('.clr')) { clearAll(); return; }
        var x = ev.target.closest('[data-ctok]');
        var t = x ? condList[Number(x.getAttribute('data-ctok'))] : null;
        if (!t) { return; }
        F[t.k] = Array.isArray(F[t.k]) ? [] : '';
        F.page = 1;
        drawBar(); load();
    });
    var openPop = null;
    function closePop() { if (openPop) { openPop.remove(); openPop = null; } }
    function pop(box, f) {
        closePop();
        var items = f.items();
        var el = document.createElement('div');
        el.className = 'pp-a-pop';
        el.setAttribute('role', 'dialog');
        el.innerHTML = (f.search || items.length > 12 ? '<input type="search" placeholder="' + esc(L.pick) + '">' : '') +
            '<label><input type="checkbox" data-all="1"' + (F[f.k].length ? '' : ' checked') + '> ' + esc(L.all) + '</label>' +
            items.map(function (it) {
                return '<label data-l="' + esc(String(it.l).toLowerCase()) + '"><input type="checkbox" value="' + esc(it.v) + '"' + (F[f.k].indexOf(String(it.v)) >= 0 ? ' checked' : '') + '> ' + esc(it.l) + '</label>';
            }).join('');
        box.appendChild(el);
        openPop = el;
        var s = el.querySelector('input[type=search]');
        if (s) {
            s.focus();
            s.addEventListener('input', function () {
                var w = s.value.trim().toLowerCase();
                el.querySelectorAll('label[data-l]').forEach(function (lb) { lb.hidden = w !== '' && lb.getAttribute('data-l').indexOf(w) < 0; });
            });
        }
        el.addEventListener('change', function (ev) {
            var cb = ev.target;
            if (cb.getAttribute('data-all')) {
                F[f.k] = [];
                el.querySelectorAll('input[type=checkbox]:not([data-all])').forEach(function (x) { x.checked = false; });
                cb.checked = true;
            } else {
                F[f.k] = Array.prototype.map.call(el.querySelectorAll('input[type=checkbox]:not([data-all]):checked'), function (x) { return x.value; });
                el.querySelector('[data-all]').checked = !F[f.k].length;
            }
            box.querySelector('button').className = F[f.k].length ? 'on' : '';
            box.querySelector('button').innerHTML = labelOf(f) + ' <i class="fa fa-caret-down"></i>';
            F.page = 1;
            load();
        });
    }
    bar.addEventListener('click', function (ev) {
        var btn = ev.target.closest('.pp-a-f > button');
        if (btn) {
            var box = btn.parentNode;
            if (openPop && openPop.parentNode === box) { closePop(); return; }
            pop(box, FILTERS.filter(function (f) { return f.k === box.getAttribute('data-f'); })[0]);
            return;
        }
        if (ev.target.closest('#pp-a-clear')) { clearAll(); return; }
        if (ev.target.closest('#pp-a-save')) { saveView(); }
    });
    document.addEventListener('mousedown', function (ev) { if (openPop && !ev.target.closest('.pp-a-f')) { closePop(); } });
    document.addEventListener('keydown', function (ev) { if ((ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229)) { closePop(); } });
    bar.addEventListener('change', function (ev) {
        if (ev.target.id === 'pp-a-due') { F.due = ev.target.value; }
        else if (ev.target.id === 'pp-a-fav') { F.fav = ev.target.checked ? '1' : ''; }
        else if (ev.target.id === 'pp-a-sort') { F.sort = ev.target.value; }
        else if (ev.target.id === 'pp-a-dir') { F.dir = ev.target.value; }
        else { return; }
        F.page = 1; load();
    });
    var qTimer = null;
    bar.addEventListener('input', function (ev) {
        if (ev.target.id !== 'pp-a-q') { return; }
        clearTimeout(qTimer);
        qTimer = setTimeout(function () { F.q = ev.target.value.trim(); F.page = 1; load(); }, 350);
    });

    // saved views: in this browser
    function saved() { try { var v = JSON.parse(localStorage.getItem(KEY) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; } }
    function drawSaved() {
        var list = saved();
        document.getElementById('pp-a-sv').innerHTML = list.map(function (v, n) {
            return '<span><a href="?' + esc(v.q) + '">' + esc(v.n) + '</a><a href="javascript:void(0);" class="x" data-del="' + n + '" title="' + esc(L.del) + '">×</a></span>';
        }).join(L.sep);
    }
    function saveView() {
        var name = window.prompt(L.save_ask);
        if (!name) { return; }
        var list = saved().filter(function (v) { return v.n !== name; });
        list.push({ n: name.slice(0, 40), q: query(false) });
        try { localStorage.setItem(KEY, JSON.stringify(list.slice(-20))); } catch (e) { /* ignore */ }
        drawSaved();
    }
    document.getElementById('pp-a-sv').addEventListener('click', function (ev) {
        var d = ev.target.closest('[data-del]');
        if (!d) { return; }
        var list = saved();
        list.splice(Number(d.getAttribute('data-del')), 1);
        try { localStorage.setItem(KEY, JSON.stringify(list)); } catch (e) { /* ignore */ }
        drawSaved();
    });

    // the rows
    var box = document.getElementById('pp-a-list');
    var seq = 0;
    function chip(m, light) {
        if (!m) { return ''; }
        // light: the colour as a tint (the type); else a solid badge (the status, the priority)
        return light ? '<span class="chip lt" style="--chip-c:' + esc(m.c || '#999') + '">' + esc(m.l) + '</span>'
            : '<span class="chip" style="background:' + esc(m.c || '#999') + '">' + esc(m.l) + '</span>';
    }
    function load() {
        var my = ++seq;
        drawCond();
        var qs = query(true);
        history.replaceState(null, '', location.pathname + (qs ? '?' + qs : ''));
        document.getElementById('pp-a-count').textContent = L.loading;
        fetch(D.data_url + '?' + query(true), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } })
            .then(function (r) { if (!r.ok) { throw new Error(); } return r.json(); })
            .then(function (res) { if (my === seq) { draw(res); } })
            .catch(function () { if (my === seq) { document.getElementById('pp-a-count').textContent = L.fail; } });
    }
    function th(key, label, cls) {
        var on = !!key && F.sort === key;
        var c = (cls ? cls : '') + (on ? ' sorted' : '');
        return '<th' + (key ? ' data-sort="' + key + '"' : '') + (c.trim() ? ' class="' + c.trim() + '"' : '') + '>' + esc(label) + (on ? (F.dir === 'asc' ? ' ▲' : ' ▼') : '') + '</th>';
    }
    // A date (2026-12-11) or a date and time (2026/12/11 09:30) without the year in this year
    // (12/11, 12/11 09:30), with it otherwise (2027/01/05) - as in a project's list.
    function dateShort(s, today) {
        var m = /^(\d{4})[-/](\d{1,2})[-/](\d{1,2})(.*)$/.exec(String(s || '').trim());
        if (!m) { return String(s || ''); }
        var md = ('0' + m[2]).slice(-2) + '/' + ('0' + m[3]).slice(-2) + m[4];
        return String(today || '').slice(0, 4) === m[1] ? md : m[1] + '/' + md;
    }
    function drawDl() {
        var q = query(false);
        document.getElementById('pp-a-dl').innerHTML = '<i class="fa fa-download"></i>' + [['xlsx', 'all', L.dl_xlsx_all], ['xlsx', 'screen', L.dl_xlsx_screen], ['csv', 'all', L.dl_csv_all], ['csv', 'screen', L.dl_csv_screen]].map(function (d) {
            return '<a href="' + esc(D.export_url + '?' + (q ? q + '&' : '') + 'fmt=' + d[0] + '&cols=' + d[1]) + '">' + esc(d[2]) + '</a>';
        }).join('');
    }
    // The rows by parent, in their order: a parent where its first row was, 「親なし」 last.
    function byParent(rows) {
        var out = [], at = {}, none = null;
        rows.forEach(function (r) {
            var id = r.pa && r.pa.id ? String(r.pa.id) : '';
            if (!id) { (none = none || { pa: null, rows: [] }).rows.push(r); return; }
            if (!at[id]) { at[id] = { pa: r.pa, rows: [] }; out.push(at[id]); }
            at[id].rows.push(r);
        });
        if (none) { out.push(none); }
        return out;
    }
    // The parent's key as the row says it: 「親 425」 when it is of the row's project, the whole key
    // (EXMENT_CORE-425) when it is of another one.
    function paShort(r) {
        var pk = /^(.*)-(\d+)$/.exec(String(r.pa.k || ''));
        var rk = /^(.*)-\d+$/.exec(String(r.key || ''));
        return String(L.parent_pfx || ':n').replace(':n', pk && rk && pk[1] === rk[1] ? pk[2] : String(r.pa.k || ''));
    }
    // the parent issue of a row, small beside (a phone: under) its subject: 「親 425 › its subject」, a link to it
    function paLine(r) {
        if (byPa || !r.pa || !r.pa.u) { return ''; }
        return '<a class="pa" href="' + esc(r.pa.u) + '" data-pp-aside data-pp-subject="' + esc(r.pa.s) + '" title="' + esc(L.parent + ': ' + r.pa.k + ' ' + r.pa.s) + '">' +
            '<span class="k">' + esc(paShort(r)) + ' ›</span>' + esc(r.pa.s) + '</a>';
    }
    function paHead(g) {
        return '<tr class="pa-h"><th colspan="9" scope="colgroup">' + (g.pa
            ? '<i class="fa fa-level-up" aria-hidden="true"></i><span class="pp-sr">' + esc(L.parent) + ': </span><a href="' + esc(g.pa.u) + '" data-pp-aside data-pp-subject="' + esc(g.pa.s) + '"><span class="k">' + esc(g.pa.k) + '</span>' + esc(g.pa.s) + '</a>'
            : esc(L.no_parent)) + '<span class="n">' + esc(tx('count', g.rows.length)) + '</span></th></tr>';
    }
    var bypaBtn = document.getElementById('pp-a-bypa');
    function paintBypa() {
        if (!bypaBtn) { return; }
        bypaBtn.classList.toggle('on', byPa);
        bypaBtn.setAttribute('aria-pressed', byPa ? 'true' : 'false');
    }
    if (bypaBtn) {
        // drawn again from the rows already here (nothing asked of the server)
        bypaBtn.addEventListener('click', function () { byPa = !byPa; paSave(byPa); paintBypa(); if (lastRes) { draw(lastRes); } });
    }
    paintBypa();
    function draw(res) {
        lastRes = res;
        F.page = res.page || 1;
        drawDl();
        document.getElementById('pp-a-count').textContent = tx('count', res.total);
        var pages = res.pages || 1;
        document.getElementById('pp-a-pg').innerHTML = pages > 1
            ? '<button type="button" data-pg="' + (F.page - 1) + '"' + (F.page <= 1 ? ' disabled' : '') + '>' + esc(L.prev) + '</button>' +
              '<span>' + F.page + ' / ' + pages + '</span>' +
              '<button type="button" data-pg="' + (F.page + 1) + '"' + (F.page >= pages ? ' disabled' : '') + '>' + esc(L.next) + '</button>'
            : '';
        if (!res.rows.length) { box.innerHTML = '<div class="mute" style="padding:24px;text-align:center;">' + esc(L.none) + '</div>'; return; }
        box.innerHTML = '<table><thead><tr>' + th('key', L.col_key) + th('', L.col_subject) + th('', L.col_project) + th('', L.col_type, 'c-ty') + th('', L.col_status, 'c-st') +
            th('pr', L.col_priority, 'c-pr') + th('', L.col_as) + th('due', L.col_due) + th('up', L.col_up) + '</tr></thead><tbody>' +
            (byPa ? byParent(res.rows) : [{ rows: res.rows, flat: true }]).map(function (g) { return (g.flat ? '' : paHead(g)) + g.rows.map(function (r) {
                return '<tr' + (r.late ? ' class="is-late"' : '') + '><td class="key"><a href="' + esc(r.url) + '">' + esc(r.key) + '</a></td>' +
                    // the subject, then its parent right of it (one line on a desktop, the parent under it on a phone)
                    '<td class="sub"><div class="sl"><a class="s" href="' + esc(r.url) + '" title="' + esc(r.subject) + '">' + esc(r.subject) + '</a>' + paLine(r) + '</div></td>' +
                    '<td class="c-pj">' + esc(r.project) + '</td><td>' + chip(r.type, true) + '</td><td>' + chip(r.status) + '</td><td>' + chip(r.priority) + '</td>' +
                    '<td>' + esc((r.as || []).join(', ')) + '</td>' +
                    '<td class="' + (r.late ? 'late' : '') + '" style="white-space:nowrap;">' + esc(dateShort(r.due, D.today)) + '</td>' +
                    '<td class="c-up mute" style="white-space:nowrap;">' + esc(dateShort(r.up, D.today)) + '</td></tr>';
            }).join(''); }).join('') + '</tbody></table>';
    }
    box.addEventListener('click', function (ev) {
        var h = ev.target.closest('th[data-sort]');
        if (!h) { return; }
        var k = h.getAttribute('data-sort');
        if (F.sort === k) { F.dir = F.dir === 'asc' ? 'desc' : 'asc'; } else { F.sort = k; F.dir = k === 'up' ? 'desc' : 'asc'; }
        F.page = 1; drawBar(); load();
    });
    document.getElementById('pp-a-pg').addEventListener('click', function (ev) {
        var b = ev.target.closest('button[data-pg]');
        if (!b || b.disabled) { return; }
        F.page = Number(b.getAttribute('data-pg'));
        load();
        window.scrollTo(0, 0);
    });

    fromUrl();
    drawBar();
    drawSaved();
    load();
})();
</script>
