@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-cog" aria-hidden="true"></i> {{ $Crm::trans('setup.title') }}</h3>
    </div>
    <div class="box-body">
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        @if(count($steps))
        <ul>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ul>
        @endif

        @if($installed)
        <p><span class="label label-success"><i class="fa fa-check" aria-hidden="true"></i> {{ $Crm::trans('setup.installed') }}</span>
            <span class="text-muted">{{ $state['installed_at'] ?? '' }} / {{ $Crm::trans('setup.version', ['version' => $state['schema_version'] ?? '?']) }}</span></p>
        @if($needsUpgrade)<p class="text-warning">{{ $Crm::trans('setup.needs_upgrade') }}</p>@endif
        @endif

        <p>{{ $Crm::trans('setup.lead') }}</p>
        @if(!$packInstalled)
        <p class="text-warning">{{ $Crm::trans('setup.no_pack') }}
            @if(!empty($featureUrl))<a href="{{ $featureUrl }}">{{ $Crm::trans('setup.feature_link') }}</a>@endif</p>
        @elseif(count($missing))
        <p>{{ $Crm::trans('setup.columns_lead') }}</p>
        <ul>
            @foreach($missing as $table => $columns)
            <li><code>{{ $table }}</code>: @foreach($columns as $column)<code>{{ $column[0] }}</code>（{{ $column[1] }}）@if(!$loop->last), @endif @endforeach</li>
            @endforeach
        </ul>
        @else
        <p class="text-muted">{{ $Crm::trans('setup.columns_none') }}</p>
        @endif

        <form method="post" action="{{ $Crm::url('setup') }}">
            @csrf
            <button class="btn btn-primary" type="submit"><i class="fa fa-{{ $installed ? 'refresh' : 'rocket' }}" aria-hidden="true"></i> {{ $Crm::trans($installed ? 'setup.update' : 'setup.run') }}</button>
            @if($installed)<a class="btn btn-default" href="{{ $Crm::url() }}">{{ $Crm::trans('setup.home') }}</a>@endif
        </form>
    </div>
</div>
