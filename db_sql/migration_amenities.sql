-- アメニティカラム追加マイグレーション
-- roomsテーブルにamenitiesカラムを追加（JSON形式で設備情報を保存）

ALTER TABLE `rooms` ADD COLUMN `amenities` TEXT DEFAULT NULL COMMENT '設備情報（JSON形式）' AFTER `price_child`;

-- サンプルデータの更新（任意）
-- UPDATE rooms SET amenities = '[{"icon":"people","label":"最大 4 名"},{"icon":"wifi","label":"無料Wi-Fi"},{"icon":"ac_unit","label":"エアコン"},{"icon":"shower","label":"シャワー・バス"}]' WHERE id = 1;
