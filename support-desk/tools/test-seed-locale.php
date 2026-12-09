<?php
// ExmentSupportDesk: the first data in the language of the person who sets it up (SdSeeds): every
// row of Schema::seeds() and Schema::inquiryBoxes() has a key and its words in every language of
// the lang files; the placeholders of the templates stay; Japanese is the one in Schema. Plain PHP,
// no Exment needed (CI):
//   php support-desk/tools/test-seed-locale.php
$dir = dirname(__DIR__) . '/ExmentSupportDesk';
spl_autoload_register(function ($class) use ($dir) {
    $prefix = 'App\\Plugins\\ExmentSupportDesk\\';
    if (strpos($class, $prefix) === 0) {
        $file = $dir . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

use App\Plugins\ExmentSupportDesk\Lang;
use App\Plugins\ExmentSupportDesk\SdSeeds;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// the rows of Schema (read from its source: Schema needs Exment)
$schema = (string) file_get_contents("$dir/Schema.php");
$start = strpos($schema, 'public static function seeds()');
$end = strpos($schema, 'protected static function addInquiryBoxes()');
$part = substr($schema, $start, $end - $start);
preg_match_all("/\\['_seed' => '([a-z_]+)', '(name|title)' => '/", $part, $m, PREG_SET_ORDER);
$check('every row of the first data has a key (20)', count($m) === 20, count($m));
preg_match_all("/\\['(name|title)' => '/", $part, $all);
$check('no row without a key', count($all[0]) === 0, count($all[0]));

// the groups of the keys, as Schema::seedGroups() gives them (the order of seeds())
$groups = [];
foreach ($m as $row) {
    $key = $row[1];
    if (in_array($key, ['standard', 'premium'], true)) {
        $groups[] = ['sla', $key, ['name']];
    } elseif (in_array($key, ['received', 'details', 'resolved'], true)) {
        $groups[] = ['template', $key, ['name', 'body']];
    } elseif ($row[2] === 'title') {
        $groups[] = ['knowledge', $key, ['title', 'body', 'keywords']];
    } else {
        $groups[] = ['box', $key, ['name', 'description']];
    }
}

$locales = array_values(array_diff(scandir("$dir/resources/lang"), ['.', '..', 'ja']));
foreach ($locales as $locale) {
    $missing = [];
    $japanese = [];
    foreach ($groups as [$group, $key, $fields]) {
        foreach ($fields as $field) {
            $word = Lang::in($locale, "seed.$group.$key.$field");
            if ($word === null) {
                $missing[] = "$group.$key.$field";
            } elseif ($locale !== 'zh_CN' && preg_match('/[\x{3040}-\x{30ff}]/u', $word) === 1) {
                $japanese[] = "$group.$key.$field";
            }
        }
    }
    $check("$locale: every word of the first data", $missing === [], $missing);
    $check("$locale: no kana in them", $japanese === [], $japanese);
    foreach (['received' => ['{name}', '{ticket_no}', '{link}'], 'resolved' => ['{name}', '{subject}']] as $key => $holders) {
        $body = (string) Lang::in($locale, "seed.template.$key.body");
        $check("$locale: the template $key keeps " . implode(' ', $holders), array_reduce($holders, fn ($ok, $h) => $ok && strpos($body, $h) !== false, true));
    }
}

// ja: the lang file has the same words as Schema (SdSeeds uses the ones of Schema for ja)
$schemaWords = [];
foreach (explode("\n", $part) as $line) {
    if (preg_match("/\\['_seed' => '([a-z_]+)'/", $line, $k) !== 1) {
        continue;
    }
    preg_match_all("/'(name|description|body|title|keywords)' => ('(?:[^'\\\\]|\\\\.)*'|\"(?:[^\"\\\\]|\\\\.)*\")/", $line, $f, PREG_SET_ORDER);
    foreach ($f as [, $field, $literal]) {
        $schemaWords[$k[1]][$field] = eval('return ' . $literal . ';');
    }
}
$differ = [];
foreach ($groups as [$group, $key, $fields]) {
    foreach ($fields as $field) {
        if (Lang::in('ja', "seed.$group.$key.$field") !== ($schemaWords[$key][$field] ?? null)) {
            $differ[] = "$group.$key.$field";
        }
    }
}
$check('ja: every word of the first data, the same as Schema', $differ === [], $differ);

// a row in a language: its words, without its key; Japanese as it is; a language without the words: English
$row = ['_seed' => 'received', 'name' => '受付しました', 'body' => '{name} 様', 'set_status' => 'open'];
$en = SdSeeds::row('template', $row, 'en');
$check('en: the words, the other values kept, no key', $en['name'] === 'Received' && strpos($en['body'], 'Dear {name}') === 0 && $en['set_status'] === 'open' && !isset($en['_seed']), $en);
$vi = SdSeeds::row('template', $row, 'vi');
$check('vi: the words', $vi['name'] === 'Đã tiếp nhận', $vi);
$ja = SdSeeds::row('template', $row, 'ja');
$check('ja: as it is, no key', $ja === ['name' => '受付しました', 'body' => '{name} 様', 'set_status' => 'open'], $ja);
$fr = SdSeeds::row('template', $row, 'fr');
$check('a language without the words (fr): English', $fr['name'] === 'Received', $fr);
$plain = SdSeeds::row('box', ['name' => 'X', 'kind' => 'it_internal'], 'en');
$check('a row without a key: as it is', $plain === ['name' => 'X', 'kind' => 'it_internal'], $plain);
$all = SdSeeds::all(['sd_sla' => [['_seed' => 'standard', 'name' => '標準', 'is_default' => '1']]], ['sd_sla' => 'sla'], 'de');
$check('all(): the tables in a language', $all === ['sd_sla' => [['name' => 'Standard', 'is_default' => '1']]], $all);

echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
exit($bad === 0 ? 0 : 1);
