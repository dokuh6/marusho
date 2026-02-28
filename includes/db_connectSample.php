<?php

// 注意: このファイルを `db_connect.php` にリネームして、ご自身のデータベース環境に合わせて修正してください。

// データベース接続情報 (.envからの読み込みを優先)
define('DB_HOST', $_ENV['DB_HOST'] ?? '127.0.0.1');
define('DB_USER', $_ENV['DB_USER'] ?? 'your_db_user');
define('DB_PASS', $_ENV['DB_PASS'] ?? 'your_db_pass');
define('DB_NAME', $_ENV['DB_NAME'] ?? 'guesthouse_marusho');

// ポート番号（MAMP: 8889, XAMPP/本番: 3306）
$db_port = $_ENV['DB_PORT'] ?? 3306;

try {
    // データベースに接続
    $dbh = new PDO('mysql:host=' . DB_HOST . ';port=' . $db_port . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS);
    // エラー発生時に例外をスローするように設定
    $dbh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // 接続エラー時のメッセージ
    // 安全のため、詳細なエラーメッセージはユーザーに表示せず、ログに記録する
    error_log('Database connection failed: ' . $e->getMessage());
    echo 'ただいまシステムメンテナンス中です。しばらくしてから再度アクセスしてください。';
    exit();
}
