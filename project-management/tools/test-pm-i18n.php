<?php
// ExmentPM: the names it wrote into a site (tables, columns, help, choices, states, kinds,
// priorities), shown in the reader's language (PortalI18n). In the Exment folder of a site where
// this ExmentPM is installed:
//   php /path/to/project-management/tools/test-pm-i18n.php
// Changes nothing on the site.
require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Plugins\ExmentPM\PortalDefinition;
use App\Plugins\ExmentPM\PortalI18n;

$ok = 0;
$bad = 0;
$check = function ($label, $cond, $extra = '') use (&$ok, &$bad) {
    echo ($cond ? 'OK  ' : 'NG  '), $label, $cond ? '' : "  $extra", "\n";
    $cond ? $ok++ : $bad++;
};
if (!class_exists(PortalI18n::class)) {
    echo "ExmentPM with PortalI18n is not installed on this site\n";
    exit(1);
}
$line = function (string $key, string $locale) {
    return app('translator')->get(PortalDefinition::viewNamespace() . '::' . PortalDefinition::LANG_FILE . '.' . $key, [], $locale, false);
};
$in = function (string $locale, callable $fn) {
    $before = app()->getLocale();
    app()->setLocale($locale);
    PortalI18n::reset();
    try {
        return $fn();
    } finally {
        app()->setLocale($before);
        PortalI18n::reset();
    }
};
$column = function (string $name, array $options = []) {
    return (object) ['column_view_name' => $name, 'options' => $options];
};

// 1. the names ExmentPM wrote, in every language
foreach (['schema.values.status.doing', 'schema.values.status.review', 'schema.values.priority.urgent', 'schema.values.issue_type.task',
    'template.column.pm_issue.parent_issue', 'template.help.pm_issue.parent_issue', 'template.option.pm_issue.priority.urgent'] as $key) {
    $ja = $line($key, 'ja');
    $check("$key has a Japanese line", is_string($ja) && strpos($ja, "::") === false, strval(json_encode($ja)));
    foreach (['en', 'vi', 'de', 'es', 'ko', 'zh_CN'] as $locale) {
        $want = $line($key, $locale);
        $shown = $in($locale, fn () => PortalI18n::text($ja));
        $check("  $locale: $ja -> $shown", is_string($want) && $shown === $want && $shown !== $ja, strval(json_encode($want)));
    }
    $check('  ja: as stored', $in('ja', fn () => PortalI18n::text($ja)) === $ja);
}

// 2. a name the site changed is the site's own
$check('a changed name stays', $in('vi', fn () => PortalI18n::text('お客さま確認待ち')) === 'お客さま確認待ち');
$check('an empty name stays empty', $in('vi', fn () => PortalI18n::text('')) === '');

// 3. a column: the site's own name in the language first (Exment 7.3, name_locale_<locale>)
$parent = $line('template.column.pm_issue.parent_issue', 'ja');
$check('a column of the template in vi', $in('vi', fn () => PortalI18n::column($column($parent))) === $line('template.column.pm_issue.parent_issue', 'vi'));
$check('a column with its own vi name', $in('vi', fn () => PortalI18n::column($column($parent, ['name_locale_vi' => 'Việc cha (site)']))) === 'Việc cha (site)');
$check('a column a site renamed', $in('vi', fn () => PortalI18n::column($column('親タスク'))) === '親タスク');
$help = $line('template.help.pm_issue.parent_issue', 'ja');
$check('the help of a column in vi', $in('vi', fn () => PortalI18n::help($column($parent, ['help' => $help]))) === $line('template.help.pm_issue.parent_issue', 'vi'));

// 4. the choices of a column
$choices = $in('vi', fn () => PortalI18n::choices("urgent," . $line('template.option.pm_issue.priority.urgent', 'ja') . "\nmine,わたしの"));
$check('choices: a default one in vi', ($choices['urgent'] ?? null) === $line('template.option.pm_issue.priority.urgent', 'vi'), strval(json_encode($choices, JSON_UNESCAPED_UNICODE)));
$check('choices: the site\'s own one stays', ($choices['mine'] ?? null) === 'わたしの');

// 5. only the master tables
$roles = PortalDefinition::tableRoles();
$check('the states are a master table', PortalI18n::isMaster($roles['status_table']));
$check('the issues are not', !PortalI18n::isMaster($roles['issue_table'] ?? 'pm_issue'));
$doing = $line('schema.values.status.doing', 'ja');
$check('a state row in vi', $in('vi', fn () => PortalI18n::labelOf($roles['status_table'], $doing)) === $line('schema.values.status.doing', 'vi'));
$check('an issue named like a state stays', $in('vi', fn () => PortalI18n::labelOf($roles['issue_table'] ?? 'pm_issue', $doing)) === $doing);

// 6. the names a site gave a priority or a reason in other languages (PortalTranslations: schema
// 35 name_i18n, any language; schema 34 name_en, name_vi under it)
$check('a priority has name_i18n, name_en and name_vi', PortalI18n::translationColumns($roles['priority_table']) === ['i18n' => 'name_i18n', 'en' => 'name_en', 'vi' => 'name_vi']);
$check('a reason has name_i18n, name_en and name_vi', PortalI18n::translationColumns($roles['resolution_table']) === ['i18n' => 'name_i18n', 'en' => 'name_en', 'vi' => 'name_vi']);
$check('a state has none (yet)', PortalI18n::translationColumns($roles['status_table']) === []);
$high = $line('schema.values.priority.high', 'ja');
$values = ['name' => $high, 'name_en' => 'High (site)', 'name_vi' => ''];
$check('en: the site\'s name first', $in('en', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $values)) === 'High (site)');
$check('en_US: the same', $in('en_US', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $values)) === 'High (site)');
$check('vi: empty, the line of the lang file as before', $in('vi', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $values)) === $line('schema.values.priority.high', 'vi'));
$check('ja: as stored', $in('ja', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $values)) === $high);
$check('de: no field, as before', $in('de', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $values)) === $line('schema.values.priority.high', 'de'));
$check('a reason the site named, in vi', $in('vi', fn () => PortalI18n::labelOf($roles['resolution_table'], '仕様どおり', ['name' => '仕様どおり', 'name_vi' => 'Đúng đặc tả'])) === 'Đúng đặc tả');
$check('a reason the site named, no vi: as stored', $in('vi', fn () => PortalI18n::labelOf($roles['resolution_table'], '仕様どおり', ['name' => '仕様どおり'])) === '仕様どおり');
$check('without the values: as before', $in('en', fn () => PortalI18n::labelOf($roles['priority_table'], $high)) === $line('schema.values.priority.high', 'en'));
// schema 35: the JSON column, any language, over name_en / name_vi
$json = ['name' => $high, 'name_i18n' => '{"de":"Hoch (site)","en":"High (35)","zh_CN":"高 (site)"}', 'name_en' => 'High (34)', 'name_vi' => 'Cao (34)'];
$check('35 en: the JSON column over name_en', $in('en', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $json)) === 'High (35)');
$check('35 de, zh_CN: any language', $in('de', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $json)) === 'Hoch (site)' && $in('zh_CN', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $json)) === '高 (site)');
$check('35 vi: not in the JSON column, name_vi under it', $in('vi', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $json)) === 'Cao (34)');
$check('35 ko: none, the line of the lang file', $in('ko', fn () => PortalI18n::labelOf($roles['priority_table'], $high, $json)) === $line('schema.values.priority.high', 'ko'));

echo "\n$ok OK, $bad NG\n";
exit($bad === 0 ? 0 : 1);
