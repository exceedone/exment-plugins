@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($D = \App\Plugins\ExmentSupportDesk\Portal\Documents::class)
@php($fixed = !empty($v['invoice_no']))
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'manage'])
<div class="sd-head">
    <h1>{{ $v['quote_no'] ?? '' }}　{{ $v['company'] ?? '' }}</h1>
    <span class="sd-sub"><span class="sd-pill">{{ $statuses[$v['status'] ?? ''] ?? '' }}</span></span>
    <div class="act">
        @if(!empty($v['ticket']))<a class="sd-btn" href="{{ $Its::url('ticket', strval($v['ticket'])) }}"><i class="fa fa-ticket" aria-hidden="true"></i>{{ $T('manage.ticket') }}</a>@endif
        <a class="sd-btn" href="{{ $Its::url('manage') }}?tab=quotes">{{ $T('manage.back') }}</a>
    </div>
</div>
<div class="sd-card">
    <h2>{{ $T('manage.documents') }}</h2>
    <div class="sd-scroll"><table class="sd-table"><thead><tr>@foreach(['document', 'number', 'date', 'actions'] as $h)<th scope="col">{{ $T('manage.' . $h) }}</th>@endforeach</tr></thead><tbody>
    @foreach($docs as $doc)@php([$title, $noColumn, $dateColumn] = $D::QUOTE_DOCS[$doc])@php($made = $D::drawable($row, $doc) && ($doc !== 'quote' || !empty($v['quote_date'])))
    <tr><td><b>{{ $T('manage.doc_' . $doc) }}</b></td><td>{{ $made ? $v[$noColumn] : '' }}</td><td>{{ substr(strval($v[$dateColumn] ?? ''), 0, 10) }}</td><td>
        <div class="sd-row">
        @if($made)
            <a class="sd-btn small" href="{{ $Its::url('manage/quote', strval($row->id), 'pdf', $doc) }}"><i class="fa fa-download" aria-hidden="true"></i>PDF</a>
            @if($doc !== 'order' && ($maySeal || in_array($doc, $seals, true)))@php($on = in_array($doc, $seals, true))<span class="sd-sub">{{ $T($on ? 'manage.seal_is_on' : 'manage.seal_is_off') }}</span>@if($maySeal)<form method="post" action="{{ $Its::url('manage/quote', strval($row->id), 'doc') }}">@csrf<input type="hidden" name="doc" value="{{ $doc }}"><input type="hidden" name="seal" value="{{ $on ? '0' : '1' }}"><button class="sd-btn small" type="submit">{{ $T($on ? 'manage.seal_off' : 'manage.seal_on') }}</button></form>@endif @endif
            @if(!empty($v['email']))<form method="post" action="{{ $Its::url('manage/quote', strval($row->id), 'send', $doc) }}" onsubmit="return confirm(this.dataset.ask)" data-ask="{{ $T('manage.send_ask', ['email' => $v['email']]) }}">@csrf<button class="sd-btn small" type="submit"><i class="fa fa-envelope-o" aria-hidden="true"></i>{{ $T('manage.send') }}</button></form>@endif
            @if($doc === 'order' && empty($v['order_date']))<form method="post" action="{{ $Its::url('manage/quote', strval($row->id), 'ordered') }}">@csrf<button class="sd-btn small" type="submit">{{ $T('manage.got_order') }}</button></form>@endif
        @elseif($lacks[$doc] !== [])
            <span class="sd-sub">{{ $T('manage.issuer_lacks') }}（{{ implode('、', $lacks[$doc]) }}）</span>
        @elseif(!$priced)
            <span class="sd-sub">{{ $T('manage.price_first') }}</span>
        @else
            <form method="post" action="{{ $Its::url('manage/quote', strval($row->id), 'doc') }}" class="sd-row">@csrf<input type="hidden" name="doc" value="{{ $doc }}">@if($doc !== 'order')<input type="date" name="date" value="{{ date('Y-m-d') }}" aria-label="{{ $T('manage.date') }}">@endif<button class="sd-btn small primary" type="submit">{{ $T('manage.make') }}</button></form>
        @endif
        </div></td></tr>
    @endforeach
    </tbody></table></div>
    @if($fixed)<p class="sd-sub" style="margin-top:10px">{{ $T('manage.invoiced_is_fixed') }}</p>@endif
</div>
<form method="post" action="{{ $Its::url('manage/quote', strval($row->id)) }}">
@csrf
<fieldset @disabled($fixed) style="border:0;margin:0;padding:0;min-width:0">
<div class="sd-card">
    <h2>{{ $T('manage.lines') }}</h2>
    @if(!empty($v['request_note']))<p style="white-space:pre-wrap"><b>{{ $T('manage.request_note') }}</b><br>{{ $v['request_note'] }}</p>@endif
    <div class="sd-scroll"><table class="sd-table"><thead><tr><th scope="col">{{ $T('manage.item') }}</th><th scope="col">{{ $T('manage.quantity') }}</th><th scope="col">{{ $T('manage.unit') }}</th><th scope="col">{{ $T('manage.list_price') }}</th><th scope="col">{{ $T('manage.unit_price') }}</th><th scope="col">{{ $T('manage.tax_rate') }}</th><th scope="col">{{ $T('manage.line_note') }}</th></tr></thead><tbody>
    @for($i = 0; $i < count($lines) + ($fixed ? 0 : 3); $i++)@php($l = $lines[$i] ?? [])
    <tr><td><input type="text" name="lines[{{ $i }}][name]" value="{{ $l['name'] ?? '' }}" maxlength="200" style="width:100%;min-width:220px" aria-label="{{ $T('manage.item') }}"></td>
        <td><input type="text" inputmode="numeric" name="lines[{{ $i }}][quantity]" value="{{ $l['quantity'] ?? '' }}" style="width:80px;text-align:right" aria-label="{{ $T('manage.quantity') }}"></td>
        <td><input type="text" name="lines[{{ $i }}][unit]" value="{{ $l['unit'] ?? '' }}" maxlength="10" style="width:70px" aria-label="{{ $T('manage.unit') }}"></td>
        <td><input type="text" inputmode="numeric" name="lines[{{ $i }}][list_price]" value="{{ $l['list_price'] ?? '' }}" style="width:110px;text-align:right" aria-label="{{ $T('manage.list_price') }}"></td>
        <td><input type="text" inputmode="numeric" name="lines[{{ $i }}][unit_price]" value="{{ $l['unit_price'] ?? '' }}" style="width:120px;text-align:right" aria-label="{{ $T('manage.unit_price') }}"></td>
        <td><select name="lines[{{ $i }}][tax_rate]" aria-label="{{ $T('manage.tax_rate') }}">@foreach([10, 8, 0] as $rate)<option value="{{ $rate }}" @selected(intval($l['tax_rate'] ?? 10) === $rate)>{{ $rate }}%</option>@endforeach</select></td>
        <td><input type="text" name="lines[{{ $i }}][note]" value="{{ $l['note'] ?? '' }}" maxlength="20" style="width:90px" aria-label="{{ $T('manage.line_note') }}"></td></tr>
    @endfor
    </tbody></table></div>
    @if($priced)<p style="text-align:right;margin-top:12px">{{ $T('manage.subtotal') }} ¥{{ number_format($sum['subtotal']) }}　{{ $T('manage.tax') }} ¥{{ number_format($sum['tax']) }}　<b>{{ $T('manage.total') }} ¥{{ number_format($sum['total']) }}</b></p>@endif
</div>
<div class="sd-card">
    <h2>{{ $T('manage.customer') }}</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
    @foreach(['company', 'department', 'person', 'email', 'tel', 'zip', 'address'] as $key)<label>{{ $T('manage.' . $key) }}<br><input type="{{ $key === 'email' ? 'email' : 'text' }}" name="{{ $key }}" value="{{ $v[$key] ?? '' }}" maxlength="300" style="width:100%"></label>@endforeach
    </div>
    <label style="display:block;margin-top:12px">{{ $T('manage.doc_note') }}<br><textarea name="doc_note" maxlength="2000">{{ $v['doc_note'] ?? '' }}</textarea></label>
    @if(!$fixed)
    <div class="sd-row" style="margin-top:12px"><button class="sd-btn primary" type="submit">{{ $T('manage.save') }}</button><label><input type="checkbox" name="status" value="lost" @checked(($v['status'] ?? '') === 'lost')> {{ $T('manage.lost') }}</label></div>
    @endif
</div>
</fieldset>
</form>
</div>
