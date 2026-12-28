@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($problem))
{{-- the encrypted fields open empty, the masked value behind them; left empty, they stay as they are --}}
@php($secret = array_filter(array_intersect_key($v, array_flip(\App\Plugins\ExmentSupportDesk\EncryptedText::names($problem->custom_table))), 'strlen'))
@php($open = $tickets->filter(function ($t) use ($Its) { return in_array((string) array_get($t->value, 'status'), $Its::ACTIVE_STATUSES, true); })->count())
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'problems'])
<div class="sd-head">
    <h1>{{ $v['problem_no'] ?? '' }} {{ $v['title'] ?? '' }}</h1>
    <span class="sd-sub"><a href="{{ $Its::url('problems') }}">{{ $T('v_problem.problem_list') }}</a> {{ $T('v_problem.x_3') }} {{ $statuses[$v['status'] ?? ''] ?? '' }} {{ $T('v_problem.linked_tickets_2') }} {{ $tickets->count() }} {{ $T('v_problem.open') }} {{ $open }} {{ $T('v_problem.x_2') }}</span>
</div>

<div class="sd-grid3">
<section>
<form method="post" action="{{ $Its::url('problem', (string) $problem->id) }}">
@csrf
    <div class="sd-card">
        <h2><i class="fa fa-bug" aria-hidden="true"></i>{{ $T('v_problem.problems') }}</h2>
        <div class="sd-form-grid">
            <label for="p-title">{{ $T('v_problem.subject') }}</label><input type="text" id="p-title" name="title" value="{{ isset($secret['title']) ? '' : ($v['title'] ?? '') }}" maxlength="250" @if(isset($secret['title'])) placeholder="{{ $secret['title'] }}" @else required @endif>
            <label for="p-status">{{ $T('v_problem.status') }}</label><select id="p-status" name="status">@foreach($statuses as $k => $l)<option value="{{ $k }}" @selected(($v['status'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
            <label for="p-desc" class="top">{{ $T('v_problem.what_happens') }}</label><textarea id="p-desc" name="description" style="min-height:70px" placeholder="{{ $secret['description'] ?? '' }}">{{ isset($secret['description']) ? '' : ($v['description'] ?? '') }}</textarea>
            <label for="p-cause" class="top">{{ $T('v_problem.cause') }}</label><textarea id="p-cause" name="root_cause" style="min-height:70px" placeholder="{{ $secret['root_cause'] ?? '' }}">{{ isset($secret['root_cause']) ? '' : ($v['root_cause'] ?? '') }}</textarea>
            <label for="p-work" class="top">{{ $T('v_problem.workaround') }}</label><textarea id="p-work" name="workaround" style="min-height:70px" placeholder="{{ $secret['workaround'] ?? $T('v_problem.a_temporary_way_until_it') }}">{{ isset($secret['workaround']) ? '' : ($v['workaround'] ?? '') }}</textarea>
            <label for="p-res" class="top">{{ $T('v_problem.resolution') }}</label><textarea id="p-res" name="resolution" style="min-height:70px" placeholder="{{ $secret['resolution'] ?? '' }}">{{ isset($secret['resolution']) ? '' : ($v['resolution'] ?? '') }}</textarea>
        </div>
        <div class="sd-row" style="margin-top:10px">
            <button class="sd-btn primary" type="submit"><i class="fa fa-save" aria-hidden="true"></i>{{ $T('v_problem.save') }}</button>
            <a class="sd-btn ghost" href="{{ $Its::dataUrl($Its::T_PROBLEM, $problem->id, 'edit') }}">{{ $T('v_problem.other_fields_exment_screen') }}</a>
        </div>
    </div>
</form>
</section>

<section>
    <div class="sd-card">
        <h2><i class="fa fa-ticket" aria-hidden="true"></i>{{ $T('v_problem.linked_tickets') }}</h2>
        @if($tickets->isEmpty())
        <div class="sd-emptybox">{{ $T('v_problem.no_linked_tickets_yet_link') }} {{ $v['problem_no'] ?? '' }} {{ $T('v_problem.x') }}</div>
        @else
        <ul class="sd-list">
            @foreach($tickets as $t)
            <li class="sd-row" style="justify-content:space-between">
                <span><a href="{{ $Its::url('ticket', (string) $t->id) }}">{{ array_get($t->value, 'ticket_no') }}</a> {{ array_get(\App\Plugins\ExmentSupportDesk\EncryptedText::of($t), 'subject') }} <span class="sd-pill">{{ $ticketStatuses[(string) array_get($t->value, 'status')] ?? '' }}</span></span>
                <form method="post" action="{{ $Its::url('problem', (string) $problem->id) }}">@csrf<input type="hidden" name="action" value="unlink"><input type="hidden" name="ticket" value="{{ $t->id }}"><button class="sd-btn small ghost" type="submit">{{ $T('v_problem.unlink') }}</button></form>
            </li>
            @endforeach
        </ul>
        @endif
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-check-circle" aria-hidden="true"></i>{{ $T('v_problem.resolve_together') }}</h2>
        <form method="post" action="{{ $Its::url('problem', (string) $problem->id) }}" onsubmit="return confirm({{ json_encode($T('v_problem.resolve_confirm', ['n' => $open])) }})">@csrf
            <input type="hidden" name="action" value="resolve">
            <label for="p-note" class="sd-sub">{{ $T('v_problem.note_written_to_the_tickets') }}</label>
            <textarea id="p-note" name="note" style="width:100%;min-height:60px"></textarea>
            <button class="sd-btn" type="submit" @disabled($open === 0)><i class="fa fa-check" aria-hidden="true"></i>{{ $T('v_problem.open_tickets') }} {{ $open }} {{ $T('v_problem.resolve') }}</button>
        </form>
        <div class="sd-sub" style="margin-top:8px">{{ $T('v_problem.no_mail_is_sent_to') }}</div>
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-book" aria-hidden="true"></i>{{ $T('v_problem.knowledge') }}</h2>
        @if(!empty($v['knowledge_id']))
        <div class="sd-sub" style="margin-bottom:8px"><a href="{{ $Its::dataUrl($Its::T_KNOWLEDGE, $v['knowledge_id']) }}">{{ $T('v_problem.open_the_knowledge_made') }}</a></div>
        @endif
        <form method="post" action="{{ $Its::url('problem', (string) $problem->id) }}">@csrf<input type="hidden" name="action" value="knowledge"><button class="sd-btn small" type="submit"><i class="fa fa-plus" aria-hidden="true"></i>{{ $T('v_problem.make_a_knowledge_draft_from') }}</button></form>
    </div>
</section>
</div>
</div>
