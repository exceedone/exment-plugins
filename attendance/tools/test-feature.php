<?php

// The row of the app in Feature management.
//
//   php attendance/tools/test-feature.php
//
// Off at first, on when an administrator turns it on, and always there on an Exment that has no
// Feature management. The words of the row are in every language of the plugin.

namespace Exceedone\Exment\Services {
    /** As much of Exment's Features as the plugin asks. */
    class Features
    {
        public static $rows = [];
        public static $registered = [];

        public static function register(string $key, array $definition): void
        {
            static::$registered[$key] = $definition;
        }

        public static function enabled(string $key): bool
        {
            return boolval(static::$rows[$key]['enabled'] ?? static::$registered[$key]['existing'] ?? false);
        }
    }
}

namespace App\Plugins\ExmentAttendance {
    class Att
    {
        const LANG = 'exment_exment_attendance::att.';
    }
}

namespace {
    use App\Plugins\ExmentAttendance\Feature;
    use Exceedone\Exment\Services\Features;

    require dirname(__DIR__) . '/ExmentAttendance/Feature.php';

    class FakePlugin
    {
        public $plugin_name = 'ExmentAttendance';

        public function getRouteUri()
        {
            return 'plugins/exment_attendance';
        }
    }

    $fail = 0;
    $ok = function (bool $cond, string $label) use (&$fail) {
        echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
        $fail += $cond ? 0 : 1;
    };

    Feature::register(new FakePlugin());
    $row = Features::$registered[Feature::APP] ?? [];
    $ok(($row['endpoints'] ?? null) === ['plugins/exment_attendance'], 'the row holds the pages of the app');
    $ok(!Feature::on(), 'off at first');
    Features::$rows[Feature::APP] = ['enabled' => true];
    $ok(Feature::on(), 'on when turned on');
    Features::$rows[Feature::APP] = ['enabled' => false];
    $ok(!Feature::on(), 'off when turned off');

    foreach (glob(dirname(__DIR__) . '/ExmentAttendance/resources/lang/*/att.php') as $file) {
        $words = require $file;
        foreach (['label', 'description'] as $what) {
            $key = substr($row[$what], strlen(App\Plugins\ExmentAttendance\Att::LANG));
            [$group, $name] = explode('.', $key);
            $ok(trim(strval($words[$group][$name] ?? '')) !== '', basename(dirname($file)) . ': ' . $key);
        }
    }

    exit($fail === 0 ? 0 : 1);
}
