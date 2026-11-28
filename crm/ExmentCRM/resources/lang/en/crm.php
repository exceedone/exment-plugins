<?php

return [
    'menu_title' => 'Sales app',

    'feature' => [
        'app' => 'Sales app',
        'app_help' => 'The screens of the sales app (ExmentCRM): home, pipeline, deal details, today\'s visits and follow-ups, plan and results. It works on the tables of "Sales (CRM / SFA)", so turn that on first. Who may use it is decided by the permissions of the sales tables.',
    ],

    'home' => [
        'title' => 'Sales app',
        'lead' => 'The home, the pipeline, today\'s visits and follow-ups, and plan and results come in the next versions. For now, the sales tables open from here.',
        'no_pack' => 'There are no sales tables. Turn on "Sales (CRM / SFA)" in Feature management.',
        'no_links' => 'There is no sales table you may open. Ask an administrator to add you to the role group "Sales".',
        'setup' => 'Setup',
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
