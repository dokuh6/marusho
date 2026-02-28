<?php
// 集中初期化ファイル - セッション、DB、設定の読み込み

// .envファイルの読み込み
$env_file = dirname(__DIR__) . '/.env';
if (file_exists($env_file)) {
    $env_vars = parse_ini_file($env_file);
    if ($env_vars !== false) {
        foreach ($env_vars as $key => $value) {
            $_ENV[$key] = $value;
            putenv("$key=$value");
        }
    }
}

// セッションセキュリティ設定
if (session_status() === PHP_SESSION_NONE) {
    // セッションCookieの安全な設定
    session_set_cookie_params([
        'lifetime' => 0,           // ブラウザ終了時に破棄
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', // HTTPS時のみSecure
        'httponly' => true,        // JavaScriptからのアクセスを禁止
        'samesite' => 'Lax'       // CSRF対策
    ]);
    session_start();
}

// セキュリティヘッダー
header("X-Frame-Options: SAMEORIGIN");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");
header("Referrer-Policy: strict-origin-when-cross-origin");

// Content Security Policy (CSP)
// 外部リソース: Tailwind CDN, Google Fonts, Material Icons, placehold.co, CDN各種
$csp = "default-src 'self'; " .
    "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.tailwindcss.com https://cdn.jsdelivr.net https://unpkg.com; " .
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net https://unpkg.com; " .
    "font-src 'self' https://fonts.gstatic.com; " .
    "img-src 'self' data: https://placehold.co https://*.tile.openstreetmap.org; " .
    "connect-src 'self' https://api.line.me; " .
    "frame-ancestors 'self';";
header("Content-Security-Policy: " . $csp);

// Load configuration
require_once __DIR__ . '/config.php';

// Load DB connection
require_once __DIR__ . '/db_connect.php';

// Load functions
require_once __DIR__ . '/functions.php';

// Load language settings (depends on session)
require_once __DIR__ . '/language.php';
?>