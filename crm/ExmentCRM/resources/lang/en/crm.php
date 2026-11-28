<?php

return [
    'menu_title' => 'Sales app',

    'feature' => [
        'app' => 'Sales app',
        'app_help' => 'The screens of the sales app (ExmentCRM): home, pipeline, deal details, today\'s visits and follow-ups, plan and results. It works on the tables of "Sales (CRM / SFA)", so turn that on first. Who may use it is decided by the permissions of the sales tables.',
    ],

    'home' => [
        'title' => 'Sales app',
        'no_pack' => 'There are no sales tables. Turn on "Sales (CRM / SFA)" in Feature management.',
        'setup' => 'Setup',
        'scope' => 'Whose numbers',
        'scope_mine' => 'Mine',
        'scope_team' => 'Team',
        'scope_all' => 'All',
        'period' => 'Period',
        'period_month' => 'This month',
        'period_quarter' => 'This quarter',
        'period_year' => 'This year',
        'chart' => 'Won and forecast by month',
        'chart_won' => 'Won',
        'chart_forecast' => 'Forecast',
        'todo' => 'To do today',
        'todo_none' => 'Nothing planned today, and no follow-up past its date.',
        'tables' => 'Sales tables',
    ],

    'tiles' => [
        'won' => 'Won',
        'count' => ':count deals',
        'forecast' => 'Forecast',
        'weighted' => 'Weighted by probability: :amount',
        'rate' => 'Against target',
        'target' => 'Target :amount',
        'no_target' => 'No target',
        'open' => 'Open deals',
        'activities_today' => 'Activities today',
        'planned' => 'Not done yet: :count',
        'overdue' => 'Follow-ups past their date',
        'quotes_ending' => 'Quotes ending within :days days',
        'contracts_ending' => 'Contracts ending within :days days',
        'linked_note' => 'Quotes and contracts count for the owner of their deal (without a deal, the owner of their customer). Those linked to neither count in "All" only.',
    ],

    'dashboard' => [
        'lead' => 'My numbers (:from – :to)',
        'open' => 'Open the sales app',
        'failed' => 'The sales numbers could not be shown.',
    ],

    'setup' => [
        'title' => 'Setup of the sales app',
        'lead' => 'The button makes the table of the targets (Sales targets) and adds only the columns the sales tables lack. The columns, the data and what was changed in the screens of Exment stay as they are.',
        'columns_lead' => 'Columns to add to the sales tables (not added when a column of the same name is there):',
        'columns_none' => 'There is no column to add to the sales tables.',
        'no_pack' => 'There are no sales tables yet. Turning on "Sales (CRM / SFA)" in Feature management makes them; open this page again after that to add the missing columns.',
        'feature_link' => 'Open Feature management',
        'run' => 'Set up',
        'update' => 'Update the tables',
        'installed' => 'The setup is done',
        'version' => 'schema :version',
        'needs_upgrade' => 'Some columns are missing. Press "Update the tables".',
        'home' => 'To the home',
        'done' => 'The setup is done.',
        'failed' => 'The setup failed (log reference: :ref).',
        'step_tables' => 'The tables are made (the tables and columns that were there stay as they are).',
        'step_columns' => 'Columns added to :table: :columns',
        'step_no_pack' => 'There are no sales tables yet, so no column was added.',
        'step_forms' => ':count of the added columns are now at the end of their forms.',
        'step_roles' => 'The role group "Sales" may now use the sales app and the table of the targets.',
    ],

    'denied' => [
        'title' => 'Not available',
        'off' => 'The sales app is turned off. An administrator can turn on "Sales app" in Feature management.',
        'admin' => 'Only system administrators can run the setup.',
    ],
];
