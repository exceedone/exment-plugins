@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('content')
<div class="card list">
    <h1>{{ $T('v_public_mine_list.your_requests_2') }}</h1>
    <p class="lead">{{ $email }} {{ $T('v_public_mine_list.your_requests') }}</p>
    @forelse($tickets as $t)
    @php($st = $t->value['status'] ?? 'new')
    <a class="item" href="{{ $links[$t->id] }}">
        <span class="m">
            <b>{{ $t->value['subject'] ?? '' }}</b>
            <span class="sub num"><span class="tno">{{ $t->value['ticket_no'] ?? '' }}</span>{{ $T('v_public_mine_list.received') }} {{ \Carbon\Carbon::parse($t->created_at)->format('Y/m/d') }} {{ $T('v_public_mine_list.updated') }} {{ \Carbon\Carbon::parse($t->updated_at)->format('Y/m/d H:i') }}</span>
        </span>
        <span class="pill" style="--c:{{ $Its::STATUS_COLORS[$st] ?? '#999' }}">{{ $Its::label($Its::STATUSES, $st) }}</span>
        <svg class="ic" aria-hidden="true"><use href="#i-right"/></svg>
    </a>
    @empty
    <div class="empty"><div class="i" aria-hidden="true"><svg class="ic l"><use href="#i-list"/></svg></div><p>{{ $T('v_public_mine_list.no_requests') }}</p></div>
    @endforelse
</div>
@endsection
