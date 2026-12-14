@php($R = \App\Plugins\ExmentRequests\Requests::class)
<table class="table table-condensed table-hover">
    <thead><tr><th>{{ $R::trans('inbox.kind') }}</th><th>{{ $R::trans('inbox.request') }}</th><th>{{ $R::trans('inbox.status') }}</th><th>{{ $R::trans('inbox.updated') }}</th><th></th></tr></thead>
    <tbody>
    @foreach($rows as $task)
    <tr>
        <td><i class="fa {{ $kinds[$task['kind']]['icon'] ?? 'fa-file-o' }}" aria-hidden="true"></i> {{ $task['kind_label'] }}</td>
        <td><a href="{{ $task['url'] }}">{{ $task['label'] !== '' ? $task['label'] : '#' . $task['id'] }}</a></td>
        <td>@include($R::view('_status'), ['status' => $task['status']])</td>
        <td>{{ $task['updated_at'] }}</td>
        <td><a class="btn btn-xs btn-primary" href="{{ $task['url'] }}">{{ $R::trans('inbox.open') }}</a></td>
    </tr>
    @endforeach
    </tbody>
</table>
