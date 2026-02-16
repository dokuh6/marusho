-- CMS機能追加用マイグレーション

--
-- テーブル構造: `news`
-- お知らせ情報
--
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

--
-- テーブル構造: `news_images`
-- お知らせサブ画像
--
CREATE TABLE `news_images` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `news_id` int(11) NOT NULL COMMENT 'お知らせID',
  `image_path` varchar(255) NOT NULL COMMENT '画像パス',
  PRIMARY KEY (`id`),
  KEY `news_id` (`news_id`),
  CONSTRAINT `news_images_ibfk_1` FOREIGN KEY (`news_id`) REFERENCES `news` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

--
-- テーブル構造: `site_settings`
-- サイト設定（Key-Valueストア）
--
CREATE TABLE `site_settings` (
  `setting_key` varchar(50) NOT NULL COMMENT '設定キー',
  `setting_value` text DEFAULT NULL COMMENT '設定値',
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
