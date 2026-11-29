@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($v = $ticket->value)
@php($st = $v['status'] ?? 'new')
@php($order = ['new' => 0, 'open' => 1, 'pending' => 1, 'on_hold' => 1, 'resolved' => 2, 'closed' => 3])
@php($step = $order[$st] ?? 0)
@section('content')
@if(!empty($flash))<div class="flash" role="status"><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg><div>{{ $flash }}</div></div>@endif
@if($errors->any())<div class="err" role="alert"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
<div class="card">
    <div class="sub"><span class="tno">{{ $v['ticket_no'] ?? '' }}</span><span class="num">{{ $T('v_public_ticket.received') }} {{ \Carbon\Carbon::parse($ticket->created_at)->format('Y/m/d H:i') }}</span></div>
    <h1 style="margin-top:6px">{{ $v['subject'] ?? '' }}</h1>
    <ol class="steps" aria-label="{{ $T('v_public_ticket.progress') }}">
        @foreach([$T('v_public_ticket.received'), $T('v_public_ticket.in_progress'), $T('v_public_ticket.resolved'), $T('v_public_ticket.closed')] as $i => $label)
        <li class="{{ $i === $step ? 'on' : ($i < $step ? 'done' : '') }}" @if($i === $step) aria-current="step" @endif>{{ $label }}</li>
        @endforeach
    </ol>
    <p class="now">
        <span>{{ $T('v_public_ticket.status_now') }}</span> <span class="pill" style="--c:{{ $Its::STATUS_COLORS[$st] ?? '#999' }}">{{ $Its::label($Its::STATUSES, $st) }}</span>
        @if($st === 'pending') <b>{{ $T('v_public_ticket.the_agent_is_waiting_for') }}</b>@endif
        @if(!empty($v['assignee']) && isset($labels['assignee'][$v['assignee']])) <span class="sub" style="margin-left:auto">{{ $T('v_public_ticket.assignee_2') }} {{ $labels['assignee'][$v['assignee']] }}</span>@endif
    </p>
</div>

@if($st === 'resolved' || $st === 'closed' || $rated)
<div class="card">
    @if(!empty($v['csat']) && !$rated)
        <p style="margin:0"><span class="sub">{{ $T('v_public_ticket.satisfaction') }}</span> <span class="rated" aria-label="{{ $T('v_public_ticket.rating') }} {{ intval($v['csat']) }} {{ $T('v_public_ticket.of_5') }}">{{ str_repeat('★', intval($v['csat'])) }}{{ str_repeat('☆', 5 - intval($v['csat'])) }}</span>{{ $T('v_public_ticket.thank_you') }}</p>
    @else
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'rate') }}">
        @csrf
        <h2>{{ $T('v_public_ticket.how_was_our_support') }}</h2>
        <input type="hidden" name="rate" id="rate" value="{{ $rated ?? '' }}">
        <div class="stars" id="stars" role="group" aria-label="{{ $T('v_public_ticket.rating_in_5_steps') }}">
            @for($i = 1; $i <= 5; $i++)<button type="button" data-n="{{ $i }}" class="{{ ($rated ?? 0) >= $i ? 'on' : '' }}" aria-label="{{ $i }}" aria-pressed="{{ ($rated ?? 0) >= $i ? 'true' : 'false' }}">★</button>@endfor
        </div>
        <label class="f" for="comment">{{ $T('v_public_ticket.comment_optional') }}</label>
        <textarea id="comment" name="comment" style="min-height:80px" maxlength="2000"></textarea>
        <div class="actions"><button class="btn primary" type="submit">{{ $T('v_public_ticket.send') }}</button></div>
    </form>
    @endif
</div>
@endif

<div class="card">
    <h2><svg class="ic" aria-hidden="true"><use href="#i-chat"/></svg>{{ $T('v_public_ticket.messages') }}</h2>
    @php($firstMsg = $messages->first())
    @php($skipId = ($firstMsg && ($firstMsg->value['kind'] ?? '') === 'customer' && trim((string) ($firstMsg->value['body'] ?? '')) === trim((string) ($v['description'] ?? ''))) ? $firstMsg->id : null)
    <div class="thread">
    <div class="msg customer">
        <span class="av" aria-hidden="true"><svg class="ic"><use href="#i-user"/></svg></span>
        <div class="bub">
            <div class="head"><b>{{ ($v['requester_name'] ?? '') ?: $T('v_public_ticket.you') }}</b><time>{{ \Carbon\Carbon::parse($ticket->created_at)->format('Y/m/d H:i') }}</time></div>
            <div class="body">{{ $v['description'] ?? '' }}</div>
            @if($skipId && !empty($firstMsg->value['attachments']))<div class="att"><svg class="ic s" aria-hidden="true"><use href="#i-clip"/></svg><span>{{ $T('v_public_ticket.attachments') }} {{ $firstMsg->value['attachments'] }}</span></div>@endif
        </div>
    </div>
    @foreach($messages as $m)
        @php($mv = $m->value)
        @if($m->id === $skipId)
            @continue
        @endif
        @php($isReply = ($mv['kind'] ?? '') === 'reply')
        <div class="msg {{ $mv['kind'] ?? '' }}">
            <span class="av" aria-hidden="true"><svg class="ic"><use href="#{{ $isReply ? 'i-agent' : 'i-user' }}"/></svg></span>
            <div class="bub">
                <div class="head"><b>{{ $isReply ? ($mv['author_name'] ?? $T('v_public_ticket.assignee')) . $T('v_public_ticket.agent') : (($mv['author_name'] ?? '') ?: $T('v_public_ticket.you')) }}</b><time>{{ \Carbon\Carbon::parse($m->created_at)->format('Y/m/d H:i') }}</time></div>
                <div class="body">{{ $mv['body'] ?? '' }}</div>
                @if(!empty($mv['attachments']))<div class="att"><svg class="ic s" aria-hidden="true"><use href="#i-clip"/></svg><span>{{ $T('v_public_ticket.attachments') }} {{ $mv['attachments'] }}</span></div>@endif
            </div>
        </div>
    @endforeach
    </div>
    @if(!empty($files))
    <div class="files"><b>{{ $T('v_public_ticket.files') }}</b>
        <div>@foreach($files as $f)<a href="{{ $Its::publicUrl('t', $token, 'file', $f->uuid) }}"><svg class="ic s" aria-hidden="true"><use href="#i-file"/></svg>{{ $f->name }}</a>@endforeach</div>
    </div>
    @endif
</div>

<div class="card">
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'reply') }}" enctype="multipart/form-data">
        @csrf
        <h2><svg class="ic" aria-hidden="true"><use href="#i-pencil"/></svg><label for="reply">{{ in_array($st, ['resolved', 'closed'], true) ? $T('v_public_ticket.not_solved_yet_more_to') : $T('v_public_ticket.tell_the_agent') }}</label></h2>
        <textarea id="reply" name="body" required maxlength="20000" placeholder="{{ $T('v_public_ticket.write_here_and_send_it') }}" style="min-height:130px"></textarea>
        <div class="hint"><svg class="ic s" aria-hidden="true"><use href="#i-lock"/></svg><span>{{ $T('v_public_ticket.do_not_write_passwords') }}</span></div>
        <div style="margin-top:12px"><input type="file" name="files[]" multiple aria-label="{{ $T('v_public_ticket.files') }}"></div>
        <div class="actions">
            <button class="btn primary" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-send"/></svg>{{ $T('v_public_ticket.send') }}</button>
        </div>
    </form>
    @if(\App\Plugins\ExmentSupportDesk\GuestCall::enabled() && in_array($st, $Its::ACTIVE_STATUSES, true))
    <div class="sep">{{ $T('v_public_ticket.or') }}</div>
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'call-request') }}">
        @csrf
        <label for="call-when" style="display:block;margin-bottom:4px">{{ $T('v_public_ticket.to_talk_with_the_agent') }}</label>
        <input type="text" id="call-when" name="when" maxlength="200" placeholder="{{ $T('v_public_ticket.a_good_time_for_you') }}" style="width:100%;margin-bottom:8px">
        <button class="btn" type="submit">{{ $T('v_public_ticket.ask_for_a_call') }}</button>
    </form>
    @endif
    @if(in_array($st, $Its::ACTIVE_STATUSES, true))
    <div class="sep">{{ $T('v_public_ticket.or') }}</div>
    <form method="post" action="{{ $Its::publicUrl('t', $token, 'solved') }}" onsubmit="return confirm({{ json_encode($T('v_public_ticket.mark_this_as_resolved_are')) }})">
        @csrf<button class="btn ok" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg>{{ $T('v_public_ticket.it_is_solved') }}</button>
    </form>
    @endif
</div>
<script>
(function () {
    var s = document.getElementById('stars'); if (!s) { return; }
    var input = document.getElementById('rate');
    s.querySelectorAll('button').forEach(function (b) {
        b.addEventListener('click', function () {
            var n = parseInt(b.dataset.n, 10); input.value = n;
            s.querySelectorAll('button').forEach(function (x) { var on = parseInt(x.dataset.n, 10) <= n; x.classList.toggle('on', on); x.setAttribute('aria-pressed', on ? 'true' : 'false'); });
        });
    });
})();
</script>
@endsection
