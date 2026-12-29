{{-- the punch times of a day, with the place each was made at (screen 16) and its address (GSI) --}}
@php($P = \App\Plugins\ExmentAttendance\Places::class)
<td class="text-muted">{{ $d['punch_in'] }}@if($d['punch_in'] !== '' || $d['punch_out'] !== '')〜{{ $d['punch_out'] }}@endif
@foreach(['in', 'out'] as $k)
    @php($area = $d[$k . '_area'])
    @php($addr = $d[$k . '_address'])
    @if($area !== '')
        @php($none = $P::hasNoPoint($area))
        @php($pt = $none || str_starts_with($area, '位置 '))
        <br><small class="{{ $P::isOutside($area) ? 'att-out' : ($pt ? 'att-pt' : 'att-in') }}" @if($pt) title="{{ $area }}" @endif><i class="fa fa-map-marker" aria-hidden="true"></i> {{ $A::trans('m_' . $k) }}：{{ $none ? $A::trans('no_point') : ($pt && $addr !== '' ? $addr : $area) }}@if(!$pt && $addr !== '')<span class="att-pt">（{{ $addr }}）</span>@endif</small>
    @endif
@endforeach
</td>
