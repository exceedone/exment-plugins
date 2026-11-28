@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return number_format((float) $v); })
@php($q = function (array $change) use ($scope, $period, $probability) { return '?' . http_build_query(array_merge(['scope' => $scope, 'period' => $period, 'probability' => $probability], $change)); })
<style>
.crm-board{display:flex;gap:10px;overflow-x:auto;padding-bottom:8px}
.crm-col{flex:1 0 220px;min-width:220px;background:#f4f6f8;border-radius:6px;padding:8px;display:flex;flex-direction:column}
.crm-col.over{outline:2px dashed #3c8dbc}
.crm-col h4{font-size:14px;margin:0 0 2px;font-weight:600}
.crm-col .crm-sum{font-size:12px;color:#666;margin-bottom:8px}
.crm-card{background:#fff;border:1px solid #e1e4e8;border-radius:5px;padding:8px;margin-bottom:6px;font-size:12px}
.crm-card[draggable=true]{cursor:grab}
.crm-card .crm-name{font-weight:600;font-size:13px;display:block;margin-bottom:2px}
.crm-card .crm-meta{color:#666}
.crm-card .crm-late{color:#c0392b}
@media (max-width:767px){.crm-board{flex-direction:column}.crm-col{min-width:0}}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</h3>
        <div class="box-tools pull-right"><a class="btn btn-sm btn-default" href="{{ $Crm::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $Crm::trans('pipeline.home') }}</a></div>
    </div>
    <div class="box-body">
        <div class="clearfix" style="margin-bottom:10px">
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.scope') }}">
                @foreach(\App\Plugins\ExmentCRM\Metrics::SCOPES as $s)
                <a class="btn btn-sm {{ $scope === $s ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['scope' => $s]) }}">{{ $Crm::trans('home.scope_' . $s) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('pipeline.period') }}" style="margin-left:8px">
                @foreach(\App\Plugins\ExmentCRM\Pipeline::PERIODS as $p)
                <a class="btn btn-sm {{ $period === $p ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['period' => $p]) }}">{{ $Crm::trans('pipeline.period_' . $p) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('pipeline.probability') }}" style="margin-left:8px">
                <a class="btn btn-sm {{ $probability === '' ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['probability' => '']) }}">{{ $Crm::trans('pipeline.probability_any') }}</a>
                @foreach(\App\Plugins\ExmentCRM\Pipeline::PROBABILITIES as $p)
                <a class="btn btn-sm {{ $probability === $p ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['probability' => $p]) }}">{{ $probabilityLabels[$p] ?? strtoupper($p) }}</a>
                @endforeach
            </div>
        </div>
        <p class="text-muted" style="font-size:12px">{{ $Crm::trans('pipeline.lead') }}
            @if($workflow) {{ $Crm::trans('pipeline.workflow_note') }} @endif
            @if(!$canEdit) {{ $Crm::trans('pipeline.read_only') }} @endif</p>
        <p id="crm-message" class="text-danger" role="alert" style="display:none"></p>

        <div class="crm-board">
            @foreach($columns as $column)
            <div class="crm-col" data-stage="{{ $column['stage'] }}" aria-label="{{ $stageLabels[$column['stage']] ?? $column['stage'] }}">
                <h4>{{ $stageLabels[$column['stage']] ?? $column['stage'] }} <span class="badge">{{ $column['count'] }}</span></h4>
                <div class="crm-sum">{{ $Crm::trans('pipeline.sum', ['amount' => $n($column['sum'])]) }}</div>
                @foreach($column['cards'] as $deal)
                @php($late = !empty($deal['next_action_date']) && \App\Plugins\ExmentCRM\Metrics::day($deal['next_action_date']) < $today && \App\Plugins\ExmentCRM\Metrics::isOpen($deal))
                <div class="crm-card" @if($canEdit) draggable="true" @endif data-id="{{ $deal['id'] }}" data-amount="{{ $deal['amount'] }}">
                    <a class="crm-name" href="{{ $Crm::url('deal', (string) $deal['id']) }}">{{ $deal['name'] !== '' ? $deal['name'] : '#' . $deal['id'] }}</a>
                    @if($deal['customer_name'] !== '')<div class="crm-meta"><i class="fa fa-building-o" aria-hidden="true"></i> {{ $deal['customer_name'] }}</div>@endif
                    <div class="crm-meta">{{ $n($deal['amount']) }}
                        @if(!empty($deal['probability'])) · {{ $probabilityLabels[strtolower((string) $deal['probability'])] ?? $deal['probability'] }} @endif</div>
                    @if($column['stage'] === 'won')
                    <div class="crm-meta">{{ $Crm::trans('pipeline.won_on', ['date' => $deal['won_date'] ?? '—']) }}</div>
                    @elseif(!empty($deal['expected_date']))
                    <div class="crm-meta">{{ $Crm::trans('pipeline.expected', ['date' => $deal['expected_date']]) }}</div>
                    @endif
                    @if(!empty($deal['next_action_date']) && $column['stage'] !== 'won' && $column['stage'] !== 'lost')
                    <div class="crm-meta {{ $late ? 'crm-late' : '' }}">{{ $Crm::trans('pipeline.next', ['date' => $deal['next_action_date']]) }}</div>
                    @endif
                    @if($deal['owner_name'] !== '')<div class="crm-meta"><i class="fa fa-user-o" aria-hidden="true"></i> {{ $deal['owner_name'] }}</div>@endif
                    @if($canEdit)
                    <label class="sr-only" for="crm-move-{{ $deal['id'] }}">{{ $Crm::trans('pipeline.move_to') }}</label>
                    <select id="crm-move-{{ $deal['id'] }}" class="crm-move input-sm form-control" style="margin-top:4px;height:26px;padding:2px 4px">
                        <option value="">{{ $Crm::trans('pipeline.move_to') }}</option>
                        @foreach(\App\Plugins\ExmentCRM\Pipeline::STAGES as $stage)
                        @if($stage !== $column['stage'])<option value="{{ $stage }}">{{ $stageLabels[$stage] ?? $stage }}</option>@endif
                        @endforeach
                    </select>
                    @endif
                </div>
                @endforeach
            </div>
            @endforeach
        </div>
    </div>
</div>

@include($Crm::view('_move'), ['lostLabels' => $lostLabels, 'today' => $today])
