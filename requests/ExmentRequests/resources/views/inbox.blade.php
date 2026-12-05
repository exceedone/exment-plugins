@php($R = \App\Plugins\ExmentRequests\Requests::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-inbox" aria-hidden="true"></i> {{ $R::trans('inbox.title') }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $R::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $R::trans('home.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        <p class="text-muted">{{ $R::trans('inbox.help') }}</p>
        @if(count($inbox) === 0)
        <p class="text-muted">{{ $R::trans('inbox.none') }}</p>
        @else
        @include($R::view('_inbox_table'), ['rows' => $inbox, 'kinds' => $kinds])
        @if(count($inbox) >= $limit)
        <p class="text-muted">{{ $R::trans('inbox.limit', ['count' => (string) $limit]) }}</p>
        @endif
        @endif
    </div>
</div>
