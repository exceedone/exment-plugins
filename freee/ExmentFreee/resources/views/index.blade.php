@php($L = \App\Plugins\ExmentFreee\Lang::class)
<div class="box box-default card" id="freee-index">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-exchange" aria-hidden="true"></i> {{ $L::t('title') }}</h3>
        @if($hasSync)
        <div class="box-tools pull-right float-end">
            <a class="btn btn-sm btn-default btn-secondary" href="{{ admin_url('sync') }}">{{ $L::t('open_sync') }}</a>
        </div>
        @endif
    </div>
    <div class="box-body card-body">
        @if(!empty($ok))<div class="alert alert-success" role="status">{{ $ok }}</div>@endif
        <p>{{ $L::t('help') }}</p>
        @if(!$hasSync)
            <p class="text-warning">{{ $L::t('no_sync') }}</p>
        @elseif(!$packReady)
            <p class="text-warning">{{ $L::t('no_pack') }}</p>
        @endif

        <h4>{{ $L::t('steps') }}</h4>
        <ol id="freee-steps">
            <li>{{ $L::t('step_app') }} <code id="freee-callback">{{ $callbackUrl }}</code></li>
            <li>{{ $L::t('step_connection') }}</li>
            <li>{{ $L::t('step_connect') }}</li>
            <li>{{ $L::t('step_mappings') }}</li>
            <li>{{ $L::t('step_use') }}</li>
        </ol>

        <h4 style="margin-top:16px">{{ $L::t('connections') }}</h4>
        @if(count($connections) === 0)
            <p class="text-muted">{{ $L::t('no_connections') }}</p>
        @endif
        @foreach($connections as $c)
            <div class="panel panel-default card mb-3" data-freee-connection="{{ $c->id }}">
                <div class="panel-heading card-header"><strong>{{ $c->name }}</strong>
                    <span class="text-muted" style="margin-left:8px">{{ $c->hasSecret('access_token') ? $L::t('connected', ['company' => strval($c->setting('company_id'))]) : $L::t('not_connected') }}</span>
                </div>
                <div class="panel-body card-body">
                    <a class="btn btn-sm btn-default btn-secondary" href="{{ admin_urls('sync', 'connections', $c->id, 'edit') }}">{{ $L::t('open_connection') }}</a>
                    @if($c->hasSecret('access_token') && $packReady)
                        <form method="post" action="{{ $plugin->url('mappings', (string) $c->id) }}" style="display:inline">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <button type="submit" class="btn btn-sm btn-primary">{{ $L::t('make_mappings') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
