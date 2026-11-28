<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => 'Origen',
            'choices' => [
                'inquiry' => 'Consulta',
                'referral' => 'Recomendación',
                'event' => 'Feria',
                'web' => 'Web',
                'other' => 'Otro',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => 'Fecha de ganada',
        ],
        'lost_reason' => [
            'name' => 'Motivo de pérdida',
            'choices' => [
                'price' => 'Precio',
                'feature' => 'Funciones',
                'timing' => 'Momento',
                'competitor' => 'Competidor',
                'other' => 'Otro',
            ],
        ],
        'next_action_date' => [
            'name' => 'Fecha de la próxima acción',
        ],
        'source' => [
            'name' => 'Origen',
            'choices' => [
                'inquiry' => 'Consulta',
                'referral' => 'Recomendación',
                'event' => 'Feria',
                'web' => 'Web',
                'other' => 'Otro',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => 'Tipo impositivo',
            'choices' => [
                '0' => '0 % (exento)',
                '8' => '8 % (reducido)',
                '10' => '10 %',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => 'Estado',
            'choices' => [
                'planned' => 'Planificada',
                'done' => 'Hecha',
            ],
        ],
        'contact' => [
            'name' => 'Contacto',
        ],
    ],
];
