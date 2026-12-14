<?php
// ExmentCRM: the row of the app in Feature management opens the pages once it is turned on.
// Plain PHP, no Exment needed (CI):
//   php crm/tools/test-feature.php
// A small Features of Exment (register, enabled with "requires", as in Exment 7.3/7.4) and the
// plugin's Feature class: with the row of the app on, the app is on, whether the row "sales" of
// Exment is on or not (a site may have the tables of the sales pack from the template, with that
// row off; the app itself says when the tables are not there).

namespace {
    // the small Features (made with eval, so that PHPStan reads Exment's own class); what is
    // registered and the settings are in $GLOBALS
    $GLOBALS['features_registered'] = [];
    $GLOBALS['features_settings'] = [];
    eval(<<<'PHP'
    namespace Exceedone\Exment\Services;

    class Features
    {
        public static function register(string $key, array $definition): void
        {
            $GLOBALS['features_registered'][$key] = $definition;
        }

        public static function exists(string $key): bool
        {
            return $key === 'sales' || array_key_exists($key, $GLOBALS['features_registered']);
        }

        // as Exceedone\Exment\Services\Features::enabled
        public static function enabled(string $key, int $depth = 0): bool
        {
            if ($depth > 5 || !static::exists($key) || empty($GLOBALS['features_settings'][$key])) {
                return false;
            }
            $requires = $GLOBALS['features_registered'][$key]['requires'] ?? null;

            return !isset($requires) || static::enabled($requires, $depth + 1);
        }
    }
    PHP);
    require dirname(__DIR__) . '/ExmentCRM/Crm.php';
    require dirname(__DIR__) . '/ExmentCRM/Feature.php';

    use App\Plugins\ExmentCRM\Feature;

    $bad = 0;
    $check = function (string $name, bool $ok) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . "\n";
        if (!$ok) {
            $bad++;
        }
    };

    $plugin = new class () {
        public $plugin_name = 'ExmentCRM';

        public function getRouteUri()
        {
            return 'plugins/exment_crm';
        }
    };
    Feature::register($plugin);
    $definition = $GLOBALS['features_registered'][Feature::APP] ?? null;
    $check('the app is registered as exment_crm.app', Feature::APP === 'exment_crm.app' && is_array($definition));
    $check('its pages are plugins/exment_crm', ($definition['endpoints'] ?? null) === ['plugins/exment_crm']);

    $GLOBALS['features_settings'] = [];
    $check('off at first', Feature::on() === false);

    $GLOBALS['features_settings'] = [Feature::APP => true];
    $check('the row of the app on, the row "sales" off: the app is on (its pages open)', Feature::on() === true);

    $GLOBALS['features_settings'] = [Feature::APP => true, 'sales' => true];
    $check('the row of the app on, the row "sales" on: the app is on', Feature::on() === true);

    $GLOBALS['features_settings'] = ['sales' => true];
    $check('only the row "sales" on: the app is off', Feature::on() === false);

    echo $bad === 0 ? "all OK\n" : "$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
