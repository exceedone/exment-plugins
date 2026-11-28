<?php

return [
    'menu_title' => '営業のアプリ',

    'feature' => [
        'app' => '営業のアプリ',
        'app_help' => '営業のアプリ（ExmentCRM）の画面：ホーム・パイプライン・案件の詳細・今日の訪問とフォロー・予実。「営業（CRM/SFA）」の表を使うので、先にそちらを「使う」にします。使える人は、営業の表の権限で決まります。',
    ],

    'home' => [
        'title' => '営業のアプリ',
        'no_pack' => '営業の表がありません。機能の管理で「営業（CRM/SFA）」を「使う」にしてください。',
        'setup' => 'セットアップ',
        'scope' => 'だれの数字',
        'scope_mine' => '自分',
        'scope_team' => 'チーム',
        'scope_all' => '全体',
        'period' => '期間',
        'period_month' => '今月',
        'period_quarter' => '今四半期',
        'period_year' => '今年',
        'chart' => '月ごとの受注と見込み',
        'chart_won' => '受注',
        'chart_forecast' => '見込み',
        'todo' => '今日やること',
        'todo_none' => '今日の予定と、期限をすぎたフォローはありません。',
        'tables' => '営業の表',
    ],

    'tiles' => [
        'won' => '受注',
        'count' => ':count 件',
        'forecast' => '見込み',
        'weighted' => '確度をかけると :amount',
        'rate' => '予実',
        'target' => '目標 :amount',
        'no_target' => '目標がありません',
        'open' => '進行中の案件',
        'activities_today' => '今日の活動',
        'planned' => 'まだのもの :count 件',
        'overdue' => '期限をすぎたフォロー',
        'quotes_ending' => ':days 日以内に有効期限の見積',
        'contracts_ending' => ':days 日以内に終わる契約',
    ],

    'dashboard' => [
        'lead' => '自分の数字（:from – :to）',
        'open' => '営業のアプリを開く',
        'failed' => '営業の数字を出せませんでした。',
    ],

    'setup' => [
        'title' => '営業のアプリのセットアップ',
        'lead' => 'ボタンを押すと、目標の表（営業の目標）を作り、営業の表に足りない列だけを足します。いまある列・データ・Exment の画面で変えた項目はそのままです。',
        'columns_lead' => '営業の表に足す列（同じ名前の列があるときは足しません）:',
        'columns_none' => '営業の表に足す列はありません。',
        'no_pack' => '営業の表がまだありません。機能の管理で「営業（CRM/SFA）」を「使う」にすると、表ができます。そのあとでもう一度ここを開くと、足りない列を足せます。',
        'feature_link' => '機能の管理を開く',
        'run' => 'セットアップする',
        'update' => 'テーブルを更新',
        'installed' => 'セットアップは終わっています',
        'version' => '構成 :version',
        'needs_upgrade' => '足りない列があります。「テーブルを更新」を押してください。',
        'home' => 'ホームへ',
        'done' => 'セットアップが終わりました。',
        'failed' => 'セットアップできませんでした（ログの番号: :ref）。',
        'step_tables' => 'テーブルを作りました（すでにあるテーブル・列はそのまま）。',
        'step_columns' => ':table に列を足しました: :columns',
        'step_no_pack' => '営業の表がまだないので、列は足していません。',
        'step_forms' => '足した列を、フォームの最後に :count 個入れました。',
        'step_roles' => '役割グループ「営業」が、営業のアプリと目標の表を使えるようにしました。',
    ],

    'denied' => [
        'title' => '開けません',
        'off' => '営業のアプリは使わない設定です。管理者が、機能の管理で「営業のアプリ」を「使う」にすると開けます。',
        'admin' => 'セットアップは、システムの管理者だけができます。',
    ],
];
