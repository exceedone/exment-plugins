<?php

// The row of the app in Feature management, at an update and at a new installation.
//
//   php sales/tools/test-feature.php
//
// A site that had the plugin before the row keeps its screens: the row is written once, as on. A
// new installation starts off, and what an administrator chose is never written over.

namespace Exceedone\Exment\Services {
    /** As much of Exment's Features as the plugin asks. */
    class Features
    {
        public static $rows = [];
        public static $saves = 0;
        public static $registered = [];

        public static function register(string $key, array $definition): void
        {
            static::$registered[$key] = $definition;
        }

        public static function settings(): array
        {
            return static::$rows;
        }

        public static function save(array $values): void
        {
            static::$saves++;
            static::$rows = $values + static::$rows;
        }

        public static function enabled(string $key): bool
        {
            return boolval(static::$rows[$key]['enabled'] ?? static::$registered[$key]['existing'] ?? false);
        }
    }
}

namespace {
    use App\Plugins\ExmentSales\Feature;
    use Exceedone\Exment\Services\Features;

    require dirname(__DIR__) . '/ExmentSales/Feature.php';

    class FakePlugin
    {
        public $plugin_name = 'ExmentSales';
        public $created_at;

        public function __construct($created)
        {
            $this->created_at = $created;
        }

        public function getRouteUri()
        {
            return 'plugins/exment_sales';
        }
    }

    /** A date whose text has the form the site chose, as Exment sets it. */
    class FakeDate extends DateTimeImmutable
    {
        public function __toString()
        {
            return $this->format('Y年n月j日');
        }
    }

    $fail = 0;
    $ok = function (bool $cond, string $label) use (&$fail) {
        echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n";
        $fail += $cond ? 0 : 1;
    };
    // what the constructor of the page does on a request; true: the screens are there
    $request = function (FakePlugin $plugin): bool {
        Feature::register($plugin);
        Feature::keepOn($plugin);

        return Feature::on();
    };
    $site = function (array $rows = []) {
        [Features::$rows, Features::$saves, Features::$registered] = [$rows, 0, []];
    };
    $other = ['crm.app' => ['enabled' => true, 'role_groups' => [3], 'menu' => false]];

    $before = new FakePlugin('2026-12-10 09:00:00');
    $site($other);
    $ok($request($before) && Features::$saves === 1, 'had before the row: on after the update');
    $ok($request($before) && $request($before) && Features::$saves === 1, 'the row is written once');
    $ok(Features::$rows['crm.app'] === $other['crm.app'], 'the other features stay as they are');

    Features::save([Feature::APP => ['enabled' => false, 'role_groups' => null, 'menu' => true]]);
    $ok(!$request($before) && Features::$saves === 2, 'turned off by an administrator: stays off, at the next update too');

    // the version before (it asks nothing of Exment), then this one again
    $kept = Features::$rows;
    $site($kept);
    $ok(!$request($before) && Features::$saves === 0, 'the version before and back again: what was chosen stays');

    $site();
    $ok($request(new FakePlugin(new FakeDate('2026-12-10 09:00:00'))), 'a site with its own form of dates: on after the update');
    $site();
    $ok(!$request(new FakePlugin(new FakeDate(Feature::ROW_SINCE . ' 09:00:00'))), 'and a new installation there: off');

    $site();
    $ok(!$request(new FakePlugin(Feature::ROW_SINCE . ' 00:00:00')) && Features::$saves === 0, 'a new installation: off at first');
    $ok(!$request(new FakePlugin(null)) && Features::$saves === 0, 'the day is not known: off');
    $site([Feature::APP => ['enabled' => true, 'role_groups' => [2], 'menu' => false]]);
    $ok($request(new FakePlugin('2027-02-01 00:00:00')) && Features::$rows[Feature::APP]['role_groups'] === [2] && Features::$saves === 0, 'turned on after a new installation: stays as it was set');

    echo $fail === 0 ? "all OK\n" : "$fail failed\n";
    exit($fail === 0 ? 0 : 1);
}
