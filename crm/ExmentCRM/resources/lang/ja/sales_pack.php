<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => '流入元',
            'choices' => [
                'inquiry' => '問い合わせ',
                'referral' => '紹介',
                'event' => '展示会',
                'web' => 'Web',
                'other' => 'その他',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => '受注日',
        ],
        'lost_reason' => [
            'name' => '失注の理由',
            'choices' => [
                'price' => '価格',
                'feature' => '機能',
                'timing' => '時期',
                'competitor' => '他社',
                'other' => 'その他',
            ],
        ],
        'next_action_date' => [
            'name' => '次のアクション日',
        ],
        'source' => [
            'name' => '流入元',
            'choices' => [
                'inquiry' => '問い合わせ',
                'referral' => '紹介',
                'event' => '展示会',
                'web' => 'Web',
                'other' => 'その他',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => '税率',
            'choices' => [
                '0' => '0%（対象外）',
                '8' => '8%（軽減税率）',
                '10' => '10%',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => '状態',
            'choices' => [
                'planned' => '予定',
                'done' => '済み',
            ],
        ],
        'contact' => [
            'name' => '相手の担当者',
        ],
    ],
];
