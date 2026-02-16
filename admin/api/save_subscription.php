<?php
/**
 * Push通知購読情報を保存するAPIエンドポイント
 * POST: 購読を保存
 * DELETE: 購読を解除
 */

require_once __DIR__ . '/../../includes/init.php';

header('Content-Type: application/json');

// ログインチェック（管理者のみ）
if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user']['id'];

// リクエストメソッドに応じた処理
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // 購読を保存
        $input = json_decode(file_get_contents('php://input'), true);

        if (!isset($input['endpoint']) || !isset($input['keys'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing required fields']);
            exit;
        }

        $endpoint = $input['endpoint'];
        $p256dh = $input['keys']['p256dh'] ?? '';
        $auth = $input['keys']['auth'] ?? '';
        $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

        // UPSERT: 既存のエンドポイントがあれば更新、なければ挿入
        $sql = "INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth, user_agent) 
                VALUES (:user_id, :endpoint, :p256dh, :auth, :user_agent)
                ON DUPLICATE KEY UPDATE 
                    user_id = :user_id,
                    p256dh = :p256dh,
                    auth = :auth,
                    user_agent = :user_agent,
                    updated_at = CURRENT_TIMESTAMP";

        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            ':user_id' => $user_id,
            ':endpoint' => $endpoint,
            ':p256dh' => $p256dh,
            ':auth' => $auth,
            ':user_agent' => $user_agent
        ]);

        echo json_encode(['success' => true, 'message' => 'Subscription saved']);

    } elseif ($_SERVER['REQUEST_METHOD'] === 'DELETE') {
        // 購読を解除
        $input = json_decode(file_get_contents('php://input'), true);

        if (!isset($input['endpoint'])) {
            http_response_code(400);
            echo json_encode(['error' => 'Missing endpoint']);
            exit;
        }

        $endpoint = $input['endpoint'];

        $sql = "DELETE FROM push_subscriptions WHERE endpoint = :endpoint AND user_id = :user_id";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            ':endpoint' => $endpoint,
            ':user_id' => $user_id
        ]);

        echo json_encode(['success' => true, 'message' => 'Subscription removed']);

    } else {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
    }

} catch (PDOException $e) {
    error_log("Push subscription error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
