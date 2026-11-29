@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@section('mainclass', 'narrow')
@section('content')
<div class="card">
    <h1>{{ $T('v_public_request.request_or_question') }}</h1>
    <p class="lead">{{ $T('v_public_request.no_login_needed_after_you') }}</p>
    @if(!empty($catalog) && empty($item))
    <h2 style="margin-top:18px;font-size:1.05rem">{{ $T('v_public_request.request_menu') }}</h2>
    <div class="list" style="margin-top:8px">
        @foreach($catalog as $c)
        <a class="item" href="{{ $Its::publicUrl('request') }}?item={{ $c['id'] }}"><b>{{ $c['name'] }}</b>@if($c['approval'])<span class="sub" style="margin-left:6px">{{ $T('v_public_request.needs_approval') }}</span>@endif<div class="sub">{{ $c['description'] }}</div></a>
        @endforeach
    </div>
    <p class="sub" style="margin-top:10px">{{ $T('v_public_request.if_nothing_fits_send_it') }}</p>
    @endif
    @if(!empty($item))
    <h2 style="margin-top:18px;font-size:1.05rem">{{ $item['name'] }}</h2>
    @if($item['description'] !== '')<p class="sub">{{ $item['description'] }}</p>@endif
    @if($item['approval'])<p class="sub">{{ $T('v_public_request.work_on_this_request_starts') }}</p>@endif
    <p class="sub"><a href="{{ $Its::publicUrl('request') }}">{{ $T('v_public_request.other_requests_and_questions') }}</a></p>
    @endif
    @if($errors->any())<div class="err" role="alert" style="margin-top:14px"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
    <form method="post" action="{{ $Its::publicUrl('request') }}" enctype="multipart/form-data" id="req" style="margin-top:20px">
        @csrf
        <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="grid2">
            <div><label class="f" for="name">{{ $T('v_public_request.name') }}<span class="req">{{ $T('v_public_request.required') }}</span></label><input type="text" id="name" name="name" value="{{ old('name', $old['name']) }}" required maxlength="100" autocomplete="name"></div>
            <div><label class="f" for="email">{{ $T('v_public_request.mail_address') }}<span class="req">{{ $T('v_public_request.required') }}</span></label><input type="email" id="email" name="email" value="{{ old('email', $old['email']) }}" required maxlength="200" autocomplete="email"></div>
        </div>
        <label class="f" for="company">{{ $T('v_public_request.company') }}</label><input type="text" id="company" name="company" value="{{ old('company', $old['company']) }}" maxlength="200" autocomplete="organization">
        @if(!empty($item))
        <input type="hidden" name="item" value="{{ $item['id'] }}">
        @foreach($item['fields'] as $f)
        <label class="f" for="cf-{{ $f['key'] }}">{{ $f['label'] }}@if($f['required'])<span class="req">{{ $T('v_public_request.required') }}</span>@endif</label>
        @if($f['type'] === 'textarea')
        <textarea id="cf-{{ $f['key'] }}" name="cf[{{ $f['key'] }}]" maxlength="10000" @if($f['required']) required @endif>{{ old('cf.' . $f['key']) }}</textarea>
        @elseif($f['type'] === 'select')
        <select id="cf-{{ $f['key'] }}" name="cf[{{ $f['key'] }}]" @if($f['required']) required @endif><option value="">{{ $T('v_public_request.please_choose') }}</option>@foreach($f['choices'] as $c)<option value="{{ $c }}" @selected(old('cf.' . $f['key']) === $c)>{{ $c }}</option>@endforeach</select>
        @elseif($f['type'] === 'yesno')
        <select id="cf-{{ $f['key'] }}" name="cf[{{ $f['key'] }}]" @if($f['required']) required @endif><option value="">{{ $T('v_public_request.please_choose') }}</option><option value="1" @selected(old('cf.' . $f['key']) === '1')>{{ $T('v_public_request.yes') }}</option><option value="0" @selected(old('cf.' . $f['key']) === '0')>{{ $T('v_public_request.no') }}</option></select>
        @else
        <input type="{{ ['date' => 'date', 'email' => 'email', 'number' => 'number'][$f['type']] ?? 'text' }}" id="cf-{{ $f['key'] }}" name="cf[{{ $f['key'] }}]" value="{{ old('cf.' . $f['key']) }}" maxlength="500" @if($f['required']) required @endif>
        @endif
        @endforeach
        <label class="f" for="body">{{ $T('v_public_request.anything_else_to_tell_us') }}</label>
        <textarea id="body" name="body" maxlength="20000">{{ old('body') }}</textarea>
        <div class="hint"><svg class="ic s" aria-hidden="true"><use href="#i-lock"/></svg><span>{{ $T('v_public_request.do_not_write_passwords') }}</span></div>
        @else
        @if(!empty($categories))
        <label class="f" for="cat">{{ $T('v_public_request.what_is_it_about') }}</label>
        <select name="category" id="cat">
            <option value="">{{ $T('v_public_request.please_choose') }}</option>
            @foreach($categories as $id => $name)<option value="{{ $id }}" @selected(old('category') == $id) data-desc="{{ $descriptions[$id] ?? '' }}">{{ $name }}</option>@endforeach
        </select>
        <div class="sub" id="catdesc" style="margin-top:6px"></div>
        @endif
        <label class="f" for="subject">{{ $T('v_public_request.subject') }}<span class="req">{{ $T('v_public_request.required') }}</span></label>
        <input type="text" name="subject" id="subject" value="{{ old('subject') }}" required maxlength="200" placeholder="{{ $T('v_public_request.e_g_the_printer_does') }}">
        <div id="faq" class="suggest" aria-live="polite">
            <b><svg class="ic" aria-hidden="true"><use href="#i-bulb"/></svg>{{ $T('v_public_request.these_answers_may_solve_it') }}</b>
            <div id="faqlist" class="list"></div>
        </div>
        <label class="f" for="body">{{ $T('v_public_request.content') }}<span class="req">{{ $T('v_public_request.required') }}</span></label>
        <textarea id="body" name="body" required maxlength="20000" placeholder="{{ $T('v_public_request.write_since_when_on_which') }}">{{ old('body') }}</textarea>
        <div class="hint"><svg class="ic s" aria-hidden="true"><use href="#i-lock"/></svg><span>{{ $T('v_public_request.do_not_write_passwords_if') }}</span></div>
        @endif
        <label class="f" for="files">{{ $T('v_public_request.files') }}<span class="sub" style="font-weight:400;margin-left:8px">{{ $T('v_public_request.screenshots_and_so_on_up') }}</span></label>
        <input type="file" id="files" name="files[]" multiple>
        <label class="opt"><input type="checkbox" name="urgent" value="1" @checked(old('urgent'))> {{ $T('v_public_request.urgent_work_has_stopped') }}</label>
        <div style="margin-top:22px"><button class="btn primary big" type="submit"><svg class="ic" aria-hidden="true"><use href="#i-send"/></svg>{{ $T('v_public_request.send') }}</button></div>
    </form>
</div>
<script>
(function () {
    var cat = document.getElementById('cat'), desc = document.getElementById('catdesc');
    if (cat) { var show = function () { var o = cat.options[cat.selectedIndex]; desc.textContent = o ? (o.getAttribute('data-desc') || '') : ''; }; cat.addEventListener('change', show); show(); }
    var subject = document.getElementById('subject'), box = document.getElementById('faq'), list = document.getElementById('faqlist'), timer;
    if (subject) subject.addEventListener('input', function () {
        clearTimeout(timer);
        var q = subject.value.trim();
        if (q.length < 2) { box.style.display = 'none'; return; }
        timer = setTimeout(function () {
            fetch(@json($Its::publicUrl('faq', 'search')) + '?q=' + encodeURIComponent(q)).then(function (r) { return r.json(); }).then(function (d) {
                list.innerHTML = '';
                (d.items || []).forEach(function (k) {
                    var a = document.createElement('a'); a.className = 'item'; a.href = k.url; a.target = '_blank'; a.rel = 'noopener';
                    var b = document.createElement('b'); b.textContent = k.title; a.appendChild(b);
                    var s = document.createElement('div'); s.className = 'sub'; s.textContent = k.snippet; a.appendChild(s);
                    list.appendChild(a);
                });
                box.style.display = (d.items && d.items.length) ? 'block' : 'none';
            }).catch(function () {});
        }, 350);
    });
    document.getElementById('req').addEventListener('submit', function () { this.querySelector('button[type=submit]').disabled = true; });
})();
</script>
@endsection
