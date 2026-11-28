@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return number_format((float) $v); })
@php($d = $deal)
@php($late = !empty($d['next_action_date']) && \App\Plugins\ExmentCRM\Metrics::day($d['next_action_date']) < $today && \App\Plugins\ExmentCRM\Metrics::isOpen($d))
<style>
.crm-facts{display:flex;flex-wrap:wrap;gap:8px 24px;margin:0 0 6px;padding:0;list-style:none}
.crm-facts li{min-width:120px}
.crm-facts .crm-k{display:block;font-size:12px;color:#777}
.crm-facts .crm-v{font-size:15px;font-weight:600}
.crm-late{color:#c0392b}
.crm-timeline{list-style:none;margin:0;padding:0;border-left:2px solid #e1e4e8}
.crm-timeline li{position:relative;padding:0 0 12px 18px}
.crm-timeline li:before{content:"";position:absolute;left:-7px;top:3px;width:12px;height:12px;border-radius:50%;background:#fff;border:2px solid #3c8dbc}
.crm-timeline li.k-stage:before{border-color:#f39c12;background:#f39c12}
.crm-timeline li.k-quote:before,.crm-timeline li.k-contract:before{border-color:#00a65a}
.crm-timeline li.k-comment:before{border-color:#999}
.crm-timeline .crm-when{font-size:12px;color:#777}
.crm-timeline .crm-what{font-weight:600}
.crm-timeline .crm-note{white-space:pre-wrap;color:#444;font-size:13px}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $d['name'] !== '' ? $d['name'] : '#' . $d['id'] }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $Crm::url('pipeline') }}"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ admin_url('data/sales_deal/' . $d['id']) }}"><i class="fa fa-table" aria-hidden="true"></i> {{ $Crm::trans('deal.open_data') }}</a>
            @if($canEdit)<a class="btn btn-sm btn-default" href="{{ admin_url('data/sales_deal/' . $d['id'] . '/edit') }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $Crm::trans('deal.edit') }}</a>@endif
        </div>
    </div>
    <div class="box-body">
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        <p id="crm-message" class="text-danger" role="alert" style="display:none"></p>

        <ul class="crm-facts">
            <li><span class="crm-k">{{ $Crm::trans('deal.stage') }}</span><span class="crm-v">{{ $stageLabels[$d['stage']] ?? $d['stage'] }}</span></li>
            <li><span class="crm-k">{{ $Crm::trans('deal.amount') }}</span><span class="crm-v">{{ $n($d['amount']) }}</span></li>
            <li><span class="crm-k">{{ $Crm::trans('deal.probability') }}</span><span class="crm-v">{{ $probabilityLabels[strtolower((string) $d['probability'])] ?? ($d['probability'] ?: '—') }}</span></li>
            <li><span class="crm-k">{{ $d['stage'] === 'won' ? $Crm::trans('deal.won_date') : $Crm::trans('deal.expected_date') }}</span><span class="crm-v">{{ ($d['stage'] === 'won' ? $d['won_date'] : $d['expected_date']) ?: '—' }}</span></li>
            <li><span class="crm-k">{{ $Crm::trans('deal.next_action_date') }}</span><span class="crm-v {{ $late ? 'crm-late' : '' }}">{{ $d['next_action_date'] ?: '—' }}</span></li>
            <li><span class="crm-k">{{ $Crm::trans('deal.customer') }}</span><span class="crm-v">@if($d['customer_name'] !== '')<a href="{{ admin_url('data/sales_customer/' . $d['customer']) }}">{{ $d['customer_name'] }}</a>@else — @endif</span></li>
            <li><span class="crm-k">{{ $Crm::trans('deal.owner') }}</span><span class="crm-v">{{ $d['owner_name'] ?: '—' }}</span></li>
            @if($d['stage'] === 'lost' && $d['lost_reason'] !== '')<li><span class="crm-k">{{ $Crm::trans('deal.lost_reason') }}</span><span class="crm-v">{{ $lostLabels[$d['lost_reason']] ?? $d['lost_reason'] }}</span></li>@endif
        </ul>
        @if($d['detail'] !== '')<p class="crm-note" style="white-space:pre-wrap">{{ $d['detail'] }}</p>@endif
        @if($canEdit)
        <div class="crm-card" data-id="{{ $d['id'] }}" data-amount="{{ $d['amount'] }}" style="max-width:260px;margin-bottom:10px">
            <label for="crm-move-{{ $d['id'] }}" style="font-weight:normal;font-size:12px">{{ $Crm::trans('pipeline.move_to') }}</label>
            <select id="crm-move-{{ $d['id'] }}" class="crm-move form-control input-sm">
                <option value=""></option>
                @foreach(\App\Plugins\ExmentCRM\Pipeline::STAGES as $stage)
                @if($stage !== $d['stage'])<option value="{{ $stage }}">{{ $stageLabels[$stage] ?? $stage }}</option>@endif
                @endforeach
            </select>
        </div>
        @endif

        <div class="row">
            <div class="col-md-7">
                <h4>{{ $Crm::trans('deal.timeline') }}</h4>
                @if($canAddActivity)
                <details style="margin-bottom:10px" @if(old('subject')) open @endif>
                    <summary style="cursor:pointer"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Crm::trans('deal.add_activity') }}</summary>
                    <form method="post" action="{{ $Crm::url('deal', (string) $d['id'], 'activity') }}" style="margin-top:8px">
                        @csrf
                        <div class="row">
                            <div class="col-sm-4 form-group"><label for="crm-a-type">{{ $Crm::trans('deal.activity_type') }}</label>
                                <select class="form-control" id="crm-a-type" name="type" required>
                                    @foreach($typeLabels as $key => $label)<option value="{{ $key }}" @if(old('type') === $key) selected @endif>{{ $label }}</option>@endforeach
                                </select></div>
                            <div class="col-sm-5 form-group"><label for="crm-a-at">{{ $Crm::trans('deal.activity_at') }}</label>
                                <input type="datetime-local" class="form-control" id="crm-a-at" name="activity_at" value="{{ old('activity_at', $now) }}"></div>
                            @if(count($statusLabels))
                            <div class="col-sm-3 form-group"><label for="crm-a-status">{{ $Crm::trans('deal.status') }}</label>
                                <select class="form-control" id="crm-a-status" name="status">
                                    <option value="">{{ $Crm::trans('deal.status_auto') }}</option>
                                    @foreach($statusLabels as $key => $label)<option value="{{ $key }}" @if(old('status') === $key) selected @endif>{{ $label }}</option>@endforeach
                                </select></div>
                            @endif
                        </div>
                        <div class="form-group"><label for="crm-a-subject">{{ $Crm::trans('deal.subject') }}</label>
                            <input type="text" class="form-control" id="crm-a-subject" name="subject" maxlength="{{ \App\Plugins\ExmentCRM\Deal::SUBJECT_MAX }}" value="{{ old('subject') }}" required></div>
                        <div class="form-group"><label for="crm-a-note">{{ $Crm::trans('deal.note') }}</label>
                            <textarea class="form-control" id="crm-a-note" name="note" rows="3">{{ old('note') }}</textarea></div>
                        <button type="submit" class="btn btn-primary btn-sm">{{ $Crm::trans('deal.save_activity') }}</button>
                    </form>
                </details>
                @endif
                @if(count($timeline) === 0)
                <p class="text-muted">{{ $Crm::trans('deal.timeline_none') }}</p>
                @else
                <ul class="crm-timeline">
                    @foreach($timeline as $item)
                    @php($r = $item['row'])
                    <li class="k-{{ $item['kind'] }}">
                        <div class="crm-when">{{ $item['at'] ? substr($item['at'], 0, 16) : '—' }} · {{ $Crm::trans('deal.kind_' . $item['kind']) }}</div>
                        @if($item['kind'] === 'activity')
                        <div class="crm-what"><a href="{{ admin_url('data/sales_activity/' . $r['id']) }}">{{ $typeLabels[$r['type']] ?? $r['type'] }}: {{ $r['subject'] }}</a>
                            @if(($r['status'] ?? '') === 'planned')<span class="label label-warning">{{ $statusLabels['planned'] ?? 'planned' }}</span>@endif</div>
                        @if($r['owner_name'] !== '')<div class="crm-when"><i class="fa fa-user-o" aria-hidden="true"></i> {{ $r['owner_name'] }}</div>@endif
                        @if($r['note'] !== '')<div class="crm-note">{{ $r['note'] }}</div>@endif
                        @elseif($item['kind'] === 'stage')
                        <div class="crm-what">{{ $r['change']['from'] }} → {{ $r['change']['to'] }}</div>
                        @if($r['user_name'] !== '')<div class="crm-when"><i class="fa fa-user-o" aria-hidden="true"></i> {{ $r['user_name'] }}</div>@endif
                        @elseif($item['kind'] === 'comment')
                        <div class="crm-note">{{ strip_tags($r['text']) }}</div>
                        @if($r['user_name'] !== '')<div class="crm-when"><i class="fa fa-user-o" aria-hidden="true"></i> {{ $r['user_name'] }}</div>@endif
                        @elseif($item['kind'] === 'quote')
                        <div class="crm-what"><a href="{{ admin_url('data/sales_quote/' . $r['id']) }}">{{ $r['title'] !== '' ? $r['title'] : '#' . $r['id'] }}</a> · {{ $n($r['total']) }}</div>
                        @else
                        <div class="crm-what"><a href="{{ admin_url('data/sales_contract/' . $r['id']) }}">{{ $r['name'] !== '' ? $r['name'] : '#' . $r['id'] }}</a> · {{ $n($r['amount']) }}</div>
                        @endif
                    </li>
                    @endforeach
                </ul>
                @endif
            </div>
            <div class="col-md-5">
                <h4>{{ $Crm::trans('deal.quotes') }}
                    @if($canAddQuote)<a class="btn btn-xs btn-default" href="{{ admin_url('data/sales_quote/create') }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Crm::trans('deal.new_quote') }}</a>@endif</h4>
                @if(count($quotes) === 0)<p class="text-muted">{{ $Crm::trans('deal.quotes_none') }}</p>@else
                <table class="table table-condensed">
                    <thead><tr><th>{{ $Crm::trans('deal.quote_title') }}</th><th>{{ $Crm::trans('deal.valid_until') }}</th><th style="text-align:right">{{ $Crm::trans('deal.total') }}</th></tr></thead>
                    <tbody>@foreach($quotes as $q)<tr>
                        <td><a href="{{ admin_url('data/sales_quote/' . $q['id']) }}">{{ $q['title'] !== '' ? $q['title'] : '#' . $q['id'] }}</a></td>
                        <td class="{{ !empty($q['valid_until']) && \App\Plugins\ExmentCRM\Metrics::day($q['valid_until']) < $today ? 'text-muted' : '' }}">{{ $q['valid_until'] ?: '—' }}</td>
                        <td style="text-align:right">{{ $n($q['total']) }}</td></tr>@endforeach</tbody>
                </table>
                @endif
                <h4>{{ $Crm::trans('deal.contracts') }}
                    @if($canAddContract)<a class="btn btn-xs btn-default" href="{{ admin_url('data/sales_contract/create') }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Crm::trans('deal.new_contract') }}</a>@endif</h4>
                @if(count($contracts) === 0)<p class="text-muted">{{ $Crm::trans('deal.contracts_none') }}</p>@else
                <table class="table table-condensed">
                    <thead><tr><th>{{ $Crm::trans('deal.contract_name') }}</th><th>{{ $Crm::trans('deal.term') }}</th><th style="text-align:right">{{ $Crm::trans('deal.amount') }}</th></tr></thead>
                    <tbody>@foreach($contracts as $c)<tr>
                        <td><a href="{{ admin_url('data/sales_contract/' . $c['id']) }}">{{ $c['name'] !== '' ? $c['name'] : '#' . $c['id'] }}</a>
                            @if($c['auto_renewal'])<span class="label label-info">{{ $Crm::trans('deal.auto_renewal') }}</span>@endif</td>
                        <td>{{ $c['start_date'] ?: '—' }} – {{ $c['end_date'] ?: '—' }}</td>
                        <td style="text-align:right">{{ $n($c['amount']) }}</td></tr>@endforeach</tbody>
                </table>
                @endif
            </div>
        </div>
    </div>
</div>
@if($canEdit)
@include($Crm::view('_move'), ['lostLabels' => $lostLabels, 'today' => $today])
@endif
