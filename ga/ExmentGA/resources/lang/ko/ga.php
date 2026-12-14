<?php

return [
    'title' => '총무',
    'menu_title' => '총무',
    'feature' => [
        'app' => '총무 앱',
        'app_help' => '계약서·문서의 기한, 점검 일정, 자산 보수 기한을 한곳에서 볼 수 있게 합니다. 각 테이블은 그 사람이 볼 수 있는 행만 표시합니다.',
    ],
    'denied' => [
        'off' => '총무 앱이 기능 관리에서 꺼져 있습니다.',
    ],
    'home' => [
        'no_pack' => '총무 팩・계약 관리 팩(Exment 7.4부터, 기능 관리와 템플릿으로 설치)이 없어서, 있는 테이블(자산 보수 등)만 표시합니다.',
        'tile_contracts' => '계약 기한(:days 일 이내)',
        'tile_inspections' => '점검 일정 (:days일 이내)',
        'tile_filings' => '신고・갱신 기한(:days 일 이내)',
        'tile_maintenance' => '자산 보수 (:days일 이내)',
        'late_count' => '지난 것 :count건',
        'all' => '전체',
        'none' => ':days일 이내에 기한인 것이 없습니다.',
        'late' => ':days일 지남',
        'soon' => '앞으로 :days일',
        'tables' => '테이블',
    ],
    'apps' => [
        'assets' => '자산 관리',
        'support_desk' => '서포트 데스크',
        'groupware' => '그룹웨어',
    ],
    'access' => [
        'title' => '이 앱을 사용할 권한',
        'help' => '관리자가 아닌 사람이 이 앱을 열려면 역할 그룹에 "플러그인 사용" 권한이 필요합니다. 아직 권한이 없는 팩의 역할 그룹: :groups',
        'button' => '이 역할 그룹에 권한 부여',
        'confirm' => '팩의 역할 그룹(:groups)에 이 앱을 사용할 권한을 부여할까요? 나중에 역할 그룹 화면에서 바꿀 수 있습니다.',
        'done' => ':count개의 역할 그룹에 이 앱을 사용할 권한을 부여했습니다.',
    ],
    'error' => [
        'permission' => '이 작업을 할 권한이 없습니다.',
    ],
];
