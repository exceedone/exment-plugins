@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
@php($P = \App\Plugins\ExmentLine\Pages::class)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('logs.title') }}</h3></div>
    <div class="box-body">
        <form class="form-inline" method="get" action="{{ $U::url('logs') }}" style="margin-bottom:10px">
            <select class="form-control input-sm" name="channel" aria-label="{{ $L::t('names.column.line_friend.channel') }}">
                <option value="">{{ $L::t('friend.all_channels') }}</option>
                @foreach($channels as $id => $name)<option value="{{ $id }}" @if($filter['channel'] === $id) selected @endif>{{ $name }}</option>@endforeach
            </select>
            <select class="form-control input-sm" name="direction" aria-label="{{ $L::t('logs.direction') }}">
                <option value="">{{ $L::t('logs.both') }}</option>
                <option value="out" @if($filter['direction'] === 'out') selected @endif>{{ $L::t('logs.out') }}</option>
                <option value="in" @if($filter['direction'] === 'in') selected @endif>{{ $L::t('logs.in') }}</option>
            </select>
            <select class="form-control input-sm" name="state" aria-label="{{ $L::t('logs.state') }}">
                <option value="">{{ $L::t('friend.all_states') }}</option>
                @foreach(['queued', 'retry', 'sending', 'sent', 'failed', 'canceled', 'received'] as $s)<option value="{{ $s }}" @if($filter['state'] === $s) selected @endif>{{ $L::t('state.' . $s) }}</option>@endforeach
            </select>
            <button class="btn btn-sm btn-default" type="submit"><i class="fa fa-search" aria-hidden="true"></i> {{ $L::t('friend.filter') }}</button>
        </form>
        <table class="table table-striped table-condensed">
            <thead><tr><th>{{ $L::t('logs.time') }}</th><th>{{ $L::t('logs.kind') }}</th><th>{{ $L::t('logs.summary') }}</th><th class="text-right">{{ $L::t('logs.recipients') }}</th><th>{{ $L::t('logs.state') }}</th><th>{{ $L::t('logs.detail') }}</th></tr></thead>
            <tbody>
            @forelse($rows as $m)
                <tr>
                    <td class="text-nowrap">{{ $m['created_at'] ? date('Y-m-d H:i:s', $m['created_at']) : '' }}</td>
                    <td class="text-nowrap">{{ $m['direction'] === 'in' ? $L::t('logs.in') : $L::t('kind.' . $m['kind']) }} <span class="text-muted">{{ $L::t('source.' . $m['source']) }}</span>
                        @if(!empty($m['friend_id']))<a href="{{ $U::url('friend/' . $m['friend_id']) }}">#{{ $m['friend_id'] }}</a>@endif</td>
                    <td>{{ $m['summary'] }}</td>
                    <td class="text-right">{{ $m['direction'] === 'out' ? number_format($m['recipients']) : '' }}</td>
                    <td class="text-nowrap">{{ $L::t('state.' . $m['state']) }}@if(intval($m['attempts']) > 1) <span class="text-muted">({{ $L::t('logs.attempts', ['n' => $m['attempts']]) }})</span>@endif</td>
                    <td class="small">@if($m['http_status'])HTTP {{ $m['http_status'] }} @endif
                        @if(!empty($m['accepted_before']))<span class="text-muted">{{ $L::t('logs.accepted_before') }}</span>@endif
                        @if(!empty($m['error']) && $m['state'] !== 'sent')<span class="text-danger">{{ $P::reason($m['error']) }}</span>@endif
                        @if(!empty($m['request_id']))<span class="text-muted">{{ $m['request_id'] }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-muted">{{ $L::t('logs.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <div>
            @if($page > 1)<a class="btn btn-sm btn-default" href="{{ $U::url('logs') }}?{{ http_build_query(array_merge($filter, ['page' => $page - 1])) }}">&laquo; {{ $L::t('friend.prev') }}</a>@endif
            @if($more)<a class="btn btn-sm btn-default" href="{{ $U::url('logs') }}?{{ http_build_query(array_merge($filter, ['page' => $page + 1])) }}">{{ $L::t('friend.next') }} &raquo;</a>@endif
        </div>
    </div>
</div>
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('logs.events') }}</h3></div>
    <div class="box-body">
        <p>@foreach(['pending', 'processing', 'done', 'failed'] as $s){{ $L::t('event_state.' . $s) }}: {{ intval($events[$s] ?? 0) }}@if(!$loop->last) / @endif @endforeach</p>
        @if(count($failedEvents))
            <table class="table table-condensed">
                @foreach($failedEvents as $e)<tr><td>#{{ $e['id'] }}</td><td>{{ $e['type'] }}</td><td>{{ $e['created_at'] }}</td><td class="text-danger small">{{ $e['error'] }}</td></tr>@endforeach
            </table>
        @endif
    </div>
</div>
</div>
