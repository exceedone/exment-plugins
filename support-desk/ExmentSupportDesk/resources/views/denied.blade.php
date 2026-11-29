@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@include($Its::view('_style'))
<div class="sd sd-narrow"><div class="sd-card sd-emptybox" role="alert">
    <i class="fa fa-lock" aria-hidden="true"></i>
    <h2 style="justify-content:center">{{ $T('v_denied.you_cannot_use_this_screen') }}</h2>
    <p>{{ $T('v_denied.only_system_administrators_can_set') }}@if(!$Its::isInstalled()) {{ $T('v_denied.it_has_not_been_set') }}@endif</p>
</div></div>
