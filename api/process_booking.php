<?php
// api/process_booking.php

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=utf-8');

// Helper to return JSON error
function send_json_error($message, $code = 400)
{
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message]);
    exit();
}

// Only allow POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    send_json_error('Method Not Allowed', 405);
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    send_json_error('Invalid JSON input');
}

// 1. Validate inputs
$room_id = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT);
$check_in = $input['check_in'] ?? '';
$check_out = $input['check_out'] ?? '';
$num_guests = filter_var($input['num_guests'] ?? 0, FILTER_VALIDATE_INT);
$num_children = filter_var($input['num_children'] ?? 0, FILTER_VALIDATE_INT);
$check_in_time = $input['check_in_time'] ?? '';
$check_out_time = $input['check_out_time'] ?? '';
$notes = $input['notes'] ?? '';
$guest_name = $input['guest_name'] ?? '';
$guest_email = $input['guest_email'] ?? '';
$guest_name = $input['guest_name'] ?? '';
$guest_email = $input['guest_email'] ?? '';
$guest_tel = $input['guest_tel'] ?? '';
$has_pet = filter_var($input['has_pet'] ?? 0, FILTER_VALIDATE_INT) ? 1 : 0;
$csrf_token = $input['csrf_token'] ?? '';

// CSRFトークン検証（タイミング攻撃対策: hash_equals使用）
if (empty($csrf_token) || empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf_token)) {
    send_json_error(t('error_csrf') ?? 'CSRF Token Mismatch', 403);
}
// トークンを一度使ったら削除
unset($_SESSION['csrf_token']);

if (!$room_id || !$check_in || !$check_out || !$num_guests || !$guest_name || !$guest_email) {
    send_json_error(t('book_error_incomplete'));
}

if (!filter_var($guest_email, FILTER_VALIDATE_EMAIL)) {
    send_json_error(t('book_error_email')); // Assuming key exists, or generic "Invalid Email"
}

if ($guest_tel && !preg_match('/^[0-9+\-]{10,15}$/', $guest_tel)) {
    send_json_error(t('book_error_phone'));
}

// Date Logic
$d1 = new DateTime($check_in);
$d2 = new DateTime($check_out);
if ($d1 >= $d2) {
    send_json_error(t('book_error_dates'));
}
$interval = $d1->diff($d2);
$nights = $interval->days;

try {
    $dbh->beginTransaction();

    // 2. Lock Room
    try {
        $sql_lock = "SELECT id, capacity, price_adult, price_child FROM rooms WHERE id = :room_id FOR UPDATE";
        $stmt_lock = $dbh->prepare($sql_lock);
        $stmt_lock->execute([':room_id' => $room_id]);
        $room = $stmt_lock->fetch(PDO::FETCH_ASSOC);

        if (!$room) {
            throw new Exception(t('book_error_room_not_found'));
        }
        if ($num_guests > $room['capacity']) {
            throw new Exception(t('book_error_capacity', $room['capacity']));
        }
    } catch (PDOException $e) {
        if ($e->getCode() == 'HY000' && strpos($e->getMessage(), '1205') !== false) {
            throw new Exception(t('book_error_lock'));
        }
        throw $e;
    }

    // 3. Check Overlap
    $sql_check = "SELECT b.id FROM bookings b
                  JOIN booking_rooms br ON b.id = br.booking_id
                  WHERE br.room_id = :room_id
                  AND b.status = 'confirmed'
                  AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)";
    $stmt_check = $dbh->prepare($sql_check);
    $stmt_check->execute([
        ':room_id' => $room_id,
        ':check_in_date' => $check_in,
        ':check_out_date' => $check_out
    ]);

    if ($stmt_check->fetch()) {
        throw new Exception(t('book_error_taken'));
    }

    // 4. Calculate Price (with Seasonality)
    $p_adult = isset($room['price_adult']) ? $room['price_adult'] : (defined('PRICE_PER_ADULT') ? PRICE_PER_ADULT : 4500);
    $p_child = isset($room['price_child']) ? $room['price_child'] : (defined('PRICE_PER_CHILD') ? PRICE_PER_CHILD : 2500);

    // Get Seasonal Rates
    $stmt_rates = $dbh->query("SELECT * FROM seasonal_rates");
    $seasonal_rates = $stmt_rates->fetchAll(PDO::FETCH_ASSOC);

    $calc_total = 0;
    $current_date = clone $d1;
    while ($current_date < $d2) {
        $date_str = $current_date->format('Y-m-d');
        $daily_base = ($num_guests * $p_adult + $num_children * $p_child);
        $multiplier = 1.0;

        foreach ($seasonal_rates as $rate) {
            if ($date_str >= $rate['start_date'] && $date_str <= $rate['end_date']) {
                if ($rate['multiplier'] > $multiplier) {
                    $multiplier = (float) $rate['multiplier'];
                }
            }
        }
        $calc_total += floor($daily_base * $multiplier);
        $current_date->modify('+1 day');
    }

    // Pet Fee
    if ($has_pet) {
        $pet_fee_per_night = defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000;
        $calc_total += ($nights * $pet_fee_per_night);
    }

    $total_price = $calc_total;

    // 5. Insert Booking
    $user_id = isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null;
    $booking_token = bin2hex(random_bytes(32));
    $booking_number = generate_booking_number($dbh);

    $sql_bookings = "INSERT INTO bookings (booking_token, booking_number, user_id, guest_name, guest_email, guest_phone, check_in_date, check_out_date, check_in_time, check_out_time, num_guests, num_children, notes, has_pet, total_price, status) VALUES (:booking_token, :booking_number, :user_id, :guest_name, :guest_email, :guest_phone, :check_in_date, :check_out_date, :check_in_time, :check_out_time, :num_guests, :num_children, :notes, :has_pet, :total_price, 'confirmed')";
    $stmt_bookings = $dbh->prepare($sql_bookings);
    $stmt_bookings->execute([
        ':booking_token' => $booking_token,
        ':booking_number' => $booking_number,
        ':user_id' => $user_id,
        ':guest_name' => $guest_name,
        ':guest_email' => $guest_email,
        ':guest_phone' => $guest_tel,
        ':check_in_date' => $check_in,
        ':check_out_date' => $check_out,
        ':check_in_time' => $check_in_time,
        ':check_out_time' => $check_out_time,
        ':num_guests' => $num_guests,
        ':num_children' => $num_children,
        ':notes' => $notes,
        ':has_pet' => $has_pet,
        ':total_price' => $total_price
    ]);
    $booking_id = $dbh->lastInsertId();

    $sql_br = "INSERT INTO booking_rooms (booking_id, room_id) VALUES (:booking_id, :room_id)";
    $stmt_br = $dbh->prepare($sql_br);
    $stmt_br->execute([':booking_id' => $booking_id, ':room_id' => $room_id]);

    if ($user_id) {
        log_admin_action($dbh, $user_id, 'create_booking_user', ['booking_id' => $booking_id]);
    }

    $dbh->commit();

    // Emails (Async ideally, but sync here for simplicity as per original)
    // We suppress output from send_booking_confirmation_email if it echoes anything, though it shouldn't for API
    ob_start();
    send_booking_confirmation_email($booking_id, $dbh);
    ob_end_clean();

    // Admin Email
    try {
        // 管理者通知を統一された関数で送信
        $admin_subject = t('email_admin_subject_new', $booking_number);
        $admin_body = t('email_admin_body_new') . "\n\n";
        $admin_body .= t('booking_number') . ": " . $booking_number . "\n";
        $admin_body .= t('form_name') . ": " . $guest_name . "\n";
        $admin_body .= t('form_check_in') . ": " . $check_in . "\n";
        $admin_body .= t('form_check_out') . ": " . $check_out . "\n";
        $admin_body .= t('booking_info_total_price') . ": ¥" . number_format($total_price) . "\n";

        send_admin_notification($dbh, $admin_subject, $admin_body);
    } catch (Exception $e) {
        // ログに記録するが、レスポンスは失敗させない
        error_log("Admin email failed: " . $e->getMessage());
    }

    // === 通知送信（Web Push / LINE Notify）===
    try {
        // 通知設定を取得
        $notify_settings = [];
        $stmt_settings = $dbh->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('notify_web_push', 'notify_line')");
        while ($row = $stmt_settings->fetch(PDO::FETCH_ASSOC)) {
            $notify_settings[$row['setting_key']] = $row['setting_value'];
        }

        // Web Push通知
        if (!empty($notify_settings['notify_web_push']) && $notify_settings['notify_web_push'] == '1') {
            require_once __DIR__ . '/../includes/push_notifications.php';
            sendPushNotificationToAdmins(
                $dbh,
                '新規予約: ' . $guest_name,
                "予約番号: {$booking_number}\nチェックイン: {$check_in}",
                "/admin/edit_booking.php?id={$booking_id}",
                'new-booking-' . $booking_id
            );
        }

        // LINE Messaging API
        if (!empty($notify_settings['notify_line']) && $notify_settings['notify_line'] == '1') {
            require_once __DIR__ . '/../includes/line_messaging.php';
            sendLineNewBooking($dbh, [
                'booking_number' => $booking_number,
                'guest_name' => $guest_name,
                'check_in' => $check_in,
                'check_out' => $check_out,
                'num_guests' => $num_guests,
                'num_children' => $num_children,
                'total_price' => $total_price
            ]);
        }
    } catch (Exception $e) {
        // 通知エラーはログに記録するが、予約処理は失敗させない
        error_log("Notification failed: " . $e->getMessage());
    }

    echo json_encode([
        'success' => true,
        'booking_token' => $booking_token,
        'booking_number' => $booking_number
    ]);

} catch (Exception $e) {
    if ($dbh->inTransaction()) {
        $dbh->rollBack();
    }
    send_json_error($e->getMessage(), 500);
}
