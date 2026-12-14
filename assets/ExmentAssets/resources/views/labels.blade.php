@php($A = \App\Plugins\ExmentAssets\Assets::class)
<style>
.ast-labels{display:flex;flex-wrap:wrap;gap:8px}
.ast-label{width:62mm;border:1px dashed #bbb;padding:6px;display:flex;align-items:center;gap:8px;page-break-inside:avoid;background:#fff}
.ast-label svg{width:26mm;height:26mm;flex:none}
.ast-label .ast-no{font-weight:700;font-size:14px;word-break:break-all}
.ast-label .ast-name{font-size:11px;color:#333;word-break:break-all}
@media print{.main-sidebar,.main-header,.content-header,.ast-noprint{display:none!important}.content-wrapper{margin:0!important}.box{border:0;box-shadow:none}}
</style>
<div class="box box-default">
    <div class="box-header with-border ast-noprint">
        <h3 class="box-title"><i class="fa fa-qrcode" aria-hidden="true"></i> {{ $A::trans('labels.title') }}</h3>
        <div class="box-tools pull-right">
            <button type="button" class="btn btn-sm btn-primary" onclick="window.print()"><i class="fa fa-print" aria-hidden="true"></i> {{ $A::trans('labels.print') }}</button>
            <a class="btn btn-sm btn-default" href="{{ $A::url('stocktake') }}"><i class="fa fa-check-square-o" aria-hidden="true"></i> {{ $A::trans('stocktake.title') }}</a>
        </div>
    </div>
    <div class="box-body">
        <form method="get" action="{{ $A::url('labels') }}" class="form-inline ast-noprint" style="margin-bottom:10px" role="search">
            <label class="sr-only" for="lb-q">{{ $A::trans('lend.search') }}</label>
            <input class="form-control input-sm" type="search" id="lb-q" name="q" value="{{ $q }}" maxlength="100" placeholder="{{ $A::trans('lend.search') }}" style="min-width:240px">
            <button type="submit" class="btn btn-sm btn-default"><i class="fa fa-search" aria-hidden="true"></i> {{ $A::trans('lend.search_button') }}</button>
            <span class="text-muted" style="margin-left:8px">{{ $A::trans('labels.help', ['count' => (string) $limit]) }}</span>
        </form>
        @if(count($labels) === 0)
        <p class="text-muted">{{ $A::trans('lend.none_found') }}</p>
        @else
        <div class="ast-labels">
            @foreach($labels as $label)
            <div class="ast-label">
                {{-- the SVG is made by Exment's QR code from the address of the asset's page --}}
                {!! $label['qr'] !!}
                <div>
                    <div class="ast-no">{{ $label['asset_no'] !== '' ? $label['asset_no'] : '#' . $label['id'] }}</div>
                    <div class="ast-name">{{ $label['asset_name'] }}</div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
