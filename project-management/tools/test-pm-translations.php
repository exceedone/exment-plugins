<?php

/**
 * ExmentPM: the names a site gives in its settings in other languages (PortalTranslations) - a
 * priority, a reason to close, a custom attribute and its choices - and the fallback to the name
 * as it is, without a database: the languages (Exment's list), the site's choice of them, the JSON
 * column of schema 35 and the copy of name_en / name_vi into it, and the translations of the rows
 * ExmentPM makes.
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

// ---- the languages: Exment's list (UserLocale::installed()), Japanese aside
$exment = ['ja', 'en', 'de', 'es', 'ko', 'vi', 'zh_CN'];
T::useLocales($exment);
$check('the languages are Exment\'s, Japanese aside', T::locales() === ['en', 'de', 'es', 'ko', 'vi', 'zh_CN'], T::locales());
T::useLocales(null);
$check('without Exment: the lang folders of ExmentPM', T::locales() === ['de', 'en', 'es', 'ko', 'vi', 'zh_CN'] && T::pluginLocales() === ['de', 'en', 'es', 'ja', 'ko', 'vi', 'zh_CN'], T::locales());
$check('a locale as Exment names it', T::canonical('zh-cn') === 'zh_CN' && T::canonical('EN') === 'en' && T::canonical('en_us') === 'en_US' && T::canonical('zh-hant') === 'zh_Hant' && T::canonical('') === null && T::canonical('i18n') === null && T::canonical('../x') === null);
$check('the column of schema 34, and of 35', T::key('name', 'en') === 'name_en' && T::jsonKey('name') === 'name_i18n');
T::useLocales($exment);
$check('a locale reads its language (as UserLocale::match)', T::localeOf('en') === 'en' && T::localeOf('vi') === 'vi' && T::localeOf('en_US') === 'en' && T::localeOf('en-GB') === 'en' && T::localeOf('VI') === 'vi'
    && T::localeOf('zh_CN') === 'zh_CN' && T::localeOf('zh-cn') === 'zh_CN' && T::localeOf('zh') === 'zh_CN' && T::localeOf('zh_TW') === 'zh_CN' && T::localeOf('de_AT') === 'de');
$check('Japanese and a language Exment does not have read the name', T::localeOf('ja') === null && T::localeOf('ja_JP') === null && T::localeOf('fr') === null && T::localeOf('') === null && T::localeOf(null) === null);
// a language Exment adds: offered and read at once, no new column
T::useLocales(array_merge($exment, ['fr']));
$check('a language Exment adds is on the list', in_array('fr', T::locales(), true) && T::localeOf('fr_FR') === 'fr');
$frRow = ['name' => '高', 'name_i18n' => T::encode(['fr' => 'Haute', 'en' => 'High'])];
$check('... is kept in the same column and read', T::fromValues($frRow, 'name') === ['en' => 'High', 'fr' => 'Haute'] && T::label('高', T::fromValues($frRow, 'name'), 'fr') === 'Haute');
T::useLocales($exment);
$check('... and still read once it is off the list (what was typed stays shown)', T::label('高', T::fromValues($frRow, 'name'), 'fr') === 'Haute');

// ---- what is kept
$check('clean: any language but Japanese, trimmed, one line, empties out', T::clean(['en' => "  High \n priority ", 'vi' => '   ', 'ja' => '高', 'de' => 'Hoch', 'zh-cn' => '高', 'bad key' => 'x']) === ['de' => 'Hoch', 'en' => 'High priority', 'zh_CN' => '高'], T::clean(['en' => "  High \n priority ", 'vi' => '   ', 'ja' => '高', 'de' => 'Hoch', 'zh-cn' => '高']));
$check('clean: not a list, not text', T::clean('High') === [] && T::clean(null) === [] && T::clean(['en' => ['x'], 'vi' => true]) === []);
$check('clean: cut to the longest', mb_strlen(T::clean(['en' => str_repeat('a', 300)])['en']) === T::MAX_LENGTH && T::clean(['vi' => 'Cao nhất'], 3) === ['vi' => 'Cao']);
$check('clean: a number is text', T::clean(['en' => 1]) === ['en' => '1']);
$many = [];
for ($i = 0; $i < 80; $i++) {
    $many['l' . chr(97 + intdiv($i, 26)) . chr(97 + $i % 26)] = 'x';
}
$check('clean: at most MAX_LOCALES languages', count(T::clean($many)) === T::MAX_LOCALES);
$check('encode / decode: JSON text, none is null', T::encode(['vi' => 'Cao', 'en' => 'High']) === '{"en":"High","vi":"Cao"}' && T::encode([]) === null && T::encode(['en' => ' ']) === null
    && T::decode('{"en":"High","vi":"Cao"}') === ['en' => 'High', 'vi' => 'Cao'] && T::decode('') === [] && T::decode(null) === [] && T::decode('not json') === [] && T::decode(['de' => 'Hoch']) === ['de' => 'Hoch']);
$check('merge: what a screen typed, the languages it did not show kept', T::merge(['en' => 'High', 'fr' => 'Haute', 'vi' => 'Cao'], ['en' => 'Higher', 'vi' => '', 'de' => 'Hoch']) === ['de' => 'Hoch', 'en' => 'Higher', 'fr' => 'Haute']);

// ---- a row of a list: name_i18n (35), and name_en / name_vi (34) under it
$row = ['name' => '高', 'name_en' => 'High', 'name_vi' => '', 'color' => '#e67e22'];
$check('a row of schema 34 (before the upgrade): its columns, as today', T::fromValues($row, 'name') === ['en' => 'High']);
$check('a row before any has none', T::fromValues(['name' => '高'], 'name') === []);
$check('columns a site renamed', T::fromValues(['name' => '高', 'eng' => 'High'], 'name', ['en' => 'eng']) === ['en' => 'High']
    && T::fromValues(['name' => '高', 'tr' => '{"de":"Hoch"}'], 'name', [T::JSON_ROLE => 'tr']) === ['de' => 'Hoch']);
$both = ['name' => '高', 'name_i18n' => '{"en":"High (35)","de":"Hoch"}', 'name_en' => 'High (34)', 'name_vi' => 'Cao'];
$check('the JSON column first, a column of 34 under it', T::fromValues($both, 'name') === ['de' => 'Hoch', 'en' => 'High (35)', 'vi' => 'Cao'], T::fromValues($both, 'name'));

// ---- what a reader reads (the fallback order)
$tr = T::fromValues($row, 'name');
$check('an English reader reads the translation', T::label('高', $tr, 'en') === 'High' && T::label('高', $tr, 'en_US') === 'High');
$check('a Vietnamese reader with none reads the name as before', T::label('高', $tr, 'vi') === '高' && T::label('高', $tr, 'vi', 'Cao') === 'Cao');
$check('a Japanese reader reads the name as it is', T::label('高', $tr, 'ja') === '高' && T::label('高', $tr, 'ja', '高') === '高' && T::label('高', ['ja' => 'x'] + $tr, 'ja') === '高');
$check('another language reads the name as before', T::label('高', $tr, 'zh_CN', '高 (zh)') === '高 (zh)');
$check('order: the translation, then the line of the lang file, then as stored', T::label('高', ['de' => 'Hoch (site)'], 'de', 'Hoch') === 'Hoch (site)' && T::label('高', [], 'de', 'Hoch') === 'Hoch' && T::label('高', [], 'de') === '高');
$check('no translations: exactly as before', T::label('至急', [], 'en', 'Urgent') === 'Urgent' && T::label('お客さま確認待ち', [], 'en') === 'お客さま確認待ち');
$check('pick: none for a blank one', T::pick(['en' => ' '], 'en') === null && T::pick([], 'en') === null);
$check('pick: zh_CN, de_DE', T::pick(['zh_CN' => '高 (zh)'], 'zh_CN') === '高 (zh)' && T::pick(['zh_CN' => '高 (zh)'], 'zh-CN') === '高 (zh)' && T::pick(['de' => 'Hoch'], 'de_DE') === 'Hoch');

// ---- 「このサイトで使う言葉」
$available = T::locales();
$check('never saved: the language of the site', T::siteLocales(null, $available, 'en') === ['en'] && T::siteLocales(null, $available, 'ja') === []);
$check('never saved: and the languages the users chose', T::siteLocales(null, $available, 'ja', ['vi', 'zh-CN', 'ja', 'fr']) === ['vi', 'zh_CN']);
$check('never saved: and those a translation was typed in (en, vi of schema 34 stay on screen)', T::siteLocales(null, $available, 'ja', ['ko'], ['en', 'vi']) === ['en', 'ko', 'vi']);
$check('saved: as saved, in the order of the list', T::siteLocales(['de', 'en'], $available, 'ja', ['vi'], ['ko']) === ['en', 'de'] && T::siteLocales([], $available, 'en', ['vi']) === []);
$check('saved: a language no longer offered is left out', T::siteLocales(['fr', 'de'], $available, null) === ['de']);
$check('the saved choice in the state', T::savedLocales([]) === null && T::savedLocales([T::STATE_KEY => ['de', 'ja', 'zh-cn', 'de', 5]]) === ['de', 'zh_CN'] && T::savedLocales([T::STATE_KEY => []]) === []);

// ---- the rows ExmentPM makes: their translations, from the lang files
$want = [
    'priority' => [
        '至急' => ['en' => 'Urgent', 'vi' => 'Khẩn cấp', 'zh_CN' => '紧急', 'ko' => '긴급', 'es' => 'Urgente', 'de' => 'Dringend'],
        '高' => ['en' => 'High', 'vi' => 'Cao', 'zh_CN' => '高', 'ko' => '높음', 'es' => 'Alta', 'de' => 'Hoch'],
        '中' => ['en' => 'Normal', 'vi' => 'Trung bình', 'zh_CN' => '中', 'ko' => '보통', 'es' => 'Normal', 'de' => 'Normal'],
        '低' => ['en' => 'Low', 'vi' => 'Thấp', 'zh_CN' => '低', 'ko' => '낮음', 'es' => 'Baja', 'de' => 'Niedrig'],
    ],
    'resolution' => [
        '対応済み' => ['en' => 'Fixed', 'vi' => 'Đã xử lý', 'zh_CN' => '已修复', 'ko' => '해결됨', 'es' => 'Corregido', 'de' => 'Behoben'],
        '対応しない' => ['en' => 'Won\'t fix', 'vi' => 'Không xử lý', 'zh_CN' => '不修复', 'ko' => '수정 안 함', 'es' => 'No se corregirá', 'de' => 'Wird nicht behoben'],
        '無効' => ['en' => 'Invalid', 'vi' => 'Không hợp lệ', 'zh_CN' => '无效', 'ko' => '무효', 'es' => 'No válido', 'de' => 'Ungültig'],
        '重複' => ['en' => 'Duplicate', 'vi' => 'Trùng lặp', 'zh_CN' => '重复', 'ko' => '중복', 'es' => 'Duplicado', 'de' => 'Duplikat'],
        '再現しない' => ['en' => 'Can\'t reproduce', 'vi' => 'Không tái hiện được', 'zh_CN' => '无法重现', 'ko' => '재현 안 됨', 'es' => 'No se reproduce', 'de' => 'Nicht reproduzierbar'],
        '保留' => ['en' => 'On hold', 'vi' => 'Tạm hoãn', 'zh_CN' => '暂缓', 'ko' => '보류', 'es' => 'En espera', 'de' => 'Zurückgestellt'],
    ],
];
foreach ($want as $kind => $names) {
    $got = T::builtIns($kind);
    foreach ($names as $ja => $t) {
        ksort($t);
        $check("built in: $kind $ja in the six languages", ($got[$ja] ?? null) === $t, $got[$ja] ?? null);
    }
    $check("built in: $kind, those names only", array_keys($got) === array_keys($names), array_keys($got));
}
$b = T::builtIns('priority');

// a new install: the rows ExmentPM made have no translations yet - all six put in
$cols = [T::JSON_ROLE => 'name_i18n', 'en' => 'name_en', 'vi' => 'name_vi'];
$new = T::upgraded(['name' => '至急', 'display_order' => 0], 'name', $cols, $b);
$check('a new install: a row ExmentPM made gets the six languages', T::decode($new) === $b['至急'], $new);
$check('... once (the next run writes nothing)', T::upgraded(['name' => '至急', 'name_i18n' => $new], 'name', $cols, $b) === null);
// an upgrade from 34
$check('34 -> 35: name_en / name_vi are copied in, a typed one wins over the lang file', T::decode(T::upgraded(['name' => '高', 'name_en' => 'High!', 'name_vi' => 'Cao!'], 'name', $cols, $b))
    === ['de' => 'Hoch', 'en' => 'High!', 'es' => 'Alta', 'ko' => '높음', 'vi' => 'Cao!', 'zh_CN' => '高']);
$check('... a row the site renamed: only its own copied, nothing of ExmentPM\'s', T::decode(T::upgraded(['name' => 'すぐ', 'name_en' => 'ASAP'], 'name', $cols, $b)) === ['en' => 'ASAP']);
$check('... a row the site renamed, with none: nothing written', T::upgraded(['name' => 'すぐ'], 'name', $cols, $b) === null && T::upgraded(['name' => 'すぐ', 'name_en' => '', 'name_i18n' => ''], 'name', $cols, $b) === null);
$typed = ['name' => '低', 'name_i18n' => '{"de":"Gering","en":"Minor"}'];
$check('... a translation someone typed in the JSON column stays, the empty languages filled', T::decode(T::upgraded($typed, 'name', $cols, $b))
    === ['de' => 'Gering', 'en' => 'Minor', 'es' => 'Baja', 'ko' => '낮음', 'vi' => 'Thấp', 'zh_CN' => '低']);
$check('... the JSON column wins over a column of 34 of the same language', T::upgraded(['name' => 'すぐ', 'name_en' => 'old', 'name_i18n' => '{"en":"new"}'], 'name', $cols, $b) === null);
$check('... a site without the JSON column: nothing', T::upgraded(['name' => '至急'], 'name', ['en' => 'name_en'], $b) === null);
$check('seedMissing: only a row with ExmentPM\'s name', T::seedMissing([], 'すぐ', $b) === [] && T::seedMissing(['en' => 'x'], '至急', $b)['en'] === 'x');
// the default of 「このサイトで使う言葉」 does not count ExmentPM's own translations as typed
$check('typed: ExmentPM\'s own translations are not counted', T::typedLocales([['至急', $b['至急']], ['すぐ', ['vi' => 'Ngay']], ['高', ['en' => 'High!'] + $b['高']]], $b) === ['en', 'vi']);

// ---- a custom attribute and its choices
$os = A::definition([
    'id' => 12, 'label' => '開発の流れ', 'type' => 'select', 'options' => ['要件定義', '設計', '実装'],
    'i18n' => [
        'label' => ['en' => 'Phase', 'vi' => 'Giai đoạn', 'fr' => 'Phase'],
        'choices' => ['要件定義' => ['en' => 'Requirements', 'vi' => ''], '設計' => ['vi' => 'Thiết kế'], 'もう無い' => ['en' => 'Gone']],
    ],
]);
$check('a definition keeps the translations of its label, any language', $os['i18n']['label'] === ['en' => 'Phase', 'fr' => 'Phase', 'vi' => 'Giai đoạn'], $os['i18n']);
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
