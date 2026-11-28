<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => '来源',
            'choices' => [
                'inquiry' => '咨询',
                'referral' => '介绍',
                'event' => '展会',
                'web' => '网站',
                'other' => '其他',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => '成交日期',
        ],
        'lost_reason' => [
            'name' => '丢单原因',
            'choices' => [
                'price' => '价格',
                'feature' => '功能',
                'timing' => '时机',
                'competitor' => '竞争对手',
                'other' => '其他',
            ],
        ],
        'next_action_date' => [
            'name' => '下次行动日期',
        ],
        'source' => [
            'name' => '来源',
            'choices' => [
                'inquiry' => '咨询',
                'referral' => '介绍',
                'event' => '展会',
                'web' => '网站',
                'other' => '其他',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => '税率',
            'choices' => [
                '0' => '0%（免税）',
                '8' => '8%（减免）',
                '10' => '10%',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => '状态',
            'choices' => [
                'planned' => '计划',
                'done' => '已完成',
            ],
        ],
        'contact' => [
            'name' => '对方联系人',
        ],
    ],
];
