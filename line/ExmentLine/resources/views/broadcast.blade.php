@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
@php($P = \App\Plugins\ExmentLine\Pages::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $b['subject'] }} <span class="label label-default">{{ $L::t('names.option.line_broadcast.state.' . $b['state']) }}</span></h3>
        @if(in_array($b['state'], ['draft', 'failed'], true))<a class="btn btn-sm btn-default pull-right" href="{{ $editUrl }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $L::t('broadcast.edit') }}</a>@endif
    </div>
    <div class="box-body">
        <dl class="dl-horizontal">
            <dt>{{ $L::t('names.column.line_broadcast.channel') }}</dt><dd>{{ $channel['name'] ?? '' }}</dd>
            <dt>{{ $L::t('names.column.line_broadcast.target') }}</dt><dd>{{ $L::t('names.option.line_broadcast.target.' . $b['target']) }}
                @if($b['target'] !== 'all') : @foreach($b['tags'] as $t)<span class="label label-primary" style="margin-right:2px">{{ $tags[$t] ?? $t }}</span>@endforeach @endif
                @if(count($b['exclude_tags'])) / {{ $L::t('names.column.line_broadcast.exclude_tags') }}: @foreach($b['exclude_tags'] as $t)<span class="label label-default" style="margin-right:2px">{{ $tags[$t] ?? $t }}</span>@endforeach @endif</dd>
            <dt>{{ $L::t('names.column.line_broadcast.templates') }}</dt><dd>@foreach($b['templates'] as $t){{ $templates[$t] ?? '#' . $t }}@if(!$loop->last), @endif @endforeach</dd>
            <dt>{{ $L::t('names.column.line_broadcast.send_at') }}</dt><dd>{{ $b['send_at'] ? date('Y-m-d H:i', $b['send_at']) : $L::t('broadcast.now') }}</dd>
            <dt>{{ $L::t('broadcast.recipients') }}</dt><dd><strong>{{ number_format($count) }}</strong>
                @if($optedOut > 0)<span class="text-muted">{{ $L::t('broadcast.opted_out_n', ['count' => $optedOut]) }}</span>@endif
                <div class="help-block">{{ $usesBroadcast ? $L::t('broadcast.via_broadcast') : $L::t('broadcast.via_multicast') }}</div></dd>
            <dt>{{ $L::t('broadcast.quota') }}</dt><dd>
                @if($room === null) <span class="text-muted">{{ $L::t('dashboard.quota_unknown') }}</span>
                @elseif($room['unlimited']) {{ $L::t('dashboard.quota_none') }}
                @else {{ $L::t('broadcast.quota_after', ['remaining' => $room['remaining'], 'after' => max(0, intval($room['remaining']) - $count)]) }}
                    @if(!$room['ok'])<div class="text-danger"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('reason.quota_exceeded') }}</div>@endif
                @endif</dd>
            <dt>{{ $L::t('broadcast.test') }}</dt><dd>
                @if($b['tested_at']) {{ $L::t('broadcast.tested_by', ['at' => date('Y-m-d H:i', $b['tested_at']), 'by' => $b['tested_by']]) }}
                    @if($refusal === 'not_tested')<div class="text-warning">{{ $L::t('broadcast.changed_after_test') }}</div>@endif
                @else <span class="text-muted">{{ $L::t('broadcast.not_tested_yet') }}</span>@endif</dd>
            @if($b['error'] !== '')<dt>{{ $L::t('names.column.line_broadcast.error') }}</dt><dd class="text-danger">{{ $P::reason($b['error']) }}</dd>@endif
            @if(in_array($b['state'], ['sending', 'sent', 'failed'], true))
                <dt>{{ $L::t('names.column.line_broadcast.sent_count') }}</dt><dd>{{ number_format($b['sent_count']) }} / {{ $L::t('names.column.line_broadcast.failed_count') }} {{ number_format($b['failed_count']) }}</dd>
            @endif
        </dl>

        @if($sendOn)
            @if(in_array($b['state'], ['draft', 'failed'], true))
                <form method="post" action="{{ $U::url('broadcast/' . $b['id'] . '/test') }}" style="display:inline-block">
                    @csrf
                    <button class="btn btn-default" type="submit"><i class="fa fa-flask" aria-hidden="true"></i> {{ $L::t('broadcast.test_button') }}</button>
                </form>
                @if($canSend)
                <form method="post" action="{{ $U::url('broadcast/' . $b['id'] . '/send') }}" style="display:inline-block" data-line-confirm="{{ $L::t('broadcast.send_confirm', ['count' => $count]) }}">
                    @csrf
                    <input type="hidden" name="confirm_count" value="{{ $count }}">
                    <button class="btn btn-primary" type="submit" @if($refusal !== null || ($room !== null && !$room['ok']) || $count === 0) disabled @endif>
                        <i class="fa fa-paper-plane" aria-hidden="true"></i> {{ $b['send_at'] && $b['send_at'] > time() + 60 ? $L::t('broadcast.schedule_button') : $L::t('broadcast.send_button') }}</button>
                </form>
                @if($refusal !== null)<p class="text-muted" style="margin-top:6px">{{ $P::reason($refusal) }}</p>@endif
                @else
                <p class="text-muted" style="margin-top:6px">{{ $L::t('broadcast.sender_only') }}</p>
                @endif
            @elseif($b['state'] === 'scheduled' && $canSend)
                <form method="post" action="{{ $U::url('broadcast/' . $b['id'] . '/cancel') }}" data-line-confirm="{{ $L::t('broadcast.cancel_confirm') }}">
                    @csrf
                    <button class="btn btn-default" type="submit"><i class="fa fa-ban" aria-hidden="true"></i> {{ $L::t('broadcast.cancel_button') }}</button>
                </form>
            @endif
        @endif

        @if(count($messages))
            <h4 style="font-size:14px;margin-top:16px">{{ $L::t('broadcast.calls') }}</h4>
            <table class="table table-condensed" style="max-width:640px">
                @foreach($messages as $m)
                    <tr><td>#{{ $m['id'] }}</td><td>{{ $L::t('state.' . $m['state']) }}</td><td class="text-right">{{ number_format($m['recipients']) }}</td><td class="text-danger">{{ $m['state'] === 'sent' ? '' : $P::reason($m['error'] ?? '') }}</td></tr>
                @endforeach
            </table>
        @endif
    </div>
</div>
</div>
