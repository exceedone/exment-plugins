<?php

namespace App\Plugins\ExmentExpense;

/**
 * The answer of an AI, put into the form that was asked for: {the name of a field: its value}. A model on the site's own server is
 * not always held to that form. What can be told is taken, the rest is left out, and the person fills it in.
 *
 * Nothing of Exment is used here (expense/tools/test-ocr.php).
 */
class OcrAnswer
{
    /** What a model writes where the form asks for null. */
    protected const NOTHING = ['', 'null', 'none', 'nil', 'n/a', 'na', 'unknown', 'undefined', '不明', '記載なし', 'なし', '-', '－', '―'];

    /**
     * @param mixed $data
     * @param array<int, string> $names the fields asked
     * @return array<string, mixed>
     */
    public static function shape($data, array $names): array
    {
        if (!is_array($data)) {
            return [];
        }
        $found = static::found($data, $names);
        foreach (count($found) > 0 ? [] : $data as $inner) {
            // {"fields": {…}}, {"result": [{"name": …, "value": …}]}
            $found = is_array($inner) ? static::found($inner, $names) : [];
            if (count($found) > 0) {
                break;
            }
        }
        return $found;
    }

    /** @return array<string, mixed> */
    protected static function found(array $data, array $names): array
    {
        $found = [];
        foreach ($data as $key => $value) {
            if (is_int($key) && is_array($value)) {
                $key = $value['name'] ?? $value['column_name'] ?? $value['field'] ?? $value['key'] ?? null;
            }
            $name = is_string($key) ? strtolower(strtr(trim($key), [' ' => '_', '-' => '_'])) : '';
            $value = is_array($value) ? ($value['value'] ?? null) : $value;
            if (!in_array($name, $names, true) || isset($found[$name]) || !(is_string($value) || is_int($value) || is_float($value))
                || in_array(mb_strtolower(trim(strval($value))), static::NOTHING, true)) {
                continue;
            }
            $found[$name] = $value;
        }
        return $found;
    }
}
