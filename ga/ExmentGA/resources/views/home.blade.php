@php($G = \App\Plugins\ExmentGA\GA::class)
@php($accessMissing = \App\Plugins\ExmentGA\Access::offer() ? \App\Plugins\ExmentGA\Access::missing() : [])
<style>
.ga-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.ga-tile{flex:1 1 180px;min-width:160px;border:1px solid #e3e3e3;border-radius:6px;padding:10px 12px;background:#fff;color:inherit;display:block}
.ga-tile:hover{border-color:#3c8dbc;text-decoration:none;color:inherit}
.ga-tile .ga-label{font-size:12px;color:#777}
.ga-tile .ga-value{font-size:22px;font-weight:600;line-height:1.3}
.ga-tile.warn .ga-value{color:#c0392b}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-building-o" aria-hidden="true"></i> {{ $G::trans('title') }}</h3>
        <div class="box-tools pull-right">
            @foreach($apps as $app)
            <a class="btn btn-sm btn-default" href="{{ $app['url'] }}"><i class="fa {{ $app['icon'] }}" aria-hidden="true"></i> {{ $app['label'] }}</a>
            @endforeach
        </div>
    </div>
    <div class="box-body">
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        @if(count($accessMissing) > 0)
        <div class="callout callout-warning">
            <h4><i class="fa fa-key" aria-hidden="true"></i> {{ $G::trans('access.title') }}</h4>
            <p>{{ $G::trans('access.help', ['groups' => implode('、', $accessMissing)]) }}</p>
            <form method="post" action="{{ $G::url('access') }}" data-exment-confirm="{{ $G::trans('access.confirm', ['groups' => implode('、', $accessMissing)]) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-check" aria-hidden="true"></i> {{ $G::trans('access.button') }}</button>
            </form>
        </div>
        @endif
        @if(!$pack)
        <p class="text-muted">{{ $G::trans('home.no_pack') }}</p>
        @endif

        <div class="ga-tiles">
            @php($tileLabels = ['contracts' => $G::trans('home.tile_contracts'), 'inspections' => $G::trans('home.tile_inspections'), 'filings' => $G::trans('home.tile_filings'), 'maintenance' => $G::trans('home.tile_maintenance')])
            @foreach(['contracts' => 'fa-file-text-o', 'inspections' => 'fa-wrench', 'filings' => 'fa-file-text', 'maintenance' => 'fa-archive'] as $key => $icon)
            @if(is_array($sections[$key]))
            <a class="ga-tile {{ $sections[$key]['late'] > 0 ? 'warn' : '' }}" href="#ga-{{ $key }}">
                <div class="ga-label"><i class="fa {{ $icon }}" aria-hidden="true"></i> {{ str_replace(':days', (string) $sections[$key]['days'], $tileLabels[$key]) }}</div>
                <div class="ga-value">{{ count($sections[$key]['rows']) }}</div>
                <div class="ga-label">{{ $G::trans('home.late_count', ['count' => (string) $sections[$key]['late']]) }}</div>
            </a>
            @endif
            @endforeach
        </div>

        <div class="row">
            @foreach(['contracts', 'inspections', 'filings', 'maintenance'] as $key)
            @if(is_array($sections[$key]))
            <div class="col-md-6" id="ga-{{ $key }}">
                <h4>{{ $sections[$key]['label'] }} <small><a href="{{ $sections[$key]['list_url'] }}">{{ $G::trans('home.all') }}</a></small></h4>
                @if(count($sections[$key]['rows']) === 0)
                <p class="text-muted">{{ $G::trans('home.none', ['days' => (string) $sections[$key]['days']]) }}</p>
                @else
                <table class="table table-condensed">
                    <tbody>
                    @foreach(array_slice($sections[$key]['rows'], 0, 15) as $r)
                    <tr>
                        <td><a href="{{ $r['url'] }}">{{ $r['name'] !== '' ? $r['name'] : '#' . $r['id'] }}</a> <small class="text-muted">{{ $r['sub'] }}</small></td>
                        <td style="white-space:nowrap">{{ substr((string) $r['date'], 0, 10) }}</td>
                        <td style="white-space:nowrap">
                            @if($r['state'] === 'late')<span class="label label-danger">{{ $G::trans('home.late', ['days' => (string) abs($r['days'])]) }}</span>
                            @else<span class="label label-warning">{{ $G::trans('home.soon', ['days' => (string) $r['days']]) }}</span>@endif
                        </td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
            @endif
            @endforeach
        </div>

        @if(count($links) > 0)
        <h4>{{ $G::trans('home.tables') }}</h4>
        <p>
            @foreach($links as $link)
            <a class="btn btn-sm btn-default" href="{{ $link['url'] }}" style="margin:0 4px 4px 0"><i class="fa {{ $link['icon'] }}" aria-hidden="true"></i> {{ $link['label'] }}</a>
            @endforeach
        </p>
        @endif
    </div>
</div>
