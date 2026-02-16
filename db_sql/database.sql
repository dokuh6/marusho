-- ゲストハウスマル正 データベース構築SQL（統合版）
-- 全テーブル・カラムを含む完全なスキーマ定義
-- 最終更新: 2026-02-16

-- データベースが存在しない場合に作成
CREATE DATABASE IF NOT EXISTS `guesthouse_marusho` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `guesthouse_marusho`;

-- ============================================================
-- テーブル構造: `users`
-- 顧客および管理者の情報
-- ============================================================
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL COMMENT '氏名',
  `email` varchar(255) NOT NULL COMMENT 'メールアドレス',
  `phone` varchar(20) DEFAULT NULL COMMENT '電話番号',
  `password` varchar(255) NOT NULL COMMENT 'ハッシュ化されたパスワード',
  `role` int(1) NOT NULL DEFAULT 0 COMMENT '権限 (0:一般, 1:管理者, 2:フロント, 3:清掃)',
  `notes` text DEFAULT NULL COMMENT '特記事項',
  `reset_token` varchar(64) DEFAULT NULL COMMENT 'パスワードリセット用トークン',
  `reset_expires_at` datetime DEFAULT NULL COMMENT 'パスワードリセットトークン有効期限',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `room_types`
-- 部屋のカテゴリ情報（シングル、ツインなど）
-- ============================================================
CREATE TABLE `room_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL COMMENT '部屋タイプ名',
  `name_en` varchar(255) DEFAULT NULL COMMENT '部屋タイプ名 (English)',
  `description` text DEFAULT NULL COMMENT '説明',
  `description_en` text DEFAULT NULL COMMENT '説明 (English)',
  `capacity` int(11) NOT NULL COMMENT '収容人数',
  `main_image` varchar(255) DEFAULT NULL COMMENT '部屋タイプ代表画像パス',
  `is_visible` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'トップページ表示フラグ (1:表示, 0:非表示)',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `rooms`
-- 個別の部屋情報
-- ============================================================
CREATE TABLE `rooms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_type_id` int(11) NOT NULL COMMENT '部屋タイプID',
  `name` varchar(255) NOT NULL COMMENT '部屋名・番号 (例: 101号室)',
  `name_en` varchar(255) DEFAULT NULL COMMENT '部屋名・番号 (English)',
  `description` text DEFAULT NULL COMMENT '部屋の説明 (日本語)',
  `description_en` text DEFAULT NULL COMMENT '部屋の説明 (English)',
  `price` decimal(10,2) NOT NULL COMMENT '一泊あたりの料金 (Legacy)',
  `price_adult` decimal(10,2) NOT NULL DEFAULT 4500.00 COMMENT '大人料金',
  `price_child` decimal(10,2) NOT NULL DEFAULT 2500.00 COMMENT '子供料金',
  `amenities` text DEFAULT NULL COMMENT '設備情報（JSON形式）',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `room_type_id` (`room_type_id`),
  CONSTRAINT `rooms_ibfk_1` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `bookings`
-- 予約情報
-- ============================================================
CREATE TABLE `bookings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_token` varchar(64) DEFAULT NULL COMMENT '予約トークン',
  `booking_number` varchar(20) DEFAULT NULL COMMENT '予約番号 (MRS-YYYYMMDD-NNN)',
  `user_id` int(11) DEFAULT NULL COMMENT '顧客ID (ゲスト予約の場合はNULL)',
  `guest_name` varchar(255) DEFAULT NULL COMMENT 'ゲストの氏名',
  `guest_email` varchar(255) DEFAULT NULL COMMENT 'ゲストのメールアドレス',
  `guest_phone` varchar(20) DEFAULT NULL COMMENT 'ゲスト電話番号',
  `check_in_date` date NOT NULL COMMENT 'チェックイン日',
  `check_out_date` date NOT NULL COMMENT 'チェックアウト日',
  `check_in_time` varchar(20) DEFAULT NULL COMMENT '到着予定時刻',
  `check_out_time` varchar(20) DEFAULT NULL COMMENT '出発予定時刻',
  `num_guests` int(11) NOT NULL COMMENT '宿泊人数 (大人)',
  `num_children` int(11) DEFAULT 0 COMMENT '宿泊人数 (子供)',
  `has_pet` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0: ペットなし, 1: ペット同伴',
  `total_price` decimal(10,2) NOT NULL COMMENT '合計金額',
  `cancellation_fee` decimal(10,2) DEFAULT NULL COMMENT 'キャンセル料',
  `cancelled_at` datetime DEFAULT NULL COMMENT 'キャンセル日時',
  `ip_address` varchar(45) DEFAULT NULL COMMENT '予約時IPアドレス',
  `status` varchar(20) NOT NULL DEFAULT 'confirmed' COMMENT '予約状況 (confirmed, cancelled)',
  `payment_status` varchar(20) NOT NULL DEFAULT 'unpaid' COMMENT '支払状況 (unpaid, paid)',
  `checkin_status` varchar(20) NOT NULL DEFAULT 'waiting' COMMENT 'チェックイン状況 (waiting:到着待ち, checked_in:滞在中, checked_out:チェックアウト済, needs_cleaning:清掃待ち, cleaning:清掃中, cleaned:清掃完了)',
  `notes` text DEFAULT NULL COMMENT '備考欄',
  `reminder_sent` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'リマインダーメール送信済みフラグ',
  `thankyou_sent` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'サンキューメール送信済みフラグ',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_booking_number` (`booking_number`),
  KEY `user_id` (`user_id`),
  KEY `idx_booking_token` (`booking_token`),
  CONSTRAINT `bookings_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `booking_rooms`
-- 予約と部屋の関連付け
-- ============================================================
CREATE TABLE `booking_rooms` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL COMMENT '予約ID',
  `room_id` int(11) NOT NULL COMMENT '部屋ID',
  PRIMARY KEY (`id`),
  UNIQUE KEY `booking_id_room_id` (`booking_id`,`room_id`),
  KEY `room_id` (`room_id`),
  CONSTRAINT `booking_rooms_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE,
  CONSTRAINT `booking_rooms_ibfk_2` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `booking_guests`
-- 宿泊者名簿（旅館業法対応）
-- ============================================================
CREATE TABLE `booking_guests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `booking_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL COMMENT '宿泊者氏名',
  `address` varchar(255) NOT NULL COMMENT '住所（旅館業法必須）',
  `occupation` varchar(255) NOT NULL COMMENT '職業（旅館業法必須）',
  `nationality` varchar(100) DEFAULT NULL COMMENT '国籍（外国人の場合必須）',
  `passport_number` varchar(100) DEFAULT NULL COMMENT 'パスポート番号（外国人の場合必須）',
  `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `booking_guests_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `bookings` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- テーブル構造: `room_images`
-- 部屋の画像情報
-- ============================================================
CREATE TABLE `room_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `room_id` int(11) NOT NULL COMMENT '部屋ID',
  `image_path` varchar(255) NOT NULL COMMENT '画像ファイルへのパス',
  `is_main` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'メイン画像かどうかのフラグ (1: メイン, 0: サブ)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `room_id` (`room_id`),
  CONSTRAINT `room_images_ibfk_1` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `news`
-- お知らせ情報
-- ============================================================
CREATE TABLE `news` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT 'お知らせタイトル (日)',
  `title_en` varchar(255) DEFAULT NULL COMMENT 'お知らせタイトル (英)',
  `content` text NOT NULL COMMENT 'お知らせ本文 (日)',
  `content_en` text DEFAULT NULL COMMENT 'お知らせ本文 (英)',
  `main_image` varchar(255) DEFAULT NULL COMMENT 'メイン画像パス',
  `published_at` date NOT NULL COMMENT '公開日',
  `is_visible` tinyint(1) NOT NULL DEFAULT 1 COMMENT '表示フラグ (1:表示, 0:非表示)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `news_images`
-- お知らせサブ画像
-- ============================================================
CREATE TABLE `news_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `news_id` int(11) NOT NULL COMMENT 'お知らせID',
  `image_path` varchar(255) NOT NULL COMMENT '画像パス',
  PRIMARY KEY (`id`),
  KEY `news_id` (`news_id`),
  CONSTRAINT `news_images_ibfk_1` FOREIGN KEY (`news_id`) REFERENCES `news` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `site_settings`
-- サイト設定（Key-Valueストア）
-- ============================================================
CREATE TABLE `site_settings` (
  `setting_key` varchar(50) NOT NULL COMMENT '設定キー',
  `setting_value` text DEFAULT NULL COMMENT '設定値',
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `email_logs`
-- 送信メール履歴
-- ============================================================
CREATE TABLE `email_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `to_email` varchar(255) NOT NULL COMMENT '送信先メールアドレス',
  `subject` varchar(255) NOT NULL COMMENT '件名',
  `body` text DEFAULT NULL COMMENT '本文',
  `headers` text DEFAULT NULL COMMENT 'ヘッダー情報',
  `status` varchar(20) NOT NULL DEFAULT 'success' COMMENT '送信結果 (success, failure)',
  `error_message` text DEFAULT NULL COMMENT 'エラーメッセージ',
  `sent_at` datetime NOT NULL COMMENT '送信日時',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `email_templates`
-- メールテンプレート
-- ============================================================
CREATE TABLE `email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `template_key` varchar(50) NOT NULL COMMENT 'テンプレートキー',
  `language` varchar(5) NOT NULL DEFAULT 'ja' COMMENT '言語 (ja/en)',
  `subject` varchar(255) NOT NULL COMMENT '件名',
  `description` text DEFAULT NULL COMMENT 'テンプレート説明',
  `body` text NOT NULL COMMENT 'HTML本文',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `template_key_language` (`template_key`, `language`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `admin_logs`
-- 管理者操作ログ
-- ============================================================
CREATE TABLE `admin_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL COMMENT '操作者ID',
  `action` varchar(50) NOT NULL COMMENT '操作内容 (login, create, update, deleteなど)',
  `details` text DEFAULT NULL COMMENT '詳細情報 (JSON形式推奨)',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IPアドレス',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `user_id` (`user_id`),
  CONSTRAINT `admin_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `contact_inquiries`
-- お問い合わせフォーム
-- ============================================================
CREATE TABLE `contact_inquiries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL COMMENT '名前',
  `email` varchar(255) NOT NULL COMMENT 'メールアドレス',
  `phone` varchar(20) DEFAULT NULL COMMENT '電話番号',
  `category` varchar(50) DEFAULT 'general' COMMENT '問い合わせ種別 (general/reservation/other)',
  `subject` varchar(255) NOT NULL COMMENT '件名',
  `message` text NOT NULL COMMENT '本文',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IPアドレス',
  `status` varchar(20) DEFAULT 'new' COMMENT 'ステータス (new/read/replied)',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- テーブル構造: `login_attempts`
-- ログイン試行記録（レートリミット用）
-- ============================================================
CREATE TABLE `login_attempts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(45) NOT NULL,
  `attempt_time` timestamp DEFAULT CURRENT_TIMESTAMP,
  `is_success` tinyint(1) DEFAULT 0,
  PRIMARY KEY (`id`),
  INDEX `idx_ip_time` (`ip_address`, `attempt_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- テーブル構造: `push_subscriptions`
-- Web Push通知の購読情報
-- ============================================================
CREATE TABLE `push_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '購読したユーザーのID',
  `endpoint` text NOT NULL COMMENT 'Push Service のエンドポイントURL',
  `p256dh` varchar(255) NOT NULL COMMENT 'クライアントの公開鍵',
  `auth` varchar(255) NOT NULL COMMENT '認証シークレット',
  `user_agent` varchar(255) DEFAULT NULL COMMENT 'ブラウザ情報（デバッグ用）',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_endpoint` (`endpoint`(255)),
  CONSTRAINT `push_subscriptions_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Web Push通知の購読情報';

-- ============================================================
-- テーブル構造: `seasonal_rates`
-- シーズン料金設定
-- ============================================================
CREATE TABLE `seasonal_rates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL COMMENT 'シーズン名 (例: GW, お盆)',
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `multiplier` decimal(3,2) NOT NULL DEFAULT 1.00 COMMENT '料金倍率 (例: 1.20)',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================
-- 初期データの挿入（サンプル）
-- ============================================================

-- 部屋タイプ
INSERT INTO `room_types` (`id`, `name`, `name_en`, `description`, `description_en`, `capacity`, `is_visible`) VALUES
(1, 'シングルルーム', 'Single Room', 'お一人様向けのコンパクトで機能的なお部屋です。', 'A compact and functional room for one person.', 1, 1),
(2, 'ツインルーム', 'Twin Room', 'ご友人やカップルでのご利用に最適なお部屋です。', 'An ideal room for friends or couples.', 2, 1),
(3, 'デラックスツイン', 'Deluxe Twin', '広々とした空間で、ゆったりとおくつろぎいただけます。', 'A spacious room where you can relax comfortably.', 2, 1),
(4, '和室', 'Japanese-style Room', '日本の伝統的なお部屋で、落ち着いた時間をお過ごしください。', 'Spend a quiet time in a traditional Japanese room.', 4, 1);

-- 部屋
INSERT INTO `rooms` (`id`, `room_type_id`, `name`, `name_en`, `price`, `price_adult`, `price_child`) VALUES
(1, 1, '101号室', 'Room 101', '8000.00', '8000.00', '4000.00'),
(2, 1, '102号室', 'Room 102', '8000.00', '8000.00', '4000.00'),
(3, 2, '201号室', 'Room 201', '12000.00', '12000.00', '6000.00'),
(4, 2, '202号室', 'Room 202', '12000.00', '12000.00', '6000.00'),
(5, 3, '301号室', 'Room 301', '15000.00', '15000.00', '7500.00'),
(6, 4, '302号室 (和室)', 'Room 302 (Japanese)', '16000.00', '16000.00', '8000.00');

-- 管理者アカウント
-- 注意: 以下のパスワードはダミーです。実際の運用時には必ず強力なパスワードに置き換えてください。
INSERT INTO `users` (`name`, `email`, `password`, `role`, `notes`) VALUES
('管理者', 'admin@example.com', '$2y$10$xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 1, '初期管理者');
