@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($ticket))
@php($waiting = ($v['approval_state'] ?? '') === 'waiting')
@section('mainclass', 'narrow')
@section('content')
<div class="card">
    <h1>{{ $T('v_public_approval.approval') }}{{ $v['ticket_no'] ?? '' }} {{ $v['subject'] ?? '' }}</h1>
    <p class="lead">{{ $states[$v['approval_state'] ?? 'none'] ?? '' }} {{ $T('v_public_approval.requester') }}{{ $v['requester_name'] ?? '' }}{{ $T('v_public_approval.x_2') }}{{ $v['requester_email'] ?? '' }}{{ $T('v_public_approval.x') }}</p>
    <div style="white-space:pre-wrap;overflow-wrap:anywhere;margin-top:16px">{{ $v['description'] ?? '' }}</div>
    @if($waiting)
    <form method="post" action="{{ $Its::publicUrl('approval', (string) $ticket->id) }}" style="margin-top:20px">
        @csrf
        <label class="f" for="a-comment">{{ $T('v_public_approval.comment_an_approval_goes_to') }}</label>
        <textarea id="a-comment" name="comment" maxlength="2000"></textarea>
        <div class="actions" style="margin-top:16px">
            <button class="btn primary" type="submit" name="decision" value="approve">{{ $T('v_public_approval.approve') }}</button>
            <button class="btn" type="submit" name="decision" value="reject" onclick="return confirm({{ json_encode($T('v_public_approval.reject_this_request_the_requester')) }})">{{ $T('v_public_approval.reject') }}</button>
        </div>
    </form>
    @else
    <p class="sub" style="margin-top:16px">{{ $T('v_public_approval.this_request_is_no_longer') }}</p>
    @endif
</div>
@endsection
