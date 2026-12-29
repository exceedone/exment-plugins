@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($L = \App\Plugins\ExmentSupportDesk\Portal\Links::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card center">
    <div class="bigicon" aria-hidden="true"><svg class="ic"><use href="#i-file"/></svg></div>
    <h1>{{ $T('portal.ready_' . $doc) }}</h1>
    <p class="lead">{{ $T('portal.claim_lead', ['email' => $email]) }}</p>
    <form method="post" action="{{ $L::url($L::CLAIM, $token) }}" style="margin-top:18px">@csrf<button class="btn primary big" type="submit">{{ $T('portal.claim_send') }}</button></form>
</div>
@endsection
