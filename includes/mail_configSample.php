<?php
// メール送信設定テンプレート
// 注意: このファイルを `mail_config.php` にリネームして、ご自身のSMTP環境に合わせて修正してください。

// SMTPサーバーの設定 (.envからの読み込みを優先)
define('SMTP_HOST', $_ENV['SMTP_HOST'] ?? 'smtp.gmail.com');
define('SMTP_PORT', $_ENV['SMTP_PORT'] ?? 587);
define('SMTP_ENCRYPTION', $_ENV['SMTP_ENCRYPTION'] ?? 'tls');

// 認証情報
define('SMTP_USERNAME', $_ENV['SMTP_USERNAME'] ?? 'your_email@gmail.com');
define('SMTP_PASSWORD', $_ENV['SMTP_PASSWORD'] ?? 'your_app_password');

// 送信元情報
define('MAIL_FROM_ADDRESS', $_ENV['MAIL_FROM_ADDRESS'] ?? 'noreply@your-domain.com');
define('MAIL_FROM_NAME', $_ENV['MAIL_FROM_NAME'] ?? 'ゲストハウスマル正');
