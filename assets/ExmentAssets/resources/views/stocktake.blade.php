@php($A = \App\Plugins\ExmentAssets\Assets::class)
@php($p = $progress)
<div class="box box-default">
    <div class="box-header with-border">
        <h3 class="box-title"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $stocktake['name'] !== '' ? $stocktake['name'] : '#' . $stocktake['id'] }} <small>{{ $stocktake['date'] }}</small></h3>
        <div class="box-tools pull-right">
            <a class="btn btn-sm btn-default" href="{{ admin_url('data/asset_stocktake/' . $stocktake['id']) }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ $A::trans('asset.open_data') }}</a>
            <a class="btn btn-sm btn-default" href="{{ $A::url('stocktake') }}"><i class="fa fa-list" aria-hidden="true"></i> {{ $A::trans('stocktake.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        @include($A::view('_flash'))
        <div class="progress" style="height:18px;margin-bottom:4px" role="progressbar" aria-valuenow="{{ $p['rate'] }}" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar progress-bar-success" style="width:{{ $p['rate'] }}%">{{ $p['rate'] }}%</div>
        </div>
        <p>
            {{ $A::trans('stocktake.done_of', ['done' => (string) $p['done'], 'total' => (string) $p['total']]) }}
            @foreach($p['by_result'] as $result => $count)
            · {{ $result_labels[$result] ?? $result }} {{ $count }}
            @endforeach
        </p>

        @if($can_write)
        <form method="post" action="{{ $A::url('stocktake', (string) $stocktake['id'], 'record') }}" class="form-inline" style="margin-bottom:12px" id="ast-scan-form">
            @csrf
            <input type="hidden" name="back" value="stocktake">
            <label class="sr-only" for="ast-code">{{ $A::trans('stocktake.code') }}</label>
            <input class="form-control" type="text" id="ast-code" name="code" maxlength="500" required autofocus autocomplete="off" placeholder="{{ $A::trans('stocktake.code') }}" style="min-width:280px">
            <label class="sr-only" for="ast-result">{{ $A::trans('stocktake.result') }}</label>
            <select class="form-control" id="ast-result" name="result" title="{{ $A::trans('stocktake.result') }}">
                @foreach($result_labels as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
            <label class="sr-only" for="ast-loc">{{ $A::trans('stocktake.location_found') }}</label>
            <input class="form-control" type="text" id="ast-loc" name="location_found" maxlength="200" placeholder="{{ $A::trans('stocktake.location_found') }}">
            <button type="submit" class="btn btn-primary"><i class="fa fa-check" aria-hidden="true"></i> {{ $A::trans('stocktake.record') }}</button>
            <button type="button" class="btn btn-default" id="ast-camera" hidden><i class="fa fa-camera" aria-hidden="true"></i> {{ $A::trans('stocktake.camera') }}</button>
        </form>
        <p class="help-block" style="margin-top:-6px">{{ $A::trans('stocktake.code_help') }}</p>
        <video id="ast-video" playsinline muted hidden style="max-width:320px;width:100%;border:1px solid #ddd;border-radius:4px"></video>
        <script>
        (function () {
            var button = document.getElementById('ast-camera');
            if (!button || !('BarcodeDetector' in window) || !navigator.mediaDevices) { return; }
            button.hidden = false;
            button.addEventListener('click', function () {
                var video = document.getElementById('ast-video');
                var detector = new window.BarcodeDetector({formats: ['qr_code', 'code_128', 'code_39', 'ean_13']});
                navigator.mediaDevices.getUserMedia({video: {facingMode: 'environment'}}).then(function (stream) {
                    video.srcObject = stream; video.hidden = false; video.play();
                    var tick = function () {
                        detector.detect(video).then(function (codes) {
                            if (codes.length > 0) {
                                stream.getTracks().forEach(function (t) { t.stop(); });
                                document.getElementById('ast-code').value = codes[0].rawValue;
                                document.getElementById('ast-scan-form').submit();
                                return;
                            }
                            window.requestAnimationFrame(tick);
                        }).catch(function () { window.requestAnimationFrame(tick); });
                    };
                    tick();
                }).catch(function () { button.disabled = true; });
            });
        })();
        </script>
        @endif

        <div class="row">
            <div class="col-md-6">
                <h4>{{ $A::trans('stocktake.left') }} ({{ count($p['left']) }})</h4>
                @if(count($left) === 0)
                <p class="text-muted">{{ $A::trans('stocktake.left_none') }}</p>
                @else
                <table class="table table-condensed">
                    <thead><tr><th>{{ $A::trans('asset.asset_no') }}</th><th>{{ $A::trans('lend.asset') }}</th><th>{{ $A::trans('asset.location') }}</th><th></th></tr></thead>
                    <tbody>
                    @foreach($left as $asset)
                    <tr>
                        <td>{{ $asset['asset_no'] }}</td>
                        <td><a href="{{ $A::url('asset', (string) $asset['id']) }}">{{ $asset['asset_name'] !== '' ? $asset['asset_name'] : '#' . $asset['id'] }}</a></td>
                        <td>{{ $asset['location'] }}</td>
                        <td>@if($can_write)
                            <form method="post" action="{{ $A::url('stocktake', (string) $stocktake['id'], 'record') }}" style="display:inline;margin:0">
                                @csrf
                                <input type="hidden" name="asset" value="{{ $asset['id'] }}">
                                <input type="hidden" name="result" value="found">
                                <button type="submit" class="btn btn-xs btn-success">{{ $result_labels['found'] ?? 'found' }}</button>
                            </form>
                        @endif</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @if($can_write && count($p['left']) > 0)
                <form method="post" action="{{ $A::url('stocktake', (string) $stocktake['id'], 'rest') }}" data-exment-confirm="{{ $A::trans('stocktake.rest_confirm') }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-warning">{{ $A::trans('stocktake.rest') }}</button>
                </form>
                @endif
                @endif
            </div>
            <div class="col-md-6">
                <h4>{{ $A::trans('stocktake.lines') }}</h4>
                @if(count($lines) === 0)
                <p class="text-muted">{{ $A::trans('stocktake.lines_none') }}</p>
                @else
                <table class="table table-condensed">
                    <thead><tr><th>{{ $A::trans('lend.asset') }}</th><th>{{ $A::trans('stocktake.result') }}</th><th>{{ $A::trans('stocktake.location_found') }}</th></tr></thead>
                    <tbody>
                    @foreach($lines as $line)
                    <tr>
                        <td><a href="{{ $A::url('asset', (string) $line['asset']) }}">{{ $line['asset_name'] }}</a> <small class="text-muted">{{ $line['asset_no'] }}</small></td>
                        <td>
                            @if($line['result'] === 'found')<span class="label label-success">
                            @elseif($line['result'] === 'damaged')<span class="label label-warning">
                            @else<span class="label label-danger">@endif{{ $result_labels[$line['result']] ?? $line['result'] }}</span>
                        </td>
                        <td>{{ $line['location_found'] }}</td>
                    </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
        </div>
    </div>
</div>
