@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
@php($C = \App\Plugins\ExmentLine\Channels::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $channel['name'] }} @if($channel['basic_id'] !== '')<small>{{ $channel['basic_id'] }}</small>@endif</h3>
        @if($isAdmin)<a class="btn btn-sm btn-default pull-right" href="{{ $editUrl }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $L::t('channel.edit') }}</a>@endif
    </div>
    <div class="box-body">
        <dl class="dl-horizontal">
            <dt>{{ $L::t('names.column.line_channel.status') }}</dt><dd>{{ $L::t('names.option.line_channel.status.' . $channel['status']) }}</dd>
            <dt>{{ $L::t('names.column.line_channel.timezone') }}</dt><dd>{{ $channel['timezone'] }}</dd>
            <dt>{{ $L::t('channel.quiet') }}</dt><dd>{{ $channel['quiet_from'] !== '' && $channel['quiet_to'] !== '' ? substr($channel['quiet_from'], 0, 5) . ' - ' . substr($channel['quiet_to'], 0, 5) : '-' }}</dd>
            <dt>{{ $L::t('channel.secrets') }}</dt><dd>@include($U::view('_secret_state'), ['s' => $secrets])</dd>
            <dt>{{ $L::t('channel.webhook_url') }}</dt>
            <dd>@if($webhook)<code class="line-url">{{ $webhook }}</code>@else<span class="text-muted">{{ $L::t('channel.no_key') }}</span>@endif
                <div class="help-block">{{ $L::t('channel.webhook_help') }}</div></dd>
            <dt>{{ $L::t('names.column.line_channel.verified_at') }}</dt><dd>{{ $channel['verified_at'] ? date('Y-m-d H:i', $channel['verified_at']) : $L::t('channel.not_verified') }}</dd>
            <dt>{{ $L::t('channel.webhook_ok_at') }}</dt><dd>{{ !empty($secrets['webhook_ok_at']) ? date('Y-m-d H:i:s', $secrets['webhook_ok_at']) : $L::t('channel.webhook_none') }}</dd>
            <dt>{{ $L::t('channel.webhook_refused') }}</dt>
            <dd>@if(!empty($secrets['webhook_error']) && !empty($secrets['webhook_error_at']))<span class="{{ $secrets['webhook_error_at'] >= intval($secrets['webhook_ok_at'] ?? 0) ? 'text-danger' : 'text-muted' }}">{{ date('Y-m-d H:i:s', $secrets['webhook_error_at']) }} {{ $L::t('webhook_reason.' . $secrets['webhook_error']) }} <code>{{ $secrets['webhook_error'] }}</code></span>@else{{ $L::t('channel.webhook_none') }}@endif</dd>
        </dl>
    </div>
</div>

@if($isAdmin)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-key" aria-hidden="true"></i> {{ $L::t('channel.secrets_title') }}</h3></div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('channel.secrets_lead') }}</p>
        <form method="post" action="{{ $U::url('channel/' . $channel['id'] . '/secrets') }}" autocomplete="off">
            @csrf
            <div class="form-group">
                <label>{{ $L::t('channel.token_mode') }}</label>
                <div class="radio"><label><input type="radio" name="{{ $C::F_MODE }}" value="stateless" @if($secrets['token_mode'] !== 'long') checked @endif> {{ $L::t('channel.mode_stateless') }}</label></div>
                <div class="radio"><label><input type="radio" name="{{ $C::F_MODE }}" value="long" @if($secrets['token_mode'] === 'long') checked @endif> {{ $L::t('channel.mode_long') }}</label></div>
                <p class="text-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('channel.long_warning') }}</p>
            </div>
            <div class="form-group">
                <label for="line-channel-id">{{ $L::t('channel.channel_id') }}</label>
                <input class="form-control" id="line-channel-id" name="{{ $C::F_CHANNEL_ID }}" inputmode="numeric" placeholder="{{ $secrets['line_channel_id'] ?? '' }}" style="max-width:320px">
                <p class="help-block">{{ $L::t('channel.channel_id_help') }}</p>
            </div>
            <div class="form-group">
                <label for="line-channel-secret">{{ $L::t('channel.channel_secret') }} @include($U::view('_secret_state'), ['s' => ['token_mode' => 'stateless', 'secret_set' => $secrets['secret_set'], 'line_channel_id' => $secrets['line_channel_id'] ?? 'x', 'token_set' => false]])</label>
                <input class="form-control" id="line-channel-secret" type="password" name="{{ $C::F_SECRET }}" autocomplete="new-password" style="max-width:420px">
                <p class="help-block">{{ $L::t('channel.keep_empty') }}</p>
            </div>
            <div class="form-group">
                <label for="line-access-token">{{ $L::t('channel.long_token') }} @if($secrets['token_set'])<span class="label label-success">{{ $L::t('channel.set') }}</span>@else<span class="label label-default">{{ $L::t('channel.not_set') }}</span>@endif</label>
                <input class="form-control" id="line-access-token" type="password" name="{{ $C::F_TOKEN }}" autocomplete="new-password">
                <p class="help-block">{{ $L::t('channel.keep_empty') }}</p>
                @if($secrets['token_set'])<div class="checkbox"><label><input type="checkbox" name="{{ $C::F_CLEAR_TOKEN }}" value="1"> {{ $L::t('channel.clear_token') }}</label></div>@endif
            </div>
            <button class="btn btn-primary" type="submit"><i class="fa fa-save" aria-hidden="true"></i> {{ $L::t('channel.save') }}</button>
        </form>
        <hr>
        <form method="post" action="{{ $U::url('channel/' . $channel['id'] . '/test') }}" style="display:inline-block">
            @csrf
            <button class="btn btn-default" type="submit"><i class="fa fa-plug" aria-hidden="true"></i> {{ $L::t('channel.test') }}</button>
        </form>
        <form method="post" action="{{ $U::url('channel/' . $channel['id'] . '/key') }}" style="display:inline-block" data-line-confirm="{{ $L::t('channel.key_confirm') }}">
            @csrf
            <button class="btn btn-default" type="submit"><i class="fa fa-refresh" aria-hidden="true"></i> {{ $L::t('channel.new_key') }}</button>
        </form>
        @if(is_array($test) && $test['ok'] && is_array($test['quota']))
            <p style="margin-top:10px">{{ $test['quota']['unlimited'] ? $L::t('dashboard.quota_none') : $L::t('dashboard.quota_left', ['used' => $test['quota']['used'], 'limit' => $test['quota']['limit']]) }}</p>
        @endif
    </div>
</div>
@endif
</div>
