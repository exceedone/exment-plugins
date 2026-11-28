@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-handshake-o" aria-hidden="true"></i> {{ $Crm::trans('home.title') }}</h3>
        @if($isAdmin)
        <div class="box-tools pull-right"><a class="btn btn-sm btn-default" href="{{ $Crm::url('setup') }}"><i class="fa fa-cog" aria-hidden="true"></i> {{ $Crm::trans('home.setup') }}</a></div>
        @endif
    </div>
    <div class="box-body">
        @if(!$packInstalled)
        <p class="text-warning">{{ $Crm::trans('home.no_pack') }}</p>
        @else
        <p>{{ $Crm::trans('home.lead') }}</p>
        @if(count($links) === 0)
        <p class="text-muted">{{ $Crm::trans('home.no_links') }}</p>
        @else
        <div class="row">
            @foreach($links as $link)
            <div class="col-xs-12 col-sm-6 col-md-4" style="margin-bottom:10px">
                <a class="btn btn-default btn-block btn-lg" style="text-align:left" href="{{ $link['url'] }}"><i class="fa {{ $link['icon'] }}" aria-hidden="true"></i> {{ $link['label'] }}</a>
            </div>
            @endforeach
        </div>
        @endif
        @endif
    </div>
</div>
