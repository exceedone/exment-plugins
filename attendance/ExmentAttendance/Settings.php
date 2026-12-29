<?php

namespace App\Plugins\ExmentAttendance;

/**
 * The settings of the app (the table 勤怠の設定, one row a key), read once for a request: the
 * weekly days off, the closing unit, the main departments and the approvers are all here, and a
 * screen asks for many of them.
 */
class Settings
{
    /** @var array<string, string>|null key => value */
    protected static $all;

    /** @return array<string, string> key => value (empty before the tables are made) */
    public static function all(): array
    {
        if (!isset(static::$all)) {
            static::$all = [];
            try {
                $table = Att::table(Att::T_SETTING);
                if (isset($table)) {
                    // two rows of a key (two tabs at once): the later one is used, and set() writes both
                    foreach ($table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')->orderBy('id')->get() as $row) {
                        $v = (array) $row->value;
                        static::$all[strval($v['setting_key'] ?? '')] = strval($v['setting_value'] ?? '');
                    }
                }
            } catch (\Throwable $e) {
                // no table yet (before the upgrade): the defaults
                static::$all = [];
            }
        }

        return static::$all;
    }

    public static function get(string $key): ?string
    {
        return static::all()[$key] ?? null;
    }

    /** @return array<int, string> the values of the keys that begin with $prefix and end with a number, by this number */
    public static function numbered(string $prefix): array
    {
        $result = [];
        foreach (static::all() as $key => $value) {
            $key = strval($key);
            if (str_starts_with($key, $prefix) && ctype_digit(substr($key, strlen($prefix)))) {
                $result[intval(substr($key, strlen($prefix)))] = $value;
            }
        }

        return $result;
    }

    /** Keep a value; null takes the setting away (the default counts again). */
    public static function set(string $key, ?string $value): void
    {
        $table = Att::table(Att::T_SETTING);
        $rows = $table->getValueModel()->query()->withoutGlobalScopes()->whereNull('deleted_at')
            ->where(Att::key(Att::T_SETTING, 'setting_key'), $key)->orderBy('id')->get();
        Guard::app(function () use ($table, $rows, $key, $value) {
            if ($value === null) {
                foreach ($rows as $row) {
                    $row->delete();
                }
            } else {
                foreach (count($rows) > 0 ? $rows : [$table->getValueModel()] as $row) {
                    $row->setValue(['setting_key' => $key, 'setting_value' => $value]);
                    $row->save();
                }
            }
        });
        static::forget();
    }

    public static function forget(): void
    {
        static::$all = null;
    }
}
