<?php
// Exment Plugin Groupware: the words of the screens (GwText) in the user's language, and the
// views that use $t define it before they use it. Plain PHP (a small app() for the locale):
//   php groupware/tools/test-gw-text.php
$GLOBALS['gw_test_locale'] = 'ja';
if (!function_exists('app')) {
    function app()
    {
        return new class () {
            public function getLocale()
            {
                return $GLOBALS['gw_test_locale'];
            }
        };
    }
}
require __DIR__ . '/../ExmentGroupware/GwText.php';

use App\Plugins\ExmentGroupware\GwText;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : '  ' . var_export($extra, true), "\n";
    $cond ? $ok++ : $bad++;
};
$dir = __DIR__ . '/../ExmentGroupware';
$ja = require $dir . '/resources/lang/ja/groupware.php';
$en = require $dir . '/resources/lang/en/groupware.php';

// the lines of a page's script: the user's language wins (Japanese was read as English before)
$GLOBALS['gw_test_locale'] = 'ja';
$check('group in ja: Japanese', (GwText::group('chat')['rooms'] ?? null) === $ja['chat']['rooms'], GwText::group('chat')['rooms'] ?? null);
$check('group mail in ja: Japanese', (GwText::group('mail')['new_mail'] ?? null) === $ja['mail']['new_mail'], GwText::group('mail')['new_mail'] ?? null);
$check('get in ja', GwText::get('chat.rooms') === $ja['chat']['rooms']);
$GLOBALS['gw_test_locale'] = 'en';
$check('group in en: English', (GwText::group('chat')['rooms'] ?? null) === $en['chat']['rooms'], GwText::group('chat')['rooms'] ?? null);
$check('get in en', GwText::get('chat.rooms') === $en['chat']['rooms']);
$GLOBALS['gw_test_locale'] = 'de';
$de = require $dir . '/resources/lang/de/groupware.php';
$check('group in de: German', (GwText::group('chat')['rooms'] ?? null) === $de['chat']['rooms'], GwText::group('chat')['rooms'] ?? null);

// the comment on a record after an edit in Office, in each language the plugin has
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $loc) {
    $GLOBALS['gw_test_locale'] = $loc;
    $lines = require $dir . '/resources/lang/' . $loc . '/groupware.php';
    $edited = GwText::get('office_comment.edited', ['name' => 'plan.docx']);
    $before = GwText::get('office_comment.before', ['url' => 'http://example.invalid/files/1']);
    $check("office comment in $loc", isset($lines['office_comment']['edited'], $lines['office_comment']['before'])
        && strpos($edited, 'plan.docx') !== false && strpos($before, 'http://example.invalid/files/1') !== false, [$edited, $before]);
}

// the keys of ja and en are the same
$flat = function (array $a, string $p = '') use (&$flat): array {
    $o = [];
    foreach ($a as $k => $v) {
        $o = array_merge($o, is_array($v) ? $flat($v, $p . $k . '.') : [$p . $k]);
    }
    return $o;
};
$check('ja and en have the same keys', array_values(array_diff($flat($ja), $flat($en))) === [] && array_values(array_diff($flat($en), $flat($ja))) === [],
    [array_values(array_diff($flat($ja), $flat($en))), array_values(array_diff($flat($en), $flat($ja)))]);

// the other 5 languages have every line of en, with the same :placeholders (a line missing in a
// language was shown in English: the screens were partly English in de, es, ko, vi and zh_CN)
$value = function (array $a, string $key) {
    foreach (explode('.', $key) as $part) {
        $a = is_array($a) && array_key_exists($part, $a) ? $a[$part] : null;
    }
    return $a;
};
$marks = function ($text): array {
    preg_match_all('/:[A-Za-z_]+/', strval($text), $m);
    $m = $m[0];
    sort($m);
    return $m;
};
foreach (['de', 'es', 'ko', 'vi', 'zh_CN'] as $loc) {
    $lines = require $dir . '/resources/lang/' . $loc . '/groupware.php';
    $missing = array_values(array_diff($flat($en), $flat($lines)));
    $extra = array_values(array_diff($flat($lines), $flat($en)));
    $check("$loc has the keys of en", $missing === [] && $extra === [], [array_slice($missing, 0, 5), array_slice($extra, 0, 5)]);
    $differ = [];
    foreach ($flat($en) as $key) {
        if ($marks($value($en, $key)) !== $marks($value($lines, $key))) {
            $differ[] = $key;
        }
    }
    $check("$loc has the placeholders of en", $differ === [], array_slice($differ, 0, 5));
    $kana = [];
    foreach ($flat($lines) as $key) {
        if (preg_match('/[\x{3040}-\x{30FF}]/u', strval($value($lines, $key)))) {
            $kana[] = $key;
        }
    }
    $check("$loc has no kana", $kana === [], array_slice($kana, 0, 5));
}

// a view that uses $t('...') defines $t before the first use
foreach (glob($dir . '/resources/views/*.blade.php') as $view) {
    $src = (string) file_get_contents($view);
    $use = strpos($src, '$t(');
    if ($use === false) {
        continue;
    }
    $def = strpos($src, '$t = function');
    $check('$t defined before its use: ' . basename($view), $def !== false && $def < $use, [$def, $use]);
}

echo "\n", $bad === 0 ? "all passed ($ok)" : "$bad failed, $ok passed", "\n";
exit($bad === 0 ? 0 : 1);
