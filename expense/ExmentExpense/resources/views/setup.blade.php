@php
    $t = fn (string $key, array $replace = []) => \App\Plugins\ExmentExpense\Pack::trans('setup.' . $key, $replace);
@endphp
<link rel="stylesheet" href="{{ $css }}">
<div class="ep">
    <div class="ep-head">
        <h2>{{ $t('title') }}</h2>
        @if ($ready)
            <a class="ep-btn" href="{{ $base }}">{{ $t('to_list') }}</a>
        @endif
    </div>

    <div class="ep-card">
        <h3>{{ $t('needed') }}</h3>
        @unless ($ready)
            <p>{{ $t('incomplete') }}</p>
        @endunless
        <table class="ep-table ep-setup">
            @foreach ($checks as $check)
                <tr>
                    <td class="ep-center">
                        <span class="ep-badge {{ $check['ok'] ? 'ep-done' : 'ep-draft' }}">{{ $check['ok'] ? $t('yes') : $t('no') }}</span>
                    </td>
                    <td>{{ $check['label'] }}</td>
                    <td class="ep-muted">{{ $check['note'] }}</td>
                </tr>
            @endforeach
        </table>
        {{-- one press is enough: the second one would only wait for the first --}}
        <form method="post" action="{{ $base }}/setup" onsubmit="this.querySelector('button').disabled = true">
            {{ csrf_field() }}
            <button class="ep-btn ep-blue">{{ $t('run') }}</button>
            <span class="ep-muted">{{ $t('run_note') }}</span>
        </form>
        @if ($ready)
            <p class="ep-note">{{ $t('rules_note') }}</p>
        @endif
    </div>

    @if ($ready)
        <div class="ep-card">
            <h3>{{ $t('project') }}</h3>
            <form method="post" action="{{ $base }}/setup/label" class="ep-foot">
                {{ csrf_field() }}
                <span class="ep-muted">{{ $t('project_note') }}</span>
                <input type="text" name="project_label" value="{{ $projectLabel }}" maxlength="30" required aria-label="{{ $t('project_label') }}" style="width: 220px">
                <button class="ep-btn">{{ $t('project_save') }}</button>
            </form>
        </div>
        <div class="ep-card">
            <h3>{{ $t('viewers') }}</h3>
            <p>{{ $t('viewers_note') }}</p>
        </div>
        <div class="ep-card">
            <h3>{{ $t('ocr') }}</h3>
            <p><span class="ep-badge {{ $ocr ? 'ep-done' : 'ep-draft' }}">{{ $ocr ? $t('ocr_on') : $t('ocr_off') }}</span> {{ $ocr ? $t('ocr_on_note') : $t('ocr_off_note', $ocrNames) }}</p>
            @if (count($ocrClosed) > 0)
                <p class="ep-note ep-yellow">{{ $t('ocr_closed', ['tables' => implode($t('list_gap'), $ocrClosed), 'page' => exmtrans('ai_tables.open'), 'level' => exmtrans('ai_tables.read')]) }}</p>
            @endif
        </div>
    @endif
</div>
