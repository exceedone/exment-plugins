<?php

namespace App\Plugins\ExmentColumnColor;

use Exceedone\Exment\Services\Plugin\PluginColumnBase;

/**
 * Exment Plugin Column Color: a column type for a color (#RRGGBB). A sample of a plugin of the
 * type "column" (Exment 8.0 or later).
 *
 * The class of a plugin of the type "column" is the column item itself: it extends
 * PluginColumnBase (a one-line text of Exment) and overrides what it needs. Exment names the
 * column type after the plugin ("plugin_exment_column_color") and shows the name of the plugin
 * as its label.
 *
 * - Saved as text, so it is searched, sorted, imported and exported as a text column is.
 * - Only #RRGGBB can be saved; shown in upper case, with a swatch in the list and on the page of
 *   a record. What it shows is escaped, as Exment's text columns are.
 */
class Plugin extends PluginColumnBase
{
    public const ICON = 'fa-paint-brush';

    public const PATTERN = '/\A#[0-9A-Fa-f]{6}\z/';

    /**
     * The field of the form: a hint of the form and the same rule in the browser.
     *
     * @param mixed $field
     * @return void
     */
    protected function setAdminOptions(&$field)
    {
        parent::setAdminOptions($field);
        $field->attribute(['pattern' => '#[0-9A-Fa-f]{6}', 'placeholder' => '#RRGGBB', 'maxlength' => 7]);
    }

    /**
     * Only a color of the form #RRGGBB can be saved.
     *
     * @param array<int|string, mixed> $validates
     * @return void
     */
    protected function setValidates(&$validates)
    {
        parent::setValidates($validates);
        $validates[] = 'nullable';
        $validates[] = 'regex:' . static::PATTERN;
    }

    /**
     * The text: the color in upper case (a column kept encrypted stays masked).
     *
     * @param mixed $v
     * @return mixed
     */
    protected function _text($v)
    {
        if ($this->isEncryptedColumn()) {
            return parent::_text($v);
        }
        return is_null($v) || $v === '' ? null : strtoupper(strval($v));
    }

    /**
     * The html: the escaped text, after a swatch when the value is a color.
     *
     * @param mixed $v
     * @return mixed
     */
    protected function _html($v)
    {
        $html = parent::_html($v);
        $color = $this->_text($v);
        if ($this->isEncryptedColumn() || !is_string($color) || preg_match(static::PATTERN, $color) !== 1) {
            return $html;
        }
        return '<span class="exment-column-color" style="display:inline-block;width:1em;height:1em;vertical-align:middle;border:1px solid #ccc;background-color:' . $color . '"></span> ' . $html;
    }
}
