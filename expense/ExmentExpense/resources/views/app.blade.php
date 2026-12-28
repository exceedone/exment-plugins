{{-- One screen: its data as JSON, drawn by public/app.js. The page may come by pjax: the script is loaded once. --}}
<link rel="stylesheet" href="{{ $css }}">
<form class="ep" id="ep-root" data-page="{{ $page }}" autocomplete="off">
    <p class="ep-muted">{{ $data['words']['loading'] }}</p>
</form>
<script type="application/json" id="ep-data">{!! json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) !!}</script>
<script>
    (function () {
        var src = @json($js);
        var whole = document.readyState === 'loading';
        var start = function () { window.ExmentExpense.mount(document.getElementById('ep-root'), JSON.parse(document.getElementById('ep-data').textContent), whole); };
        if (window.ExmentExpense && window.ExmentExpense.src === src) {
            start();
            return;
        }
        var script = document.createElement('script');
        script.src = src;
        script.onload = function () { window.ExmentExpense.src = src; start(); };
        document.head.appendChild(script);
    })();
</script>
