@php($L = \App\Plugins\ExmentMisoca\Lang::class)
<div class="box box-default card" id="misoca-index">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-download" aria-hidden="true"></i> {{ $L::t('title') }}</h3>
        @if($ready)
        <div class="box-tools pull-right float-end">
            <a class="btn btn-sm btn-default btn-secondary" href="{{ $syncUrl }}"><i class="fa fa-exchange" aria-hidden="true"></i> {{ $L::t('open_sync') }}</a>
        </div>
        @endif
    </div>
    <div class="box-body card-body">
        @if(!empty($ok))<div class="alert alert-success" role="status">{{ $ok }}</div>@endif
        @if(!empty($error))<div class="alert alert-danger" role="alert">{{ $error }}</div>@endif

        <p>{{ $L::t('help') }}</p>
        @if(!$hasSync || !$ready)
            <p class="text-warning">{{ $L::t('no_sync') }}</p>
        @elseif(!$packReady)
            <p class="text-warning">{{ $L::t('no_pack') }}</p>
        @endif

        <h4>{{ $L::t('steps') }}</h4>
        <ol class="list-unstyled" id="misoca-steps">
            <li>{{ $L::t('step_app') }} <code id="misoca-callback">{{ $callbackUrl }}</code></li>
            <li>{{ $L::t('step_connection') }}</li>
            <li>{{ $coreOAuth ? $L::t('step_connect_sync') : $L::t('step_connect') }}</li>
            <li>{{ $L::t('step_mappings') }}</li>
            <li>{{ $L::t('step_dry') }}</li>
        </ol>

        <h4 style="margin-top:16px">{{ $L::t('connections') }}</h4>
        @if(count($connections) === 0)
            <p class="text-muted">{{ $L::t('no_connections') }}</p>
        @endif
        @foreach($connections as $c)
            <div class="panel panel-default card mb-3" data-misoca-connection="{{ $c['model']->id }}">
                <div class="panel-heading card-header"><strong>{{ $c['model']->name }}</strong>
                    <span class="text-muted" style="margin-left:8px">{{ $c['connected'] ? $L::t('connected', ['at' => $c['connectedAt']]) : $L::t('not_connected') }}</span>
                </div>
                <div class="panel-body card-body">
                    @if(!$c['hasSecrets'])
                        <p class="text-warning">{{ $L::t('need_secrets') }}</p>
                    @else
                        <a class="btn btn-sm {{ $c['connected'] ? 'btn-default btn-secondary' : 'btn-primary' }}" href="{{ $plugin->url('oauth', 'start', (string) $c['model']->id) }}">
                            <i class="fa fa-plug" aria-hidden="true"></i> {{ $c['connected'] ? $L::t('reconnect_button') : $L::t('connect') }}</a>
                    @endif
                    @if($c['connected'] && $packReady)
                        <form method="post" action="{{ $plugin->url('mappings', (string) $c['model']->id) }}" style="display:inline">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <button type="submit" class="btn btn-sm btn-default btn-secondary" {{ $c['mappings'] >= count(\App\Plugins\ExmentMisoca\Mapper::ORDER) ? 'disabled' : '' }}>
                                <i class="fa fa-random" aria-hidden="true"></i> {{ $L::t('make_mappings') }}</button>
                        </form>
                    @endif

                    <h5 style="margin-top:14px">{{ $L::t('pending') }}</h5>
                    @if(count($c['pending']) === 0)
                        <p class="text-muted">{{ $L::t('pending_none') }}</p>
                    @else
                        <p class="small">{{ $L::t('pending_help') }}</p>
                        <form method="post" action="{{ $plugin->url('pending', (string) $c['model']->id) }}">
                            <input type="hidden" name="_token" value="{{ csrf_token() }}">
                            <table class="table table-condensed table-sm">
                                <thead><tr><th>{{ $L::t('pending_misoca') }}</th><th>{{ $L::t('pending_choose') }}</th></tr></thead>
                                <tbody>
                                @foreach($c['pending'] as $contactId => $p)
                                    <tr data-misoca-contact="{{ $contactId }}">
                                        <td>{{ $p['name'] }}</td>
                                        <td>
                                            <select class="form-control form-select input-sm" name="decision[{{ $contactId }}]">
                                                <option value="later">{{ $L::t('pending_later') }}</option>
                                                @foreach((array) $p['candidates'] as $candidate)
                                                    <option value="{{ $candidate['id'] }}">#{{ $candidate['id'] }} {{ $candidate['name'] }}</option>
                                                @endforeach
                                                <option value="new">{{ $L::t('pending_new') }}</option>
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                            <button type="submit" class="btn btn-sm btn-primary">{{ $L::t('pending_save') }}</button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
