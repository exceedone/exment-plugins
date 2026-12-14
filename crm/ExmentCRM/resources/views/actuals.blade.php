@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return $v === null ? '—' : number_format((float) $v); })
@php($a = $actuals)
@php($q = function (array $change) use ($a) { return '?' . http_build_query(array_merge(['scope' => $a['scope'], 'period' => $a['period']['kind']], $change)); })
<style>
.crm-actuals td.num,.crm-actuals th.num{text-align:right;white-space:nowrap}
.crm-rate{display:inline-block;width:70px;height:8px;background:#eee;border-radius:4px;vertical-align:middle;margin-right:6px;overflow:hidden}
.crm-rate span{display:block;height:8px;background:#3c8dbc}
.crm-rate span.over{background:#00a65a}
.crm-gap-over{color:#00a65a}
.crm-actuals tr.total td{font-weight:600;border-top:2px solid #ddd}
</style>
<div class="box box-default crm-actuals">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-bullseye" aria-hidden="true"></i> {{ $Crm::trans('actuals.title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $Crm::url('actuals', 'csv') }}{{ $q([]) }}" target="_blank" rel="noopener"><i class="fa fa-download" aria-hidden="true"></i> {{ $Crm::trans('actuals.csv') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $Crm::url('pipeline') }}"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $Crm::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $Crm::trans('pipeline.home') }}</a>
        </div>
    </div>
    <div class="box-body">
        <div class="clearfix" style="margin-bottom:10px">
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.scope') }}">
                @foreach(\App\Plugins\ExmentCRM\Metrics::SCOPES as $s)
                <a class="btn btn-sm {{ $a['scope'] === $s ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('actuals') }}{{ $q(['scope' => $s]) }}">{{ $Crm::trans('home.scope_' . $s) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.period') }}" style="margin-left:8px">
                @foreach(\App\Plugins\ExmentCRM\Metrics::PERIODS as $p)
                <a class="btn btn-sm {{ $a['period']['kind'] === $p ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('actuals') }}{{ $q(['period' => $p]) }}">{{ $Crm::trans('home.period_' . $p) }}</a>
                @endforeach
            </div>
            <span class="text-muted" style="margin-left:8px">{{ $a['period']['from'] }} – {{ $a['period']['to'] }}</span>
        </div>

        @php($sections = [['people', $a['people'], $a['names'], 'actuals.people'], ['organizations', $a['organizations'], $a['orgNames'], 'actuals.organizations']])
        @foreach($sections as [$key, $rows, $names, $title])
        @if($key === 'people' || count($rows) > 0)
        <h4>{{ $Crm::trans($title) }}</h4>
        <div class="table-responsive">
        <table class="table table-condensed table-hover">
            <thead><tr>
                <th>{{ $Crm::trans('actuals.col_name') }}</th>
                <th class="num">{{ $Crm::trans('actuals.col_target') }}</th>
                <th class="num">{{ $Crm::trans('actuals.col_won') }}</th>
                <th>{{ $Crm::trans('actuals.col_rate') }}</th>
                <th class="num">{{ $Crm::trans('actuals.col_weighted') }}</th>
                <th class="num">{{ $Crm::trans('actuals.col_gap') }}</th>
            </tr></thead>
            <tbody>
            @forelse($rows as $row)
            <tr>
                <td>{{ $names[$row['id']] ?? ('#' . $row['id']) }}@if($key === 'organizations') <span class="text-muted" style="font-size:12px">{{ $Crm::trans('actuals.members', ['count' => $row['members']]) }}</span>@endif</td>
                <td class="num">{{ $n($row['target']) }}</td>
                <td class="num">{{ $n($row['won']) }} <span class="text-muted" style="font-size:12px">{{ $Crm::trans('tiles.count', ['count' => $row['won_count']]) }}</span></td>
                <td>@if($row['rate'] !== null)<span class="crm-rate" aria-hidden="true"><span class="{{ $row['rate'] >= 100 ? 'over' : '' }}" style="width:{{ min(100, $row['rate']) }}%"></span></span>{{ $row['rate'] }}%@else<span class="text-muted">—</span>@endif</td>
                <td class="num">{{ $n($row['weighted']) }}</td>
                <td class="num {{ $row['gap'] !== null && $row['gap'] <= 0 ? 'crm-gap-over' : '' }}">{{ $n($row['gap']) }}</td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-muted">{{ $Crm::trans('actuals.none') }}</td></tr>
            @endforelse
            @if($key === 'people')
            @php($t = $a['total'])
            <tr class="total">
                <td>{{ $Crm::trans('actuals.col_total') }}</td>
                <td class="num">{{ $n($t['target']) }}</td>
                <td class="num">{{ $n($t['won']) }} <span class="text-muted" style="font-size:12px">{{ $Crm::trans('tiles.count', ['count' => $t['won_count']]) }}</span></td>
                <td>@if($t['rate'] !== null)<span class="crm-rate" aria-hidden="true"><span class="{{ $t['rate'] >= 100 ? 'over' : '' }}" style="width:{{ min(100, $t['rate']) }}%"></span></span>{{ $t['rate'] }}%@else<span class="text-muted">—</span>@endif</td>
                <td class="num">{{ $n($t['weighted']) }}</td>
                <td class="num {{ $t['gap'] !== null && $t['gap'] <= 0 ? 'crm-gap-over' : '' }}">{{ $n($t['gap']) }}</td>
            </tr>
            @endif
            </tbody>
        </table>
        </div>
        @endif
        @endforeach

        @if(count($a['months']) > 1)
        <h4>{{ $Crm::trans('actuals.months') }}</h4>
        @php($max = max(1, max(array_map(function ($m) { return max((float) $m['target'], $m['won']); }, $a['months']))))
        <table class="table table-condensed" style="table-layout:fixed">
            @foreach($a['months'] as $month)
            <tr>
                <th style="width:70px;font-weight:normal">{{ $month['month'] }}</th>
                <td>
                    <div title="{{ $Crm::trans('actuals.col_target') }} {{ $n($month['target']) }}" style="height:9px;background:#d2d6de;width:{{ round((float) $month['target'] / $max * 100, 1) }}%"></div>
                    <div title="{{ $Crm::trans('actuals.col_won') }} {{ $n($month['won']) }}" style="height:9px;margin-top:2px;background:#3c8dbc;width:{{ round($month['won'] / $max * 100, 1) }}%"></div>
                </td>
                <td style="width:190px;text-align:right;font-size:12px">{{ $n($month['won']) }} / {{ $n($month['target']) }}@if($month['rate'] !== null) ({{ $month['rate'] }}%)@endif</td>
            </tr>
            @endforeach
        </table>
        <p class="text-muted" style="font-size:12px"><span style="display:inline-block;width:10px;height:10px;background:#d2d6de"></span> {{ $Crm::trans('actuals.col_target') }}
            <span style="display:inline-block;width:10px;height:10px;background:#3c8dbc;margin-left:8px"></span> {{ $Crm::trans('actuals.col_won') }}</p>
        @endif

        <p class="text-muted" style="font-size:12px">{{ $Crm::trans('actuals.note') }}</p>
    </div>
</div>
