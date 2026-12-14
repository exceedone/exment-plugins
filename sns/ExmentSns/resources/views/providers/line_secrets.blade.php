{{-- The connection settings of a LINE account (LineProvider): the channel ID, the channel secret, a long-lived token. Never a value of a secret: $secrets = Accounts::status() --}}
@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($U = \App\Plugins\ExmentSns\Sns::class)
@php($C = \App\Plugins\ExmentSns\Providers\Line\LineProvider::class)
<form method="post" action="{{ $U::url('account/' . $account['id'] . '/secrets') }}" autocomplete="off">
    @csrf
    <div class="form-group">
        <label>{{ $L::t('account.token_mode') }}</label>
        <div class="radio"><label><input type="radio" name="{{ $C::F_MODE }}" value="stateless" @if($secrets['token_mode'] !== 'long') checked @endif> {{ $L::t('account.mode_stateless') }}</label></div>
        <div class="radio"><label><input type="radio" name="{{ $C::F_MODE }}" value="long" @if($secrets['token_mode'] === 'long') checked @endif> {{ $L::t('account.mode_long') }}</label></div>
        <p class="text-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('account.long_warning') }}</p>
    </div>
    <div class="form-group">
        <label for="sns-line-channel-id">{{ $L::t('account.channel_id') }}</label>
        <input class="form-control" id="sns-line-channel-id" name="{{ $C::F_CLIENT_ID }}" inputmode="numeric" placeholder="{{ $secrets['client_id'] ?? '' }}" style="max-width:320px">
        <p class="help-block">{{ $L::t('account.channel_id_help') }}</p>
    </div>
    <div class="form-group">
        <label for="sns-line-channel-secret">{{ $L::t('account.channel_secret') }} @include($U::view('_secret_state'), ['s' => ['token_mode' => 'stateless', 'secret_set' => $secrets['secret_set'], 'client_id' => $secrets['client_id'] ?? 'x', 'token_set' => false]])</label>
        <input class="form-control" id="sns-line-channel-secret" type="password" name="{{ $C::F_SECRET }}" autocomplete="new-password" style="max-width:420px">
        <p class="help-block">{{ $L::t('account.keep_empty') }}</p>
    </div>
    <div class="form-group">
        <label for="sns-line-access-token">{{ $L::t('account.long_token') }} @if($secrets['token_set'])<span class="label label-success">{{ $L::t('account.set') }}</span>@else<span class="label label-default">{{ $L::t('account.not_set') }}</span>@endif</label>
        <input class="form-control" id="sns-line-access-token" type="password" name="{{ $C::F_TOKEN }}" autocomplete="new-password">
        <p class="help-block">{{ $L::t('account.keep_empty') }}</p>
        @if($secrets['token_set'])<div class="checkbox"><label><input type="checkbox" name="{{ $C::F_CLEAR_TOKEN }}" value="1"> {{ $L::t('account.clear_token') }}</label></div>@endif
    </div>
    <button class="btn btn-primary" type="submit"><i class="fa fa-save" aria-hidden="true"></i> {{ $L::t('account.save') }}</button>
</form>
