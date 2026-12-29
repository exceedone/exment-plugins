@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('top', '1')
@section('content')
<section class="hero">
    <h1>{{ $title }}</h1>
    <p style="white-space:pre-wrap">{{ $message }}</p>
    <form method="get" action="{{ $Its::publicUrl('faq') }}" class="search big" role="search">
        <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
        <input type="text" name="q" placeholder="{{ $T('v_public_home.tell_us_the_trouble_and_2') }}" aria-label="{{ $T('v_public_home.tell_us_the_trouble_and') }}">
        <button class="btn" type="submit">{{ $T('v_public_home.search') }}</button>
    </form>
</section>
<div class="tiles">
    @if(\App\Plugins\ExmentSupportDesk\Portal\PortalController::open())
    @foreach([['inquiry', 'i-help'], ['quote', 'i-list'], ['trial', 'i-shield']] as [$path, $icon])
    <a class="tile{{ $loop->first ? ' primary' : '' }}" href="{{ $Its::publicUrl($path) }}"><span class="i" aria-hidden="true"><svg class="ic l"><use href="#{{ $icon }}"/></svg></span><span><b>{{ $T('portal.' . $path . '_title') }}</b><small>{{ $T('portal.' . $path . '_short') }}</small></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
    @endforeach
    @else
    <a class="tile primary" href="{{ $Its::publicUrl('request') }}"><span class="i" aria-hidden="true"><svg class="ic l"><use href="#i-pencil"/></svg></span><span><b>{{ $T('v_public_home.send_a_request_or_question') }}</b><small>{{ $T('v_public_home.no_login_needed') }}</small></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
    @endif
    <a class="tile" href="{{ $Its::publicUrl('mine') }}"><span class="i" aria-hidden="true"><svg class="ic l"><use href="#i-list"/></svg></span><span><b>{{ $T('v_public_home.see_the_progress_of_my') }}</b><small>{{ $T('v_public_home.only_your_mail_address_is') }}</small></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
</div>
@if(!empty($popular))
<div class="card list">
    <h2><svg class="ic" aria-hidden="true"><use href="#i-help"/></svg>{{ $T('v_public_home.faq') }}</h2>
    @foreach($popular as $k)
    <a class="item" href="{{ $Its::publicUrl('faq', (string) $k->id) }}"><span class="q" aria-hidden="true">Q</span><span class="m"><b>{{ \App\Plugins\ExmentSupportDesk\EncryptedText::of($k)['title'] ?? '' }}</b></span><svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>
    @endforeach
</div>
@endif
@endsection
