@php($A = \App\Plugins\ExmentAttendance\Att::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $A::trans('title') }}</h3>
    </div>
    <div class="box-body">
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        <p>{{ $A::trans('setup.needed') }}</p>
        @if($isAdmin)
            <form method="post" action="{{ $A::url('setup') }}">
                {{ csrf_field() }}
                <button type="submit" class="btn btn-primary">{{ $A::trans('setup.button') }}</button>
            </form>
        @else
            <p class="text-muted">{{ $A::trans('setup.ask_admin') }}</p>
        @endif
    </div>
</div>
