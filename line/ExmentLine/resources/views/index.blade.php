@include(\App\Plugins\ExmentLine\Line::view('_nav'))
@php($L = \App\Plugins\ExmentLine\Lang::class)
@php($U = \App\Plugins\ExmentLine\Line::class)
@forelse($channels as $row)
    @php($c = $row['channel'])
    <div class="box box-default">
        <div class="box-header with-border">
            <h3 class="box-title"><a href="{{ $U::url('channel/' . $c['id']) }}">{{ $c['name'] }}</a>
                @if($c['basic_id'] !== '')<small>{{ $c['basic_id'] }}</small>@endif
                @if($c['status'] !== 'active')<span class="label label-default">{{ $L::t('names.option.line_channel.status.stopped') }}</span>@endif
            </h3>
            @if(!$row['secrets']['secret_set'] && !$row['secrets']['token_set'])
                <span class="label label-warning" style="margin-left:8px"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $L::t('channel.no_secrets') }}</span>
            @endif
            @if($row['stats']['waiting'] > 0)
                <span class="label label-info" style="margin-left:8px">{{ $L::t('dashboard.waiting', ['count' => $row['stats']['waiting']]) }}</span>
            @endif
        </div>
        <div class="box-body">
            @include($U::view('_stats'), ['channel' => $c, 'stats' => $row['stats']])
            @if(count($row['stats']['postbacks']))
                <h4 style="font-size:14px">{{ $L::t('dashboard.buttons') }}</h4>
                <table class="table table-condensed" style="max-width:520px">
                    @foreach($row['stats']['postbacks'] as $p)
                        <tr><td>{{ $p['label'] }}</td><td class="text-muted">{{ $L::t('action.' . $p['action']) }}</td><td class="text-right">{{ number_format($p['count']) }}</td></tr>
                    @endforeach
                </table>
            @endif
        </div>
    </div>
@empty
    <div class="box box-default"><div class="box-body">
        <p>{{ $L::t('dashboard.no_channel') }}</p>
        <a class="btn btn-primary" href="{{ $U::url('channels') }}">{{ $L::t('nav.channels') }}</a>
    </div></div>
@endforelse
</div>
