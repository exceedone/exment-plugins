<?php
// ExmentAssets: every word the code and the views use is in each language, with the same
// placeholders (:name). Plain PHP, no Exment needed:
//   php assets/tools/test-words.php
$dir = dirname(__DIR__) . '/ExmentAssets';
$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};
$flat = function (array $words, string $prefix = '') use (&$flat): array {
    $out = [];
    foreach ($words as $key => $value) {
        if (is_array($value)) {
            $out += $flat($value, $prefix . $key . '.');
        } else {
            $out[$prefix . $key] = strval($value);
        }
    }

    return $out;
};
$placeholders = function (string $text): array {
    preg_match_all('/:([a-z_]+)/', $text, $m);
    $names = array_unique($m[1]);
    sort($names);

    return $names;
};

// the keys used: trans('...') in the views and Assets::trans('...') in the classes, and the
// errors given by Lending and AssetData (error.<code>)
$used = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($files as $file) {
    if (substr($file->getFilename(), -4) !== '.php' || strpos($file->getPathname(), DIRECTORY_SEPARATOR . 'lang' . DIRECTORY_SEPARATOR) !== false) {
        continue;
    }
    $text = file_get_contents($file->getPathname());
    // a key built in the code ('error.' . $code) is checked by the error codes below
    preg_match_all("/trans\\('([a-z_.]*[a-z_])'/", $text, $m);
    $used = array_merge($used, $m[1]);
    preg_match_all("/'error' => '([a-z_]+)'/", $text, $m);
    foreach ($m[1] as $code) {
        $used[] = 'error.' . $code;
    }
    preg_match_all("/'(feature\\.[a-z_]+)'/", $text, $m);
    $used = array_merge($used, $m[1]);
}
$used = array_values(array_unique($used));
sort($used);
$check('the code uses words', count($used) > 40, count($used));

$en = $flat(require $dir . '/resources/lang/en/assets.php');
foreach (['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'] as $lang) {
    $path = $dir . '/resources/lang/' . $lang . '/assets.php';
    if (!is_file($path)) {
        $check($lang . ': the file', false);
        continue;
    }
    $words = $flat(require $path);
    $missing = array_values(array_diff($used, array_keys($words)));
    $check($lang . ': every word used is there', count($missing) === 0, $missing);
    $extra = array_values(array_diff(array_keys($words), array_keys($en)));
    $check($lang . ': no word that English does not have', count($extra) === 0, $extra);
    $diff = [];
    foreach ($en as $key => $text) {
        if (isset($words[$key]) && $placeholders($words[$key]) !== $placeholders($text)) {
            $diff[] = $key;
        }
    }
    $check($lang . ': the same placeholders as English', count($diff) === 0, $diff);
    $empty = array_keys(array_filter($words, function ($t) {
        return trim($t) === '';
    }));
    $check($lang . ': no empty word', count($empty) === 0, $empty);
}

// the column of the maintenance date: named in the language of the site, whoever presses the button, with the names of
// the other languages beside it (one of the site itself would hide what an administrator renames)
function trans(string $key, array $replace = [], ?string $locale = null): string
{
    $words = require dirname(__DIR__) . '/ExmentAssets/resources/lang/' . ($locale ?? 'vi') . '/assets.php';

    return array_reduce(explode('.', explode('assets.', $key, 2)[1]), fn ($at, $part) => $at[$part], $words);
}
require $dir . '/Assets.php';
require $dir . '/Maintenance.php';
$column = App\Plugins\ExmentAssets\Maintenance::definition('ja');
$names = array_filter($column['options'], fn ($key) => str_starts_with($key, 'name_locale_'), ARRAY_FILTER_USE_KEY);
$check('the maintenance date: the name of the site', $column['column_view_name'] === '次の保守の日' && mb_strpos($column['description'], '次の保守') === 0, $column);
$check('the maintenance date: the six other languages, not the one of the site', count($names) === 6 && !isset($names['name_locale_ja'])
    && $names['name_locale_en'] === 'Next maintenance' && $names['name_locale_zh_CN'] === '下次维护日', $names);
$check('the maintenance date: a site in another language has English', App\Plugins\ExmentAssets\Maintenance::definition('fr')['column_view_name'] === 'Next maintenance');

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
