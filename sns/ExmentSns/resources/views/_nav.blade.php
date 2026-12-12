@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($U = \App\Plugins\ExmentSns\Sns::class)
<style>
    .sns-app .sns-chart { margin: 0 0 12px; }
    .sns-app .sns-chart figcaption { font-size: 12px; color: #191919; margin-bottom: 2px; }
    .sns-app .sns-chart-bar:hover path { fill: #1b64be; }
    .sns-app .sns-stat { font-size: 22px; font-weight: 600; color: #191919; }
    .sns-app .sns-stat-label { font-size: 12px; color: #666; }
    .sns-app code.sns-url { word-break: break-all; }
</style>
<div class="sns-app">
<div class="box box-default" style="margin-bottom:12px">
    <div class="box-body" style="padding:8px 12px">
        <strong style="margin-right:12px"><i class="fa fa-comment" aria-hidden="true"></i> {{ $L::t('menu_title') }}</strong>
        @foreach(['home' => '', 'dashboard' => 'dashboard', 'friends' => 'friends', 'broadcasts' => 'broadcasts', 'logs' => 'logs'] as $key => $path)
            <a class="btn btn-sm {{ ($tab ?? '') === $key ? 'btn-primary' : 'btn-default' }}" href="{{ $U::url($path) }}">{{ $L::t('nav.' . $key) }}</a>
        @endforeach
        <span class="dropdown" style="display:inline-block">
            <button class="btn btn-sm btn-default dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">{{ $L::t('nav.tables') }} <span class="caret"></span></button>
            <ul class="dropdown-menu">
                @foreach([$U::T_TAG, $U::T_TEMPLATE, $U::T_SCENARIO, $U::T_BROADCAST, $U::T_FRIEND, $U::T_ACCOUNT, $U::T_CONSENT] as $t)
                    <li><a href="{{ $U::dataUrl($t) }}">{{ $L::t('names.table.' . $t) }}</a></li>
                @endforeach
            </ul>
        </span>
        @if(!empty($isAdmin))
            <a class="btn btn-sm {{ ($tab ?? '') === 'setup' ? 'btn-primary' : 'btn-default' }}" href="{{ $U::url('setup') }}">{{ $L::t('nav.setup') }}</a>
        @endif
    </div>
</div>
@if(empty($sendOn) || empty($webhookOn))
    <div class="alert alert-info" role="status">
        <i class="fa fa-info-circle" aria-hidden="true"></i>
        @if(empty($sendOn)) {{ $L::t('notice.send_off') }} @endif
        @if(empty($webhookOn)) {{ $L::t('notice.webhook_off') }} @endif
        @if(!empty($featureUrl) && !empty($isAdmin)) <a href="{{ $featureUrl }}">{{ $L::t('notice.feature_link') }}</a> @endif
    </div>
@endif
@if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
@if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
