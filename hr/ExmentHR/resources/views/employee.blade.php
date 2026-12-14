@php($H = \App\Plugins\ExmentHR\HR::class)
@php($e = $employee)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-id-card-o" aria-hidden="true"></i> {{ ($e['name'] ?? '') !== '' ? $e['name'] : '#' . $e['id'] }}</h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ $H::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $H::trans('home.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        <dl class="dl-horizontal">
            <dt>{{ $H::trans('field.department') }}</dt><dd>{{ ($e['department_name'] ?? '') !== '' ? $e['department_name'] : '—' }}</dd>
            <dt>{{ $H::trans('field.position') }}</dt><dd>{{ ($e['position'] ?? '') !== '' ? $e['position'] : '—' }}</dd>
            <dt>{{ $H::trans('field.extension') }}</dt><dd>{{ ($e['extension'] ?? '') !== '' ? $e['extension'] : '—' }}</dd>
            <dt>{{ $H::trans('field.work_location') }}</dt><dd>{{ ($e['work_location'] ?? '') !== '' ? $e['work_location'] : '—' }}</dd>
            @if($full)
            <dt>{{ $H::trans('field.employee_no') }}</dt><dd>{{ ($e['employee_no'] ?? '') !== '' ? $e['employee_no'] : '—' }}</dd>
            <dt>{{ $H::trans('field.employment_type') }}</dt><dd>{{ $type_labels[$e['employment_type'] ?? ''] ?? (($e['employment_type'] ?? '') ?: '—') }}</dd>
            <dt>{{ $H::trans('field.join_date') }}</dt><dd>{{ ($e['join_date'] ?? '') ?: '—' }}</dd>
            <dt>{{ $H::trans('field.status') }}</dt><dd>{{ $status_labels[$e['status'] ?? ''] ?? (($e['status'] ?? '') ?: '—') }}</dd>
            <dt>{{ $H::trans('field.manager') }}</dt><dd>{{ ($e['manager_name'] ?? '') !== '' ? $e['manager_name'] : '—' }}</dd>
            <dt>{{ $H::trans('field.note') }}</dt><dd style="white-space:pre-wrap">{{ ($e['note'] ?? '') ?: '—' }}</dd>
            @endif
        </dl>
        @if($full)
        <p class="text-muted" style="font-size:12px"><i class="fa fa-lock" aria-hidden="true"></i> {{ $H::trans('employee.personal_help') }}</p>
        <h4>{{ $H::trans('employee.procedures') }}</h4>
        @if(count($procedures) === 0)
        <p class="text-muted">{{ $H::trans('employee.procedures_none') }}</p>
        @else
        <ul class="list-unstyled">
            @foreach($procedures as $p)
            <li><a href="{{ $p['url'] }}">{{ $p['title'] !== '' ? $p['title'] : '—' }}</a> <span class="text-muted">{{ $procedure_type_labels[$p['type']] ?? $p['type'] }} · {{ $p['date'] }} · {{ $procedure_status_labels[$p['status']] ?? $p['status'] }}</span></li>
            @endforeach
        </ul>
        @endif
        @endif
    </div>
</div>
