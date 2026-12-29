@php($A = \App\Plugins\ExmentAttendance\Att::class)
{{-- the pages of an approver: their own timesheet and the check of the others'; the rest is for those who approve the whole company --}}
<ul class="nav nav-tabs" style="margin-bottom:14px">
    <li class="nav-item {{ $active === 'sheet' ? 'active' : '' }}"><a class="nav-link {{ $active === 'sheet' ? 'active' : '' }}" href="{{ $A::url() }}" @if($active === 'sheet') aria-current="page" @endif><i class="fa fa-clock-o" aria-hidden="true"></i> {{ $A::trans('my_sheet') }}</a></li>
    <li class="nav-item {{ $active === 'approve' ? 'active' : '' }}"><a class="nav-link {{ $active === 'approve' ? 'active' : '' }}" href="{{ $A::url('approve') }}" @if($active === 'approve') aria-current="page" @endif><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('approve_title') }}</a></li>
    @if($A::isApprover())
    <li class="nav-item {{ $active === 'places' ? 'active' : '' }}"><a class="nav-link {{ $active === 'places' ? 'active' : '' }}" href="{{ $A::url('places') }}" @if($active === 'places') aria-current="page" @endif><i class="fa fa-map-marker" aria-hidden="true"></i> {{ $A::trans('places_title') }}</a></li>
    <li class="nav-item {{ $active === 'holidays' ? 'active' : '' }}"><a class="nav-link {{ $active === 'holidays' ? 'active' : '' }}" href="{{ $A::url('holidays') }}" @if($active === 'holidays') aria-current="page" @endif><i class="fa fa-calendar-times-o" aria-hidden="true"></i> {{ $A::trans('holidays_title') }}</a></li>
    <li class="nav-item {{ $active === 'settings' ? 'active' : '' }}"><a class="nav-link {{ $active === 'settings' ? 'active' : '' }}" href="{{ $A::url('settings') }}" @if($active === 'settings') aria-current="page" @endif><i class="fa fa-cog" aria-hidden="true"></i> {{ $A::trans('settings_title') }}</a></li>
    @endif
</ul>
