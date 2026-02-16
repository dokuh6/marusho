<?php
/**
 * 全部屋の空室集計API
 * トップページのカレンダー表示用
 * 
 * パラメータ:
 *   start: 開始日（Y-m-d）
 *   end:   終了日（Y-m-d）
 * 
 * レスポンス:
 *   各日の空室状況（available / few / full）をJSON配列で返す
 */
header('Content-Type: application/json');

require_once '../includes/init.php';

try {
    $start = isset($_GET['start']) ? substr($_GET['start'], 0, 10) : date('Y-m-d');
    $end = isset($_GET['end']) ? substr($_GET['end'], 0, 10) : date('Y-m-d', strtotime('+3 months'));

    // 全部屋数を取得
    $stmt_rooms = $dbh->query("SELECT COUNT(*) FROM rooms WHERE is_visible = 1");
    $total_rooms = (int) $stmt_rooms->fetchColumn();

    if ($total_rooms === 0) {
        echo json_encode([]);
        exit;
    }

    // 確定済み予約データを取得（全部屋対象）
    $sql = "SELECT br.room_id, b.check_in_date, b.check_out_date
            FROM bookings AS b
            JOIN booking_rooms AS br ON b.id = br.booking_id
            JOIN rooms AS r ON br.room_id = r.id
            WHERE b.status = 'confirmed'
              AND r.is_visible = 1
              AND b.check_in_date < :end
              AND b.check_out_date > :start";

    $stmt = $dbh->prepare($sql);
    $stmt->execute([':start' => $start, ':end' => $end]);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 各日の予約済み部屋数をカウント
    $booked_count = [];
    foreach ($bookings as $booking) {
        $current = new DateTime($booking['check_in_date']);
        $end_date = new DateTime($booking['check_out_date']);
        while ($current < $end_date) {
            $date_str = $current->format('Y-m-d');
            if (!isset($booked_count[$date_str])) {
                $booked_count[$date_str] = [];
            }
            $booked_count[$date_str][$booking['room_id']] = true;
            $current->modify('+1 day');
        }
    }

    // FullCalendarイベントを生成
    $events = [];
    $current = new DateTime($start);
    $end_dt = new DateTime($end);

    // 残少の閾値（残り1部屋）
    $few_threshold = 1;

    while ($current < $end_dt) {
        $date_str = $current->format('Y-m-d');
        $booked = isset($booked_count[$date_str]) ? count($booked_count[$date_str]) : 0;
        $available = $total_rooms - $booked;

        if ($available <= 0) {
            // 満室
            $events[] = [
                'start' => $date_str,
                'allDay' => true,
                'color' => '#ef4444',
                'textColor' => '#ffffff',
                'title' => t('calendar_status_full') ?? '満室',
                'extendedProps' => ['status' => 'full', 'available' => 0, 'total' => $total_rooms]
            ];
        } elseif ($available <= $few_threshold) {
            // 残少
            $events[] = [
                'start' => $date_str,
                'allDay' => true,
                'color' => '#f59e0b',
                'textColor' => '#ffffff',
                'title' => (t('calendar_status_few') ?? '残少') . ' (' . $available . ')',
                'extendedProps' => ['status' => 'few', 'available' => $available, 'total' => $total_rooms]
            ];
        } else {
            // 空室あり
            $events[] = [
                'start' => $date_str,
                'allDay' => true,
                'color' => '#22c55e',
                'textColor' => '#ffffff',
                'title' => t('calendar_status_available') ?? '空室',
                'extendedProps' => ['status' => 'available', 'available' => $available, 'total' => $total_rooms]
            ];
        }

        $current->modify('+1 day');
    }

    echo json_encode($events);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error']);
}
