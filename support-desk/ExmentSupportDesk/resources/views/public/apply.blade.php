@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@extends(\App\Plugins\ExmentSupportDesk\Its::view('public._layout'))
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($at = $errors->hasAny(['product', 'subject', 'body', 'files', 'files.*']) ? 'inquiry' : ($errors->has('qty') || $errors->has('note') ? 'quote' : ($errors->has('trial') ? 'trial' : old('tab', $tab))))
@php($at = in_array($at, ['inquiry', 'quote', 'trial'], true) ? $at : 'inquiry')
@section('content')
<style>
.tabs{display:none;gap:6px;margin:18px 0 0;border-bottom:1px solid var(--line)}
.js .tabs{display:flex}
.tabs button{flex:1 1 0;min-width:0;display:flex;flex-wrap:wrap;gap:2px 8px;align-items:center;justify-content:center;min-height:48px;padding:8px 6px;border:1px solid transparent;border-bottom:3px solid transparent;border-radius:10px 10px 0 0;background:none;color:var(--sub);font:inherit;font-weight:600;cursor:pointer}
.tabs button:hover{background:var(--hover)}
.tabs button:focus-visible{outline:0;box-shadow:var(--ring)}
.tabs button[aria-selected=true]{color:var(--accent-ink);background:var(--soft);border-bottom-color:var(--accent)}
.tabs .on{font-size:11.5px;font-weight:600;padding:0 8px;border-radius:999px;background:var(--ok-bg);color:var(--ok-ink)}
.panel{padding:20px 0 24px;border-bottom:1px solid var(--line);margin-bottom:22px}
#apply [hidden]{display:none}
.js .panel>h2{display:none}
.panel>label.f:first-of-type{margin-top:12px}
.sum{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:22px;font-size:14px}
.sum .chip{display:inline-flex;align-items:center;gap:4px;padding:3px 4px 3px 12px;border-radius:999px;background:var(--soft);color:var(--accent-ink);font-weight:600}
.sum .chip button{width:26px;height:26px;border:0;border-radius:50%;background:none;color:inherit;font:inherit;cursor:pointer}
.sum .chip button:hover{background:var(--hover)}
.qt{width:100%;border-collapse:collapse}.qt th{font-size:13px;color:var(--sub);text-align:left;padding:8px;border-bottom:1px solid var(--line)}.qt td{padding:8px;border-bottom:1px solid var(--line2)}.qt .r{text-align:right;white-space:nowrap}.qt input[type=text]{width:88px;text-align:right}.qt .ask{width:22px;height:22px;margin:8px 0;accent-color:var(--accent);cursor:pointer;vertical-align:middle}.qt .mt{display:block;width:100%;max-width:340px;margin:6px 0 2px;font-size:13.5px}
@media (max-width:640px){.qt .mt{padding-left:8px;padding-right:4px;font-size:13px}.qt.items thead{display:none}.qt.items tr{display:grid;grid-template-columns:minmax(0,1fr) auto;align-items:center;border-bottom:1px solid var(--line2);padding:8px 0}.qt.items td{border:0;padding:2px 0}.qt.items td:nth-child(2){grid-row:2;text-align:left;font-size:13px;color:var(--sub)}.qt.items td:nth-child(3){grid-column:2;grid-row:1/3;padding-left:12px}.tabs{gap:2px}.tabs button{font-size:13px;padding:8px 2px;white-space:nowrap}}
</style>
<div class="card" id="apply">
    <h1>{{ $T('portal.apply_title') }}</h1>
    <p class="lead">{{ $T('portal.apply_lead') }}</p>
    @if($errors->any())<div class="err" role="alert" style="margin-top:14px"><svg class="ic" aria-hidden="true"><use href="#i-alert"/></svg><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif
    <form method="post" action="{{ $Its::publicUrl('apply') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="tab" value="{{ $at }}">
        <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="tabs" role="tablist" aria-label="{{ $T('portal.apply_title') }}">
            @foreach(['inquiry', 'quote', 'trial'] as $name)<button type="button" role="tab" id="tab-{{ $name }}" data-url="{{ $Its::publicUrl($name) }}" aria-controls="panel-{{ $name }}" aria-selected="{{ $at === $name ? 'true' : 'false' }}">{{ $T('portal.tab_' . $name) }}<span class="on" hidden>{{ $T('portal.filled') }}</span></button>@endforeach
        </div>

        <section class="panel" role="tabpanel" id="panel-inquiry" aria-labelledby="tab-inquiry">
            <h2>{{ $T('portal.tab_inquiry') }}</h2>
            <p class="sub" style="margin:0">{{ $T('portal.inquiry_lead') }}</p>
            <label class="f" for="product">{{ $T('portal.product') }}</label>
            <select id="product" name="product" data-need><option value="">{{ $T('v_public_request.please_choose') }}</option>@foreach($products as $code => $name)<option value="{{ $code }}" @selected(strval(old('product', $chosen)) === strval($code))>{{ $name }}</option>@endforeach</select>
            <label class="f" for="subject">{{ $T('portal.subject') }}</label>
            <input type="text" id="subject" name="subject" value="{{ old('subject') }}" maxlength="200" data-need data-fill>
            @include($Its::view('public._suggest'))
            <label class="f" for="body">{{ $T('portal.body') }}</label>
            <textarea id="body" name="body" maxlength="20000" data-need data-fill>{{ old('body') }}</textarea>
            <div class="hint"><svg class="ic s" aria-hidden="true"><use href="#i-lock"/></svg><span>{{ $T('v_public_request.do_not_write_passwords') }}</span></div>
            <label class="f" for="files">{{ $T('v_public_request.files') }}<span class="sub" style="font-weight:400;margin-left:8px">{{ $T('v_public_request.screenshots_and_so_on_up') }}</span></label>
            <input type="file" id="files" name="files[]" multiple data-fill>
        </section>

        <section class="panel" role="tabpanel" id="panel-quote" aria-labelledby="tab-quote">
            <h2>{{ $T('portal.tab_quote') }}</h2>
            <p class="sub" style="margin:0 0 8px">{{ $T('portal.quote_lead') }}</p>
            @if(empty($choices))<p class="sub">{{ $T('portal.no_products') }}</p>@else
            <table class="qt items">
                <thead><tr><th scope="col">{{ $T('portal.product') }}</th><th scope="col" class="r">{{ $T('portal.price') }}</th><th scope="col" class="r">{{ $T('portal.quantity') }}</th></tr></thead>
                <tbody>@foreach($choices as $key => $c)
                <tr><td>@if($c['price'] === null)<label for="ask-{{ $loop->index }}" style="cursor:pointer">{{ $c['label'] }}</label>@else{{ $c['label'] }}@endif @if($c['maintenance'] !== null)<select class="mt" name="maint[{{ $key }}]" data-maint aria-label="{{ $c['label'] }} {{ $T('portal.maintenance') }}">@foreach(['' => 'without_maintenance', '1' => 'with_maintenance', 'only' => 'maintenance_only'] as $v => $word)<option value="{{ $v }}" @selected(strval(old('maint.' . $key)) === strval($v))>{{ $T('portal.' . $word, ['price' => '¥' . number_format($c['maintenance'])]) }}</option>@endforeach</select>@endif</td><td class="r">{{ $c['price'] === null ? $T('portal.by_agent') : '¥' . number_format($c['price']) . ' / ' . $c['unit'] }}</td><td class="r">@if($c['price'] === null)<input type="checkbox" class="ask" id="ask-{{ $loop->index }}" name="qty[{{ $key }}]" value="1" data-fill data-ask @checked(!in_array(strval(old('qty.' . $key)), ['', '0'], true))>@else<input type="text" inputmode="numeric" pattern="[0-9]*" maxlength="6" name="qty[{{ $key }}]" value="{{ old('qty.' . $key) }}" placeholder="0" data-fill aria-label="{{ $c['label'] }} {{ $T('portal.quantity') }}">@endif</td></tr>
                @endforeach</tbody>
            </table>
            <p class="sub" style="margin:10px 0 0">{{ $T('portal.quote_note') }}</p>
            <label class="f" for="note">{{ $T('portal.note') }}<span class="req" id="note-req" hidden>{{ $T('v_public_request.required') }}</span></label>
            <textarea id="note" name="note" maxlength="5000" style="min-height:100px" data-fill placeholder="{{ $T('portal.note_example') }}">{{ old('note') }}</textarea>
            @endif
        </section>

        <section class="panel" role="tabpanel" id="panel-trial" aria-labelledby="tab-trial">
            <h2>{{ $T('portal.tab_trial') }}</h2>
            <p class="sub" style="margin:0 0 8px">{{ $T('portal.trial_lead', ['date' => $until->format('Y-m-d')]) }}</p>
            @if(empty($trials))<p class="sub">{{ $T('portal.no_products') }}</p>@else
            <table class="qt"><tbody>@foreach($trials as $id => $editions)
                <tr><td><label for="trial-{{ $id }}">{{ reset($editions)['product'] }}</label></td><td><select id="trial-{{ $id }}" name="trial[{{ $id }}]" data-fill><option value="">{{ $T('portal.no_trial') }}</option>@foreach($editions as $key => $c)<option value="{{ $key }}" @selected(old('trial.' . $id) === $key)>{{ $c['edition_name'] !== '' ? $c['edition_name'] : $T('portal.apply_trial') }}</option>@endforeach</select></td></tr>
            @endforeach</tbody></table>
            <p class="sub" style="margin:10px 0 0">{{ $T('portal.trial_note') }}</p>
            @endif
        </section>

        <h2>{{ $T('portal.you') }}</h2>
        @include($Its::view('public._person'), ['companyRequired' => true, 'full' => true])
        <div class="sum" id="sum" hidden aria-live="polite"><span>{{ $T('portal.you_send') }}</span>
            @foreach(['inquiry', 'quote', 'trial'] as $name)<span class="chip" data-chip="{{ $name }}" hidden>{{ $T('portal.tab_' . $name) }}<button type="button" data-clear="{{ $name }}" aria-label="{{ $T('portal.clear', ['name' => $T('portal.tab_' . $name)]) }}" title="{{ $T('portal.clear', ['name' => $T('portal.tab_' . $name)]) }}">×</button></span>@endforeach
        </div>
        <p class="err" id="nothing" role="alert" hidden style="margin-top:16px">{{ $T('portal.nothing_chosen') }}</p>
        <div style="margin-top:16px"><button class="btn primary big" type="submit">{{ $T('portal.send') }}</button></div>
    </form>
</div>
<script>
(function () {
    var root = document.getElementById('apply'), form = root.querySelector('form'), names = ['inquiry', 'quote', 'trial'];
    var $ = function (id) { return document.getElementById(id); };
    var each = function (list, f) { Array.prototype.forEach.call(list, f); };
    root.classList.add('js');
    function show(name, focus) {
        names.forEach(function (n) {
            var on = n === name, tab = $('tab-' + n);
            $('panel-' + n).hidden = !on;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            if (on && focus) { tab.focus(); }
            if (on) { form.elements.tab.value = n; }
        });
    }
    function filled(name) {
        return Array.prototype.some.call($('panel-' + name).querySelectorAll('[data-fill]'), function (e) { return e.type === 'checkbox' ? e.checked : e.value.trim() !== '' && e.value.trim() !== '0'; });
    }
    // what is written in each tab: the marks, the list of what is sent, and the fields it needs
    function refresh() {
        var on = {}, any = false;
        names.forEach(function (n) {
            on[n] = filled(n);
            any = any || on[n];
            $('tab-' + n).querySelector('.on').hidden = !on[n];
            form.querySelector('[data-chip=' + n + ']').hidden = !on[n];
        });
        $('sum').hidden = !any;
        if (any) { $('nothing').hidden = true; }
        each(form.querySelectorAll('[data-need]'), function (e) { e.required = on.inquiry; });
        var ask = !!form.querySelector('[data-ask]:checked');
        if ($('note')) { $('note').required = ask; $('note-req').hidden = !ask; }
        $('company').required = on.quote || on.trial;
        $('company-req').hidden = !(on.quote || on.trial);
        return any;
    }
    names.forEach(function (n, i) {
        var tab = $('tab-' + n);
        tab.addEventListener('click', function () { show(n); history.replaceState(null, '', tab.dataset.url); });
        tab.addEventListener('keydown', function (e) {
            var step = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? 2 : 0);
            if (step) { e.preventDefault(); show(names[(i + step) % 3], true); }
        });
    });
    each(form.querySelectorAll('[data-clear]'), function (b) {
        b.addEventListener('click', function () {
            each($('panel-' + b.dataset.clear).querySelectorAll('[data-fill],[data-need]'), function (x) { if (x.type === 'checkbox') { x.checked = false; } else { x.value = ''; } });
            each($('panel-' + b.dataset.clear).querySelectorAll('[data-maint]'), function (x) { x.value = ''; });
            refresh();
        });
    });
    // the maintenance goes with the product: choosing it means at least one, and no product means none
    each(form.querySelectorAll('[data-maint]'), function (m) {
        var qty = m.closest('tr').querySelector('[data-fill]');
        m.addEventListener('change', function () { if (m.value && !(parseInt(qty.value, 10) > 0)) { qty.value = '1'; } });
        qty.addEventListener('change', function () { if (!(parseInt(qty.value, 10) > 0)) { m.value = ''; } });
    });
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    // a field that stops the form may be in a tab that is not shown
    form.addEventListener('invalid', function (e) {
        var panel = e.target.closest('.panel');
        if (panel && panel.hidden && !form.querySelector('.panel:not([hidden]) :invalid')) { show(panel.id.slice(6)); }
    }, true);
    form.addEventListener('submit', function (e) {
        if (!refresh()) { e.preventDefault(); $('nothing').hidden = false; }
    });
    show(@json($at));
    refresh();
    window.addEventListener('pageshow', refresh);
})();
</script>
@endsection
