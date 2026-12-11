@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
@php($P = \App\Plugins\ExmentLine\Pages::class)
<div class="row">
<div class="col-md-5">
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $friend['display_name'] !== '' ? $friend['display_name'] : '#' . $friend['id'] }}</h3>
        <a class="btn btn-sm btn-default pull-right" href="{{ $editUrl }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $L::t('friend.edit') }}</a>
    </div>
    <div class="box-body">
        <dl class="dl-horizontal">
            <dt>{{ $L::t('names.column.line_friend.channel') }}</dt><dd>{{ $channel['name'] ?? '' }}</dd>
            <dt>{{ $L::t('names.column.line_friend.state') }}</dt><dd>{{ $L::t('names.option.line_friend.state.' . $friend['state']) }}</dd>
            <dt>{{ $L::t('names.column.line_friend.tags') }}</dt><dd>@forelse($friend['tags'] as $t)<span class="label label-primary" style="margin-right:2px">{{ $tags[$t] ?? $t }}</span>@empty - @endforelse</dd>
            <dt>{{ $L::t('names.column.line_friend.first_followed_at') }}</dt><dd>{{ $friend['first_followed_at'] ? date('Y-m-d H:i', $friend['first_followed_at']) : '-' }}</dd>
            <dt>{{ $L::t('names.column.line_friend.blocked_at') }}</dt><dd>{{ $friend['blocked_at'] ? date('Y-m-d H:i', $friend['blocked_at']) : '-' }}</dd>
            <dt>{{ $L::t('names.column.line_friend.language') }}</dt><dd>{{ $friend['language'] !== '' ? $friend['language'] : '-' }}</dd>
        </dl>
        <form method="post" action="{{ $U::url('friend/' . $friend['id'] . '/optout') }}">
            @csrf
            <input type="hidden" name="opted_out" value="{{ $friend['opted_out'] ? '' : '1' }}">
            <p>{{ $friend['opted_out'] ? $L::t('friend.is_opted_out') : $L::t('friend.not_opted_out') }}
                <button class="btn btn-xs btn-default" type="submit">{{ $friend['opted_out'] ? $L::t('friend.optin_button') : $L::t('friend.optout_button') }}</button></p>
        </form>
    </div>
</div>

@if($canSend && $sendOn)
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-paper-plane" aria-hidden="true"></i> {{ $L::t('friend.send_title') }}</h3></div>
    <div class="box-body">
        @if($friend['state'] !== 'friend' || $friend['opted_out'])
            <p class="text-muted">{{ $L::t('friend.cannot_send') }}</p>
        @else
        <form method="post" action="{{ $U::url('friend/' . $friend['id'] . '/send') }}" data-line-confirm="{{ $L::t('friend.send_confirm') }}">
            @csrf
            <div class="form-group">
                <label for="line-send-template">{{ $L::t('friend.template') }}</label>
                <select class="form-control" id="line-send-template" name="template">
                    <option value="">{{ $L::t('friend.text_instead') }}</option>
                    @foreach($templates as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="line-send-text">{{ $L::t('friend.text') }}</label>
                <textarea class="form-control" id="line-send-text" name="text" rows="3" maxlength="5000" data-line-count="line-send-count"></textarea>
                <p class="help-block"><span id="line-send-count">0</span> / 5000</p>
            </div>
            <p class="help-block">{{ $L::t('friend.send_quota_note') }}</p>
            <button class="btn btn-primary" type="submit">{{ $L::t('friend.send') }}</button>
        </form>
        @endif
    </div>
</div>
@endif
</div>

<div class="col-md-7">
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('friend.scenarios') }}</h3></div>
    <div class="box-body">
        <table class="table table-condensed">
            @forelse($enrollments as $e)
                <tr><td>{{ $scenarios[$e['scenario_id']] ?? '#' . $e['scenario_id'] }}</td><td>{{ $L::t('enrollment.' . $e['state']) }}</td><td class="text-muted">{{ $L::t('friend.step_n', ['n' => $e['step_order']]) }}</td><td class="text-muted">{{ $e['started_at'] ? date('Y-m-d H:i', $e['started_at']) : '' }}</td></tr>
            @empty
                <tr><td class="text-muted">{{ $L::t('friend.no_scenario') }}</td></tr>
            @endforelse
        </table>
    </div>
</div>
<div class="box box-default">
    <div class="box-header with-border"><h3 class="box-title">{{ $L::t('friend.messages') }}</h3></div>
    <div class="box-body">
        <table class="table table-condensed">
            @forelse($messages as $m)
                <tr>
                    <td class="text-nowrap text-muted">{{ $m['created_at'] ? date('m-d H:i', $m['created_at']) : '' }}</td>
                    <td>{{ $m['direction'] === 'in' ? '←' : '→' }}</td>
                    <td>{{ $m['summary'] }}</td>
                    <td class="text-nowrap">{{ $L::t('state.' . $m['state']) }}@if(!empty($m['error']) && $m['state'] !== 'sent') <span class="text-danger" title="{{ $m['error'] }}">{{ $P::reason($m['error']) }}</span>@endif</td>
                </tr>
            @empty
                <tr><td class="text-muted">{{ $L::t('friend.no_message') }}</td></tr>
            @endforelse
        </table>
    </div>
</div>
</div>
</div>
</div>
