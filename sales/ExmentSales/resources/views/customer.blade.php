{{-- The customer of a document, or of the list: a select. With many customers, a box above it searches them by name. --}}
@php($Sales = \App\Plugins\ExmentSales\Sales::class)
@if($customers['search'])
    <input type="search" class="form-control input-sm form-control-sm" id="{{ $id }}-search" maxlength="100" autocomplete="off" style="margin-bottom:4px"
        placeholder="{{ $Sales::trans('customer.search') }}" aria-label="{{ $Sales::trans('customer.search') }}" aria-controls="{{ $id }}">
@endif
<select class="form-control form-select{{ $small ? ' input-sm form-control-sm' : '' }}" id="{{ $id }}" name="{{ $name }}" @if($required) required @endif data-sales-value="customer">
    <option value="">{{ $empty }}</option>
    @foreach($customers['rows'] as $customer)
        <option value="{{ $customer['id'] }}" data-closing="{{ $customer['closing_day'] }}" data-term="{{ $customer['payment_term'] }}" @if((string) $chosen === (string) $customer['id']) selected @endif>{{ $customer['name'] }}</option>
    @endforeach
</select>
@if($customers['search'])
    <small class="form-text text-muted help-block" id="{{ $id }}-state" role="status" style="margin:2px 0 0">{{ $Sales::trans('customer.recent') }}</small>
    <script>
    (function () {
        'use strict';
        var box = document.getElementById({!! json_encode($id . '-search') !!}), select = document.getElementById({!! json_encode($id) !!}), state = document.getElementById({!! json_encode($id . '-state') !!});
        if (!box || !select || box.getAttribute('data-ready') === '1') { return; }
        box.setAttribute('data-ready', '1');
        var url = {!! json_encode($Sales::url('customers'), JSON_HEX_TAG | JSON_HEX_AMP) !!};
        var words = {!! json_encode(['found' => $Sales::trans('customer.found', ['count' => '__COUNT__']), 'many' => $Sales::trans('customer.many', ['count' => '__COUNT__']), 'none' => $Sales::trans('customer.none'),
            'error' => $Sales::trans('customer.error'), 'recent' => $Sales::trans('customer.recent')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!};
        var first = Array.prototype.slice.call(select.options, 1), timer = null, asked = 0, last = '';
        // the one chosen stays chosen: a search only changes what can be chosen next
        function show(options) {
            var chosen = select.value === '' ? null : select.options[select.selectedIndex];
            while (select.options.length > 1) { select.removeChild(select.options[1]); }
            if (chosen) { select.appendChild(chosen); }
            options.forEach(function (o) { if (!chosen || o.value !== chosen.value) { select.appendChild(o); } });
            select.value = chosen ? chosen.value : '';
        }
        function search() {
            clearTimeout(timer);
            var q = box.value.trim();
            if (q === last) { return; }
            last = q;
            var mine = ++asked;
            if (q === '') { show(first); state.textContent = words.recent; return; }
            fetch(url + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error(String(r.status)); } return r.json(); })
                .then(function (found) {
                    if (mine !== asked) { return; }
                    show(found.rows.map(function (c) {
                        var o = document.createElement('option');
                        o.value = String(c.id); o.textContent = c.name;
                        o.setAttribute('data-closing', c.closing_day); o.setAttribute('data-term', c.payment_term);
                        return o;
                    }));
                    state.textContent = found.rows.length === 0 ? words.none : (found.more ? words.many : words.found).replace('__COUNT__', String(found.rows.length));
                })
                .catch(function () { if (mine === asked) { last = null; state.textContent = words.error; } });
        }
        // (the form does not hear the box: nothing of the document changed)
        box.addEventListener('input', function (e) { e.stopPropagation(); clearTimeout(timer); timer = setTimeout(search, 300); });
        box.addEventListener('change', function (e) { e.stopPropagation(); });
        box.addEventListener('keydown', function (e) {
            if (e.isComposing) { return; }
            if (e.key === 'Enter') { e.preventDefault(); search(); }
            if (e.key === 'ArrowDown') { e.preventDefault(); select.focus(); }
        });
    })();
    </script>
@endif
