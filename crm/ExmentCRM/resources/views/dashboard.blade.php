@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
{{-- The box of a dashboard shows 400px and then scrolls: everything is made to fit at two columns of tiles
     (four rows). Lower tiles, and the link to the app on the line of the note, so nothing is under the tiles.
     Only inside .crm-dashboard: the home of the app keeps the sizes of _tiles. Heights at two columns:
     4 (padding) + 21 (description) + 51 (note, three lines) + 259 (tiles: 64 + 64 + 64 + 49, three gaps of 6) = 335px --}}
<style>
.crm-dashboard{padding:2px 0}
.crm-dashboard .crm-dashboard-lead{font-size:12px;line-height:17px;margin:0 0 4px}
.crm-dashboard .crm-dashboard-note{font-size:11px;line-height:15px;margin:0 0 6px;overflow:hidden}
.crm-dashboard .crm-dashboard-open{float:right;margin-left:12px;font-size:12px;line-height:15px;white-space:nowrap}
.crm-dashboard .crm-tiles{gap:6px;margin-bottom:0}
.crm-dashboard .crm-tile{padding:5px 10px}
.crm-dashboard .crm-tile .crm-label{font-size:11px;line-height:15px}
.crm-dashboard .crm-tile .crm-value{font-size:18px;line-height:22px}
.crm-dashboard .crm-tile .crm-sub{font-size:11px;line-height:15px}
</style>
<div class="crm-dashboard">
    <p class="text-muted crm-dashboard-lead">{{ $Crm::trans('dashboard.lead', ['from' => $home['period']['from'], 'to' => $home['period']['to']]) }}</p>
    <p class="text-muted crm-dashboard-note">
        <a class="crm-dashboard-open" href="{{ $Crm::url() }}"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $Crm::trans('dashboard.open') }}</a>
        @if(($home['scope'] ?? 'all') !== 'all')
        {{ $Crm::trans('tiles.linked_note') }}
        @endif
    </p>
    @include($Crm::view('_tiles'), ['home' => $home, 'note' => false])
</div>
