@php($Crm = \App\Plugins\ExmentCRM\Crm::class)
{{-- the dialogs of a move to won or lost, and the script that moves a deal: .crm-card[data-id] with a select .crm-move (and draggable cards on the pipeline) --}}
<style>
.crm-dialog{position:fixed;inset:0;background:rgba(0,0,0,.35);display:none;align-items:center;justify-content:center;z-index:2000}
.crm-dialog.open{display:flex}
.crm-dialog form{background:#fff;border-radius:6px;padding:16px;width:min(360px,92vw)}
</style>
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
