<?php

return [
    'title' => '总务',
    'menu_title' => '总务',
    'feature' => [
        'app' => '总务应用',
        'app_help' => '在一处查看合同·文件的期限、点检计划和资产维护期限。每张表只显示该人可查看的行。',
    ],
    'denied' => [
        'off' => '总务应用已在功能管理中关闭。',
    ],
    'home' => [
        'no_pack' => '没有总务包和合同管理包（Exment 7.4 起，通过功能管理和模板安装），因此只显示已有的表（如资产保养）。',
        'tile_contracts' => '合同到期（:days 天内）',
        'tile_inspections' => '点检计划（:days 天内）',
        'tile_filings' => '申报・更新期限（:days 天内）',
        'tile_maintenance' => '资产维护（:days 天内）',
        'late_count' => '已过期 :count 件',
        'all' => '全部',
        'none' => ':days 天内没有到期的项目。',
        'late' => '已过 :days 天',
        'soon' => '还有 :days 天',
        'tables' => '表',
    ],
    'apps' => [
        'assets' => '资产管理',
        'support_desk' => '服务台',
        'groupware' => '群件',
    ],
    'access' => [
        'title' => '使用此应用的权限',
        'help' => '非管理员要打开此应用，需要角色组的“使用插件”权限。尚未拥有此权限的包的角色组：:groups',
        'button' => '为这些角色组授予权限',
        'confirm' => '要为包的角色组（:groups）授予使用此应用的权限吗？之后可在角色组页面更改。',
        'done' => '已为 :count 个角色组授予使用此应用的权限。',
    ],
    'error' => [
        'permission' => '您没有执行此操作的权限。',
    ],
];
