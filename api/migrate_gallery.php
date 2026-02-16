<?php
require_once '../includes/init.php';

try {
    $dbh->exec("
        CREATE TABLE IF NOT EXISTS gallery_images (
            id INT AUTO_INCREMENT PRIMARY KEY,
            category VARCHAR(50) NOT NULL DEFAULT 'common',
            image_path VARCHAR(255) NOT NULL,
            caption VARCHAR(255) DEFAULT '',
            caption_en VARCHAR(255) DEFAULT '',
            sort_order INT DEFAULT 0,
            is_visible TINYINT(1) DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    echo "gallery_images テーブルを作成しました。";
} catch (PDOException $e) {
    echo "エラー: " . $e->getMessage();
}
