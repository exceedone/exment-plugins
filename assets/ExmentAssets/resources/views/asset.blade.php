@php($A = \App\Plugins\ExmentAssets\Assets::class)
@php($openLending = collect($lendings)->first(function ($l) { return $l['state'] !== 'returned'; }))
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-archive" aria-hidden="true"></i> {{ $asset['asset_name'] !== '' ? $asset['asset_name'] : '#' . $asset['id'] }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ admin_url('data/asset_item/' . $asset['id']) }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $A::trans('asset.open_data') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url('lend') }}"><i class="fa fa-exchange" aria-hidden="true"></i> {{ $A::trans('lend.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $A::trans('home.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        @include($A::view('_flash'))
        <dl class="dl-horizontal">
            <dt>{{ $A::trans('asset.asset_no') }}</dt><dd>{{ $asset['asset_no'] !== '' ? $asset['asset_no'] : '—' }}</dd>
            <dt>{{ $A::trans('asset.status') }}</dt><dd>{{ $status_labels[$asset['status']] ?? ($asset['status'] !== '' ? $asset['status'] : '—') }}</dd>
            <dt>{{ $A::trans('asset.category') }}</dt><dd>{{ $category_labels[$asset['category']] ?? ($asset['category'] !== '' ? $asset['category'] : '—') }}</dd>
            <dt>{{ $A::trans('asset.location') }}</dt><dd>{{ $asset['location'] !== '' ? $asset['location'] : '—' }}</dd>
            <dt>{{ $A::trans('asset.user') }}</dt><dd>{{ $asset['user_name'] !== '' ? $asset['user_name'] : '—' }}</dd>
            <dt>{{ $A::trans('asset.purchase_date') }}</dt><dd>{{ $asset['purchase_date'] ?? '—' }}</dd>
            @if(is_array($maintenance))
            <dt>{{ $A::trans('maintenance.column') }}</dt><dd>{{ $maintenance['date'] !== '' ? $maintenance['date'] : '—' }}
                @if(in_array($maintenance['state'], ['late', 'soon'], true)) @include($A::view('_state'), ['state' => $maintenance['state']]) @endif</dd>
            @endif
        </dl>

        @if($can_change)
        <div style="margin-bottom:12px">
            @if(isset($openLending))
            {{ $A::trans('asset.lent_to', ['name' => $openLending['borrower_name'], 'date' => (string) $openLending['due_date']]) }}
            @include($A::view('_return_form'), ['lendingId' => $openLending['id'], 'back' => 'asset'])
            @elseif($asset['lendable'])
            @include($A::view('_lend_form'), ['assetId' => $asset['id'], 'back' => 'asset', 'users' => $users, 'defaultDue' => $default_due, 'today' => $today])
            @else
            <span class="text-muted">{{ $A::trans('asset.not_lendable') }}</span>
            @endif
        </div>
        @endif

        @if(count($stocktakes) > 0)
        <div class="well well-sm" style="margin-bottom:12px">
            @foreach($stocktakes as $s)
            <div style="margin:2px 0">
                <i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('asset.stocktake', ['name' => $s['name']]) }}
                @if($s['result'] !== null)
                <strong>{{ $result_labels[$s['result']] ?? $s['result'] }}</strong>
                @endif
                @foreach($result_labels as $value => $label)
                <form method="post" action="{{ $A::url('stocktake', (string) $s['id'], 'record') }}" style="display:inline;margin:0">
                    @csrf
                    <input type="hidden" name="asset" value="{{ $asset['id'] }}">
                    <input type="hidden" name="result" value="{{ $value }}">
                    <input type="hidden" name="back" value="asset">
                    <button type="submit" class="btn btn-xs {{ $value === 'found' ? 'btn-success' : 'btn-default' }}">{{ $label }}</button>
                </form>
                @endforeach
            </div>
            @endforeach
        </div>
        @endif

        <h4>{{ $A::trans('asset.lendings') }}</h4>
        @if(count($lendings) === 0)
        <p class="text-muted">{{ $A::trans('asset.lendings_none') }}</p>
        @else
        <table class="table table-condensed">
            <thead><tr><th>{{ $A::trans('lend.borrower') }}</th><th>{{ $A::trans('lend.lend_date') }}</th><th>{{ $A::trans('lend.due_date') }}</th><th>{{ $A::trans('lend.return_date') }}</th><th></th><th>{{ $A::trans('lend.note') }}</th></tr></thead>
            <tbody>
            @foreach($lendings as $lending)
            <tr>
                <td>{{ $lending['borrower_name'] }}</td>
                <td>{{ $lending['lend_date'] }}</td>
                <td>{{ $lending['due_date'] }}</td>
                <td>{{ $lending['return_date'] }}</td>
                <td>@include($A::view('_state'), ['state' => $lending['state']])</td>
                <td>{{ $lending['note'] }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <h4>{{ $A::trans('asset.requests') }}</h4>
        @if(count($requests) === 0)
        <p class="text-muted">{{ $A::trans('asset.requests_none') }}</p>
        @else
        <table class="table table-condensed">
            <thead><tr><th>{{ $A::trans('asset.request_title') }}</th><th>{{ $A::trans('asset.request_type') }}</th><th>{{ $A::trans('asset.desired_date') }}</th></tr></thead>
            <tbody>
            @foreach($requests as $request)
            <tr>
                <td><a href="{{ admin_url('data/asset_request/' . $request['id']) }}">{{ $request['title'] !== '' ? $request['title'] : '#' . $request['id'] }}</a></td>
                <td>{{ $request_labels[$request['request_type']] ?? $request['request_type'] }}</td>
                <td>{{ $request['desired_date'] }}</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
