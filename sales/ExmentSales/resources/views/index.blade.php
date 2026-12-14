@php($Sales = \App\Plugins\ExmentSales\Sales::class)
<div class="box box-default card" id="sales-index">
    <div class="box-header with-border card-header">
        <h3 class="box-title card-title"><i class="fa fa-file-text-o" aria-hidden="true"></i> {{ $Sales::trans('index.title') }}</h3>
        @if(\Exment::user()->hasPermission(\Exceedone\Exment\Enums\Permission::SYSTEM))
        <div class="box-tools pull-right float-end">
            <a class="btn btn-sm btn-default btn-secondary" href="{{ admin_url('document_layout') }}"><i class="fa fa-file-pdf-o" aria-hidden="true"></i> {{ $Sales::trans('index.layouts') }}</a>
        </div>
        @endif
    </div>
    <div class="box-body card-body">
        @if(count($kinds) === 0)
            <p class="text-warning">{{ $Sales::trans('index.no_pack') }}</p>
        @else
            <p>{{ $Sales::trans('index.help') }}</p>
            <div class="row">
                @foreach($kinds as $key => $kind)
                <div class="col-md-4 col-sm-6 mb-3" data-sales-kind="{{ $key }}">
                    <h4>{{ $kind['label'] }}
                        @if($kind['mayCreate'])<a class="btn btn-sm btn-primary" style="margin-left:6px" href="{{ $Sales::url('new', $key) }}"><i class="fa fa-plus" aria-hidden="true"></i> {{ $Sales::trans('index.new') }}</a>@endif
                        <a class="btn btn-sm btn-default btn-secondary" href="{{ $Sales::url('list', $key) }}" data-sales-list="{{ $key }}"><i class="fa fa-table" aria-hidden="true"></i> {{ $Sales::trans('list.title') }}</a>
                    </h4>
                    @if(count($kind['recent']) === 0)
                        <p class="text-muted">{{ $Sales::trans('index.none') }}</p>
                    @else
                        <ul class="list-unstyled">
                            @foreach($kind['recent'] as $row)
                            <li><a href="{{ $Sales::url('edit', $key, (string) $row['id']) }}">{{ $row['number'] !== '' ? $row['number'] : $Sales::trans('index.number_none') }}</a>
                                <span class="text-muted">{{ $row['customer'] }}{{ $row['subject'] !== '' ? ' / ' . $row['subject'] : '' }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
