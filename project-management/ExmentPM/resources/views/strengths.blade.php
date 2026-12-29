{{-- What each person finished by work type, and the issues without an assignee one by one: PortalStrengthsTrait@strengths --}}
@php
    use App\Plugins\ExmentPM\PortalDefinition;

    $texts = (array) PortalDefinition::trans('strengths');
@endphp
<style>
.pp-st{--g-line:#dfe5ea;--g-text:#33434f;--g-mute:#5f6e7a;--g-accent:var(--exm-ui-accent,#2f8f76);--g-red:#c0362c;--g-box:#fff;--g-soft:#f0f3f5;color:var(--g-text);}
.pp-st .pp-s-wrap{padding:12px 16px;}
.pp-st h3{margin:4px 0 2px;font-size:18px;}
.pp-st h4{margin:0 0 8px;font-size:15px;font-weight:700;}
.pp-st .note{margin:0 0 10px;font-size:12.5px;color:var(--g-mute);}
.pp-st .pp-s-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px;}
.pp-st .pp-s-seg{display:inline-flex;border:1px solid var(--g-line);border-radius:5px;overflow:hidden;}
.pp-st .pp-s-seg button{border:0;background:var(--g-box);color:inherit;padding:6px 14px;font-size:13px;min-height:34px;cursor:pointer;}
.pp-st .pp-s-seg button + button{border-left:1px solid var(--g-line);}
.pp-st .pp-s-seg button[aria-pressed=true]{background:var(--g-accent);color:#fff;font-weight:700;}
.pp-st select{border:1px solid var(--g-line);border-radius:5px;padding:4px 6px;font-size:13px;min-height:34px;background:var(--g-box);color:inherit;}
.pp-st .pp-s-box{background:var(--g-box);border:1px solid var(--g-line);border-radius:7px;padding:14px;margin-bottom:12px;}
.pp-st .pp-s-scroll{overflow-x:auto;}
.pp-st table{border-collapse:separate;border-spacing:2px;font-size:12.5px;}
.pp-st th{padding:6px;font-weight:700;color:var(--g-mute);text-align:center;max-width:130px;overflow-wrap:anywhere;vertical-align:bottom;}
.pp-st tbody th{position:sticky;left:0;z-index:1;background:var(--g-box);color:var(--g-text);text-align:left;min-width:96px;vertical-align:middle;}
.pp-st td{padding:0;text-align:center;min-width:92px;}
.pp-st td button,.pp-st td a{display:block;width:100%;min-height:46px;border:0;border-radius:4px;padding:5px 4px;background:var(--g-soft);color:var(--g-mute);font-size:12px;line-height:1.35;cursor:pointer;text-decoration:none;}
.pp-st td b{display:block;font-size:14px;}
.pp-st td .l1{background:#dcebf7;color:#17324a;}
.pp-st td .l2{background:#b5d3ec;color:#12293d;}
.pp-st td .l3{background:#6fa6d1;color:#0b1d2c;}
.pp-st td .l4{background:#23608f;color:#fff;}
.pp-st td a.late b{color:var(--g-red);}
.pp-st button:focus-visible,.pp-st a:focus-visible{outline:3px solid #e39b1f;outline-offset:1px;}
.pp-st .key{display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:8px;font-size:12px;color:var(--g-mute);}
.pp-st .key i{display:inline-block;width:16px;height:12px;border-radius:2px;margin-right:4px;vertical-align:-1px;}
.pp-st dl{display:grid;grid-template-columns:auto 1fr;gap:4px 16px;margin:0 0 12px;font-size:13px;}
.pp-st dt{font-weight:400;color:var(--g-mute);}
.pp-st dd{margin:0;}
.pp-st ul{list-style:none;margin:0;padding:0;font-size:13px;}
.pp-st li{padding:6px 0;border-top:1px solid var(--g-line);overflow-wrap:anywhere;}
.pp-st li .m{color:var(--g-mute);margin-left:8px;font-size:12px;}
.pp-st li .late{color:var(--g-red);}
.pp-st .ask{border-left:4px solid var(--g-accent);padding:4px 0 4px 14px;margin-top:12px;}
.pp-st .ask .q{margin:0;font-size:18px;font-weight:700;}
.pp-st .ask .w{margin:2px 0 12px;}
.pp-st .b{display:flex;flex-wrap:wrap;gap:8px;align-items:center;}
.pp-st .btn1{min-width:110px;min-height:44px;padding:6px 18px;border:1px solid #8a97a3;border-radius:6px;background:var(--g-box);color:inherit;font-weight:700;cursor:pointer;}
.pp-st .btn1.yes{background:var(--g-accent);border-color:var(--g-accent);color:#fff;}
.pp-st .chip1{min-height:36px;padding:4px 12px;border:1px solid var(--g-line);border-radius:18px;background:var(--g-box);color:inherit;font-size:13px;cursor:pointer;}
.pp-st button:disabled{opacity:.55;cursor:default;}
@media (max-width:767px){.pp-st .pp-s-wrap{padding:8px;}.pp-st .pp-s-seg button,.pp-st select,.pp-st .chip1{min-height:44px;}.pp-st select{font-size:16px;}}
</style>

<div class="pp-st">
    @include(PortalDefinition::view('_topbar'))
    <div class="pp-s-wrap">
        <h3><i class="fa fa-th"></i> {{ $texts['title'] }}</h3>
        <p class="note">{{ $texts['purpose'] }}</p>
        <div class="pp-s-bar" id="pp-s-bar"></div>
        <div id="pp-s-main" aria-live="polite"></div>
        <div id="pp-s-more"></div>
    </div>
</div>

<script type="application/json" id="pp-s-boot">{!! json_encode(['boot' => $boot, 'L' => $texts], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
<script>
(function () {
    'use strict';
    var bootEl = document.getElementById('pp-s-boot');
    var bar = document.getElementById('pp-s-bar');
    var main = document.getElementById('pp-s-main');
    var more = document.getElementById('pp-s-more');
    if (!bootEl || !bar || !main || !more || bar.getAttribute('data-booted')) { return; }
    bar.setAttribute('data-booted', '1');
    var B = JSON.parse(bootEl.textContent), D = B.boot, L = B.L;
    var S = { view: 'me', days: D.period, skip: [], log: [], asked: false, q: null, hasGap: false };
    var seq = 0;
    var busy = false;

    function alive() { return document.getElementById('pp-s-bar') === bar; }
    function t(key, map) {
        var s = String(L[key] || '');
        Object.keys(map || {}).forEach(function (k) { s = s.split(':' + k).join(String(map[k])); });
        return s;
    }
    function el(tag, cls, text) {
        var e = document.createElement(tag);
        if (cls) { e.className = cls; }
        if (text !== undefined && text !== null) { e.textContent = String(text); }
        return e;
    }
    function button(cls, text, run) {
        var b = el('button', cls, text);
        b.type = 'button';
        b.addEventListener('click', run);
        return b;
    }
    // the shade of a cell: the share in time, in four steps; '' while it is not known
    function shade(share) { return share === null || share === undefined ? '' : (share >= 90 ? 'l4' : (share >= 75 ? 'l3' : (share >= 60 ? 'l2' : 'l1'))); }
    function signed(n) { return (n > 0 ? '+' : '') + n + '%'; }
    // http(s) and addresses of this site only: a link is never a script
    function link(url, text) {
        var a = el('a', '', text);
        if (/^(https?:\/\/|\/)/.test(String(url))) { a.href = url; }
        return a;
    }
    function get(url, done, fail) {
        var mine = ++seq;
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' }, credentials: 'same-origin' }).then(function (r) {
            if (!r.ok) { throw new Error(String(r.status)); }
            return r.json();
        }).then(function (j) {
            if (!alive() || mine !== seq) { return; }
            if (j.counting) {
                // the first time on a site: the history is read, a part each time it is asked
                say(t('counting'));
                setTimeout(function () { if (alive() && mine === seq) { get(url, done, fail); } }, 1500);
                return;
            }
            done(j);
        }).catch(function () { if (alive() && mine === seq) { (fail || function () { say(t('fail')); })(); } });
    }
    function say(text) { main.textContent = ''; main.appendChild(el('p', 'note', text)); }

    function drawBar() {
        bar.textContent = '';
        var seg = el('span', 'pp-s-seg');
        seg.setAttribute('role', 'group');
        [['me', 'tab_me'], ['members', 'tab_members'], ['queue', 'tab_queue']].forEach(function (v) {
            if (v[0] !== 'me' && !D.manages) { return; }
            var b = button('', t(v[1]), function () { S.view = v[0]; S.asked = false; load(); });
            b.setAttribute('aria-pressed', S.view === v[0] ? 'true' : 'false');
            seg.appendChild(b);
        });
        bar.appendChild(seg);
        if (S.view !== 'queue') {
            var sel = el('select');
            sel.setAttribute('aria-label', t('period'));
            D.periods.forEach(function (n) {
                var o = el('option', '', t('period_n', { n: n }));
                o.value = String(n);
                o.selected = Number(n) === Number(S.days);
                sel.appendChild(o);
            });
            sel.addEventListener('change', function () { S.days = Number(sel.value); load(); });
            bar.appendChild(sel);
        }
    }
    function load() {
        if (history.replaceState) { history.replaceState(history.state, '', location.pathname + '?view=' + S.view + '&days=' + S.days); }
        drawBar();
        more.textContent = '';
        say(t('loading'));
        if (S.view === 'queue') { queue(); return; }
        get(D.data_url + '?who=' + S.view + '&days=' + S.days, table);
    }

    /* ---- people x work types ---- */
    function cell(person, kind, numbers) {
        if (!numbers || !numbers.ends) { return el('td'); }
        var b = button(shade(numbers.on_time), '', function () { detail(person, kind, numbers); });
        b.appendChild(el('b', '', t('n', { n: numbers.n })));
        b.appendChild(document.createTextNode(numbers.on_time === null ? t('unknown') : numbers.on_time + '%'));
        b.setAttribute('aria-label', person.n + ', ' + kind.l + ': ' + t('n', { n: numbers.n }) + ', ' + t('col_on_time') + ' ' + (numbers.on_time === null ? t('unknown') : numbers.on_time + '%'));
        var td = el('td');
        td.appendChild(b);
        return td;
    }
    function table(j) {
        main.textContent = '';
        var box = el('div', 'pp-s-box');
        main.appendChild(box);
        S.hasGap = !!j.has_gap;
        if (!j.kinds.length) { box.appendChild(el('p', 'note', t('none'))); }
        else { box.appendChild(el('p', 'note', t('help'))); }
        // most finished issues have no category: their work type is only the issue type
        if (j.by_type) { box.appendChild(el('p', 'note pp-s-cat', t('kinds_hint'))); }
        var tb = el('table'), head = el('tr');
        var all = { k: '', l: t('all') };
        // what they have to do now, next to the name: it decides more than the work done before
        [t('person'), t('open'), t('late')].concat(j.kinds.map(function (k) { return k.l; }), [all.l]).forEach(function (x) {
            var th = el('th', '', x);
            th.setAttribute('scope', 'col');
            head.appendChild(th);
        });
        tb.appendChild(el('thead')).appendChild(head);
        var body = tb.appendChild(el('tbody'));
        j.people.forEach(function (p) {
            var tr = el('tr'), th = el('th', '', p.n);
            th.setAttribute('scope', 'row');
            tr.appendChild(th);
            [['open', ''], ['late', '&due=overdue']].forEach(function (w) {
                var a = el('a', w[0] === 'late' && p.late > 0 ? 'late' : '');
                a.href = D.open_url + '?as=' + encodeURIComponent(p.id) + w[1];
                a.appendChild(el('b', '', p[w[0]]));
                a.setAttribute('aria-label', p.n + ', ' + t(w[0]) + ': ' + p[w[0]]);
                tr.appendChild(el('td')).appendChild(a);
            });
            j.kinds.forEach(function (k, n) { tr.appendChild(cell(p, k, p.cells[n])); });
            tr.appendChild(cell(p, all, p.all));
            body.appendChild(tr);
        });
        box.appendChild(el('div', 'pp-s-scroll')).appendChild(tb);
        if (j.more > 0) { box.appendChild(el('p', 'note', t('more_kinds', { n: j.more }))); }
        var key = el('div', 'key');
        key.appendChild(el('span', '', t('legend')));
        [['#dcebf7', '0-59%'], ['#b5d3ec', '60-74%'], ['#6fa6d1', '75-89%'], ['#23608f', '90-100%'], ['#f0f3f5', t('legend_unknown')]].forEach(function (c) {
            var s = el('span'), i = el('i');
            i.style.background = c[0];
            s.appendChild(i);
            s.appendChild(document.createTextNode(c[1]));
            key.appendChild(s);
        });
        box.appendChild(key);
    }
    // the numbers of a cell, each with how many it was counted from, and its issues; the gap to the
    // estimate only on a site where somebody has enough issues with hours (has_gap)
    function detail(person, kind, numbers) {
        more.textContent = '';
        var box = el('div', 'pp-s-box'), dl = el('dl');
        box.appendChild(el('h4', '', person.n + ' / ' + kind.l));
        [['col_done', t('n', { n: numbers.n }), null], ['col_on_time', numbers.on_time === null ? null : numbers.on_time + '%', numbers.due_n],
            ['col_gap', numbers.gap === null ? null : signed(numbers.gap), numbers.gap_n], ['col_reopened', numbers.reopened === null ? null : numbers.reopened + '%', numbers.ends]].filter(function (r) {
            return r[0] !== 'col_gap' || S.hasGap;
        }).forEach(function (r) {
            dl.appendChild(el('dt', '', t(r[0])));
            dl.appendChild(el('dd', '', (r[1] === null ? t('unknown') : r[1]) + (r[2] === null ? '' : ' (' + t('from_n', { n: r[2] }) + ')')));
        });
        box.appendChild(dl);
        box.appendChild(el('h4', '', t('issues')));
        var ul = box.appendChild(el('ul'));
        ul.appendChild(el('li', '', t('loading')));
        more.appendChild(box);
        if (box.scrollIntoView) { box.scrollIntoView({ block: 'nearest' }); }
        get(D.issues_url + '?who=' + S.view + '&days=' + S.days + '&user=' + encodeURIComponent(person.id) + '&kind=' + encodeURIComponent(kind.k), function (j) {
            ul.textContent = '';
            if (!j.issues.length) { ul.appendChild(el('li', '', t('no_issues'))); }
            j.issues.forEach(function (i) {
                var li = el('li');
                li.appendChild(link(i.url, i.key + ' ' + i.subject));
                li.appendChild(el('span', 'm', i.project));
                li.appendChild(el('span', 'm' + (i.on_time === false ? ' late' : ''), t('finished_on') + ' ' + i.done + (i.due ? ' / ' + t('due') + ' ' + i.due : '')));
                ul.appendChild(li);
            });
            if (j.issues.length >= j.max) { ul.appendChild(el('li', 'note', t('issues_max', { n: j.max }))); }
        }, function () { ul.textContent = ''; ul.appendChild(el('li', '', t('fail'))); });
    }

    /* ---- the issues without an assignee, one by one ---- */
    function queue() { get(D.queue_url + '?skip=' + S.skip.join(','), function (j) { S.q = j; S.asked = false; drawQueue(); }); }
    function log(text) { S.log.unshift(text); S.log = S.log.slice(0, 30); }
    function drawQueue() {
        var j = S.q;
        main.textContent = '';
        var box = main.appendChild(el('div', 'pp-s-box'));
        if (!j.issue) { box.appendChild(el('p', 'note', t('queue_empty'))); }
        else {
            box.appendChild(el('p', 'note', t('left', { n: j.left }) + '　' + t('keys')));
            box.appendChild(el('h4')).appendChild(link(j.issue.url, j.issue.key + ' ' + j.issue.subject));
            box.appendChild(el('p', 'note', [j.issue.project, j.issue.kinds.join(', '), j.issue.priority ? t('priority') + ': ' + j.issue.priority : '', j.issue.due ? t('due') + ': ' + j.issue.due : ''].filter(Boolean).join(' / ')));
            var p = j.proposal, row = el('div', 'b');
            if (p) {
                var ask = box.appendChild(el('div', 'ask'));
                ask.appendChild(el('p', 'q', t('ask', { name: p.name })));
                ask.appendChild(el('p', 'w', p.why.join(' / ')));
                ask.appendChild(row);
                if (S.asked) {
                    row.appendChild(el('span', '', t('why_no')));
                    D.reasons.forEach(function (r) { row.appendChild(button('chip1', t('reason_' + r), function () { answer('no', r); })); });
                    row.appendChild(button('chip1', t('no_reason'), function () { answer('no', null); }));
                } else {
                    row.appendChild(button('btn1 yes', t('yes'), function () { answer('yes'); }));
                    row.appendChild(button('btn1', t('no'), function () { S.asked = true; drawQueue(); }));
                    row.appendChild(button('chip1', t('skip'), skip));
                }
            } else {
                box.appendChild(el('p', '', t('nobody')));
                box.appendChild(row);
                row.appendChild(button('chip1', t('skip'), skip));
            }
            row.querySelector('button').focus();
        }
        if (S.log.length) {
            var done = main.appendChild(el('div', 'pp-s-box'));
            done.appendChild(el('h4', '', t('log')));
            var ul = done.appendChild(el('ul'));
            S.log.forEach(function (x) { ul.appendChild(el('li', '', x)); });
        }
    }
    function skip() {
        if (busy || !S.q || !S.q.issue) { return; }
        S.skip.push(S.q.issue.id);
        log(S.q.issue.key + ': ' + t('skipped'));
        queue();
    }
    function answer(what, reason) {
        var j = S.q;
        if (busy || !j || !j.issue || !j.proposal) { return; }
        busy = true;
        main.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        fetch(D.base_url + '/' + j.issue.project_id + '/issue/' + j.issue.id + '/proposal', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': D.csrf },
            body: JSON.stringify({ answer: what, user: j.proposal.user, reason: reason || null, updated_at: j.proposal.updated_at })
        }).then(function (r) { return r.json().catch(function () { return {}; }); }).then(function (r) {
            busy = false;
            if (!alive() || S.q !== j) { return; }
            if (!r.ok) {
                // changed by somebody else in between, or refused: said, and the queue read again
                log(j.issue.key + ': ' + (typeof r.message === 'string' && r.message ? r.message : t('fail')));
                if (what === 'yes') { S.skip.push(j.issue.id); }
                queue();
                return;
            }
            if (r.assigned) { log(j.issue.key + ': ' + t('assigned', { name: r.assigned.n })); queue(); return; }
            j.proposal = r.proposal || null;
            S.asked = false;
            drawQueue();
        }).catch(function () { busy = false; if (alive()) { say(t('fail')); } });
    }
    document.addEventListener('keydown', function onKey(ev) {
        if (!alive()) { document.removeEventListener('keydown', onKey); return; }
        if (S.view !== 'queue' || !S.q || !S.q.issue || ev.ctrlKey || ev.metaKey || ev.altKey || ev.isComposing) { return; }
        if (/^(input|textarea|select)$/i.test((ev.target && ev.target.tagName) || '') || (ev.target && ev.target.isContentEditable)) { return; }
        var k = String(ev.key).toLowerCase();
        if (k === 's') { ev.preventDefault(); skip(); return; }
        if (!S.q.proposal || S.asked || busy) { return; }
        if (k === 'y') { ev.preventDefault(); answer('yes'); }
        if (k === 'n') { ev.preventDefault(); S.asked = true; drawQueue(); }
    });

    var asked = new URLSearchParams(location.search);
    if (D.manages && ['members', 'queue'].indexOf(asked.get('view')) >= 0) { S.view = asked.get('view'); }
    if (D.periods.indexOf(Number(asked.get('days'))) >= 0) { S.days = Number(asked.get('days')); }
    load();
    window.ppStrengths = { shade: shade, state: S, load: load };
}());
</script>
