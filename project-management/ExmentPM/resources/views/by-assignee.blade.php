{{-- The open issues of chosen assignees across the projects: PortalAssigneeTrait@assigneeIssues --}}
@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $texts = [];
    foreach (['title', 'help', 'pick', 'group', 'group_pj', 'group_as', 'meeting', 'meeting_off', 'print', 'csv', 'more', 'late', 'remove', 'pick_all', 'pick_none', 'pick_limit', 'pick_people'] as $k) {
        $texts[$k] = strval(PortalDefinition::trans('asg.' . $k));
    }
    foreach (['me', 'status', 'due', 'due_any', 'due_overdue', 'due_week', 'count', 'none', 'loading', 'fail', 'all', 'pick', 'col_key', 'col_subject', 'col_project', 'col_status', 'col_priority', 'col_as', 'col_due', 'col_up', 'parent', 'by_parent', 'by_parent_help', 'no_parent'] as $k) {
        $texts['a_' . $k] = strval(PortalDefinition::trans('all.' . $k));
    }
@endphp
<style>
.pp-asg{--g-line:#dfe5ea;--g-text:#33434f;--g-mute:#8a97a3;--g-accent:#4cae93;--g-red:#d9433a;--g-box:#fff;--g-soft:#f6f8fa;color:var(--g-text);}
.pp-asg .pp-g-wrap{padding:12px 16px;}
.pp-asg .pp-g-title{display:flex;flex-wrap:wrap;align-items:baseline;gap:6px 14px;margin:4px 0 10px;}
.pp-asg .pp-g-title h3{margin:0;font-size:18px;}
.pp-asg .pp-g-title .hp{font-size:12.5px;color:var(--g-mute);}
.pp-asg .pp-g-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:var(--g-box);border:1px solid var(--g-line);border-radius:7px;padding:10px 12px;}
.pp-asg .pp-g-who{display:flex;flex-wrap:wrap;gap:6px;align-items:center;}
.pp-asg .pp-g-chip{display:inline-flex;align-items:center;gap:4px;border:1px solid var(--g-accent);background:color-mix(in srgb, var(--g-accent) 10%, var(--g-box));border-radius:16px;padding:3px 4px 3px 11px;font-size:12.5px;font-weight:700;}
.pp-asg .pp-g-chip button{border:0;background:none;color:var(--g-mute);cursor:pointer;font-size:14px;line-height:1;padding:2px 6px;border-radius:50%;}
.pp-asg .pp-g-chip button:hover{background:var(--g-soft);color:var(--g-text);}
.pp-asg .pp-g-f{position:relative;}
.pp-asg .pp-g-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid var(--g-line);background:var(--g-box);border-radius:5px;padding:5px 10px;font-size:12.5px;cursor:pointer;min-height:32px;color:inherit;text-decoration:none;white-space:nowrap;}
.pp-asg .pp-g-btn:hover{background:var(--g-soft);color:inherit;text-decoration:none;}
.pp-asg .pp-g-btn.on{border-color:var(--g-accent);background:color-mix(in srgb, var(--g-accent) 10%, var(--g-box));font-weight:700;}
.pp-asg .pp-g-pop{position:absolute;z-index:70;top:100%;left:0;margin-top:4px;background:var(--g-box);border:1px solid var(--g-line);border-radius:6px;box-shadow:0 6px 18px rgba(0,0,0,.12);padding:6px;min-width:240px;max-height:360px;overflow:auto;}
.pp-asg .pp-g-pop input[type=search]{width:100%;margin-bottom:6px;padding:4px 6px;border:1px solid var(--g-line);border-radius:4px;}
.pp-asg .pp-g-pop label{display:flex;align-items:center;gap:6px;padding:4px 6px;font-weight:400;font-size:12.5px;margin:0;cursor:pointer;border-radius:4px;}
.pp-asg .pp-g-pop label:hover{background:var(--g-soft);}
.pp-asg .pp-g-popall{display:flex;gap:6px;margin-bottom:6px;padding-bottom:6px;border-bottom:1px solid var(--g-line);}
.pp-asg .pp-g-popall button{flex:1;border:1px solid var(--g-line);background:var(--g-box);border-radius:4px;padding:4px 8px;font-size:12px;cursor:pointer;min-height:30px;}
.pp-asg .pp-g-popall button:hover{background:var(--g-soft);}
.pp-asg .pp-g-bar select{border:1px solid var(--g-line);border-radius:5px;padding:4px 6px;font-size:12.5px;min-height:32px;background:var(--g-box);}
.pp-asg .pp-g-seg{display:inline-flex;border:1px solid var(--g-line);border-radius:5px;overflow:hidden;}
.pp-asg .pp-g-seg button{border:0;background:var(--g-box);padding:5px 10px;font-size:12.5px;cursor:pointer;min-height:30px;}
.pp-asg .pp-g-seg button + button{border-left:1px solid var(--g-line);}
.pp-asg .pp-g-seg button.on{background:var(--g-accent);color:#fff;font-weight:700;}
.pp-asg .pp-g-tools{margin-left:auto;display:flex;flex-wrap:wrap;gap:8px;}
.pp-asg .pp-g-sum{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;margin:12px 0 4px;font-size:12.5px;color:var(--g-mute);}
.pp-asg .pp-g-sum .late{color:var(--g-red);font-weight:700;}
.pp-asg .pp-g-more{color:#b26a00;}
.pp-asg .pp-g-group{margin-top:12px;background:var(--g-box);border:1px solid var(--g-line);border-radius:7px;overflow:hidden;}
.pp-asg .pp-g-gh{display:flex;align-items:center;gap:10px;padding:8px 12px;background:var(--g-soft);border-bottom:1px solid var(--g-line);font-weight:700;font-size:14px;}
.pp-asg .pp-g-gh .n{font-weight:400;color:var(--g-mute);font-size:12.5px;}
.pp-asg .pp-g-gh .late{color:var(--g-red);font-size:12.5px;}
.pp-asg table{width:100%;border-collapse:collapse;font-size:12.5px;table-layout:fixed;}
.pp-asg col.c-key{width:9%;}.pp-asg col.c-pj{width:17%;}.pp-asg col.c-as{width:13%;}.pp-asg col.c-st{width:10%;}.pp-asg col.c-due{width:13%;}.pp-asg col.c-pr{width:8%;}.pp-asg col.c-up{width:13%;}
.pp-asg td{overflow-wrap:anywhere;}
.pp-asg th{text-align:left;font-weight:700;padding:6px 8px;border-bottom:1px solid var(--g-line);white-space:nowrap;color:var(--g-mute);font-size:11.5px;}
.pp-asg td{padding:6px 8px;border-bottom:1px solid var(--g-line);vertical-align:top;}
.pp-asg tbody tr:last-child td{border-bottom:0;}
.pp-asg tbody tr:hover td{background:#f2f8f5;}
.pp-asg tr.late td:first-child{box-shadow:inset 3px 0 0 var(--g-red);}
.pp-asg tr.late td{background:#fff6f5;}
.pp-asg td.key a{font-family:Menlo,Consolas,monospace;font-weight:700;color:#3c8dbc;white-space:nowrap;}
.pp-asg td.sub a{color:var(--g-text);}
.pp-asg td.due{white-space:nowrap;}
.pp-asg td.due .d{display:block;}
.pp-asg td.due .w{font-size:11px;color:var(--g-mute);}
.pp-asg tr.late td.due .d,.pp-asg tr.late td.due .w{color:var(--g-red);font-weight:700;}
.pp-asg td.up{white-space:nowrap;color:var(--g-mute);}
/* the parent issue, small under the subject (the subject keeps its place at the top); with 「親ごと」 a line of its own over its rows */
.pp-asg .pp-sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
.pp-asg td.sub .pa{display:block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px;color:var(--g-mute);}
.pp-asg td.sub a.pa{color:var(--g-mute);}
.pp-asg td.sub a.pa:hover{color:var(--g-text);}
.pp-asg td.sub .pa .k{font-family:Menlo,Consolas,monospace;font-weight:700;margin-right:4px;}
.pp-asg tr.pa-h th{padding:5px 8px;background:color-mix(in srgb, var(--g-soft) 60%, var(--g-box));border-bottom:1px solid var(--g-line);color:var(--g-text);font-size:12px;font-weight:700;white-space:normal;}
.pp-asg tr.pa-h th a{color:inherit;}
.pp-asg tr.pa-h th .k{font-family:Menlo,Consolas,monospace;color:#3c8dbc;margin-right:6px;}
.pp-asg tr.pa-h th .n{font-weight:400;color:var(--g-mute);margin-left:6px;}
.pp-asg tr.pa-h th .fa{color:var(--g-mute);margin-right:4px;}
.pp-asg tbody tr.pa-h:hover th{background:color-mix(in srgb, var(--g-soft) 60%, var(--g-box));}
.pp-asg .chip{display:inline-block;border-radius:9px;padding:1px 8px;color:#fff;font-size:11px;white-space:nowrap;}
.pp-asg .pp-g-none{padding:28px;text-align:center;color:var(--g-mute);background:var(--g-box);border:1px solid var(--g-line);border-radius:7px;margin-top:12px;}
.pp-asg .pp-g-exit{display:none;}
/* The meeting view: the whole width for the list, larger text; the admin's header and menu, the
   portal's bar and the filters are away (the people and the way out stay). */
html.pp-asg-meeting .main-header,html.pp-asg-meeting .main-sidebar,html.pp-asg-meeting .main-footer,html.pp-asg-meeting #totop,
html.pp-asg-meeting .pp-asg .pp-top,html.pp-asg-meeting .content-header,html.pp-asg-meeting .pp-asg .pp-g-title .hp,
html.pp-asg-meeting .pp-asg .pp-g-hide{display:none !important;}
html.pp-asg-meeting .content-wrapper{margin-left:0 !important;padding-top:0 !important;transition:none !important;}
html.pp-asg-meeting body,html.pp-asg-meeting .wrapper{padding-top:0 !important;}
html.pp-asg-meeting .pp-asg .pp-g-wrap{padding:10px 20px 40px;}
html.pp-asg-meeting .pp-asg .pp-g-title h3{font-size:24px;}
html.pp-asg-meeting .pp-asg table{font-size:17px;}
html.pp-asg-meeting .pp-asg th{font-size:13px;}
html.pp-asg-meeting .pp-asg td{padding:10px 12px;}
html.pp-asg-meeting .pp-asg .pp-g-gh{font-size:20px;padding:10px 14px;}
html.pp-asg-meeting .pp-asg .pp-g-gh .n,html.pp-asg-meeting .pp-asg .pp-g-gh .late,html.pp-asg-meeting .pp-asg .pp-g-sum{font-size:15px;}
html.pp-asg-meeting .pp-asg .chip{font-size:14px;padding:2px 11px;border-radius:12px;}
html.pp-asg-meeting .pp-asg td.due .w{font-size:13px;}
html.pp-asg-meeting .pp-asg td.sub .pa,html.pp-asg-meeting .pp-asg tr.pa-h th{font-size:14px;}
html.pp-asg-meeting .pp-asg .pp-g-chip{font-size:15px;}
html.pp-asg-meeting .pp-asg .pp-g-chip button{display:none;}
html.pp-asg-meeting .pp-asg .pp-g-chip{padding:4px 12px;}
html.pp-asg-meeting .pp-asg .pp-g-exit{display:inline-flex;}
html.pp-asg-meeting .pp-asg .pp-g-bar{border:0;padding:0;background:none;}
@media (max-width:767px){
  .pp-asg .pp-g-wrap{padding:8px;}
  .pp-asg .pp-g-btn,.pp-asg .pp-g-bar select,.pp-asg .pp-g-seg button{min-height:44px;}
  .pp-asg .pp-g-bar select,.pp-asg .pp-g-pop input[type=search]{font-size:16px;}
  .pp-asg .pp-g-tools{margin-left:0;}
  .pp-asg .pp-g-pop label{min-height:40px;}
  .pp-asg table thead{display:none;}
  .pp-asg table,.pp-asg tbody,.pp-asg tr,.pp-asg td{display:block;width:100%;}
  .pp-asg colgroup{display:none;}
  .pp-asg tbody tr{position:relative;padding:8px 10px;border-bottom:1px solid var(--g-line);display:flex;flex-wrap:wrap;gap:2px 10px;align-items:center;}
  .pp-asg tbody tr:last-child{border-bottom:0;}
  .pp-asg td{border:0;padding:0;width:auto;}
  .pp-asg td.sub{flex:1 1 100%;font-size:14px;order:-1;}
  .pp-asg td.sub a::after{content:"";position:absolute;inset:0;}
  .pp-asg td.sub a.pa{position:relative;z-index:1;padding:4px 0;}
  .pp-asg td.sub a.pa::after{content:none;}
  .pp-asg tbody tr.pa-h{display:block;padding:0;}
  .pp-asg tr.pa-h th{display:block;padding:8px 10px;}
  .pp-asg td.due .d,.pp-asg td.due .w{display:inline;}
  .pp-asg td.up{display:none;}
  .pp-asg tr.late{box-shadow:inset 3px 0 0 var(--g-red);background:#fff6f5;}
  .pp-asg tr.late td{background:none;}
  .pp-asg tr.late td:first-child{box-shadow:none;}
}
/* On paper: the list only, black on white, a row never cut in two, the head of a table again
   on each page. */
@media print{
  .main-header,.main-sidebar,.main-footer,#totop,.content-header,.pp-asg .pp-top,.pp-asg .pp-g-hide,.pp-asg .pp-g-tools,.pp-asg .pp-g-chip button,
  .pp-asg .pp-g-exit,.pp-asg .pp-g-title .hp,.pp-ipanel,#toast-container{display:none !important;}
  .content-wrapper{margin-left:0 !important;padding-top:0 !important;min-height:0 !important;background:#fff !important;}
  html,body,.wrapper{height:auto !important;overflow:visible !important;background:#fff !important;padding-top:0 !important;}
  .pp-asg .pp-g-wrap{padding:0;}
  .pp-asg .pp-g-bar{border:0;padding:0;}
  .pp-asg .pp-g-group{border:1px solid #999;border-radius:0;break-inside:auto;margin-top:10px;overflow:visible;}
  .pp-asg .pp-g-gh{background:#eee !important;border-bottom:1px solid #999;break-after:avoid;-webkit-print-color-adjust:exact;print-color-adjust:exact;}
  .pp-asg table{font-size:10.5pt;}
  .pp-asg thead{display:table-header-group;}
  .pp-asg tr{break-inside:avoid;}
  .pp-asg td,.pp-asg th{border-bottom:1px solid #bbb;}
  .pp-asg td a{color:#000 !important;text-decoration:none;}
  .pp-asg tr.late td{background:none;}
  .pp-asg tr.late td.due .d,.pp-asg tr.late td.due .w{color:#000;font-weight:700;text-decoration:underline;}
  .pp-asg .chip{color:#000 !important;background:none !important;border:1px solid #666;}
}
</style>

<div class="pp-asg">
    @include(PortalDefinition::view('_topbar'))
    <div class="pp-g-wrap">
        <div class="pp-g-title"><h3><i class="fa fa-users"></i> {{ $texts['title'] }}</h3><span class="hp">{{ $texts['help'] }}</span>
            @if(!empty($topbar['strengths_url']))<a class="pp-g-btn pp-g-hide" href="{{ $topbar['strengths_url'] }}"><i class="fa fa-th"></i> {{ PortalDefinition::trans('strengths.link') }}</a>@endif</div>
        <div class="pp-g-bar" id="pp-g-bar"></div>
        <div class="pp-g-sum" id="pp-g-sum" aria-live="polite"></div>
        {{-- one list for the panel an issue opens in: previous / next walk through every group --}}
        <div id="pp-g-list" data-pp-issue-list></div>
    </div>
</div>

<script type="application/json" id="pp-g-boot">{!! json_encode(['boot' => $boot, 'L' => $texts], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
<script>
(function () {
    'use strict';
    var bootEl = document.getElementById('pp-g-boot');
    var bar = document.getElementById('pp-g-bar');
    var listEl = document.getElementById('pp-g-list');
    var sumEl = document.getElementById('pp-g-sum');
    if (!bootEl || !bar || !listEl || bar.getAttribute('data-booted')) { return; }
    bar.setAttribute('data-booted', '1');
    var B = JSON.parse(bootEl.textContent);
    var D = B.boot, L = B.L;
    function esc(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function color(c) { return /^#[0-9a-fA-F]{3,8}$/.test(String(c || '')) ? c : '#95a5a6'; }
    function alive() { return document.getElementById('pp-g-bar') === bar; }

    // What is listed: who, the filters, the grouping; and whether the meeting view is on. All of
    // it is in the address, so the list can be bookmarked or sent.
    var S = { as: (D.list.as || []).map(String), st: D.list.st || [], due: D.list.due || '', group: D.list.group || 'pj', meeting: false };
    var list = D.list;
    var seq = 0;
    var openPop = null;
    // said once after 「全員を選ぶ」 took only the first of more people than may be listed at once
    var limitNote = false;
    S.meeting = new URLSearchParams(location.search).get('meeting') === '1';
    // 「親ごと」: kept in this browser per person, for each list (pp_bypar.u<id>: asg, today, dash, all)
    var PA_KEY = 'pp_bypar.u' + String(D.me || 0);
    function paPrefs() { try { var v = JSON.parse(localStorage.getItem(PA_KEY) || '{}'); return v && typeof v === 'object' && !Array.isArray(v) ? v : {}; } catch (e) { return {}; } }
    function paSave(on) { var v = paPrefs(); if (on) { v.asg = 1; } else { delete v.asg; } try { localStorage.setItem(PA_KEY, JSON.stringify(v)); } catch (e) { /* full or blocked */ } }
    S.byPa = !!paPrefs().asg;

    function query(forFile) {
        var p = new URLSearchParams();
        // nobody chosen is said as such (as=none), so a reload or a bookmark keeps it
        p.set('as', S.as.length ? S.as.join(',') : 'none');
        if (S.st.length) { p.set('st', S.st.join(',')); }
        if (S.due) { p.set('due', S.due); }
        if (S.group !== 'pj') { p.set('group', S.group); }
        if (S.meeting && !forFile) { p.set('meeting', '1'); }
        return p.toString();
    }
    function toUrl() {
        if (window.history && history.replaceState) { history.replaceState(history.state, '', location.pathname + '?' + query() + location.hash); }
    }
    function nameOf(id) {
        var names = (list && list.names) || {};
        if (names[id]) { return names[id]; }
        var hit = D.people.filter(function (p) { return String(p.id) === String(id); })[0];
        return hit ? hit.n : '#' + id;
    }

    function drawBar() {
        var chips = S.as.map(function (id) {
            return '<span class="pp-g-chip">' + esc(nameOf(id)) + (String(id) === String(D.me) ? ' (' + esc(L.a_me) + ')' : '') +
                '<button type="button" data-drop="' + esc(id) + '" title="' + esc(L.remove) + '" aria-label="' + esc(L.remove + ': ' + nameOf(id)) + '">&times;</button>' + '</span>';
        }).join('');
        bar.innerHTML =
            '<div class="pp-g-who">' + chips + '</div>' +
            '<div class="pp-g-f pp-g-hide" data-f="as"><button type="button" class="pp-g-btn" aria-haspopup="true"><i class="fa fa-user-plus"></i> ' + esc(L.pick) + ' <i class="fa fa-caret-down"></i></button></div>' +
            '<div class="pp-g-f pp-g-hide" data-f="st"><button type="button" class="pp-g-btn' + (S.st.length ? ' on' : '') + '" aria-haspopup="true">' + esc(L.a_status) + (S.st.length ? ' (' + S.st.length + ')' : '') + ' <i class="fa fa-caret-down"></i></button></div>' +
            '<select id="pp-g-due" class="pp-g-hide" aria-label="' + esc(L.a_due) + '">' + [['', L.a_due_any], ['week', L.a_due_week], ['overdue', L.a_due_overdue]].map(function (o) {
                return '<option value="' + o[0] + '"' + (S.due === o[0] ? ' selected' : '') + '>' + esc(L.a_due + ': ' + o[1]) + '</option>';
            }).join('') + '</select>' +
            '<span class="pp-g-seg pp-g-hide" role="group" aria-label="' + esc(L.group) + '">' + [['pj', L.group_pj], ['as', L.group_as]].map(function (o) {
                return '<button type="button" data-group="' + o[0] + '" class="' + (S.group === o[0] ? 'on' : '') + '" aria-pressed="' + (S.group === o[0] ? 'true' : 'false') + '">' + esc(o[1]) + '</button>';
            }).join('') + '</span>' +
            '<button type="button" class="pp-g-btn pp-g-hide' + (S.byPa ? ' on' : '') + '" id="pp-g-bypa" aria-pressed="' + (S.byPa ? 'true' : 'false') + '" title="' + esc(L.a_by_parent_help) + '"><i class="fa fa-sitemap"></i> ' + esc(L.a_by_parent) + '</button>' +
            '<span class="pp-g-tools">' +
            '<button type="button" class="pp-g-btn pp-g-hide" id="pp-g-meeting"><i class="fa fa-television"></i> ' + esc(L.meeting) + '</button>' +
            '<button type="button" class="pp-g-btn pp-g-exit" id="pp-g-exit"><i class="fa fa-compress"></i> ' + esc(L.meeting_off) + '</button>' +
            '<button type="button" class="pp-g-btn pp-g-hide" id="pp-g-print"><i class="fa fa-print"></i> ' + esc(L.print) + '</button>' +
            '<a class="pp-g-btn pp-g-hide" id="pp-g-csv" data-nopjax download href="' + esc(D.export_url + '?' + query(true)) + '"><i class="fa fa-download"></i> ' + esc(L.csv) + '</a>' +
            '</span>';
        // a list of choices that is open stays open under its button (the bar was drawn again)
        if (openPop) {
            var home = bar.querySelector('[data-f="' + openPop.getAttribute('data-kind') + '"]');
            if (home) { home.appendChild(openPop); } else { openPop = null; }
        }
    }
    // The parent issue of a row, small under its subject: its key and a short subject, a link to it.
    function paLine(r) {
        if (!r.pa || !r.pa.u) { return ''; }
        return '<a class="pa" href="' + esc(r.pa.u) + '" data-pp-aside data-pp-subject="' + esc(r.pa.s) + '" title="' + esc(L.a_parent + ': ' + r.pa.k + ' ' + r.pa.s) + '">' +
            '<span class="pp-sr">' + esc(L.a_parent) + ': </span><i class="fa fa-level-up" aria-hidden="true"></i> <span class="k">' + esc(r.pa.k) + '</span>' + esc(r.pa.s) + '</a>';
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
    function paHead(g, cols) {
        return '<tr class="pa-h"><th colspan="' + cols + '" scope="colgroup">' + (g.pa
            ? '<i class="fa fa-level-up" aria-hidden="true"></i><span class="pp-sr">' + esc(L.a_parent) + ': </span><a href="' + esc(g.pa.u) + '" data-pp-aside data-pp-subject="' + esc(g.pa.s) + '"><span class="k">' + esc(g.pa.k) + '</span>' + esc(g.pa.s) + '</a>'
            : esc(L.a_no_parent)) + '<span class="n">' + esc(String(L.a_count).replace(':n', g.rows.length)) + '</span></th></tr>';
    }
    function chip(m) { return m && m.l ? '<span class="chip" style="background:' + esc(color(m.c)) + '">' + esc(m.l) + '</span>' : ''; }
    function drawList() {
        var groups = (list && list.groups) || [];
        var late = groups.reduce(function (n, g) { return n + g.late; }, 0);
        // by assignee, an issue of two of the people is under both: the counts are of the issues
        late = typeof list.late === 'number' ? list.late : late;
        sumEl.innerHTML = '<span>' + esc(String(L.a_count).replace(':n', list.total)) + '</span>' +
            (late ? '<span class="late"><i class="fa fa-exclamation-circle"></i> ' + esc(String(L.late).replace(':n', late)) + '</span>' : '') +
            (list.more ? '<span class="pp-g-more"><i class="fa fa-info-circle"></i> ' + esc(String(L.more).replace(':n', list.total)) + '</span>' : '') +
            (limitNote ? '<span class="pp-g-more"><i class="fa fa-info-circle"></i> ' + esc(String(L.pick_limit).replace(/:n/g, D.max)) + '</span>' : '');
        // nobody chosen: say what to do, not an empty list
        if (!S.as.length) {
            sumEl.innerHTML = '';
            listEl.innerHTML = '<div class="pp-g-none pp-g-nobody"><i class="fa fa-user-plus"></i> ' + esc(L.pick_people) + '</div>';
            return;
        }
        if (!groups.length) {
            listEl.innerHTML = '<div class="pp-g-none">' + esc(L.a_none) + '</div>';
            return;
        }
        // with one person listed and grouped by project, a column of that one name says nothing
        var withAs = S.group === 'pj' && S.as.length > 1;
        var withPj = S.group === 'as';
        var cols = 6 + (withAs ? 1 : 0) + (withPj ? 1 : 0);
        function rowHtml(r) {
            return '<tr class="' + (r.late ? 'late' : '') + '">' + (withPj ? '<td class="pj">' + esc(r.project) + '</td>' : '') +
                '<td class="key"><a href="' + esc(r.url) + '">' + esc(r.key) + '</a></td>' +
                '<td class="sub"><a href="' + esc(r.url) + '">' + esc(r.subject) + '</a>' + (S.byPa ? '' : paLine(r)) + '</td>' +
                (withAs ? '<td class="as">' + esc((r.as || []).map(nameOf).join(', ')) + '</td>' : '') +
                '<td>' + chip(r.status) + '</td>' +
                '<td class="due"><span class="d">' + esc(r.due || '') + '</span>' + (r.due_label ? ' <span class="w">' + (r.late ? '<i class="fa fa-exclamation-circle"></i> ' : '') + esc(r.due_label) + '</span>' : '') + '</td>' +
                '<td>' + chip(r.priority) + '</td><td class="up">' + esc(r.up || '') + '</td></tr>';
        }
        listEl.innerHTML = groups.map(function (g) {
            return '<section class="pp-g-group"><div class="pp-g-gh"><i class="fa ' + (S.group === 'as' ? 'fa-user' : 'fa-folder-open-o') + '"></i><span>' + esc(g.name) + '</span>' +
                '<span class="n">' + esc(String(L.a_count).replace(':n', g.count)) + '</span>' +
                (g.late ? '<span class="late"><i class="fa fa-exclamation-circle"></i> ' + esc(String(L.late).replace(':n', g.late)) + '</span>' : '') + '</div>' +
                // a person with nothing open: the heading and its 0 alone
                (!g.rows.length ? '</section>' : '<table><colgroup>' + (withPj ? '<col class="c-pj">' : '') + '<col class="c-key"><col>' + (withAs ? '<col class="c-as">' : '') +
                '<col class="c-st"><col class="c-due"><col class="c-pr"><col class="c-up"></colgroup><thead><tr>' + (withPj ? '<th>' + esc(L.a_col_project) + '</th>' : '') + '<th>' + esc(L.a_col_key) + '</th><th>' + esc(L.a_col_subject) + '</th>' +
                (withAs ? '<th>' + esc(L.a_col_as) + '</th>' : '') + '<th>' + esc(L.a_col_status) + '</th><th>' + esc(L.a_col_due) + '</th><th>' + esc(L.a_col_priority) + '</th><th>' + esc(L.a_col_up) + '</th></tr></thead><tbody>' +
                // 「親ごと」: the rows of each parent under a line of its own, in the order they were
                (S.byPa ? byParent(g.rows).map(function (pg) { return paHead(pg, cols) + pg.rows.map(rowHtml).join(''); }).join('') : g.rows.map(rowHtml).join('')) +
                '</tbody></table></section>');
        }).join('');
    }
    function draw() { drawBar(); drawList(); }
    function load() {
        var mine = ++seq;
        toUrl();
        drawBar();
        // nobody: the empty state at once (the answer is nobody too)
        if (!S.as.length) { drawList(); }
        listEl.style.opacity = '.5';
        fetch(D.data_url + '?' + query(true), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (j) {
                if (mine !== seq || !alive()) { return; }
                if (!j || !j.ok) { throw new Error('not ok'); }
                list = j;
                S.as = (j.as || []).map(String);
                listEl.style.opacity = '';
                toUrl();
                draw();
            }).catch(function () {
                if (mine !== seq || !alive()) { return; }
                listEl.style.opacity = '';
                listEl.innerHTML = '<div class="pp-g-none">' + esc(L.a_fail) + '</div>';
            });
    }
    function meeting(on) {
        S.meeting = !!on;
        document.documentElement.classList.toggle('pp-asg-meeting', S.meeting);
        toUrl();
    }

    function closePop() { if (openPop) { openPop.remove(); openPop = null; } }
    function pop(box, kind) {
        closePop();
        var items = kind === 'as'
            ? [{ v: String(D.me), l: nameOf(D.me) + ' (' + L.a_me + ')' }].concat(D.people.filter(function (p) { return String(p.id) !== String(D.me); }).map(function (p) { return { v: String(p.id), l: p.n }; }))
            : D.status.map(function (s) { return { v: s.l, l: s.l }; });
        var now = kind === 'as' ? S.as : S.st;
        var el = document.createElement('div');
        el.className = 'pp-g-pop';
        el.setAttribute('role', 'dialog');
        el.setAttribute('data-kind', kind);
        el.innerHTML = (items.length > 8 ? '<input type="search" placeholder="' + esc(L.a_pick) + '" aria-label="' + esc(L.a_pick) + '">' : '') +
            (kind === 'st' ? '<label><input type="checkbox" data-all="1"' + (now.length ? '' : ' checked') + '> ' + esc(L.a_all) + '</label>'
                : '<div class="pp-g-popall"><button type="button" data-pick="all">' + esc(L.pick_all) + '</button><button type="button" data-pick="none">' + esc(L.pick_none) + '</button></div>') +
            items.map(function (it) {
                return '<label data-l="' + esc(String(it.l).toLowerCase()) + '"><input type="checkbox" value="' + esc(it.v) + '"' + (now.indexOf(String(it.v)) >= 0 ? ' checked' : '') + '> ' + esc(it.l) + '</label>';
            }).join('');
        box.appendChild(el);
        openPop = el;
        var search = el.querySelector('input[type=search]');
        if (search) {
            search.focus();
            search.addEventListener('input', function () {
                var w = search.value.trim().toLowerCase();
                el.querySelectorAll('label[data-l]').forEach(function (l) { l.hidden = w !== '' && l.getAttribute('data-l').indexOf(w) < 0; });
            });
        }
        // everyone (the first of them when there are more than may be listed at once), or nobody
        el.addEventListener('click', function (ev) {
            var b = ev.target.closest('[data-pick]');
            if (!b) { return; }
            var ids = items.map(function (it) { return it.v; });
            limitNote = b.getAttribute('data-pick') === 'all' && ids.length > D.max;
            S.as = b.getAttribute('data-pick') === 'all' ? ids.slice(0, D.max) : [];
            el.querySelectorAll('input[type=checkbox][value]').forEach(function (c) { c.checked = S.as.indexOf(c.value) >= 0; });
            load();
        });
        el.addEventListener('change', function (ev) {
            var t = ev.target;
            if (t.type !== 'checkbox') { return; }
            limitNote = false;
            if (t.hasAttribute('data-all')) {
                S.st = [];
            } else {
                var picked = Array.prototype.map.call(el.querySelectorAll('input[type=checkbox][value]:checked'), function (c) { return c.value; });
                if (kind === 'as') {
                    // the order they were chosen in (nobody is a choice too)
                    var keep = S.as.filter(function (id) { return picked.indexOf(id) >= 0; });
                    picked.forEach(function (id) { if (keep.indexOf(id) < 0) { keep.push(id); } });
                    S.as = keep;
                } else {
                    S.st = picked;
                }
            }
            var all = el.querySelector('[data-all]');
            if (all) { all.checked = !S.st.length; if (!S.st.length) { el.querySelectorAll('input[value]').forEach(function (c) { c.checked = false; }); } }
            load();
        });
    }

    bar.addEventListener('click', function (ev) {
        var drop = ev.target.closest('[data-drop]');
        if (drop) {
            limitNote = false;
            S.as = S.as.filter(function (id) { return id !== drop.getAttribute('data-drop'); });
            closePop();
            load();
            return;
        }
        var group = ev.target.closest('[data-group]');
        if (group) { S.group = group.getAttribute('data-group'); closePop(); load(); return; }
        // 「親ごと」: drawn again from the rows already here (nothing asked of the server)
        if (ev.target.closest('#pp-g-bypa')) { S.byPa = !S.byPa; paSave(S.byPa); closePop(); draw(); return; }
        if (ev.target.closest('#pp-g-meeting')) { closePop(); meeting(true); return; }
        if (ev.target.closest('#pp-g-exit')) { meeting(false); return; }
        if (ev.target.closest('#pp-g-print')) { closePop(); window.print(); return; }
        var f = ev.target.closest('.pp-g-f');
        if (f && ev.target.closest('.pp-g-btn')) {
            if (openPop && openPop.getAttribute('data-kind') === f.getAttribute('data-f')) { closePop(); } else { pop(f, f.getAttribute('data-f')); }
        }
    });
    bar.addEventListener('change', function (ev) {
        if (ev.target.id === 'pp-g-due') { S.due = ev.target.value; load(); }
    });
    document.addEventListener('click', function onDoc(ev) {
        if (!alive()) { document.removeEventListener('click', onDoc); return; }
        if (openPop && !ev.target.closest('.pp-g-f')) { closePop(); }
    });
    document.addEventListener('keydown', function onKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onKey); return; }
        if (!(ev.key === 'Escape' && !ev.isComposing && ev.keyCode !== 229) || ev.defaultPrevented) { return; }
        if (openPop) { closePop(); return; }
        // Esc leaves the meeting view - unless an issue is open over the list (Esc closes that)
        if (S.meeting && !(window.PmIssuePanel && window.PmIssuePanel.isOpen())) { meeting(false); }
    });
    // another page (through the admin's page loading): the header and the menu are back
    if (window.jQuery) {
        window.jQuery(document).one('pjax:send.ppasg', function () { document.documentElement.classList.remove('pp-asg-meeting'); });
    }

    document.documentElement.classList.toggle('pp-asg-meeting', S.meeting);
    toUrl();
    draw();
})();
</script>
