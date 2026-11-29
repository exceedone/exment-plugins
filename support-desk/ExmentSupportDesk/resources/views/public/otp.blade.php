@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card center">
    <div class="bigicon" aria-hidden="true"><svg class="ic"><use href="#i-shield"/></svg></div>
    <h1>{{ $T('v_public_otp.verification_code') }}</h1>
    <p class="lead">{{ $T('v_public_otp.this_ticket_needs_a_check') }}{{ $email }} {{ $T('v_public_otp.will_get_a_6_digit') }}</p>
    @if(session()->has('sd_otp_error'))<div class="err" role="alert" style="margin-top:14px;text-align:left"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>{{ session()->get('sd_otp_error') }}</div></div>@endif
    @if($sent)
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'otp') }}" style="margin-top:18px">
        @csrf
        <label class="f" for="code">{{ $T('v_public_otp.code_6_digits') }}</label>
        <input type="text" id="code" class="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required style="margin:0 auto;display:block">
        <div style="margin-top:18px"><button class="btn primary big" type="submit">{{ $T('v_public_otp.open') }}</button></div>
    </form>
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'otp', 'send') }}" style="margin-top:12px">@csrf<button class="btn" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-mail"/></svg>{{ $T('v_public_otp.send_the_code_again') }}</button></form>
    @else
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'otp', 'send') }}" style="margin-top:18px">@csrf<button class="btn primary big" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-mail"/></svg>{{ $T('v_public_otp.send_the_code') }}</button></form>
    @endif
</div>
@endsection
