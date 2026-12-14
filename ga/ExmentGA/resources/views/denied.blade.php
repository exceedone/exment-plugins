@php($G = \App\Plugins\ExmentGA\GA::class)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-building-o" aria-hidden="true"></i> {{ $G::trans('title') }}</h3></div>
    <div class="box-body"><p>{{ $message }}</p></div>
</div>
