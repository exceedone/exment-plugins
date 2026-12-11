@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('nav.friends') }}</h3></div>
    <div class="box-body">
        <form class="form-inline" method="get" action="{{ $U::url('friends') }}" style="margin-bottom:10px">
            <select class="form-control input-sm" name="channel" aria-label="{{ $L::t('names.column.line_friend.channel') }}">
                <option value="">{{ $L::t('friend.all_channels') }}</option>
                @foreach($channels as $id => $name)<option value="{{ $id }}" @if($filter['channel'] === $id) selected @endif>{{ $name }}</option>@endforeach
            </select>
            <select class="form-control input-sm" name="tag" aria-label="{{ $L::t('names.column.line_friend.tags') }}">
                <option value="">{{ $L::t('friend.all_tags') }}</option>
                @foreach($tags as $id => $name)<option value="{{ $id }}" @if($filter['tag'] === $id) selected @endif>{{ $name }}</option>@endforeach
            </select>
            <select class="form-control input-sm" name="state" aria-label="{{ $L::t('names.column.line_friend.state') }}">
                <option value="">{{ $L::t('friend.all_states') }}</option>
                @foreach(['friend', 'blocked'] as $s)<option value="{{ $s }}" @if($filter['state'] === $s) selected @endif>{{ $L::t('names.option.line_friend.state.' . $s) }}</option>@endforeach
            </select>
            <input class="form-control input-sm" type="search" name="q" value="{{ $filter['q'] }}" placeholder="{{ $L::t('names.column.line_friend.display_name') }}">
            <button class="btn btn-sm btn-default" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ $L::t('friend.filter') }}</button>
        </form>
        <table class="table table-striped table-condensed">
            <thead><tr><th>{{ $L::t('names.column.line_friend.display_name') }}</th><th>{{ $L::t('names.column.line_friend.channel') }}</th><th>{{ $L::t('names.column.line_friend.state') }}</th><th>{{ $L::t('names.column.line_friend.tags') }}</th><th>{{ $L::t('names.column.line_friend.followed_at') }}</th></tr></thead>
            <tbody>
            @forelse($rows as $f)
                <tr>
                    <td><a href="{{ $U::url('friend/' . $f['id']) }}">{{ $f['display_name'] !== '' ? $f['display_name'] : '#' . $f['id'] }}</a>
                        @if($f['opted_out'])<span class="label label-default">{{ $L::t('names.column.line_friend.opted_out') }}</span>@endif
                        @if($f['is_tester'])<span class="label label-info">{{ $L::t('names.column.line_friend.is_tester') }}</span>@endif</td>
                    <td>{{ $channels[$f['channel_id']] ?? '' }}</td>
                    <td>{{ $L::t('names.option.line_friend.state.' . $f['state']) }}</td>
                    <td>@foreach($f['tags'] as $t)<span class="label label-primary" style="margin-right:2px">{{ $tags[$t] ?? $t }}</span>@endforeach</td>
                    <td>{{ $f['followed_at'] ? date('Y-m-d H:i', $f['followed_at']) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">{{ $L::t('friend.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div>
            @if($page > 1)<a class="btn btn-sm btn-default" href="{{ $U::url('friends') }}?{{ http_build_query(array_merge($filter, ['page' => $page - 1])) }}">&laquo; {{ $L::t('friend.prev') }}</a>@endif
            @if($more)<a class="btn btn-sm btn-default" href="{{ $U::url('friends') }}?{{ http_build_query(array_merge($filter, ['page' => $page + 1])) }}">{{ $L::t('friend.next') }} &raquo;</a>@endif
        </div>
    </div>
</div>
</div>
