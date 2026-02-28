<?php
/**
 * Web Push通知送信ライブラリ
 * 
 * 注意: このファイルは軽量実装です。
 * 本格的な運用にはComposerでweb-push/web-pushパッケージを使用することを推奨します。
 * 
 * 現在の実装はVAPIDキーを使用したシンプルなHTTPリクエストベースです。
 */

/**
 * VAPIDキーを取得または生成する
 * 
 * @param PDO $dbh データベースハンドル
 * @return array ['publicKey' => ..., 'privateKey' => ...]
 */
function getOrCreateVapidKeys($dbh)
{
    // まず環境変数から取得を試みる
    if (!empty($_ENV['VAPID_PUBLIC_KEY']) && !empty($_ENV['VAPID_PRIVATE_KEY'])) {
        return [
            'publicKey' => $_ENV['VAPID_PUBLIC_KEY'],
            'privateKey' => $_ENV['VAPID_PRIVATE_KEY']
        ];
    }

    // 環境変数になければ、site_settingsからキーを取得
    $stmt = $dbh->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('vapid_public_key', 'vapid_private_key')");
    $settings = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }

    // キーが存在すれば返す
    if (!empty($settings['vapid_public_key']) && !empty($settings['vapid_private_key'])) {
        return [
            'publicKey' => $settings['vapid_public_key'],
            'privateKey' => $settings['vapid_private_key']
        ];
    }

    // キーを生成（P-256楕円曲線）
    $keyResource = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC
    ]);

    if (!$keyResource) {
        throw new Exception('Failed to generate VAPID keys');
    }

    $details = openssl_pkey_get_details($keyResource);
    openssl_pkey_export($keyResource, $privateKeyPem);

    // 公開鍵をBase64URL形式に変換
    $x = str_pad($details['ec']['x'], 32, "\0", STR_PAD_LEFT);
    $y = str_pad($details['ec']['y'], 32, "\0", STR_PAD_LEFT);
    $publicKey = base64UrlEncode("\x04" . $x . $y);

    // 秘密鍵をBase64URL形式に変換
    $d = str_pad($details['ec']['d'], 32, "\0", STR_PAD_LEFT);
    $privateKey = base64UrlEncode($d);

    // データベースに保存
    $sql = "INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :val) 
            ON DUPLICATE KEY UPDATE setting_value = :val";
    $stmt = $dbh->prepare($sql);
    $stmt->execute([':key' => 'vapid_public_key', ':val' => $publicKey]);
    $stmt->execute([':key' => 'vapid_private_key', ':val' => $privateKey]);

    return [
        'publicKey' => $publicKey,
        'privateKey' => $privateKey
    ];
}

/**
 * Base64URL エンコード
 */
function base64UrlEncode($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/**
 * Base64URL デコード
 */
function base64UrlDecode($data)
{
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', 3 - (3 + strlen($data)) % 4));
}

/**
 * Push通知を全管理者に送信
 * 
 * @param PDO $dbh データベースハンドル
 * @param string $title 通知タイトル
 * @param string $body 通知本文
 * @param string $url クリック時のURL（相対パス可）
 * @param string|null $tag 通知タグ（同じタグは上書きされる）
 * @return array 送信結果
 */
function sendPushNotificationToAdmins($dbh, $title, $body, $url = '/admin/bookings.php', $tag = 'new-booking')
{
    $results = [];

    try {
        // VAPIDキーを取得
        $vapidKeys = getOrCreateVapidKeys($dbh);

        // 管理者の購読情報を取得（ROLE_MANAGER と ROLE_STAFF）
        $sql = "SELECT ps.* FROM push_subscriptions ps 
                JOIN users u ON ps.user_id = u.id 
                WHERE u.role IN (" . ROLE_MANAGER . ", " . ROLE_STAFF . ")";
        $stmt = $dbh->query($sql);
        $subscriptions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($subscriptions)) {
            return ['success' => true, 'sent' => 0, 'message' => 'No subscriptions found'];
        }

        // 通知ペイロード
        $payload = json_encode([
            'title' => $title,
            'body' => $body,
            'icon' => '/admin/icon-192.png',
            'badge' => '/admin/badge-72.png',
            'url' => $url,
            'tag' => $tag,
            'timestamp' => time()
        ]);

        $sent = 0;
        $failed = 0;

        foreach ($subscriptions as $sub) {
            try {
                $result = sendPushToEndpoint(
                    $sub['endpoint'],
                    $sub['p256dh'],
                    $sub['auth'],
                    $payload,
                    $vapidKeys
                );

                if ($result['success']) {
                    $sent++;
                } else {
                    $failed++;
                    // 410 Gone の場合は購読を削除
                    if ($result['status'] == 410 || $result['status'] == 404) {
                        $delStmt = $dbh->prepare("DELETE FROM push_subscriptions WHERE id = :id");
                        $delStmt->execute([':id' => $sub['id']]);
                    }
                }
            } catch (Exception $e) {
                $failed++;
                error_log("Push notification failed for subscription " . $sub['id'] . ": " . $e->getMessage());
            }
        }

        return ['success' => true, 'sent' => $sent, 'failed' => $failed];

    } catch (Exception $e) {
        error_log("Push notification error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * 単一のエンドポイントにPush通知を送信
 * 
 * @param string $endpoint Push Serviceのエンドポイント
 * @param string $p256dh クライアントの公開鍵
 * @param string $auth 認証シークレット
 * @param string $payload ペイロード（JSON文字列）
 * @param array $vapidKeys VAPIDキー
 * @return array 結果
 */
function sendPushToEndpoint($endpoint, $p256dh, $auth, $payload, $vapidKeys)
{
    // エンドポイントのオリジンを取得
    $parsedUrl = parse_url($endpoint);
    $audience = $parsedUrl['scheme'] . '://' . $parsedUrl['host'];

    // JWTを生成（有効期限12時間）
    $header = base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = base64UrlEncode(json_encode([
        'aud' => $audience,
        'exp' => time() + 43200,
        'sub' => 'mailto:admin@example.com'
    ]));

    $signingInput = "$header.$claims";

    // 署名を生成
    $privateKeyPem = createPemFromPrivateKey($vapidKeys['privateKey']);
    $signature = '';
    openssl_sign($signingInput, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256);

    // DER形式からRAW形式に変換
    $signature = derToRaw($signature);

    $jwt = "$signingInput." . base64UrlEncode($signature);

    // 暗号化（簡易実装 - 暗号化なしでペイロードを送信）
    // 注意: 本番環境では適切な暗号化が必要です

    // HTTPリクエストを送信
    $headers = [
        'Authorization: vapid t=' . $jwt . ', k=' . $vapidKeys['publicKey'],
        'Content-Type: application/octet-stream',
        'Content-Encoding: aes128gcm',
        'TTL: 86400'
    ];

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'success' => ($httpCode >= 200 && $httpCode < 300),
        'status' => $httpCode,
        'response' => $response
    ];
}

/**
 * Base64URLエンコードされた秘密鍵からPEM形式を生成
 */
function createPemFromPrivateKey($privateKeyBase64Url)
{
    $privateKeyBinary = base64UrlDecode($privateKeyBase64Url);

    // ASN.1 DER形式のEC秘密鍵を構築
    $der = "\x30\x41\x02\x01\x00\x30\x13\x06\x07\x2a\x86\x48\xce\x3d\x02\x01\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07\x04\x27\x30\x25\x02\x01\x01\x04\x20" . $privateKeyBinary;

    $pem = "-----BEGIN EC PRIVATE KEY-----\n";
    $pem .= chunk_split(base64_encode($der), 64, "\n");
    $pem .= "-----END EC PRIVATE KEY-----\n";

    return $pem;
}

/**
 * DER形式の署名をRAW形式に変換
 */
function derToRaw($der)
{
    $pos = 0;
    if (ord($der[$pos++]) !== 0x30)
        return $der;

    $len = ord($der[$pos++]);
    if ($len & 0x80)
        $pos += ($len & 0x7f);

    // R値
    if (ord($der[$pos++]) !== 0x02)
        return $der;
    $rLen = ord($der[$pos++]);
    $r = substr($der, $pos, $rLen);
    $pos += $rLen;

    // S値
    if (ord($der[$pos++]) !== 0x02)
        return $der;
    $sLen = ord($der[$pos++]);
    $s = substr($der, $pos, $sLen);

    // 32バイトにパディング
    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

    return $r . $s;
}

/**
 * VAPID公開鍵を取得（フロントエンド用）
 */
function getVapidPublicKey($dbh)
{
    $keys = getOrCreateVapidKeys($dbh);
    return $keys['publicKey'];
}
