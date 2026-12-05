<?php

return [
    'title' => 'Hành chính tổng hợp',
    'menu_title' => 'Hành chính tổng hợp',
    'feature' => [
        'app' => 'Ứng dụng hành chính tổng hợp',
        'app_help' => 'Xem tại một chỗ các hạn của hợp đồng và văn bản, lịch kiểm tra và hạn bảo trì tài sản. Mỗi bảng chỉ hiện những dòng người đó được xem.',
    ],
    'denied' => [
        'off' => 'Ứng dụng hành chính tổng hợp đang tắt trong Quản lý chức năng.',
    ],
    'home' => [
        'no_pack' => 'Không có gói hành chính tổng hợp (hợp đồng, văn bản và kiểm tra; từ Exment 7.4), nên chỉ hiện các bảng đang có (như bảo trì tài sản).',
        'tile_contracts' => 'Hợp đồng & văn bản (trong :days ngày)',
        'tile_inspections' => 'Kiểm tra (trong :days ngày)',
        'tile_maintenance' => 'Bảo trì tài sản (trong :days ngày)',
        'late_count' => ':count đã quá hạn',
        'all' => 'Tất cả',
        'none' => 'Không có gì đến hạn trong :days ngày.',
        'late' => 'Trễ :days ngày',
        'soon' => 'còn :days ngày',
        'tables' => 'Bảng',
    ],
    'apps' => [
        'assets' => 'Tài sản',
        'support_desk' => 'Bàn hỗ trợ',
        'groupware' => 'Groupware',
    ],
    'access' => [
        'title' => 'Quyền dùng ứng dụng này',
        'help' => 'Người không phải quản trị viên cần quyền "dùng plugin" của một nhóm vai trò để mở ứng dụng này. Các nhóm vai trò của gói chưa có quyền: :groups',
        'button' => 'Cấp quyền cho các nhóm vai trò này',
        'confirm' => 'Cấp cho các nhóm vai trò của gói (:groups) quyền dùng ứng dụng này? Có thể đổi sau ở trang của nhóm vai trò.',
        'done' => 'Đã cấp quyền dùng ứng dụng này cho :count nhóm vai trò.',
    ],
    'error' => [
        'permission' => 'Bạn không có quyền làm việc này.',
    ],
];
