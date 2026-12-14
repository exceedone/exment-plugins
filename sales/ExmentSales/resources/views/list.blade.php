@php($Sales = \App\Plugins\ExmentSales\Sales::class)
<style>
#sales-list .sales-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:flex-end;margin-bottom:10px}
#sales-list .sales-filters label{display:block;font-weight:normal;color:#555;margin:0}
#sales-list .sales-states a{margin-right:4px}
#sales-list td.sales-num,#sales-list th.sales-num{text-align:right;white-space:nowrap}
#sales-list tfoot td{font-weight:bold;border-top:2px solid #ccc}
#sales-list .sales-bulk{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}
#sales-list .table-responsive{overflow-x:auto}
</style>
<div class="box box-default card" id="sales-list" data-sales-kind="{{ $kind }}">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-table" aria-hidden="true"></i> {{ $title }}</h3>
        <div class="box-tools pull-right float-end">
            <a class="btn btn-sm btn-default btn-secondary" href="{{ $Sales::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $Sales::trans('index.title') }}</a>
            @if($mayCreate)<a class="btn btn-sm btn-primary" href="{{ $Sales::url('new', $kind) }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Sales::trans('index.new') }}</a>@endif
        </div>
    </div>
    <div class="box-body card-body">
        <div class="sales-states" role="tablist">
            <a href="{{ $Sales::url('list', $kind) . '?' . http_build_query(array_filter(['from' => $filters['from'], 'to' => $filters['to'], 'customer' => $filters['customer']])) }}" class="btn btn-xs {{ $filters['state'] === null ? 'btn-primary' : 'btn-default' }}">{{ $Sales::trans('list.all') }}</a>
            @foreach(\App\Plugins\ExmentSales\Listing::STATES as $state)
                <a href="{{ $Sales::url('list', $kind) . '?' . http_build_query(array_filter(['state' => $state, 'from' => $filters['from'], 'to' => $filters['to'], 'customer' => $filters['customer']])) }}" class="btn btn-xs {{ $filters['state'] === $state ? 'btn-primary' : 'btn-default' }}" data-sales-state="{{ $state }}">{{ $Sales::trans('list.states.' . $state) }}</a>
            @endforeach
        </div>
        <form method="get" action="{{ $Sales::url('list', $kind) }}" class="sales-filters">
            @if($filters['state'])<input type="hidden" name="state" value="{{ $filters['state'] }}">@endif
            <div><label>{{ $Sales::trans('list.from') }}</label><input type="date" class="form-control input-sm" name="from" value="{{ $filters['from'] }}"></div>
            <div><label>{{ $Sales::trans('list.to') }}</label><input type="date" class="form-control input-sm" name="to" value="{{ $filters['to'] }}"></div>
            <div><label>{{ $Sales::trans('list.customer') }}</label>
                <select class="form-control input-sm" name="customer"><option value="">{{ $Sales::trans('list.all') }}</option>
                    @foreach($customers as $customer)<option value="{{ $customer['id'] }}" @if((string) $filters['customer'] === (string) $customer['id']) selected @endif>{{ $customer['name'] }}</option>@endforeach
                </select></div>
            <div><button type="submit" class="btn btn-sm btn-default btn-secondary">{{ $Sales::trans('list.narrow') }}</button></div>
        </form>

        <form method="post" action="{{ $Sales::url('bulk', $kind) }}" id="sales-list-form">
            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <div class="table-responsive">
            <table class="table table-condensed table-hover">
                <thead><tr>
                    <th style="width:28px"><input type="checkbox" id="sales-check-all" aria-label="{{ $Sales::trans('list.check_all') }}"></th>
                    <th>{{ $Sales::trans('editor.number') }}</th><th>{{ $Sales::trans('list.date') }}</th><th>{{ $Sales::trans('list.customer') }}</th>
                    <th>{{ $Sales::trans('list.subject') }}</th><th class="sales-num">{{ $Sales::trans('list.amount') }}</th><th>{{ $Sales::trans('list.state') }}</th>
                </tr></thead>
                <tbody>
                @forelse($result['rows'] as $row)
                    <tr data-sales-row="{{ $row['id'] }}" data-sales-row-state="{{ $row['state'] }}">
                        <td><input type="checkbox" name="ids[]" value="{{ $row['id'] }}"></td>
                        <td><a href="{{ $row['url'] }}">{{ $row['number'] !== '' ? $row['number'] : $Sales::trans('index.number_none') }}</a></td>
                        <td>{{ $row['date'] }}</td>
                        <td>{{ $row['customer'] }}</td>
                        <td>{{ $row['subject'] }}</td>
                        <td class="sales-num">{{ $row['amount'] !== null ? '¥' . number_format((float) $row['amount']) : '' }}</td>
                        <td><span class="label label-{{ ['draft' => 'default', 'issued' => 'info', 'sent' => 'primary', 'opened' => 'warning', 'paid' => 'success'][$row['state']] }}">{{ $Sales::trans('list.states.' . $row['state']) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-muted">{{ $Sales::trans('index.none') }}</td></tr>
                @endforelse
                </tbody>
                <tfoot><tr id="sales-list-total">
                    <td></td><td colspan="4">{{ $Sales::trans('list.total', ['count' => $result['count']]) }}</td>
                    <td class="sales-num">¥{{ number_format($result['amount']) }}</td><td></td>
                </tr></tfoot>
            </table>
            </div>
            @if(count($result['rows']) >= \App\Plugins\ExmentSales\Listing::MAX_ROWS)<p class="text-muted">{{ $Sales::trans('list.max', ['max' => \App\Plugins\ExmentSales\Listing::MAX_ROWS]) }}</p>@endif
            <div class="sales-bulk">
                @if($canPdf)<button type="submit" name="action" value="pdf" class="btn btn-sm btn-default btn-secondary" id="sales-bulk-pdf"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> {{ $Sales::trans('list.bulk_pdf') }}</button>@endif
                @if($canSend)<button type="submit" name="action" value="send" class="btn btn-sm btn-default btn-secondary" id="sales-bulk-send" data-exment-confirm="{{ $Sales::trans('list.bulk_send_confirm') }}"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $Sales::trans('list.bulk_send') }}</button>@endif
                @if($canMerge)<button type="submit" formaction="{{ $Sales::url('merge') }}" class="btn btn-sm btn-primary" id="sales-merge"><i class="fa fa-compress" aria-hidden="true"></i> {{ $Sales::trans('merge.button') }}</button>@endif
            </div>
        </form>
    </div>
</div>
<script>
(function () {
    var all = document.getElementById('sales-check-all');
    if (!all) { return; }
    all.addEventListener('change', function () {
        document.querySelectorAll('#sales-list-form input[name="ids[]"]').forEach(function (box) { box.checked = all.checked; });
    });
})();
</script>
