@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'inbox'])
<div class="sd-narrow">
<div class="sd-head">
    <a class="sd-btn small ghost icon" href="{{ $Its::url() }}" title="{{ $T('v_new.back_to_the_boxes') }}" aria-label="{{ $T('v_new.back_to_the_boxes') }}"><i class="fa fa-chevron-left" aria-hidden="true"></i></a>
    <h1>{{ $T('v_new.new_ticket') }}</h1>
    <span class="sd-sub">{{ $T('v_new.turn_a_call_a_visit') }}</span>
</div>
<form method="post" action="{{ $Its::url('new') }}" class="sd-card">
    @csrf
    @if($errors->any())<div class="sd-flash error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
    <div class="sd-form-grid">
        <label for="n-channel">{{ $T('v_new.channel') }}</label>
        <select id="n-channel" name="channel">@foreach(['phone', 'staff', 'mail', 'monitor'] as $k)<option value="{{ $k }}" @selected(old('channel', 'phone') === $k)>{{ $Its::words('channel')[$k] }}</option>@endforeach</select>
        <label for="n-subject">{{ $T('v_new.subject') }} <span class="sd-req">{{ $T('v_new.required') }}</span></label><input type="text" id="n-subject" name="subject" value="{{ old('subject') }}" required class="wide">
        <label for="n-desc" class="top">{{ $T('v_new.content_what_you_heard') }}</label>
        <textarea id="n-desc" name="description" style="min-height:150px">{{ old('description') }}</textarea>
        <div class="full sd-divider">{{ $T('v_new.requester') }}</div>
        <label for="n-customer">{{ $T('v_new.customer_company') }}</label><select id="n-customer" name="customer"><option value="">{{ $T('v_new.from_the_mail_address') }}</option>@foreach($customers as $id => $name)<option value="{{ $id }}" @selected(old('customer') == $id)>{{ $name }}</option>@endforeach</select>
        <label for="n-rname">{{ $T('v_new.requester') }}</label><input type="text" id="n-rname" name="requester_name" value="{{ old('requester_name') }}">
        <label for="n-remail">{{ $T('v_new.mail_address') }}</label><input type="email" id="n-remail" name="requester_email" value="{{ old('requester_email') }}">
        <div class="full sd-divider">{{ $T('v_new.workflow') }}</div>
        <label for="n-category">{{ $T('v_new.category') }}</label><select id="n-category" name="category"><option value="">{{ $T('v_new.none') }}</option>@foreach($categories as $id => $name)<option value="{{ $id }}" @selected(old('category') == $id)>{{ $name }}</option>@endforeach</select>
        <label for="n-priority">{{ $T('v_new.priority') }}</label><select id="n-priority" name="priority">@foreach($Its::words('priority') as $k => $l)<option value="{{ $k }}" @selected(old('priority', 'normal') === $k)>{{ $l }}</option>@endforeach</select>
        <label for="n-assignee">{{ $T('v_new.assignee') }}</label><select id="n-assignee" name="assignee"><option value="">{{ $T('v_new.from_the_category') }}</option>@foreach($agents as $id => $name)<option value="{{ $id }}" @selected(old('assignee', $me) == $id)>{{ $name }}</option>@endforeach</select>
        <label for="n-notify">{{ $T('v_new.confirmation_mail') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="n-notify" name="notify" value="1" @checked(old('notify'))> {{ $T('v_new.send_the_customer_a_confirmation') }}</label>
    </div>
    <div class="sd-actions"><button class="sd-btn primary big" type="submit"><i class="fa fa-check" aria-hidden="true"></i>{{ $T('v_new.create') }}</button><a class="sd-btn ghost big" href="{{ $Its::url() }}">{{ $T('v_new.cancel') }}</a></div>
</form>
</div>
</div>
