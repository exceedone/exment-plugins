@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($wd = explode(',', $A::trans('weekdays')))
<style>
.att-se h4{font-size:15px;font-weight:bold;margin:20px 0 8px}
.att-se-help{color:#6b7280;margin:0 0 10px;max-width:860px}
.att-se label{font-weight:normal;margin:0 14px 6px 0;cursor:pointer}
.att-se .sub{margin-left:22px}
.att-se select,.att-se input[type=text],.att-se input[type=number]{border:1px solid #d1d5db;border-radius:4px;padding:4px 6px}
table.att-se-t{border-collapse:collapse;font-size:13px;min-width:min(520px,100%)}
table.att-se-t th,table.att-se-t td{border:1px solid #e5e7eb;padding:6px 10px;vertical-align:middle}
table.att-se-t th{background:#f9fafb;font-weight:600}
</style>
<div class="box">
    <div class="box-body att-se">
        @include($A::view('_tabs'), ['active' => 'settings'])
        @if($flash)<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if($flashError)<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        @if($ready)
        <h4>{{ $A::trans('se.approvers') }}</h4>
        <p class="att-se-help">{{ $A::trans('se.approvers_help') }}</p>
        <table class="att-se-t">
            <thead><tr><th>{{ $A::trans('ho.org_name') }}</th><th>{{ $A::trans('se.approver') }}</th><th style="width:80px"></th></tr></thead>
            <tbody>
            @forelse($approvers as $org => $users)
                @foreach($users as $id)
                <tr>
                    <td>{{ $org === 0 ? $A::trans('ho.all') : ($orgs[$org] ?? '?') }}</td>
                    <td>{{ $names[$id] ?? '?' }}</td>
                    <td><form method="post" action="{{ $A::url('settings/approver') }}">@csrf<input type="hidden" name="remove" value="1"><input type="hidden" name="org" value="{{ $org }}"><input type="hidden" name="user" value="{{ $id }}"><button class="btn btn-danger btn-sm">{{ $A::trans('se.approver_remove') }}</button></form></td>
                </tr>
                @endforeach
            @empty
                <tr><td colspan="3" class="text-muted">{{ $A::trans('se.approver_none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <form method="post" action="{{ $A::url('settings/approver') }}" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:8px;align-items:center">
            @csrf
            <select name="org" aria-label="{{ $A::trans('ho.org_name') }}">
                @foreach($orgs as $id => $name)<option value="{{ $id }}" @if(intval($old['org'] ?? -1) === $id) selected @endif>{{ $name }}</option>@endforeach
                <option value="0" @if(intval($old['org'] ?? -1) === 0) selected @endif>{{ $A::trans('ho.all') }}</option>
            </select>
            <input type="text" name="person" value="{{ $old['person'] ?? '' }}" required maxlength="100" placeholder="{{ $A::trans('se.person_ph') }}" aria-label="{{ $A::trans('se.person_ph') }}" style="width:240px">
            <button class="btn btn-success btn-sm"><i class="fa fa-plus" aria-hidden="true"></i> {{ $A::trans('ho.add') }}</button>
        </form>

        <h4>{{ $A::trans('unit') }}</h4>
        <p class="att-se-help">{{ $A::trans('se.unit_help', ['y' => substr($unitFrom, 0, 4), 'm' => intval(substr($unitFrom, 5, 2))]) }}</p>
        @php($next = count($units) > 0 ? end($units) : 'half')
        @if($next !== $unit)<p class="att-se-help">{{ $A::trans('se.unit_next', ['y' => substr(array_key_last($units), 0, 4), 'm' => intval(substr(array_key_last($units), 5, 2)), 'unit' => $A::trans('unit_' . $next)]) }}</p>@endif
        <form method="post" action="{{ $A::url('approve/unit') }}">@csrf
            <select name="unit" aria-label="{{ $A::trans('unit') }}">
                @foreach(['half', 'month'] as $u)<option value="{{ $u }}" @if($next === $u) selected @endif>{{ $A::trans('unit_' . $u) }}</option>@endforeach
            </select>
            <button class="btn btn-primary btn-sm">{{ $A::trans('save') }}</button>
        </form>

        <form method="post" action="{{ $A::url('settings') }}">@csrf
            <h4>{{ $A::trans('se.rules') }}</h4>
            <p class="att-se-help">{{ $A::trans('se.rules_help') }}</p>

            <b>{{ $A::trans('se.break') }}</b>
            <div>
                <label><input type="radio" name="auto_break" value="1" @if(\App\Plugins\ExmentAttendance\Rules::autoBreak()) checked @endif> {{ $A::trans('se.break_auto') }}</label>
                <label><input type="radio" name="auto_break" value="0" @if(!\App\Plugins\ExmentAttendance\Rules::autoBreak()) checked @endif> {{ $A::trans('se.break_none') }}</label>
            </div>
            <p class="att-se-help">{{ $A::trans('se.break_help') }}</p>
            <b>{{ $A::trans('se.holiday') }}</b>
            <div><label><input type="radio" name="legal" value="0" @if($legal === null) checked @endif> {{ $A::trans('se.holiday_all') }}</label></div>
            <div><label><input type="radio" name="legal" value="1" @if($legal !== null) checked @endif> {{ $A::trans('se.holiday_legal') }}</label></div>
            <div class="sub">
                @foreach([0, 1, 2, 3, 4, 5, 6] as $w)
                    <label><input type="checkbox" name="legal_off[]" value="{{ $w }}" @if(in_array($w, $legal ?? [], true)) checked @endif> {{ $wd[$w] }}</label>
                @endforeach
            </div>
            <b>{{ $A::trans('se.midnight') }}</b>
            <div>
                <label><input type="radio" name="midnight" value="split" @if(\App\Plugins\ExmentAttendance\Rules::splitsAtMidnight()) checked @endif> {{ $A::trans('se.midnight_split') }}</label>
                <label><input type="radio" name="midnight" value="start" @if(!\App\Plugins\ExmentAttendance\Rules::splitsAtMidnight()) checked @endif> {{ $A::trans('se.midnight_start') }}</label>
            </div>
            <div style="margin:6px 0"><label for="att-shift">{{ $A::trans('se.shift') }}</label><input type="number" id="att-shift" name="shift_hours" min="8" max="36" value="{{ \App\Plugins\ExmentAttendance\Rules::shiftHours() }}" style="width:80px"></div>
            <div><label><input type="checkbox" name="self_approve" value="1" @if(\App\Plugins\ExmentAttendance\Rules::selfApprove()) checked @endif @if(!$A::isAdmin()) disabled @endif> {{ $A::trans('se.self') }}</label></div>
            @if(!$A::isAdmin())<p class="att-se-help sub">{{ $A::trans('se.self_admin') }}</p>@endif
            <button class="btn btn-primary btn-sm">{{ $A::trans('save') }}</button>
            <p class="att-se-help" style="margin-top:10px">{{ $A::trans('se.not_worked_out') }}</p>
        </form>
        @endif
    </div>
</div>
