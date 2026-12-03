{{-- The company footer of the theme "Corporate" (Exment has no footer of its own). The links come from
     "settings" of theme.json until Appearance has a place to set them. --}}
@php
    $exmCorpFolder = \Exceedone\Exment\Services\Site\Theme::folder('ExmentThemeCorporate');
    $exmCorpSettings = (array) (\Exceedone\Exment\Services\Site\Theme::definition(strval($exmCorpFolder))['settings'] ?? []);
    $exmCorpLinks = array_filter((array) ($exmCorpSettings['footer_links'] ?? []), function ($link) {
        // http(s) or a path of the site only
        return is_array($link) && isset($link['label'], $link['url']) && preg_match('#\A(https?://|/|\#)#', strval($link['url']));
    });
@endphp
<footer class="main-footer exm-corp-footer">
    <div class="exm-corp-footer-inner">
        <span class="exm-corp-footer-name">&copy; {{ date('Y') }} {{ \Exceedone\Exment\Model\System::site_name() }}</span>
        @if(count($exmCorpLinks) > 0)
        <nav class="exm-corp-footer-links" aria-label="footer">
            @foreach($exmCorpLinks as $link)
            <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
            @endforeach
        </nav>
        @endif
    </div>
</footer>
