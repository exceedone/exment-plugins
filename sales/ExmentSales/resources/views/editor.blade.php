@php($Sales = \App\Plugins\ExmentSales\Sales::class)
@php($h = $values['header'])
@php($labels = $columns['labels'])
@php($options = $columns['options'])
@php($lineLabels = $lineColumns['labels'])
@php($rates = $lineColumns['options']['tax_rate'] ?? ['10' => '10%', '8' => '8%', '0' => '0%'])
@php($lineTypes = $lineColumns['options']['line_type'] ?? [])
@php($label = function ($column) use ($labels) { return $labels[$column] ?? $column; })
<style>
#sales-editor .sales-wrap{display:flex;gap:16px;align-items:flex-start}
#sales-editor .sales-input{flex:1 1 50%;min-width:0}
#sales-editor .sales-preview{flex:1 1 50%;min-width:0;position:sticky;top:60px}
#sales-editor .sales-a4{width:100%;aspect-ratio:210/297;border:1px solid #ccc;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.15)}
#sales-editor .sales-lines td,#sales-editor .sales-lines th{padding:3px 4px;vertical-align:middle}
#sales-editor .sales-lines{min-width:560px}
#sales-editor:not(.sales-simple) .sales-lines{min-width:980px}
#sales-editor .sales-lines input,#sales-editor .sales-lines select{width:100%}
#sales-editor .sales-lines [name$="[item_name]"]{min-width:150px}
#sales-editor .sales-lines [name$="[quantity]"]{min-width:64px}
#sales-editor .sales-lines [name$="[unit]"]{min-width:48px}
#sales-editor .sales-lines [name$="[unit_price]"]{min-width:96px}
#sales-editor .sales-lines [name$="[tax_rate]"]{min-width:76px}
#sales-editor .sales-lines .sales-item-open{min-width:120px}
#sales-editor .sales-lines .sales-amount{white-space:nowrap}
#sales-editor .sales-lines .sales-num{text-align:right}
#sales-editor .sales-totals{width:auto;margin-left:auto;min-width:260px}
#sales-editor .sales-totals th{font-weight:normal;color:#555;padding:2px 10px}
#sales-editor .sales-totals td{text-align:right;padding:2px 10px}
#sales-editor .sales-totals tr.sales-total td,#sales-editor .sales-totals tr.sales-total th{font-weight:bold;color:inherit;border-top:1px solid #ccc}
#sales-editor.sales-simple .sales-more{display:none}
#sales-editor .sales-tabs{display:none}
#sales-editor .sales-warn{color:#b26a00}
@media (max-width: 900px){
  #sales-editor .sales-wrap{display:block}
  #sales-editor .sales-tabs{display:flex;gap:6px;margin-bottom:10px}
  #sales-editor .sales-preview{position:static}
  #sales-editor.sales-show-preview .sales-input{display:none}
  #sales-editor:not(.sales-show-preview) .sales-preview{display:none}
  #sales-editor .sales-lines{font-size:12px}
  #sales-editor .box-tools,#sales-editor .card-header .float-end{position:static;float:none!important;display:block;margin-top:6px}
}
</style>
<div class="box box-default card sales-simple" id="sales-editor" data-kind="{{ $kind }}">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-file-text-o" aria-hidden="true"></i> {{ $title }}
            <small style="margin-left:8px">{{ $Sales::trans('editor.number') }}: <span id="sales-number">{{ $values['number'] ?? $Sales::trans('editor.number_auto') }}</span></small>
        </h3>
        <div class="box-tools pull-right float-end">
            <a class="btn btn-sm btn-default btn-secondary" href="{{ $listUrl }}" id="sales-to-list"><i class="fa fa-list" aria-hidden="true"></i> {{ $Sales::trans('editor.back') }}</a>
            <button type="button" class="btn btn-sm btn-default btn-secondary" id="sales-toggle-more" aria-pressed="false">{{ $Sales::trans('editor.more') }}</button>
            @if($pdfUrl)<a class="btn btn-sm btn-default btn-secondary" href="{{ $pdfUrl }}" target="_blank" rel="noopener"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> {{ $Sales::trans('editor.pdf') }}</a>@endif
            @if($sendUrl)<a class="btn btn-sm btn-default btn-secondary" href="{{ $sendUrl }}" id="sales-send"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $Sales::trans('editor.send') }}</a>@endif
            @foreach($conversions as $suuid => $conversion)
                <form method="post" action="{{ $Sales::url('convert', $kind, (string) $value->id, $suuid) }}" style="display:inline" data-sales-convert="{{ $suuid }}">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <button type="submit" class="btn btn-sm btn-default btn-secondary"><i class="fa fa-share" aria-hidden="true"></i> {{ $conversion['label'] }}</button>
                </form>
            @endforeach
            @if($scheduleUrl)
                <form method="post" action="{{ $scheduleUrl }}" style="display:inline" id="sales-schedule">
                    <input type="hidden" name="_token" value="{{ csrf_token() }}">
                    <button type="submit" class="btn btn-sm btn-default btn-secondary"><i class="fa fa-calendar-check-o" aria-hidden="true"></i> {{ $Sales::trans('editor.schedule') }}</button>
                </form>
            @endif
        </div>
    </div>
    <div class="box-body card-body">
        @if(count($issuerMissing) > 0)
            <p class="sales-warn" id="sales-issuer-missing" role="status">▲ {{ $Sales::trans('editor.issuer_missing', ['items' => implode('、', array_map(function ($key) use ($Sales) { return $Sales::trans('editor.issuer_items.' . $key); }, $issuerMissing))]) }}
                @if(\Exment::user()->hasPermission(\Exceedone\Exment\Enums\Permission::SYSTEM))<a href="{{ admin_url('document_issuer') }}">{{ $Sales::trans('editor.issuer_open') }}</a>@endif
            </p>
        @endif
        <div class="sales-tabs" role="tablist">
            <button type="button" class="btn btn-sm btn-primary" data-sales-tab="input">{{ $Sales::trans('editor.input') }}</button>
            <button type="button" class="btn btn-sm btn-default btn-secondary" data-sales-tab="preview">{{ $Sales::trans('editor.preview') }}</button>
        </div>
        <div class="sales-wrap">
            <form class="sales-input" method="post" action="{{ $saveUrl }}" id="sales-form" autocomplete="off">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">

                <div class="form-group mb-2">
                    <label for="sales-customer">{{ $label('customer') }} *</label>
                    @include($Sales::view('customer'), ['id' => 'sales-customer', 'name' => 'header[customer]', 'customers' => $customers,
                        'chosen' => $h['customer'] ?? '', 'empty' => $values['masked']['customer'] ?? $Sales::trans('editor.choose'), 'required' => !isset($values['masked']['customer']), 'small' => false])
                </div>

                <div class="row">
                    @foreach(array_merge([$definition['date']], $definition['dates']) as $column)
                    <div class="col-sm-6 form-group mb-2">
                        <label for="sales-{{ $column }}">{{ $label($column) }}{{ $column === $definition['date'] ? ' *' : '' }}</label>
                        <input type="date" class="form-control" id="sales-{{ $column }}" name="header[{{ $column }}]" value="{{ $h[$column] ?? '' }}" data-sales-value="{{ $column }}" {{ $column === $definition['date'] ? 'required' : '' }}>
                        @if($column === 'due_date')<small class="form-text text-muted help-block" id="sales-due-help">{{ $Sales::trans('editor.due_auto') }} <span id="sales-due-suggest"></span></small>@endif
                    </div>
                    @endforeach
                </div>

                @if($definition['subject'])
                <div class="form-group mb-2">
                    <label for="sales-subject">{{ $label($definition['subject']) }}</label>
                    <input type="text" class="form-control" id="sales-subject" name="header[{{ $definition['subject'] }}]" value="{{ $h[$definition['subject']] ?? '' }}" placeholder="{{ $values['masked'][$definition['subject']] ?? '' }}" maxlength="256" data-sales-value="{{ $definition['subject'] }}">
                </div>
                @endif

                @if($definition['lines'] === null)
                <div class="row">
                    <div class="col-sm-6 form-group mb-2">
                        <label for="sales-amount">{{ $label('amount') }} *</label>
                        <input type="number" class="form-control" id="sales-amount" name="header[amount]" value="{{ $h['amount'] ?? '' }}" required data-sales-value="amount">
                    </div>
                    <div class="col-sm-6 form-group mb-2">
                        <label for="sales-receipt_for">{{ $label('receipt_for') }}</label>
                        <input type="text" class="form-control" id="sales-receipt_for" name="header[receipt_for]" value="{{ $h['receipt_for'] ?? '' }}" placeholder="{{ $values['masked']['receipt_for'] ?? '' }}" maxlength="256" data-sales-value="receipt_for">
                    </div>
                </div>
                @endif

                <div class="row sales-more">
                    @foreach($definition['more'] as $column)
                    <div class="col-sm-6 form-group mb-2">
                        <label for="sales-{{ $column }}">{{ $label($column) }}</label>
                        @if(isset($options[$column]))
                            <select class="form-control form-select" id="sales-{{ $column }}" name="header[{{ $column }}]" data-sales-value="{{ $column }}">
                                <option value=""></option>
                                @foreach($options[$column] as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" {{ (string) ($h[$column] ?? '') === (string) $optionValue ? 'selected' : '' }}>{{ $optionLabel }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="number" min="1" class="form-control" id="sales-{{ $column }}" name="header[{{ $column }}]" value="{{ $h[$column] ?? '' }}" placeholder="{{ $values['masked'][$column] ?? '' }}" data-sales-value="{{ $column }}">
                        @endif
                    </div>
                    @endforeach
                </div>

                @if($definition['lines'] !== null)
                <h4 style="margin-top:12px">{{ $Sales::trans('editor.lines') }}</h4>
                <div class="table-responsive">
                <table class="table table-condensed table-sm sales-lines" id="sales-lines">
                    <thead><tr>
                        <th class="sales-more">{{ $Sales::trans('editor.item_pick') }}</th>
                        <th class="sales-more">{{ $lineLabels['item_code'] ?? 'item_code' }}</th>
                        <th>{{ $lineLabels['item_name'] ?? 'item_name' }}</th>
                        <th>{{ $lineLabels['quantity'] ?? 'quantity' }}</th>
                        <th>{{ $lineLabels['unit'] ?? 'unit' }}</th>
                        <th>{{ $lineLabels['unit_price'] ?? 'unit_price' }}</th>
                        <th>{{ $lineLabels['tax_rate'] ?? 'tax_rate' }}</th>
                        <th title="{{ $Sales::trans('editor.amount_auto') }}">{{ $lineLabels['amount'] ?? 'amount' }}</th>
                        <th class="sales-more">{{ $lineLabels['line_type'] ?? 'line_type' }}</th>
                        <th class="sales-more">{{ $lineLabels['note'] ?? 'note' }}</th>
                        <th style="width:32px"></th>
                    </tr></thead>
                    <tbody></tbody>
                </table>
                </div>
                <button type="button" class="btn btn-sm btn-default btn-secondary" id="sales-add-line"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Sales::trans('editor.add_line') }}</button>

                <table class="sales-totals" id="sales-totals" aria-live="polite">
                    <tbody>
                        <tr><th>{{ $Sales::trans('editor.subtotal') }}</th><td id="sales-subtotal">¥0</td></tr>
                        <tr class="sales-rate-rows" hidden><td colspan="2"></td></tr>
                        <tr><th>{{ $Sales::trans('editor.tax') }}</th><td id="sales-tax">¥0</td></tr>
                        <tr class="sales-total"><th>{{ $Sales::trans('editor.total') }}</th><td id="sales-total">¥0</td></tr>
                    </tbody>
                </table>
                <p class="text-muted small" id="sales-reduced" hidden>{{ $Sales::trans('editor.reduced') }}</p>
                @endif

                <div class="form-group mb-2" style="margin-top:10px">
                    <label for="sales-note">{{ $label('note') }}</label>
                    <textarea class="form-control" id="sales-note" name="header[note]" rows="3" placeholder="{{ $values['masked']['note'] ?? '' }}" data-sales-value="note">{{ $h['note'] ?? '' }}</textarea>
                </div>

                <div style="margin-top:12px">
                    <button type="submit" class="btn btn-primary" id="sales-save"><i class="fa fa-save" aria-hidden="true"></i> {{ $Sales::trans('editor.save') }}</button>
                    @if(in_array('invoice', $definition['to'], true))
                        <button type="submit" class="btn btn-default btn-secondary" name="then" value="invoice" id="sales-save-invoice">{{ $Sales::trans('editor.save_invoice') }}</button>
                    @endif
                </div>
            </form>

            <div class="sales-preview">
                @if($previewUrl)
                    <p class="text-muted small" id="sales-preview-state" role="status"></p>
                    <iframe class="sales-a4" id="sales-a4" title="{{ $Sales::trans('editor.preview') }}" sandbox=""></iframe>
                @else
                    <p class="text-muted" id="sales-preview-none">{{ $Sales::trans('editor.preview_none') }}</p>
                @endif
            </div>
        </div>
    </div>
</div>
@if($items !== null)@include($Sales::view('item'))@endif
<script type="application/json" id="sales-data">{!! json_encode([
    'id' => isset($value) ? $value->id : null,
    'linesTable' => $definition['lines'],
    'lines' => $values['lines'],
    'items' => $items,
    'itemsUrl' => $Sales::url('items'),
    'rates' => $rates,
    'lineTypes' => $lineTypes,
    'previewUrl' => $previewUrl,
    'words' => ['remove' => $Sales::trans('editor.remove_line'), 'error' => $Sales::trans('editor.preview_error'), 'wait' => $Sales::trans('editor.preview_wait'),
        'taxOf' => $Sales::trans('editor.tax_of', ['rate' => '__RATE__']), 'dueSuggest' => $Sales::trans('editor.due_suggest', ['date' => '__DATE__']),
        'more' => $Sales::trans('editor.more'), 'simple' => $Sales::trans('editor.simple'), 'choose' => $Sales::trans('editor.choose'), 'itemOther' => $Sales::trans('item.other')],
    'itemWords' => ['search' => $Sales::trans('item.search'), 'recent' => $Sales::trans('item.recent'), 'none_chosen' => $Sales::trans('item.none_chosen'), 'none' => $Sales::trans('item.none'),
        'found' => $Sales::trans('customer.found', ['count' => '__COUNT__']), 'many' => $Sales::trans('customer.many', ['count' => '__COUNT__']), 'error' => $Sales::trans('customer.error')],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
<script>
(function () {
    'use strict';
    var root = document.getElementById('sales-editor');
    if (!root || root.getAttribute('data-ready') === '1') { return; }
    root.setAttribute('data-ready', '1');
    var data = JSON.parse(document.getElementById('sales-data').textContent);
    var form = document.getElementById('sales-form');
    var body = document.querySelector('#sales-lines tbody');
    var counter = 0;
    var pickItem = data.items ? window.exmentSalesItemPicker(data.items, data.itemsUrl, data.itemWords) : null;
    var itemNames = data.items ? data.items.chosen : {};

    // ---- the numbers, as Exment computes them when it is saved (Calc.php)
    function amount(quantity, price) {
        if (quantity === '' || price === '' || isNaN(Number(quantity)) || isNaN(Number(price))) { return null; }
        var product = Math.round(Number(quantity) * 100) * Math.round(Number(price));
        return (product < 0 ? -1 : 1) * Math.floor(Math.abs(product) / 100);
    }
    function down(n, d) { return (n < 0 ? -1 : 1) * Math.floor(Math.abs(n) / d); }
    function totals(lines, included) {
        var sums = {};
        lines.forEach(function (l) { if (l.amount === null) { return; } var r = parseInt(l.rate, 10) || 0; sums[r] = (sums[r] || 0) + l.amount; });
        var rates = Object.keys(sums).map(Number).sort(function (a, b) { return b - a; });
        var out = { rates: [], subtotal: 0, tax: 0, total: 0 };
        rates.forEach(function (r) {
            var sum = sums[r], tax, sub;
            if (included) { tax = down(sum * r, 100 + r); sub = sum - tax; } else { tax = down(sum * r, 100); sub = sum; }
            out.rates.push({ rate: r, subtotal: sub, tax: tax });
            out.subtotal += sub; out.tax += tax;
        });
        out.total = out.subtotal + out.tax;
        return out;
    }
    function yen(n) { return '¥' + Number(n).toLocaleString('ja-JP'); }
    function lastDay(y, m) { return new Date(y, m + 1, 0).getDate(); }
    function dueDate(dateText, term, closing) {
        var p = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateText || ''); if (!p) { return null; }
        var y = +p[1], m = +p[2] - 1, d = +p[3], close;
        if (/^\d+$/.test(closing || '') && +closing >= 1 && +closing <= 28) {
            if (d > +closing) { m++; }
            close = new Date(y, m, +closing);
        } else {
            close = new Date(y, m, lastDay(y, m));
        }
        var cy = close.getFullYear(), cm = close.getMonth(), due;
        if (term === 'month_end') { due = new Date(cy, cm, lastDay(cy, cm)); }
        else if (term === 'next_next_month_end') { due = new Date(cy, cm + 2, lastDay(cy, cm + 2)); }
        else if (term === 'days_30') { due = new Date(cy, cm, close.getDate() + 30); }
        else { due = new Date(cy, cm + 1, lastDay(cy, cm + 1)); }
        var mm = String(due.getMonth() + 1).padStart(2, '0'), dd = String(due.getDate()).padStart(2, '0');
        return due.getFullYear() + '-' + mm + '-' + dd;
    }

    // ---- the lines
    function option(value, text, selected) {
        var o = document.createElement('option'); o.value = value; o.textContent = text; if (selected) { o.selected = true; } return o;
    }
    function cell(className) { var td = document.createElement('td'); if (className) { td.className = className; } return td; }
    function input(name, type, value, attrs) {
        var i = document.createElement('input'); i.type = type; i.name = name; i.value = value == null ? '' : value; i.className = 'form-control input-sm form-control-sm';
        Object.keys(attrs || {}).forEach(function (k) { i.setAttribute(k, attrs[k]); }); return i;
    }
    function addLine(line) {
        line = line || {};
        var i = counter++, base = 'lines[' + i + ']', tr = document.createElement('tr');
        tr.setAttribute('data-sales-line', String(i));
        var hidden = input(base + '[id]', 'hidden', line.id || ''); tr.appendChild(hidden);

        // the item: its id, and a button that opens the one box of the items here (item.blade.php)
        var item = input(base + '[item]', 'hidden', line.item || ''), pick = document.createElement('button'), empty = (line.masked || {}).item || data.words.choose;
        pick.type = 'button'; pick.className = 'btn btn-sm btn-default btn-secondary sales-item-open'; pick.setAttribute('aria-expanded', 'false');
        pick.textContent = !line.item ? empty : (itemNames[line.item] || data.words.itemOther);
        var td = cell('sales-more'); td.appendChild(item); td.appendChild(pick); tr.appendChild(td);
        td = cell('sales-more'); td.appendChild(input(base + '[item_code]', 'text', line.item_code, { maxlength: 256, placeholder: (line.masked || {}).item_code || '' })); tr.appendChild(td);
        td = cell(); td.appendChild(input(base + '[item_name]', 'text', line.item_name, { maxlength: 256, 'aria-label': 'item_name' })); tr.appendChild(td);
        td = cell(); td.appendChild(input(base + '[quantity]', 'number', line.quantity, { step: '0.01', 'class': 'form-control input-sm form-control-sm sales-num' })); tr.appendChild(td);
        td = cell(); td.appendChild(input(base + '[unit]', 'text', line.unit, { maxlength: 256, placeholder: (line.masked || {}).unit || '' })); tr.appendChild(td);
        td = cell(); td.appendChild(input(base + '[unit_price]', 'number', line.unit_price, { step: '1', 'class': 'form-control input-sm form-control-sm sales-num' })); tr.appendChild(td);
        var rate = document.createElement('select'); rate.className = 'form-control form-select input-sm form-control-sm'; rate.name = base + '[tax_rate]';
        // a line of text has no tax rate: an empty choice, chosen for it
        rate.appendChild(option('', '-', line.line_type === 'text' && !line.tax_rate));
        Object.keys(data.rates).sort(function (a, b) { return b - a; }).forEach(function (r) { rate.appendChild(option(r, data.rates[r], line.line_type === 'text' ? String(line.tax_rate || '') === String(r) : String(line.tax_rate || '10') === String(r))); });
        td = cell(); td.appendChild(rate); tr.appendChild(td);
        td = cell('sales-num sales-amount'); tr.appendChild(td);
        var type = document.createElement('select'); type.className = 'form-control form-select input-sm form-control-sm'; type.name = base + '[line_type]';
        Object.keys(data.lineTypes).forEach(function (t) { type.appendChild(option(t, data.lineTypes[t], String(line.line_type || 'normal') === t)); });
        td = cell('sales-more'); td.appendChild(type); tr.appendChild(td);
        td = cell('sales-more'); td.appendChild(input(base + '[note]', 'text', line.note, { maxlength: 256, placeholder: (line.masked || {}).note || '' })); tr.appendChild(td);
        var remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-sm btn-link'; remove.title = data.words.remove;
        remove.setAttribute('aria-label', data.words.remove); remove.innerHTML = '<i class="fa fa-times" aria-hidden="true"></i>';
        remove.addEventListener('click', function () { tr.parentNode.removeChild(tr); changed(); });
        td = cell(); td.appendChild(remove); tr.appendChild(td);

        // an item chosen: its code, name, unit, price and rate (the fields stay editable)
        pick.addEventListener('click', function () { pickItem(pick, function (it) {
            item.value = it ? it.id : '';
            pick.textContent = it ? it.label : empty;
            if (!it) { return; }
            tr.querySelector('[name$="[item_code]"]').value = it.line_code;
            tr.querySelector('[name$="[item_name]"]').value = it.line_name;
            tr.querySelector('[name$="[unit]"]').value = it.unit;
            tr.querySelector('[name$="[unit_price]"]').value = it.price;
            if (data.rates[it.rate] !== undefined) { rate.value = it.rate; }
            changed();
        }); });
        body.appendChild(tr);
    }
    function lines() {
        if (!body) { return []; }
        return Array.prototype.map.call(body.querySelectorAll('tr[data-sales-line]'), function (tr) {
            var v = function (k) { var e = tr.querySelector('[name$="[' + k + ']"]'); return e ? e.value : ''; };
            var a = amount(v('quantity'), v('unit_price'));
            tr.querySelector('.sales-amount').textContent = a === null ? '' : yen(a);
            return { id: v('id'), item: v('item'), item_code: v('item_code'), item_name: v('item_name'), quantity: v('quantity'), unit: v('unit'),
                unit_price: v('unit_price'), tax_rate: v('tax_rate'), line_type: v('line_type'), note: v('note'), amount: a, rate: v('tax_rate') };
        });
    }
    function header() {
        var out = {};
        Array.prototype.forEach.call(form.querySelectorAll('[data-sales-value]'), function (e) { out[e.getAttribute('data-sales-value')] = e.value; });
        return out;
    }

    // ---- the totals and the due date, then the preview
    var timer = null, asked = 0;
    function changed() {
        var ls = lines(), h = header();
        if (body) {
            var t = totals(ls, h.price_mode === 'inclusive');
            document.getElementById('sales-subtotal').textContent = yen(t.subtotal);
            document.getElementById('sales-tax').textContent = yen(t.tax);
            document.getElementById('sales-total').textContent = yen(t.total);
            var rows = document.querySelector('#sales-totals .sales-rate-rows');
            rows.hidden = t.rates.length === 0;
            rows.firstElementChild.innerHTML = '';
            t.rates.forEach(function (r) {
                var line = document.createElement('div'); line.className = 'text-muted small';
                line.textContent = data.words.taxOf.replace('__RATE__%', String(r.rate) + '%' + (r.rate === 8 ? '※' : '')).replace('__RATE__', String(r.rate)) + ' ' + yen(r.tax) + ' (' + yen(r.subtotal) + ')';
                rows.firstElementChild.appendChild(line);
            });
            document.getElementById('sales-reduced').hidden = !t.rates.some(function (r) { return r.rate === 8; });
        }
        var suggest = document.getElementById('sales-due-suggest');
        if (suggest) {
            var select = document.getElementById('sales-customer'), c = select.value !== '' ? select.options[select.selectedIndex] : null;
            var date = h.invoice_date ? dueDate(h.invoice_date, c ? c.getAttribute('data-term') : '', c ? c.getAttribute('data-closing') : '') : null;
            suggest.textContent = date ? data.words.dueSuggest.replace('__DATE__', date) : '';
            var due = document.getElementById('sales-due_date');
            if (due) { due.placeholder = date || ''; }
        }
        clearTimeout(timer);
        timer = setTimeout(preview, 600);
    }
    function preview() {
        var frame = document.getElementById('sales-a4');
        if (!frame || !data.previewUrl) { return; }
        var state = document.getElementById('sales-preview-state');
        var h = header(), children = {};
        if (data.linesTable) {
            children[data.linesTable] = lines().map(function (l) {
                return { item_name: l.item_name, item_code: l.item_code, quantity: l.quantity, unit: l.unit, unit_price: l.unit_price,
                    amount: l.amount === null ? '' : String(l.amount), tax_rate: l.tax_rate, line_type: l.line_type, note: l.note };
            });
        }
        var mine = ++asked;
        state.textContent = data.words.wait;
        var token = document.querySelector('meta[name=csrf-token]');
        fetch(data.previewUrl, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token ? token.content : form.querySelector('[name=_token]').value },
            body: JSON.stringify({ values: h, children: children, id: data.id })
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, json: j }; }); }).then(function (res) {
            if (mine !== asked) { return; }
            if (!res.ok || !res.json.result) { state.textContent = data.words.error + (res.json.message || ''); return; }
            state.textContent = '';
            // the HTML of Exment's renderer (every value escaped), in a frame without scripts
            // the images of the renderer are written for TCPDF (src="@<base64>"): data URLs for a browser
            var html = String(res.json.html).replace(/src="@([A-Za-z0-9+\/=]+)"/g, 'src="data:image/png;base64,$1"');
            frame.srcdoc = '<!doctype html><html><head><meta charset="utf-8"><style>body{margin:0;padding:6%;font-family:sans-serif;font-size:10px;color:#000}table{border-collapse:collapse;width:100%}img{max-width:100%}</style></head><body>' + html + '</body></html>';
        }).catch(function (e) { if (mine === asked) { state.textContent = data.words.error + e; } });
    }

    // ---- simple / more, the tabs of a phone
    var toggle = document.getElementById('sales-toggle-more');
    function setMore(more) {
        root.classList.toggle('sales-simple', !more);
        toggle.textContent = more ? data.words.simple : data.words.more;
        toggle.setAttribute('aria-pressed', more ? 'true' : 'false');
        try { window.localStorage.setItem('exment-sales-more', more ? '1' : '0'); } catch (e) { /* not kept */ }
    }
    var kept = null;
    try { kept = window.localStorage.getItem('exment-sales-more'); } catch (e) { kept = null; }
    setMore(kept === '1');
    toggle.addEventListener('click', function () { setMore(root.classList.contains('sales-simple')); });
    Array.prototype.forEach.call(root.querySelectorAll('[data-sales-tab]'), function (b) {
        b.addEventListener('click', function () {
            var show = b.getAttribute('data-sales-tab') === 'preview';
            root.classList.toggle('sales-show-preview', show);
            Array.prototype.forEach.call(root.querySelectorAll('[data-sales-tab]'), function (x) {
                var on = x === b; x.classList.toggle('btn-primary', on); x.classList.toggle('btn-default', !on); x.classList.toggle('btn-secondary', !on);
            });
            if (show) { preview(); }
        });
    });

    if (body) {
        (data.lines.length > 0 ? data.lines : [{}]).forEach(addLine);
        document.getElementById('sales-add-line').addEventListener('click', function () { addLine({}); changed(); });
    }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    changed();
})();
</script>
