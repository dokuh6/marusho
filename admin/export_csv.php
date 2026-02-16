<?php
/**
 * CSVエクスポート機能
 * 予約データおよび売上レポートをCSV形式でダウンロード
 */
require_once 'admin_check.php';
require_permission([ROLE_MANAGER, ROLE_STAFF]);

// フィルターパラメータ取得
$type = $_GET['type'] ?? 'bookings';  // bookings, monthly_report, room_report
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // デフォルト: 今月1日
$date_to = $_GET['date_to'] ?? date('Y-m-t'); // デフォルト: 今月末
$status = $_GET['status'] ?? ''; // 予約ステータス
$payment_status = $_GET['payment_status'] ?? ''; // 支払ステータス

// 日付バリデーション
$date_from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_from) ? $date_from : date('Y-m-01');
$date_to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_to) ? $date_to : date('Y-m-t');

// ファイル名設定
$filename_date = date('Ymd_His');
switch ($type) {
    case 'monthly_report':
        $filename = "monthly_report_{$filename_date}.csv";
        break;
    case 'room_report':
        $filename = "room_report_{$filename_date}.csv";
        break;
    default:
        $filename = "bookings_{$filename_date}.csv";
}

// CSVヘッダー出力
header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Cache-Control: no-store, no-cache, must-revalidate');

// UTF-8 BOMを出力(Excel対応)
echo "\xEF\xBB\xBF";

$output = fopen('php://output', 'w');

try {
    switch ($type) {
        case 'monthly_report':
            // 月別売上レポート
            fputcsv($output, ['年月', '予約件数', '売上合計']);

            $sql = "SELECT 
                        DATE_FORMAT(b.check_in_date, '%Y-%m') AS month,
                        COUNT(DISTINCT b.id) AS booking_count,
                        SUM(b.total_price) AS total_sales
                    FROM bookings AS b
                    WHERE b.status = 'confirmed'
                        AND b.check_in_date >= :date_from
                        AND b.check_in_date <= :date_to
                    GROUP BY DATE_FORMAT(b.check_in_date, '%Y-%m')
                    ORDER BY month ASC";

            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':date_from' => $date_from,
                ':date_to' => $date_to
            ]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($output, [
                    $row['month'],
                    $row['booking_count'],
                    number_format($row['total_sales'], 0, '', '')
                ]);
            }
            break;

        case 'room_report':
            // 部屋別売上レポート
            fputcsv($output, ['部屋名', '部屋タイプ', '予約件数', '売上合計']);

            $sql = "SELECT 
                        r.name AS room_name,
                        rt.name AS room_type,
                        COUNT(DISTINCT b.id) AS booking_count,
                        SUM(b.total_price) AS total_sales
                    FROM bookings AS b
                    JOIN booking_rooms AS br ON b.id = br.booking_id
                    JOIN rooms AS r ON br.room_id = r.id
                    JOIN room_types AS rt ON r.room_type_id = rt.id
                    WHERE b.status = 'confirmed'
                        AND b.check_in_date >= :date_from
                        AND b.check_in_date <= :date_to
                    GROUP BY r.id, r.name, rt.name
                    ORDER BY total_sales DESC";

            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':date_from' => $date_from,
                ':date_to' => $date_to
            ]);

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($output, [
                    $row['room_name'],
                    $row['room_type'],
                    $row['booking_count'],
                    number_format($row['total_sales'], 0, '', '')
                ]);
            }
            break;

        default:
            // 予約一覧
            fputcsv($output, [
                '予約ID',
                'ゲスト名',
                'メールアドレス',
                '電話番号',
                '部屋名',
                'チェックイン日',
                'チェックアウト日',
                '到着予定時刻',
                '大人人数',
                '子供人数',
                '合計金額',
                '支払状況',
                '予約状況',
                'チェックイン状況',
                '予約日時',
                '備考'
            ]);

            $sql = "SELECT 
                        b.id,
                        COALESCE(b.guest_name, u.name) AS guest_name,
                        COALESCE(b.guest_email, u.email) AS guest_email,
                        COALESCE(b.guest_phone, u.phone) AS guest_phone,
                        GROUP_CONCAT(r.name SEPARATOR ', ') AS room_names,
                        b.check_in_date,
                        b.check_out_date,
                        b.check_in_time,
                        b.num_guests,
                        b.num_children,
                        b.total_price,
                        b.payment_status,
                        b.status,
                        b.checkin_status,
                        b.created_at,
                        b.notes
                    FROM bookings AS b
                    LEFT JOIN users AS u ON b.user_id = u.id
                    JOIN booking_rooms AS br ON b.id = br.booking_id
                    JOIN rooms AS r ON br.room_id = r.id
                    WHERE b.check_in_date >= :date_from
                        AND b.check_in_date <= :date_to";

            $params = [
                ':date_from' => $date_from,
                ':date_to' => $date_to
            ];

            // ステータスフィルター
            if ($status && in_array($status, ['confirmed', 'cancelled'])) {
                $sql .= " AND b.status = :status";
                $params[':status'] = $status;
            }

            // 支払ステータスフィルター
            if ($payment_status && in_array($payment_status, ['paid', 'unpaid'])) {
                $sql .= " AND b.payment_status = :payment_status";
                $params[':payment_status'] = $payment_status;
            }

            $sql .= " GROUP BY b.id ORDER BY b.check_in_date ASC, b.id ASC";

            $stmt = $dbh->prepare($sql);
            $stmt->execute($params);

            // ステータス変換用
            $status_labels = [
                'confirmed' => '確定',
                'cancelled' => 'キャンセル'
            ];
            $payment_labels = [
                'paid' => '支払済',
                'unpaid' => '未払い'
            ];
            $checkin_labels = [
                'waiting' => '到着待ち',
                'checked_in' => 'チェックイン済',
                'checked_out' => 'チェックアウト済',
                'cleaning' => '清掃中',
                'cleaned' => '清掃完了'
            ];

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($output, [
                    $row['id'],
                    $row['guest_name'],
                    $row['guest_email'],
                    $row['guest_phone'],
                    $row['room_names'],
                    $row['check_in_date'],
                    $row['check_out_date'],
                    $row['check_in_time'],
                    $row['num_guests'],
                    $row['num_children'],
                    number_format($row['total_price'], 0, '', ''),
                    $payment_labels[$row['payment_status']] ?? $row['payment_status'],
                    $status_labels[$row['status']] ?? $row['status'],
                    $checkin_labels[$row['checkin_status']] ?? $row['checkin_status'],
                    $row['created_at'],
                    $row['notes']
                ]);
            }
            break;
    }

    // ログ記録
    log_admin_action($dbh, $_SESSION['user']['id'], 'csv_export', [
        'type' => $type,
        'date_from' => $date_from,
        'date_to' => $date_to
    ]);

} catch (PDOException $e) {
    // エラー時は簡易メッセージを出力
    fputcsv($output, ['エラーが発生しました: ' . $e->getMessage()]);
}

fclose($output);
exit;
