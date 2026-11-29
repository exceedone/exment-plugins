@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@if(!empty($portalDoorShut))<div class="sd-sub" style="color:#b45309"><i class="fa fa-info-circle" aria-hidden="true"></i> {{ $T('v_feature_note.customer_portal_is_off_in') }}@if(!empty($featureUrl)) <a href="{{ $featureUrl }}">{{ $T('v_feature_note.open_feature_management') }}</a>@endif</div>@endif
