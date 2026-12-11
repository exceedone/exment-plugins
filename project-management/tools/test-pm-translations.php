<?php

/**
 * ExmentPM: the names a site gives in its settings in other languages (PortalTranslations) - a
 * priority, a reason to close, a custom attribute and its choices - and the fallback to the name
 * as it is, without a database.
 *
 *   php project-management/tools/test-pm-translations.php
 */

use App\Plugins\ExmentPM\PortalAttributes as A;
use App\Plugins\ExmentPM\PortalTranslations as T;

require __DIR__ . '/../ExmentPM/PortalTranslations.php';
require __DIR__ . '/../ExmentPM/PortalAttributes.php';

$failed = 0;
$check = function ($name, $cond, $extra = '') use (&$failed) {
    echo ($cond ? 'ok   ' : 'FAIL ') . $name . ($cond ? '' : '  ' . var_export($extra, true)) . PHP_EOL;
    if (!$cond) {
        $failed++;
    }
};

// ---- the languages
$check('English and Vietnamese', T::LOCALES === ['en', 'vi']);
$check('the column of a translation', T::key('name', 'en') === 'name_en' && T::key('name', 'vi') === 'name_vi');
$check('a locale reads its language', T::localeOf('en') === 'en' && T::localeOf('vi') === 'vi' && T::localeOf('en_US') === 'en' && T::localeOf('en-GB') === 'en' && T::localeOf('VI') === 'vi');
$check('a locale with no translations', T::localeOf('ja') === null && T::localeOf('zh_CN') === null && T::localeOf('') === null && T::localeOf(null) === null);

// ---- what is kept
$check('clean: the languages only, trimmed, one line, empties out', T::clean(['en' => "  High \n priority ", 'vi' => '   ', 'ja' => '高', 'de' => 'Hoch']) === ['en' => 'High priority'], T::clean(['en' => "  High \n priority ", 'vi' => '   ', 'ja' => '高']));
$check('clean: not a list, not text', T::clean('High') === [] && T::clean(null) === [] && T::clean(['en' => ['x'], 'vi' => true]) === []);
$check('clean: cut to the longest', mb_strlen(T::clean(['en' => str_repeat('a', 300)])['en']) === T::MAX_LENGTH && T::clean(['vi' => 'Cao nhất'], 3) === ['vi' => 'Cao']);
$check('clean: a number is text', T::clean(['en' => 1]) === ['en' => '1']);

// ---- a row of a list (name_en, name_vi beside name)
$row = ['name' => '高', 'name_en' => 'High', 'name_vi' => '', 'color' => '#e67e22'];
$check('the translations of a row', T::fromValues($row, 'name') === ['en' => 'High']);
$check('a row before the upgrade has none', T::fromValues(['name' => '高'], 'name') === []);
$check('columns a site renamed', T::fromValues(['name' => '高', 'eng' => 'High'], 'name', ['en' => 'eng']) === ['en' => 'High']);

// ---- what a reader reads
$tr = T::fromValues($row, 'name');
$check('an English reader reads the translation', T::label('高', $tr, 'en') === 'High' && T::label('高', $tr, 'en_US') === 'High');
$check('a Vietnamese reader with none reads the name as before', T::label('高', $tr, 'vi') === '高' && T::label('高', $tr, 'vi', 'Cao') === 'Cao');
$check('a Japanese reader reads the name as it is', T::label('高', $tr, 'ja') === '高' && T::label('高', $tr, 'ja', '高') === '高');
$check('another language reads the name as before', T::label('高', $tr, 'zh_CN', '高 (zh)') === '高 (zh)');
$check('no translations: exactly as before', T::label('至急', [], 'en', 'Urgent') === 'Urgent' && T::label('お客さま確認待ち', [], 'en') === 'お客さま確認待ち');
$check('pick: none for a blank one', T::pick(['en' => ' '], 'en') === null && T::pick([], 'en') === null);

// ---- a custom attribute and its choices
$os = A::definition([
    'id' => 12, 'label' => '開発の流れ', 'type' => 'select', 'options' => ['要件定義', '設計', '実装'],
    'i18n' => [
        'label' => ['en' => 'Phase', 'vi' => 'Giai đoạn', 'fr' => 'Phase'],
        'choices' => ['要件定義' => ['en' => 'Requirements', 'vi' => ''], '設計' => ['vi' => 'Thiết kế'], 'もう無い' => ['en' => 'Gone']],
    ],
]);
$check('a definition keeps the translations of its label', $os['i18n']['label'] === ['en' => 'Phase', 'vi' => 'Giai đoạn'], $os['i18n']);
$check('... and of the choices it has (a choice taken off the list loses its)', $os['i18n']['choices'] === ['要件定義' => ['en' => 'Requirements'], '設計' => ['vi' => 'Thiết kế']], $os['i18n']['choices']);
$check('a definition with none', A::definition(['id' => 1, 'label' => 'x', 'type' => 'text'])['i18n'] === ['label' => [], 'choices' => []]);
$check('the label in each language', A::labelFor($os, 'en') === 'Phase' && A::labelFor($os, 'vi') === 'Giai đoạn' && A::labelFor($os, 'ja') === '開発の流れ' && A::labelFor($os, null) === '開発の流れ');
$check('a choice in each language, else as kept', A::choiceFor($os, '要件定義', 'en') === 'Requirements' && A::choiceFor($os, '要件定義', 'vi') === '要件定義'
    && A::choiceFor($os, '設計', 'vi') === 'Thiết kế' && A::choiceFor($os, '実装', 'en') === '実装' && A::choiceFor($os, '要件定義', 'ja') === '要件定義');
$check('the choices that read differently', A::choicesFor($os, 'en') === ['要件定義' => 'Requirements'] && A::choicesFor($os, 'ja') === []);
$check('a value shown in a language', A::text($os, '要件定義', [], 'en') === 'Requirements' && A::text($os, '実装', [], 'en') === '実装');
$check('a value as kept (the Excel / CSV export: no locale)', A::text($os, '要件定義') === '要件定義' && A::text($os, '要件定義', [], null) === '要件定義');
$tags = A::definition(['id' => 15, 'label' => 'タグ', 'type' => 'multi_select', 'options' => ['a', 'b'], 'i18n' => ['choices' => ['a' => ['en' => 'A']]]]);
$check('several choices shown in a language', A::text($tags, ['a', 'b'], [], 'en') === 'A、b' && A::text($tags, ['a', 'b']) === 'a、b');
$check('the value is checked against the kept choices, not the shown ones', A::normalize($os, '要件定義') === ['要件定義', null] && A::normalize($os, 'Requirements')[1] === 'attr_choice');
$check('a move matches by the kept name', A::move([$os], [A::definition(['id' => 30, 'label' => '開発の流れ', 'type' => 'select', 'options' => ['要件定義']])], '{"12":"要件定義"}')[0] === '{"30":"要件定義"}');

echo PHP_EOL . ($failed === 0 ? 'all ok' : $failed . ' failed') . PHP_EOL;
exit($failed === 0 ? 0 : 1);
