@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
<div style="padding:4px 0">
    <p class="text-muted" style="font-size:12px;margin-bottom:6px">{{ $Crm::trans('dashboard.lead', ['from' => $home['period']['from'], 'to' => $home['period']['to']]) }}</p>
    @include($Crm::view('_tiles'), ['home' => $home])
    <a href="{{ $Crm::url() }}"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $Crm::trans('dashboard.open') }}</a>
</div>
