<?php

namespace App\Plugins\ExmentFreee;

/**
 * The words of the plugin (resources/lang/{ja,en}/freee.php).
 */
class Lang
{
    /** the namespace of the words (Exment: "exment_" + snake_case of the plugin name) */
    const LANG = 'exment_exment_freee::freee.';

    /**
     * @param array<string, mixed> $replace
     */
    public static function t(string $key, array $replace = []): string
    {
        return strval(trans(self::LANG . $key, $replace));
    }
}
