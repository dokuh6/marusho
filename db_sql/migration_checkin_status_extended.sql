-- 予約ステータス拡張マイグレーション
-- チェックインステータスに清掃管理用のステータスを追加

-- bookingsテーブルのcheckin_statusカラムコメントを更新
-- 新しいステータス: waiting, checked_in, checked_out, needs_cleaning, cleaning, cleaned
ALTER TABLE `bookings` 
MODIFY COLUMN `checkin_status` varchar(20) NOT NULL DEFAULT 'waiting' 
COMMENT 'チェックイン状況 (waiting:到着待ち, checked_in:滞在中, checked_out:チェックアウト済, needs_cleaning:清掃待ち, cleaning:清掃中, cleaned:清掃完了)';
