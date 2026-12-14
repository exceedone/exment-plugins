@php($A = \App\Plugins\ExmentAssets\Assets::class)
<form method="post" action="{{ $A::url('lend') }}" class="form-inline" style="margin:0">
    @csrf
    <input type="hidden" name="asset" value="{{ $assetId }}">
    <input type="hidden" name="back" value="{{ $back }}">
    <label class="sr-only" for="borrower-{{ $assetId }}">{{ $A::trans('lend.borrower') }}</label>
    <select class="form-control input-sm" id="borrower-{{ $assetId }}" name="borrower" required title="{{ $A::trans('lend.borrower') }}">
        @foreach($users as $userId => $userName)
        <option value="{{ $userId }}" @if(\Exment::user() !== null && intval(\Exment::user()->getUserId()) === $userId) selected @endif>{{ $userName }}</option>
        @endforeach
    </select>
    <label class="sr-only" for="due-{{ $assetId }}">{{ $A::trans('lend.due_date') }}</label>
    <input class="form-control input-sm" type="date" id="due-{{ $assetId }}" name="due_date" value="{{ $defaultDue }}" min="{{ $today }}" required title="{{ $A::trans('lend.due_date') }}">
    <label class="sr-only" for="note-{{ $assetId }}">{{ $A::trans('lend.note') }}</label>
    <input class="form-control input-sm" type="text" id="note-{{ $assetId }}" name="note" maxlength="1000" placeholder="{{ $A::trans('lend.note') }}">
    <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-sign-out" aria-hidden="true"></i> {{ $A::trans('lend.lend') }}</button>
</form>
