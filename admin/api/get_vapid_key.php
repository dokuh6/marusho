<?php
/**
 * VAPID公開鍵を取得するAPIエンドポイント
 * フロントエンドのPush通知購読時に使用
 */

require_once __DIR__ . '/../../includes/init.php';
require_once __DIR__ . '/../../includes/push_notifications.php';

header('Content-Type: application/json');

// ログインチェック
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

try {
    $publicKey = getVapidPublicKey($dbh);
    echo json_encode([
        'success' => true,
        'publicKey' => $publicKey
    ]);
} catch (Exception $e) {
    error_log("VAPID key error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to get VAPID key']);
}
