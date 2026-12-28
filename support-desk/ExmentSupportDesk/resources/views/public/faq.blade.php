@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('content')
<div class="card">
    <h1>{{ $T('v_public_faq.faq') }}</h1>
    <form method="get" action="{{ $Its::publicUrl('faq') }}" class="search" role="search">
        <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
        <input type="text" name="q" value="{{ $q }}" placeholder="{{ $T('v_public_faq.tell_us_what_the_trouble') }}" aria-label="{{ $T('v_public_faq.tell_us_what_the_trouble') }}">
        <button class="btn primary" type="submit">{{ $T('v_public_faq.search') }}</button>
    </form>
</div>
<div class="card list">
    @if($q !== '')
        <h2>{{ $T('v_public_faq.x_3') }}{{ $q }}{{ $T('v_public_faq.answers') }}{{ count($results) }} {{ $T('v_public_faq.x_2') }}</h2>
        @forelse($results as $r)
        <a class="item" href="{{ $Its::publicUrl('faq', (string) $r['id']) }}"><span class="q" aria-hidden="true">Q</span><span class="m"><b>{{ $r['title'] }}</b><span class="sub">{{ $r['snippet'] }}</span></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
        @empty
        <div class="empty"><div class="i" aria-hidden="true"><svg class="ic l"><use href="#i-search"/></svg></div><p>{{ $T('v_public_faq.nothing_found') }}<a href="{{ $Its::publicUrl(\App\Plugins\ExmentSupportDesk\Portal\PortalController::askPath()) }}">{{ $T('v_public_faq.send_us_a_request_here') }}</a>{{ $T('v_public_faq.x') }}</p></div>
        @endforelse
    @else
        @forelse($popular as $k)
        <a class="item" href="{{ $Its::publicUrl('faq', (string) $k->id) }}"><span class="q" aria-hidden="true">Q</span><span class="m"><b>{{ \App\Plugins\ExmentSupportDesk\EncryptedText::of($k)['title'] ?? '' }}</b></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
        @empty
        <div class="empty"><p class="sub">{{ $T('v_public_faq.nothing_yet') }}</p></div>
        @endforelse
    @endif
</div>
@endsection
