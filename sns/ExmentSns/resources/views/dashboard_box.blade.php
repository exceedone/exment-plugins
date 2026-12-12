@php($L = \App\Plugins\ExmentSns\Lang::class)
<div class="sns-app">
<style>
    .sns-app .sns-chart { margin: 0 0 12px; }
    .sns-app .sns-chart figcaption { font-size: 12px; color: #191919; margin-bottom: 2px; }
    .sns-app .sns-stat { font-size: 20px; font-weight: 600; color: #191919; }
    .sns-app .sns-stat-label { font-size: 12px; color: #666; }
</style>
@if(isset($total))
    <h4 style="font-size:14px;margin-top:0">{{ $L::t('dashboard.all_accounts', ['count' => count($accounts)]) }}</h4>
    @include(\App\Plugins\ExmentSns\Sns::view('_stats'), ['stats' => $total, 'isTotal' => true])
@endif
@forelse($accounts as $row)
    <h4 style="font-size:14px;margin-top:0"><i class="fa {{ $row['provider']->icon() }}" aria-hidden="true"></i> {{ $row['account']['name'] }}</h4>
    @include(\App\Plugins\ExmentSns\Sns::view('_stats'), ['account' => $row['account'], 'stats' => $row['stats']])
@empty
    <p class="text-muted">{{ $L::t('dashboard.no_account') }}</p>
@endforelse
<p><a href="{{ $url }}">{{ $L::t('dashboard.open') }}</a></p>
</div>
