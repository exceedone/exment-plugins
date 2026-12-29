{{-- answers of the FAQ while the subject (#subject) is typed --}}
<div id="faq" class="suggest" aria-live="polite">
    <b><svg class="ic" aria-hidden="true"><use href="#i-bulb"/></svg>{{ $T('v_public_request.these_answers_may_solve_it') }}</b>
    <div id="faqlist" class="list"></div>
</div>
<script>
(function () {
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
})();
</script>
