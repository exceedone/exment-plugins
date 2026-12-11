@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title">{{ $L::t('nav.channels') }}</h3>
        @if($isAdmin)<a class="btn btn-sm btn-primary pull-right" href="{{ $createUrl }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $L::t('channel.add') }}</a>@endif
    </div>
    <div class="box-body">
        <p class="text-muted">{{ $L::t('channel.lead') }}</p>
        <table class="table table-striped">
            <thead><tr><th>{{ $L::t('names.column.line_channel.name') }}</th><th>{{ $L::t('names.column.line_channel.status') }}</th><th>{{ $L::t('channel.secrets') }}</th><th>{{ $L::t('channel.webhook_url') }}</th><th>{{ $L::t('names.column.line_channel.verified_at') }}</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                @php($c = $row['channel'])
                <tr>
                    <td><a href="{{ $U::url('channel/' . $c['id']) }}">{{ $c['name'] }}</a> @if($c['basic_id'] !== '')<span class="text-muted">{{ $c['basic_id'] }}</span>@endif</td>
                    <td>{{ $L::t('names.option.line_channel.status.' . $c['status']) }}</td>
                    <td>@include($U::view('_secret_state'), ['s' => $row['secrets']])</td>
                    <td>@if($row['webhook'])<code class="line-url">{{ $row['webhook'] }}</code>@else<span class="text-muted">{{ $L::t('channel.no_key') }}</span>@endif</td>
                    <td>{{ $c['verified_at'] ? date('Y-m-d H:i', $c['verified_at']) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="text-muted">{{ $L::t('dashboard.no_channel') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
</div>
