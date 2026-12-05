<?php

namespace App\Plugins\ExmentSupportDesk;

/**
 * The first data of the support desk (Schema::seeds(), Schema::inquiryBoxes()) in the language of
 * the person who sets it up: each row has a key ("_seed"), its words in that language come from the
 * lang files (sd.php, group "seed.<group>.<key>.<field>"). Japanese is the one in Schema; another
 * language without a word for it gets the English one, then the Japanese one.
 */
class SdSeeds
{
    /** the fields of a row that are words */
    const FIELDS = ['name', 'description', 'body', 'title', 'keywords'];

    /** the language of the setup: the one of the person (Exment's), "ja" when not known */
    public static function locale(): string
    {
        try {
            $locale = strval(app()->getLocale());
        } catch (\Throwable $e) {
            $locale = '';
        }

        return $locale !== '' ? $locale : 'ja';
    }

    /**
     * One row in a language: its words, and without its key.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function row(string $group, array $row, ?string $locale = null): array
    {
        $key = $row['_seed'] ?? null;
        unset($row['_seed']);
        $locale = $locale ?? static::locale();
        if (!is_string($key) || $key === '' || $locale === 'ja') {
            return $row;
        }
        foreach (static::FIELDS as $field) {
            if (!array_key_exists($field, $row)) {
                continue;
            }
            foreach ([$locale, 'en'] as $lang) {
                $word = Lang::in($lang, "seed.$group.$key.$field");
                if ($word !== null) {
                    $row[$field] = $word;
                    break;
                }
            }
        }

        return $row;
    }

    /**
     * The rows of the tables in a language.
     *
     * @param array<string, array<int, array<string, mixed>>> $seeds table name => rows
     * @param array<string, string> $groups table name => group of the lang files
     * @return array<string, array<int, array<string, mixed>>>
     */
    public static function all(array $seeds, array $groups, ?string $locale = null): array
    {
        $out = [];
        foreach ($seeds as $table => $rows) {
            $group = $groups[$table] ?? $table;
            $out[$table] = array_map(fn ($row) => static::row($group, $row, $locale), $rows);
        }

        return $out;
    }
}
