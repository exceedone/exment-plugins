<?php

// The names of the columns ExmentCRM adds to the sales pack, and of their choices: the same as
// Exment's templates/sales_pack (crm/tools/test-schema.php compares them).
return [
    'sales_customer' => [
        'source' => [
            'name' => 'Nguồn',
            'choices' => [
                'inquiry' => 'Liên hệ',
                'referral' => 'Giới thiệu',
                'event' => 'Triển lãm',
                'web' => 'Web',
                'other' => 'Khác',
            ],
        ],
    ],
    'sales_deal' => [
        'won_date' => [
            'name' => 'Ngày thành công',
        ],
        'lost_reason' => [
            'name' => 'Lý do thất bại',
            'choices' => [
                'price' => 'Giá',
                'feature' => 'Tính năng',
                'timing' => 'Thời điểm',
                'competitor' => 'Đối thủ',
                'other' => 'Khác',
            ],
        ],
        'next_action_date' => [
            'name' => 'Ngày hành động tiếp theo',
        ],
        'source' => [
            'name' => 'Nguồn',
            'choices' => [
                'inquiry' => 'Liên hệ',
                'referral' => 'Giới thiệu',
                'event' => 'Triển lãm',
                'web' => 'Web',
                'other' => 'Khác',
            ],
        ],
    ],
    'sales_quote_detail' => [
        'tax_rate' => [
            'name' => 'Thuế suất',
            'choices' => [
                '0' => '0% (miễn thuế)',
                '8' => '8% (giảm)',
                '10' => '10%',
            ],
        ],
    ],
    'sales_activity' => [
        'status' => [
            'name' => 'Trạng thái',
            'choices' => [
                'planned' => 'Dự kiến',
                'done' => 'Đã xong',
            ],
        ],
        'contact' => [
            'name' => 'Người liên hệ',
        ],
    ],
];
