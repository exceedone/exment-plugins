<?php
// ExmentSupportDesk: the names it gives a site in the other languages (SdNames): the tables,
// their descriptions, the columns, the choices and the board view of the template, and the kinds
// and groups of the boxes on the screens. Plain PHP, no Exment needed (CI):
//   php support-desk/tools/test-names.php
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
if (!function_exists('array_get')) {
    function array_get($array, $key, $default = null)
    {
        foreach (explode('.', strval($key)) as $part) {
            if (!is_array($array) || !array_key_exists($part, $array)) {
                return $default;
            }
            $array = $array[$part];
        }
        return $array;
    }
}

use App\Plugins\ExmentSupportDesk\Lang;
use App\Plugins\ExmentSupportDesk\Queue;
use App\Plugins\ExmentSupportDesk\Schema;
use App\Plugins\ExmentSupportDesk\SdNames;

$ok = 0;
$bad = 0;
$check = function (string $label, bool $cond, string $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : "  $extra", "\n";
    $cond ? $ok++ : $bad++;
};

$template = Schema::template();
$tables = [];
foreach ($template['custom_tables'] as $table) {
    $tables[$table['table_name']] = $table;
}
$columns = function (string $table) use ($tables) {
    $out = [];
    foreach ($tables[$table]['custom_columns'] as $column) {
        $out[$column['column_name']] = $column;
    }
    return $out;
};

// 1. every table, its description and every column has its name in each language
$missing = [];
foreach ($tables as $name => $table) {
    foreach (SdNames::LOCALES as $locale) {
        if (empty($table['options']['name_locale_' . $locale])) {
            $missing[] = "$name $locale";
        }
        if (!empty($table['description']) && empty($table['options']['description_locale_' . $locale])) {
            $missing[] = "$name description $locale";
        }
        foreach ($table['custom_columns'] as $column) {
            if (empty($column['options']['name_locale_' . $locale])) {
                $missing[] = "$name.{$column['column_name']} $locale";
            }
        }
    }
}
$check('every table, description and column in ' . implode(', ', SdNames::LOCALES), $missing === [], implode('; ', array_slice($missing, 0, 5)));
$check('the tickets in Vietnamese', ($tables['sd_ticket']['options']['name_locale_vi'] ?? '') === Lang::in('vi', 'names.table.sd_ticket'));
$check('the names stored stay Japanese', $tables['sd_ticket']['table_view_name'] === Lang::in('ja', 'names.table.sd_ticket'));

// 2. the choices: the same values in the same order, the texts of the language
$status = $columns('sd_ticket')['status']['options'];
$values = function (string $raw) {
    return array_map(function ($l) {
        return explode(',', $l, 2)[0];
    }, array_filter(explode("\n", $raw)));
};
foreach (SdNames::LOCALES as $locale) {
    $local = strval($status['select_item_valtext_locale_' . $locale] ?? '');
    $check("the statuses in $locale have the same values", $local !== '' && $values($local) === $values($status['select_item_valtext']), $local);
}
$check('a status in English', strpos(strval($status['select_item_valtext_locale_en'] ?? ''), 'new,' . Lang::in('en', 'names.option.sd_ticket.status.new')) === 0);

// 3. the board view
$view = $template['custom_views'][0];
$check('the board view in Korean', ($view['options']['name_locale_ko'] ?? '') === Lang::in('ko', 'names.view.its0kanban0status001'));

// 4. the kinds and the groups of the boxes on the screens; the choices of the column stay Japanese
$check('kindLabels() stays Japanese (the choices of the column)', Queue::kindLabels()['it_internal'] === Queue::KINDS['it_internal'][0]);
foreach (['kindNames' => array_keys(Queue::KINDS), 'groupNames' => array_keys(Queue::GROUPS)] as $method => $keys) {
    $names = Queue::$method();
    $check("$method() has every key", array_keys($names) === $keys);
}

// 5. every language has the names of the template (the lines SdNames reads)
foreach (SdNames::LOCALES as $locale) {
    $none = [];
    foreach ($tables as $name => $table) {
        if (Lang::in($locale, "names.table.$name") === null) {
            $none[] = $name;
        }
    }
    foreach (array_keys(Queue::GROUPS) as $group) {
        if (Lang::in($locale, "names.queue_group.$group") === null) {
            $none[] = "group $group";
        }
    }
    $check("$locale has the names", $none === [], implode(', ', $none));
}

echo "\n$ok OK, $bad NG\n";
exit($bad === 0 ? 0 : 1);
