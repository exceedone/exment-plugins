@php($H = \App\Plugins\ExmentHR\HR::class)
<a href="{{ $H::url('employee', (string) $e['id']) }}" class="hr-card">
    <span class="hr-avatar" aria-hidden="true">{{ mb_substr((string) ($e['name'] ?? ''), 0, 1) ?: '?' }}</span>
    <span>
        <span class="hr-name">{{ ($e['name'] ?? '') !== '' ? $e['name'] : '#' . $e['id'] }}</span>
        <span class="hr-sub">{{ $e['department_name'] ?? '' }}@if(($e['position'] ?? '') !== '') · {{ $e['position'] }}@endif</span>
        @if(($e['extension'] ?? '') !== '' || ($e['work_location'] ?? '') !== '')
        <span class="hr-sub">@if(($e['extension'] ?? '') !== '')<i class="fa fa-phone" aria-hidden="true"></i> {{ $e['extension'] }}@endif @if(($e['work_location'] ?? '') !== '')<i class="fa fa-map-marker" aria-hidden="true"></i> {{ $e['work_location'] }}@endif</span>
        @endif
    </span>
</a>
