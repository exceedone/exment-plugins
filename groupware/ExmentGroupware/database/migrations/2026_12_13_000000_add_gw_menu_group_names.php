<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The names in each language of the group of the left menu the groupware is in (Exment's group
 * "groupware", 「グループウェア」), and again of its menus (Mail, Calendar, Chat).
 *
 * The group is made by Exment (Menu::groupParentId) with a title in the language of the site.
 * Exment shows it in the user's language from its own lines, and some languages had none there
 * (Vietnamese showed "Groupware"). This gives the group name_locale_<locale> from the lines of the
 * plugin (menu_group), and the menus the ones they still lack (feature_mail, feature_calendar,
 * feature_chat; as 2026_11_30_100000 did), with the same rules:
 * - only while the title is still one the plugin or Exment wrote (the line of any language): a
 *   group or a menu the site renamed is the site's own and stays as it is;
 * - a name the site already gave in a language stays (only the missing ones are added);
 * - nothing on Exment 7.2 (admin_menu has no options there).
 */
return new class extends Migration
{
    /** menu_name => the key of its name in the lang files */
    protected const MENUS = [
        'groupware' => 'menu_group',
        'exment_groupware_mail' => 'feature_mail',
        'exment_groupware_calendar' => 'feature_calendar',
        'exment_groupware_chat' => 'feature_chat',
    ];

    /** the titles Exment gave the group in its languages (a title of one of them is not the site's) */
    protected const GROUP_TITLES = ['グループウェア', 'Groupware', '그룹웨어', '协同办公', 'Phần mềm nhóm'];

    protected const LOCALES = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];

    public function up(): void
    {
        $menuTable = config('admin.database.menu_table', 'admin_menu');
        if (!Schema::hasTable($menuTable) || !Schema::hasColumn($menuTable, 'options')) {
            return;
        }
        $lines = [];
        foreach (static::LOCALES as $locale) {
            $path = __DIR__ . '/../../resources/lang/' . $locale . '/groupware.php';
            $lines[$locale] = is_file($path) ? (array) require $path : [];
        }
        $changed = false;
        foreach (static::MENUS as $menuName => $key) {
            $names = [];
            foreach (static::LOCALES as $locale) {
                $name = $lines[$locale][$key] ?? null;
                if (is_string($name) && trim($name) !== '') {
                    $names[$locale] = $name;
                }
            }
            if (count($names) === 0) {
                continue;
            }
            $known = $menuName === 'groupware' ? array_merge(array_values($names), static::GROUP_TITLES) : array_values($names);
            $query = DB::table($menuTable)->where('menu_name', $menuName);
            if ($menuName === 'groupware') {
                $query->where('menu_type', 'parent_node');
            }
            foreach ($query->get() as $menu) {
                // a title the site gave is the site's own
                if (!in_array(strval($menu->title), $known, true)) {
                    continue;
                }
                $options = json_decode(strval($menu->options ?? ''), true);
                $options = is_array($options) ? $options : [];
                $before = $options;
                foreach ($names as $locale => $name) {
                    $optionKey = 'name_locale_' . $locale;
                    if (!isset($options[$optionKey]) || trim(strval($options[$optionKey])) === '') {
                        $options[$optionKey] = $name;
                    }
                }
                if ($options !== $before) {
                    DB::table($menuTable)->where('id', $menu->id)->update(['options' => json_encode($options, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);
                    $changed = true;
                }
            }
        }
        if ($changed) {
            try {
                \Exceedone\Exment\Model\System::clearCache();
            } catch (\Throwable $e) {
                // the cache of the menu is cleared at the next change
            }
        }
    }

    public function down(): void
    {
        // the names stay (the site may have changed them since)
    }
};
