<?php
// EncryptedText of each plugin: the columns a site keeps encrypted (Exment 7.3.0 and later) are shown
// masked, and a masked or empty value that comes back from a form changes nothing. Plain PHP, no
// database: Exment's own class is a stand-in here.
//
//   php project-management/tools/test-encrypted-text.php
namespace Exceedone\Exment\Services\Encryption {
    if (in_array('--with-core', $argv ?? [], true)) {
        class EncryptedColumns
        {
            public static function namesOf($table): array
            {
                return $table->encrypted ?? [];
            }

            public static function isEncrypted($column): bool
            {
                return !empty($column->encrypted);
            }

            public static function masked($column, $value): string
            {
                return $value === null || $value === '' ? '' : '****' . mb_substr(strval($value), -4);
            }

            public static function maskValues($values, $table)
            {
                foreach (static::namesOf($table) as $name) {
                    if (array_key_exists($name, $values)) {
                        $values[$name] = static::masked(null, $values[$name]);
                    }
                }

                return $values;
            }
        }
    }
}

namespace {
    $core = in_array('--with-core', $argv, true);
    $root = realpath(__DIR__ . '/../..');
    $plugins = ['project-management/ExmentPM', 'support-desk/ExmentSupportDesk', 'sales/ExmentSales', 'crm/ExmentCRM', 'assets/ExmentAssets', 'hr/ExmentHR', 'sns/ExmentSns'];
    $fail = 0;
    $check = function (string $what, $got, $want) use (&$fail) {
        $ok = $got === $want;
        echo ($ok ? 'ok   ' : 'FAIL ') . $what . ($ok ? '' : '  got ' . json_encode($got) . ', want ' . json_encode($want)) . "\n";
        $fail += $ok ? 0 : 1;
    };
    foreach ($plugins as $dir) {
        require $root . '/' . $dir . '/EncryptedText.php';
        $name = basename($dir);
        $class = 'App\\Plugins\\' . $name . '\\EncryptedText';
        $table = (object) ['encrypted' => ['secret', 'memo']];
        $row = (object) ['value' => ['title' => 'T', 'secret' => '090-1234-5678', 'memo' => ''], 'custom_table' => $table];
        $value = ['title' => 'T2', 'secret' => '****5678', 'memo' => 'new'];
        if (!$core) {
            // before 7.3.0 there is no such class: everything as it is
            $check("$name without the class: shown", $class::of($row), $row->value);
            $check("$name without the class: sent back", $class::changed($row, $value), $value);
            $check("$name without the class: a column", $class::shown((object) ['encrypted' => true], 'x'), 'x');
            continue;
        }
        $check("$name: masked", $class::of($row), ['title' => 'T', 'secret' => '****5678', 'memo' => '']);
        $check("$name: a row without a table", $class::of((object) ['value' => ['secret' => 'x']]), ['secret' => 'x']);
        $check("$name: the mask sent back", $class::changed($row, $value), ['title' => 'T2', 'memo' => 'new']);
        $check("$name: empty", $class::changed($row, ['secret' => '']), []);
        $check("$name: null", $class::changed($row, ['secret' => null]), []);
        $check("$name: the mask with more behind it", $class::changed($row, ['secret' => '****5678 and more']), []);
        $check("$name: cleaned before (the mask taken off)", $class::changed($row, ['secret' => '5678'], ['secret' => '****5678']), []);
        $check("$name: a new value", $class::changed($row, ['secret' => '080-0000-1111']), ['secret' => '080-0000-1111']);
        $check("$name: another column that looks so", $class::changed($row, ['title' => '****']), ['title' => '****']);
        $check("$name: a new row", $class::changed((object) ['value' => null, 'custom_table' => $table], ['secret' => 'x']), ['secret' => 'x']);
    }
    if (!$core) {
        passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' --with-core', $code);
        $fail += $code;
    }
    echo $fail === 0 ? "all OK\n" : "$fail FAILED\n";
    exit($fail === 0 ? 0 : 1);
}
