<?php

return [
    'title' => 'Administración general',
    'menu_title' => 'Administración general',
    'feature' => [
        'app' => 'App de administración general',
        'app_help' => 'Los vencimientos de contratos y documentos, las inspecciones y el mantenimiento de activos en un solo lugar. Cada tabla muestra solo las filas que la persona puede ver.',
    ],
    'denied' => [
        'off' => 'La app de administración general está desactivada en la gestión de funciones.',
    ],
    'home' => [
        'no_pack' => 'No están el paquete de servicios generales ni el de contratos (Exment 7.4, desde la gestión de funciones y las plantillas); solo se muestran las tablas existentes (como el mantenimiento de activos).',
        'tile_contracts' => 'Contratos que terminan (en :days días)',
        'tile_inspections' => 'Inspecciones (en :days días)',
        'tile_filings' => 'Trámites y renovaciones (en :days días)',
        'tile_maintenance' => 'Mantenimiento de activos (en :days días)',
        'late_count' => ':count vencidos',
        'all' => 'Todos',
        'none' => 'Nada vence en :days días.',
        'late' => ':days días de retraso',
        'soon' => 'en :days días',
        'tables' => 'Tablas',
    ],
    'apps' => [
        'assets' => 'Activos',
        'support_desk' => 'Mesa de soporte',
        'groupware' => 'Groupware',
    ],
    'access' => [
        'title' => 'Permiso para usar esta app',
        'help' => 'Quien no es administrador necesita el permiso «usar el plugin» de un grupo de roles para abrir esta app. Grupos de roles del paquete que aún no lo tienen: :groups',
        'button' => 'Dar el permiso a estos grupos de roles',
        'confirm' => '¿Dar a los grupos de roles del paquete (:groups) el permiso para usar esta app? Se puede cambiar después en la página del grupo de roles.',
        'done' => 'Se dio a :count grupos de roles el permiso para usar esta app.',
    ],
    'error' => [
        'permission' => 'No tiene permiso para hacer esto.',
    ],
];
