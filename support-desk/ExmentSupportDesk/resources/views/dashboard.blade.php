@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($R = \App\Plugins\ExmentSupportDesk\Report::class)
@php($monthLabel = \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01')->translatedFormat($T('v_dashboard.f_y')))
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'dashboard'])
<div class="sd-head">
    <h1>{{ $T('v_dashboard.reports') }}</h1>
    <span class="sd-sub">{{ $T('v_dashboard.calculated_from_the_tickets_on') }}</span>
    <form method="get" action="{{ $Its::url('dashboard') }}" class="act">
        <input type="month" name="month" value="{{ $month }}" aria-label="{{ $T('v_dashboard.month') }}">
        <select name="group" aria-label="{{ $T('v_dashboard.box_group') }}"><option value="">{{ $T('v_dashboard.all_boxes') }}</option>@foreach($groups as $gk => $gl)<option value="{{ $gk }}" @if($group === $gk) selected @endif>{{ $gl }}</option>@endforeach</select>
        <button class="sd-btn" type="submit">{{ $T('v_dashboard.show') }}</button>
        <a class="sd-btn" href="{{ $Its::url('report.csv') }}?month={{ $month }}"><i class="fa fa-download" aria-hidden="true"></i>{{ $T('v_dashboard.csv_by_customer') }}</a>
    </form>
</div>

<div class="sd-kpis">
    <div class="sd-kpi" style="--k:#4f6bed"><div class="l">{{ $T('v_dashboard.received') }}</div><div class="n">{{ $kpi['created'] }}<small>{{ $T('v_dashboard.x') }}</small></div><div class="h">{{ $monthLabel }}</div><i class="i fa fa-inbox" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#30a46c"><div class="l">{{ $T('v_dashboard.resolved') }}</div><div class="n">{{ $kpi['resolved'] }}<small>{{ $T('v_dashboard.x') }}</small></div><div class="h">{{ $monthLabel }}</div><i class="i fa fa-check-circle" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#3e8bea"><div class="l">{{ $T('v_dashboard.open_now') }}</div><div class="n">{{ $kpi['open'] }}<small>{{ $T('v_dashboard.x') }}</small></div><div class="h">{{ $T('v_dashboard.count_now_not_by_month') }}</div><i class="i fa fa-comments-o" aria-hidden="true"></i></div>
    <div class="sd-kpi {{ $kpi['breached'] > 0 ? 'alert' : '' }}" style="--k:#e5484d"><div class="l">{{ $T('v_dashboard.sla_breached') }}</div><div class="n">{{ $kpi['breached'] }}<small>{{ $T('v_dashboard.x') }}</small></div><div class="h">{{ $kpi['breached'] > 0 ? $T('v_dashboard.some_tickets_are_past_due') : $T('v_dashboard.no_tickets_are_past_due') }}</div><i class="i fa fa-exclamation-triangle" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#0ea5a4"><div class="l">{{ $T('v_dashboard.sla_met') }}</div><div class="n">@if($kpi['sla'] === null)—@else{{ $kpi['sla'] }}<small>%</small>@endif</div><div class="h">{{ $T('v_dashboard.of_resolved_tickets') }}</div><i class="i fa fa-clock-o" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#7c5cf0"><div class="l">{{ $T('v_dashboard.time_to_first_reply') }}</div><div class="n">{{ $R::minutesText($kpi['first_median']) }}</div><div class="h">{{ $T('v_dashboard.median') }}</div><i class="i fa fa-reply" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#f08c2b"><div class="l">{{ $T('v_dashboard.satisfaction') }}</div><div class="n">@if($kpi['csat'] === null)—@else{{ $kpi['csat'] }}<small>/ 5</small>@endif</div><div class="h">{{ $kpi['csat_n'] }} {{ $T('v_dashboard.tickets_average_out_of_5') }}</div><i class="i fa fa-star" aria-hidden="true"></i></div>
    <div class="sd-kpi" style="--k:#d6409f"><div class="l">{{ $T('v_dashboard.faq_views') }}</div><div class="n">{{ $kpi['faq_views'] }}<small>{{ $T('v_dashboard.times') }}</small></div><div class="h">{{ $T('v_dashboard.total') }}</div><i class="i fa fa-book" aria-hidden="true"></i></div>
</div>

<div class="sd-card">
    <h3><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_dashboard.by_box') }}</h3>
    @if(count($byBox))
    <div class="sd-scroll">
    <table class="sd-table">
        <thead><tr><th>{{ $T('v_dashboard.boxes') }}</th><th class="r">{{ $T('v_dashboard.received') }}</th><th class="r">{{ $T('v_dashboard.resolved') }}</th><th class="r">{{ $T('v_dashboard.open_now') }}</th><th class="r">{{ $T('v_dashboard.progress_average') }}</th><th class="r">{{ $T('v_dashboard.time_to_first_reply') }}</th><th class="r">SLA</th><th class="r">{{ $T('v_dashboard.win_rate') }}</th></tr></thead>
        <tbody>
        @foreach($byBox as $b)
        <tr>
            <td>@if($b['id'] !== '0')<a href="{{ $Its::url() }}?queue=all&category={{ $b['id'] }}"><b>{{ $b['name'] }}</b></a>@else<span class="sd-sub" style="font-size:inherit">{{ $b['name'] }}</span>@endif <span class="sd-sub">{{ $kinds[$b['kind']] ?? '' }}</span></td>
            <td class="r">{{ $b['created'] }}</td><td class="r">{{ $b['resolved'] }}</td><td class="r">{{ $b['open'] }}</td>
            <td class="r">{{ $b['progress'] === null ? '—' : $b['progress'] . '%' }}</td>
            <td class="r">{{ $R::minutesText($b['first_median']) }}</td>
            <td class="r">{{ $b['sla'] === null ? '—' : $b['sla'] . '%' }}</td>
            <td class="r">@if($b['win_rate'] === null)—@else{{ $b['win_rate'] }}%<span class="sd-sub">{{ $T('v_dashboard.x_3') }}{{ $b['won'] }} / {{ $b['won'] + $b['lost'] }}{{ $T('v_dashboard.x_2') }}</span>@endif</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    <div class="sd-sub" style="margin-top:10px">{{ $T('v_dashboard.received_resolved_sla_and_first') }}</div>
    @else
    <div class="sd-emptybox"><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_dashboard.no_tickets_this_month') }}</div>
    @endif
</div>

<div class="sd-grid3">
<section>
    <div class="sd-card">
        <h3><i class="fa fa-bar-chart" aria-hidden="true"></i>{{ $T('v_dashboard.received_and_resolved_by_day_2') }}
            <span class="sd-legend" aria-hidden="true"><span><i></i>{{ $T('v_dashboard.received') }}</span><span><i class="out"></i>{{ $T('v_dashboard.resolved') }}</span></span></h3>
        @php($max = max(1, max(array_map(function ($d) { return max($d['in'], $d['out']); }, $daily))))
        @php($top = max(2, $max + ($max % 2)))
        @php($week = (array) \App\Plugins\ExmentSupportDesk\Lang::group('words.weekdays'))
        <div class="sd-plot">
            <div class="y" aria-hidden="true"><span>{{ $top }}</span><span>{{ intdiv($top, 2) }}</span><span>0</span></div>
            <div class="sd-chart" role="group" aria-label="{{ $T('v_dashboard.received_and_resolved_by_day') }}{{ $monthLabel }}{{ $T('v_dashboard.x_2') }}">
                @foreach($daily as $day => $d)
                @php($dt = \Carbon\Carbon::parse($day))
                <div tabindex="0" aria-label="{{ $dt->format('n/j') }} {{ $T('v_dashboard.received') }} {{ $d['in'] }} {{ $T('v_dashboard.resolved_3') }} {{ $d['out'] }} {{ $T('v_dashboard.x') }}"><i class="{{ $d['in'] ? '' : 'z' }}" style="height:{{ round($d['in'] * 100 / $top, 1) }}%"></i><i class="out {{ $d['out'] ? '' : 'z' }}" style="height:{{ round($d['out'] * 100 / $top, 1) }}%"></i><span class="tip" aria-hidden="true"><b>{{ $dt->format('n/j') }}{{ $T('v_dashboard.x_3') }}{{ $week[$dt->dayOfWeek] }}{{ $T('v_dashboard.x_2') }}</b>{{ $T('v_dashboard.received') }} {{ $d['in'] }} {{ $T('v_dashboard.x') }}<br>{{ $T('v_dashboard.resolved') }} {{ $d['out'] }} {{ $T('v_dashboard.x') }}</span></div>
                @endforeach
            </div>
            <div class="x" aria-hidden="true">
                @foreach($daily as $day => $d)
                @php($n = intval(substr($day, 8, 2)))
                <span>{{ $n === 1 || $n % 5 === 0 ? $n : '' }}</span>
                @endforeach
            </div>
        </div>
        <div class="sd-sub" style="margin-top:10px">{{ $monthLabel }}{{ $T('v_dashboard.total_received') }} {{ $kpi['created'] }} {{ $T('v_dashboard.resolved_2') }} {{ $kpi['resolved'] }} {{ $T('v_dashboard.x') }}</div>
    </div>
    <div class="sd-card">
        <h3><i class="fa fa-building-o" aria-hidden="true"></i>{{ $T('v_dashboard.by_customer_for_the_monthly') }}</h3>
        @if(count($byCustomer))
        <div class="sd-scroll">
        <table class="sd-table">
            <thead><tr><th>{{ $T('v_dashboard.customers') }}</th><th class="r">{{ $T('v_dashboard.received') }}</th><th class="r">{{ $T('v_dashboard.resolved') }}</th><th class="r">{{ $T('v_dashboard.work_time') }}</th><th class="r">{{ $T('v_dashboard.contract') }}</th><th class="r">SLA</th><th class="r">{{ $T('v_dashboard.satisfaction') }}</th></tr></thead>
            <tbody>
            @foreach($byCustomer as $c)
            <tr>
                <td>@if($c['id'] !== '0')<a href="{{ $Its::url() }}?queue=all&customer={{ $c['id'] }}"><b>{{ $c['name'] }}</b></a>@else<span class="sd-sub" style="font-size:inherit">{{ $c['name'] }}</span>@endif</td>
                <td class="r">{{ $c['count'] }}</td><td class="r">{{ $c['resolved'] }}</td>
                <td class="r {{ $c['over'] ? 'over' : '' }}">@if($c['over'])<i class="fa fa-exclamation-triangle" aria-hidden="true" title="{{ $T('v_dashboard.over_the_contract_hours') }}"></i> @endif{{ $R::minutesText($c['minutes']) }}@if($c['over'])<span class="sd-badge" style="--c:#e5484d;margin-left:6px">{{ $T('v_dashboard.over') }}</span>@endif</td>
                <td class="r">{{ $c['contract'] === null ? '—' : $c['contract'] . $T('v_dashboard.h') }}</td>
                <td class="r">{{ $c['sla'] === null ? '—' : $c['sla'] . '%' }}</td>
                <td class="r">{{ $c['csat'] ?? '—' }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="sd-sub" style="margin-top:10px">{{ $T('v_dashboard.work_time_is_the_total') }}</div>
        @else
        <div class="sd-emptybox"><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_dashboard.no_tickets_this_month') }}</div>
        @endif
    </div>
</section>
<aside>
    @foreach(['byChannel' => [$T('v_dashboard.channel'), $Its::words('channel'), 'fa-sign-in'], 'byPriority' => [$T('v_dashboard.priority'), $Its::words('priority'), 'fa-flag-o'], 'byCategory' => [$T('v_dashboard.boxes'), null, 'fa-inbox'], 'byAgent' => [$T('v_dashboard.open_now_by_assignee'), null, 'fa-users']] as $key => [$title, $labelMap, $icon])
    @php($rows = array_filter($$key ?: [], function ($n) { return $n > 0; }))
    @php($top = max(1, max(array_values($rows ?: [0]))))
    @php($sum = max(1, array_sum($rows)))
    <div class="sd-card">
        <h3><i class="fa {{ $icon }}" aria-hidden="true"></i>{{ $title }}</h3>
        @forelse($rows as $k => $n)
            <div class="sd-meter"><div class="t"><span>{{ $labelMap ? ($labelMap[$k] ?? $k) : $k }}</span><b>{{ $n }}<small>{{ intval(round($n * 100 / $sum)) }}%</small></b></div><div class="sd-bar" aria-hidden="true"><span style="width:{{ intval($n * 100 / $top) }}%"></span></div></div>
        @empty
            <div class="sd-sub">—</div>
        @endforelse
    </div>
    @endforeach
</aside>
</div>
</div>
