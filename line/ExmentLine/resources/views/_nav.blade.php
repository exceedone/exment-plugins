@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
<style>
    .line-app .line-chart { margin: 0 0 12px; }
    .line-app .line-chart figcaption { font-size: 12px; color: #191919; margin-bottom: 2px; }
    .line-app .line-chart-bar:hover path { fill: #1b64be; }
    .line-app .line-stat { font-size: 22px; font-weight: 600; color: #191919; }
    .line-app .line-stat-label { font-size: 12px; color: #666; }
    .line-app code.line-url { word-break: break-all; }
</style>
<div class="line-app">
<div class="box box-default" style="margin-bottom:12px">
    <div class="box-body" style="padding:8px 12px">
        <strong style="margin-right:12px"><i class="fa fa-comments" aria-hidden="true"></i> {{ $L::t('menu_title') }}</strong>
        @foreach(['home' => '', 'channels' => 'channels', 'friends' => 'friends', 'broadcasts' => 'broadcasts', 'logs' => 'logs'] as $key => $path)
            <a class="btn btn-sm {{ ($tab ?? '') === $key ? 'btn-primary' : 'btn-default' }}" href="{{ $U::url($path) }}">{{ $L::t('nav.' . $key) }}</a>
        @endforeach
        <span class="dropdown" style="display:inline-block">
            <button class="btn btn-sm btn-default dropdown-toggle" type="button" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">{{ $L::t('nav.tables') }} <span class="caret"></span></button>
            <ul class="dropdown-menu">
                @foreach([$U::T_TAG, $U::T_TEMPLATE, $U::T_SCENARIO, $U::T_BROADCAST, $U::T_FRIEND, $U::T_CHANNEL, $U::T_CONSENT] as $t)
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
