@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
@php($n = function ($v) { return number_format((float) $v); })
@php($q = function (array $change) use ($scope, $period, $probability) { return '?' . http_build_query(array_merge(['scope' => $scope, 'period' => $period, 'probability' => $probability], $change)); })
<style>
.crm-board{display:flex;gap:10px;overflow-x:auto;padding-bottom:8px}
.crm-col{flex:1 0 220px;min-width:220px;background:#f4f6f8;border-radius:6px;padding:8px;display:flex;flex-direction:column}
.crm-col.over{outline:2px dashed #3c8dbc}
.crm-col h4{font-size:14px;margin:0 0 2px;font-weight:600}
.crm-col .crm-sum{font-size:12px;color:#666;margin-bottom:8px}
.crm-card{background:#fff;border:1px solid #e1e4e8;border-radius:5px;padding:8px;margin-bottom:6px;font-size:12px}
.crm-card[draggable=true]{cursor:grab}
.crm-card .crm-name{font-weight:600;font-size:13px;display:block;margin-bottom:2px}
.crm-card .crm-meta{color:#666}
.crm-card .crm-late{color:#c0392b}
.crm-dialog{position:fixed;inset:0;background:rgba(0,0,0,.35);display:none;align-items:center;justify-content:center;z-index:2000}
.crm-dialog.open{display:flex}
.crm-dialog form{background:#fff;border-radius:6px;padding:16px;width:min(360px,92vw)}
@media (max-width:767px){.crm-board{flex-direction:column}.crm-col{min-width:0}}
</style>
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-columns" aria-hidden="true"></i> {{ $Crm::trans('pipeline.title') }}</h3>
        <div class="box-tools pull-right"><a class="btn btn-sm btn-default" href="{{ $Crm::url() }}"><i class="fa fa-home" aria-hidden="true"></i> {{ $Crm::trans('pipeline.home') }}</a></div>
    </div>
    <div class="box-body">
        <div class="clearfix" style="margin-bottom:10px">
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('home.scope') }}">
                @foreach(\App\Plugins\ExmentCRM\Metrics::SCOPES as $s)
                <a class="btn btn-sm {{ $scope === $s ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['scope' => $s]) }}">{{ $Crm::trans('home.scope_' . $s) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('pipeline.period') }}" style="margin-left:8px">
                @foreach(\App\Plugins\ExmentCRM\Pipeline::PERIODS as $p)
                <a class="btn btn-sm {{ $period === $p ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['period' => $p]) }}">{{ $Crm::trans('pipeline.period_' . $p) }}</a>
                @endforeach
            </div>
            <div class="btn-group" role="group" aria-label="{{ $Crm::trans('pipeline.probability') }}" style="margin-left:8px">
                <a class="btn btn-sm {{ $probability === '' ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['probability' => '']) }}">{{ $Crm::trans('pipeline.probability_any') }}</a>
                @foreach(\App\Plugins\ExmentCRM\Pipeline::PROBABILITIES as $p)
                <a class="btn btn-sm {{ $probability === $p ? 'btn-primary' : 'btn-default' }}" href="{{ $Crm::url('pipeline') }}{{ $q(['probability' => $p]) }}">{{ $probabilityLabels[$p] ?? strtoupper($p) }}</a>
                @endforeach
            </div>
        </div>
        <p class="text-muted" style="font-size:12px">{{ $Crm::trans('pipeline.lead') }}
            @if($workflow) {{ $Crm::trans('pipeline.workflow_note') }} @endif
            @if(!$canEdit) {{ $Crm::trans('pipeline.read_only') }} @endif</p>
        <p id="crm-message" class="text-danger" role="alert" style="display:none"></p>

        <div class="crm-board">
            @foreach($columns as $column)
            <div class="crm-col" data-stage="{{ $column['stage'] }}" aria-label="{{ $stageLabels[$column['stage']] ?? $column['stage'] }}">
                <h4>{{ $stageLabels[$column['stage']] ?? $column['stage'] }} <span class="badge">{{ $column['count'] }}</span></h4>
                <div class="crm-sum">{{ $Crm::trans('pipeline.sum', ['amount' => $n($column['sum'])]) }}</div>
                @foreach($column['cards'] as $deal)
                @php($late = !empty($deal['next_action_date']) && \App\Plugins\ExmentCRM\Metrics::day($deal['next_action_date']) < $today && \App\Plugins\ExmentCRM\Metrics::isOpen($deal))
                <div class="crm-card" @if($canEdit) draggable="true" @endif data-id="{{ $deal['id'] }}" data-amount="{{ $deal['amount'] }}">
                    <a class="crm-name" href="{{ admin_url('data/sales_deal/' . $deal['id']) }}">{{ $deal['name'] !== '' ? $deal['name'] : '#' . $deal['id'] }}</a>
                    @if($deal['customer_name'] !== '')<div class="crm-meta"><i class="fa fa-building-o" aria-hidden="true"></i> {{ $deal['customer_name'] }}</div>@endif
                    <div class="crm-meta">{{ $n($deal['amount']) }}
                        @if(!empty($deal['probability'])) · {{ $probabilityLabels[strtolower((string) $deal['probability'])] ?? $deal['probability'] }} @endif</div>
                    @if($column['stage'] === 'won')
                    <div class="crm-meta">{{ $Crm::trans('pipeline.won_on', ['date' => $deal['won_date'] ?? '—']) }}</div>
                    @elseif(!empty($deal['expected_date']))
                    <div class="crm-meta">{{ $Crm::trans('pipeline.expected', ['date' => $deal['expected_date']]) }}</div>
                    @endif
                    @if(!empty($deal['next_action_date']) && $column['stage'] !== 'won' && $column['stage'] !== 'lost')
                    <div class="crm-meta {{ $late ? 'crm-late' : '' }}">{{ $Crm::trans('pipeline.next', ['date' => $deal['next_action_date']]) }}</div>
                    @endif
                    @if($deal['owner_name'] !== '')<div class="crm-meta"><i class="fa fa-user-o" aria-hidden="true"></i> {{ $deal['owner_name'] }}</div>@endif
                    @if($canEdit)
                    <label class="sr-only" for="crm-move-{{ $deal['id'] }}">{{ $Crm::trans('pipeline.move_to') }}</label>
                    <select id="crm-move-{{ $deal['id'] }}" class="crm-move input-sm form-control" style="margin-top:4px;height:26px;padding:2px 4px">
                        <option value="">{{ $Crm::trans('pipeline.move_to') }}</option>
                        @foreach(\App\Plugins\ExmentCRM\Pipeline::STAGES as $stage)
                        @if($stage !== $column['stage'])<option value="{{ $stage }}">{{ $stageLabels[$stage] ?? $stage }}</option>@endif
                        @endforeach
                    </select>
                    @endif
                </div>
                @endforeach
            </div>
            @endforeach
        </div>
    </div>
</div>

<div class="crm-dialog" id="crm-won" role="dialog" aria-modal="true" aria-labelledby="crm-won-title">
    <form>
        <h4 id="crm-won-title">{{ $Crm::trans('pipeline.won_title') }}</h4>
        <div class="form-group"><label for="crm-won-date">{{ $Crm::trans('pipeline.won_date') }}</label><input type="date" class="form-control" id="crm-won-date" value="{{ $today }}" required></div>
        <div class="form-group"><label for="crm-won-amount">{{ $Crm::trans('pipeline.amount') }}</label><input type="number" min="0" step="1" class="form-control" id="crm-won-amount"></div>
        <button type="submit" class="btn btn-primary">{{ $Crm::trans('pipeline.save') }}</button>
        <button type="button" class="btn btn-default crm-cancel">{{ $Crm::trans('pipeline.cancel') }}</button>
    </form>
</div>
<div class="crm-dialog" id="crm-lost" role="dialog" aria-modal="true" aria-labelledby="crm-lost-title">
    <form>
        <h4 id="crm-lost-title">{{ $Crm::trans('pipeline.lost_title') }}</h4>
        <div class="form-group"><label for="crm-lost-reason">{{ $Crm::trans('pipeline.lost_reason') }}</label>
            <select class="form-control" id="crm-lost-reason">
                <option value=""></option>
                @foreach($lostLabels as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
            </select></div>
        <button type="submit" class="btn btn-primary">{{ $Crm::trans('pipeline.save') }}</button>
        <button type="button" class="btn btn-default crm-cancel">{{ $Crm::trans('pipeline.cancel') }}</button>
    </form>
</div>

<script>
(function () {
    var url = @json($Crm::url('pipeline/move'));
    var token = @json(csrf_token());
    var failed = @json($Crm::trans('pipeline.error_network'));
    var message = document.getElementById('crm-message');
    var dragged = null;

    function show(text) { message.textContent = text; message.style.display = text ? '' : 'none'; }

    function send(id, stage, extra) {
        var body = new URLSearchParams(Object.assign({ id: id, stage: stage, _token: token }, extra || {}));
        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: body })
            .then(function (r) { return r.json().catch(function () { return { ok: false, message: failed }; }); })
            .then(function (json) {
                if (json && json.ok) { window.location.reload(); return; }
                show((json && json.message) || failed);
            })
            .catch(function () { show(failed); });
    }

    function ask(dialogId, onSubmit) {
        var dialog = document.getElementById(dialogId);
        var form = dialog.querySelector('form');
        dialog.classList.add('open');
        var first = form.querySelector('input,select');
        if (first) { first.focus(); }
        function close() { dialog.classList.remove('open'); form.onsubmit = null; }
        form.querySelector('.crm-cancel').onclick = close;
        dialog.onkeydown = function (e) { if (e.key === 'Escape') { close(); } };
        form.onsubmit = function (e) { e.preventDefault(); close(); onSubmit(); };
    }

    function move(card, stage) {
        var id = card.getAttribute('data-id');
        show('');
        if (stage === 'won') {
            document.getElementById('crm-won-amount').value = card.getAttribute('data-amount') || '';
            ask('crm-won', function () {
                send(id, stage, { won_date: document.getElementById('crm-won-date').value, amount: document.getElementById('crm-won-amount').value });
            });
        } else if (stage === 'lost') {
            document.getElementById('crm-lost-reason').value = '';
            ask('crm-lost', function () { send(id, stage, { lost_reason: document.getElementById('crm-lost-reason').value }); });
        } else {
            send(id, stage);
        }
    }

    document.querySelectorAll('.crm-card[draggable=true]').forEach(function (card) {
        card.addEventListener('dragstart', function (e) { dragged = card; e.dataTransfer.setData('text/plain', card.getAttribute('data-id')); });
        card.addEventListener('dragend', function () { dragged = null; });
    });
    document.querySelectorAll('.crm-col').forEach(function (col) {
        col.addEventListener('dragover', function (e) { if (dragged) { e.preventDefault(); col.classList.add('over'); } });
        col.addEventListener('dragleave', function () { col.classList.remove('over'); });
        col.addEventListener('drop', function (e) {
            e.preventDefault();
            col.classList.remove('over');
            if (dragged && dragged.closest('.crm-col') !== col) { move(dragged, col.getAttribute('data-stage')); }
        });
    });
    // without a mouse (a phone, the keyboard): the list on each card
    document.querySelectorAll('.crm-move').forEach(function (select) {
        select.addEventListener('change', function () {
            if (select.value) { move(select.closest('.crm-card'), select.value); select.value = ''; }
        });
    });
})();
</script>
