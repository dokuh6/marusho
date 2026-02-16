-- Push通知購読情報を保存するテーブル
-- 各デバイス/ブラウザの購読情報を管理

CREATE TABLE IF NOT EXISTS push_subscriptions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL COMMENT '購読したユーザーのID',
    endpoint TEXT NOT NULL COMMENT 'Push Service のエンドポイントURL',
    p256dh VARCHAR(255) NOT NULL COMMENT 'クライアントの公開鍵',
    auth VARCHAR(255) NOT NULL COMMENT '認証シークレット',
    user_agent VARCHAR(255) NULL COMMENT 'ブラウザ情報（デバッグ用）',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_endpoint (endpoint(255))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Web Push通知の購読情報';

-- VAPIDキー保存用（site_settingsテーブルに追加）
-- 初回実行時にPHPで生成してINSERTする
