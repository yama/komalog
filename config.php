<?php
/**
 * コマログ - 設定ファイル
 * 
 * アプリケーション全体のデフォルト設定を管理
 * ユーザーは各自の設定でこれらを上書き可能
 */

return [
    // アプリケーション基本情報
    'app_name' => 'コマログ',
    'app_version' => '1.0.0',
    
    // デフォルトテーマ
    // 利用可能: 'milktea', 'greyge', 'natural', 'mocha'
    'default_theme' => 'milktea',
    
    // タイムゾーン設定
    'timezone' => 'Asia/Tokyo',
    
    // 週の開始曜日（0=日曜, 1=月曜）
    'week_start_day' => 1,
    
    // データベース設定
    'db_path' => __DIR__ . '/worktime.db',
    
    // セキュリティ設定
    'enable_auth' => false,  // 認証機能（将来実装予定）
    
    // 機能フラグ
    'features' => [
        'theme_switcher' => true,     // テーマ切り替え機能
        'export_csv' => false,        // CSVエクスポート（将来実装予定）
        'notifications' => false,     // 通知機能（将来実装予定）
        'projects' => false,          // プロジェクト管理（将来実装予定）
    ],
    
    // UI設定
    'ui' => [
        'items_per_page' => 20,       // ページごとの表示件数
        'date_format' => 'Y年m月d日',  // 日付フォーマット
        'time_format' => 'H:i:s',     // 時刻フォーマット
    ],
];
