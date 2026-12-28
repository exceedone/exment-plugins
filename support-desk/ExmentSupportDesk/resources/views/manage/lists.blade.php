@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($day = fn ($v) => empty($v) ? '' : substr(strval($v), 0, 10))
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'manage'])
<div class="sd-head">
    <h1>{{ $T('manage.title') }}</h1>
    <span class="sd-sub"></span>
    <div class="act">
        @if($isAdmin)<a class="sd-btn" href="{{ $Its::dataUrl($Its::T_PRODUCT) }}"><i class="fa fa-cube" aria-hidden="true"></i>{{ $T('manage.products') }}</a>@endif
        <a class="sd-btn" href="{{ $Its::publicUrl() }}" target="_blank" rel="noopener"><i class="fa fa-external-link" aria-hidden="true"></i>{{ $T('manage.public_page') }}</a>
    </div>
</div>
<nav class="sd-tabs" style="margin-bottom:12px" aria-label="{{ $T('manage.title') }}">
    @foreach($tabs as $name)<a href="{{ $Its::url('manage') }}?tab={{ $name }}" class="{{ $tab === $name ? 'on' : '' }}" @if($tab === $name) aria-current="page" @endif>{{ $T('manage.tab_' . $name) }}</a>@endforeach
</nav>
@if($tab === 'licenses' && !$issuerReady)
<div class="sd-warn" role="status"><i class="fa fa-key" aria-hidden="true"></i><div>{{ $T('manage.no_issuer') }}</div></div>
@endif
<div class="sd-card">
    <form method="get" action="{{ $Its::url('manage') }}" class="sd-row" style="margin-bottom:12px">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $f['q'] }}" placeholder="{{ $T('manage.search_' . $tab) }}" aria-label="{{ $T('manage.search') }}" style="width:260px">
        <select name="product" aria-label="{{ $T('manage.product') }}"><option value="">{{ $T('manage.all_products') }}</option>@foreach($products as $id => $name)<option value="{{ $id }}" @selected($f['product'] === strval($id))>{{ $name }}</option>@endforeach</select>
        <select name="state" aria-label="{{ $T('manage.state') }}"><option value="">{{ $T('manage.all_states') }}</option>@foreach($states as $key => $name)<option value="{{ $key }}" @selected($f['state'] === strval($key))>{{ $name }}</option>@endforeach</select>
        <button class="sd-btn primary" type="submit"><i class="fa fa-search" aria-hidden="true"></i>{{ $T('manage.search') }}</button>
        <span class="sd-sub">{{ $T('manage.count', ['n' => number_format($rows->total())]) }}</span>
        <span style="margin-left:auto"></span>
        @if($tab === 'licenses')<a class="sd-btn" href="{{ $Its::dataUrl($Its::T_LICENSE, 'create') }}"><i class="fa fa-plus" aria-hidden="true"></i>{{ $T('manage.add') }}</a>@endif
        @if($tab === 'maintenance')<a class="sd-btn" href="{{ $Its::dataUrl($Its::T_MAINTENANCE, 'create') }}"><i class="fa fa-plus" aria-hidden="true"></i>{{ $T('manage.add') }}</a>@endif
    </form>
    @if($tab === 'maintenance')
    <details style="margin-bottom:12px"><summary class="sd-sub" style="cursor:pointer">{{ $T('manage.import_title') }}</summary>
        <form method="post" action="{{ $Its::url('manage/maintenance/import') }}" enctype="multipart/form-data" class="sd-row" style="margin-top:10px">
            @csrf
            <select name="product" required aria-label="{{ $T('manage.product') }}"><option value="">{{ $T('manage.product') }}</option>@foreach($maintenanceProducts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
            <input type="file" name="csv" accept=".csv,text/csv" required aria-label="CSV">
            <button class="sd-btn" type="submit"><i class="fa fa-upload" aria-hidden="true"></i>{{ $T('manage.import_button') }}</button>
        </form>
        <p class="sd-sub" style="margin-top:8px">{{ $T('manage.import_help') }}</p>
    </details>
    @endif
    @if($rows->isEmpty())<div class="sd-emptybox">{{ $T('manage.none') }}</div>@else
    <div class="sd-scroll"><table class="sd-table">
    @if($tab === 'inquiries')
        <thead><tr>@foreach(['number', 'product', 'subject', 'state', 'person', 'email', 'received'] as $h)<th scope="col">{{ $T('manage.' . $h) }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $r)@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($r))
        <tr><td><a href="{{ $Its::url('ticket', strval($r->id)) }}">{{ $v['ticket_no'] ?? $r->id }}</a></td><td>{{ $v['product'] ?? '' }}</td><td class="subj"><a href="{{ $Its::url('ticket', strval($r->id)) }}">{{ $v['subject'] ?? '' }}</a></td>
            <td><span class="sd-pill">{{ $ticketStatuses[$v['status'] ?? ''] ?? '' }}</span></td><td>{{ $v['requester_name'] ?? '' }}</td><td>{{ $v['requester_email'] ?? '' }}</td><td>{{ optional($r->created_at)->format('Y-m-d H:i') }}</td></tr>
        @endforeach</tbody>
    @elseif($tab === 'quotes')
        <thead><tr>@foreach(['number', 'company', 'person', 'content', 'total', 'state', 'received'] as $h)<th scope="col" @if($h === 'total') class="r" @endif>{{ $T('manage.' . $h) }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $r)@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($r))@php($lines = \App\Plugins\ExmentSupportDesk\Portal\Store::lines($r))
        <tr><td><a href="{{ $Its::url('manage/quote', strval($r->id)) }}">{{ $v['quote_no'] ?? $r->id }}</a></td><td>{{ $v['company'] ?? '' }}</td><td>{{ $v['person'] ?? '' }}</td><td class="subj">{{ implode('、', array_column($lines, 'name')) }}</td>
            <td class="r">{{ isset($v['total']) && ($v['status'] ?? '') !== 'new' ? '¥' . number_format(intval($v['total'])) : '' }}</td><td><span class="sd-pill">{{ $states[$v['status'] ?? ''] ?? '' }}</span></td><td>{{ optional($r->created_at)->format('Y-m-d H:i') }}</td></tr>
        @endforeach</tbody>
    @elseif($tab === 'licenses')
        <thead><tr>@foreach(['number', 'product', 'key', 'issued_on', 'expires_on', 'state', 'actions', 'company', 'person', 'email'] as $h)<th scope="col">{{ $T('manage.' . $h) }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $r)@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($r))@php($status = $v['status'] ?? '')@php($over = $status === 'issued' && !empty($v['expires_on']) && $day($v['expires_on']) < $today->format('Y-m-d'))
        <tr><td><a href="{{ $Its::dataUrl($Its::T_LICENSE, $r->id) }}">{{ $v['license_no'] ?? '#' . $r->id }}</a></td><td>{{ $editions[intval($v['product'] ?? 0) . ':' . ($v['edition'] ?? '')] ?? trim(($products[intval($v['product'] ?? 0)] ?? '') . ' ' . ($v['edition'] ?? '')) }}@if(($v['kind'] ?? '') === 'trial') <span class="sd-pill">{{ $T('manage.trial') }}</span>@endif</td>
            <td>@if(!empty($v['license_key']))<code>{{ $v['license_key'] }}</code>@endif</td><td>{{ $day($v['issued_on'] ?? '') }}</td><td class="{{ $over ? 'over' : '' }}">{{ $day($v['expires_on'] ?? '') }}</td>
            <td><span class="sd-pill">{{ $over ? $T('manage.expired') : ($states[$status] ?? '') }}</span></td>
            <td><div class="sd-row" style="flex-wrap:nowrap">
            @if($status === 'issued' && !empty($v['license_key']))
                <a class="sd-btn small" href="{{ $Its::url('manage/license', strval($r->id), 'pdf') }}">{{ $T('manage.certificate') }}</a>
                @if(!empty($v['email']))<form method="post" action="{{ $Its::url('manage/license', strval($r->id), 'send') }}" onsubmit="return confirm(this.dataset.ask)" data-ask="{{ $T('manage.send_ask', ['email' => $v['email']]) }}">@csrf<button class="sd-btn small" type="submit">{{ $T('manage.send') }}</button></form>@endif
            @elseif($status === 'waiting')
                <form method="post" action="{{ $Its::url('manage/license', strval($r->id), 'issue') }}">@csrf<button class="sd-btn small" type="submit" @disabled(!$issuerReady)>{{ $T('manage.issue') }}</button></form>
            @endif</div></td><td>{{ $v['company'] ?? '' }}</td><td>{{ $v['person'] ?? '' }}</td><td>{{ $v['email'] ?? '' }}</td></tr>
        @endforeach</tbody>
    @else
        <thead><tr>@foreach(['number', 'product', 'company', 'person', 'email', 'tel', 'address', 'start_on', 'end_on', 'state', 'last_billed_on', 'amount'] as $h)<th scope="col" @if($h === 'amount') class="r" @endif>{{ $T('manage.' . $h) }}</th>@endforeach</tr></thead>
        <tbody>@foreach($rows as $r)@php($v = \App\Plugins\ExmentSupportDesk\EncryptedText::of($r))@php($end = $day($v['end_on'] ?? ''))@php($state = $end === '' ? 'unknown' : ($end < $today->format('Y-m-d') ? 'over' : ($end <= $soon->format('Y-m-d') ? 'soon' : 'active')))
        <tr><td><a href="{{ $Its::dataUrl($Its::T_MAINTENANCE, $r->id) }}">{{ $v['contract_no'] ?? '#' . $r->id }}</a></td><td>{{ $products[intval($v['product'] ?? 0)] ?? '' }}</td><td>{{ $v['company'] ?? '' }}</td><td>{{ $v['person'] ?? '' }}</td><td>{{ $v['email'] ?? '' }}</td><td>{{ $v['tel'] ?? '' }}</td><td class="subj">{{ trim((!empty($v['zip']) ? '〒' . $v['zip'] . ' ' : '') . ($v['address'] ?? '')) }}</td>
            <td>{{ $day($v['start_on'] ?? '') }}</td><td class="{{ in_array($state, ['over', 'soon'], true) ? 'over' : '' }}">{{ $end }}</td><td><span class="sd-pill">{{ $states[$state] }}</span></td><td>{{ $day($v['last_billed_on'] ?? '') }}</td><td class="r">{{ isset($v['amount']) ? '¥' . number_format(intval($v['amount'])) : '' }}</td></tr>
        @endforeach</tbody>
    @endif
    </table></div>
    @if($rows->hasPages())<div class="sd-row" style="margin-top:12px;justify-content:center">
        @if(!$rows->onFirstPage())<a class="sd-btn small" href="{{ $rows->previousPageUrl() }}">{{ $T('manage.previous') }}</a>@endif
        <span class="sd-sub">{{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
        @if($rows->hasMorePages())<a class="sd-btn small" href="{{ $rows->nextPageUrl() }}">{{ $T('manage.next') }}</a>@endif
    </div>@endif
    @endif
</div>
</div>
