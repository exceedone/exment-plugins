@php($A = \App\Plugins\ExmentAssets\Assets::class)
<style>
.ast-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.ast-tile{flex:1 1 150px;min-width:140px;border:1px solid #e3e3e3;border-radius:6px;padding:10px 12px;background:#fff;color:inherit;display:block}
.ast-tile:hover{border-color:#3c8dbc;text-decoration:none;color:inherit}
.ast-tile .ast-label{font-size:12px;color:#777}
.ast-tile .ast-value{font-size:22px;font-weight:600;line-height:1.3}
.ast-tile.warn .ast-value{color:#c0392b}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-archive" aria-hidden="true"></i> {{ $A::trans('title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-primary" href="{{ $A::url('lend') }}"><i class="fa fa-exchange" aria-hidden="true"></i> {{ $A::trans('lend.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url('stocktake') }}"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('stocktake.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url('labels') }}"><i class="fa fa-qrcode" aria-hidden="true"></i> {{ $A::trans('labels.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        @php($accessMissing = \App\Plugins\ExmentAssets\Access::offer() ? \App\Plugins\ExmentAssets\Access::missing() : [])
        @if(session()->has('assets_access_flash'))
        <div class="alert alert-success" role="status">{{ session()->get('assets_access_flash') }}</div>
        @endif
        @if(session()->has('assets_access_error'))
        <div class="alert alert-danger" role="alert">{{ session()->get('assets_access_error') }}</div>
        @endif
        @if(count($accessMissing) > 0)
        <div class="callout callout-warning">
            <h4><i class="fa fa-key" aria-hidden="true"></i> {{ $A::trans('access.title') }}</h4>
            <p>{{ $A::trans('access.help', ['groups' => implode('、', $accessMissing)]) }}</p>
            <form method="post" action="{{ $A::url('access') }}" data-exment-confirm="{{ $A::trans('access.confirm', ['groups' => implode('、', $accessMissing)]) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-check" aria-hidden="true"></i> {{ $A::trans('access.button') }}</button>
            </form>
        </div>
        @endif
        @include($A::view('_flash'), ['flash' => session()->get('assets_flash'), 'flashError' => session()->get('assets_flash_error')])
        <div class="ast-tiles">
            <a class="ast-tile" href="{{ admin_url('data/asset_item') }}">
                <div class="ast-label">{{ $A::trans('home.total') }}</div>
                <div class="ast-value">{{ $home['total'] }}</div>
            </a>
            @foreach(['in_use', 'stock', 'lending', 'repair'] as $status)
            @if(array_key_exists($status, $home['by_status']))
            <a class="ast-tile" href="{{ admin_url('data/asset_item') }}">
                <div class="ast-label">{{ $home['status_labels'][$status] ?? $status }}</div>
                <div class="ast-value">{{ $home['by_status'][$status] }}</div>
            </a>
            @endif
            @endforeach
            <a class="ast-tile {{ $home['late'] > 0 ? 'warn' : '' }}" href="{{ $A::url('lend') }}">
                <div class="ast-label">{{ $A::trans('home.late') }}</div>
                <div class="ast-value">{{ $home['late'] }}</div>
            </a>
            <a class="ast-tile" href="{{ $A::url('lend') }}">
                <div class="ast-label">{{ $A::trans('home.soon') }}</div>
                <div class="ast-value">{{ $home['soon'] }}</div>
            </a>
            @if(is_array($home['maintenance']))
            @php($maintLate = count(array_filter($home['maintenance'], function ($m) { return $m['state'] === 'late'; })))
            <a class="ast-tile {{ $maintLate > 0 ? 'warn' : '' }}" href="#ast-maintenance">
                <div class="ast-label">{{ $A::trans('maintenance.tile') }}</div>
                <div class="ast-value">{{ count($home['maintenance']) }}</div>
            </a>
            @endif
        </div>

        <div class="row">
            <div class="col-md-7">
                <h4>{{ $A::trans('home.open') }}</h4>
                @if(count($home['open']) === 0)
                <p class="text-muted">{{ $A::trans('home.open_none') }}</p>
                @else
                <table class="table table-condensed table-hover">
                    <thead><tr><th>{{ $A::trans('lend.asset') }}</th><th>{{ $A::trans('lend.borrower') }}</th><th>{{ $A::trans('lend.due_date') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach(array_slice($home['open'], 0, 20) as $lending)
                    <tr>
                        <td><a href="{{ $A::url('asset', (string) $lending['asset']) }}">{{ $lending['asset_name'] !== '' ? $lending['asset_name'] : '#' . $lending['asset'] }}</a></td>
                        <td>{{ $lending['borrower_name'] }}</td>
                        <td>{{ $lending['due_date'] }}</td>
                        <td>@include($A::view('_state'), ['state' => $lending['state']])</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @if(count($home['open']) > 20)
                <p><a href="{{ $A::url('lend') }}">{{ $A::trans('home.more', ['count' => count($home['open'])]) }}</a></p>
                @endif
                @endif
            </div>
            <div class="col-md-5">
                <h4>{{ $A::trans('home.mine') }}</h4>
                @if(count($home['mine']) === 0)
                <p class="text-muted">{{ $A::trans('home.mine_none') }}</p>
                @else
                <ul class="list-unstyled">
                    @foreach($home['mine'] as $lending)
                    <li style="margin-bottom:4px"><a href="{{ $A::url('asset', (string) $lending['asset']) }}">{{ $lending['asset_name'] !== '' ? $lending['asset_name'] : '#' . $lending['asset'] }}</a>
                        <span class="text-muted">{{ $lending['due_date'] }}</span> @include($A::view('_state'), ['state' => $lending['state']])</li>
                    @endforeach
                </ul>
                @endif
                <h4 id="ast-maintenance">{{ $A::trans('maintenance.title') }}</h4>
                @if(!is_array($home['maintenance']))
                <p class="text-muted">{{ $A::trans('maintenance.no_column') }}</p>
                @if(\Exment::user() !== null && \Exment::user()->isAdministrator())
                <form method="post" action="{{ $A::url('maintenance') }}" style="margin-bottom:10px">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-plus" aria-hidden="true"></i> {{ $A::trans('maintenance.add') }}</button>
                </form>
                @endif
                @elseif(count($home['maintenance']) === 0)
                <p class="text-muted">{{ $A::trans('maintenance.none') }}</p>
                @else
                <ul class="list-unstyled">
                    @foreach(array_slice($home['maintenance'], 0, 10) as $m)
                    <li style="margin-bottom:4px"><a href="{{ $A::url('asset', (string) $m['id']) }}">{{ $m['asset_name'] !== '' ? $m['asset_name'] : '#' . $m['id'] }}</a>
                        <span class="text-muted">{{ $m['date'] }}</span> @include($A::view('_state'), ['state' => $m['state'] === 'late' ? 'late' : 'soon'])</li>
                    @endforeach
                </ul>
                @endif
                @if(count($links) > 0)
                <h4>{{ $A::trans('home.tables') }}</h4>
                <ul class="list-unstyled">
                    @foreach($links as $link)
                    <li style="margin-bottom:4px"><i class="fa {{ $link['icon'] }}" aria-hidden="true"></i> <a href="{{ $link['url'] }}">{{ $link['label'] }}</a></li>
                    @endforeach
                </ul>
                @endif
            </div>
        </div>
    </div>
</div>
