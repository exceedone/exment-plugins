@php($A = \App\Plugins\ExmentAttendance\Att::class)
@php($C = \App\Plugins\ExmentAttendance\Calc::class)
<style>
table.att-pl{width:100%;border-collapse:collapse;font-size:13px}
table.att-pl th,table.att-pl td{border:1px solid #e5e7eb;padding:6px 8px;vertical-align:middle}
table.att-pl th{background:#f9fafb;font-weight:600}
table.att-pl input{width:100%;border:1px solid #d1d5db;border-radius:4px;padding:4px 6px}
table.att-pl input.num{text-align:right}
.att-pl-help{color:#6b7280;margin:0 0 12px}
</style>
<div class="box">
    <div class="box-body">
        @include($A::view('_tabs'), ['active' => 'places'])
        @if($flash)<div class="alert alert-success" role="status">{{ $flash }}</div>@endif
        @if($flashError)<div class="alert alert-danger" role="alert">{{ $flashError }}</div>@endif
        <p class="att-pl-help">{{ $A::trans('pl.help') }}</p>

        <table class="att-pl">
            <thead><tr>
                <th style="width:20%">{{ $A::trans('pl.name') }}</th><th style="width:15%">{{ $A::trans('pl.lat') }}</th><th style="width:15%">{{ $A::trans('pl.lng') }}</th>
                <th style="width:10%">{{ $A::trans('pl.radius') }}</th><th>{{ $A::trans('pl.note') }}</th><th style="width:210px"></th>
            </tr></thead>
            <tbody>
            @foreach($places as $p)
                <tr>
                    <td><input form="pl-{{ $p['id'] }}" name="name" value="{{ $p['name'] }}" required maxlength="50" aria-label="{{ $A::trans('pl.name') }}"></td>
                    <td><input form="pl-{{ $p['id'] }}" name="lat" class="num" value="{{ $p['lat'] }}" required aria-label="{{ $A::trans('pl.lat') }}"></td>
                    <td><input form="pl-{{ $p['id'] }}" name="lng" class="num" value="{{ $p['lng'] }}" required aria-label="{{ $A::trans('pl.lng') }}"></td>
                    <td><input form="pl-{{ $p['id'] }}" name="radius" class="num" type="number" min="10" max="10000" value="{{ $p['radius'] }}" required aria-label="{{ $A::trans('pl.radius') }}"></td>
                    <td><input form="pl-{{ $p['id'] }}" name="note" value="{{ $p['note'] }}" maxlength="200" aria-label="{{ $A::trans('pl.note') }}"></td>
                    <td style="white-space:nowrap">
                        <form id="pl-{{ $p['id'] }}" method="post" action="{{ $A::url('places') }}" style="display:inline">@csrf<input type="hidden" name="id" value="{{ $p['id'] }}"><button class="btn btn-primary btn-sm">{{ $A::trans('pl.update') }}</button></form>
                        <form method="post" action="{{ $A::url('places/delete') }}" style="display:inline" data-confirm="{{ $A::trans('pl.delete_confirm', ['name' => $p['name']]) }}" onsubmit="return confirm(this.dataset.confirm)">@csrf<input type="hidden" name="id" value="{{ $p['id'] }}"><button class="btn btn-danger btn-sm">{{ $A::trans('pl.delete') }}</button></form>
                    </td>
                </tr>
            @endforeach
            <tr style="background:#f0f9ff">
                <td><input form="pl-new" name="name" value="{{ $old['name'] ?? '' }}" required maxlength="50" placeholder="{{ $A::trans('pl.name_ph') }}" aria-label="{{ $A::trans('pl.name') }}"></td>
                <td><input form="pl-new" name="lat" id="pl-new-lat" class="num" value="{{ $old['lat'] ?? '' }}" required placeholder="35.6812362" aria-label="{{ $A::trans('pl.lat') }}"></td>
                <td><input form="pl-new" name="lng" id="pl-new-lng" class="num" value="{{ $old['lng'] ?? '' }}" required placeholder="139.7671248" aria-label="{{ $A::trans('pl.lng') }}"></td>
                <td><input form="pl-new" name="radius" class="num" type="number" min="10" max="10000" value="{{ $old['radius'] ?? 200 }}" required aria-label="{{ $A::trans('pl.radius') }}"></td>
                <td><input form="pl-new" name="note" value="{{ $old['note'] ?? '' }}" maxlength="200" aria-label="{{ $A::trans('pl.note') }}"></td>
                <td style="white-space:nowrap">
                    <form id="pl-new" method="post" action="{{ $A::url('places') }}" style="display:inline">@csrf<button class="btn btn-success btn-sm"><i class="fa fa-plus" aria-hidden="true"></i> {{ $A::trans('pl.add') }}</button></form>
                    <button type="button" class="btn btn-default btn-sm" id="pl-here">{{ $A::trans('pl.here') }}</button>
                </td>
            </tr>
            </tbody>
        </table>
        <p class="att-pl-help" style="margin-top:10px">{{ $A::trans('pl.help2') }}</p>
    </div>
</div>
<script>
(function () {
    var b = document.getElementById('pl-here');
    if (!b) { return; }
    b.addEventListener('click', function () {
        if (!navigator.geolocation) { alert(@json($A::trans('m_place_ng'))); return; }
        b.disabled = true;
        navigator.geolocation.getCurrentPosition(function (p) {
            document.getElementById('pl-new-lat').value = p.coords.latitude.toFixed(7);
            document.getElementById('pl-new-lng').value = p.coords.longitude.toFixed(7);
            b.disabled = false;
        }, function () { b.disabled = false; alert(@json($A::trans('m_place_ng'))); }, {enableHighAccuracy: true, timeout: 10000});
    });
})();
</script>
