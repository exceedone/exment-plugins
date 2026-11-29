{{-- Exment Plugin Groupware: in the preview of an Office file while ibisOffice is not installed (system administrators only). --}}
@php
    $t = function ($k, $a = []) { return \App\Plugins\ExmentGroupware\GwText::get('office.' . $k, $a); };
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ibisOffice</title>
<style>
    body { margin: 0; font: 14px/1.7 -apple-system, BlinkMacSystemFont, "Segoe UI", "Hiragino Sans", "Noto Sans JP", Meiryo, sans-serif; color: #333; background: #fff; }
    .box { max-width: 640px; margin: 24px auto; padding: 0 16px; }
    h1 { font-size: 16px; margin: 0 0 8px; }
    p { margin: 0 0 10px; }
    ul { margin: 0 0 10px; padding-left: 20px; }
    .warn { color: #8a6d3b; background: #fcf8e3; border: 1px solid #faebcc; border-radius: 4px; padding: 8px 12px; margin: 0 0 12px; }
    .btn { display: inline-block; padding: 6px 14px; border-radius: 4px; background: #3c8dbc; color: #fff; text-decoration: none; }
    .muted { color: #777; font-size: 12px; }
</style>
</head>
<body>
<div class="box">
    @if ($installed)
        <h1>{{ $t('installed') }}</h1>
        <p>{{ $t('reopen') }}</p>
    @else
        <h1>{{ $t('missing_title') }}</h1>
        <p>{{ $t('missing_lead', ['version' => $version]) }}</p>
        <p>{{ $t('missing_needs') }}</p>
        @if (!empty($problems))
            <div class="warn">
                <p><strong>{{ $t('cannot_install') }}</strong></p>
                <ul>@foreach ($problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                <p style="margin:0">{{ $elsewhere }}</p>
            </div>
        @endif
        <p><a class="btn" href="{{ $install_url }}" target="_top">{{ $t('to_install') }}</a></p>
        <p class="muted">{{ $t('powered') }}</p>
    @endif
</div>
</body>
</html>
