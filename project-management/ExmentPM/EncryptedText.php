<?php

namespace App\Plugins\ExmentPM;

/**
 * The columns a site keeps encrypted ("Encrypt when saving", Exment 7.3.0 and later): Exment
 * reads them as their plain values, and gives them masked ("****1234") wherever they leave it.
 * The portal answers with the values itself, so it masks them the same way, with Exment's own
 * code. Before 7.3.0 there are no such columns: the values as they are.
 */
final class EncryptedText
{
    const CORE = 'Exceedone\Exment\Services\Encryption\EncryptedColumns';

    /**
     * The value of a row as the portal shows it.
     *
     * @param mixed $row (CustomValue)
     * @return array<string, mixed>
     */
    public static function of($row): array
    {
        return static::masked($row->custom_table ?? null, is_array($row->value) ? $row->value : []);
    }

    /**
     * @param mixed $table (CustomTable)
     * @param array<string, mixed> $value
     * @return array<string, mixed>
     */
    public static function masked($table, array $value): array
    {
        return is_object($table) && class_exists(self::CORE) ? (array) self::CORE::maskValues($value, $table) : $value;
    }

    /**
     * One value as it is shown; also an encrypted text itself (a revision, a row read from its json).
     *
     * @param mixed $column (CustomColumn)
     * @param mixed $value
     * @return mixed
     */
    public static function shown($column, $value)
    {
        return static::is($column) ? self::CORE::masked($column, $value) : $value;
    }

    /** @param mixed $column (CustomColumn) */
    public static function is($column): bool
    {
        return is_object($column) && class_exists(self::CORE) && self::CORE::isEncrypted($column);
    }

    /**
     * The names of the encrypted columns of a table.
     *
     * @param mixed $table (CustomTable)
     * @return array<int, string>
     */
    public static function names($table): array
    {
        return is_object($table) && class_exists(self::CORE) ? self::CORE::namesOf($table) : [];
    }

    /** Whether a table of the portal has an encrypted column (the import writes the rows as they come). */
    public static function inPortal(): bool
    {
        foreach (PortalSetup::tableMap() as $name) {
            if (is_string($name) && count(static::names(\Exceedone\Exment\Model\CustomTable::getEloquent($name))) > 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * The value of a row to copy its texts into a column of this or another table: masked, but the
     * real values into a column that is encrypted itself.
     *
     * @param mixed $row (CustomValue)
     * @param mixed $table (CustomTable)
     * @return array<string, mixed>
     */
    public static function into($row, $table, string $column): array
    {
        return in_array($column, static::names($table), true) ? (is_array($row->value) ? $row->value : []) : static::of($row);
    }

    /**
     * Whether a text holds a masked value, or the sentence shown for one that cannot be read (its key
     * is missing): saved, the real value would be lost. Anywhere in the text: a line added above or below it too.
     * Exactly four asterisks, so a line of them ("**********") and "**bold**" are texts as any other.
     *
     * @param mixed $text
     * @param mixed $shown the masked value of now (its end may begin with an asterisk: more than four in a row)
     */
    public static function holdsMask($text, $shown = null): bool
    {
        if (!is_string($text)) {
            return false;
        }
        // Exment takes such a text for a masked value and does not write it
        if (preg_match('/(?<!\*)\*{4}(?!\*)/', $text) === 1 || (class_exists(self::CORE) && self::CORE::isMaskLike($text))) {
            return true;
        }
        $marks = strlen(strval($shown)) > 4 ? [strval($shown)] : [];
        foreach (function_exists('exmtrans') ? ['unreadable', 'unavailable'] : [] as $why) {
            $marks[] = strval(exmtrans('encrypted.' . $why));
        }
        foreach ($marks as $mark) {
            if ($mark !== '' && str_contains($text, $mark)) {
                return true;
            }
        }

        return false;
    }

    /** @var array<string, string> what changed() left out though the person wrote something: column => its name on the screen */
    private static array $refused = [];

    /**
     * What a form sent back, without the encrypted columns it did not change: as in Exment's form, empty
     * or masked, the value stays as it is. So does a text that holds the masked value (holdsMask()): the
     * person is told to enter the whole text again (refused()).
     *
     * @param mixed $row (CustomValue)
     * @param array<string, mixed> $value
     * @param array<string, mixed> $sentAs the values before they were cleaned (null: $value)
     * @return array<string, mixed>
     */
    public static function changed($row, array $value, ?array $sentAs = null): array
    {
        $names = static::names($row->custom_table ?? null);
        $now = count($names) > 0 && is_array($row->value) ? $row->value : [];
        foreach ($names as $name) {
            if (!array_key_exists($name, $value) || !isset($now[$name]) || $now[$name] === '') {
                continue;
            }
            $sent = ($sentAs ?? $value)[$name] ?? $value[$name];
            if ($sent === null || $sent === '') {
                unset($value[$name]);
            } elseif (static::holdsMask($sent, $shown = strval(static::of($row)[$name] ?? ''))) {
                unset($value[$name]);
                if (trim($sent) !== $shown) {
                    static::$refused[$name] = static::label($row->custom_table, $name);
                }
            }
        }

        return $value;
    }

    /**
     * The columns changed() did not save since this was last asked, though the person wrote in them.
     *
     * @return array<string, string> column => its name on the screen
     */
    public static function refused(): array
    {
        $refused = static::$refused;
        static::$refused = [];

        return $refused;
    }

    /** @param mixed $table (CustomTable) */
    private static function label($table, string $name): string
    {
        foreach ($table->custom_columns ?? [] as $column) {
            if ($column->column_name === $name) {
                return strval($column->column_view_name);
            }
        }

        return $name;
    }
}
