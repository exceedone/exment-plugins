@php($T = [\App\Plugins\ExmentSupportDesk\Lang::class, 't'])
@php($Its = \App\Plugins\ExmentSupportDesk\Its::class)
<div class="sd sd-page">
@include($Its::view('_nav'), ['tab' => 'settings'])
<div class="sd-head">
    <h1>{{ $T('v_settings.settings') }}</h1>
    <span class="sd-sub">{{ $T('v_settings.mail_intake_and_sending_business') }}</span>
</div>

<div class="sd-grid3">
<section>
<form method="post" action="{{ $Its::url('settings') }}">
@csrf
    <div class="sd-card">
        <h2><i class="fa fa-envelope" aria-hidden="true"></i>{{ $T('v_settings.receive_mail_imap') }}</h2>
        @include($Its::view('_feature_note'))
        <div class="sd-sub sd-lead">{{ $T('v_settings.reads_the_intake_mailbox_e') }}{{ '@' }}{{ $T('v_settings.every_5_minutes_and_turns') }}</div>
        @if(!empty($state['imap_error']))<div class="sd-flash error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div><b>{{ $T('v_settings.mail_intake_has_errors') }}</b><br>{{ $state['imap_error'] }}</div></div>@endif
        <div class="sd-form-grid">
            <label for="s-imap-on">{{ $T('v_settings.receive') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-imap-on" name="imap_enabled" value="1" @checked($s['imap_enabled'] === '1')> {{ $T('v_settings.on') }}</label>
            <label for="s-imap-host">{{ $T('v_settings.imap_server') }}</label><input type="text" id="s-imap-host" name="imap_host" value="{{ $s['imap_host'] }}" placeholder="imap.example.co.jp">
            <label for="s-imap-port">{{ $T('v_settings.port_encryption') }}</label>
            <span class="sd-row"><input type="number" id="s-imap-port" name="imap_port" value="{{ $s['imap_port'] }}" style="width:90px" aria-label="{{ $T('v_settings.port') }}">
                <select name="imap_security" aria-label="{{ $T('v_settings.encryption') }}">@foreach(['ssl' => $T('v_settings.ssl_tls_993'), 'tls' => $T('v_settings.starttls_143'), 'none' => $T('v_settings.none_not_recommended')] as $k => $l)<option value="{{ $k }}" @selected($s['imap_security'] === $k)>{{ $l }}</option>@endforeach</select></span>
            <label for="s-imap-user">{{ $T('v_settings.user_name') }}</label><input type="text" id="s-imap-user" name="imap_user" value="{{ $s['imap_user'] }}" autocomplete="off">
            <label for="s-imap-pass">{{ $T('v_settings.password') }}</label><input type="password" id="s-imap-pass" name="imap_password" value="" placeholder="{{ $s['imap_password'] !== '' ? $T('v_settings.saved_enter_only_to_change_2') : '' }}" autocomplete="new-password">
            <label for="s-imap-folder">{{ $T('v_settings.folder') }}</label><input type="text" id="s-imap-folder" name="imap_folder" value="{{ $s['imap_folder'] }}">
            <label for="s-unknown">{{ $T('v_settings.unknown_senders') }}</label>
            <select id="s-unknown" name="unknown_sender"><option value="accept" @selected($s['unknown_sender'] === 'accept')>{{ $T('v_settings.make_a_ticket_no_customer') }}</option><option value="ignore" @selected($s['unknown_sender'] === 'ignore')>{{ $T('v_settings.do_not_take_in_registered') }}</option></select>
            <label for="s-mail-auth">{{ $T('v_settings.sender_check') }}</label>
            <select id="s-mail-auth" name="mail_auth"><option value="require" @selected($s['mail_auth'] === 'require')>{{ $T('v_settings.trust_only_mail_that_passed') }}</option><option value="require_top" @selected($s['mail_auth'] === 'require_top')>{{ $T('v_settings.same_but_the_receiving_server') }}</option><option value="fail_only" @selected($s['mail_auth'] === 'fail_only')>{{ $T('v_settings.suspect_only_mail_that_failed') }}</option></select>
            <label for="s-mail-authserv">{{ $T('v_settings.receiving_server_name') }}</label><input type="text" id="s-mail-authserv" name="mail_authserv_id" value="{{ $s['mail_authserv_id'] }}" placeholder="{{ $T('v_settings.e_g_mx_example_co') }}">
            <div></div><div class="sd-sub">{{ $T('v_settings.the_first_name_in_the') }}<b>{{ $T('v_settings.until_this_is_entered_the') }}</b>{{ $T('v_settings.tickets_from_mail_are_marked') }}@if(($state['mail_authserv_seen'] ?? '') === '(none)'){{ $T('v_settings.mail_from_some_senders_has') }}@elseif(!empty($state['mail_authserv_seen'])){{ $T('v_settings.for_reference_the_name_at') }} <code>{{ $state['mail_authserv_seen'] }}</code> {{ $T('v_settings.senders_can_write_this_header') }}@endif {{ $T('v_settings.use_a_server_that_writes') }}</div>
        </div>
        <div class="sd-sub sd-foot"><i class="fa fa-lock" aria-hidden="true"></i> {{ $T('v_settings.the_password_is_stored_encrypted') }} <span class="sd-num">{{ $state['imap_checked_at'] ?? '—' }}</span></div>
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-paper-plane" aria-hidden="true"></i>{{ $T('v_settings.send_mail') }}</h2>
        <div class="sd-sub sd-lead">{{ $T('v_settings.sending_uses_exment_s_system') }} <code>{{ $mailFrom ?: $T('v_settings.not_set') }}</code></div>
        @if($mailFrom === '')
        <div class="sd-flash error" role="alert"><i class="fa fa-exclamation-circle" aria-hidden="true"></i><div>{{ $T('v_settings.there_is_no_sender_address') }}</div></div>
        @endif
        <div class="sd-form-grid">
            <label for="s-addr">{{ $T('v_settings.desk_address') }}</label><input type="email" id="s-addr" name="support_address" value="{{ $s['support_address'] }}" placeholder="support@example{{ $T('v_settings.co_jp_used_as_the') }}">
            <label for="s-name">{{ $T('v_settings.sender_name') }}</label><input type="text" id="s-name" name="support_name" value="{{ $s['support_name'] }}">
            <label for="s-prefix">{{ $T('v_settings.subject_prefix') }}</label><input type="text" id="s-prefix" name="subject_prefix" value="{{ $s['subject_prefix'] }}" placeholder="{{ $T('v_settings.e_g_xx_support') }}">
            <label for="s-sign" class="top">{{ $T('v_settings.signature') }}</label><textarea id="s-sign" name="signature" style="min-height:90px">{{ $s['signature'] }}</textarea>
        </div>
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-clock-o" aria-hidden="true"></i>{{ $T('v_settings.business_hours_sla_clock') }}</h2>
        <div class="sd-form-grid">
            <span class="lbl" id="s-days-l">{{ $T('v_settings.business_days') }}</span>
            <span class="sd-days" role="group" aria-labelledby="s-days-l">@foreach([1 => $T('v_settings.mon'), 2 => $T('v_settings.tue'), 3 => $T('v_settings.wed'), 4 => $T('v_settings.thu'), 5 => $T('v_settings.fri'), 6 => $T('v_settings.sat'), 7 => $T('v_settings.sun')] as $d => $l)<label><input type="checkbox" name="business_days[]" value="{{ $d }}" @checked(in_array((string) $d, explode(',', $s['business_days']), true))> {{ $l }}</label>@endforeach</span>
            <label for="s-bstart">{{ $T('v_settings.hours') }}</label><span class="sd-row"><input type="time" id="s-bstart" name="business_start" value="{{ $s['business_start'] }}" aria-label="{{ $T('v_settings.start') }}"> {{ $T('v_settings.x_5') }} <input type="time" name="business_end" value="{{ $s['business_end'] }}" aria-label="{{ $T('v_settings.end') }}"></span>
            <label for="s-holidays" class="top">{{ $T('v_settings.holidays') }}</label><textarea id="s-holidays" name="holidays" class="sd-num" style="min-height:120px;max-width:260px" placeholder="{{ $T('v_settings.n2026_12_29_one_day') }}">{{ $s['holidays'] }}</textarea>
        </div>
        <div class="sd-sub sd-foot">{{ $T('v_settings.japanese_public_holidays_for_this') }}<a href="{{ $Its::dataUrl($Its::T_SLA) }}">SLA</a>{{ $T('v_settings.table') }}</div>
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-magic" aria-hidden="true"></i>{{ $T('v_settings.automation') }}</h2>
        <div class="sd-form-grid">
            <label for="s-assign">{{ $T('v_settings.how_the_assignee_is_chosen') }}</label>
            <select id="s-assign" name="auto_assign">@foreach(['category' => $T('v_settings.the_first_assignee_of_each'), 'round_robin' => $T('v_settings.if_the_category_does_not'), 'none' => $T('v_settings.do_not_choose_automatically')] as $k => $l)<option value="{{ $k }}" @selected($s['auto_assign'] === $k)>{{ $l }}</option>@endforeach</select>
            <label for="s-remind">{{ $T('v_settings.reminder_while_waiting') }}</label><span class="sd-inline"><input type="number" id="s-remind" name="pending_remind_days" value="{{ $s['pending_remind_days'] }}" min="0"> {{ $T('v_settings.days_later_mail_the_customer') }}</span>
            <label for="s-presolve">{{ $T('v_settings.waiting_resolved') }}</label><span class="sd-inline"><input type="number" id="s-presolve" name="pending_resolve_days" value="{{ $s['pending_resolve_days'] }}" min="0"> {{ $T('v_settings.days_later_0_never') }}</span>
            <label for="s-close">{{ $T('v_settings.resolved_closed') }}</label><span class="sd-inline"><input type="number" id="s-close" name="resolved_close_days" value="{{ $s['resolved_close_days'] }}" min="0"> {{ $T('v_settings.days_later_0_never') }}</span>
            <label for="s-asset">{{ $T('v_settings.it_asset_expiry') }}</label><span class="sd-inline"><input type="number" id="s-asset" name="asset_notice_days" value="{{ $s['asset_notice_days'] }}" min="1"> {{ $T('v_settings.days_before_make_a_ticket') }}</span>
            <label for="s-catalog">{{ $T('v_settings.request_menu') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-catalog" name="catalog_enabled" value="1" @checked($s['catalog_enabled'] === '1')> {{ $T('v_settings.show_the_request_menu_fields') }}</label>
            <label for="s-problems">{{ $T('v_settings.problems') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-problems" name="problems_enabled" value="1" @checked($s['problems_enabled'] === '1')> {{ $T('v_settings.group_tickets_with_the_same') }}</label>
            <label for="s-csat">{{ $T('v_settings.ask_for_satisfaction') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-csat" name="csat_enabled" value="1" @checked($s['csat_enabled'] === '1')> {{ $T('v_settings.when_resolved_ask_the_customer') }}</label>
        </div>
    </div>

    <div class="sd-card" id="sd-escalation">
        <h2><i class="fa fa-level-up" aria-hidden="true"></i>{{ $T('v_settings.sla_escalation') }}</h2>
        <input type="hidden" name="esc_form" value="1">
        <div class="sd-sub sd-lead">{{ $T('v_settings.notifies_in_steps_the_assignee') }}</div>
        <div class="sd-form-grid">
            <label for="s-esc-on">{{ $T('v_settings.use') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-esc-on" name="esc_enabled" value="1" @checked($s['esc_enabled'] === '1')> {{ $T('v_settings.notify_in_steps') }}</label>
            <label for="s-esc-pct">{{ $T('v_settings.n1_to_the_assignee') }}</label><span class="sd-inline">{{ $T('v_settings.when_2') }} <input type="number" id="s-esc-pct" name="esc_warn_percent" value="{{ $s['esc_warn_percent'] }}" min="1" max="99"> {{ $T('v_settings.of_the_time_to_the') }}</span>
            <label for="s-esc-lead" class="top">{{ $T('v_settings.n2_past_due_to_the') }}</label>
            <select id="s-esc-lead" name="esc_lead_users[]" multiple size="4">@foreach($agentOptions as $id => $name)<option value="{{ $id }}" @selected(in_array((string) $id, explode(',', $s['esc_lead_users']), true))>{{ $name }}</option>@endforeach</select>
            <label for="s-esc-after">{{ $T('v_settings.n3_to_the_managers') }}</label><span class="sd-inline">{{ $T('v_settings.when') }} <input type="number" id="s-esc-after" name="esc_manager_after" value="{{ $s['esc_manager_after'] }}" min="0"> {{ $T('v_settings.minutes_past_due_0_never') }}</span>
            <label for="s-esc-mgr" class="top">{{ $T('v_settings.managers') }}</label>
            <select id="s-esc-mgr" name="esc_manager_users[]" multiple size="4">@foreach($agentOptions as $id => $name)<option value="{{ $id }}" @selected(in_array((string) $id, explode(',', $s['esc_manager_users']), true))>{{ $name }}</option>@endforeach</select>
            <span class="lbl">{{ $T('v_settings.how_to_notify') }}</span>
            <span class="sd-days" role="group" aria-label="{{ $T('v_settings.how_to_notify') }}">@foreach($escChannels as $k => $l)<label><input type="checkbox" name="esc_channels[]" value="{{ $k }}" @checked(in_array($k, explode(',', $s['esc_channels']), true))> {{ $l }}</label>@endforeach</span>
            <label for="s-esc-teams">{{ $T('v_settings.teams_workflow_url') }}</label><input type="text" inputmode="url" id="s-esc-teams" name="esc_teams_url" value="" placeholder="{{ $s['esc_teams_url'] !== '' ? $T('v_settings.saved_enter_only_to_change') : 'https://...' }}" autocomplete="off">
            <label for="s-esc-hook">{{ $T('v_settings.webhook_url') }}</label><input type="text" inputmode="url" id="s-esc-hook" name="esc_webhook_url" value="" placeholder="{{ $s['esc_webhook_url'] !== '' ? $T('v_settings.saved_enter_only_to_change') : 'https://...' }}" autocomplete="off">
            <label for="s-esc-lw">{{ $T('v_settings.line_works_channel_id') }}</label><input type="text" id="s-esc-lw" name="esc_lineworks_channel" value="{{ $s['esc_lineworks_channel'] }}" placeholder="{{ $T('v_settings.if_empty_to_each_person') }}">
        </div>
        <div class="sd-sub sd-foot">{{ $T('v_settings.when_no_leader_or_manager') }}</div>
    </div>

    @if(\App\Plugins\ExmentSupportDesk\AiReply::available())
    <div class="sd-card" id="sd-ai">
        <h2><i class="fa fa-android" aria-hidden="true"></i>{{ $T('v_settings.ai_header') }}</h2>
        <div class="sd-sub sd-lead">{{ $T('v_settings.ai_lead') }}</div>
        <input type="hidden" name="ai_form" value="1">
        <div class="sd-form-grid">
            <label for="s-ai-agent">{{ $T('v_settings.ai_agent') }}</label><input type="text" id="s-ai-agent" name="ai_agent" value="{{ $s['ai_agent'] }}" placeholder="{{ $T('v_settings.ai_agent_placeholder') }}" maxlength="100">
            <label for="s-ai-auto">{{ $T('v_settings.ai_auto') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-ai-auto" name="ai_auto" value="1" @checked($s['ai_auto'] === '1')> {{ $T('v_settings.ai_auto_label') }}</label>
        </div>
        <div class="sd-sub sd-foot">{{ $T('v_settings.ai_foot') }}</div>
    </div>
    @endif

    <div class="sd-card">
        <h2><i class="fa fa-comments" aria-hidden="true"></i>{{ $T('v_settings.chat_notices') }}</h2>
        <div class="sd-sub sd-lead">{{ $T('v_settings.tells_teams_slack_or_a') }}</div>
        <input type="hidden" name="chat_form" value="1">
        <div class="sd-form-grid">
            <label for="s-chat-on">{{ $T('v_settings.use') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-chat-on" name="chat_enabled" value="1" @checked($s['chat_enabled'] === '1')> {{ $T('v_settings.notify_a_chat') }}</label>
            <span class="lbl">{{ $T('v_settings.what_to_notify') }}</span>
            <span class="sd-days" role="group" aria-label="{{ $T('v_settings.what_to_notify') }}">@foreach($chatEvents as $k => $l)<label><input type="checkbox" name="chat_events[]" value="{{ $k }}" @checked(in_array($k, explode(',', $s['chat_events']), true))> {{ $l }}</label>@endforeach</span>
            <span class="lbl">{{ $T('v_settings.boxes') }}</span>
            <span class="sd-days" role="group" aria-label="{{ $T('v_settings.boxes_to_notify') }}">@foreach($chatBoxes as $bid => $bx)<label><input type="checkbox" name="chat_boxes[]" value="{{ $bid }}" @checked(in_array((string) $bid, explode(',', $s['chat_boxes']), true))> {{ $bx['name'] }}</label>@endforeach</span>
            <label for="s-chat-teams">{{ $T('v_settings.teams_workflow_url') }}</label><input type="text" inputmode="url" id="s-chat-teams" name="chat_teams_url" value="" placeholder="{{ $s['chat_teams_url'] !== '' ? $T('v_settings.saved_enter_only_to_change') : 'https://...' }}" autocomplete="off">
            <label for="s-chat-slack">{{ $T('v_settings.slack_incoming_webhook_url') }}</label><input type="text" inputmode="url" id="s-chat-slack" name="chat_slack_url" value="" placeholder="{{ $s['chat_slack_url'] !== '' ? $T('v_settings.saved_enter_only_to_change') : 'https://hooks.slack.com/...' }}" autocomplete="off">
            <label for="s-call-ice" class="top">{{ $T('v_settings.call_servers_with_customers_stun') }}</label><textarea id="s-call-ice" name="call_ice" rows="2" placeholder="{{ $T('v_settings.one_per_line_stun_host') }}">{{ $s['call_ice'] }}</textarea>
            @if(($callOutside ?? '') !== '')<span></span>{!! $callOutside !!}@endif
            <label for="s-chat-hook">{{ $T('v_settings.webhook_url') }}</label><input type="text" inputmode="url" id="s-chat-hook" name="chat_webhook_url" value="" placeholder="{{ $s['chat_webhook_url'] !== '' ? $T('v_settings.saved_enter_only_to_change') : 'https://...' }}" autocomplete="off">
        </div>
        <div class="sd-sub sd-foot">{{ $T('v_settings.urls_are_stored_encrypted_after') }} <button type="submit" class="sd-btn small" formaction="{{ $Its::url('settings', 'chat-test') }}"><i class="fa fa-paper-plane" aria-hidden="true"></i>{{ $T('v_settings.send_a_test') }}</button> {{ $T('v_settings.the_webhook_gets_json_event') }}</div>
    </div>

    <div class="sd-card">
        <h2><i class="fa fa-globe" aria-hidden="true"></i>{{ $T('v_settings.customer_portal_no_login') }}</h2>
        @include($Its::view('_feature_note'))
        <div class="sd-form-grid">
            <label for="s-public">{{ $T('v_settings.use') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-public" name="public_enabled" value="1" @checked($s['public_enabled'] === '1')> {{ $T('v_settings.use_the_request_form_progress') }}</label>
            <span class="lbl">{{ $T('v_settings.portal_url') }}</span><span style="min-width:0;word-break:break-all"><a href="{{ $publicHome }}" target="_blank" rel="noopener">{{ $publicHome }} <i class="fa fa-external-link" aria-hidden="true"></i></a></span>
            <label for="s-ptitle">{{ $T('v_settings.portal_name') }}</label><input type="text" id="s-ptitle" name="portal_title" value="{{ $s['portal_title'] }}">
            <label for="s-pmsg" class="top">{{ $T('v_settings.welcome_message') }}</label><textarea id="s-pmsg" name="portal_message" style="min-height:80px">{{ $s['portal_message'] }}</textarea>
            <label for="s-linkdays">{{ $T('v_settings.link_expiry') }}</label><span class="sd-inline">{{ $T('v_settings.stops_opening') }} <input type="number" id="s-linkdays" name="link_days_after_close" value="{{ $s['link_days_after_close'] }}" min="1"> {{ $T('v_settings.days_after_closing') }}</span>
        </div>
        <div class="sd-sub sd-foot">{{ $T('v_settings.a_link_is_a_long') }}</div>
    </div>

    @php($Scan = \App\Plugins\ExmentSupportDesk\VirusScan::class)
    <div class="sd-card">
        <h2><i class="fa fa-shield" aria-hidden="true"></i>{{ $T('guard.title') }}</h2>
        <div class="sd-form-grid">
            <label for="s-company-mail">{{ $T('guard.senders') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-company-mail" name="company_mail_only" value="1" @checked($s['company_mail_only'] === '1')> {{ $T('guard.company_mail_on') }}</label>
            <div></div><div class="sd-sub">{{ $T('guard.company_mail_help') }}</div>
            <label for="s-av">{{ $T('guard.scan') }}</label><select id="s-av" name="av_engine">@foreach($Scan::ENGINES as $k)<option value="{{ $k }}" @selected($s['av_engine'] === $k)>{{ $T('guard.engine_' . ($k ?: 'off')) }}</option>@endforeach</select>
            <label for="s-clamd">{{ $T('guard.clamd') }}</label><input type="text" id="s-clamd" name="av_clamd" value="{{ $s['av_clamd'] }}" maxlength="200">
        </div>
        @if($Scan::on())@php($ready = $Scan::ready())<div class="{{ $ready ? 'sd-sub' : 'sd-flash error' }}" role="status" style="margin-top:10px"><i class="fa {{ $ready ? 'fa-check' : 'fa-exclamation-circle' }}" aria-hidden="true"></i> {{ $T($ready ? 'guard.scan_ready' : 'guard.scan_not_ready') }}</div>@endif
        <div class="sd-sub sd-foot">{{ $T('guard.scan_help') }}</div>
    </div>

    @if(\App\Plugins\ExmentSupportDesk\Feature::on(\App\Plugins\ExmentSupportDesk\Feature::SALES_PORTAL))
    <div class="sd-card">
        <h2><i class="fa fa-building-o" aria-hidden="true"></i>{{ $T('manage.issuer_title') }}</h2>
        <div class="sd-form-grid">
            <label for="s-iname">{{ $T('manage.issuer_name') }}</label><input type="text" id="s-iname" name="issuer_name" value="{{ $s['issuer_name'] }}" maxlength="200">
            <label for="s-iaddr" class="top">{{ $T('manage.issuer_address') }}</label><textarea id="s-iaddr" name="issuer_address" style="min-height:60px">{{ $s['issuer_address'] }}</textarea>
            <label for="s-itel">{{ $T('manage.issuer_tel') }}</label><input type="text" id="s-itel" name="issuer_tel" value="{{ $s['issuer_tel'] }}" maxlength="30">
            <label for="s-iurl">{{ $T('manage.issuer_url') }}</label><input type="text" inputmode="url" id="s-iurl" name="issuer_url" value="{{ $s['issuer_url'] }}" maxlength="200" placeholder="https://">
            <label for="s-ireg">{{ $T('manage.issuer_registration') }}</label><input type="text" id="s-ireg" name="issuer_registration" value="{{ $s['issuer_registration'] }}" maxlength="14" placeholder="T1234567890123">
            <label for="s-ibank" class="top">{{ $T('manage.issuer_bank') }}</label><textarea id="s-ibank" name="issuer_bank" style="min-height:60px">{{ $s['issuer_bank'] }}</textarea>
            <label for="s-seal">{{ $T('manage.seal_auto') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="s-seal" name="seal_auto" value="1" @checked($s['seal_auto'] === '1')> {{ $T('manage.seal_auto_on') }}</label>
        </div>
        <div class="sd-sub sd-foot">{{ $T('manage.issuer_help') }}</div>
        @if(!\App\Plugins\ExmentSupportDesk\Portal\Documents::embedsFont())<div class="sd-warn" role="status" style="margin-top:10px"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i><div>{{ $T('manage.no_font') }}</div></div>@endif
    </div>
    @endif

    <div class="sd-savebar" data-exment-fab-avoid>
        <button class="sd-btn primary big" type="submit"><i class="fa fa-save" aria-hidden="true"></i>{{ $T('v_settings.save_settings') }}</button>
        <span class="sd-sub">{{ $T('v_settings.saves_all_the_settings_of') }}</span>
    </div>
</form>
</section>

<aside>
    <div class="sd-card">
        <h3><i class="fa fa-plug" aria-hidden="true"></i>{{ $T('v_settings.mail_check') }}</h3>
        <div class="sd-sub" style="margin-bottom:10px">{{ $T('v_settings.save_the_settings_first') }}</div>
        <div class="sd-row">
            <form method="post" action="{{ $Its::url('settings', 'mail-test') }}">@csrf<button class="sd-btn" type="submit"><i class="fa fa-exchange" aria-hidden="true"></i>{{ $T('v_settings.test_the_imap_connection') }}</button></form>
            <form method="post" action="{{ $Its::url('settings', 'fetch-now') }}">@csrf<button class="sd-btn" type="submit"><i class="fa fa-cloud-download" aria-hidden="true"></i>{{ $T('v_settings.receive_now') }}</button></form>
        </div>
    </div>

    <div class="sd-card">
        <h3><i class="fa fa-th-large" aria-hidden="true"></i>{{ $T('v_settings.request_menu') }}</h3>
        <div class="sd-sub">{{ $T('v_settings.adds_5_templates_account_problem') }}</div>
        <div class="sd-row" style="margin-top:10px">
            <form method="post" action="{{ $Its::url('settings', 'catalog-templates') }}">@csrf<button class="sd-btn small" type="submit"><i class="fa fa-plus" aria-hidden="true"></i>{{ $T('v_settings.add_the_templates') }}</button></form>
            <a class="sd-btn small ghost" href="{{ $Its::dataUrl($Its::T_CATALOG) }}">{{ $T('v_settings.request_menu_table') }}</a>
        </div>
    </div>

    <div class="sd-card">
        <h3><i class="fa fa-table" aria-hidden="true"></i>{{ $T('v_settings.tables_and_permissions') }}</h3>
        <div class="sd-sub">{{ $T('v_settings.fields_screens_and_workflows_can') }}</div>
        <ul class="sd-tables" aria-label="{{ $T('v_settings.support_desk_tables') }}">
            @foreach([[$Its::T_TICKET, $T('v_settings.tickets')], [$Its::T_CUSTOMER, $T('v_settings.customer_company')], [$Its::T_CONTACT, $T('v_settings.customer_contacts')], [$Its::T_ASSET, $T('v_settings.it_assets')], [$Its::T_KNOWLEDGE, $T('v_settings.knowledge_faq')], [$Its::T_TEMPLATE, $T('v_settings.templates')], [$Its::T_CATEGORY, $T('v_settings.ticket_categories')], [$Its::T_SLA, 'SLA']] as [$tn, $label])
            <li><a href="{{ $Its::dataUrl($tn) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
        @if(class_exists('Exceedone\Exment\Services\Encryption\EncryptedColumns'))
        <div class="sd-sub sd-foot"><i class="fa fa-lock" aria-hidden="true"></i> {{ $T('v_settings.do_not_encrypt') }}</div>
        @endif
        <div style="margin-top:10px"><a class="sd-btn small" href="{{ $Its::url('setup') }}"><i class="fa fa-wrench" aria-hidden="true"></i>{{ $T('v_settings.setup_update_tables') }}</a></div>
    </div>
</aside>

{{-- the senders: a row of their own across the two columns (each sender is a form with a label column) --}}
    <div class="sd-card sd-wide" id="sd-sources">
        <h3><i class="fa fa-bell" aria-hidden="true"></i>{{ $T('v_settings.tickets_from_monitoring_and_error') }}</h3>
        @include($Its::view('_feature_note'))
        <div class="sd-sub">{{ $T('v_settings.monitoring_tools_zabbix_mackerel_prometh') }}</div>
        <dl class="sd-props">
            <dt>URL</dt><dd><code class="sd-codeline">{{ $intakeAlert }}</code></dd>
        </dl>

        <h4 style="margin-top:14px">{{ $T('v_settings.senders_a_key_for_each') }}</h4>
        <div class="sd-sub">{{ $T('v_settings.make_a_key_for_each') }} <code>X-SD-Key</code>{{ $T('v_settings.x_3') }}<code>Authorization: Bearer</code>{{ $T('v_settings.url_basic_authentication') }}<code>{{ $T('v_settings.https_sd_key') }}@…</code>{{ $T('v_settings.or_the_url_s') }} <code>?key=</code> {{ $T('v_settings.for_the_settings_of_each') }}</div>

        @if(!empty($newSource))
        <div class="sd-flash" role="status"><i class="fa fa-key" aria-hidden="true"></i><div>
            <b>{{ $T('v_settings.new_key_it_is_not') }}</b>
            <dl class="sd-props">
                <dt>{{ $T('v_settings.key_2') }}</dt><dd><code class="sd-codeline">{{ $newSource['key'] }}</code></dd>
                <dt>{{ $T('v_settings.signing_secret_only_when_signing') }}</dt><dd><code class="sd-codeline">{{ $newSource['secret'] }}</code></dd>
            </dl>
        </div></div>
        @endif

        @if(!$sourcesReady)
        <div class="sd-sub">{{ $T('v_settings.there_is_no_sender_table') }}</div>
        @else
        @foreach($sources as $src)
        <form method="post" action="{{ $Its::url('settings', 'intake-source', $src->id) }}" class="sd-card" style="margin:10px 0;padding:10px">@csrf
            <div class="sd-row" style="justify-content:space-between">
                <b>{{ $src->name }}</b>
                <span class="sd-sub">{{ $sourceKinds[$src->kind] ?? $src->kind }}{{ $T('v_settings.key') }} {{ $src->key_hint }}{{ $T('v_settings.x_4') }}{{ $src->enabled ? $T('v_settings.use') : $T('v_settings.not_in_use') }}{{ $T('v_settings.received') }} {{ $src->use_count }}@if($src->last_used_at){{ $T('v_settings.last') }} {{ $src->last_used_at }}{{ $T('v_settings.x_2') }}@endif</span>
            </div>
            <div class="sd-form-grid">
                <label for="src{{ $src->id }}-name">{{ $T('v_settings.name') }}</label><input type="text" id="src{{ $src->id }}-name" name="name" value="{{ $src->name }}" maxlength="100">
                <label for="src{{ $src->id }}-on">{{ $T('v_settings.use') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="src{{ $src->id }}-on" name="enabled" value="1" @checked($src->enabled)> {{ $T('v_settings.accept_with_this_key') }}</label>
                <label for="src{{ $src->id }}-res">{{ $T('v_settings.recovery_notices') }}</label><select id="src{{ $src->id }}-res" name="on_resolved">@foreach($onResolvedOptions as $k => $l)<option value="{{ $k }}" @selected($src->on_resolved === $k)>{{ $l }}</option>@endforeach</select>
                <label for="src{{ $src->id }}-flap">{{ $T('v_settings.flapping') }}</label><span class="sd-row"><input type="number" id="src{{ $src->id }}-flap" name="flap_minutes" value="{{ $src->flap_minutes }}" min="0" max="1440" style="width:90px"> {{ $T('v_settings.minutes_if_it_happens_again') }}</span>
                <label for="src{{ $src->id }}-asset">{{ $T('v_settings.it_assets') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="src{{ $src->id }}-asset" name="link_asset" value="1" @checked($src->link_asset)> {{ $T('v_settings.find_and_link_an_it') }}</label>
                <label for="src{{ $src->id }}-sig">{{ $T('v_settings.signature') }}</label><label class="sd-check"><input type="checkbox" class="sd-sw" id="src{{ $src->id }}-sig" name="require_signature" value="1" @checked($src->require_signature)> {{ $T('v_settings.do_not_accept_notices_without') }}<code>X-SD-Timestamp</code>{{ $T('v_settings.x_3') }}<code>X-SD-Signature</code>{{ $T('v_settings.x_2') }}</label>
                <label for="src{{ $src->id }}-ips">{{ $T('v_settings.sender_ip') }}</label><textarea id="src{{ $src->id }}-ips" name="allowed_ips" rows="2" placeholder="{{ $T('v_settings.empty_from_anywhere_one_per') }}">{{ $src->allowed_ips }}</textarea>
            </div>
            <div class="sd-row" style="margin-top:8px">
                <button class="sd-btn small" type="submit" name="do" value="save"><i class="fa fa-save" aria-hidden="true"></i>{{ $T('v_settings.save') }}</button>
                <button class="sd-btn small" type="submit" name="do" value="renew" onclick="return confirm({{ json_encode($T('v_settings.the_current_key_will_stop')) }})"><i class="fa fa-refresh" aria-hidden="true"></i>{{ $T('v_settings.make_a_new_key') }}</button>
                <button class="sd-btn small danger" type="submit" name="do" value="delete" onclick="return confirm({{ json_encode($T('v_settings.delete_this_sender_its_key')) }})"><i class="fa fa-trash" aria-hidden="true"></i>{{ $T('v_settings.delete') }}</button>
            </div>
        </form>
        @endforeach
        <form method="post" action="{{ $Its::url('settings', 'intake-source') }}" class="sd-row" style="margin-top:10px">@csrf
            <select name="kind" aria-label="{{ $T('v_settings.monitoring_tool') }}">@foreach($sourceKinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
            <input type="text" name="name" placeholder="{{ $T('v_settings.name_e_g_head_office') }}" maxlength="100" aria-label="{{ $T('v_settings.name') }}">
            <button class="sd-btn small" type="submit"><i class="fa fa-plus" aria-hidden="true"></i>{{ $T('v_settings.add_sender') }}</button>
        </form>
        @endif

        <h4 style="margin-top:16px">{{ $T('v_settings.shared_key_the_older_way') }}</h4>
        <div class="sd-sub">{{ $T('v_settings.the_single_key_used_up') }} <code>{{ $intakeMail }}</code>{{ $T('v_settings.a_postfix_pipe_and_so') }}</div>
        <dl class="sd-props">
            <dt>{{ $T('v_settings.key_header') }} <code>X-SD-Key</code>{{ $T('v_settings.x_2') }}</dt><dd><code class="sd-codeline">{{ $s['intake_key'] }}</code></dd>
        </dl>
<pre class="sd-code">curl -X POST {{ $intakeAlert }} \
 -H "{{ $T('v_settings.x_sd_key_key') }}" \
 -H "Content-Type: application/json" \
 -d '{"title":"Disk full on web01","source":"web01.example.co.jp","severity":"error","detail":"/var 98%"}'</pre>
        <div class="sd-row" style="margin-top:12px">
            <form method="post" action="{{ $Its::url('settings', 'alert-shared-key') }}">@csrf
                <input type="hidden" name="alert_shared_key" value="{{ $s['alert_shared_key'] === '1' ? '0' : '1' }}">
                <button class="sd-btn small" type="submit">{{ $s['alert_shared_key'] === '1' ? $T('v_settings.do_not_accept_alerts_with') : $T('v_settings.accept_alerts_with_the_shared') }}</button>
            </form>
            <form method="post" action="{{ $Its::url('settings', 'intake-key') }}" onsubmit="return confirm({{ json_encode($T('v_settings.the_current_key_will_stop')) }})">@csrf<button class="sd-btn small danger" type="submit"><i class="fa fa-refresh" aria-hidden="true"></i>{{ $T('v_settings.make_a_new_shared_key') }}</button></form>
        </div>
        <div class="sd-sub">{{ $T('v_settings.now_the_shared_key') }}{{ $s['alert_shared_key'] === '1' ? $T('v_settings.accepts_alerts_too') : $T('v_settings.does_not_accept_alerts') }}{{ $T('v_settings.x') }}</div>
    </div>
</div>
</div>
