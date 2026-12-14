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
        'no_pack' => 'Chưa có gói hành chính và gói quản lý hợp đồng (Exment 7.4, cài từ quản lý chức năng và mẫu), nên chỉ hiển thị các bảng hiện có (như bảo trì tài sản).',
        'tile_contracts' => 'Hợp đồng sắp hết hạn (trong :days ngày)',
        'tile_inspections' => 'Kiểm tra (trong :days ngày)',
        'tile_filings' => 'Hồ sơ và gia hạn đến hạn (trong :days ngày)',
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
