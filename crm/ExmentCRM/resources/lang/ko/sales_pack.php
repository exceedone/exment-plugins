<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => '유입 경로',
            'choices' => [
                'inquiry' => '문의',
                'referral' => '소개',
                'event' => '전시회',
                'web' => '웹',
                'other' => '기타',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => '수주일',
        ],
        'lost_reason' => [
            'name' => '실주 사유',
            'choices' => [
                'price' => '가격',
                'feature' => '기능',
                'timing' => '시기',
                'competitor' => '경쟁사',
                'other' => '기타',
            ],
        ],
        'next_action_date' => [
            'name' => '다음 액션일',
        ],
        'source' => [
            'name' => '유입 경로',
            'choices' => [
                'inquiry' => '문의',
                'referral' => '소개',
                'event' => '전시회',
                'web' => '웹',
                'other' => '기타',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => '세율',
            'choices' => [
                '0' => '0%(비과세)',
                '8' => '8%(경감)',
                '10' => '10%',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => '상태',
            'choices' => [
                'planned' => '예정',
                'done' => '완료',
            ],
        ],
        'contact' => [
            'name' => '상대 담당자',
        ],
    ],
];
