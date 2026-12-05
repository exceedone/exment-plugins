@php($A = \App\Plugins\ExmentAssets\Assets::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('stocktake.title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $A::url('labels') }}"><i class="fa fa-qrcode" aria-hidden="true"></i> {{ $A::trans('labels.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $A::trans('home.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        @include($A::view('_flash'))
        @if($can_create)
        <form method="post" action="{{ $A::url('stocktake') }}" class="form-inline" style="margin-bottom:14px">
            @csrf
            <label class="sr-only" for="st-name">{{ $A::trans('stocktake.name') }}</label>
            <input class="form-control input-sm" type="text" id="st-name" name="stocktake_name" maxlength="100" required value="{{ old('stocktake_name') }}" placeholder="{{ $A::trans('stocktake.name') }}" style="min-width:240px">
            <label class="sr-only" for="st-date">{{ $A::trans('stocktake.date') }}</label>
            <input class="form-control input-sm" type="date" id="st-date" name="stocktake_date" value="{{ old('stocktake_date', $today) }}" required title="{{ $A::trans('stocktake.date') }}">
            <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-plus" aria-hidden="true"></i> {{ $A::trans('stocktake.create') }}</button>
        </form>
        @else
        <p class="text-muted">{{ $A::trans('stocktake.read_only') }}</p>
        @endif

        @if(count($stocktakes) === 0)
        <p class="text-muted">{{ $A::trans('stocktake.none') }}</p>
        @else
        <table class="table table-condensed table-hover">
            <thead><tr><th>{{ $A::trans('stocktake.name') }}</th><th>{{ $A::trans('stocktake.date') }}</th><th>{{ $A::trans('stocktake.progress') }}</th></tr></thead>
            <tbody>
            @foreach($stocktakes as $s)
            <tr>
                <td><a href="{{ $A::url('stocktake', (string) $s['id']) }}">{{ $s['name'] !== '' ? $s['name'] : '#' . $s['id'] }}</a></td>
                <td>{{ $s['date'] }}</td>
                <td style="min-width:200px">
                    <div class="progress" style="margin:0;height:14px" role="progressbar" aria-valuenow="{{ $s['progress']['rate'] }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar progress-bar-success" style="width:{{ $s['progress']['rate'] }}%"></div>
                    </div>
                    <small class="text-muted">{{ $A::trans('stocktake.done_of', ['done' => (string) $s['progress']['done'], 'total' => (string) $s['progress']['total']]) }}</small>
                </td>
            </tr>
            @endforeach
            </tbody>
        </table>
        @endif
    </div>
</div>
