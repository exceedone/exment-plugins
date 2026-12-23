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
     * What a form sent back, without the encrypted columns it did not change: as in Exment's form, empty
     * or masked, the value stays as it is. So does one that begins with the mask ("****1234 and more"):
     * the real value is not known on the screen, and would be lost.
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
            if ($sent === null || $sent === '' || (is_string($sent) && str_starts_with($sent, '****'))) {
                unset($value[$name]);
            }
        }

        return $value;
    }
}
