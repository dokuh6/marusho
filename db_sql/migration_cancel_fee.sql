-- キャンセル料カラム追加マイグレーション
-- 実行コマンド: mysql -u root -p guesthouse_marusho < db_sql/migration_cancel_fee.sql

-- cancellation_feeカラムを追加（キャンセル時に発生した違約金を記録）
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'cancellation_fee');

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `bookings` ADD COLUMN `cancellation_fee` DECIMAL(10,2) DEFAULT NULL COMMENT ''キャンセル料'' AFTER `total_price`',
    'SELECT ''Column cancellation_fee already exists''');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- cancelled_atカラムを追加（キャンセル日時を記録）
SET @col_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS 
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'bookings' AND COLUMN_NAME = 'cancelled_at');

SET @sql = IF(@col_exists = 0,
    'ALTER TABLE `bookings` ADD COLUMN `cancelled_at` DATETIME DEFAULT NULL COMMENT ''キャンセル日時'' AFTER `cancellation_fee`',
    'SELECT ''Column cancelled_at already exists''');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
