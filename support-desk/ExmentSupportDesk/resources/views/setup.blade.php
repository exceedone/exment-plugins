@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@include($Its::view('_style'))
<div class="sd sd-narrow">
    @if(!empty($flash))<div class="sd-flash" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i><div>{{ $flash }}</div></div>@endif
    @if(!empty($flashError))<div class="sd-flash error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div>{{ $flashError }}</div></div>@endif
    @php($steps = (array) session()->get('sd_setup_steps', []))
    @if(count($steps))
    <div class="sd-card"><ul class="sd-list">@foreach($steps as $step)<li><i class="fa fa-check" aria-hidden="true"></i><span>{{ $step }}</span></li>@endforeach</ul></div>
    @endif
    <div class="sd-card sd-hero">
        <span class="sd-logo l" aria-hidden="true"><i class="fa fa-life-ring"></i></span>
        <h2>{{ $T('v_setup.support_desk_setup') }}</h2>
        @if(!$installed)
        <p>{{ $T('v_setup.one_press_makes_the_tables') }}</p>
        <ul class="sd-list">
            <li><i class="fa fa-ticket" aria-hidden="true"></i><span>{{ $T('v_setup.tickets_ticket_messages') }}</span></li>
            <li><i class="fa fa-building-o" aria-hidden="true"></i><span>{{ $T('v_setup.customers_companies_customer_contacts') }}</span></li>
            <li><i class="fa fa-clock-o" aria-hidden="true"></i><span>{{ $T('v_setup.ticket_categories_slas_templates') }}</span></li>
            <li><i class="fa fa-book" aria-hidden="true"></i><span>{{ $T('v_setup.knowledge_faq_it_assets') }}</span></li>
        </ul>
        <form method="post" action="{{ $Its::url('setup') }}">
            @csrf
            <label class="sd-check" style="margin:16px 0"><input type="checkbox" class="sd-sw" name="seed" value="1" checked> {{ $T('v_setup.add_example_data') }}</label>
            <div><button class="sd-btn primary big" type="submit"><i class="fa fa-rocket" aria-hidden="true"></i>{{ $T('v_setup.set_up') }}</button></div>
        </form>
        @else
        <p><span class="sd-badge" style="--c:#30a46c"><i class="fa fa-check" aria-hidden="true"></i>{{ $T('v_setup.setup_is_done') }}</span> <span class="sd-sub sd-num">{{ $state['installed_at'] ?? '' }}{{ $T('v_setup.structure') }} {{ $state['schema_version'] ?? '?' }}</span></p>
        <p>{{ $T('v_setup.after_updating_the_plugin_the') }}</p>
        <form method="post" action="{{ $Its::url('setup') }}">@csrf<input type="hidden" name="seed" value="0"><button class="sd-btn" type="submit"><i class="fa fa-refresh" aria-hidden="true"></i>{{ $T('v_setup.update_tables') }}</button></form>
        <div class="sd-actions"><a class="sd-btn primary" href="{{ $Its::url() }}"><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_setup.to_the_boxes') }}</a><a class="sd-btn" href="{{ $Its::url('settings') }}"><i class="fa fa-cog" aria-hidden="true"></i>{{ $T('v_setup.settings') }}</a></div>
        @endif
    </div>
</div>
