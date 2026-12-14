@php($Sales = \App\Plugins\ExmentSales\Sales::class)
<div class="box box-default card">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-lock" aria-hidden="true"></i> {{ $Sales::trans('denied.title') }}</h3>
    </div>
    <div class="box-body card-body">
        <p>{{ $message }}</p>
    </div>
</div>
