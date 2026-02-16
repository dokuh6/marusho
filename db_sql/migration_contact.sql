-- お問い合わせフォーム用テーブル
-- 実行コマンド: mysql -u root -p guesthouse_marusho < db_sql/migration_contact.sql

CREATE TABLE IF NOT EXISTS `contact_inquiries` (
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
