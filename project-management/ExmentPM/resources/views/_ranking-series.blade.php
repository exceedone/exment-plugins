{{-- The ranking over time (ranking?v=ts, PortalRankingTrait::rankingSeries): drawn by the script below from the JSON block. --}}
<style>
.pp-rank .pp-ts{padding:12px 16px 16px;}
.pp-rank .pp-ts-bar{display:flex;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:10px;}
.pp-rank .pp-ts-bar button{padding:4px 12px;border:0;border-left:1px solid var(--d-line);background:#fff;color:inherit;cursor:pointer;}
.pp-rank .pp-ts-bar .pp-rk-seg button:first-child{border-left:0;}
.pp-rank .pp-ts-bar button.on{background:var(--d-accent);color:#fff;font-weight:700;}
.pp-rank .pp-ts-csv{margin-left:auto;padding:3px 10px;border:1px solid var(--d-line);border-radius:6px;}
.pp-rank .pp-ts-pick{display:flex;align-items:center;gap:10px;margin:0 0 8px;font-weight:700;}
.pp-rank .pp-ts-pick button{padding:2px 10px;border:1px solid var(--d-line);border-radius:6px;background:#fff;color:inherit;cursor:pointer;font-weight:400;}
.pp-rank .pp-ts-h{margin:14px 0 4px;font-size:12px;font-weight:700;color:var(--d-sub);}
.pp-rank .pp-ts svg{display:block;width:100%;height:auto;}
.pp-rank .pp-ts svg text{fill:var(--d-sub);font-size:11px;}
.pp-rank .pp-ts-legend{display:flex;flex-wrap:wrap;gap:4px 14px;margin:6px 0 0;}
.pp-rank .pp-ts-legend button{display:inline-flex;align-items:center;gap:6px;border:0;background:none;padding:2px 0;color:inherit;cursor:pointer;}
.pp-rank .pp-ts-legend i{display:inline-block;width:14px;height:3px;border-radius:2px;}
.pp-rank .pp-ts-table{width:100%;border-collapse:collapse;margin-top:14px;}
.pp-rank .pp-ts-table th{font-size:12px;color:var(--d-sub);font-weight:400;text-align:right;padding:4px 8px;border-bottom:1px solid var(--d-line);}
.pp-rank .pp-ts-table th:nth-child(2){text-align:left;}
.pp-rank .pp-ts-table td{padding:6px 8px;border-bottom:1px solid #eef2f5;text-align:right;white-space:nowrap;}
.pp-rank .pp-ts-table td.nm{text-align:left;white-space:normal;}
.pp-rank .pp-ts-table td.nm span.sw{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px;vertical-align:-1px;}
.pp-rank .pp-ts-table tr[data-pick]{cursor:pointer;}
.pp-rank .pp-ts-table tr[data-pick]:hover,.pp-rank .pp-ts-table tr.me{background:var(--bl-hover,var(--exm-ui-accent-soft,#f2f8f5));}
.pp-rank .pp-ts-table tr.on{outline:2px solid var(--d-accent);outline-offset:-2px;}
.pp-rank .pp-ts-table .up{color:var(--d-accent-d);font-weight:700;}
.pp-rank .pp-ts-table .down{color:#c0392b;font-weight:700;}
.pp-rank .pp-ts-table .same,.pp-rank .pp-ts-table .new{color:var(--d-sub);}
</style>

<div class="pp-ts" id="pp-ts">
    <div class="pp-ts-bar">
        <span class="pp-rk-seg">
            <button type="button" data-view="people">{{ $r('ts_people') }}</button>
            <button type="button" data-view="projects">{{ $r('ts_projects') }}</button>
        </span>
        <span class="pp-rk-seg">
            <button type="button" data-top="5">{{ $r('ts_top', ['n' => 5]) }}</button>
            <button type="button" data-top="8">{{ $r('ts_top', ['n' => 8]) }}</button>
        </span>
        <a class="pp-ts-csv" id="pp-ts-csv" data-nopjax download href="{{ $export_url }}"><i class="fa fa-download"></i> CSV</a>
    </div>
    <div class="pp-ts-pick" id="pp-ts-pick" style="display:none;"></div>
    <div id="pp-ts-line"></div>
    <div class="pp-ts-legend" id="pp-ts-legend"></div>
    <div class="pp-ts-h" id="pp-ts-bar-h">{{ $r('ts_total_bar') }}</div>
    <div id="pp-ts-bars"></div>
    <div id="pp-ts-table"></div>
</div>
<script type="application/json" id="pp-ts-boot">{!! json_encode(['boot' => array_merge($boot, ['export_url' => $export_url]), 'L' => $texts], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>
<script>
(function () {
    'use strict';
    // the categorical colours, in a fixed order: a line keeps the colour of its place in the
    // whole table, whatever number of lines is shown
    var PALETTE = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'];
    var GREY = '#8a97a3';

    function esc(s) {
        return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function color(c) { return /^#[0-9a-fA-F]{3,8}$/.test(String(c || '')) ? c : GREY; }
    function colorAt(i) { return i >= 0 && i < PALETTE.length ? PALETTE[i] : GREY; }

    // A scale of whole numbers for the largest value: about four steps of 1, 2 or 5 x 10^k.
    function niceScale(v) {
        v = Math.max(0, Number(v) || 0);
        if (v <= 4) { return { max: 4, step: 1 }; }
        var raw = v / 4;
        var p = Math.pow(10, Math.floor(Math.log(raw) / Math.LN10));
        var step = [1, 2, 5, 10].map(function (m) { return m * p; }).filter(function (s) { return s >= raw; })[0];
        step = Math.max(1, Math.round(step));
        return { max: Math.ceil(v / step) * step, step: step };
    }

    // compared with the periods before: up, down, same, or new (nothing before)
    function trend(row) {
        if (row.diff === 0) { return 'same'; }
        if (row.prev === 0) { return 'new'; }
        return row.diff > 0 ? 'up' : 'down';
    }
    function diffText(d) { return d > 0 ? '+' + d : (d < 0 ? '−' + (-d) : '±0'); }
    function arrow(t) { return t === 'up' || t === 'new' ? '▲' : (t === 'down' ? '▼' : '→'); }

    // the lines shown: the one picked alone, else the first `top` with something in the periods
    function shownRows(rows, top, picked) {
        var out = [];
        rows.forEach(function (r, i) {
            if (picked !== null ? r.id === picked : (r.total > 0 && out.length < top)) {
                out.push({ row: r, color: colorAt(i) });
            }
        });
        return out;
    }

    // every k-th label under the chart, so that they do not run into each other
    function labelEvery(n) { return Math.max(1, Math.ceil(n / 12)); }

    // PL: room for the numbers on the left (they end 6px before the plot); PR: half of the last
    // period label under the chart. Each period has a slot of its own and its point or bar is in the
    // middle of it, so the first bar does not cover the numbers (the 0 was hidden under it) and
    // the last does not run off the right edge; the line and the bars of a period stand in a line.
    var W = 760, PL = 44, PR = 20, PT = 10, PB = 24;
    function frame(labels, H, scale) {
        var n = Math.max(1, labels.length);
        var inner = W - PL - PR;
        var X = function (i) { return PL + (i + 0.5) * inner / n; };
        var Y = function (v) { return PT + (1 - v / scale.max) * (H - PT - PB); };
        var s = '';
        for (var t = 0; t <= scale.max; t += scale.step) {
            s += '<line x1="' + PL + '" x2="' + (W - PR) + '" y1="' + Y(t) + '" y2="' + Y(t) + '" stroke="#eef2f5"/>' +
                '<text x="' + (PL - 6) + '" y="' + (Y(t) + 4) + '" text-anchor="end">' + t + '</text>';
        }
        var every = labelEvery(n);
        labels.forEach(function (l, i) {
            if (i % every === 0 || i === n - 1) {
                s += '<text x="' + X(i) + '" y="' + (H - 6) + '" text-anchor="middle">' + esc(l) + '</text>';
            }
        });
        return { X: X, Y: Y, s: s, slot: inner / n };
    }

    function lineSvg(labels, lines) {
        var H = 260;
        var max = 0;
        lines.forEach(function (l) { l.row.pts.forEach(function (v) { max = Math.max(max, v); }); });
        var f = frame(labels, H, niceScale(max));
        var s = f.s;
        lines.forEach(function (l) {
            var d = l.row.pts.map(function (v, i) { return (i ? 'L' : 'M') + f.X(i).toFixed(1) + ' ' + f.Y(v).toFixed(1); }).join(' ');
            s += '<path d="' + d + '" fill="none" stroke="' + l.color + '" stroke-width="2" stroke-linejoin="round"/>';
            if (labels.length <= 40) {
                l.row.pts.forEach(function (v, i) {
                    s += '<circle cx="' + f.X(i).toFixed(1) + '" cy="' + f.Y(v).toFixed(1) + '" r="4" fill="' + l.color + '" stroke="#fff" stroke-width="2"/>';
                });
            }
        });
        // a hover target per period: its label and every line's value
        labels.forEach(function (lab, i) {
            var tip = lab + lines.map(function (l) { return '\n' + l.row.n + ': ' + l.row.pts[i]; }).join('');
            s += '<rect x="' + (f.X(i) - f.slot / 2).toFixed(1) + '" y="0" width="' + f.slot.toFixed(1) + '" height="' + H + '" fill="transparent"><title>' + esc(tip) + '</title></rect>';
        });
        return '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">' + s + '</svg>';
    }

    function barSvg(labels, values, fill) {
        var H = 160;
        var f = frame(labels, H, niceScale(Math.max.apply(null, values.concat([0]))));
        var s = f.s;
        var w = Math.max(2, Math.min(40, f.slot - 2));
        values.forEach(function (v, i) {
            var y = f.Y(v);
            var h = Math.max(0, f.Y(0) - y);
            s += '<rect x="' + (f.X(i) - w / 2).toFixed(1) + '" y="' + y.toFixed(1) + '" width="' + w.toFixed(1) + '" height="' + h.toFixed(1) + '" rx="2" style="fill:' + fill + '">' +
                '<title>' + esc(labels[i] + ': ' + v) + '</title></rect>';
        });
        return '<svg viewBox="0 0 ' + W + ' ' + H + '" role="img">' + s + '</svg>';
    }

    function tableHtml(rows, kind, picked, me, L) {
        var s = '<table class="pp-ts-table"><thead><tr><th>#</th><th>' + esc(kind === 'people' ? L.ts_col_name : L.project) + '</th><th>' +
            esc(L.ts_col_total) + '</th><th>' + esc(L.ts_col_prev) + '</th><th>' + esc(L.ts_col_diff) + '</th></tr></thead><tbody>';
        rows.forEach(function (r, i) {
            var t = trend(r);
            var cls = (picked === r.id ? 'on ' : '') + (kind === 'people' && r.id === me ? 'me' : '');
            s += '<tr data-pick="' + r.id + '" class="' + cls + '" title="' + esc(L.ts_pick) + '"><td>' + r.rank + '</td>' +
                '<td class="nm"><span class="sw" style="background:' + colorAt(i) + '"></span>' + esc(r.n) + '</td>' +
                '<td>' + r.total + '</td><td>' + r.prev + '</td>' +
                '<td class="' + t + '" title="' + esc(t === 'new' ? L.ts_new : (t === 'same' ? L.ts_same : '')) + '">' + arrow(t) + ' ' + diffText(r.diff) + '</td></tr>';
        });
        return s + '</tbody></table>';
    }

    // for the test (tools/test-pm-ranking-series.js)
    /** @type {any} */ (window).ppRankSeries = { niceScale: niceScale, trend: trend, diffText: diffText, shownRows: shownRows, labelEvery: labelEvery,
        lineSvg: lineSvg, barSvg: barSvg, tableHtml: tableHtml, esc: esc, colorAt: colorAt };

    var bootEl = document.getElementById('pp-ts-boot');
    var root = document.getElementById('pp-ts');
    if (!bootEl || !root) { return; }
    var B = JSON.parse(bootEl.textContent);
    var D = B.boot, L = B.L;
    var S = { view: 'people', top: 5, picked: null };
    var labels = D.buckets.map(function (b) { return b.l; });

    function draw() {
        var rows = S.view === 'people' ? D.people : D.projects;
        root.querySelectorAll('[data-view]').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-view') === S.view); });
        root.querySelectorAll('[data-top]').forEach(function (b) { b.classList.toggle('on', Number(b.getAttribute('data-top')) === S.top); });
        document.getElementById('pp-ts-csv').setAttribute('href', D.export_url + (S.view === 'projects' ? '&by=projects' : ''));
        var lines = shownRows(rows, S.top, S.picked);
        var pick = document.getElementById('pp-ts-pick');
        if (S.picked !== null && lines.length) {
            pick.style.display = '';
            pick.innerHTML = '<span class="sw" style="display:inline-block;width:12px;height:12px;border-radius:50%;background:' + lines[0].color + '"></span>' +
                esc(lines[0].row.n) + '<button type="button" data-back="1">' + esc(L.ts_back) + '</button>';
        } else {
            pick.style.display = 'none';
            pick.innerHTML = '';
        }
        if (!rows.length) {
            document.getElementById('pp-ts-line').innerHTML = '<div class="pp-rk-empty">' + esc(L.ts_empty) + '</div>';
            document.getElementById('pp-ts-legend').innerHTML = '';
            document.getElementById('pp-ts-bars').innerHTML = '';
            document.getElementById('pp-ts-bar-h').style.display = 'none';
            document.getElementById('pp-ts-table').innerHTML = '';
            return;
        }
        document.getElementById('pp-ts-line').innerHTML = lineSvg(labels, lines);
        document.getElementById('pp-ts-legend').innerHTML = lines.length < 2 ? '' : lines.map(function (l) {
            return '<button type="button" data-pick="' + l.row.id + '"><i style="background:' + l.color + '"></i>' + esc(l.row.n) + '</button>';
        }).join('');
        var barH = document.getElementById('pp-ts-bar-h');
        barH.style.display = '';
        barH.textContent = S.picked !== null && lines.length ? lines[0].row.n : L.ts_total_bar;
        document.getElementById('pp-ts-bars').innerHTML = S.picked !== null && lines.length
            ? barSvg(labels, lines[0].row.pts, lines[0].color)
            : barSvg(labels, D.totals, 'var(--d-accent)');
        document.getElementById('pp-ts-table').innerHTML = tableHtml(rows, S.view, S.picked, D.me, L);
    }

    root.addEventListener('click', function (ev) {
        var t = ev.target && ev.target.closest ? ev.target.closest('[data-view],[data-top],[data-pick],[data-back]') : null;
        if (!t) { return; }
        if (t.hasAttribute('data-view')) {
            S.view = t.getAttribute('data-view') === 'projects' ? 'projects' : 'people';
            S.picked = null;
        } else if (t.hasAttribute('data-top')) {
            S.top = Number(t.getAttribute('data-top')) || 5;
        } else if (t.hasAttribute('data-pick')) {
            var id = Number(t.getAttribute('data-pick'));
            S.picked = S.picked === id ? null : id;
        } else {
            S.picked = null;
        }
        draw();
    });
    draw();
})();
</script>
