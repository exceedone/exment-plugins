{{-- Exment Plugin Groupware: the top page. Web mail, and the state of the browser Office (ibisOffice) and its installation. --}}
@php
    $t = function ($k, $a = []) { return \App\Plugins\ExmentGroupware\GwText::get('page.' . $k, $a); };
@endphp
{{-- the manual of the plugin, in the language of the user --}}
<p style="text-align:right;margin:0 0 8px"><a href="{{ \App\Plugins\ExmentGroupware\ManualLink::url() }}" target="_blank" rel="noopener"><i class="fa fa-question-circle" aria-hidden="true"></i> {{ \App\Plugins\ExmentGroupware\ManualLink::label() }}</a></p>
@if ($mail_used)
<div class="box card">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('web_mail') }}</h3></div>
    <div class="box-body">
        <p>{{ $t('mail_lead') }}</p>
        @if (!$mail_ready)
            <p class="text-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('no_table') }}</p>
        @else
            <a href="{{ $mail_url }}" class="btn btn-primary"><i class="fa fa-inbox" aria-hidden="true"></i> {{ $t('open_mail') }}</a>
            <a href="{{ $mail_url }}/accounts" class="btn btn-default">{{ $mail_accounts ? $t('accounts_n', ['n' => $mail_accounts]) : $t('add_account') }}</a>
        @endif
    </div>
</div>
@elseif ($feature_url)
<div class="box card">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-envelope-o" aria-hidden="true"></i> {{ $t('web_mail') }}</h3></div>
    <div class="box-body">
        <p>{{ $t('mail_off_1') }}<a href="{{ $feature_url }}">{{ $t('mail_off_link') }}</a>{{ $t('mail_off_2') }}</p>
    </div>
</div>
@endif

<div class="box card">
    <div class="box-header with-border"><h3 class="box-title"><i class="fa fa-file-word-o" aria-hidden="true"></i> {{ $t('office_title') }}</h3></div>
    <div class="box-body">
        <p>{{ $t('office_lead', ['ext' => implode($t('list_sep'), array_map(function ($e) { return '.' . $e; }, $extensions))]) }}</p>

        <table class="table table-condensed" style="max-width:720px">
            <tr><th style="width:200px">ibisOffice</th><td>{{ $version }}{{ $t('vendor') }}</td></tr>
            <tr><th>{{ $t('state') }}</th><td>
                @if ($custom_url)
                    {{ $t('custom_url') }} <code>{{ $custom_url }}</code>
                @elseif ($installed)
                    <span class="text-success"><i class="fa fa-check" aria-hidden="true"></i> {{ $t('installed') }}</span>
                @elseif ($update_available)
                    <span class="text-warning"><i class="fa fa-arrow-circle-up" aria-hidden="true"></i> {{ $t('update_available', ['active' => $active_version, 'version' => $version]) }}</span>
                @else
                    <span class="text-warning"><i class="fa fa-exclamation-triangle" aria-hidden="true"></i> {{ $t('not_installed') }}</span>
                @endif
            </td></tr>
            <tr><th>{{ $t('files') }}</th><td>
                @if ($file_server_url)
                    <a href="{{ $file_server_url }}">{{ $t('open_files') }}</a>
                @else
                    {{ $t('no_files') }}
                @endif
            </td></tr>
            <tr><th>{{ $t('browsers') }}</th><td>{{ $t('browsers_list') }}</td></tr>
        </table>

        @if ($can_install && !$custom_url && !empty($problems))
            <div class="alert alert-warning" style="max-width:720px">
                <p><strong>{{ $t('cannot_install') }}</strong></p>
                <ul style="margin-bottom:6px">@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                <p style="margin:0">{{ $elsewhere }}</p>
            </div>
        @endif
        @if ($can_install && !$custom_url)
            <form method="post" action="{{ $install_url }}" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = {{ json_encode($t('installing'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) }};">
                <input type="hidden" name="_token" value="{{ csrf_token() }}">
                <button type="submit" class="btn btn-primary">{{ $installed ? $t('reinstall', ['version' => $version]) : ($update_available ? $t('update', ['version' => $version]) : $t('install', ['version' => $version])) }}</button>
                <span class="help-block" style="display:inline-block;margin-left:8px">{{ $t('install_help') }}</span>
            </form>
        @endif

        <hr>
        <p class="text-muted" style="font-size:12px;margin:0">
            Powered by <a href="{{ $project_url }}" target="_blank" rel="noopener">ibisOffice</a>.
            {{ $t('license_1') }}<a href="{{ $project_url }}" target="_blank" rel="noopener">{{ $project_url }}</a>{{ $t('license_2') }}
        </p>
    </div>
</div>
