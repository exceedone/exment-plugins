@php($A = \App\Plugins\ExmentAssets\Assets::class)
@if($state === 'late')
<span class="label label-danger">{{ $A::trans('state.late') }}</span>
@elseif($state === 'soon')
<span class="label label-warning">{{ $A::trans('state.soon') }}</span>
@elseif($state === 'returned')
<span class="label label-default">{{ $A::trans('state.returned') }}</span>
@else
<span class="label label-info">{{ $A::trans('state.open') }}</span>
@endif
