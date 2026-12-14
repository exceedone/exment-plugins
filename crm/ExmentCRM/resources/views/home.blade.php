@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return number_format((float) $v); })
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $Crm::trans('home.title') }}</h3>
        <div class="box-tools pull-right">
            @if($packInstalled)<a class="btn btn-sm btn-default" href="{{ $Crm::url('pipeline') }}"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</a>@endif
            @if($packInstalled)<a class="btn btn-sm btn-default" href="{{ $Crm::url('today') }}"><i class="fa fa-calendar-check-o" aria-hidden="true"></i> {{ $Crm::trans('today.title') }}</a>@endif
            @if($packInstalled)<a class="btn btn-sm btn-default" href="{{ $Crm::url('actuals') }}"><i class="fa fa-bullseye" aria-hidden="true"></i> {{ $Crm::trans('actuals.title') }}</a>@endif
            @if($isAdmin)<a class="btn btn-sm btn-default" href="{{ $Crm::url('setup') }}"><i class="fa fa-cog" aria-hidden="true"></i> {{ $Crm::trans('home.setup') }}</a>@endif
        </div>
    </div>
    <div class="box-body">
        @if(!$packInstalled || !isset($home))
        <p class="text-warning">{{ $Crm::trans('home.no_pack') }}</p>
        @else
        <div class="clearfix" style="margin-bottom:10px">
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.scope') }}">
                @foreach(\App\Plugins\ExmentCRM\Metrics::SCOPES as $scope)
                <a class="btn btn-sm {{ $home['scope'] === $scope ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url() }}?scope={{ $scope }}&amp;period={{ $home['period']['kind'] }}">{{ $Crm::trans('home.scope_' . $scope) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.period') }}" style="margin-left:8px">
                @foreach(\App\Plugins\ExmentCRM\Metrics::PERIODS as $period)
                <a class="btn btn-sm {{ $home['period']['kind'] === $period ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url() }}?scope={{ $home['scope'] }}&amp;period={{ $period }}">{{ $Crm::trans('home.period_' . $period) }}</a>
                @endforeach
            </div>
            <span class="text-muted" style="margin-left:8px">{{ $home['period']['from'] }} – {{ $home['period']['to'] }}</span>
        </div>

        @include($Crm::view('_tiles'), ['home' => $home])

        <div class="row">
            <div class="col-md-7">
                <h4>{{ $Crm::trans('home.chart') }}</h4>
                @php($max = max(1, max(array_map(function ($m) { return max($m['won'], $m['forecast']); }, $home['chart']))))
                <table class="table table-condensed" style="table-layout:fixed">
                    @foreach($home['chart'] as $month)
                    <tr>
                        <th style="width:70px;font-weight:normal">{{ $month['month'] }}</th>
                        <td>
                            <div title="{{ $Crm::trans('home.chart_won') }} {{ $n($month['won']) }}" style="height:9px;background:#3c8dbc;width:{{ round($month['won'] / $max * 100, 1) }}%"></div>
                            <div title="{{ $Crm::trans('home.chart_forecast') }} {{ $n($month['forecast']) }}" style="height:9px;margin-top:2px;background:#f39c12;width:{{ round($month['forecast'] / $max * 100, 1) }}%"></div>
                        </td>
                        <td style="width:140px;text-align:right;font-size:12px">{{ $n($month['won']) }} / {{ $n($month['forecast']) }}</td>
                    </tr>
                    @endforeach
                </table>
                <p class="text-muted" style="font-size:12px"><span style="display:inline-block;width:10px;height:10px;background:#3c8dbc"></span> {{ $Crm::trans('home.chart_won') }}
                    <span style="display:inline-block;width:10px;height:10px;background:#f39c12;margin-left:8px"></span> {{ $Crm::trans('home.chart_forecast') }}</p>
            </div>
            <div class="col-md-5">
                <h4>{{ $Crm::trans('home.todo') }}</h4>
                @if(count($home['planned_today']) === 0 && count($home['overdue']) === 0)
                <p class="text-muted">{{ $Crm::trans('home.todo_none') }}</p>
                @endif
                <ul class="list-unstyled">
                    @foreach($home['planned_today'] as $activity)
                    <li style="margin-bottom:4px"><i class="fa fa-calendar-check-o" aria-hidden="true"></i>
                        <span class="text-muted">{{ substr((string) $activity['activity_at'], 11, 5) }}</span>
                        <a href="{{ admin_url('data/sales_activity/' . $activity['id']) }}">{{ $activity['subject'] !== '' ? $activity['subject'] : '#' . $activity['id'] }}</a></li>
                    @endforeach
                    @foreach(array_slice($home['overdue'], 0, 20) as $deal)
                    <li style="margin-bottom:4px"><i class="fa fa-exclamation-circle text-danger" aria-hidden="true"></i>
                        <span class="text-muted">{{ $deal['next_action_date'] }}</span>
                        <a href="{{ $Crm::url('deal', (string) $deal['id']) }}">{{ $deal['name'] !== '' ? $deal['name'] : '#' . $deal['id'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>

        @if(count($links))
        <h4>{{ $Crm::trans('home.tables') }}</h4>
        <div class="row">
            @foreach($links as $link)
            <div class="col-xs-12 col-sm-6 col-md-4" style="margin-bottom:10px">
                <a class="btn btn-default btn-block" style="text-align:left" href="{{ $link['url'] }}"><i class="fa {{ $link['icon'] }}" aria-hidden="true"></i> {{ $link['label'] }}</a>
            </div>
            @endforeach
        </div>
        @endif
        @endif
    </div>
</div>
