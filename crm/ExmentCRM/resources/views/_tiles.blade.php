@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return number_format((float) $v); })
<style>
.crm-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:10px}
.crm-tile{flex:1 1 170px;min-width:150px;border:1px solid #e3e3e3;border-radius:6px;padding:10px 12px;background:#fff;color:inherit;display:block}
.crm-tile:hover{border-color:#3c8dbc;text-decoration:none;color:inherit}
.crm-tile .crm-label{font-size:12px;color:#777}
.crm-tile .crm-value{font-size:22px;font-weight:600;line-height:1.3}
.crm-tile .crm-sub{font-size:12px;color:#777}
.crm-tile.warn .crm-value{color:#c0392b}
</style>
<div class="crm-tiles">
    <a class="crm-tile" href="{{ admin_url('data/sales_deal') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.won') }}</div>
        <div class="crm-value">{{ $n($home['won']) }}</div>
        <div class="crm-sub">{{ $Crm::trans('tiles.count', ['count' => $home['won_count']]) }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/sales_deal') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.forecast') }}</div>
        <div class="crm-value">{{ $n($home['forecast']) }}</div>
        <div class="crm-sub">{{ $Crm::trans('tiles.weighted', ['amount' => $n($home['weighted'])]) }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/crm_target') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.rate') }}</div>
        <div class="crm-value">{{ $home['rate'] === null ? '—' : $home['rate'] . '%' }}</div>
        <div class="crm-sub">{{ $home['target'] === null ? $Crm::trans('tiles.no_target') : $Crm::trans('tiles.target', ['amount' => $n($home['target'])]) }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/sales_deal') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.open') }}</div>
        <div class="crm-value">{{ $home['open_count'] }}</div>
        <div class="crm-sub">{{ $n($home['open_amount']) }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/sales_activity') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.activities_today') }}</div>
        <div class="crm-value">{{ $home['activities_today'] }}</div>
        <div class="crm-sub">{{ $Crm::trans('tiles.planned', ['count' => count($home['planned_today'])]) }}</div>
    </a>
    <a class="crm-tile {{ count($home['overdue']) > 0 ? 'warn' : '' }}" href="{{ admin_url('data/sales_deal') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.overdue') }}</div>
        <div class="crm-value">{{ count($home['overdue']) }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/sales_quote') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.quotes_ending', ['days' => \App\Plugins\ExmentCRM\Metrics::QUOTE_DAYS]) }}</div>
        <div class="crm-value">{{ $home['quotes_ending'] }}</div>
    </a>
    <a class="crm-tile" href="{{ admin_url('data/sales_contract') }}">
        <div class="crm-label">{{ $Crm::trans('tiles.contracts_ending', ['days' => \App\Plugins\ExmentCRM\Metrics::CONTRACT_DAYS]) }}</div>
        <div class="crm-value">{{ $home['contracts_ending'] }}</div>
    </a>
</div>
{{-- the note under the tiles; a view that shows it elsewhere (the dashboard box) passes 'note' => false --}}
@if(($note ?? true) && ($home['scope'] ?? 'all') !== 'all')
<p class="text-muted" style="font-size:11px;margin:-4px 0 10px">{{ $Crm::trans('tiles.linked_note') }}</p>
@endif
