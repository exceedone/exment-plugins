<?php

namespace App\Plugins\ExmentColumnColor;

use Exceedone\Exment\ColumnItems\CustomColumns\Text;

/**
 * A color: "#RRGGBB" (upper case when shown). Saved as text, so it is searched and sorted as a
 * text column is. What it shows is escaped as Exment's text columns are.
 */
class ColorItem extends Text
{
    public const PATTERN = '/\A#[0-9A-Fa-f]{6}\z/';

    /**
     * @param mixed $v
     * @return string|null
     */
    protected function _text($v)
    {
        return is_null($v) || $v === '' ? null : strtoupper(strval($v));
    }

    /**
     * Only a color of the form #RRGGBB can be saved.
     *
     * @param array<mixed> $validates
     */
    protected function setValidates(&$validates)
    {
        parent::setValidates($validates);
        $validates[] = 'nullable';
        $validates[] = 'regex:' . static::PATTERN;
    }
}
