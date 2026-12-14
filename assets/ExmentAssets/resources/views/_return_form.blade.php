@php($A = \App\Plugins\ExmentAssets\Assets::class)
<form method="post" action="{{ $A::url('return', (string) $lendingId) }}" style="display:inline;margin:0">
    @csrf
    <input type="hidden" name="back" value="{{ $back }}">
    <button type="submit" class="btn btn-xs btn-success"><i class="fa fa-sign-in" aria-hidden="true"></i> {{ $A::trans('lend.return') }}</button>
</form>
