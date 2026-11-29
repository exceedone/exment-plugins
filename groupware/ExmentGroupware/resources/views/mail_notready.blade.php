{{-- Exment Plugin Groupware: the Web mail table is not there yet (the plugin was copied in by hand, without its migration). --}}
@php
    $t = function ($k, $a = []) { return \App\Plugins\ExmentGroupware\GwText::get('page.' . $k, $a); };
@endphp
<div class="box card">
    <div class="box-body">
        <p><i class="fa fa-exclamation-triangle text-warning" aria-hidden="true"></i> {{ $t('notready') }}</p>
        <p>{{ $t('notready_1') }}<code>php artisan migrate --path={{ $t('notready_folder') }}/database/migrations --realpath</code>{{ $t('notready_2') }}</p>
        <a href="{{ $plugin_url }}" class="btn btn-default">{{ $t('back') }}</a>
    </div>
</div>
