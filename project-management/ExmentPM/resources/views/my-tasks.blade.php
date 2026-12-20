@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $q = function ($key, $args = []) {
        return PortalDefinition::trans('quick.' . $key, $args);
    };
    $myLang = [];
    foreach (['overdue', 'today', 'tomorrow', 'empty_today', 'empty_upcoming', 'empty_inbox', 'date_change', 'moved_date', 'date_failed',
        'move', 'move_go', 'move_none', 'move_failed', 'more', 'close'] as $k) {
        $myLang[$k] = strval($q($k));
    }
    $myLang['locale'] = str_replace('_', '-', app()->getLocale());
    foreach (['parent', 'by_parent', 'by_parent_help', 'no_parent'] as $k) {
        $myLang[$k] = strval(PortalDefinition::trans('all.' . $k));
    }
@endphp
<style>
.pp-my{--d-line:#dfe5ea;--d-text:#33434f;--d-sub:#8a97a3;--d-accent:var(--exm-ui-accent,#4cae93);--d-accent-d:var(--exm-ui-accent-strong,#3d9a80);--d-chip:#eef3f6;
    color:var(--d-text);font-size:13px;}
.pp-my a{color:inherit;text-decoration:none;}
.pp-my .pp-my-panel{background:#fff;border:1px solid var(--d-line);border-radius:8px;margin-bottom:16px;overflow:hidden;}
.pp-my .pp-my-head{display:flex;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 16px;border-bottom:1px solid var(--d-line);background:#fbfcfd;}
.pp-my .pp-my-tabs{display:inline-flex;border:1px solid var(--d-line);border-radius:6px;overflow:hidden;}
.pp-my .pp-my-tabs a{padding:5px 14px;border-left:1px solid var(--d-line);display:inline-flex;align-items:center;gap:6px;}
.pp-my .pp-my-tabs a:first-child{border-left:0;}
.pp-my .pp-my-tabs a.on{background:var(--d-accent-d);color:#fff;font-weight:700;}
.pp-my .pp-my-tabs .n{font-size:11px;opacity:.85;}
.pp-my .pp-my-add{margin-left:auto;border:1px solid var(--d-accent);color:var(--d-accent-d);background:#fff;border-radius:6px;padding:5px 12px;font:inherit;font-weight:700;cursor:pointer;}
.pp-my .pp-my-help{padding:8px 16px 0;color:var(--d-sub);font-size:12px;}
.pp-my .pp-my-msg{margin:8px 16px 0;padding:6px 10px;border-radius:6px;background:var(--bl-hover,var(--exm-ui-accent-soft,#f2f8f5));color:var(--d-accent-d);}
.pp-my .pp-my-msg.err{background:#fdecea;color:#a94442;}
.pp-my .pp-my-msg[hidden]{display:none;}
.pp-my .pp-my-body{padding:6px 0 10px;}
.pp-my .pp-my-sec{margin:10px 12px 0;border:1px solid transparent;border-radius:8px;}
.pp-my .pp-my-sec.drop{border-color:var(--d-accent);background:var(--bl-hover,var(--exm-ui-accent-soft,#f2f8f5));}
.pp-my .pp-my-sh{display:flex;align-items:baseline;gap:8px;padding:6px 6px 4px;font-weight:700;border-bottom:1px solid #eef2f5;}
.pp-my .pp-my-sh .c{color:var(--d-sub);font-weight:400;font-size:12px;}
.pp-my .pp-my-sec.late .pp-my-sh{color:#c0392b;}
.pp-my .pp-my-sec.today .pp-my-sh{color:var(--d-accent-d);}
.pp-my .pp-my-none{padding:6px 8px;color:#b3bec7;font-size:12px;}
.pp-my .pp-my-row{display:flex;align-items:center;gap:8px;padding:7px 8px;border-bottom:1px solid #f1f4f6;background:#fff;}
.pp-my .pp-my-row[draggable="true"]{cursor:grab;}
.pp-my .pp-my-row.dragging{opacity:.45;}
.pp-my .pp-my-row .pr{width:9px;height:9px;border-radius:50%;flex:none;background:#d5dde3;}
.pp-my .pp-my-row .sj{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.pp-my .pp-my-row .sj a:hover{text-decoration:underline;}
.pp-my .pp-my-row .meta{color:var(--d-sub);font-size:11.5px;white-space:nowrap;}
.pp-my .pp-my-row .st{color:#fff;border-radius:20px;padding:0 8px;font-size:10.5px;white-space:nowrap;}
.pp-my .pp-my-row .tm{font-variant-numeric:tabular-nums;color:var(--d-text);font-size:12px;}
.pp-my .pp-my-row .late{color:#c0392b;font-size:11.5px;white-space:nowrap;}
.pp-my .pp-my-row .dt{position:relative;flex:none;width:28px;height:26px;border:1px solid var(--d-line);border-radius:5px;display:flex;align-items:center;justify-content:center;color:var(--d-sub);}
.pp-my .pp-my-row .dt input{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;}
.pp-my .pp-my-row .mv{flex:none;border:1px solid var(--d-line);background:#fff;border-radius:5px;padding:2px 9px;font:inherit;font-size:12px;cursor:pointer;color:inherit;}
.pp-my .pp-my-row .mvbox{display:flex;gap:6px;align-items:center;}
.pp-my .pp-my-row .mvbox select{max-width:220px;padding:2px 4px;border:1px solid var(--d-line);border-radius:5px;}
/* the parent issue, small under the subject (the subject keeps its place at the top); with 「親ごと」 a line of its own over its rows */
.pp-my .pp-sr{position:absolute;width:1px;height:1px;margin:-1px;padding:0;overflow:hidden;clip:rect(0,0,0,0);white-space:nowrap;border:0;}
.pp-my .pp-my-row .sj .pa{display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:11px;color:var(--d-sub);}
.pp-my .pp-my-row .sj .pa .k,.pp-my .pp-my-pah .k{font-family:Menlo,Consolas,monospace;font-weight:700;margin-right:4px;}
.pp-my .pp-my-pah{display:flex;align-items:baseline;gap:6px;padding:6px 8px 4px;font-size:12px;font-weight:700;color:var(--d-text);background:#fbfcfd;border-bottom:1px solid #f1f4f6;}
.pp-my .pp-my-pah a{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
.pp-my .pp-my-pah a:hover{text-decoration:underline;}
.pp-my .pp-my-pah .k{color:#3c8dbc;}
.pp-my .pp-my-pah .c{color:var(--d-sub);font-weight:400;font-size:11.5px;white-space:nowrap;}
.pp-my .pp-my-pah .fa{color:var(--d-sub);}
.pp-my .pp-my-bypa{border:1px solid var(--d-line);background:#fff;border-radius:6px;padding:5px 12px;font:inherit;cursor:pointer;color:inherit;display:inline-flex;align-items:center;gap:6px;}
.pp-my .pp-my-bypa.on{border-color:var(--d-accent);color:var(--d-accent-d);font-weight:700;background:var(--bl-hover,var(--exm-ui-accent-soft,#f2f8f5));}
.pp-my .pp-my-more{padding:8px 16px;color:var(--d-sub);font-size:12px;}
@media (max-width:640px){.pp-my .pp-my-row{flex-wrap:wrap;}.pp-my .pp-my-bypa{min-height:44px;}.pp-my .pp-my-row .sj .pa{padding:4px 0;}.pp-my .pp-my-row .sj{flex:1 1 100%;white-space:normal;}.pp-my .pp-my-add{margin-left:0;}
    .pp-my .pp-my-row .dt{width:40px;height:34px;}}
</style>

<div class="pp-dash pp-my">
    @include(PortalDefinition::view('_topbar'))

    <div class="pp-my-panel">
        <div class="pp-my-head">
            <nav class="pp-my-tabs" aria-label="{{ $q('view_today') }}">
                <a href="{{ $urls['today'] }}" class="{{ $view === 'today' ? 'on' : '' }}" @if($view === 'today') aria-current="page" @endif><i class="fa fa-calendar-check-o"></i>{{ $q('view_today') }}</a>
                <a href="{{ $urls['upcoming'] }}" class="{{ $view === 'upcoming' ? 'on' : '' }}" @if($view === 'upcoming') aria-current="page" @endif><i class="fa fa-calendar"></i>{{ $q('view_upcoming') }}</a>
                <a href="{{ $urls['inbox'] }}" class="{{ $view === 'inbox' ? 'on' : '' }}" @if($view === 'inbox') aria-current="page" @endif><i class="fa fa-inbox"></i>{{ $q('view_inbox') }}</a>
            </nav>
            {{-- 「親ごと」: the rows of each parent issue together (kept per person in this browser) --}}
            <button type="button" class="pp-my-bypa" id="pp-my-bypa" aria-pressed="false" title="{{ PortalDefinition::trans('all.by_parent_help') }}"><i class="fa fa-sitemap"></i> {{ PortalDefinition::trans('all.by_parent') }}</button>
            <button type="button" class="pp-my-add" onclick="window.ppQuickAdd && window.ppQuickAdd()"><i class="fa fa-bolt"></i> {{ $q('button') }} <small>q</small></button>
        </div>
        <div class="pp-my-help">{{ $q('help_' . $view) }}@if($view !== 'inbox') {{ $q('drag_help') }}@endif</div>
        <div class="pp-my-msg" id="pp-my-msg" role="status" hidden></div>
        {{-- one list for the panel an issue opens in: its ‹ › walk through every day's rows --}}
        <div class="pp-my-body" id="pp-my-body" data-pp-issue-list></div>
    </div>
</div>

<script>
(function () {
    var body = document.getElementById('pp-my-body');
    if (!body) { return; }
    var B = @json($boot);
    var L = @json($myLang);
    var msg = document.getElementById('pp-my-msg');
    var token = document.querySelector('meta[name="csrf-token"]');
    var CSRF = token ? token.getAttribute('content') : '';
    var dragId = null;
    // 「親ごと」: kept in this browser per person, for each list (pp_bypar.u<id>: asg, today, dash, all)
    var PA_KEY = 'pp_bypar.u' + String(B.me || 0);
    var bypaBtn = document.getElementById('pp-my-bypa');
    function paPrefs() { try { var v = JSON.parse(localStorage.getItem(PA_KEY) || '{}'); return v && typeof v === 'object' && !Array.isArray(v) ? v : {}; } catch (e) { return {}; } }
    function paSave(on) { var v = paPrefs(); if (on) { v.today = 1; } else { delete v.today; } try { localStorage.setItem(PA_KEY, JSON.stringify(v)); } catch (e) { /* full or blocked */ } }
    var byPa = !!paPrefs().today;

    function h(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function dateOf(ymd) {
        var m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
    }
    function dayTitle(ymd) {
        var d = dateOf(ymd);
        if (!d) { return ymd; }
        var shown;
        try { shown = d.toLocaleDateString(L.locale || undefined, { month: 'numeric', day: 'numeric', weekday: 'short' }); } catch (e) { shown = ymd; }
        if (ymd === B.today) { return L.today + '　' + shown; }
        var t = dateOf(B.today);
        if (t && Math.round((d - t) / 86400000) === 1) { return L.tomorrow + '　' + shown; }
        return shown;
    }
    function say(text, bad) {
        msg.hidden = !text;
        msg.className = 'pp-my-msg' + (bad ? ' err' : '');
        msg.innerHTML = text || '';
    }
    function rowHtml(r) {
        var drag = B.view !== 'inbox' && r.can_edit;
        var st = r.status ? '<span class="st" style="background:' + h(r.status.c) + '">' + h(r.status.l) + '</span>' : '';
        var pr = '<span class="pr" title="' + h(r.priority ? r.priority.l : '') + '"' + (r.priority ? ' style="background:' + h(r.priority.c) + '"' : '') + '></span>';
        var late = r.late && B.view !== 'inbox' ? '<span class="late">' + h(r.due_label) + '</span>' : '';
        var date = r.can_edit && B.view !== 'inbox'
            ? '<label class="dt" title="' + h(L.date_change) + '"><i class="fa fa-calendar"></i><input type="date" value="' + h(r.due || '') + '" aria-label="' + h(L.date_change) + '"></label>'
            : '';
        var inboxDue = B.view === 'inbox' && r.due ? '<span class="meta">' + h(dayTitle(r.due)) + '</span>' : '';
        var mv = B.view === 'inbox' && r.can_edit && B.move_base ? '<button type="button" class="mv"><i class="fa fa-share"></i> ' + h(L.move) + '</button>' : '';
        // the parent issue, small under the subject (with 「親ごと」 it heads the rows instead)
        var pa = !byPa && r.pa && r.pa.u
            ? '<a class="pa" href="' + h(r.pa.u) + '" data-pp-aside data-pp-subject="' + h(r.pa.s) + '" title="' + h(L.parent + ': ' + r.pa.k + ' ' + r.pa.s) + '"><span class="pp-sr">' + h(L.parent) + ': </span><i class="fa fa-level-up" aria-hidden="true"></i> <span class="k">' + h(r.pa.k) + '</span>' + h(r.pa.s) + '</a>'
            : '';
        return '<div class="pp-my-row" data-id="' + h(r.id) + '"' + (drag ? ' draggable="true"' : '') + '>' + pr +
            '<span class="sj"><a href="' + h(r.url) + '">' + h(r.subject) + '</a>' + pa + '</span>' +
            (r.time ? '<span class="tm">' + h(r.time) + '</span>' : '') + late + inboxDue +
            '<span class="meta">' + h(r.key) + (B.view !== 'inbox' ? ' · ' + h(r.project) : '') + '</span>' + st + date + mv + '</div>';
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
    function rowsHtml(rows) {
        if (!byPa) { return rows.map(rowHtml).join(''); }
        return byParent(rows).map(function (g) {
            return '<div class="pp-my-pah">' + (g.pa
                ? '<i class="fa fa-level-up" aria-hidden="true"></i><span class="pp-sr">' + h(L.parent) + ': </span><a href="' + h(g.pa.u) + '" data-pp-aside data-pp-subject="' + h(g.pa.s) + '"><span class="k">' + h(g.pa.k) + '</span>' + h(g.pa.s) + '</a>'
                : '<span>' + h(L.no_parent) + '</span>') + '<span class="c">' + g.rows.length + '</span></div>' + g.rows.map(rowHtml).join('');
        }).join('');
    }
    function section(cls, title, day, rows, emptyText) {
        return '<section class="pp-my-sec ' + cls + '"' + (day ? ' data-day="' + h(day) + '"' : '') + '>' +
            '<div class="pp-my-sh">' + h(title) + ' <span class="c">' + rows.length + '</span></div>' +
            (rows.length ? rowsHtml(rows) : (emptyText ? '<div class="pp-my-none">' + h(emptyText) + '</div>' : '')) + '</section>';
    }
    function draw() {
        var html = '';
        var rows = B.rows;
        if (B.view === 'inbox') {
            html = rows.length ? '<section class="pp-my-sec">' + rowsHtml(rows) + '</section>'
                : '<div class="pp-my-none" style="padding:14px 16px">' + h(L.empty_inbox) + '</div>';
        } else {
            var late = rows.filter(function (r) { return r.due && r.due < B.today; });
            if (late.length) { html += section('late', L.overdue, null, late, ''); }
            var any = late.length > 0;
            B.days.forEach(function (day) {
                var on = rows.filter(function (r) { return r.due === day; });
                any = any || on.length > 0;
                html += section(day === B.today ? 'today' : '', dayTitle(day), day, on, '—');
            });
            if (!any) { html += '<div class="pp-my-none" style="padding:10px 16px">' + h(B.view === 'today' ? L.empty_today : L.empty_upcoming) + '</div>'; }
        }
        if (rows.length >= B.limit) { html += '<div class="pp-my-more">' + h(L.more.replace(':n', B.limit)) + '</div>'; }
        body.innerHTML = html;
        if (bypaBtn) {
            bypaBtn.classList.toggle('on', byPa);
            bypaBtn.setAttribute('aria-pressed', byPa ? 'true' : 'false');
        }
    }
    if (bypaBtn) {
        bypaBtn.addEventListener('click', function () { byPa = !byPa; paSave(byPa); draw(); });
    }
    function rowOf(id) {
        for (var i = 0; i < B.rows.length; i++) { if (String(B.rows[i].id) === String(id)) { return B.rows[i]; } }
        return null;
    }
    function errOf(j, fallback) {
        if (j && j.fields && typeof j.fields === 'object') {
            var t = Object.keys(j.fields).map(function (k) { return j.fields[k]; }).join(' ');
            if (t) { return t; }
        }
        return (j && j.message) || fallback;
    }
    // a new due date: the portal's own update of the issue (the right to edit it is asked there)
    function setDue(id, day) {
        var r = rowOf(id);
        if (!r || !day || r.due === day) { return; }
        var value = {};
        value[B.due_col] = day;
        fetch(B.patch_url + encodeURIComponent(id), {
            method: 'PATCH',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF },
            body: JSON.stringify({ value: value })
        }).then(function (res) {
            return res.json().then(function (j) { return { s: res.status, j: j }; }, function () { return { s: res.status, j: null }; });
        }, function () { return { s: 0, j: null }; }).then(function (x) {
            if (x.s === 200 && x.j && x.j.ok !== false) {
                r.due = day;
                r.late = day < B.today;
                if (B.view === 'today' && day > B.today || B.view === 'upcoming' && day > B.days[B.days.length - 1]) {
                    B.rows = B.rows.filter(function (o) { return o !== r; });
                }
                say(h(L.moved_date.replace(':date', dayTitle(day))) + ' — ' + h(r.subject), false);
            } else {
                say(h(errOf(x.j, L.date_failed)), true);
            }
            draw();
        });
    }

    body.addEventListener('dragstart', function (ev) {
        var row = ev.target.closest && ev.target.closest('.pp-my-row[draggable="true"]');
        if (!row) { return; }
        dragId = row.getAttribute('data-id');
        row.classList.add('dragging');
        try { ev.dataTransfer.setData('text/plain', dragId); ev.dataTransfer.effectAllowed = 'move'; } catch (e) { /* old browser */ }
    });
    body.addEventListener('dragend', function (ev) {
        var row = ev.target.closest && ev.target.closest('.pp-my-row');
        if (row) { row.classList.remove('dragging'); }
        body.querySelectorAll('.pp-my-sec.drop').forEach(function (s) { s.classList.remove('drop'); });
        dragId = null;
    });
    body.addEventListener('dragover', function (ev) {
        var sec = ev.target.closest && ev.target.closest('.pp-my-sec[data-day]');
        if (!sec || dragId === null) { return; }
        ev.preventDefault();
        body.querySelectorAll('.pp-my-sec.drop').forEach(function (s) { if (s !== sec) { s.classList.remove('drop'); } });
        sec.classList.add('drop');
    });
    body.addEventListener('drop', function (ev) {
        var sec = ev.target.closest && ev.target.closest('.pp-my-sec[data-day]');
        if (!sec || dragId === null) { return; }
        ev.preventDefault();
        sec.classList.remove('drop');
        setDue(dragId, sec.getAttribute('data-day'));
    });
    // on a phone (no dragging): the calendar button of the row
    body.addEventListener('change', function (ev) {
        var input = ev.target;
        if (!input || input.type !== 'date') { return; }
        var row = input.closest('.pp-my-row');
        if (row && /^\d{4}-\d{2}-\d{2}$/.test(input.value)) { setDue(row.getAttribute('data-id'), input.value); }
    });
    // the inbox: move to a project (the portal's own move: the status and the type follow)
    body.addEventListener('click', function (ev) {
        var b = ev.target.closest && ev.target.closest('.pp-my-row .mv:not(.go)');
        if (b) {
            var row = b.closest('.pp-my-row');
            var id = row.getAttribute('data-id');
            b.disabled = true;
            fetch(B.move_base + encodeURIComponent(id) + '/move', {
                credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) { return r.json(); }).then(function (j) {
                var list = (j && j.projects) || [];
                if (!list.length) { b.disabled = false; say(h(L.move_none), true); return; }
                var box = document.createElement('span');
                box.className = 'mvbox';
                box.innerHTML = '<select aria-label="' + h(L.move) + '">' + list.map(function (p) {
                    return '<option value="' + h(p.id) + '">' + h(p.name) + (p.key ? ' (' + h(p.key) + ')' : '') + '</option>';
                }).join('') + '</select><button type="button" class="mv go">' + h(L.move_go) + '</button>';
                b.replaceWith(box);
                box.querySelector('select').focus();
            }, function () { b.disabled = false; say(h(L.move_failed), true); });
            return;
        }
        var go = ev.target.closest && ev.target.closest('.pp-my-row .mvbox .go');
        if (!go) { return; }
        var row2 = go.closest('.pp-my-row');
        var id2 = row2.getAttribute('data-id');
        var to = row2.querySelector('.mvbox select').value;
        go.disabled = true;
        fetch(B.move_base + encodeURIComponent(id2) + '/move', {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF },
            body: 'project=' + encodeURIComponent(to)
        }).then(function (res) {
            return res.json().then(function (j) { return { s: res.status, j: j }; }, function () { return { s: res.status, j: null }; });
        }, function () { return { s: 0, j: null }; }).then(function (x) {
            if (x.s === 200 && x.j && x.j.ok) {
                var r = rowOf(id2);
                B.rows = B.rows.filter(function (o) { return o !== r; });
                say(h(x.j.message || '') + (x.j.url ? ' <a href="' + h(x.j.url) + '" style="text-decoration:underline">' + h(r ? r.subject : '') + '</a>' : ''), false);
                draw();
            } else {
                go.disabled = false;
                say(h(errOf(x.j, L.move_failed)), true);
            }
        });
    });
    // a quick add from this page: the list is read again
    document.addEventListener('pp-quick-added', function onAdded() {
        if (!document.body.contains(body)) { document.removeEventListener('pp-quick-added', onAdded); return; }
        location.reload();
    });
    draw();
})();
</script>
