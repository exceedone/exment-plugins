@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('content')
<div class="card">
    <a class="back" href="{{ $Its::publicUrl('faq') }}"><svg class="ic s" aria-hidden="true"><use href="#i-left"/></svg>{{ $T('v_public_faq_show.faq') }}</a>
    <h1>{{ \App\Plugins\ExmentSupportDesk\EncryptedText::of($row)['title'] ?? '' }}</h1>
    <div class="prose">{{ \App\Plugins\ExmentSupportDesk\EncryptedText::of($row)['body'] ?? '' }}</div>
</div>
<div class="card">
    @if($voted)
        <p style="margin:0;display:flex;gap:8px;align-items:center"><svg class="ic" aria-hidden="true" style="color:var(--green)"><use href="#i-check"/></svg>{{ $T('v_public_faq_show.thank_you_for_your_feedback') }}</p>
    @else
        <form method="post" action="{{ $Its::publicUrl('faq', (string) $row->id, 'vote') }}" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            @csrf
            <b style="margin-right:6px">{{ $T('v_public_faq_show.was_this_answer_helpful') }}</b>
            <button class="btn" name="helpful" value="1"><svg class="ic" aria-hidden="true"><use href="#i-check"/></svg>{{ $T('v_public_faq_show.yes') }}</button>
            <button class="btn" name="helpful" value="0"><svg class="ic" aria-hidden="true"><use href="#i-x"/></svg>{{ $T('v_public_faq_show.no') }}</button>
        </form>
    @endif
    <p class="sub" style="margin:14px 0 0;padding-top:14px;border-top:1px solid var(--line2)">{{ $T('v_public_faq_show.if_this_does_not_solve') }} <a href="{{ $Its::publicUrl(\App\Plugins\ExmentSupportDesk\Portal\PortalController::askPath()) }}">{{ $T('v_public_faq_show.send_us_a_request_here') }}</a>{{ $T('v_public_faq_show.x') }}</p>
</div>
@endsection
