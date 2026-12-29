@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($wd = explode(',', $A::trans('weekdays')))
@php($in = $row['punch_in'] !== '' || $row['start'] !== '')
@php($out = $row['punch_out'] !== '')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $A::trans('m_title') }} | {{ $A::trans('title') }}</title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:-apple-system,"Hiragino Sans","Yu Gothic UI",sans-serif;background:#f3f4f6;color:#111827}
.wrap{max-width:440px;margin:0 auto;padding:20px 18px 32px;min-height:100vh;display:flex;flex-direction:column}
.top{display:flex;justify-content:space-between;align-items:center;font-size:14px;color:#6b7280}
.date{text-align:center;margin-top:22px;font-size:17px}
.clock{text-align:center;font-size:56px;font-weight:700;letter-spacing:2px;font-variant-numeric:tabular-nums;margin:4px 0 18px}
.msg{border-radius:10px;padding:12px 14px;margin-bottom:14px;font-size:15px}
.msg.ok{background:#dcfce7;color:#166534}.msg.ng{background:#fee2e2;color:#991b1b}
.big{display:block;width:100%;border:0;border-radius:22px;padding:34px 0;font-size:30px;font-weight:700;color:#fff;cursor:pointer;box-shadow:0 4px 12px rgba(0,0,0,.15)}
.big.in{background:#2563eb}.big.out{background:#ea580c}.big:disabled{background:#9ca3af;box-shadow:none;cursor:default}
.sub{display:block;width:100%;margin-top:12px;background:#fff;border:1px solid #d1d5db;border-radius:14px;padding:14px 0;font-size:16px;color:#374151}
.times{display:flex;gap:10px;margin-top:18px}
.times div{flex:1;background:#fff;border-radius:14px;padding:12px;text-align:center}
.times small{display:block;color:#6b7280;font-size:13px}.times b{font-size:24px;font-variant-numeric:tabular-nums}
.place{margin-top:16px;font-size:13px;color:#6b7280;text-align:center}
.sum{margin-top:auto;padding-top:22px}.sum h2{font-size:14px;color:#6b7280;font-weight:600;margin:0 0 8px}
.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}.grid div{background:#fff;border-radius:12px;padding:10px 6px;text-align:center}
.grid small{display:block;color:#6b7280;font-size:12px}.grid b{font-size:19px;font-variant-numeric:tabular-nums}
.foot{padding-top:18px;text-align:center}.foot a{color:#2563eb;font-size:15px}
</style>
</head>
<body>
<div class="wrap">
    <div class="top"><span>{{ $A::trans('title') }}</span><span>{{ $name }}</span></div>
    <div class="date">{{ intval(substr($today, 5, 2)) }}月{{ intval(substr($today, 8, 2)) }}日（{{ $wd[$row['weekday']] }}）@if($row['holiday']) {{ $row['holiday'] }}@endif</div>
    <div class="clock" id="clock">{{ now()->format('H:i') }}</div>

    @if($flash)<div class="msg ok" role="status">{{ $flash }}</div>@endif
    @if($flashError)<div class="msg ng" role="alert">{{ $flashError }}</div>@endif

    @if(!empty($forgotten))<div class="msg ng" role="alert">{{ $A::trans('forgotten', ['date' => intval(substr($forgotten, 5, 2)) . '/' . intval(substr($forgotten, 8, 2))]) }}</div>@endif

    <form method="post" action="{{ $A::url('punch') }}" id="punch">
        @csrf
        <input type="hidden" name="from" value="mobile">
        <input type="hidden" name="lat"><input type="hidden" name="lng"><input type="hidden" name="accuracy">
        @if($row['locked'])
            <button type="button" class="big" disabled>{{ $A::trans('m_locked') }}</button>
        @elseif(!$in)
            <button type="submit" name="type" value="in" class="big in">{{ $A::trans('m_in') }}</button>
        @elseif(!$out)
            <button type="submit" name="type" value="out" class="big out">{{ $A::trans('m_out') }}</button>
        @else
            <button type="button" class="big" disabled>{{ $A::trans('m_done') }}</button>
            <button type="submit" name="type" value="out" class="sub">{{ $A::trans('m_out_again') }}</button>
        @endif
    </form>

    <div class="times">
        <div><small>{{ $A::trans('m_in') }}</small><b>{{ $row['punch_in'] !== '' ? $row['punch_in'] : ($row['start'] !== '' ? $row['start'] : '--:--') }}</b></div>
        <div><small>{{ $A::trans('m_out') }}</small><b>{{ $row['punch_out'] !== '' ? $row['punch_out'] : '--:--' }}</b></div>
    </div>
    <div class="place" id="place">{{ $A::trans('m_place_on') }}</div>

    @php($C = \App\Plugins\ExmentAttendance\Calc::class)
    <section class="sum" aria-label="{{ $A::trans('m_month', ['m' => intval(substr($today, 5, 2))]) }}">
        <h2>{{ $A::trans('m_month', ['m' => intval(substr($today, 5, 2))]) }}</h2>
        <div class="grid">
            <div><small>{{ $A::trans('t.days') }}</small><b>{{ $totals['days'] }}</b></div>
            <div><small>{{ $A::trans('t.work') }}</small><b>{{ $C::hm($totals['work']) ?: '0:00' }}</b></div>
            <div><small>{{ $A::trans('t.overtime') }}</small><b>{{ $C::hm($totals['overtime']) ?: '0:00' }}</b></div>
            <div><small>{{ $A::trans('t.night') }}</small><b>{{ $C::hm($totals['night']) ?: '0:00' }}</b></div>
            <div><small>{{ $A::trans('t.holiday') }}</small><b>{{ $C::hm($totals['holiday']) ?: '0:00' }}</b></div>
            <div><small>{{ $A::trans('t.paid') }}</small><b>{{ $totals['paid'] }}</b></div>
            <div><small>{{ $A::trans('t.transfer_off') }}</small><b>{{ $totals['transfer_off'] }}</b></div>
            <div><small>{{ $A::trans('t.comp_off') }}</small><b>{{ $totals['comp_off'] }}</b></div>
        </div>
    </section>

    <div class="foot"><a href="{{ $A::url() }}">{{ $A::trans('m_sheet') }}</a></div>
</div>
<script>
(function () {
    var clock = document.getElementById('clock');
    setInterval(function () { var d = new Date(); clock.textContent = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }, 1000);
    var form = document.getElementById('punch'), place = document.getElementById('place'), sent = false;
    var W = {wait: @json($A::trans('m_place_wait')), ok: @json($A::trans('m_place_ok')), ng: @json($A::trans('m_place_ng'))};
    form.addEventListener('submit', function (e) {
        if (sent) { return; }
        var btn = e.submitter;
        e.preventDefault();
        var go = function () {
            sent = true;
            if (btn) { var t = document.createElement('input'); t.type = 'hidden'; t.name = btn.name; t.value = btn.value; form.appendChild(t); btn.disabled = true; }
            form.submit();
        };
        // the place is a help, not a condition: without it (refused, no GPS, not HTTPS) the punch still goes
        if (!navigator.geolocation) { place.textContent = W.ng; return go(); }
        place.textContent = W.wait;
        navigator.geolocation.getCurrentPosition(function (p) {
            form.lat.value = p.coords.latitude; form.lng.value = p.coords.longitude; form.accuracy.value = Math.round(p.coords.accuracy);
            place.textContent = W.ok.replace(':m', Math.round(p.coords.accuracy)); go();
        }, function () { place.textContent = W.ng; go(); }, {enableHighAccuracy: true, timeout: 8000, maximumAge: 60000});
    });
})();
</script>
</body>
</html>
