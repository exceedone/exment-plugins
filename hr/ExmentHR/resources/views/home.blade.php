@php($H = \App\Plugins\ExmentHR\HR::class)
@php($accessMissing = \App\Plugins\ExmentHR\Access::offer() ? \App\Plugins\ExmentHR\Access::missing() : [])
@php($isAdmin = \Exment::user() !== null && \Exment::user()->isAdministrator())
<style>
.hr-cards{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px}
.hr-card{display:flex;gap:10px;align-items:center;border:1px solid #e3e3e3;border-radius:6px;padding:8px 10px;background:#fff;color:inherit;min-width:240px;flex:0 1 300px}
.hr-card:hover{border-color:#3c8dbc;text-decoration:none;color:inherit}
.hr-avatar{width:36px;height:36px;border-radius:50%;background:#3c8dbc;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:600;flex:none}
.hr-name{display:block;font-weight:600}
.hr-sub{display:block;font-size:12px;color:#777}
.hr-tiles{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:12px}
.hr-tile{flex:1 1 140px;min-width:130px;border:1px solid #e3e3e3;border-radius:6px;padding:10px 12px;background:#fff}
.hr-tile .hr-label{font-size:12px;color:#777}
.hr-tile .hr-value{font-size:22px;font-weight:600;line-height:1.3}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-id-card-o" aria-hidden="true"></i> {{ $H::trans('title') }}</h3>
    </div>
    <div class="box-body">
        @if(!empty($flash))<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if(!empty($flashError))<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        @if(count($accessMissing) > 0)
        <div class="callout callout-warning">
            <h4><i class="fa fa-key" aria-hidden="true"></i> {{ $H::trans('access.title') }}</h4>
            <p>{{ $H::trans('access.help', ['groups' => implode('、', $accessMissing)]) }}</p>
            <form method="post" action="{{ $H::url('access') }}" data-exment-confirm="{{ $H::trans('access.confirm', ['groups' => implode('、', $accessMissing)]) }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-check" aria-hidden="true"></i> {{ $H::trans('access.button') }}</button>
            </form>
        </div>
        @endif
        @if($isAdmin && !$manager_column)
        <div class="callout callout-info">
            <h4><i class="fa fa-sitemap" aria-hidden="true"></i> {{ $H::trans('manager.title') }}</h4>
            <p>{{ $H::trans('manager.help') }}</p>
            <form method="post" action="{{ $H::url('manager') }}" data-exment-confirm="{{ $H::trans('manager.confirm') }}">
                @csrf
                <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-plus" aria-hidden="true"></i> {{ $H::trans('manager.add') }}</button>
            </form>
        </div>
        @endif

        @if(is_array($admin))
        <div class="hr-tiles">
            @foreach(['active' => $H::trans('admin.status_active'), 'leave' => $H::trans('admin.status_leave'), 'retired' => $H::trans('admin.status_retired')] as $status => $label)
            <div class="hr-tile"><div class="hr-label">{{ $label }}</div><div class="hr-value">{{ $admin['by_status'][$status] ?? 0 }}</div></div>
            @endforeach
            <div class="hr-tile"><div class="hr-label">{{ $H::trans('admin.joins') }}</div><div class="hr-value">{{ $admin['joins'] }}</div></div>
            <div class="hr-tile"><div class="hr-label">{{ $H::trans('admin.leaves') }}</div><div class="hr-value">{{ $admin['leaves'] }}</div></div>
        </div>
        @endif

        <div class="row">
            <div class="col-md-7">
                <h4>{{ $H::trans('directory.title') }}</h4>
                <form method="get" action="{{ $H::url() }}" class="form-inline" role="search" style="margin-bottom:8px">
                    <label class="sr-only" for="hr-q">{{ $H::trans('directory.search') }}</label>
                    <input class="form-control input-sm" type="search" id="hr-q" name="q" value="{{ $q }}" maxlength="50" placeholder="{{ $H::trans('directory.search') }}" style="min-width:220px">
                    <label class="sr-only" for="hr-dep">{{ $H::trans('directory.department') }}</label>
                    <select class="form-control input-sm" id="hr-dep" name="department" title="{{ $H::trans('directory.department') }}">
                        <option value="">{{ $H::trans('directory.all_departments') }}</option>
                        @foreach($departments as $id => $name)
                        <option value="{{ $id }}" @if((string) $id === $department) selected @endif>{{ $name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search" aria-hidden="true"></i> {{ $H::trans('directory.button') }}</button>
                </form>
                <p class="text-muted" style="font-size:12px">{{ $H::trans('directory.help', ['count' => (string) $limit]) }}</p>
                @if(is_array($found))
                @if(count($found) === 0)
                <p class="text-muted">{{ $H::trans('directory.none') }}</p>
                @else
                <div class="hr-cards">
                    @foreach($found as $e)
                    @include($H::view('_card'), ['e' => $e])
                    @endforeach
                </div>
                @if(count($found) >= $limit)
                <p class="text-muted">{{ $H::trans('directory.more', ['count' => (string) $limit]) }}</p>
                @endif
                @endif
                @endif

                @if(is_array($admin))
                <h4>{{ $H::trans('admin.procedures') }}</h4>
                @if(count($admin['procedures']) === 0)
                <p class="text-muted">{{ $H::trans('admin.procedures_none') }}</p>
                @else
                <table class="table table-condensed">
                    <thead><tr><th>{{ $H::trans('admin.procedure') }}</th><th>{{ $H::trans('admin.date') }}</th><th>{{ $H::trans('admin.status') }}</th><th>{{ $H::trans('admin.progress') }}</th></tr></thead>
                    <tbody>
                    @foreach($admin['procedures'] as $p)
                    <tr>
                        <td><a href="{{ $p['url'] }}">{{ $p['title'] !== '' ? $p['title'] : '#' . $p['id'] }}</a> <small class="text-muted">{{ $admin['type_labels'][$p['type']] ?? $p['type'] }}{{ $p['person'] !== '' ? ' · ' . $p['person'] : '' }}</small></td>
                        <td>{{ $p['date'] }}</td>
                        <td>{{ $admin['status_labels'][$p['status']] ?? $p['status'] }}</td>
                        <td style="min-width:140px">
                            <div class="progress" style="margin:0;height:12px"><div class="progress-bar progress-bar-success" style="width:{{ $p['progress']['rate'] }}%"></div></div>
                            <small class="text-muted">{{ $p['progress']['done'] }} / {{ $p['progress']['total'] }}</small>
                        </td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
                @endif
            </div>
            <div class="col-md-5">
                <h4>{{ $H::trans('home.me') }}</h4>
                @if(is_array($me))
                <div class="hr-cards">@include($H::view('_card'), ['e' => $me])</div>
                @else
                <p class="text-muted">{{ $H::trans('home.me_none') }}</p>
                @endif

                @if(count($reports) > 0)
                <h4>{{ $H::trans('home.reports') }}</h4>
                <div class="hr-cards">
                    @foreach($reports as $e)
                    @include($H::view('_card'), ['e' => $e])
                    @endforeach
                </div>
                @endif

                <h4>{{ $H::trans('home.tasks') }}</h4>
                @if(count($tasks) === 0)
                <p class="text-muted">{{ $H::trans('home.tasks_none') }}</p>
                @else
                <ul class="list-unstyled">
                    @foreach($tasks as $t)
                    <li style="margin-bottom:4px"><a href="{{ $t['url'] }}">{{ $t['task'] !== '' ? $t['task'] : '#' . $t['id'] }}</a>
                        <span class="text-muted">{{ $t['due_date'] }}</span>
                        @if($t['late'])<span class="label label-danger">{{ $H::trans('home.late') }}</span>@endif</li>
                    @endforeach
                </ul>
                @endif
            </div>
        </div>
    </div>
</div>
