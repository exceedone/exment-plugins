@php($A = \App\Plugins\ExmentAssets\Assets::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-exchange" aria-hidden="true"></i> {{ $A::trans('lend.title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $A::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $A::trans('home.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        @include($A::view('_flash'))
        @if(!$can_change)
        <p class="text-muted">{{ $A::trans('lend.read_only') }}</p>
        @endif

        <h4>{{ $A::trans('lend.open') }}</h4>
        @if(count($open) === 0)
        <p class="text-muted">{{ $A::trans('home.open_none') }}</p>
        @else
        <table class="table table-condensed table-hover">
            <thead><tr><th>{{ $A::trans('lend.asset') }}</th><th>{{ $A::trans('lend.borrower') }}</th><th>{{ $A::trans('lend.lend_date') }}</th><th>{{ $A::trans('lend.due_date') }}</th><th></th><th></th></tr></thead>
            <tbody>
            @foreach($open as $lending)
            <tr>
                <td><a href="{{ $A::url('asset', (string) $lending['asset']) }}">{{ $lending['asset_name'] !== '' ? $lending['asset_name'] : '#' . $lending['asset'] }}</a></td>
                <td>{{ $lending['borrower_name'] }}</td>
                <td>{{ $lending['lend_date'] }}</td>
                <td>{{ $lending['due_date'] }}</td>
                <td>@include($A::view('_state'), ['state' => $lending['state']])</td>
                <td>@if($can_change)@include($A::view('_return_form'), ['lendingId' => $lending['id'], 'back' => 'lend'])@endif</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @endif

        <h4>{{ $A::trans('lend.search_title') }}</h4>
        <form method="get" action="{{ $A::url('lend') }}" class="form-inline" style="margin-bottom:10px" role="search">
            <label class="sr-only" for="ast-q">{{ $A::trans('lend.search') }}</label>
            <input class="form-control input-sm" type="search" id="ast-q" name="q" value="{{ $q }}" maxlength="100" placeholder="{{ $A::trans('lend.search') }}" style="min-width:240px">
            <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search" aria-hidden="true"></i> {{ $A::trans('lend.search_button') }}</button>
        </form>
        @if(count($found) === 0)
        <p class="text-muted">{{ $A::trans('lend.none_found') }}</p>
        @else
        <table class="table table-condensed">
            <thead><tr><th>{{ $A::trans('asset.asset_no') }}</th><th>{{ $A::trans('lend.asset') }}</th><th>{{ $A::trans('asset.status') }}</th><th>{{ $A::trans('asset.location') }}</th><th></th></tr></thead>
            <tbody>
            @foreach($found as $asset)
            <tr>
                <td>{{ $asset['asset_no'] }}</td>
                <td><a href="{{ $A::url('asset', (string) $asset['id']) }}">{{ $asset['asset_name'] !== '' ? $asset['asset_name'] : '#' . $asset['id'] }}</a></td>
                <td>{{ $status_labels[$asset['status']] ?? $asset['status'] }}</td>
                <td>{{ $asset['location'] }}</td>
                <td>@if($can_change)@include($A::view('_lend_form'), ['assetId' => $asset['id'], 'back' => 'lend', 'users' => $users, 'defaultDue' => $default_due, 'today' => $today])@endif</td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
