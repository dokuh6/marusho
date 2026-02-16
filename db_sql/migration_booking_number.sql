-- 予約番号カラム追加マイグレーション
-- 実行コマンド: mysql -u root -p guesthouse_marusho < db_sql/migration_booking_number.sql

-- booking_numberカラムを追加（既に存在する場合はスキップ）
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'booking_number');

SET @sql = IF(@col_exists = 0, 
    'ALTER TABLE `bookings` ADD COLUMN `booking_number` VARCHAR(20) DEFAULT NULL COMMENT ''予約番号 (MRS-YYYYMMDD-NNN)'' AFTER `booking_token`',
    'SELECT ''Column booking_number already exists''');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ユニークインデックスを追加（既に存在する場合はスキップ）
SET @idx_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND INDEX_NAME = 'idx_booking_number');

SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE `bookings` ADD UNIQUE INDEX `idx_booking_number` (`booking_number`)',
    'SELECT ''Index idx_booking_number already exists''');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- 既存レコードのバックフィル（booking_numberがNULLのレコードに対して）
UPDATE `bookings` 
SET `booking_number` = CONCAT('MRS-', DATE_FORMAT(`created_at`, '%Y%m%d'), '-', LPAD(`id`, 3, '0'))
WHERE `booking_number` IS NULL OR `booking_number` = '';
