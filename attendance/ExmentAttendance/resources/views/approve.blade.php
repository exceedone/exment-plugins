@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($C = \App\Plugins\ExmentAttendance\Calc::class)
@php($link = function (array $change) use ($A, $month, $half, $filter) { return $A::url('approve') . '?' . http_build_query(array_filter($change + ['month' => $month, 'half' => $half] + $filter, function ($v) { return $v !== null; })); })
@php($keep = ['month' => $month, 'half' => $half] + $filter)
@php($prevMonth = date('Y-m', strtotime($month . '-01 -1 month')))
@php($nextMonth = date('Y-m', strtotime($month . '-01 +1 month')))
<style>
.att-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.att-tile{flex:1 1 120px;border:1px solid #e3e3e3;border-radius:6px;padding:8px 12px;background:#fff}
a.att-tile{color:inherit;text-decoration:none}a.att-tile:hover{background:#f9fafb}.att-tile.on{border-color:#3b82f6;box-shadow:0 0 0 1px #3b82f6}
.att-tile .l{font-size:12px;color:#777}.att-tile .v{font-size:20px;font-weight:600}
.att-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px}
.att-tag{display:inline-block;border-radius:4px;padding:1px 8px;font-size:12px;font-weight:600}
.att-draft,.att-returned{background:#fef3c7;color:#92400e}.att-applied{background:#dbeafe;color:#1e40af}.att-approved{background:#dcfce7;color:#166534}
table.att{width:100%;border-collapse:collapse;background:#fff}
table.att th,table.att td{border:1px solid #ddd;padding:4px 8px;text-align:center;white-space:nowrap}
table.att th{background:#f4f4f4}table.att td.n{text-align:right}table.att td.l{text-align:left;white-space:normal}
.att-return summary{cursor:pointer;color:#b91c1c;list-style:none;display:inline-block}
.att-return[open] summary{margin-bottom:4px}
.att-return input[type=text]{width:220px;height:26px;border:1px solid #bbb;border-radius:3px;padding:1px 4px}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('approve_title') }}</h3>
    </div>
    <div class="box-body">
        @include($A::view('_tabs'), ['active' => 'approve'])
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif

        <div class="att-bar">
            <div>
                <a class="btn btn-default btn-sm" href="{{ $link(['month' => $prevMonth, 'page' => null]) }}">&lsaquo; {{ $A::trans('prev') }}</a>
                <b style="font-size:16px;margin:0 10px">{{ $A::trans('month', ['y' => substr($month, 0, 4), 'm' => intval(substr($month, 5, 2))]) }}</b>
                <a class="btn btn-default btn-sm" href="{{ $link(['month' => $nextMonth, 'page' => null]) }}">{{ $A::trans('next') }} &rsaquo;</a>
                <span style="margin-left:14px">
                    @if($unit === 'half')
                    @foreach([1, 2] as $h)
                        <a class="btn btn-sm {{ $h === $half ? 'btn-primary' : 'btn-default' }}" href="{{ $link(['half' => $h, 'page' => null]) }}">{{ $A::trans('half' . $h) }}</a>
                    @endforeach
                    @endif
                </span>
            </div>
            <div class="text-muted">{{ $period['from'] }} 〜 {{ $period['to'] }}
                @if(count($orgs) > 0)
                <form method="get" action="{{ $A::url('approve') }}" style="display:inline-flex;align-items:center;gap:6px;margin-left:14px">
                    @foreach(array_diff_key($keep, ['org' => 1, 'page' => 1]) as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <label for="att-org" style="margin:0;font-weight:normal">{{ $A::trans('ho.org_name') }}</label>
                    <select id="att-org" name="org" style="border:1px solid #d1d5db;border-radius:4px;padding:2px 6px;max-width:220px">
                        <option value="">{{ $A::trans('a.org_all') }}</option>
                        @foreach($orgs as $id => $name)<option value="{{ $id }}" @if(intval($filter['org'] ?? 0) === $id) selected @endif>{{ $name }}</option>@endforeach
                    </select>
                    <button class="btn btn-default btn-sm">{{ $A::trans('a.narrow') }}</button>
                </form>
                @endif
            </div>
        </div>

        <div class="att-tiles">
            @foreach([['', $A::trans('a.people'), $people, 'inherit'], ['approved', $A::trans('status.approved'), $count['approved'], '#166534'], ['applied', $A::trans('status.applied'), $count['applied'], '#1e40af'], ['open', $A::trans('a.not_applied'), $count['draft'] + $count['returned'], '#92400e']] as [$state, $label, $n, $color])
                <a class="att-tile {{ ($filter['status'] ?? '') === $state ? 'on' : '' }}" href="{{ $link(['status' => $state === '' ? null : $state, 'page' => null]) }}" @if(($filter['status'] ?? '') === $state) aria-current="true" @endif><div class="l">{{ $label }}</div><div class="v" style="color:{{ $color }}">{{ $n }}</div></a>
            @endforeach
        </div>

        <form method="post" action="{{ $A::url('approve') }}" id="att-approve">
            {{ csrf_field() }}
            @foreach($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        </form>
        <div style="overflow-x:auto"><table class="att">
            <tr>
                <th><input type="checkbox" aria-label="{{ $A::trans('a.all') }}" onclick="document.querySelectorAll('.att-pick').forEach(function(c){c.checked=this.checked}.bind(this))"></th>
                <th>{{ $A::trans('a.name') }}</th><th>{{ $A::trans('t.days') }}</th><th>{{ $A::trans('t.work') }}</th><th>{{ $A::trans('t.overtime') }}</th>
                <th>{{ $A::trans('t.night') }}</th><th>{{ $A::trans('t.paid') }}</th><th>{{ $A::trans('t.transfer_off') }}</th><th>{{ $A::trans('t.comp_off') }}</th><th>{{ $A::trans('a.status') }}</th><th style="width:28%">{{ $A::trans('a.check') }}</th><th></th>
            </tr>
            @foreach($rows as $r)
                <tr>
                    <td>@if($r['status'] === 'applied' && $r['decide'])<input type="checkbox" class="att-pick" form="att-approve" name="users[]" value="{{ $r['id'] }}" aria-label="{{ $r['name'] }}">@endif</td>
                    <td class="l">{{ $r['name'] }}@if($r['orgs'] !== '')<br><small class="text-muted">{{ $r['orgs'] }}</small>@endif</td>
                    <td class="n">{{ $r['totals']['days'] }}</td>
                    <td class="n">{{ $C::hm($r['totals']['work']) ?: '0:00' }}</td>
                    <td class="n">{{ $C::hm($r['totals']['overtime']) }}</td>
                    <td class="n">{{ $C::hm($r['totals']['night']) }}</td>
                    <td class="n">{{ $r['totals']['paid'] ?: '' }}</td><td class="n">{{ $r['totals']['transfer_off'] ?: '' }}</td><td class="n">{{ $r['totals']['comp_off'] ?: '' }}</td>
                    <td><span class="att-tag att-{{ $r['status'] }}">{{ $A::trans('status.' . $r['status']) }}</span></td>
                    <td class="l">
                        @if($r['outside'] > 0)<div class="text-danger"><i class="fa fa-map-marker" aria-hidden="true"></i> {{ $A::trans('a.outside', ['count' => $r['outside']]) }}</div>@endif
                        @if($r['no_point'] > 0)<div class="text-muted">{{ $A::trans('a.no_point', ['count' => $r['no_point']]) }}</div>@endif
                        @if($r['empty'] > 0 && in_array($r['status'], ['applied', 'approved'], true))<div class="text-danger">{{ $A::trans('a.empty', ['count' => $r['empty']]) }}</div>@endif
                        @if($r['self'])<div class="text-muted">{{ $A::trans('a.self') }}</div>@endif
                        @if($r['missing'] > 0)<div class="text-danger">{{ $A::trans('a.missing', ['count' => $r['missing']]) }}</div>@endif
                        @if($r['status'] === 'returned' && $r['reason'] !== '')<div class="text-muted">{{ $A::trans('a.reason', ['reason' => $r['reason']]) }}</div>@endif
                        @if(in_array($r['status'], ['applied', 'approved'], true) && !$r['decide'])
                            <div class="text-muted">{{ $A::trans('a.own') }}</div>
                        @elseif(in_array($r['status'], ['applied', 'approved'], true))
                            <details class="att-return">
                                <summary>{{ $A::trans('a.return') }}</summary>
                                <form method="post" action="{{ $A::url('return') }}">
                                    {{ csrf_field() }}
                                    @foreach($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach<input type="hidden" name="user" value="{{ $r['id'] }}">
                                    <input type="text" name="reason" maxlength="200" required placeholder="{{ $A::trans('a.reason_placeholder') }}" aria-label="{{ $A::trans('a.reason_label', ['name' => $r['name']]) }}">
                                    <button type="submit" class="btn btn-danger btn-xs">{{ $A::trans('a.return_button') }}</button>
                                </form>
                            </details>
                        @endif
                    </td>
                    <td><a class="btn btn-default btn-xs" href="{{ $A::url('staff', strval($r['id'])) }}?{{ http_build_query($keep) }}">{{ $A::trans('a.open') }}</a></td>
                </tr>
            @endforeach
            @if(count($rows) === 0)<tr><td colspan="12" class="text-muted">{{ $A::trans('a.nobody') }}</td></tr>@endif
        </table></div>
        @if($pages > 1)
        <div class="att-bar" style="margin-top:10px;justify-content:center">
            @if($page > 1)<a class="btn btn-default btn-sm" href="{{ $link(['page' => $page - 1]) }}" rel="prev">&lsaquo; {{ $A::trans('a.page_prev') }}</a>@endif
            <span>{{ $A::trans('a.page', ['page' => $page, 'pages' => $pages, 'from' => ($page - 1) * $per + 1, 'to' => ($page - 1) * $per + count($rows), 'count' => $found]) }}</span>
            @if($page < $pages)<a class="btn btn-default btn-sm" href="{{ $link(['page' => $page + 1]) }}" rel="next">{{ $A::trans('a.page_next') }} &rsaquo;</a>@endif
        </div>
        @endif
        <div class="att-bar" style="margin-top:10px">
            <span class="text-muted">{{ $A::trans('a.help') }}</span>
            <button type="submit" form="att-approve" class="btn btn-success" @if($count['applied'] === 0) disabled @endif>{{ $A::trans('a.approve_button') }}</button>
        </div>
    </div>
</div>
