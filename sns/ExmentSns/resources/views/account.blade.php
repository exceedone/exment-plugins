@include(\App\Plugins\ExmentSns\Sns::view('_nav'))
@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($U = \App\Plugins\ExmentSns\Sns::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa {{ $provider->icon() }}" aria-hidden="true"></i> {{ $account['name'] }} @if($account['basic_id'] !== '')<small>{{ $account['basic_id'] }}</small>@endif</h3>
        <span class="pull-right">
            <a class="btn btn-sm btn-default" href="{{ $U::url('dashboard') }}?account={{ intval($account['id']) }}"><i class="fa fa-bar-chart" aria-hidden="true"></i> {{ $L::t('nav.dashboard') }}</a>
            @if($isAdmin)<a class="btn btn-sm btn-default" href="{{ $editUrl }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $L::t('account.edit') }}</a>@endif
        </span>
    </div>
    <div class="box-body">
        @if(!$provider->available())
            <div class="alert alert-warning" role="status">{{ $L::t('provider.unavailable_account', ['provider' => $provider->label()]) }}</div>
        @endif
        <dl class="dl-horizontal">
            <dt>{{ $L::t('names.column.sns_account.provider') }}</dt><dd>{{ $provider->label() }}@if(!$provider->available()) <span class="label label-default">{{ $L::t('provider.coming_soon') }}</span>@endif</dd>
            <dt>{{ $L::t('names.column.sns_account.status') }}</dt><dd>{{ $L::t('names.option.sns_account.status.' . $account['status']) }}</dd>
            <dt>{{ $L::t('names.column.sns_account.timezone') }}</dt><dd>{{ $account['timezone'] }}</dd>
            <dt>{{ $L::t('account.quiet') }}</dt><dd>{{ $account['quiet_from'] !== '' && $account['quiet_to'] !== '' ? substr($account['quiet_from'], 0, 5) . ' - ' . substr($account['quiet_to'], 0, 5) : '-' }}</dd>
            <dt>{{ $L::t('account.secrets') }}</dt><dd>@include($U::view('_secret_state'), ['s' => $secrets])</dd>
            <dt>{{ $L::t('account.webhook_url') }}</dt>
            <dd>@if($webhook)<code class="sns-url">{{ $webhook }}</code>@else<span class="text-muted">{{ $L::t('account.no_key') }}</span>@endif
                <div class="help-block">{{ $L::t('account.webhook_help') }}</div></dd>
            <dt>{{ $L::t('names.column.sns_account.verified_at') }}</dt><dd>{{ $account['verified_at'] ? date('Y-m-d H:i', $account['verified_at']) : $L::t('account.not_verified') }}</dd>
            <dt>{{ $L::t('account.webhook_ok_at') }}</dt><dd>{{ !empty($secrets['webhook_ok_at']) ? date('Y-m-d H:i:s', $secrets['webhook_ok_at']) : $L::t('account.webhook_none') }}</dd>
            <dt>{{ $L::t('account.webhook_refused') }}</dt>
            <dd>@if(!empty($secrets['webhook_error']) && !empty($secrets['webhook_error_at']))<span class="{{ $secrets['webhook_error_at'] >= intval($secrets['webhook_ok_at'] ?? 0) ? 'text-danger' : 'text-muted' }}">{{ date('Y-m-d H:i:s', $secrets['webhook_error_at']) }} {{ $L::t('webhook_reason.' . $secrets['webhook_error']) }} <code>{{ $secrets['webhook_error'] }}</code></span>@else{{ $L::t('account.webhook_none') }}@endif</dd>
        </dl>
    </div>
</div>

@if($isAdmin && $provider->available())
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-key" aria-hidden="true"></i> {{ $L::t('account.secrets_title') }}</h3></div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('account.secrets_lead') }}</p>
        @if($provider->secretsView() !== null)
            @include($U::view($provider->secretsView()))
        @endif
        <hr>
        <form method="post" action="{{ $U::url('account/' . $account['id'] . '/test') }}" style="display:inline-block">
            @csrf
            <button class="btn btn-default" type="submit"><i class="fa fa-plug" aria-hidden="true"></i> {{ $L::t('account.test') }}</button>
        </form>
        <form method="post" action="{{ $U::url('account/' . $account['id'] . '/key') }}" style="display:inline-block" data-sns-confirm="{{ $L::t('account.key_confirm') }}">
            @csrf
            <button class="btn btn-default" type="submit"><i class="fa fa-refresh" aria-hidden="true"></i> {{ $L::t('account.new_key') }}</button>
        </form>
        @if(is_array($test) && $test['ok'] && is_array($test['quota']))
            <p style="margin-top:10px">{{ $test['quota']['unlimited'] ? $L::t('dashboard.quota_none') : $L::t('dashboard.quota_left', ['used' => $test['quota']['used'], 'limit' => $test['quota']['limit']]) }}</p>
        @endif
    </div>
</div>
@endif
</div>
