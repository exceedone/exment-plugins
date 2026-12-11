@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-cog" aria-hidden="true"></i> {{ $L::t('setup.title') }}</h3></div>
    <div class="box-body">
        @if(count($steps))<ul>@foreach($steps as $step)<li>{{ $step }}</li>@endforeach</ul>@endif
        @if($installed)
            <p><span class="label label-success"><i class="fa fa-check" aria-hidden="true"></i> {{ $L::t('setup.installed') }}</span>
                <span class="text-muted">{{ $state['installed_at'] ?? '' }} / {{ $L::t('setup.version', ['version' => $state['schema_version'] ?? '?']) }}</span></p>
            @if($needsUpgrade)<p class="text-warning">{{ $L::t('setup.needs_upgrade') }}</p>@endif
        @endif
        <p>{{ $L::t('setup.lead') }}</p>
        <ol>
            <li>{{ $L::t('setup.what_tables') }}</li>
            <li>{{ $L::t('setup.what_roles') }}</li>
            <li>{{ $L::t('setup.what_features') }}</li>
        </ol>
        <form method="post" action="{{ $U::url('setup') }}">
            @csrf
            <button class="btn btn-primary" type="submit"><i class="fa fa-{{ $installed ? 'refresh' : 'rocket' }}" aria-hidden="true"></i> {{ $L::t($installed ? 'setup.update' : 'setup.run') }}</button>
        </form>
        <h4 style="margin-top:20px;font-size:15px">{{ $L::t('setup.next_title') }}</h4>
        <ol>
            <li>{{ $L::t('setup.next_channel') }}</li>
            <li>{{ $L::t('setup.next_secrets') }}</li>
            <li>{{ $L::t('setup.next_webhook') }}</li>
            <li>{{ $L::t('setup.next_features') }}</li>
        </ol>
    </div>
</div>
</div>
