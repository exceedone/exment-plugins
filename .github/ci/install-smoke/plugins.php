<?php

/**
 * What the install smoke test (smoke.php) needs to know about a plugin, beyond its config.json.
 *
 * plugins.<plugin_name>:
 *   setup: the setup of the plugin, as the button of its setup page sends it: a list of
 *          [route, form values], each sent as a POST to the route of the plugin. After them the first
 *          page of the plugin must open without sending to its setup page.
 *   skip:  GET routes of config.json that are not asked: route => why. (Only routes that cannot answer
 *          here: they call a service outside, or they are the return address of a sign-in elsewhere.)
 *   query: route => the query a GET route needs (an API that takes its input from the query)
 *   expect: route => [status, why]: a GET route that cannot answer 200 on a site without data of the
 *          plugin; it must answer this status (its own refusal, not an error)
 *
 * known_failures.<plugin_name>: why the plugin fails here, with a TODO. Its row says "known failure" and
 * the job stays green for it. Keep this list empty: a failure is fixed in the plugin, or in Exment.
 */
return [
    'plugins' => [
        'ExmentPM' => [
            // PmPortalController::postSetup: PortalSetup::install with no prefix for the table names
            'setup' => [['setup', ['prefix' => '']]],
            'expect' => [
                'issues/export' => [422, 'no issue to export yet: the message "export_empty"'],
                'strengths/queue' => [403, 'no project yet, so none the administrator manages'],
            ],
        ],
        'ExmentCRM' => [
            // PluginPage::postSetup: Schema::install
            'setup' => [['setup', []]],
        ],
        'ExmentSns' => [
            // Pages::postSetup: Schema::install
            'setup' => [['setup', []]],
        ],
        'ExmentSupportDesk' => [
            // Desk::postSetup: Schema::install with the sample settings
            'setup' => [['setup', ['seed' => '1']]],
        ],
        'ExmentGroupware' => [
            'skip' => [
                'mail/oauth/callback' => 'the return address of the sign-in at Google or Microsoft',
                'cal/oauth/callback' => 'the return address of the sign-in at Google or Microsoft',
            ],
            // the calendar asks for a window of days
            'query' => [
                'cal/api/events' => ['from' => '2026-01-01', 'to' => '2026-02-01'],
                'cal/api/holidays' => ['from' => '2026-01-01', 'to' => '2026-02-01'],
                'cal/api/resources/events' => ['from' => '2026-01-01', 'to' => '2026-02-01'],
            ],
            'expect' => [
                'chat/call/new' => [404, 'a call is started from an event of the calendar (?event=): none here'],
            ],
        ],
        'ExmentHR' => [
            // the home with a search of the directory (a text and a department): every column it filters on
            'query' => [
                '' => ['q' => 'a', 'department' => '1'],
            ],
        ],
        'ExmentExpense' => [
            // PluginPage::runSetup: Setup::run (it turns the request pack on)
            'setup' => [['setup', []]],
        ],
        'ExmentAttendance' => [
            // Plugin::postSetup: Schema::install
            'setup' => [['setup', []]],
        ],
        'ExmentMisoca' => [
            'skip' => [
                'oauth/callback' => 'the return address of the sign-in at Misoca',
            ],
        ],
    ],

    'known_failures' => [
    ],
];
