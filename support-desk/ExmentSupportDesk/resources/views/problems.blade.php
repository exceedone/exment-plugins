@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'problems'])
<div class="sd-head">
    <h1>{{ $T('v_problems.problems') }}</h1>
    <span class="sd-sub">{{ $T('v_problems.groups_of_tickets_with_the') }}</span>
</div>

<div class="sd-card">
    <div class="sd-row" style="justify-content:space-between;margin-bottom:10px">
        <span class="sd-sub">{{ $all ? $T('v_problems.all_problems') : $T('v_problems.investigating_known_error') }}{{ $T('v_problems.newest_first_up_to_200') }}</span>
        <a class="sd-btn small" href="{{ $Its::url('problems') . ($all ? '' : '?all=1') }}">{{ $all ? $T('v_problems.open_only') : $T('v_problems.show_all') }}</a>
    </div>
    @if(empty($rows))
    <div class="sd-emptybox">{{ $T('v_problems.no_problems') }}</div>
    @else
    <div class="sd-scroll">
    <table class="sd-table">
        <thead><tr><th scope="col">{{ $T('v_problems.number') }}</th><th scope="col">{{ $T('v_problems.subject') }}</th><th scope="col">{{ $T('v_problems.status') }}</th><th scope="col">{{ $T('v_problems.tickets') }}</th><th scope="col">{{ $T('v_problems.open') }}</th><th scope="col">{{ $T('v_problems.refresh') }}</th></tr></thead>
        <tbody>
        @foreach($rows as $row)
        <tr>
            <td><a href="{{ $Its::url('problem', (string) $row['id']) }}">{{ $row['no'] }}</a></td>
            <td><a href="{{ $Its::url('problem', (string) $row['id']) }}">{{ $row['title'] }}</a></td>
            <td><span class="sd-pill">{{ $statuses[$row['status']] ?? $row['status'] }}</span></td>
            <td class="sd-num">{{ $row['tickets'] }}</td>
            <td class="sd-num">{{ $row['open'] }}</td>
            <td>{{ $row['updated'] }}</td>
        </tr>
        @endforeach
        </tbody>
    </table>
    </div>
    @endif
</div>
</div>
