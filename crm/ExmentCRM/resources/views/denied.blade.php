@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-lock" aria-hidden="true"></i> {{ $Crm::trans('denied.title') }}</h3>
    </div>
    <div class="box-body">
        <p>{{ $message }}</p>
    </div>
</div>
