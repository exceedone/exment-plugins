@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card center">
    <div class="bigicon ok" aria-hidden="true"><svg class="ic"><use href="#i-file"/></svg></div>
    <h1>{{ $T(count($items) > 1 ? 'portal.ready_many' : 'portal.ready_' . $doc) }}</h1>
    <p class="lead">{{ $T('portal.ready_lead') }}</p>
    {{-- what was asked for and is not among the documents, before the buttons: it must not be missed --}}
    @foreach($notes as [$word, $name])@if($word !== 'inquiry_received')<div class="warn" role="alert" style="margin:16px 0 0;text-align:left"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>@if($name !== '')<b>{{ $T('portal.tab_trial') }}（{{ $name }}）</b><br>@endif{{ $T('portal.' . $word) }}@if($word === 'trial_once')<br>{{ $T('portal.trial_once_text') }}@endif</div></div>@endif @endforeach
    <div id="dl" style="margin:20px 0 10px;display:grid;grid-template-columns:minmax(0,1fr);gap:10px">
        @foreach($items as $n => $i)<a class="btn primary big" style="white-space:normal;box-sizing:border-box" href="{{ $Its::publicUrl('get', $token, 'file') }}{{ $n ? '?n=' . $n : '' }}">{{ count($items) > 1 || $notes ? $T('portal.name_' . $i['doc']) . '（' . $i['name'] . '）' : $T('portal.download') }}</a>@endforeach
    </div>
    @foreach($notes as [$word, $name])@if($word === 'inquiry_received')<p class="sub">{{ $name }}: {{ $T('portal.' . $word) }}</p>@endif @endforeach
    <p class="sub" id="left" data-seconds="{{ $seconds }}" role="timer">{{ $T('portal.time_left') }} <b>{{ sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60) }}</b></p>
    <p class="sub" id="over" hidden role="alert">{{ $T('portal.link_over_text') }}</p>
</div>
<script>
(function () {
    var left = document.getElementById('left'), end = Date.now() + Number(left.dataset.seconds) * 1000, b = left.querySelector('b');
    var timer = setInterval(function () {
        var s = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        b.textContent = Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2);
        if (s === 0) {
            clearInterval(timer);
            document.getElementById('dl').style.display = 'none';
            left.hidden = true;
            document.getElementById('over').hidden = false;
        }
    }, 500);
})();
</script>
@endsection
