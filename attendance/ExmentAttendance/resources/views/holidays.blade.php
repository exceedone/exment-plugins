@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($wd = explode(',', $A::trans('weekdays')))
<style>
table.att-ho{border-collapse:collapse;font-size:13px;min-width:520px}
table.att-ho th,table.att-ho td{border:1px solid #e5e7eb;padding:6px 10px;vertical-align:middle}
table.att-ho th{background:#f9fafb;font-weight:600}
table.att-ho input[type=text]{width:100%;border:1px solid #d1d5db;border-radius:4px;padding:4px 6px}
.att-ho-help{color:#6b7280;margin:0 0 12px}
.att-ho-wk label{display:inline-flex;align-items:center;gap:4px;margin:0 14px 0 0;font-weight:normal;font-size:14px;cursor:pointer}
.att-ho-wk label.s0{color:#dc2626}.att-ho-wk label.s6{color:#2563eb}
.att-ho-nat{color:#6b7280;font-size:12px;columns:2;max-width:620px;margin:0;padding-left:18px}
h4.att-ho-h{font-size:15px;font-weight:bold;margin:18px 0 8px}
</style>
<div class="box">
    <div class="box-body">
        @include($A::view('_tabs'), ['active' => 'holidays'])
        @if($flash)<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if($flashError)<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        <p class="att-ho-help">{{ $A::trans('ho.help') }}</p>

        @if($ready)
        <h4 class="att-ho-h">{{ $A::trans('ho.weekly_company') }}</h4>
        <form method="post" action="{{ $A::url('holidays/weekly') }}" class="att-ho-wk">
            @csrf<input type="hidden" name="year" value="{{ $year }}">
            @foreach([1, 2, 3, 4, 5, 6, 0] as $w)
                <label class="s{{ $w }}"><input type="checkbox" name="weekly[]" value="{{ $w }}" @if(in_array($w, $weekly, true)) checked @endif> {{ $wd[$w] }}</label>
            @endforeach
            <button class="btn btn-primary btn-sm">{{ $A::trans('ho.weekly_save') }}</button>
            <p class="att-ho-help" style="margin:6px 0 0">{{ $A::trans('ho.weekly_help') }}</p>
        </form>

        <h4 class="att-ho-h">{{ $A::trans('ho.org') }}</h4>
        <p class="att-ho-help">{{ $A::trans('ho.org_help') }}</p>
        @if(count($orgs) === 0)
            <p class="text-muted">{{ $A::trans('ho.org_none') }}</p>
        @else
        <table class="att-ho att-ho-wk">
            <thead><tr><th style="width:200px">{{ $A::trans('ho.org_name') }}</th><th style="width:150px"></th><th>{{ $A::trans('ho.weekly') }}</th><th style="width:80px"></th></tr></thead>
            <tbody>
            @foreach($orgs as $id => $name)
                @php($own = isset($orgWeekly[$id]))
                <tr id="org-{{ $id }}">
                    <td>{{ $name }}</td>
                    <td><label><input type="checkbox" form="og-{{ $id }}" name="same" value="1" class="og-same" @if(!$own) checked @endif> {{ $A::trans('ho.org_same') }}</label></td>
                    <td class="og-days">
                        @foreach([1, 2, 3, 4, 5, 6, 0] as $w)
                            <label class="s{{ $w }}"><input type="checkbox" form="og-{{ $id }}" name="weekly[]" value="{{ $w }}" @if(in_array($w, $own ? $orgWeekly[$id] : $weekly, true)) checked @endif @if(!$own) disabled @endif> {{ $wd[$w] }}</label>
                        @endforeach
                    </td>
                    <td><form id="og-{{ $id }}" method="post" action="{{ $A::url('holidays/org') }}">@csrf<input type="hidden" name="org" value="{{ $id }}"><input type="hidden" name="year" value="{{ $year }}"><button class="btn btn-primary btn-sm">{{ $A::trans('pl.update') }}</button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <h4 class="att-ho-h" id="main">{{ $A::trans('ho.main') }}</h4>
        <p class="att-ho-help">{{ $A::trans('ho.main_help') }}</p>
        @if(count($multi) === 0)
            <p class="text-muted">{{ $A::trans('ho.main_none') }}</p>
        @else
        <table class="att-ho">
            <thead><tr><th style="width:200px">{{ $A::trans('ho.person') }}</th><th>{{ $A::trans('ho.main_org') }}</th><th style="width:80px"></th></tr></thead>
            <tbody>
            @foreach($multi as $uid => $p)
                <tr>
                    <td>{{ $p['name'] }}</td>
                    <td><select form="mo-{{ $uid }}" name="org" aria-label="{{ $A::trans('ho.main_org') }} {{ $p['name'] }}" style="border:1px solid #d1d5db;border-radius:4px;padding:4px 6px;min-width:220px">
                        <option value="0">{{ $A::trans('ho.main_auto', ['name' => reset($p['orgs'])]) }}</option>
                        @foreach($p['orgs'] as $oid => $oname)<option value="{{ $oid }}" @if(($mains[$uid] ?? 0) === $oid) selected @endif>{{ $oname }}</option>@endforeach
                    </select>
                    <span class="text-muted" style="margin-left:8px">{{ $A::trans('ho.belongs') }}：{{ implode('、', $p['orgs']) }}</span></td>
                    <td><form id="mo-{{ $uid }}" method="post" action="{{ $A::url('holidays/main') }}">@csrf<input type="hidden" name="user" value="{{ $uid }}"><input type="hidden" name="year" value="{{ $year }}"><button class="btn btn-primary btn-sm">{{ $A::trans('pl.update') }}</button></form></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <h4 class="att-ho-h">{{ $A::trans('ho.days') }}</h4>
        <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px">
            <a class="btn btn-default btn-sm" href="{{ $A::url('holidays') }}?year={{ $year - 1 }}">&laquo; {{ $A::trans('ho.prev') }}</a>
            <b style="font-size:16px">{{ $A::trans('ho.year', ['year' => $year]) }}</b>
            <a class="btn btn-default btn-sm" href="{{ $A::url('holidays') }}?year={{ $year + 1 }}">{{ $A::trans('ho.next') }} &raquo;</a>
            <span class="text-muted">{{ $A::trans('ho.count', ['count' => count($days)]) }}</span>
        </div>
        <table class="att-ho">
            <thead><tr><th style="width:150px">{{ $A::trans('ho.date') }}</th><th>{{ $A::trans('ho.name') }}</th><th style="width:200px">{{ $A::trans('ho.org_name') }}</th><th style="width:80px">{{ $A::trans('ho.kind') }}</th><th style="width:80px"></th></tr></thead>
            <tbody>
            @forelse($days as $d)
                @php($w = intval(date('w', strtotime($d['date']))))
                @php($md = intval(substr($d['date'], 5, 2)) . '/' . intval(substr($d['date'], 8, 2)))
                @php($msg = $A::trans('ho.delete_confirm', ['date' => $md]))
                <tr>
                    <td>{{ intval(substr($d['date'], 5, 2)) }}/{{ intval(substr($d['date'], 8, 2)) }}（{{ $wd[$w] }}）</td>
                    <td>{{ $d['name'] }}</td>
                    <td>{{ $d['org'] > 0 ? ($orgs[$d['org']] ?? '?') : $A::trans('ho.all') }}</td>
                    <td @if($d['kind'] === 'work') style="color:#15803d;font-weight:bold" @endif>{{ $A::trans('ho.kind_' . $d['kind']) }}</td>
                    <td><form method="post" action="{{ $A::url('holidays/delete') }}" data-confirm="{{ $msg }}" onsubmit="return confirm(this.dataset.confirm)">@csrf<input type="hidden" name="id" value="{{ $d['id'] }}"><input type="hidden" name="year" value="{{ $year }}"><button class="btn btn-danger btn-sm">{{ $A::trans('pl.delete') }}</button></form></td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">{{ $A::trans('ho.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="post" action="{{ $A::url('holidays') }}" style="margin-top:12px;display:flex;flex-wrap:wrap;gap:8px;align-items:center;background:#f0f9ff;padding:10px;border-radius:6px;max-width:820px">
            @csrf
            <input type="date" name="from" value="{{ $old['from'] ?? '' }}" required aria-label="{{ $A::trans('ho.from') }}"> <span>{{ $A::trans('ho.from') }}</span>
            <input type="date" name="to" value="{{ $old['to'] ?? '' }}" aria-label="{{ $A::trans('ho.to') }}"> <span>{{ $A::trans('ho.to') }}</span>
            <input type="text" name="name" value="{{ $old['name'] ?? '' }}" required maxlength="50" placeholder="{{ $A::trans('ho.name_ph') }}" aria-label="{{ $A::trans('ho.name') }}" style="width:200px;border:1px solid #d1d5db;border-radius:4px;padding:4px 6px">
            <select name="org" aria-label="{{ $A::trans('ho.org_name') }}" style="border:1px solid #d1d5db;border-radius:4px;padding:4px 6px">
                <option value="0">{{ $A::trans('ho.all') }}</option>
                @foreach($orgs as $id => $name)<option value="{{ $id }}" @if(intval($old['org'] ?? 0) === $id) selected @endif>{{ $name }}</option>@endforeach
            </select>
            <select name="kind" aria-label="{{ $A::trans('ho.kind') }}" style="border:1px solid #d1d5db;border-radius:4px;padding:4px 6px">
                <option value="off">{{ $A::trans('ho.kind_off') }}</option>
                <option value="work" @if(($old['kind'] ?? '') === 'work') selected @endif>{{ $A::trans('ho.kind_work') }}</option>
            </select>
            <button class="btn btn-success btn-sm"><i class="fa fa-plus" aria-hidden="true"></i> {{ $A::trans('ho.add') }}</button>
        </form>
        <p class="att-ho-help" style="margin-top:8px">{{ $A::trans('ho.help2') }}</p>

        <h4 class="att-ho-h">{{ $A::trans('ho.national') }}</h4>
        <ul class="att-ho-nat">
            @foreach($national as $date => $name)<li>{{ intval(substr($date, 5, 2)) }}/{{ intval(substr($date, 8, 2)) }}（{{ $wd[intval(date('w', strtotime($date)))] }}）{{ $name }}</li>@endforeach
        </ul>
        @endif
    </div>
</div>
<script>
(function () {
    // 「会社と同じ」を外すと、その部署の曜日を選べるようにする
    document.querySelectorAll('.og-same').forEach(function (c) {
        c.addEventListener('change', function () {
            c.closest('tr').querySelectorAll('.og-days input').forEach(function (el) { el.disabled = c.checked; });
        });
    });
})();
</script>
