@php($L = \App\Plugins\ExmentLine\Lang::class)
<div class="line-app">
<style>
    .line-app .line-chart { margin: 0 0 12px; }
    .line-app .line-chart figcaption { font-size: 12px; color: #191919; margin-bottom: 2px; }
    .line-app .line-stat { font-size: 20px; font-weight: 600; color: #191919; }
    .line-app .line-stat-label { font-size: 12px; color: #666; }
</style>
@forelse($channels as $row)
    <h4 style="font-size:14px;margin-top:0">{{ $row['channel']['name'] }}</h4>
    @include(\App\Plugins\ExmentLine\Line::view('_stats'), ['channel' => $row['channel'], 'stats' => $row['stats']])
@empty
    <p class="text-muted">{{ $L::t('dashboard.no_channel') }}</p>
@endforelse
<p><a href="{{ $url }}">{{ $L::t('dashboard.open') }}</a></p>
</div>
