@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($C = \App\Plugins\ExmentAttendance\Calc::class)
@php($T = \App\Plugins\ExmentAttendance\Timesheet::class)
@php($R = \App\Plugins\ExmentAttendance\Rules::class)
@php($kinds = \App\Plugins\ExmentAttendance\Schema::KINDS)
@php($wd = explode(',', $A::trans('weekdays')))
@php($base = isset($staff) ? $A::url('staff', strval($staff['id'])) : $A::url())
<style>
.att-top{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.att-punch .btn{font-size:18px;padding:10px 30px;margin-right:8px}
.att-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.att-tile{flex:1 1 120px;border:1px solid #e3e3e3;border-radius:6px;padding:8px 12px;background:#fff}
.att-tile .l{font-size:12px;color:#777}.att-tile .v{font-size:20px;font-weight:600}
.att-bar{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px;margin-bottom:8px}
.att-tag{display:inline-block;border-radius:4px;padding:1px 8px;font-size:12px;font-weight:600;margin-right:6px}
.att-draft,.att-returned{background:#fef3c7;color:#92400e}.att-applied{background:#dbeafe;color:#1e40af}.att-approved{background:#dcfce7;color:#166534}
table.att{width:100%;border-collapse:collapse;background:#fff}
table.att th,table.att td{border:1px solid #ddd;padding:3px 6px;text-align:center;white-space:nowrap}
table.att th{background:#f4f4f4}
table.att td.n{text-align:right}table.att td.l{text-align:left;white-space:normal}
table.att .att-out{color:#dc2626;font-weight:600}table.att .att-in{color:#15803d}table.att .att-pt{color:#4b5563}
table.att tr.sat td{background:#eff6ff}table.att tr.sun td{background:#fef2f2}
table.att tr.sat td.d{color:#1d4ed8;font-weight:600}table.att tr.sun td.d{color:#dc2626;font-weight:600}
table.att tr.today td{background:#fffbea}
table.att tr.err td{background:#fdecea}
table.att input,table.att select{border:1px solid #bbb;border-radius:3px;padding:1px 4px;height:26px}
table.att input[type=time]{width:96px}table.att input.br{width:64px}.att-scroll{overflow-x:auto}table.att td.ed{white-space:nowrap}table.att label.nd{display:inline-flex;align-items:center;gap:3px;margin:0 0 0 6px;font-weight:normal;font-size:12px;vertical-align:middle;cursor:pointer}table.att label.nd input{margin:0}table.att input.note{width:100%;min-width:160px}
.att-warn{display:inline-block;color:#92400e;background:#fef3c7;border-radius:3px;padding:0 6px;font-size:12px;margin-top:2px}
.att-err{color:#b91c1c;font-size:12px}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-clock-o" aria-hidden="true"></i> @if(isset($staff)){{ $A::trans('staff_title', ['name' => $staff['name']]) }}@else{{ $A::trans('title') }}@endif</h3>
        <div class="box-tools">@if(isset($staff))<a class="btn btn-default btn-sm" href="{{ $staff['back'] }}">&lsaquo; {{ $A::trans('back_to_list') }}</a>@endif</div>
    </div>
    <div class="box-body">
        @if(!isset($staff) && !empty($isApprover))@include($A::view('_tabs'), ['active' => 'sheet'])@endif
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif

        @if(!isset($staff))
        @foreach($periods as $p)@if($p['status'] === 'returned')<div class="alert alert-warning" role="alert">{{ $A::trans('returned_notice', ['half' => $A::trans('half' . $p['half']), 'reason' => $p['reason']]) }}</div>@endif @endforeach
        @if(!empty($forgotten))<div class="alert alert-warning" role="alert">{{ $A::trans('forgotten', ['date' => intval(substr($forgotten, 5, 2)) . '/' . intval(substr($forgotten, 8, 2))]) }}</div>@endif
        <div class="att-top">
            <form method="post" action="{{ $A::url('punch') }}" class="att-punch">
                {{ csrf_field() }}
                <button type="submit" name="type" value="in" class="btn btn-primary" @if(!empty($todayRow['punch_in']) || $todayRow['locked']) disabled @endif>
                    {{ !empty($todayRow['punch_in']) ? $A::trans('punch_in_done', ['time' => $todayRow['punch_in']]) : $A::trans('punch_in') }}
                </button>
                <button type="submit" name="type" value="out" class="btn btn-warning" @if((empty($todayRow['punch_in']) && $todayRow['start'] === '') || $todayRow['locked']) disabled @endif>
                    {{ !empty($todayRow['punch_out']) ? $A::trans('punch_out_again', ['time' => $todayRow['punch_out']]) : $A::trans('punch_out') }}
                </button>
            </form>
            <div class="text-right">
                <b style="font-size:16px">{{ $A::trans('today', ['date' => intval(substr($today, 5, 2)) . '/' . intval(substr($today, 8, 2)), 'w' => $wd[intval(date('w', strtotime($today)))]]) }}</b><br>
                <span class="text-muted">{{ $A::trans('punch_help') }}</span> <a href="{{ $A::url('mobile') }}" style="margin-left:8px"><i class="fa fa-mobile" aria-hidden="true"></i> {{ $A::trans('mobile_link') }}</a>
            </div>
        </div>
        @endif

        <div class="att-bar">
            <div>
                <a class="btn btn-default btn-sm" href="{{ $base }}?{{ http_build_query(['month' => $prev] + ($staff['filter'] ?? [])) }}">&lsaquo; {{ $A::trans('prev') }}</a>
                <b style="font-size:16px;margin:0 10px">{{ $A::trans('month', ['y' => substr($month, 0, 4), 'm' => intval(substr($month, 5, 2))]) }}</b>
                <a class="btn btn-default btn-sm" href="{{ $base }}?{{ http_build_query(['month' => $next] + ($staff['filter'] ?? [])) }}">{{ $A::trans('next') }} &rsaquo;</a>
            </div>
            <div>
                @foreach($periods as $p)
                    <span class="att-tag att-{{ $p['status'] }}">{{ $A::trans('half' . $p['half']) }}　{{ $A::trans('status.' . $p['status']) }}</span>
                @endforeach
            </div>
        </div>

        <div class="att-tiles">
            <div class="att-tile"><div class="l">{{ $A::trans('t.days') }}</div><div class="v">{{ $totals['days'] }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.work') }}</div><div class="v">{{ $C::hm($totals['work']) ?: '0:00' }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.overtime') }}</div><div class="v">{{ $C::hm($totals['overtime']) ?: '0:00' }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.night') }}</div><div class="v">{{ $C::hm($totals['night']) ?: '0:00' }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.holiday') }}</div><div class="v">{{ $C::hm($totals['holiday']) ?: '0:00' }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.paid') }}</div><div class="v">{{ $totals['paid'] }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.transfer_off') }}</div><div class="v">{{ $totals['transfer_off'] }}</div></div>
            <div class="att-tile"><div class="l">{{ $A::trans('t.comp_off') }}</div><div class="v">{{ $totals['comp_off'] }}</div></div>
        </div>

        <form method="post" action="{{ $A::url('save') }}" id="att-form">
            {{ csrf_field() }}
            <input type="hidden" name="month" value="{{ $month }}">
            <div class="att-scroll"><table class="att">
                <tr>
                    <th>{{ $A::trans('c.date') }}</th><th>{{ $A::trans('c.kind') }}</th><th>{{ $A::trans('c.punch') }}</th>
                    <th>{{ $A::trans('c.start') }}</th><th>{{ $A::trans('c.end') }}</th><th>{{ $A::trans('c.break') }}</th><th>{{ $A::trans('c.night_break') }}</th><th>{{ $A::trans('c.away') }}</th><th>{{ $A::trans('c.night_away') }}</th>
                    <th>{{ $A::trans('c.work') }}</th><th>{{ $A::trans('c.overtime') }}</th><th>{{ $A::trans('c.night') }}</th><th style="width:30%">{{ $A::trans('c.note') }}</th>
                </tr>
                @foreach($days as $date => $d)
                    @php($o = ($d['locked'] ? null : ($old[$date] ?? null)))
                    @php($kind = $o['kind'] ?? $d['kind'])
                    @php($pEnd = $d['punch_out'])
                    @php($span = $C::span($d['start'], $d['end'], $d['next_day']))
                    @php($manual = !$d['locked'] && $kind === 'work' && $pEnd !== '' && $d['end'] !== '' && abs(($C::minutes($pEnd) ?? 0) - ($C::minutes($d['end']) ?? 0)) > 15 && $d['note'] === '')
                    <tr class="{{ ($d['weekday'] === 0 || $d['holiday'] !== null) ? 'sun' : (($d['weekday'] === 6 || $C::defaultKind($date) === 'off') ? 'sat' : '') }} {{ $date === $today ? 'today' : '' }} {{ isset($errors[$date]) ? 'err' : '' }}">
                        <td class="d">{{ intval(substr($date, 5, 2)) }}/{{ $d['day'] }}（{{ $wd[$d['weekday']] }}）@if($d['holiday'])<br><small>{{ $d['holiday'] }}</small>@endif</td>
                        @if($d['locked'] || isset($staff))
                            <td>{{ isset($kinds[$kind]) ? $A::trans('kind.' . $kind) : '' }}</td>
                            @include($A::view('_punch'))
                            <td>{{ $C::hm($C::minutes($d['start'])) }}</td><td>@if($d['next_day'] && $d['end'] !== ''){{ $A::trans('next_day_short') }}@endif{{ $C::hm($C::minutes($d['end'])) }}</td><td>{{ $d['break_auto'] !== '' ? $d['break_auto'] : $d['break'] }}@if($d['break_auto'] !== '')<br><small class="text-muted">{{ $A::trans('auto') }}</small>@endif</td><td>{{ $d['night_break'] }}</td><td>{{ $d['away'] }}</td><td>{{ $d['night_away'] }}</td>
                        @else
                            <td><select name="days[{{ $date }}][kind]" aria-label="{{ $A::trans('c.kind') }} {{ $date }}">
                                <option value=""></option>
                                @foreach($kinds as $k => $label)<option value="{{ $k }}" @if($k === $kind) selected @endif>{{ $A::trans('kind.' . $k) }}</option>@endforeach
                            </select></td>
                            @include($A::view('_punch'))
                            <td><input type="time" name="days[{{ $date }}][start]" value="{{ $o['start'] ?? $d['start'] }}" aria-label="{{ $A::trans('c.start') }} {{ $date }}"></td>
                            <td class="ed"><input type="time" name="days[{{ $date }}][end]" value="{{ $o['end'] ?? $d['end'] }}" aria-label="{{ $A::trans('c.end') }} {{ $date }}"><label class="nd"><input type="checkbox" name="days[{{ $date }}][next_day]" value="1" @if(isset($o) ? !empty($o['next_day']) : $d['next_day']) checked @endif> {{ $A::trans('next_day') }}</label></td>
                            <td><input type="text" class="br" name="days[{{ $date }}][break]" value="{{ $o['break'] ?? $d['break'] }}" placeholder="{{ $R::autoBreak() ? trim($A::trans('auto') . ' ' . $d['break_auto']) : '' }}" aria-label="{{ $A::trans('c.break') }} {{ $date }}"></td>
                            <td><input type="text" class="br" name="days[{{ $date }}][night_break]" value="{{ $o['night_break'] ?? $d['night_break'] }}" placeholder="0:00" aria-label="{{ $A::trans('c.night_break') }} {{ $date }}"></td>
                            <td><input type="text" class="br" name="days[{{ $date }}][away]" value="{{ $o['away'] ?? $d['away'] }}" placeholder="0:00" aria-label="{{ $A::trans('c.away') }} {{ $date }}"></td>
                            <td><input type="text" class="br" name="days[{{ $date }}][night_away]" value="{{ $o['night_away'] ?? $d['night_away'] }}" placeholder="0:00" aria-label="{{ $A::trans('c.night_away') }} {{ $date }}"></td>
                        @endif
                        <td class="n">{{ $C::hm($d['work']) }}</td>
                        <td class="n">{{ $C::hm($d['overtime']) }}</td>
                        <td class="n">{{ $C::hm($d['night']) }}</td>
                        <td class="l">
                            @if($d['locked'] || isset($staff)){{ $d['note'] }}@else<input type="text" class="note" name="days[{{ $date }}][note]" value="{{ $o['note'] ?? $d['note'] }}" maxlength="200" aria-label="{{ $A::trans('c.note') }} {{ $date }}">@endif
                            @if($manual)<span class="att-warn">{{ $A::trans('warn_manual') }}</span>@endif
                            @if(in_array($kind, $C::WITH_TIMES, true) && isset($span) && $span > 16 * 60)<span class="att-warn">{{ $A::trans('warn_long', ['h' => $C::hm($span)]) }}</span>@endif
                            @if($d['away'] !== '' && $d['night_away'] === '' && $C::hasNight($d['start'], $d['end'], $d['next_day']))<span class="att-warn">{{ $A::trans('warn_night_away') }}</span>@endif
                            @if(!$R::autoBreak() && $d['work'] > 360 && $d['break'] === '')<span class="att-warn">{{ $A::trans('warn_break') }}</span>@endif
                            @if(isset($errors[$date]))<div class="att-err">{{ $errors[$date] }}</div>@endif
                        </td>
                    </tr>
                @endforeach
            </table></div>
            <div class="att-bar" style="margin-top:10px">
                <span class="text-muted">{{ $A::trans('help') }}</span>
                <span>
                    @if(!isset($staff) && count(array_filter($days, function ($d) { return !$d['locked']; })) > 0)<button type="submit" class="btn btn-primary">{{ $A::trans('save') }}</button>@endif
                </span>
            </div>
        </form>
        @if(!isset($staff))
        <div class="text-right">
            @foreach($periods as $p)
                @php($blank = $T::labels($T::blank($T::within($days, $p))))
                @php($msg = $A::trans('apply_confirm', ['half' => $A::trans('half' . $p['half'])]) . (count($blank) > 0 ? "\n\n" . $A::trans('apply_blank', ['days' => implode('、', $blank)]) : ''))
                <form method="post" action="{{ $A::url('apply') }}" style="display:inline" data-confirm="{{ $msg }}" onsubmit="return confirm(this.dataset.confirm)">
                    {{ csrf_field() }}
                    <input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="half" value="{{ $p['half'] }}">
                    <button type="submit" class="btn btn-default" @if($p['locked'] || $month > $T::lastMonth()) disabled @endif>{{ $A::trans('apply', ['half' => $A::trans('half' . $p['half'])]) }}</button>
                </form>
            @endforeach
            @if($month > $T::lastMonth())<p class="text-muted">{{ $A::trans('error.far') }}</p>@endif
        </div>
        @endif
    </div>
</div>
<script>
(function () {
    // 区分を休み関連（休み・有給・欠勤・振替休日・代休）に変えたら、その行の時間を消す。消したあとも時間は入れられる
    var timed = @json(\App\Plugins\ExmentAttendance\Calc::TIMED);
    var form = document.getElementById('att-form');
    if (!form || form.dataset.attBound) { return; }
    form.dataset.attBound = '1';
    function fields(row) { return row.querySelectorAll('input[name$="[start]"],input[name$="[end]"],input[name$="[break]"],input[name$="[night_break]"],input[name$="[away]"],input[name$="[night_away]"],input[name$="[next_day]"]'); }
    function apply(select, clear) {
        var row = select.closest('tr'), on = timed.indexOf(select.value) >= 0 || select.value === '';
        fields(row).forEach(function (el) {
            if (!on && clear) { if (el.type === 'checkbox') { el.checked = false; } else { el.value = ''; } }
            el.disabled = false;
        });
    }
    form.querySelectorAll('select[name$="[kind]"]').forEach(function (s) { apply(s, false); });
    form.addEventListener('change', function (e) {
        if (e.target.matches('select[name$="[kind]"]')) { apply(e.target, true); }
    });
    // 時刻の欄は Delete・Backspace で時と分をまとめて消す
    form.addEventListener('keydown', function (e) {
        if (e.target.matches('input[type=time]') && (e.key === 'Delete' || e.key === 'Backspace')) {
            e.preventDefault();
            e.target.value = '';
            e.target.dispatchEvent(new Event('change', {bubbles: true}));
        }
    });
    // 保存のとき、入れられなくした欄も送る（空として）
    form.addEventListener('submit', function () {
        form.querySelectorAll('input:disabled').forEach(function (el) { el.disabled = false; });
    });
})();
</script>
