{{-- Set or not set: never a value. $s = Accounts::status() --}}
@php($L = \App\Plugins\ExmentSns\Lang::class)
@if($s['token_mode'] === 'long')
    @if($s['token_set'])<span class="label label-success">{{ $L::t('account.token_long_set') }}</span>@else<span class="label label-danger">{{ $L::t('account.token_long_missing') }}</span>@endif
@elseif($s['secret_set'] && !empty($s['client_id']))
    <span class="label label-success">{{ $L::t('account.secret_set') }}</span>
@else
    <span class="label label-default">{{ $L::t('account.secret_not_set') }}</span>
@endif
