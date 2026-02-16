<?php
// メール送信設定テンプレート
// 注意: このファイルを `mail_config.php` にリネームして、ご自身のSMTP環境に合わせて修正してください。

// SMTPサーバーの設定
define('SMTP_HOST', 'smtp.gmail.com');      // SMTPホスト（Gmail: smtp.gmail.com, さくら: initial***.sakura.ne.jp 等）
define('SMTP_PORT', 587);                   // TLSの場合は587, SSLの場合は465
define('SMTP_ENCRYPTION', 'tls');           // 'tls' または 'ssl'

// 認証情報 (※環境に合わせて書き換えてください)
define('SMTP_USERNAME', 'your_email@gmail.com');   // SMTPユーザー名（Gmailの場合はメールアドレス）
define('SMTP_PASSWORD', 'your_app_password');       // SMTPパスワード（Gmailの場合はアプリパスワード）

// 送信元情報
define('MAIL_FROM_ADDRESS', 'noreply@your-domain.com');  // 送信元メールアドレス
define('MAIL_FROM_NAME', 'ゲストハウスマル正');               // 送信元名
