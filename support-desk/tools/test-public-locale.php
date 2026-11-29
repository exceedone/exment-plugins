<?php
// Exment Plugin Support Desk: the language of the pages without login (PublicLocale), and the
// words of the screens around values. Plain PHP:
//   php support-desk/tools/test-public-locale.php
require __DIR__ . '/../ExmentSupportDesk/PublicLocale.php';

use App\Plugins\ExmentSupportDesk\PublicLocale as L;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
    $cond ? $ok++ : $bad++;
};

// the order: the link, its cookie, the cookie of Exment's login page, the browser, the site
$check('nothing: the site', L::choose(null, null, null, null, 'ja') === 'ja');
$check('browser en-US', L::choose(null, null, null, 'en-US,en;q=0.9', 'ja') === 'en');
$check('browser ja first', L::choose(null, null, null, 'ja,en-US;q=0.8', 'en') === 'ja');
$check('browser by q, not by place', L::choose(null, null, null, 'en;q=0.5, ja;q=0.9', 'en') === 'ja');
$check('browser: another language is the site', L::choose(null, null, null, 'de-DE,de;q=0.9', 'ja') === 'ja');
$check('browser: another first, then en', L::choose(null, null, null, 'fr-FR,fr;q=0.9,en;q=0.5', 'ja') === 'en');
$check('browser: q=0 is no', L::choose(null, null, null, 'en;q=0', 'ja') === 'ja');
$check('browser: * is no language', L::choose(null, null, null, '*', 'ja') === 'ja');
$check('cookie wins over the browser', L::choose(null, 'ja', null, 'en-US', 'en') === 'ja');
$check('cookie en', L::choose(null, 'en', null, 'ja', 'ja') === 'en');
$check('cookie of the login page', L::choose(null, null, 'en', 'ja', 'ja') === 'en');
$check('cookie of the link wins over the login page', L::choose(null, 'ja', 'en', null, 'en') === 'ja');
$check('link wins over all', L::choose('en', 'ja', 'ja', 'ja', 'ja') === 'en');
$check('link to another language: not used', L::choose('de', null, null, null, 'ja') === 'ja');
$check('bad cookie: not used', L::choose(null, '<script>', null, null, 'ja') === 'ja');
$check('match: EN_gb', L::match('EN_gb') === 'en');
$check('match: zh_CN is not a screen language', L::match('zh_CN') === null);
$check('match: junk', L::match('en;drop') === null && L::match('') === null && L::match(null) === null);

// the pages without login say their language
foreach (['_layout', 'chat', 'call'] as $v) {
    $src = (string) file_get_contents(__DIR__ . '/../ExmentSupportDesk/resources/views/public/' . $v . '.blade.php');
    $check("<html lang> of public/$v", strpos($src, 'PublicLocale::htmlLang()') !== false && strpos($src, '<html lang="ja">') === false);
}
$routes = (string) file_get_contents(__DIR__ . '/../ExmentSupportDesk/PublicRoutes.php');
$check('the public pages, the chat window and the call page choose the language', substr_count($routes, 'PublicLocale::class') === 3);

// Blade prints "@{{" as it is: an "@" right before an echo shows the code
foreach (glob(__DIR__ . '/../ExmentSupportDesk/resources/views/{,public/}*.blade.php', GLOB_BRACE) as $view) {
    $src = (string) file_get_contents($view);
    $check('no "@{{" in ' . basename($view), strpos($src, '@{{') === false);
}

// English lines put right before a value or the next line end with a space
$en = require __DIR__ . '/../ExmentSupportDesk/resources/lang/en/sd.php';
$glued = [
    'p_publiccontroller.your_ticket_number_is', 'p_publiccontroller.x_2', 'p_publiccontroller.we_sent_a_confirmation_mail',
    'p_publiccontroller.we_could_not_send_the', 'p_desk.problem', 'p_desk.x_2', 'p_desk.x_4', 'p_desk.fields_that_cannot_be_on',
    'v_boxes.allowed_sites', 'v_boxes.the_flow_sla_and_fields', 'v_nav.the_plugin_has_been_updated', 'v_nav.the_setting_that_checks_the',
    'v_dashboard.x_2', 'v_public_faq.nothing_found', 'v_settings.the_first_name_in_the', 'v_settings.tickets_from_mail_are_marked',
];
foreach ($glued as $key) {
    [$g, $k] = explode('.', $key, 2);
    $v = $en[$g][$k] ?? null;
    $check("space at the end: $key", is_string($v) && substr($v, -1) === ' ', $v);
}

echo "\n", $bad === 0 ? "all passed ($ok)" : "$bad failed, $ok passed", "\n";
exit($bad === 0 ? 0 : 1);
