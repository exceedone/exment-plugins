@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
<div style="padding:4px 0">
    <p class="text-muted" style="font-size:12px;margin-bottom:6px">{{ $Crm::trans('dashboard.lead', ['from' => $home['period']['from'], 'to' => $home['period']['to']]) }}</p>
    {{-- the note above the tiles: the box of a dashboard has a fixed height, and under the tiles it was the line cut at its edge --}}
    @if(($home['scope'] ?? 'all') !== 'all')
    <p class="text-muted crm-dashboard-note" style="font-size:11px;margin:0 0 8px">{{ $Crm::trans('tiles.linked_note') }}</p>
    @endif
    @include($Crm::view('_tiles'), ['home' => $home, 'note' => false])
    <a href="{{ $Crm::url() }}"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $Crm::trans('dashboard.open') }}</a>
</div>
