@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($done = !empty($link) || $heading === \App\Plugins\ExmentSupportDesk\Lang::t('p_publiccontroller.received'))
@section('mainclass', 'narrow')
@section('content')
<div class="card center">
    <div class="bigicon {{ $done ? 'ok' : '' }}" aria-hidden="true"><svg class="ic"><use href="#{{ $done ? 'i-check' : (!empty($showMine) || $heading === $T('v_public_message.please_check_your_mail') ? 'i-mail' : 'i-info') }}"/></svg></div>
    <h1>{{ $heading }}</h1>
    <p class="lead">{{ $text }}</p>
    @if(!empty($warnPassword))<div class="warn" role="alert" style="margin-top:16px;text-align:left"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>{{ $T('v_public_message.the_content_seemed_to_include') }}</div></div>@endif
    @if(!empty($link) || !empty($showMine))
    <div class="actions" style="justify-content:center;margin-top:20px">
        @if(!empty($link))<a class="btn primary" href="{{ $link }}">{{ $T('v_public_message.see_the_progress') }}<svg class="ic" aria-hidden="true"><use href="#i-right"/></svg></a>@endif
        @if(!empty($showMine))<a class="btn" href="{{ $Its::publicUrl('mine') }}">{{ $T('v_public_message.my_requests') }}</a>@endif
    </div>
    @endif
    <p class="sub" style="margin:18px 0 0"><a href="{{ $Its::publicUrl() }}">{{ $T('v_public_message.back_to_the_portal_home') }}</a></p>
</div>
@endsection
