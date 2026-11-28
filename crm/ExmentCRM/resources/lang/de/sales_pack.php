<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => 'Quelle',
            'choices' => [
                'inquiry' => 'Anfrage',
                'referral' => 'Empfehlung',
                'event' => 'Messe',
                'web' => 'Web',
                'other' => 'Sonstiges',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => 'Gewonnen am',
        ],
        'lost_reason' => [
            'name' => 'Verlustgrund',
            'choices' => [
                'price' => 'Preis',
                'feature' => 'Funktionen',
                'timing' => 'Zeitpunkt',
                'competitor' => 'Wettbewerber',
                'other' => 'Sonstiges',
            ],
        ],
        'next_action_date' => [
            'name' => 'Nächste Aktion am',
        ],
        'source' => [
            'name' => 'Quelle',
            'choices' => [
                'inquiry' => 'Anfrage',
                'referral' => 'Empfehlung',
                'event' => 'Messe',
                'web' => 'Web',
                'other' => 'Sonstiges',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => 'Steuersatz',
            'choices' => [
                '0' => '0 % (steuerfrei)',
                '8' => '8 % (ermäßigt)',
                '10' => '10 %',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => 'Status',
            'choices' => [
                'planned' => 'Geplant',
                'done' => 'Erledigt',
            ],
        ],
        'contact' => [
            'name' => 'Ansprechpartner',
        ],
    ],
];
