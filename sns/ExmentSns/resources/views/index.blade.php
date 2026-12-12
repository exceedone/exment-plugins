@include(\App\Plugins\ExmentSns\Sns::view('_nav'))
@php($L = \App\Plugins\ExmentSns\Lang::class)
@php($U = \App\Plugins\ExmentSns\Sns::class)
{{-- The top screen: the accounts ($rows: Accounts::listing() with secrets and webhook), the SNS ($providers: Providers::listing()) --}}
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $L::t('nav.home') }}</h3>
        @if($isAdmin)<a class="btn btn-sm btn-primary pull-right" href="{{ $createUrl }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $L::t('account.add') }}</a>@endif
    </div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('account.lead') }}</p>
        <table class="table table-striped sns-accounts">
            <thead><tr>
                <th>{{ $L::t('names.column.sns_account.provider') }}</th>
                <th>{{ $L::t('names.column.sns_account.name') }}</th>
                <th>{{ $L::t('names.column.sns_account.status') }}</th>
                <th class="text-right">{{ $L::t('account.list_friends') }}</th>
                <th class="text-right">{{ $L::t('account.list_sent_month') }}</th>
                <th>{{ $L::t('account.list_last_received') }}</th>
            </tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php($c = $row['account'])
                <tr>
                    <td><i class="fa {{ $row['provider']['icon'] }}" aria-hidden="true"></i> {{ $row['provider']['label'] }}@if(!$row['provider']['available']) <span class="label label-default">{{ $L::t('provider.coming_soon') }}</span>@endif</td>
                    <td><a href="{{ $U::url('account/' . $c['id']) }}">{{ $c['name'] }}</a> @if($c['basic_id'] !== '')<span class="text-muted">{{ $c['basic_id'] }}</span>@endif</td>
                    <td>{{ $L::t('names.option.sns_account.status.' . $c['status']) }}
                        @if($row['provider']['available'] && !$row['secrets']['secret_set'] && !$row['secrets']['token_set'])
                            <span class="label label-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('account.no_secrets') }}</span>
                        @endif
                    </td>
                    <td class="text-right">{{ number_format($row['friends']) }}</td>
                    <td class="text-right">{{ number_format($row['sent_month']) }}</td>
                    <td>{{ $row['last_received'] ? date('Y-m-d H:i', $row['last_received']) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted">{{ $L::t('dashboard.no_account') }}</td></tr>
            @endforelse
            </tbody>
            @if(count($rows) > 1)
                <tfoot><tr>
                    <th colspan="3">{{ $L::t('dashboard.all_accounts', ['count' => $totals['accounts']]) }}</th>
                    <th class="text-right">{{ number_format($totals['friends']) }}</th>
                    <th class="text-right">{{ number_format($totals['sent_month']) }}</th>
                    <th>{{ $totals['last_received'] ? date('Y-m-d H:i', $totals['last_received']) : '-' }}</th>
                </tr></tfoot>
            @endif
        </table>
    </div>
</div>
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('provider.title') }}</h3></div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('provider.lead') }}</p>
        <ul class="list-inline sns-providers">
            @foreach($providers as $p)
                <li style="margin:0 12px 6px 0">
                    @if($p['available'] && $isAdmin)
                        <a class="btn btn-sm btn-default" href="{{ $createUrl }}"><i class="fa {{ $p['icon'] }}" aria-hidden="true"></i> {{ $L::t('provider.add', ['provider' => $p['label']]) }}</a>
                    @elseif($p['available'])
                        <span class="btn btn-sm btn-default disabled"><i class="fa {{ $p['icon'] }}" aria-hidden="true"></i> {{ $p['label'] }}</span>
                    @else
                        <span class="btn btn-sm btn-default disabled" aria-disabled="true"><i class="fa {{ $p['icon'] }}" aria-hidden="true"></i> {{ $p['label'] }} <span class="label label-default">{{ $p['note'] }}</span></span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
</div>
