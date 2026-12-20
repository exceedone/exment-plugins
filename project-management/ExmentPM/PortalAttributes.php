<?php

namespace App\Plugins\ExmentPM;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The custom attributes of a project's issues: the items a project adds to its issues
 * (an OS, a customer's name, a version...), as Backlog's 「カスタム属性」.
 *
 * The definitions are rows of pm_portal_attributes, one project each. The values are on the
 * issue itself, in one column of the issue table (pm_attributes, a textarea): a JSON object keyed
 * by the id of the definition, {"12":"Windows","13":3.5,"14":"2026-12-01","15":["a","b"],"16":[7]}.
 * So Exment's revisions keep their history, and a move, a copy, the trash and an export of the
 * issue carry them. An id, not a name: renaming an attribute changes no issue.
 *
 * A project uses them once its manager turns 「カスタム属性」 on (the switch use_attributes, off
 * at first). A deleted attribute is only marked: its values stay, hidden, and come back with it.
 *
 * The shared attributes (「共通のカスタム属性」) are rows of the same table with project_id 0
 * (SHARED), edited by a system administrator on the portal's ⚙ settings. Every project's issues
 * show them, before the project's own, whether its switch is on or off. Their ids come from the
 * same sequence as the others, so one JSON holds both without a clash, and a move to another
 * project keeps their values as they are.
 *
 * A definition may name itself and its choices in other languages (PortalTranslations: any language):
 * options.i18n = {"label": {"en": "...", "vi": "..."}, "choices": {"<choice>": {"en": "..."}}}.
 * Only what is shown changes (labelFor(), choiceFor(), payload()): an issue keeps the choice as it
 * is typed in the list, and the Excel / CSV export, the filters and a move read it as before.
 */
class PortalAttributes
{
    const TABLE = 'pm_portal_attributes';
    /** The project_id of the shared attributes. */
    const SHARED = 0;
    const TYPES = ['text', 'number', 'date', 'select', 'multi_select', 'user'];

    const MAX_PER_PROJECT = 30;
    const MAX_OPTIONS = 50;
    const MAX_OPTION_LENGTH = 100;
    const MAX_LABEL = 40;
    const TEXT_MAX = 1000;

    /** @var array<int, array<int, array<string, mixed>>>|null project id => definitions (with the deleted) */
    protected static $cache = null;

    /** @var bool|null */
    protected static $exists = null;

    public static function exists(): bool
    {
        if (static::$exists === null) {
            try {
                static::$exists = PortalTables::hasTable(static::TABLE);
            } catch (\Throwable $e) {
                return false;
            }
        }
        return static::$exists;
    }

    /** The issue column that holds the values. */
    public static function column(): string
    {
        return strval(array_get(PortalDefinition::config(), 'issue_extra.attributes', PortalSchema::ISSUE_COLUMNS['attributes']));
    }

    public static function forget(): void
    {
        static::$cache = null;
    }

    /**
     * The definitions of a project, in their order: its own only (SHARED: the shared ones).
     *
     * @return array<int, array{id: int, label: string, type: string, options: array<int, string>, required: bool, unit: string, decimals: int, max: int, sort: int, deleted: bool}>
     */
    public static function forProject(int $projectId, bool $withDeleted = false): array
    {
        if (static::$cache === null) {
            static::$cache = [];
        }
        if (!array_key_exists($projectId, static::$cache)) {
            static::$cache[$projectId] = [];
            if (static::exists()) {
                foreach (DB::table(static::TABLE)->where('project_id', $projectId)->orderBy('sort')->orderBy('id')->get() as $row) {
                    static::$cache[$projectId][] = static::fromRow($row);
                }
            }
        }

        return array_values(array_filter(static::$cache[$projectId], function ($d) use ($withDeleted) {
            return $withDeleted || !$d['deleted'];
        }));
    }

    /**
     * The shared attributes, in their order.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function shared(bool $withDeleted = false): array
    {
        return static::forProject(static::SHARED, $withDeleted);
    }

    /**
     * Every definition an issue of the project may hold a value of: the shared ones, then the
     * project's own - whether its switch is on or not (a move, the save of the values).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(int $projectId, bool $withDeleted = false): array
    {
        return array_merge(static::shared($withDeleted), $projectId === static::SHARED ? [] : static::forProject($projectId, $withDeleted));
    }

    /**
     * The definitions the issues of a project show: the shared ones, then the project's own
     * while its switch is on.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function forIssues($project, bool $withDeleted = false): array
    {
        if (!static::exists() || !isset($project)) {
            return [];
        }
        $own = static::projectOn($project) ? static::forProject(intval($project->id), $withDeleted) : [];

        return array_merge(static::shared($withDeleted), $own);
    }

    /** Whether the issues of a project show custom attributes (shared ones, or its own). */
    public static function active($project): bool
    {
        return static::exists() && isset($project) && (static::projectOn($project) || !empty(static::shared()));
    }

    /** @return array<string, mixed> */
    protected static function fromRow($row): array
    {
        $o = json_decode(strval($row->options ?? ''), true);
        $o = is_array($o) ? $o : [];

        return static::definition([
            'id' => intval($row->id),
            'label' => strval($row->label),
            'type' => strval($row->type),
            'options' => (array) ($o['choices'] ?? []),
            'required' => boolval($row->required),
            'unit' => strval($o['unit'] ?? ''),
            'decimals' => intval($o['decimals'] ?? 0),
            'max' => intval($o['max'] ?? static::TEXT_MAX),
            'sort' => intval($row->sort),
            'deleted' => $row->deleted_at !== null,
            'shared' => intval($row->project_id) === static::SHARED,
            'i18n' => $o['i18n'] ?? [],
        ]);
    }

    /**
     * A definition in one shape (no database: the CI checks it).
     *
     * @param array<string, mixed> $d
     * @return array<string, mixed>
     */
    public static function definition(array $d): array
    {
        $type = in_array($d['type'] ?? '', static::TYPES, true) ? $d['type'] : 'text';
        $options = [];
        if (in_array($type, ['select', 'multi_select'], true)) {
            foreach ((array) ($d['options'] ?? []) as $o) {
                $o = mb_substr(trim(strval($o)), 0, static::MAX_OPTION_LENGTH);
                if ($o !== '' && !in_array($o, $options, true)) {
                    $options[] = $o;
                }
            }
            $options = array_slice($options, 0, static::MAX_OPTIONS);
        }
        // the names in other languages: of the label, and of the choices the list has
        $i18n = is_array($d['i18n'] ?? null) ? $d['i18n'] : [];
        $choices = [];
        foreach ((array) ($i18n['choices'] ?? []) as $choice => $t) {
            $choice = mb_substr(trim(strval($choice)), 0, static::MAX_OPTION_LENGTH);
            $t = PortalTranslations::clean($t, static::MAX_OPTION_LENGTH);
            if (in_array($choice, $options, true) && !empty($t)) {
                $choices[$choice] = $t;
            }
        }

        return [
            'id' => intval($d['id'] ?? 0),
            'label' => mb_substr(trim(strval($d['label'] ?? '')), 0, static::MAX_LABEL),
            'type' => $type,
            'options' => $options,
            'required' => !empty($d['required']),
            'unit' => $type === 'number' ? mb_substr(trim(strval($d['unit'] ?? '')), 0, 10) : '',
            'decimals' => $type === 'number' ? max(0, min(4, intval($d['decimals'] ?? 0))) : 0,
            'max' => $type === 'text' ? max(1, min(static::TEXT_MAX, intval($d['max'] ?? static::TEXT_MAX))) : 0,
            'sort' => intval($d['sort'] ?? 0),
            'deleted' => !empty($d['deleted']),
            'shared' => !empty($d['shared']),
            'i18n' => ['label' => PortalTranslations::clean($i18n['label'] ?? [], static::MAX_LABEL), 'choices' => $choices],
        ];
    }

    /**
     * The name of a definition a reader of $locale reads: its translation, else as typed.
     *
     * @param array<string, mixed> $d
     */
    public static function labelFor(array $d, ?string $locale): string
    {
        return PortalTranslations::label(strval($d['label']), (array) ($d['i18n']['label'] ?? []), $locale);
    }

    /**
     * A choice of a definition as a reader of $locale reads it: its translation, else as kept.
     *
     * @param array<string, mixed> $d
     */
    public static function choiceFor(array $d, string $choice, ?string $locale): string
    {
        return PortalTranslations::label($choice, (array) ($d['i18n']['choices'][$choice] ?? []), $locale);
    }

    /**
     * The choices that read differently in $locale: kept => shown (empty: none).
     *
     * @param array<string, mixed> $d
     * @return array<string, string>
     */
    public static function choicesFor(array $d, ?string $locale): array
    {
        $out = [];
        foreach ($d['options'] as $o) {
            $shown = static::choiceFor($d, $o, $locale);
            if ($shown !== $o) {
                $out[$o] = $shown;
            }
        }
        return $out;
    }

    /** The reader's locale (the app's), without Laravel in the CI. */
    protected static function readerLocale(): ?string
    {
        try {
            return class_exists(PortalI18n::class) ? PortalI18n::locale() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The definitions for the screen (short keys).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function payload($project, ?string $locale = null): array
    {
        $locale = $locale ?? static::readerLocale();

        return array_map(function ($d) use ($locale) {
            // l: the name in the reader's language; o: the choices as kept (the values), on: those
            // that read differently in that language, kept => shown
            $p = ['id' => $d['id'], 'l' => static::labelFor($d, $locale), 't' => $d['type'], 'o' => $d['options'], 'r' => $d['required'], 'u' => $d['unit'], 'd' => $d['decimals'], 'mx' => $d['max'], 's' => $d['shared']];
            $on = static::choicesFor($d, $locale);
            if (!empty($on)) {
                $p['on'] = $on;
            }
            return $p;
        }, static::forIssues($project));
    }

    // ---- values ------------------------------------------------------------

    /**
     * The values kept on an issue.
     *
     * @param mixed $raw the column's value (a JSON string)
     * @return array<string, mixed> definition id => value
     */
    public static function decode($raw): array
    {
        if (is_array($raw)) {
            $v = $raw;
        } else {
            $v = json_decode(strval($raw), true);
        }
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $k => $value) {
            if (preg_match('/^[1-9][0-9]{0,9}$/', strval($k)) && $value !== null && $value !== '' && $value !== []) {
                $out[strval($k)] = $value;
            }
        }
        return $out;
    }

    /** @param array<string, mixed> $values */
    public static function encode(array $values): string
    {
        $values = static::decode($values);
        if (empty($values)) {
            return '';
        }
        ksort($values, SORT_NUMERIC);
        return strval(json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * One value against its definition (no database: the CI checks it).
     *
     * @param array<string, mixed> $d
     * @param mixed $raw
     * @return array{0: mixed, 1: string|null} the value to keep (null: empty), or the rule it breaks
     */
    public static function normalize(array $d, $raw): array
    {
        if ($raw === null || $raw === '' || $raw === []) {
            return [null, null];
        }
        switch ($d['type']) {
            case 'number':
                if (!is_numeric($raw) || is_bool($raw)) {
                    return [null, 'attr_number'];
                }
                $n = round(floatval($raw), $d['decimals']);
                if (abs($n) > 1e12) {
                    return [null, 'attr_number'];
                }
                return [$d['decimals'] === 0 ? intval($n) : $n, null];
            case 'date':
                $s = is_scalar($raw) ? trim(strval($raw)) : '';
                $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $s);
                if ($dt === false || $dt->format('Y-m-d') !== $s) {
                    return [null, 'attr_date'];
                }
                return [$s, null];
            case 'select':
                $s = is_scalar($raw) ? strval($raw) : '';
                return in_array($s, $d['options'], true) ? [$s, null] : [null, 'attr_choice'];
            case 'multi_select':
                $list = [];
                foreach ((array) $raw as $one) {
                    $s = is_scalar($one) ? strval($one) : '';
                    if (!in_array($s, $d['options'], true)) {
                        return [null, 'attr_choice'];
                    }
                    if (!in_array($s, $list, true)) {
                        $list[] = $s;
                    }
                }
                // in the order of the choices
                usort($list, function ($a, $b) use ($d) {
                    return array_search($a, $d['options'], true) <=> array_search($b, $d['options'], true);
                });
                return [empty($list) ? null : $list, null];
            case 'user':
                $ids = [];
                foreach ((array) $raw as $one) {
                    if (!is_scalar($one) || !preg_match('/^[1-9][0-9]{0,9}$/', strval($one))) {
                        return [null, 'attr_user'];
                    }
                    $ids[] = intval($one);
                }
                $ids = array_values(array_unique($ids));
                return [empty($ids) ? null : $ids, null];
            default:
                $s = is_scalar($raw) ? trim(str_replace(["\r\n", "\r"], "\n", strval($raw))) : '';
                if (mb_strlen($s) > $d['max']) {
                    return [null, 'attr_text_long'];
                }
                return [$s === '' ? null : $s, null];
        }
    }

    /**
     * The values a write asks for, checked against the definitions of the project (no database:
     * the CI checks it). Values of attributes not defined there (deleted, of another project)
     * are kept as they were.
     *
     * @param array<int, array<string, mixed>> $defs every definition of the project, the deleted too
     * @param mixed $asked the column's new value
     * @param mixed $stored the column's value before
     * @param array<int, int>|null $members the project's members (null: not checked)
     * @param bool $updating a change of an issue there is: a required attribute it had no value of
     *     before may stay empty (an attribute added, or made required, after the issue was made: the
     *     screen marks it, and the other values can still be changed one by one)
     * @return array{0: string, 1: array<int, array{0: string, 1: string}>} the JSON to keep, and the errors [label, rule]
     */
    public static function check(array $defs, $asked, $stored, ?array $members, bool $updating = false): array
    {
        $new = static::decode($asked);
        $old = static::decode($stored);
        $out = $old;
        $errors = [];
        $byId = [];
        foreach ($defs as $d) {
            $byId[strval($d['id'])] = $d;
        }
        foreach ($byId as $id => $d) {
            if ($d['deleted']) {
                continue;
            }
            [$value, $why] = static::normalize($d, $new[$id] ?? null);
            if ($why === null && $d['type'] === 'user' && $members !== null && $value !== null) {
                $added = array_diff($value, array_map('intval', (array) ($old[$id] ?? [])));
                if (!empty(array_diff($added, $members))) {
                    $why = 'attr_user';
                }
            }
            if ($why === null && $value === null && $d['required'] && !($updating && !array_key_exists($id, $old))) {
                $why = 'attr_required';
            }
            if ($why !== null) {
                $errors[] = [static::labelFor($d, static::readerLocale()), $why];
                continue;
            }
            if ($value === null) {
                unset($out[$id]);
            } else {
                $out[$id] = $value;
            }
        }

        return [static::encode($out), $errors];
    }

    /**
     * A value as a person reads it.
     *
     * @param array<string, mixed> $d
     * @param mixed $value
     * @param array<int, string> $userNames
     * @param string|null $locale the reader's, to show a choice in that language; null: as kept
     *     (the Excel / CSV export)
     */
    public static function text(array $d, $value, array $userNames = [], ?string $locale = null): string
    {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }
        $choice = function ($v) use ($d, $locale) {
            return $locale === null ? strval($v) : static::choiceFor($d, strval($v), $locale);
        };
        switch ($d['type']) {
            case 'number':
                $s = number_format(floatval($value), $d['decimals']);
                return $d['unit'] !== '' ? $s . ' ' . $d['unit'] : $s;
            case 'select':
                return is_scalar($value) ? $choice($value) : '';
            case 'multi_select':
                return implode('、', array_map($choice, (array) $value));
            case 'user':
                return implode('、', array_map(function ($id) use ($userNames) {
                    return $userNames[intval($id)] ?? ('#' . intval($id));
                }, (array) $value));
            default:
                return is_scalar($value) ? strval($value) : '';
        }
    }

    /**
     * The values of an issue moved to another project: those of the shared attributes kept as
     * they are; the others kept where the other project has an attribute of the same name and
     * kind (and, for a choice, the same choice), dropped else.
     *
     * @param array<int, array<string, mixed>> $from the definitions of the project it leaves (the deleted too)
     * @param array<int, array<string, mixed>> $to the definitions of the project it goes to
     * @param mixed $stored
     * @param array<int, int>|null $members the people of the project it goes to (a user attribute keeps only them)
     * @return array{0: string, 1: array<int, string>} the JSON for the new project, and the labels dropped
     */
    public static function move(array $from, array $to, $stored, ?array $members = null): array
    {
        $values = static::decode($stored);
        $targets = [];
        foreach ($to as $d) {
            if (!$d['deleted']) {
                $targets[mb_strtolower($d['label']) . "\0" . $d['type']] = $d;
            }
        }
        $out = [];
        $dropped = [];
        // the shared ones first: the same attribute in every project, kept as they are (a deleted
        // one too, hidden as before)
        foreach ($from as $d) {
            $id = strval($d['id']);
            if (!empty($d['shared']) && array_key_exists($id, $values)) {
                $out[$id] = $values[$id];
            }
        }
        foreach ($from as $d) {
            $id = strval($d['id']);
            if (!empty($d['shared']) || !array_key_exists($id, $values)) {
                continue;
            }
            $t = $targets[mb_strtolower($d['label']) . "\0" . $d['type']] ?? null;
            [$value, $why] = $t === null ? [null, 'none'] : static::normalize($t, $values[$id]);
            if ($t !== null && $why === null && $t['type'] === 'user' && $members !== null && $value !== null) {
                $value = array_values(array_intersect($value, $members));
                $value = empty($value) ? null : $value;
            }
            if ($t === null || $why !== null || $value === null) {
                $dropped[] = $d['label'];
                continue;
            }
            // a shared attribute of the same name with a value already keeps its own
            if (!empty($t['shared']) && array_key_exists(strval($t['id']), $out)) {
                $dropped[] = $d['label'];
                continue;
            }
            $out[strval($t['id'])] = $value;
        }

        return [static::encode($out), $dropped];
    }

    /**
     * Definitions by their ids, of any project (the history of an issue names them).
     *
     * @param array<int, int|string> $ids
     * @return array<string, array<string, mixed>>
     */
    public static function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (empty($ids) || !static::exists()) {
            return [];
        }
        $out = [];
        foreach (DB::table(static::TABLE)->whereIn('id', $ids)->get() as $row) {
            $out[strval($row->id)] = static::fromRow($row);
        }
        return $out;
    }

    /** Whether a project uses custom attributes (its switch). */
    public static function projectOn($project): bool
    {
        $column = strval(array_get(PortalDefinition::config(), 'project_extra.use_attributes', 'use_attributes'));

        return static::exists() && isset($project) && boolval(intval(array_get((array) $project->value, $column, 0)));
    }

    /**
     * Before an issue is saved: its values as kept - a number rounded to its decimals, the
     * choices in the order of the list, the users once each - so the screen, the history and an
     * export read the same value. Not on a move (the move made them for the new project), and
     * not when the rules refuse the write (they have said so already).
     */
    public static function normalizeSaving(\Exceedone\Exment\Model\CustomValue $issue): void
    {
        if (!static::exists() || PortalRules::moving($issue)) {
            return;
        }
        $column = static::column();
        $value = (array) $issue->value;
        if (!array_key_exists($column, $value) || $value[$column] === null || $value[$column] === '') {
            return;
        }
        $defs = static::all(intval($issue->parent_id), true);
        if (empty($defs)) {
            return;
        }
        $stored = $issue->exists ? array_get(PortalValueKey::originalValue($issue), $column) : '';
        [$json, $errors] = static::check($defs, $value[$column], $stored, null, (bool) $issue->exists);
        $now = is_array($value[$column]) ? strval(json_encode($value[$column], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) : strval($value[$column]);
        if (empty($errors) && $json !== $now) {
            $issue->setValue([$column => $json]);
        }
    }

    // ---- the definitions ---------------------------------------------------

    /**
     * Add or change a definition.
     *
     * @param array<string, mixed> $input
     * @return array{0: int|null, 1: string|null} the id, or why it was refused
     */
    public static function save(int $projectId, array $input, int $userId): array
    {
        $id = intval($input['id'] ?? 0);
        $all = static::forProject($projectId, true);
        $old = null;
        foreach ($all as $d) {
            if ($d['id'] === $id) {
                $old = $d;
            }
        }
        if ($id > 0 && $old === null) {
            return [null, 'not_found'];
        }
        $d = static::definition([
            'type' => $old['type'] ?? strval($input['type'] ?? ''),
        ] + $input);
        if ($d['label'] === '') {
            return [null, 'label'];
        }
        // a project's own attribute does not take the name of a shared one either (both show on its issues)
        $others = $projectId === static::SHARED ? $all : array_merge($all, static::shared());
        foreach ($others as $other) {
            if (!$other['deleted'] && $other['id'] !== $id && mb_strtolower($other['label']) === mb_strtolower($d['label'])) {
                return [null, 'label_taken'];
            }
        }
        if (in_array($d['type'], ['select', 'multi_select'], true) && empty($d['options'])) {
            return [null, 'options'];
        }
        if ($id === 0 && count(static::forProject($projectId)) >= static::MAX_PER_PROJECT) {
            return [null, 'too_many'];
        }
        // the names in other languages: as sent, or (a pane that sends none) those it had, for the
        // choices the list still has
        if (!array_key_exists('i18n', $input) && $old !== null) {
            $d = static::definition(['i18n' => $old['i18n']] + $d);
        }
        $kept = ['choices' => $d['options'], 'unit' => $d['unit'], 'decimals' => $d['decimals'], 'max' => $d['max']];
        if (!empty($d['i18n']['label']) || !empty($d['i18n']['choices'])) {
            $kept['i18n'] = $d['i18n'];
        }
        $values = [
            'label' => $d['label'],
            'options' => json_encode($kept, JSON_UNESCAPED_UNICODE),
            'required' => $d['required'] ? 1 : 0,
            'updated_user_id' => $userId,
            'updated_at' => now(),
        ];
        if ($old === null) {
            $sort = 1 + intval(DB::table(static::TABLE)->where('project_id', $projectId)->max('sort'));
            $id = intval(DB::table(static::TABLE)->insertGetId($values + [
                'project_id' => $projectId, 'type' => $d['type'], 'sort' => $sort,
                'created_user_id' => $userId, 'created_at' => now(),
            ]));
        } else {
            DB::table(static::TABLE)->where('id', $id)->update($values);
        }
        static::forget();
        Log::info('pm_portal: attribute ' . $id . ' of ' . static::owner($projectId) . ' saved by user ' . $userId);

        return [$id, null];
    }

    /** Mark a definition deleted, or bring it back. Its values stay on the issues. */
    public static function setDeleted(int $projectId, int $id, bool $deleted, int $userId): bool
    {
        $n = DB::table(static::TABLE)->where('project_id', $projectId)->where('id', $id)
            ->update(['deleted_at' => $deleted ? now() : null, 'updated_user_id' => $userId, 'updated_at' => now()]);
        static::forget();
        if ($n > 0) {
            Log::info('pm_portal: attribute ' . $id . ' of ' . static::owner($projectId) . ($deleted ? ' deleted' : ' restored') . ' by user ' . $userId);
        }
        return $n > 0;
    }

    /** @param array<int, int> $ids the definitions in their new order */
    public static function reorder(int $projectId, array $ids): void
    {
        $n = 0;
        foreach ($ids as $id) {
            DB::table(static::TABLE)->where('project_id', $projectId)->where('id', intval($id))->update(['sort' => ++$n]);
        }
        static::forget();
    }

    /**
     * The state of the settings pane.
     *
     * @return array<string, mixed>
     */
    public static function state(int $projectId): array
    {
        $defs = static::forProject($projectId, true);

        return [
            'on' => static::exists(),
            'types' => static::TYPES,
            'max' => static::MAX_PER_PROJECT,
            'defs' => array_map(function ($d) {
                return ['id' => $d['id'], 'l' => $d['label'], 't' => $d['type'], 'o' => $d['options'], 'r' => $d['required'], 'u' => $d['unit'], 'd' => $d['decimals'], 'mx' => $d['max'], 'del' => $d['deleted'], 'i18n' => $d['i18n']];
            }, $defs),
            // a project's pane names the shared ones (they show first on its issues)
            'shared' => $projectId === static::SHARED ? [] : array_map(function ($d) {
                return $d['label'];
            }, static::shared()),
        ];
    }

    /**
     * One change of the definitions, asked by a settings pane (a project's, or the shared ones'
     * on the portal's settings): save, delete, restore or order.
     *
     * @param array<string, mixed> $input
     * @return array{0: int, 1: string|null, 2: string|null} the HTTP status, the error, its message
     */
    public static function apply(int $projectId, string $action, array $input, int $userId): array
    {
        switch ($action) {
            case 'save':
                $options = $input['options'] ?? [];
                if (is_string($options)) {
                    $options = preg_split('/\r\n|\r|\n/', $options) ?: [];
                }
                $fields = [
                    'id' => $input['id'] ?? 0,
                    'type' => $input['type'] ?? '',
                    'label' => $input['label'] ?? '',
                    'options' => (array) $options,
                    'required' => filter_var($input['required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    'unit' => $input['unit'] ?? '',
                    'decimals' => $input['decimals'] ?? 0,
                    'max' => $input['max'] ?? static::TEXT_MAX,
                ];
                // the names in other languages, when the pane sends them (the shared ones' does)
                if (array_key_exists('i18n', $input)) {
                    $fields['i18n'] = is_array($input['i18n']) ? $input['i18n'] : [];
                }
                [, $why] = static::save($projectId, $fields, $userId);
                if ($why !== null) {
                    return [422, 'attribute_' . $why, strval(PortalDefinition::trans('attributes.err_' . $why, ['max' => static::MAX_PER_PROJECT]))];
                }
                return [200, null, null];
            case 'delete':
            case 'restore':
                if (!static::setDeleted($projectId, intval($input['id'] ?? 0), $action === 'delete', $userId)) {
                    return [404, 'not_found', null];
                }
                return [200, null, null];
            case 'order':
                static::reorder($projectId, array_map('intval', (array) ($input['ids'] ?? [])));
                return [200, null, null];
            default:
                return [422, 'invalid', null];
        }
    }

    /** Who a definition belongs to, for the log. */
    protected static function owner(int $projectId): string
    {
        return $projectId === static::SHARED ? 'the shared attributes' : 'project ' . $projectId;
    }
}
