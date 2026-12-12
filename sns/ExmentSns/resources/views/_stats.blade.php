{{-- The numbers of one account ($stats: Stats::account), or of all of them ($isTotal: Stats::total, no month's room: each account has its own) --}}
@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($q = $stats['quota'])
<div class="row">
    <div class="col-xs-6 col-sm-3"><div class="sns-stat">{{ number_format($stats['friends']) }}</div><div class="sns-stat-label">{{ $L::t('dashboard.friends') }}</div></div>
    <div class="col-xs-6 col-sm-3"><div class="sns-stat">{{ number_format($stats['blocked']) }}</div><div class="sns-stat-label">{{ $L::t('dashboard.blocked') }}</div></div>
    <div class="col-xs-6 col-sm-3"><div class="sns-stat">{{ number_format($stats['sent']) }}</div><div class="sns-stat-label">{{ $L::t('dashboard.sent_30') }}@if($stats['failed'] > 0) <span class="text-danger">({{ $L::t('dashboard.failed_n', ['count' => $stats['failed']]) }})</span>@endif</div></div>
    <div class="col-xs-6 col-sm-3">
        @if(!empty($isTotal))
            <div class="sns-stat">{{ number_format($stats['waiting']) }}</div><div class="sns-stat-label">{{ $L::t('dashboard.waiting_label') }}</div>
        @elseif(isset($q) && ($q['limit_type'] ?? '') === 'limited')
            @php($used = intval($q['used_provider'] ?? 0) + intval($q['used_local'] ?? 0))
            <div class="sns-stat">{{ number_format(max(0, intval($q['limit_value']) - $used)) }}</div>
            <div class="sns-stat-label">{{ $L::t('dashboard.quota_left', ['used' => $used, 'limit' => intval($q['limit_value'])]) }}</div>
        @elseif(isset($q))
            <div class="sns-stat">-</div><div class="sns-stat-label">{{ $L::t('dashboard.quota_none') }}</div>
        @else
            <div class="sns-stat">?</div><div class="sns-stat-label">{{ $L::t('dashboard.quota_unknown') }}</div>
        @endif
    </div>
</div>
<div class="row" style="margin-top:10px">
    <div class="col-sm-4">@include(\App\Plugins\ExmentSns\Sns::view('_chart'), ['title' => $L::t('dashboard.chart_follows'), 'points' => array_map(function ($s) { return [$s['date'], $s['follows']]; }, $stats['series'])])</div>
    <div class="col-sm-4">@include(\App\Plugins\ExmentSns\Sns::view('_chart'), ['title' => $L::t('dashboard.chart_blocks'), 'points' => array_map(function ($s) { return [$s['date'], $s['blocks']]; }, $stats['series'])])</div>
    <div class="col-sm-4">@include(\App\Plugins\ExmentSns\Sns::view('_chart'), ['title' => $L::t('dashboard.chart_sent'), 'points' => array_map(function ($s) { return [$s['date'], $s['sent']]; }, $stats['series'])])</div>
</div>
<details>
    <summary class="text-muted" style="cursor:pointer">{{ $L::t('dashboard.table') }}</summary>
    <table class="table table-condensed table-striped" style="margin-top:6px">
        <thead><tr><th>{{ $L::t('dashboard.date') }}</th><th class="text-right">{{ $L::t('dashboard.friends') }}</th><th class="text-right">{{ $L::t('dashboard.chart_follows') }}</th><th class="text-right">{{ $L::t('dashboard.chart_blocks') }}</th><th class="text-right">{{ $L::t('dashboard.chart_sent') }}</th><th class="text-right">{{ $L::t('dashboard.failed') }}</th><th class="text-right">{{ $L::t('dashboard.postbacks') }}</th></tr></thead>
        <tbody>
        @foreach(array_reverse($stats['series']) as $s)
            <tr><td>{{ $s['date'] }}</td><td class="text-right">{{ $s['friends'] ?? '-' }}</td><td class="text-right">{{ $s['follows'] }}</td><td class="text-right">{{ $s['blocks'] }}</td><td class="text-right">{{ $s['sent'] }}</td><td class="text-right">{{ $s['failed'] }}</td><td class="text-right">{{ $s['postbacks'] }}</td></tr>
        @endforeach
        </tbody>
    </table>
</details>
