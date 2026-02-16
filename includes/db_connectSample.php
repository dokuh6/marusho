<?php

// 注意: このファイルを `db_connect.php` にリネームして、ご自身のデータベース環境に合わせて修正してください。

// データベース接続情報
define('DB_HOST', '127.0.0.1');     // データベースのホスト名
define('DB_USER', 'your_db_user');  // データベースのユーザー名
define('DB_PASS', 'your_db_pass');  // データベースのパスワード
define('DB_NAME', 'guesthouse_marusho'); // データベース名

// ポート番号（MAMP: 8889, XAMPP/本番: 3306）
$db_port = 3306;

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
