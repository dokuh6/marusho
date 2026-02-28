<?php
/**
 * LINE Messaging API 通知送信ライブラリ
 * 
 * LINE Messaging APIを使用して管理者へ通知を送信します。
 * チャネルアクセストークンとユーザーIDはsite_settingsテーブルに保存されています。
 * 
 * 設定方法:
 * 1. LINE Developers (https://developers.line.biz/) にアクセス
 * 2. プロバイダーを作成（なければ）
 * 3. 新規チャネル作成 → 「Messaging API」を選択
 * 4. チャネル設定 → 「Messaging API設定」タブ
 * 5. 「チャネルアクセストークン（長期）」を発行
 * 6. 管理画面の設定ページでトークンを入力
 * 7. 公式アカウントを友だち追加してもらい、ユーザーIDを取得
 */

define('LINE_MESSAGING_API_URL', 'https://api.line.me/v2/bot/message');

/**
 * LINE Messaging APIでプッシュメッセージを送信
 * 
 * @param PDO $dbh データベースハンドル
 * @param string $message 送信するメッセージ（最大5000文字）
 * @param string|null $userId 送信先ユーザーID（nullの場合は設定から取得）
 * @return array 送信結果
 */
function sendLineMessage($dbh, $message, $userId = null)
{
    try {
        // まず環境変数から取得し、なければsite_settingsから取得
        $token = $_ENV['LINE_CHANNEL_TOKEN'] ?? '';
        $targetUserId = $userId ?? ($_ENV['LINE_USER_ID'] ?? '');

        if (empty($token) || empty($targetUserId)) {
            $stmt = $dbh->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('line_channel_token', 'line_user_id')");
            $stmt->execute();
            $settings = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
            if (empty($token)) {
                $token = $settings['line_channel_token'] ?? '';
            }
            if (empty($targetUserId)) {
                $targetUserId = $userId ?? ($settings['line_user_id'] ?? '');
            }
        }

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'LINEチャネルアクセストークンが設定されていません'
            ];
        }

        if (empty($targetUserId)) {
            return [
                'success' => false,
                'error' => 'LINE送信先ユーザーIDが設定されていません'
            ];
        }

        // メッセージが長すぎる場合は切り詰め
        if (mb_strlen($message) > 5000) {
            $message = mb_substr($message, 0, 4997) . '...';
        }

        // LINE Messaging API Push APIにPOST
        $postData = [
            'to' => $targetUserId,
            'messages' => [
                [
                    'type' => 'text',
                    'text' => $message
                ]
            ]
        ];

        $ch = curl_init(LINE_MESSAGING_API_URL . '/push');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("LINE Messaging API cURL error: " . $error);
            return [
                'success' => false,
                'error' => 'cURLエラー: ' . $error
            ];
        }

        $responseData = json_decode($response, true);

        if ($httpCode == 200) {
            return [
                'success' => true,
                'message' => 'LINE通知を送信しました'
            ];
        } else {
            $errorMsg = $responseData['message'] ?? 'Unknown error';
            error_log("LINE Messaging API error: HTTP $httpCode - $errorMsg - Response: " . $response);

            // エラーメッセージを日本語に変換
            $errorMessages = [
                400 => 'リクエストが不正です。',
                401 => 'チャネルアクセストークンが無効です。',
                403 => '権限がありません。チャネル設定を確認してください。',
                429 => 'レート制限に達しました。しばらく待ってから再試行してください。',
                500 => 'LINEサーバーエラーが発生しました。'
            ];

            return [
                'success' => false,
                'error' => $errorMessages[$httpCode] ?? "エラー (HTTP $httpCode): $errorMsg"
            ];
        }

    } catch (Exception $e) {
        error_log("LINE Messaging API exception: " . $e->getMessage());
        return [
            'success' => false,
            'error' => '予期しないエラーが発生しました: ' . $e->getMessage()
        ];
    }
}

/**
 * 複数ユーザーにマルチキャストメッセージを送信
 * 
 * @param PDO $dbh データベースハンドル
 * @param string $message 送信するメッセージ
 * @param array $userIds 送信先ユーザーIDの配列（最大500件）
 * @return array 送信結果
 */
function sendLineMulticast($dbh, $message, $userIds)
{
    try {
        $token = $_ENV['LINE_CHANNEL_TOKEN'] ?? '';

        if (empty($token)) {
            $stmt = $dbh->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'line_channel_token'");
            $stmt->execute();
            $token = $stmt->fetchColumn();
        }

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'LINEチャネルアクセストークンが設定されていません'
            ];
        }

        if (empty($userIds) || !is_array($userIds)) {
            return [
                'success' => false,
                'error' => '送信先ユーザーIDが指定されていません'
            ];
        }

        // 最大500件に制限
        $userIds = array_slice($userIds, 0, 500);

        if (mb_strlen($message) > 5000) {
            $message = mb_substr($message, 0, 4997) . '...';
        }

        $postData = [
            'to' => $userIds,
            'messages' => [
                [
                    'type' => 'text',
                    'text' => $message
                ]
            ]
        ];

        $ch = curl_init(LINE_MESSAGING_API_URL . '/multicast');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode == 200) {
            return ['success' => true, 'message' => 'LINE通知を送信しました'];
        } else {
            $responseData = json_decode($response, true);
            return ['success' => false, 'error' => $responseData['message'] ?? "HTTP $httpCode"];
        }

    } catch (Exception $e) {
        error_log("LINE Multicast exception: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * 新規予約の通知を送信（フォーマット済み）
 * 
 * @param PDO $dbh データベースハンドル
 * @param array $bookingData 予約データ
 * @return array 送信結果
 */
function sendLineNewBooking($dbh, $bookingData)
{
    $message = "🏨 新規予約\n";
    $message .= "━━━━━━━━━━━━━━\n";

    if (!empty($bookingData['booking_number'])) {
        $message .= "📋 予約番号: " . $bookingData['booking_number'] . "\n";
    }
    if (!empty($bookingData['guest_name'])) {
        $message .= "👤 お客様名: " . $bookingData['guest_name'] . "\n";
    }
    if (!empty($bookingData['check_in'])) {
        $message .= "📅 チェックイン: " . $bookingData['check_in'] . "\n";
    }
    if (!empty($bookingData['check_out'])) {
        $message .= "📅 チェックアウト: " . $bookingData['check_out'] . "\n";
    }
    if (!empty($bookingData['num_guests'])) {
        $guests = $bookingData['num_guests'] . '名';
        if (!empty($bookingData['num_children']) && $bookingData['num_children'] > 0) {
            $guests .= '（うち子供' . $bookingData['num_children'] . '名）';
        }
        $message .= "👥 人数: " . $guests . "\n";
    }
    if (!empty($bookingData['total_price'])) {
        $message .= "💰 合計金額: ¥" . number_format($bookingData['total_price']) . "\n";
    }

    $message .= "━━━━━━━━━━━━━━\n";
    $message .= "管理画面で詳細を確認してください。";

    return sendLineMessage($dbh, $message);
}

/**
 * チャネルアクセストークンの有効性をテスト
 * 
 * @param string $token テストするトークン
 * @return array テスト結果
 */
function testLineChannelToken($token)
{
    if (empty($token)) {
        return [
            'success' => false,
            'error' => 'トークンが空です'
        ];
    }

    // Bot情報取得APIでトークンの有効性を確認
    $ch = curl_init('https://api.line.me/v2/bot/info');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $responseData = json_decode($response, true);

    if ($httpCode == 200 && isset($responseData['userId'])) {
        return [
            'success' => true,
            'message' => 'トークンは有効です',
            'botName' => $responseData['displayName'] ?? 'Unknown',
            'botUserId' => $responseData['userId'] ?? ''
        ];
    } else {
        return [
            'success' => false,
            'error' => 'トークンが無効です'
        ];
    }
}

/**
 * テストメッセージを送信
 * 
 * @param PDO $dbh データベースハンドル
 * @param string $token チャネルアクセストークン
 * @param string $userId 送信先ユーザーID
 * @return array 送信結果
 */
function sendLineTestMessage($dbh, $token, $userId)
{
    if (empty($token) || empty($userId)) {
        return [
            'success' => false,
            'error' => 'トークンまたはユーザーIDが空です'
        ];
    }

    $message = "🔔 テスト通知\n\n";
    $message .= "これはテスト通知です。\n";
    $message .= "管理画面からの通知が正常に機能しています。\n\n";
    $message .= "送信日時: " . date('Y-m-d H:i:s');

    $postData = [
        'to' => $userId,
        'messages' => [
            [
                'type' => 'text',
                'text' => $message
            ]
        ]
    ];

    $ch = curl_init(LINE_MESSAGING_API_URL . '/push');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . $token,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode == 200) {
        return [
            'success' => true,
            'message' => 'テスト通知を送信しました！LINEを確認してください。'
        ];
    } else {
        $responseData = json_decode($response, true);
        $errorMsg = $responseData['message'] ?? 'Unknown error';

        // よくあるエラーの日本語化
        if (strpos($errorMsg, 'not found') !== false) {
            $errorMsg = 'ユーザーIDが見つかりません。友だち追加されているか確認してください。';
        }

        return [
            'success' => false,
            'error' => "送信失敗: $errorMsg"
        ];
    }
}

/**
 * LINE Notifyからの移行: 互換性ラッパー関数
 * 既存のsendLineNotifyNewBooking呼び出しを維持
 */
function sendLineNotifyNewBooking($dbh, $bookingData)
{
    return sendLineNewBooking($dbh, $bookingData);
}
