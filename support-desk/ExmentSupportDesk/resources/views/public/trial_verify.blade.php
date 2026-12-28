@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($L = \App\Plugins\ExmentSupportDesk\Portal\Links::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card center">
    <div class="bigicon" aria-hidden="true"><svg class="ic"><use href="#i-mail"/></svg></div>
    <h1>{{ $T('portal.verify_title') }}</h1>
    @foreach($notes as [$word, $name])<p class="sub">{{ $name !== '' ? $name . ': ' : '' }}{{ $T('portal.' . $word) }}</p>@endforeach
    @if($quoteState !== '')<div class="hint" style="margin:14px 0;text-align:left"><svg class="ic" aria-hidden="true"><use href="#i-file"/></svg><span>{{ $T('portal.' . $quoteState) }}</span></div>@endif
    <p class="lead">{{ $T('portal.verify_lead', ['email' => $email, 'minutes' => $minutes]) }}</p>
    @if(session()->has('sd_otp_error'))<div class="err" role="alert" style="margin-top:14px;text-align:left"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>{{ session()->get('sd_otp_error') }}</div></div>@endif
    <form method="post" action="{{ $L::url($L::VERIFY, $token) }}" style="margin-top:18px">
        @csrf
        <label class="f" for="code">{{ $T('v_public_otp.code_6_digits') }}</label>
        <input type="text" id="code" class="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="8" required style="margin:0 auto;display:block">
        <div style="margin-top:18px"><button class="btn primary big" type="submit">{{ $T('portal.verify_send') }}</button></div>
    </form>
    <form method="post" action="{{ $L::url($L::VERIFY, $token) }}/send" style="margin-top:12px">@csrf<button class="btn" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-mail"/></svg>{{ $T('v_public_otp.send_the_code_again') }}</button></form>
</div>
@endsection
