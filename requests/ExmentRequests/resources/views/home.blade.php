@php($R = \App\Plugins\ExmentRequests\Requests::class)
@php($n = function ($v) { return number_format((float) $v); })
<style>
.req-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.req-tile{flex:1 1 150px;min-width:140px;border:1px solid #e3e3e3;border-radius:6px;padding:10px 12px;background:#fff;color:inherit;display:block}
.req-tile:hover{border-color:#3c8dbc;text-decoration:none;color:inherit}
.req-tile .req-label{font-size:12px;color:#777}
.req-tile .req-value{font-size:22px;font-weight:600;line-height:1.3}
.req-tile .req-sub{font-size:12px;color:#777}
.req-tile.warn .req-value{color:#c0392b}
.req-new{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $R::trans('title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-primary" href="{{ $R::url('inbox') }}"><i class="fa fa-inbox" aria-hidden="true"></i> {{ $R::trans('inbox.title') }} ({{ $inbox_count }})</a>
        </div>
    </div>
    <div class="box-body">
        @php($accessMissing = \App\Plugins\ExmentRequests\Access::offer() ? \App\Plugins\ExmentRequests\Access::missing() : [])
        @if(session()->has('requests_access_flash'))
        <div class="alert alert-success" role="status">{{ session()->get('requests_access_flash') }}</div>
        @endif
        @if(session()->has('requests_access_error'))
        <div class="alert alert-danger" role="alert">{{ session()->get('requests_access_error') }}</div>
        @endif
        @if(count($accessMissing) > 0)
        <div class="callout callout-warning">
            <h4><i class="fa fa-key" aria-hidden="true"></i> {{ $R::trans('access.title') }}</h4>
            <p>{{ $R::trans('access.help', ['groups' => implode('、', $accessMissing)]) }}</p>
            <form method="post" action="{{ $R::url('access') }}" data-exment-confirm="{{ $R::trans('access.confirm', ['groups' => implode('、', $accessMissing)]) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-check" aria-hidden="true"></i> {{ $R::trans('access.button') }}</button>
            </form>
        </div>
        @endif
        <div class="req-new" role="group" aria-label="{{ $R::trans('home.new') }}">
            @foreach($kinds as $kind)
            @if($kind['can_add'])
            <a class="btn btn-sm btn-default" href="{{ $kind['create_url'] }}"><i class="fa {{ $kind['icon'] }}" aria-hidden="true"></i> {{ $R::trans('home.new_of', ['name' => $kind['label']]) }}</a>
            @endif
            @endforeach
        </div>

        <div class="req-tiles">
            <a class="req-tile {{ $inbox_count > 0 ? 'warn' : '' }}" href="{{ $R::url('inbox') }}">
                <div class="req-label">{{ $R::trans('home.to_approve') }}</div>
                <div class="req-value">{{ $inbox_count }}</div>
            </a>
            @foreach(['申請中', '差し戻し', '承認済み'] as $status)
            <div class="req-tile">
                <div class="req-label">{{ $R::trans('home.mine_status', ['status' => $status]) }}</div>
                <div class="req-value">{{ $mine['by_status'][$status] ?? 0 }}</div>
            </div>
            @endforeach
            @if(is_array($expenses))
            <a class="req-tile" href="{{ $expenses['list_url'] }}">
                <div class="req-label">{{ $R::trans('home.expense_this') }}</div>
                <div class="req-value">{{ $n($expenses['mine']['this']['total']) }}</div>
                <div class="req-sub">{{ $R::trans('home.expense_sub', ['count' => (string) $expenses['mine']['this']['count'], 'approved' => $n($expenses['mine']['this']['approved'])]) }}</div>
            </a>
            <a class="req-tile" href="{{ $expenses['list_url'] }}">
                <div class="req-label">{{ $R::trans('home.expense_last') }}</div>
                <div class="req-value">{{ $n($expenses['mine']['last']['total']) }}</div>
                <div class="req-sub">{{ $R::trans('home.expense_sub', ['count' => (string) $expenses['mine']['last']['count'], 'approved' => $n($expenses['mine']['last']['approved'])]) }}</div>
            </a>
            @endif
        </div>

        <div class="row">
            <div class="col-md-7">
                <h4>{{ $R::trans('inbox.title') }}</h4>
                @if(count($inbox) === 0)
                <p class="text-muted">{{ $R::trans('inbox.none') }}</p>
                @else
                @include($R::view('_inbox_table'), ['rows' => $inbox, 'kinds' => $kinds])
                @if($inbox_count > count($inbox))
                <p><a href="{{ $R::url('inbox') }}">{{ $R::trans('home.more', ['count' => (string) $inbox_count]) }}</a></p>
                @endif
                @endif

                <h4>{{ $R::trans('home.recent') }}</h4>
                @if(count($recent) === 0)
                <p class="text-muted">{{ $R::trans('home.recent_none') }}</p>
                @else
                <table class="table table-condensed">
                    <tbody>
                    @foreach($recent as $r)
                    <tr>
                        <td><i class="fa {{ $kinds[$r['kind']]['icon'] ?? 'fa-file-o' }}" aria-hidden="true"></i> {{ $kinds[$r['kind']]['label'] ?? $r['kind'] }}</td>
                        <td><a href="{{ $r['url'] }}">{{ $r['label'] !== '' ? $r['label'] : '#' . $r['id'] }}</a></td>
                        <td>@include($R::view('_status'), ['status' => $r['status'], 'start' => $start_status])</td>
                        <td class="text-muted">{{ $r['updated_at'] }}</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            <div class="col-md-5">
                <h4>{{ $R::trans('home.by_kind') }}</h4>
                @if($mine['total'] === 0)
                <p class="text-muted">{{ $R::trans('home.recent_none') }}</p>
                @else
                <table class="table table-condensed">
                    <tbody>
                    @foreach($mine['by_kind'] as $kind => $statuses)
                    <tr>
                        <th style="font-weight:normal"><a href="{{ $kinds[$kind]['list_url'] ?? '#' }}">{{ $kinds[$kind]['label'] ?? $kind }}</a></th>
                        <td>@foreach($statuses as $status => $count)<span style="margin-right:6px">@include($R::view('_status'), ['status' => $status, 'start' => $start_status]) {{ $count }}</span>@endforeach</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif

                @if(is_array($expenses) && is_array($expenses['all']))
                <h4>{{ $R::trans('home.expense_all') }}</h4>
                <table class="table table-condensed">
                    <thead><tr><th></th><th>{{ $R::trans('home.total') }}</th><th>{{ $R::trans('home.approved') }}</th></tr></thead>
                    <tbody>
                    <tr><th style="font-weight:normal">{{ $R::trans('home.this_month') }}</th><td>{{ $n($expenses['all']['this']['total']) }} ({{ $expenses['all']['this']['count'] }})</td><td>{{ $n($expenses['all']['this']['approved']) }}</td></tr>
                    <tr><th style="font-weight:normal">{{ $R::trans('home.last_month') }}</th><td>{{ $n($expenses['all']['last']['total']) }} ({{ $expenses['all']['last']['count'] }})</td><td>{{ $n($expenses['all']['last']['approved']) }}</td></tr>
                    </tbody>
                </table>
                <p class="text-muted" style="font-size:12px">{{ $R::trans('home.expense_all_help') }}</p>
                @endif
            </div>
        </div>
    </div>
</div>
