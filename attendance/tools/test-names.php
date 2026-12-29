<?php

// ExmentAttendance: the names of the tables, the columns and the choices in the languages (Schema),
// and what an update leaves alone. With stand-ins of Exment:
//   php attendance/tools/test-names.php

namespace Exceedone\Exment\Services {
    class UserLocale
    {
        public static $site = 'ja';

        public static function siteDefault(): string
        {
            return static::$site;
        }
    }
}

namespace Exceedone\Exment\Model {
    class CustomColumn
    {
        /** @var array<string, array<string, CustomColumn>> table => column => the column */
        public static $all = [];

        public $options;
        protected $table;
        protected $name;

        public function __construct(array $options = [])
        {
            $this->options = $options;
        }

        public static function query()
        {
            return new self();
        }

        public function where($key, $value)
        {
            $key === 'custom_table_id' ? $this->table = $value : $this->name = $value;

            return $this;
        }

        public function first()
        {
            return static::$all[$this->table][$this->name] ?? null;
        }

        public function getOption($key)
        {
            return $this->options[$key] ?? null;
        }
    }
}

namespace App\Plugins\ExmentAttendance {
    class Att
    {
        const T_DAY = 'att_day';
        const T_PERIOD = 'att_period';
        const T_PLACE = 'att_place';
        const T_HOLIDAY = 'att_holiday';
        const T_SETTING = 'att_setting';

        public static function table($name)
        {
            return isset(\Exceedone\Exment\Model\CustomColumn::$all[$name]) ? (object) ['id' => $name] : null;
        }
    }

    require dirname(__DIR__) . '/ExmentAttendance/Schema.php';

    class Look extends Schema
    {
        public static function stale(): array
        {
            return static::staleOptions();
        }
    }
}

namespace {
    use App\Plugins\ExmentAttendance\Look;
    use App\Plugins\ExmentAttendance\Schema;
    use Exceedone\Exment\Model\CustomColumn;
    use Exceedone\Exment\Services\UserLocale;

    set_error_handler(function ($level, $message) {
        throw new \ErrorException($message);
    });
    $bad = 0;
    $check = function (string $name, bool $ok, $extra = null) use (&$bad) {
        echo ($ok ? 'OK  ' : 'NG  ') . $name . ($ok || $extra === null ? '' : '  ' . json_encode($extra, JSON_UNESCAPED_UNICODE)) . "\n";
        $bad += $ok ? 0 : 1;
    };
    $keys = fn ($text) => array_map(fn ($line) => explode(',', $line, 2)[0], explode("\n", $text));

    // every name of every table is there in every language
    $ja = Schema::tables();
    foreach (array_diff(Schema::LOCALES, ['ja']) as $locale) {
        $names = require dirname(__DIR__) . "/ExmentAttendance/resources/lang/$locale/tables.php";
        $wrong = array_keys($names) === array_keys($ja) ? [] : ['tables'];
        foreach ($ja as $table => $def) {
            if (array_keys($names[$table]['columns'] ?? []) !== array_column($def['columns'], 0)) {
                $wrong[] = $table;
            }
        }
        $all = [];
        array_walk_recursive($names, function ($v) use (&$all) {
            $all[] = $v;
        });
        $japanese = preg_grep('/[ぁ-んァ-ヶ]/u', $all);
        $check("$locale: the names are complete", $wrong === [] && !in_array('', array_map('trim', $all), true) && $japanese === [], [$wrong, $japanese]);
        foreach ($names as $table => $one) {
            $labels = array_values($one['columns']);
            $check("$locale: no two columns of $table have the same name", count($labels) === count(array_unique($labels)), $labels);
            $check("$locale: the names of $table are not too long", max(array_map('mb_strlen', array_merge([$one['label']], $labels))) <= 40 && mb_strlen($one['description']) <= 1000);
        }
    }

    foreach (Schema::LOCALES as $site) {
        $off = Schema::tablesIn($site)['att_holiday']['columns'][3][3]['valtext'];
        $check("$site: a day off and a working day have words", trim($off['off']) !== '' && trim($off['work']) !== '' && $off['off'] !== $off['work'], $off);
    }
    foreach (['ja', 'de', 'zh_CN'] as $site) {
        UserLocale::$site = $site;
        $day = Schema::template()['custom_tables'][0];
        $kind = $day['custom_columns'][2]['options'];
        $check("$site: the names are in the language of the site", $day['table_view_name'] === Schema::tablesIn($site)['att_day']['label'] && $kind['select_item_valtext'] !== '');
        // a name in the language of the site beside the name itself would hide what an administrator renames
        $check("$site: beside them the six others, not that of the site", !isset($day['options']["name_locale_$site"], $kind["name_locale_$site"], $kind["select_item_valtext_locale_$site"])
            && count(preg_grep('/^name_locale_/', array_keys($day['options']))) === 6 && count(preg_grep('/^description_locale_/', array_keys($day['options']))) === 6
            && count(preg_grep('/^name_locale_/', array_keys($kind))) === 6 && count(preg_grep('/^select_item_valtext_locale_/', array_keys($kind))) === 6, array_keys($kind));
        $same = array_filter($kind, fn ($k) => str_starts_with($k, 'select_item_valtext'), ARRAY_FILTER_USE_KEY);
        $check("$site: the choices have the same values in every language", count(array_unique(array_map(fn ($text) => implode(' ', $keys($text)), $same))) === 1);
        $check("$site: nothing of 'valtext' is left", !isset($kind['valtext']) && $day['options']['icon'] === 'fa-clock-o');
    }
    UserLocale::$site = 'pt';
    $check('a site in another language gets the English names', Schema::template()['custom_tables'][0]['table_view_name'] === 'Attendance (days)');

    // an update: a table made in Japanese, on a site that is now German
    UserLocale::$site = 'de';
    CustomColumn::$all = ['att_day' => ['kind' => new CustomColumn(['select_item_valtext' => "work,出勤\noff,お休み\npaid,有給\nabsent,欠勤\nholiday_work,休日出勤"])]];
    $stale = Look::stale();
    $check('the choices it lacks are added in its own language; a word the site changed stays', count($stale) === 1
        && $stale[0][1] === ['select_item_valtext' => "work,出勤\noff,お休み\npaid,有給\nabsent,欠勤\nholiday_work,休日出勤\ntransfer_off,振替休日\ncomp_off,代休"], array_column($stale, 1));

    $en = 'work,Work';
    CustomColumn::$all = ['att_day' => ['kind' => new CustomColumn(['select_item_valtext' => 'work,Arbeit', 'select_item_valtext_locale_en' => $en])]];
    $new = Look::stale()[0][1] ?? [];
    $check('with the choices of the languages it has', array_keys($new) === ['select_item_valtext', 'select_item_valtext_locale_en']
        && str_contains($new['select_item_valtext'], 'comp_off,Ausgleichstag') && str_contains($new['select_item_valtext_locale_en'], 'comp_off,Compensatory day off'), $new);

    $full = implode("\n", array_map(fn ($k) => "$k,x$k", array_keys(Schema::KINDS)));
    CustomColumn::$all = ['att_day' => ['kind' => new CustomColumn(['select_item_valtext' => $full])]];
    $check('nothing to do when only the words are others', Look::stale() === []);

    echo $bad === 0 ? "\nall OK\n" : "\n$bad NG\n";
    exit($bad === 0 ? 0 : 1);
}
