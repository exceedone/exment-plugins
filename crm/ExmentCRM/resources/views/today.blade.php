@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($t = $today)
@php($time = function ($at) { return substr((string) $at, 11, 5); })
@php($dealLink = function ($id) use ($Crm, $t) { return isset($id) && $id !== '' ? $Crm::url('deal', (string) $id) : null; })
<style>
.crm-today h4{margin-top:18px}
.crm-today .list-group-item{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.crm-today .crm-when{min-width:52px;color:#555;font-variant-numeric:tabular-nums}
.crm-today .crm-what{flex:1 1 240px}
.crm-today .crm-late{color:#c0392b}
.crm-today .crm-actions{display:flex;gap:4px}
.crm-today .crm-actions form{display:inline}
.crm-today .crm-done{color:#888;text-decoration:line-through}
</style>
<div class="box box-default crm-today">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-calendar-check-o" aria-hidden="true"></i> {{ $Crm::trans('today.title') }} <small>{{ $t['today'] }}</small></h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $Crm::url('pipeline') }}"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $Crm::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $Crm::trans('pipeline.home') }}</a>
        </div>
    </div>
    <div class="box-body">
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.scope') }}">
            @foreach(['mine', 'team'] as $s)
            <a class="btn btn-sm {{ $t['scope'] === $s ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('today') }}?scope={{ $s }}">{{ $Crm::trans('home.scope_' . $s) }}</a>
            @endforeach
        </div>

        <div class="row">
            <div class="col-md-6">
                <h4>{{ $Crm::trans('today.planned', ['count' => count($t['planned'])]) }}</h4>
                @if(count($t['planned']) === 0)<p class="text-muted">{{ $Crm::trans('today.planned_none') }}</p>@endif
                <div class="list-group">
                    @foreach($t['planned'] as $a)
                    <div class="list-group-item">
                        <span class="crm-when">{{ $time($a['activity_at']) }}</span>
                        <span class="crm-what">
                            <a href="{{ admin_url('data/sales_activity/' . $a['id']) }}">{{ $a['subject'] !== '' ? $a['subject'] : '#' . $a['id'] }}</a>
                            @if($dealLink($a['deal']))<br><a class="text-muted" style="font-size:12px" href="{{ $dealLink($a['deal']) }}">{{ $t['deal_names'][(string) $a['deal']] ?? $Crm::trans('today.deal') }}</a>@endif
                            @if($t['scope'] === 'team')<span class="text-muted" style="font-size:12px"> · {{ $t['owner_names'][(string) $a['owner']] ?? '' }}</span>@endif
                        </span>
                        @if($t['can_done'])
                        <span class="crm-actions">
                            <form method="post" action="{{ $Crm::url('today', 'activity', (string) $a['id'], 'done') }}?scope={{ $t['scope'] }}">@csrf
                                <button type="submit" class="btn btn-xs btn-success"><i class="fa fa-check" aria-hidden="true"></i> {{ $Crm::trans('today.done') }}</button>
                            </form>
                        </span>
                        @endif
                    </div>
                    @endforeach
                    @foreach($t['done'] as $a)
                    <div class="list-group-item">
                        <span class="crm-when">{{ $time($a['activity_at']) }}</span>
                        <span class="crm-what crm-done"><a href="{{ admin_url('data/sales_activity/' . $a['id']) }}" style="color:inherit">{{ $a['subject'] !== '' ? $a['subject'] : '#' . $a['id'] }}</a></span>
                        <span class="label label-default">{{ $Crm::trans('today.done_label') }}</span>
                    </div>
                    @endforeach
                </div>

                <h4>{{ $Crm::trans('today.upcoming', ['days' => \App\Plugins\ExmentCRM\Today::DAYS]) }}</h4>
                @if(count($t['upcoming']) === 0)<p class="text-muted">{{ $Crm::trans('today.upcoming_none') }}</p>@endif
                <div class="list-group">
                    @foreach($t['upcoming'] as $a)
                    <div class="list-group-item">
                        <span class="crm-when">{{ substr((string) $a['activity_at'], 5, 5) }} {{ $time($a['activity_at']) }}</span>
                        <span class="crm-what"><a href="{{ admin_url('data/sales_activity/' . $a['id']) }}">{{ $a['subject'] !== '' ? $a['subject'] : '#' . $a['id'] }}</a>
                            @if($dealLink($a['deal']))<br><a class="text-muted" style="font-size:12px" href="{{ $dealLink($a['deal']) }}">{{ $t['deal_names'][(string) $a['deal']] ?? $Crm::trans('today.deal') }}</a>@endif</span>
                    </div>
                    @endforeach
                </div>
            </div>

            <div class="col-md-6">
                @php($follow = array_merge(array_map(function ($d) { return $d + ['late' => true]; }, $t['overdue']), array_map(function ($d) { return $d + ['late' => false]; }, $t['due_today'])))
                <h4>{{ $Crm::trans('today.follow', ['count' => count($follow)]) }}</h4>
                @if(count($follow) === 0)<p class="text-muted">{{ $Crm::trans('today.follow_none') }}</p>@endif
                <div class="list-group">
                    @foreach($follow as $d)
                    <div class="list-group-item">
                        <span class="crm-when {{ $d['late'] ? 'crm-late' : '' }}">{{ substr($d['next_action_date'], 5) }}</span>
                        <span class="crm-what"><a href="{{ $Crm::url('deal', (string) $d['id']) }}">{{ $d['name'] !== '' ? $d['name'] : '#' . $d['id'] }}</a>
                            @if($d['late'])<span class="crm-late" style="font-size:12px"> {{ $Crm::trans('today.late') }}</span>@endif</span>
                        @if($t['can_postpone'])
                        <span class="crm-actions">
                            @foreach(\App\Plugins\ExmentCRM\Today::POSTPONES as $choice)
                            <form method="post" action="{{ $Crm::url('today', 'deal', (string) $d['id'], 'postpone') }}?scope={{ $t['scope'] }}">@csrf
                                <input type="hidden" name="to" value="{{ $choice }}">
                                <button type="submit" class="btn btn-xs btn-default" title="{{ $Crm::trans('today.postpone_help') }}">{{ $Crm::trans('today.postpone_' . $choice) }}</button>
                            </form>
                            @endforeach
                        </span>
                        @endif
                    </div>
                    @endforeach
                </div>

                <h4>{{ $Crm::trans('today.no_next', ['count' => count($t['no_next']) + $t['no_next_more']]) }}</h4>
                @if(count($t['no_next']) === 0)<p class="text-muted">{{ $Crm::trans('today.no_next_none') }}</p>@endif
                <div class="list-group">
                    @foreach($t['no_next'] as $d)
                    <div class="list-group-item">
                        <span class="crm-what"><a href="{{ $Crm::url('deal', (string) $d['id']) }}">{{ $d['name'] !== '' ? $d['name'] : '#' . $d['id'] }}</a>
                            @if(\App\Plugins\ExmentCRM\Metrics::day($d['expected_date']))<span class="text-muted" style="font-size:12px"> {{ $Crm::trans('today.expected', ['date' => \App\Plugins\ExmentCRM\Metrics::day($d['expected_date'])]) }}</span>@endif</span>
                        @if($t['can_postpone'])
                        <span class="crm-actions">
                            <form method="post" action="{{ $Crm::url('today', 'deal', (string) $d['id'], 'postpone') }}?scope={{ $t['scope'] }}">@csrf
                                <input type="hidden" name="to" value="tomorrow">
                                <button type="submit" class="btn btn-xs btn-default">{{ $Crm::trans('today.set_tomorrow') }}</button>
                            </form>
                        </span>
                        @endif
                    </div>
                    @endforeach
                </div>
                @if($t['no_next_more'] > 0)<p class="text-muted" style="font-size:12px">{{ $Crm::trans('today.no_next_more', ['count' => $t['no_next_more']]) }}</p>@endif
            </div>
        </div>
        <p class="text-muted" style="font-size:12px">{{ $Crm::trans('today.note') }}</p>
    </div>
</div>
