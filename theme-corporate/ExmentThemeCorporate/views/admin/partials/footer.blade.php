{{-- The company footer of the theme "Corporate" (Exment has no footer of its own). Its company name and
     links are set on Appearance (theme.json "settings", Exment 7.4: Theme::values()); on Exment 7.3.3,
     which has no such page, the defaults of theme.json are used. --}}
@php
    $exmCorpTheme = \Exceedone\Exment\Services\Site\Theme::class;
    if (method_exists($exmCorpTheme, 'values')) {
        $exmCorpValues = $exmCorpTheme::values();
        $exmCorpLinks = (array) ($exmCorpValues['settings']['footer_links'] ?? []);
        $exmCorpName = strval($exmCorpValues['settings']['company_name'] ?? '') ?: $exmCorpValues['site_name'];
        $exmCorpYear = $exmCorpValues['year'];
    } else {
        $exmCorpSettings = (array) ($exmCorpTheme::definition(strval($exmCorpTheme::folder('ExmentThemeCorporate')))['settings'] ?? []);
        $exmCorpLinks = (array) ($exmCorpSettings['footer_links']['default'] ?? []);
        $exmCorpName = strval(\Exceedone\Exment\Model\System::site_name());
        $exmCorpYear = date('Y');
    }
    $exmCorpLinks = array_filter($exmCorpLinks, function ($link) {
        // http(s), a path of the site or a place on the page only (Exment 7.4 cleans them already)
        return is_array($link) && isset($link['label'], $link['url']) && preg_match('#\A(https?://|/|\#)#', strval($link['url']));
    });
@endphp
<footer class="main-footer exm-corp-footer">
    <div class="exm-corp-footer-inner">
        <span class="exm-corp-footer-name">&copy; {{ $exmCorpYear }} {{ $exmCorpName }}</span>
        @if(count($exmCorpLinks) > 0)
        <nav class="exm-corp-footer-links" aria-label="footer">
            @foreach($exmCorpLinks as $link)
            <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
            @endforeach
        </nav>
        @endif
    </div>
</footer>
