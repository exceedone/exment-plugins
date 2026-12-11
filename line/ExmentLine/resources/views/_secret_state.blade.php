{{-- Set or not set: never a value. $s = Channels::status() --}}
@php($L = \App\Plugins\ExmentLine\Lang::class)
@if($s['token_mode'] === 'long')
    @if($s['token_set'])<span class="label label-success">{{ $L::t('channel.token_long_set') }}</span>@else<span class="label label-danger">{{ $L::t('channel.token_long_missing') }}</span>@endif
@elseif($s['secret_set'] && !empty($s['line_channel_id']))
    <span class="label label-success">{{ $L::t('channel.secret_set') }}</span>
@else
    <span class="label label-default">{{ $L::t('channel.secret_not_set') }}</span>
@endif
