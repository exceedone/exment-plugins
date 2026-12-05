<?php

namespace App\Plugins\ExmentColumnColor;

use Exceedone\Exment\Services\Plugin\PluginColumnBase;

/**
 * Exment Plugin Column Color: a column type for a color (#RRGGBB). A sample of a plugin of the
 * type "column" (Exment 7.4 or later, ISS02874).
 */
class Plugin extends PluginColumnBase
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function columnTypes(): array
    {
        return [
            'exment_color' => [
                'class' => ColorItem::class,
                'label' => ['ja' => '色', 'en' => 'Color', 'de' => 'Farbe', 'es' => 'Color', 'ko' => '색', 'vi' => 'Màu', 'zh_CN' => '颜色'],
                'icon' => 'fa-paint-brush',
            ],
        ];
    }
}
