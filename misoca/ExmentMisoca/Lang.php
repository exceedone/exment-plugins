<?php

namespace App\Plugins\ExmentMisoca;

/**
 * The words of the plugin (resources/lang/<language>/misoca.php: ja, en, vi, zh_CN, ko, de, es).
 */
class Lang
{
    /** the namespace of the words (Exment: "exment_" + snake_case of the plugin name) */
    const LANG = 'exment_exment_misoca::misoca.';

    /**
     * @param array<string, mixed> $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        return strval(trans(self::LANG . $key, $replace));
    }
}
