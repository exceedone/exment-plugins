@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $L::t('nav.broadcasts') }}</h3>
        <a class="btn btn-sm btn-primary pull-right" href="{{ $createUrl }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $L::t('broadcast.add') }}</a>
    </div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('broadcast.lead') }}</p>
        <table class="table table-striped table-condensed">
            <thead><tr><th>{{ $L::t('names.column.line_broadcast.subject') }}</th><th>{{ $L::t('names.column.line_broadcast.channel') }}</th><th>{{ $L::t('names.column.line_broadcast.state') }}</th><th>{{ $L::t('names.column.line_broadcast.send_at') }}</th><th class="text-right">{{ $L::t('names.column.line_broadcast.sent_count') }}</th></tr></thead>
            <tbody>
            @forelse($rows as $b)
                <tr>
                    <td><a href="{{ $U::url('broadcast/' . $b['id']) }}">{{ $b['subject'] }}</a></td>
                    <td>{{ $channels[$b['channel_id']] ?? '' }}</td>
                    <td>{{ $L::t('names.option.line_broadcast.state.' . $b['state']) }}</td>
                    <td>{{ $b['send_at'] ? date('Y-m-d H:i', $b['send_at']) : $L::t('broadcast.now') }}</td>
                    <td class="text-right">{{ number_format($b['sent_count']) }}@if($b['failed_count'] > 0) <span class="text-danger">/ {{ number_format($b['failed_count']) }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">{{ $L::t('broadcast.none') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
