<?php

return [
    'title' => 'Verwaltung',
    'menu_title' => 'Verwaltung',
    'feature' => [
        'app' => 'Verwaltungs-App',
        'app_help' => 'Fristen von Verträgen und Dokumenten, Prüftermine und die Wartung von Anlagen an einem Ort. Jede Tabelle zeigt nur die Zeilen, die die Person sehen darf.',
    ],
    'denied' => [
        'off' => 'Die Verwaltungs-App ist in der Funktionsverwaltung ausgeschaltet.',
    ],
    'home' => [
        'no_pack' => 'Das Paket Verwaltung und das Vertragspaket (Exment 7.4, über die Funktionsverwaltung und die Vorlagen) fehlen; es werden nur vorhandene Tabellen (z. B. Wartung der Anlagen) gezeigt.',
        'tile_contracts' => 'Verträge enden (in :days Tagen)',
        'tile_inspections' => 'Prüfungen (innerhalb von :days Tagen)',
        'tile_filings' => 'Meldungen und Verlängerungen fällig (in :days Tagen)',
        'tile_maintenance' => 'Anlagenwartung (innerhalb von :days Tagen)',
        'late_count' => ':count überfällig',
        'all' => 'Alle',
        'none' => 'Nichts fällig innerhalb von :days Tagen.',
        'late' => ':days Tage überfällig',
        'soon' => 'in :days Tagen',
        'tables' => 'Tabellen',
    ],
    'apps' => [
        'assets' => 'Anlagen',
        'support_desk' => 'Support-Desk',
        'groupware' => 'Groupware',
    ],
    'access' => [
        'title' => 'Berechtigung für diese App',
        'help' => 'Wer kein Administrator ist, braucht die Berechtigung „Plugin verwenden“ einer Rollengruppe, um diese App zu öffnen. Rollengruppen des Pakets ohne sie: :groups',
        'button' => 'Diesen Rollengruppen die Berechtigung geben',
        'confirm' => 'Den Rollengruppen des Pakets (:groups) die Berechtigung für diese App geben? Sie lässt sich später auf der Seite der Rollengruppe ändern.',
        'done' => ':count Rollengruppen haben die Berechtigung für diese App erhalten.',
    ],
    'error' => [
        'permission' => 'Dazu fehlt Ihnen die Berechtigung.',
    ],
];
