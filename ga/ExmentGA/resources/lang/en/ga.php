<?php

return [
    'title' => 'General affairs',
    'menu_title' => 'General affairs',
    'feature' => [
        'app' => 'General affairs app',
        'app_help' => 'The deadlines of contracts and documents, inspection schedules and the maintenance of assets in one place. Each table shows only the rows the person may see.',
    ],
    'denied' => [
        'off' => 'The general affairs app is turned off in Feature management.',
    ],
    'home' => [
        'no_pack' => 'The general affairs pack and the contract pack (Exment 7.4, installed in Feature management and from the templates) are not there, so only the tables there (such as asset maintenance) are shown.',
        'tile_contracts' => 'Contracts ending (within :days days)',
        'tile_inspections' => 'Inspections (within :days days)',
        'tile_filings' => 'Filings and renewals due (within :days days)',
        'tile_maintenance' => 'Asset maintenance (within :days days)',
        'late_count' => ':count past due',
        'all' => 'All',
        'none' => 'Nothing due within :days days.',
        'late' => ':days days late',
        'soon' => 'in :days days',
        'tables' => 'Tables',
    ],
    'apps' => [
        'assets' => 'Assets',
        'support_desk' => 'Support desk',
        'groupware' => 'Groupware',
    ],
    'access' => [
        'title' => 'Permission to use this app',
        'help' => 'Those who are not administrators need the permission "use the plugin" of a role group to open this app. Role groups of the pack without it yet: :groups',
        'button' => 'Give these role groups the permission',
        'confirm' => 'Give the role groups of the pack (:groups) the permission to use this app? It can be changed later on the page of the role group.',
        'done' => 'Gave :count role groups the permission to use this app.',
    ],
    'error' => [
        'permission' => 'You may not do this.',
    ],
];
