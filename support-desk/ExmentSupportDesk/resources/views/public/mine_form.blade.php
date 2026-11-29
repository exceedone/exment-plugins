@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card">
    <div class="bigicon" aria-hidden="true"><svg class="ic"><use href="#i-mail"/></svg></div>
    <h1 class="center">{{ $T('v_public_mine_form.my_requests') }}</h1>
    <p class="lead center">{{ $T('v_public_mine_form.enter_the_mail_address_you') }}</p>
    <form method="post" action="{{ $Its::publicUrl('mine') }}" style="margin-top:20px">
        @csrf
        <label class="f" for="email">{{ $T('v_public_mine_form.mail_address') }}</label>
        <input type="email" id="email" name="email" required maxlength="200" autocomplete="email" placeholder="you@example.co.jp">
        <div style="margin-top:18px"><button class="btn primary big" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-send"/></svg>{{ $T('v_public_mine_form.send_the_link') }}</button></div>
    </form>
</div>
@endsection
