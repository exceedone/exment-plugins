@include(\App\Plugins\ExmentSns\Sns::view('_nav'))
@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($U = \App\Plugins\ExmentSns\Sns::class)
@php($P = \App\Plugins\ExmentSns\Providers\Providers::class)
<form class="form-inline" method="get" action="{{ $U::url('dashboard') }}" style="margin-bottom:10px">
    <select class="form-control input-sm" name="account" aria-label="{{ $L::t('names.column.sns_friend.account') }}" onchange="this.form.submit()">
        <option value="">{{ $L::t('friend.all_accounts') }}</option>
        @foreach($names as $id => $name)<option value="{{ $id }}" @if($only === $id) selected @endif>{{ $name }}</option>@endforeach
    </select>
    <noscript><button class="btn btn-sm btn-default" type="submit">{{ $L::t('friend.filter') }}</button></noscript>
</form>
@if(isset($total) && count($accounts) > 1)
    <div class="box box-primary">
        <div class="box-header with-border"><h3 class="box-title">{{ $L::t('dashboard.all_accounts', ['count' => count($accounts)]) }}</h3></div>
        <div class="box-body">
            @include($U::view('_stats'), ['stats' => $total, 'isTotal' => true])
        </div>
    </div>
@endif
@forelse($accounts as $row)
    @php($c = $row['account'])
    <div class="box box-default">
        <div class="box-header with-border">
            <h3 class="box-title"><i class="fa {{ $P::get($c['provider'])->icon() }}" aria-hidden="true"></i> <a href="{{ $U::url('account/' . $c['id']) }}">{{ $c['name'] }}</a>
                @if($c['basic_id'] !== '')<small>{{ $c['basic_id'] }}</small>@endif
                @if($c['status'] !== 'active')<span class="label label-default">{{ $L::t('names.option.sns_account.status.stopped') }}</span>@endif
            </h3>
            @if(!$row['secrets']['secret_set'] && !$row['secrets']['token_set'])
                <span class="label label-warning" style="margin-left:8px"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('account.no_secrets') }}</span>
            @endif
            @if($row['stats']['waiting'] > 0)
                <span class="label label-info" style="margin-left:8px">{{ $L::t('dashboard.waiting', ['count' => $row['stats']['waiting']]) }}</span>
            @endif
        </div>
        <div class="box-body">
            @include($U::view('_stats'), ['account' => $c, 'stats' => $row['stats']])
            @if(count($row['stats']['postbacks']))
                <h4 style="font-size:14px">{{ $L::t('dashboard.buttons') }}</h4>
                <table class="table table-condensed" style="max-width:520px">
                    @foreach($row['stats']['postbacks'] as $p)
                        <tr><td>{{ $p['label'] }}</td><td class="text-muted">{{ $L::t('action.' . $p['action']) }}</td><td class="text-right">{{ number_format($p['count']) }}</td></tr>
                    @endforeach
                </table>
            @endif
        </div>
    </div>
@empty
    <div class="box box-default"><div class="box-body">
        <p>{{ $L::t('dashboard.no_account') }}</p>
        <a class="btn btn-primary" href="{{ $U::url() }}">{{ $L::t('nav.home') }}</a>
    </div></div>
@endforelse
</div>
