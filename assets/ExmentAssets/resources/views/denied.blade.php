@php($A = \App\Plugins\ExmentAssets\Assets::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-archive" aria-hidden="true"></i> {{ $A::trans('title') }}</h3>
    </div>
    <div class="box-body">
        <p>{{ $message }}</p>
        @if(!empty($templateUrl))
        <p><a class="btn btn-sm btn-default" href="{{ $templateUrl }}"><i class="fa fa-clone" aria-hidden="true"></i> {{ $A::trans('denied.to_template') }}</a></p>
        @endif
    </div>
</div>
