<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => 'Source',
            'choices' => [
                'inquiry' => 'Inquiry',
                'referral' => 'Referral',
                'event' => 'Trade show',
                'web' => 'Web',
                'other' => 'Other',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => 'Won date',
        ],
        'lost_reason' => [
            'name' => 'Lost reason',
            'choices' => [
                'price' => 'Price',
                'feature' => 'Features',
                'timing' => 'Timing',
                'competitor' => 'Competitor',
                'other' => 'Other',
            ],
        ],
        'next_action_date' => [
            'name' => 'Next action date',
        ],
        'source' => [
            'name' => 'Source',
            'choices' => [
                'inquiry' => 'Inquiry',
                'referral' => 'Referral',
                'event' => 'Trade show',
                'web' => 'Web',
                'other' => 'Other',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => 'Tax rate',
            'choices' => [
                '0' => '0% (exempt)',
                '8' => '8% (reduced)',
                '10' => '10%',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => 'Status',
            'choices' => [
                'planned' => 'Planned',
                'done' => 'Done',
            ],
        ],
        'contact' => [
            'name' => 'Contact',
        ],
    ],
];
