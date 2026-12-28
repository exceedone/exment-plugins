@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
@php($st = $Its::state())
@php($imapOn = $Its::setting('imap_enabled') === '1')
@include($Its::view('_style'))
<header class="sd-top">
    <a class="sd-brand" href="{{ $Its::url() }}"><span class="sd-logo" aria-hidden="true"><i class="fa fa-life-ring"></i></span>{{ $T('v_nav.support_desk') }}</a>
    <nav class="sd-tabs" aria-label="{{ $T('v_nav.support_desk_menu') }}">
        <a href="{{ $Its::url() }}" class="{{ ($tab ?? '') === 'inbox' ? 'on' : '' }}" @if(($tab ?? '') === 'inbox') aria-current="page" @endif><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_nav.boxes') }}</a>
        <a href="{{ $Its::url('dashboard') }}" class="{{ ($tab ?? '') === 'dashboard' ? 'on' : '' }}" @if(($tab ?? '') === 'dashboard') aria-current="page" @endif><i class="fa fa-bar-chart" aria-hidden="true"></i>{{ $T('v_nav.reports') }}</a>
        @if(\App\Plugins\ExmentSupportDesk\Feature::on(\App\Plugins\ExmentSupportDesk\Feature::SALES_PORTAL))
        <a href="{{ $Its::url('manage') }}" class="{{ ($tab ?? '') === 'manage' ? 'on' : '' }}" @if(($tab ?? '') === 'manage') aria-current="page" @endif><i class="fa fa-list-alt" aria-hidden="true"></i>{{ $T('manage.title') }}</a>
        @endif
        <span class="sep" aria-hidden="true"></span>
        <a href="{{ $Its::dataUrl($Its::T_TICKET) }}" title="{{ $T('v_nav.the_ticket_table_kanban_excel') }}"><i class="fa fa-table" aria-hidden="true"></i>{{ $T('v_nav.ticket_table') }}</a>
        @if(!empty($isAdmin))
        <a href="{{ $Its::url('boxes') }}" class="{{ ($tab ?? '') === 'boxes' ? 'on' : '' }}" @if(($tab ?? '') === 'boxes') aria-current="page" @endif><i class="fa fa-inbox" aria-hidden="true"></i>{{ $T('v_nav.boxes') }}</a>
        @endif
        @if(\App\Plugins\ExmentSupportDesk\Problems::enabled())
        <a href="{{ $Its::url('problems') }}" class="{{ ($tab ?? '') === 'problems' ? 'on' : '' }}" @if(($tab ?? '') === 'problems') aria-current="page" @endif><i class="fa fa-bug" aria-hidden="true"></i>{{ $T('v_nav.problems') }}</a>
        @endif
        <a href="{{ $Its::dataUrl($Its::T_KNOWLEDGE) }}"><i class="fa fa-book" aria-hidden="true"></i>{{ $T('v_nav.knowledge') }}</a>
        <a href="{{ $Its::dataUrl($Its::T_CUSTOMER) }}"><i class="fa fa-building-o" aria-hidden="true"></i>{{ $T('v_nav.customers') }}</a>
        <a href="{{ $Its::dataUrl($Its::T_CONTACT) }}" title="{{ $T('v_nav.customer_contacts') }}"><i class="fa fa-address-book-o" aria-hidden="true"></i>{{ $T('v_nav.contacts') }}</a>
        <a href="{{ $Its::dataUrl($Its::T_ASSET) }}"><i class="fa fa-desktop" aria-hidden="true"></i>{{ $T('v_nav.it_assets') }}</a>
        <a href="{{ $Its::dataUrl($Its::T_TEMPLATE) }}"><i class="fa fa-file-text-o" aria-hidden="true"></i>{{ $T('v_nav.templates') }}</a>
        @if($isAdmin)
        <span class="sep" aria-hidden="true"></span>
        <a href="{{ $Its::url('settings') }}" class="{{ ($tab ?? '') === 'settings' ? 'on' : '' }}" @if(($tab ?? '') === 'settings') aria-current="page" @endif><i class="fa fa-cog" aria-hidden="true"></i>{{ $T('v_nav.settings') }}</a>
        @endif
    </nav>
    <div class="sd-right">
        {{-- the manual of the plugin, in the language of the user --}}
        <a class="sd-btn" href="{{ \App\Plugins\ExmentSupportDesk\ManualLink::url() }}" target="_blank" rel="noopener" title="{{ \App\Plugins\ExmentSupportDesk\ManualLink::label() }}" aria-label="{{ \App\Plugins\ExmentSupportDesk\ManualLink::label() }}"><i class="fa fa-question-circle" aria-hidden="true"></i><span class="tx">{{ \App\Plugins\ExmentSupportDesk\ManualLink::label() }}</span></a>
        <span class="sd-status" title="{{ $T('v_nav.last_check') }} {{ $st['imap_checked_at'] ?? '—' }}">
            <span class="sd-dot {{ !empty($st['imap_error']) ? 'err' : ($imapOn ? 'on' : '') }}" aria-hidden="true"></span>{{ $T('v_nav.mail_intake') }} {{ !empty($st['imap_error']) ? $T('v_nav.error') : ($imapOn ? $T('v_nav.on') : $T('v_nav.off')) }}
        </span>
        <a class="sd-btn" href="{{ $Its::publicUrl() }}" target="_blank" rel="noopener" title="{{ $T('v_nav.customer_portal_new_tab') }}" aria-label="{{ $T('v_nav.customer_portal') }}"><i class="fa fa-external-link" aria-hidden="true"></i><span class="tx">{{ $T('v_nav.customer_portal') }}</span></a>
        <a class="sd-btn primary" href="{{ $Its::url('new') }}"><i class="fa fa-plus" aria-hidden="true"></i><span class="tx">{{ $T('v_nav.tickets') }}</span></a>
    </div>
</header>
@if(!empty($needsUpgrade))
<div class="sd-warn" role="status"><i class="fa fa-arrow-circle-up" aria-hidden="true"></i><div>{{ $T('v_nav.the_plugin_has_been_updated') }}<a href="{{ $Its::url('setup') }}">{{ $T('v_nav.setup') }}</a>{{ $T('v_nav.and_press_update_tables_your') }}</div></div>
@endif
@if(!empty($mailAuthUnset))
<div class="sd-warn" role="status"><i class="fa fa-shield" aria-hidden="true"></i><div>{{ $T('v_nav.the_setting_that_checks_the') }}<a href="{{ $Its::url('settings') }}">{{ $T('v_nav.settings') }}</a>{{ $T('v_nav.and_enter_receiving_server_name') }}</div></div>
@endif
@if(!empty($flash))<div class="sd-flash" role="status"><i class="fa fa-check-circle" aria-hidden="true"></i><div>{{ $flash }}</div></div>@endif
@if(!empty($flashError))<div class="sd-flash error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div>{{ $flashError }}</div></div>@endif
