@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@include($Its::view('_style'))
<div class="sd sd-narrow"><div class="sd-card sd-emptybox" role="alert">
    <i class="fa fa-toggle-off" aria-hidden="true"></i>
    @if(!empty($admin) && !empty($featureUrl))
    <h2 style="justify-content:center">{{ $T('v_feature_off.desk_is_off') }}</h2>
    <p>{{ $T('v_feature_off.turn_it_on_in_feature_management') }}</p>
    <p><a class="sd-btn primary" href="{{ $featureUrl }}"><i class="fa fa-toggle-on" aria-hidden="true"></i> {{ $T('v_feature_note.open_feature_management') }}</a></p>
    @else
    <h2 style="justify-content:center">{{ $T('v_feature_off.desk_cannot_be_used') }}</h2>
    <p>{{ $T('v_feature_off.ask_an_administrator') }}</p>
    @endif
</div></div>
