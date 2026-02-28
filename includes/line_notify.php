<?php
/**
 * LINE Notify 通知送信ライブラリ
 * 
 * LINE Notifyを使用して管理者へ通知を送信します。
 * トークンはsite_settingsテーブルに保存されています。
 * 
 * 設定方法:
 * 1. https://notify-bot.line.me/ にアクセス
 * 2. LINEアカウントでログイン
 * 3. 「トークンを発行する」をクリック
 * 4. トークン名を入力し、通知を受け取るルームを選択
 * 5. 発行されたトークンを管理画面の設定ページで入力
 */

/**
 * LINE Notifyでメッセージを送信
 * 
 * @param PDO $dbh データベースハンドル
 * @param string $message 送信するメッセージ（最大1000文字）
 * @param string|null $imageUrl 画像URL（任意）
 * @return array 送信結果
 */
function sendLineNotify($dbh, $message, $imageUrl = null)
{
    try {
        // まず環境変数から取得し、なければsite_settingsから取得
        $token = $_ENV['LINE_NOTIFY_TOKEN'] ?? '';

        if (empty($token)) {
            $stmt = $dbh->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'line_notify_token'");
            $stmt->execute();
            $token = $stmt->fetchColumn();
        }

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'LINE Notifyトークンが設定されていません'
            ];
        }

        // メッセージが長すぎる場合は切り詰め
        if (mb_strlen($message) > 1000) {
            $message = mb_substr($message, 0, 997) . '...';
        }

        // LINE Notify APIにPOST
        $postData = ['message' => $message];

        if ($imageUrl) {
            $postData['imageThumbnail'] = $imageUrl;
            $postData['imageFullsize'] = $imageUrl;
        }

        $ch = curl_init('https://notify-api.line.me/api/notify');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/x-www-form-urlencoded'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            error_log("LINE Notify cURL error: " . $error);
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
            error_log("LINE Notify API error: HTTP $httpCode - $errorMsg");

            // エラーメッセージを日本語に変換
            $errorMessages = [
                401 => 'トークンが無効です。設定を確認してください。',
                400 => 'リクエストが不正です。',
                500 => 'LINEサーバーエラーが発生しました。しばらく待ってから再試行してください。'
            ];

            return [
                'success' => false,
                'error' => $errorMessages[$httpCode] ?? "エラー (HTTP $httpCode): $errorMsg"
            ];
        }

    } catch (Exception $e) {
        error_log("LINE Notify exception: " . $e->getMessage());
        return [
            'success' => false,
            'error' => '予期しないエラーが発生しました: ' . $e->getMessage()
        ];
    }
}

/**
 * 新規予約の通知を送信（フォーマット済み）
 * 
 * @param PDO $dbh データベースハンドル
 * @param array $bookingData 予約データ
 * @return array 送信結果
 */
function sendLineNotifyNewBooking($dbh, $bookingData)
{
    $message = "\n【新規予約】\n";
    $message .= "━━━━━━━━━━━━━━\n";

    if (!empty($bookingData['booking_number'])) {
        $message .= "予約番号: " . $bookingData['booking_number'] . "\n";
    }
    if (!empty($bookingData['guest_name'])) {
        $message .= "お客様名: " . $bookingData['guest_name'] . "\n";
    }
    if (!empty($bookingData['check_in'])) {
        $message .= "チェックイン: " . $bookingData['check_in'] . "\n";
    }
    if (!empty($bookingData['check_out'])) {
        $message .= "チェックアウト: " . $bookingData['check_out'] . "\n";
    }
    if (!empty($bookingData['num_guests'])) {
        $guests = $bookingData['num_guests'] . '名';
        if (!empty($bookingData['num_children']) && $bookingData['num_children'] > 0) {
            $guests .= '（うち子供' . $bookingData['num_children'] . '名）';
        }
        $message .= "人数: " . $guests . "\n";
    }
    if (!empty($bookingData['total_price'])) {
        $message .= "合計金額: ¥" . number_format($bookingData['total_price']) . "\n";
    }

    $message .= "━━━━━━━━━━━━━━\n";
    $message .= "管理画面で詳細を確認してください。";

    return sendLineNotify($dbh, $message);
}

/**
 * LINE Notifyトークンの有効性をテスト
 * 
 * @param string $token テストするトークン
 * @return array テスト結果
 */
function testLineNotifyToken($token)
{
    if (empty($token)) {
        return [
            'success' => false,
            'error' => 'トークンが空です'
        ];
    }

    // LINE Notify Status APIでトークンの有効性を確認
    $ch = curl_init('https://notify-api.line.me/api/status');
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

    if ($httpCode == 200 && isset($responseData['status']) && $responseData['status'] == 200) {
        return [
            'success' => true,
            'message' => 'トークンは有効です',
            'target' => $responseData['target'] ?? 'Unknown'
        ];
    } else {
        return [
            'success' => false,
            'error' => 'トークンが無効です'
        ];
    }
}
