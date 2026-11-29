@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
{{-- The 受付箱 and their website forms: Desk@boxes --}}
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'boxes'])
<div class="sd-head">
    <h1>{{ $T('v_boxes.boxes') }}</h1>
    <span class="sd-sub">{{ $T('v_boxes.the_flow_sla_and_fields') }}<a href="{{ $Its::dataUrl($Its::T_CATEGORY) }}">{{ $T('v_boxes.the_box_table') }}</a>{{ $T('v_boxes.here_you_make_forms_to') }}</span>
</div>

@if(!$formsOn)
<div class="sd-card"><div class="sd-sub">
    @if(!$serviceOn)
    {{ $T('v_boxes.website_forms_are_made_with') }}
    @else
    {{ $T('v_boxes.website_forms_are_not_in') }}
    @endif
</div></div>
@endif

@foreach($groups as $gkey => $glabel)
<div class="sd-card">
    <h2 style="margin:0 0 10px;font-size:15px">{{ $glabel }}</h2>
    @php($rows = array_filter($boxes, function ($b) use ($gkey) { return $b['group'] === $gkey; }))
    @if(empty($rows))
    <div class="sd-emptybox">{{ $T('v_boxes.there_is_no_such_box') }}</div>
    @endif
    @foreach($rows as $b)
    <div class="sd-box" style="border-top:1px solid var(--sd-line,#e3e7ec);padding:10px 0">
        <div class="sd-row" style="justify-content:space-between;gap:8px;flex-wrap:wrap">
            <div>
                <b>{{ $b['name'] }}</b> <span class="sd-pill">{{ $kinds[$b['kind']] ?? $b['kind'] }}</span>
                <div class="sd-sub">{{ implode(' → ', array_column($b['stages'], 'name')) }}</div>
            </div>
            @if($formsOn)
            <form method="post" action="{{ $Its::url('boxes', (string) $b['id'], 'web-form') }}">@csrf
                <button class="sd-btn small{{ empty($b['tags']) ? ' primary' : '' }}" type="submit"><i class="fa fa-globe" aria-hidden="true"></i>{{ empty($b['tags']) ? $T('v_boxes.make_a_website_form') : $T('v_boxes.renew_the_form_after_changing') }}</button>
            </form>
            @endif
        </div>
        @if(!empty($b['chat']))
        <div style="margin-top:8px">
            <label class="sd-sub" style="display:block">{{ $T('v_boxes.website_chat_window_code_to') }}
                <span class="sd-row" style="gap:6px;align-items:stretch">
                    <textarea readonly rows="1" style="flex:1;font-family:monospace;font-size:12px" id="c-{{ $b['id'] }}">{{ $b['chat']['script'] }}</textarea>
                    <button type="button" class="sd-btn small" data-copy="c-{{ $b['id'] }}"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ $T('v_boxes.copy') }}</button>
                </span>
            </label>
            <div class="sd-sub">{{ $T('v_boxes.allowed_sites') }}{{ $b['chat']['sites'] === '*' ? $T('v_boxes.anywhere_set_it_with_sites') : $b['chat']['sites'] }}{{ $T('v_boxes.what_is_sent_becomes_a_2') }}</div>
        </div>
        @endif
        @if($formsOn && !empty($b['tags']))
        <div class="sd-tags" style="margin-top:8px;display:grid;gap:6px">
            @foreach(['script' => $T('v_boxes.code_to_paste_into_a'), 'iframe' => $T('v_boxes.to_embed_with_an_iframe'), 'url' => $T('v_boxes.form_url_to_open_as')] as $k => $label)
            <label class="sd-sub" style="display:block">{{ $label }}
                <span class="sd-row" style="gap:6px;align-items:stretch">
                    <textarea readonly rows="{{ $k === 'url' ? 1 : 2 }}" style="flex:1;font-family:monospace;font-size:12px" id="t-{{ $b['id'] }}-{{ $k }}">{{ $b['tags'][$k] }}</textarea>
                    <button type="button" class="sd-btn small" data-copy="t-{{ $b['id'] }}-{{ $k }}"><i class="fa fa-clipboard" aria-hidden="true"></i>{{ $T('v_boxes.copy') }}</button>
                </span>
            </label>
            @endforeach
            @if(!$b['tags']['active'])<div class="sd-sub">{{ $T('v_boxes.this_form_is_stopped_now') }}</div>@endif
            <div class="sd-sub">{{ $T('v_boxes.what_is_sent_becomes_a') }}</div>
        </div>
        @endif
    </div>
    @endforeach
</div>
@endforeach
</div>
<script>
var SDL = @json(\App\Plugins\ExmentSupportDesk\Lang::group('js_boxes'));
document.querySelectorAll('.sd [data-copy]').forEach(function (b) {
    b.addEventListener('click', function () {
        var t = document.getElementById(b.getAttribute('data-copy'));
        var done = function () { var old = b.innerHTML; b.textContent = SDL['copied']; setTimeout(function () { b.innerHTML = old; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(t.value).then(done); } else { t.select(); document.execCommand('copy'); done(); }
    });
});
</script>
