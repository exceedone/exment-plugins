@php($R = \App\Plugins\ExmentRequests\Requests::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $R::trans('title') }}</h3>
    </div>
    <div class="box-body">
        <p>{{ $message }}</p>
        @if(!empty($templateUrl))
        <p><a class="btn btn-sm btn-default" href="{{ $templateUrl }}"><i class="fa fa-clone" aria-hidden="true"></i> {{ $R::trans('denied.to_template') }}</a></p>
        @endif
    </div>
</div>
