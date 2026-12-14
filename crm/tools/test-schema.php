<?php
// ExmentCRM: the columns it adds to the sales pack, and the rule "only when the table has no
// column of that name". Plain PHP, no Exment needed (CI):
//   php crm/tools/test-schema.php
//   php crm/tools/test-schema.php --exment <templates/sales_pack/config.json of Exment 7.3.1>
// The names, types, keys of the choices, defaults and target tables must be the ones of
// Exment's sales pack (7.3.1), so that Exment finds the columns the plugin made on 7.3.0 and
// makes nothing twice. tools/fixtures/sales-pack-columns.json is the copy of Exment's; with
// --exment the file of Exment itself is read too.
$dir = dirname(__DIR__) . '/ExmentCRM';
require $dir . '/Crm.php';
require $dir . '/Schema.php';

use App\Plugins\ExmentCRM\Crm;
use App\Plugins\ExmentCRM\Schema;

$bad = 0;
$check = function (string $name, bool $ok, $extra = null) use (&$bad) {
    echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $bad++;
    }
};

// what the plugin makes, in the shape of the fixture
$ours = [];
foreach (Schema::salesColumns() as $table => $columns) {
    foreach ($columns as [$name, $label, $type, $options]) {
        $row = ['column_name' => $name, 'column_type' => $type];
        if (isset($options['valtext'])) {
            $row['choices'] = array_map('strval', array_keys($options['valtext']));
        }
        if (isset($options['default'])) {
            $row['default'] = $options['default'];
        }
        if (isset($options['select_target_table_name'])) {
            $row['select_target_table_name'] = $options['select_target_table_name'];
        }
        // the names in the 7 languages (resources/lang/<locale>/sales_pack.php)
        foreach (Schema::LOCALES as $locale) {
            $entry = Schema::names($locale)[$table][$name] ?? [];
            $row['names'][$locale] = $entry['name'] ?? null;
            if (isset($options['valtext'])) {
                $row['choice_names'][$locale] = $entry['choices'] ?? null;
            }
        }
        $ours[$table][] = $row;
    }
}

$fixture = json_decode((string) file_get_contents(__DIR__ . '/fixtures/sales-pack-columns.json'), true);
$check('the fixture of Exment reads', is_array($fixture) && is_array($fixture['tables'] ?? null));
$check('the columns are those of Exment\'s sales pack, with their names in the 7 languages (fixture)', ($fixture['tables'] ?? null) == $ours, ['plugin' => $ours, 'exment' => $fixture['tables'] ?? null]);
foreach (Schema::LOCALES as $locale) {
    $check("$locale: resources/lang/$locale/sales_pack.php", is_file(dirname(__DIR__) . "/ExmentCRM/resources/lang/$locale/sales_pack.php"));
}

// the names a site gets: its default language, else en; the others as the names in other languages
$de = Schema::localize(Schema::salesColumns(), 'de');
$lost = $de['sales_deal'][1];
$check('de: the name and the choices in German', $lost[1] === 'Verlustgrund'
    && ($lost[3]['valtext'] ?? null) === ['price' => 'Preis', 'feature' => 'Funktionen', 'timing' => 'Zeitpunkt', 'competitor' => 'Wettbewerber', 'other' => 'Sonstiges'], $lost);
$check('de: the names in the other 6 languages (name_locale_*), not de', ($lost[3]['name_locale_ja'] ?? null) === '失注の理由'
    && ($lost[3]['name_locale_en'] ?? null) === 'Lost reason' && !isset($lost[3]['name_locale_de'])
    && count(array_filter(array_keys($lost[3]), function ($k) {
        return strpos($k, 'name_locale_') === 0;
    })) === 6, $lost[3]);
$fr = Schema::localize(Schema::salesColumns(), 'fr');
$check('a language the pack does not have: en', $fr['sales_deal'][0][1] === 'Won date' && Schema::localeOf('fr') === 'en' && Schema::localeOf('zh_CN') === 'zh_CN', $fr['sales_deal'][0]);
$ja = Schema::localize(Schema::salesColumns(), 'ja');
$check('ja: the names of Exment\'s config.json', $ja['sales_activity'][1][1] === '相手の担当者' && ($ja['sales_quote_detail'][0][3]['valtext']['8'] ?? null) === '8%（軽減税率）', $ja['sales_activity'][1]);
$check('localize keeps the keys, types and settings', array_map(function ($list) {
    return array_map(function ($c) {
        return [$c[0], $c[2], array_keys($c[3]['valtext'] ?? []), $c[3]['default'] ?? null, $c[3]['select_target_table_name'] ?? null];
    }, $list);
}, $de) === array_map(function ($list) {
    return array_map(function ($c) {
        return [$c[0], $c[2], array_keys($c[3]['valtext'] ?? []), $c[3]['default'] ?? null, $c[3]['select_target_table_name'] ?? null];
    }, $list);
}, Schema::salesColumns()));

// the file of Exment itself
// the arguments of the command line (set by PHP on the command line; said so for PHPStan)
$argv = $_SERVER['argv'] ?? [];
$pos = array_search('--exment', $argv, true);
if ($pos !== false) {
    $path = (string) ($argv[$pos + 1] ?? '');
    $config = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;
    $check("Exment's config.json reads ($path)", is_array($config));
    $theirs = [];
    foreach ((array) ($config['custom_tables'] ?? []) as $table) {
        foreach ((array) ($table['custom_columns'] ?? []) as $column) {
            $theirs[$table['table_name']][$column['column_name']] = $column;
        }
    }
    foreach ($ours as $table => $columns) {
        foreach ($columns as $row) {
            $column = $theirs[$table][$row['column_name']] ?? null;
            $label = "Exment has $table." . $row['column_name'];
            if (!is_array($column)) {
                $check($label, false, 'missing');
                continue;
            }
            $options = (array) ($column['options'] ?? []);
            $same = $column['column_type'] === $row['column_type']
                && (!isset($row['choices']) || array_map(function ($line) {
                    return explode(',', $line, 2)[0];
                }, explode("\n", (string) ($options['select_item_valtext'] ?? ''))) === $row['choices'])
                && (!isset($row['default']) || strval($options['default'] ?? '') === $row['default'])
                && (!isset($row['select_target_table_name']) || ($options['select_target_table_name'] ?? null) === $row['select_target_table_name']);
            $check($label . ' with the same type, choices, default and target', $same, $column);
        }
    }
    // the names in every language: config.json (ja) and lang/<locale>/lang.json next to it
    foreach (Schema::LOCALES as $locale) {
        $file = dirname($path) . "/lang/$locale/lang.json";
        $lang = $locale === 'ja' ? $config : (is_file($file) ? json_decode((string) file_get_contents($file), true) : null);
        $names = [];
        foreach ((array) ($lang['custom_tables'] ?? []) as $table) {
            foreach ((array) ($table['custom_columns'] ?? []) as $column) {
                $entry = ['name' => $column['column_view_name'] ?? null];
                $valtext = $column['options']['select_item_valtext'] ?? null;
                if (is_string($valtext)) {
                    foreach (explode("\n", $valtext) as $line) {
                        [$k, $v] = array_pad(explode(',', $line, 2), 2, '');
                        $entry['choices'][$k] = $v;
                    }
                }
                $names[$table['table_name']][$column['column_name']] = $entry;
            }
        }
        $diff = [];
        foreach (Schema::names($locale) as $table => $columns) {
            foreach ($columns as $name => $entry) {
                if (($names[$table][$name] ?? null) != $entry) {
                    $diff[] = "$table.$name";
                }
            }
        }
        $check("$locale: the names are Exment's" . ($diff ? ': ' . implode(', ', $diff) : ''), is_array($lang) && count($diff) === 0);
    }
}

// the rule: only what is missing
$pack730 = [
    'sales_customer' => ['customer_name', 'customer_type', 'postal_code', 'address', 'tel', 'email', 'url', 'owner', 'note'],
    'sales_customer_contact' => ['contact_name', 'department', 'title', 'tel', 'email'],
    'sales_deal' => ['deal_name', 'customer', 'stage', 'expected_amount', 'expected_date', 'probability', 'owner', 'detail'],
    'sales_quote_detail' => ['item_name', 'quantity', 'unit', 'unit_price', 'amount', 'note'],
    'sales_activity' => ['activity_type', 'subject', 'activity_at', 'customer', 'deal', 'owner', 'note'],
];
$names = function (array $add): array {
    $out = [];
    foreach ($add as $table => $columns) {
        foreach ($columns as $column) {
            $out[] = $table . '.' . $column[0];
        }
    }
    sort($out);
    return $out;
};
$all = $names(Schema::salesColumns());
$check('8 columns of the pack', count($all) === 8, $all);

$check('no sales pack: nothing', Schema::columnsToAdd([]) === []);
$check('no sales pack (tables null): nothing', Schema::columnsToAdd(array_fill_keys(array_keys($pack730), null)) === []);
$check('the pack of 7.3.0: all 8', $names(Schema::columnsToAdd($pack730)) === $all, $names(Schema::columnsToAdd($pack730)));

$after = $pack730;
foreach (Schema::columnsToAdd($pack730) as $table => $columns) {
    foreach ($columns as $column) {
        $after[$table][] = $column[0];
    }
}
$check('once more: nothing (idempotent)', Schema::columnsToAdd($after) === []);

// a column of the same name that the site has, of any type: left as it is
$own = $pack730;
$own['sales_deal'][] = 'won_date';
$own['sales_activity'][] = 'status';
$left = $names(Schema::columnsToAdd($own));
$check('a column of the same name is not made again', !in_array('sales_deal.won_date', $left, true) && !in_array('sales_activity.status', $left, true) && count($left) === 6, $left);

// a table of the pack that is not there gets nothing; a link to a table that is not there waits
$partial = $pack730;
unset($partial['sales_quote_detail'], $partial['sales_customer_contact']);
$left = $names(Schema::columnsToAdd($partial));
$check('a missing table gets nothing, the contact waits for its table', !in_array('sales_quote_detail.tax_rate', $left, true)
    && !in_array('sales_activity.contact', $left, true) && in_array('sales_activity.status', $left, true), $left);

// the fragment for the importer
$template = Schema::template(Schema::columnsToAdd($pack730));
$tables = [];
foreach ($template['custom_tables'] as $table) {
    $tables[$table['table_name']] = $table;
}
$target = $tables[Crm::T_TARGET] ?? null;
$check('the plugin\'s own table crm_target', is_array($target) && array_column($target['custom_columns'], 'column_type', 'column_name') === [
    'target_month' => 'date', 'owner' => 'user', 'organization' => 'organization', 'amount' => 'currency', 'note' => 'textarea',
], $target['custom_columns'] ?? null);
$deal = $tables['sales_deal'] ?? [];
$check('a table of the pack: only its name and the columns to add (its labels and settings stay)', array_keys($deal) === ['table_name', 'custom_columns']
    && array_column($deal['custom_columns'], 'column_name') === ['won_date', 'lost_reason', 'next_action_date', 'source'], $deal);
$lost = $deal['custom_columns'][1]['options'] ?? [];
$check('the choices as Exment writes them', ($lost['select_item_valtext'] ?? null) === "price,価格\nfeature,機能\ntiming,時期\ncompetitor,他社\nother,その他" && !isset($lost['valtext']), $lost);
$check('nothing to add: only the plugin\'s table', array_column(Schema::template([])['custom_tables'], 'table_name') === [Crm::T_TARGET]);

// the words: Exment's namespace of the plugin ("exment_" + Laravel's snake_case of the name)
$snake = strtolower((string) preg_replace('/(.)(?=[A-Z])/u', '$1_', Crm::PLUGIN_NAME));
$check('the namespace of the words is exment_' . $snake, Crm::LANG === 'exment_' . $snake . '::crm.', Crm::LANG);

echo $bad === 0 ? "all passed\n" : "$bad failed\n";
exit($bad === 0 ? 0 : 1);
