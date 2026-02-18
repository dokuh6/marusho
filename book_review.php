<?php
// Central initialization
require_once __DIR__ . '/includes/init.php';

// セッションから予約データを取得
if (!isset($_SESSION['pending_booking']) || empty($_SESSION['pending_booking'])) {
    header('Location: rooms.php');
    exit();
}

$booking = $_SESSION['pending_booking'];
$errors = [];

// 予約確定処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm') {
    validate_csrf_token();

    try {
        $dbh->beginTransaction();

        // 部屋情報を取得
        $stmt_room = $dbh->prepare("SELECT * FROM rooms WHERE id = :room_id");
        $stmt_room->execute([':room_id' => $booking['room_id']]);
        $room = $stmt_room->fetch(PDO::FETCH_ASSOC);

        if (!$room) {
            throw new Exception(t('book_error_room_not_found'));
        }

        // 排他制御
        $sql_lock = "SELECT id FROM rooms WHERE id = :room_id FOR UPDATE";
        $stmt_lock = $dbh->prepare($sql_lock);
        $stmt_lock->execute([':room_id' => $booking['room_id']]);

        // 二重予約チェック
        $sql_check = "SELECT b.id FROM bookings b
                      JOIN booking_rooms br ON b.id = br.booking_id
                      WHERE br.room_id = :room_id
                      AND b.status = 'confirmed'
                      AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)";
        $stmt_check = $dbh->prepare($sql_check);
        $stmt_check->execute([
            ':room_id' => $booking['room_id'],
            ':check_in_date' => $booking['check_in'],
            ':check_out_date' => $booking['check_out']
        ]);

        if ($stmt_check->fetch()) {
            throw new Exception(t('book_error_taken'));
        }

        // Rate limit check
        $rate_limit = defined('BOOKING_RATE_LIMIT') ? BOOKING_RATE_LIMIT : 10;
        $ip_address = $_SERVER['REMOTE_ADDR'];
        $stmt_rate = $dbh->prepare("SELECT COUNT(*) FROM bookings WHERE ip_address = :ip AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $stmt_rate->execute([':ip' => $ip_address]);
        if ($stmt_rate->fetchColumn() >= $rate_limit) {
            http_response_code(429);
            throw new Exception(t('error_rate_limit_booking'));
        }

        // 予約を登録
        $user_id = isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null;
        $booking_token = bin2hex(random_bytes(32));
        $booking_number = generate_booking_number($dbh);

        $sql_bookings = "INSERT INTO bookings (booking_token, booking_number, user_id, guest_name, guest_email, guest_phone, check_in_date, check_out_date, check_in_time, check_out_time, num_guests, num_children, notes, has_pet, total_price, status, ip_address) VALUES (:booking_token, :booking_number, :user_id, :guest_name, :guest_email, :guest_phone, :check_in_date, :check_out_date, :check_in_time, :check_out_time, :num_guests, :num_children, :notes, :has_pet, :total_price, 'confirmed', :ip_address)";
        $stmt_bookings = $dbh->prepare($sql_bookings);
        $stmt_bookings->execute([
            ':booking_token' => $booking_token,
            ':booking_number' => $booking_number,
            ':user_id' => $user_id,
            ':guest_name' => $booking['guest_name'],
            ':guest_email' => $booking['guest_email'],
            ':guest_phone' => $booking['guest_tel'],
            ':check_in_date' => $booking['check_in'],
            ':check_out_date' => $booking['check_out'],
            ':check_in_time' => $booking['check_in_time'],
            ':check_out_time' => $booking['check_out_time'],
            ':num_guests' => $booking['num_guests'],
            ':num_children' => $booking['num_children'],
            ':notes' => $booking['notes'],
            ':has_pet' => $booking['has_pet'],
            ':total_price' => $booking['total_price'],
            ':ip_address' => $ip_address
        ]);
        $booking_id = $dbh->lastInsertId();

        $sql_br = "INSERT INTO booking_rooms (booking_id, room_id) VALUES (:booking_id, :room_id)";
        $stmt_br = $dbh->prepare($sql_br);
        $stmt_br->execute([':booking_id' => $booking_id, ':room_id' => $booking['room_id']]);

        // Log for user action
        if ($user_id) {
            log_admin_action($dbh, $user_id, 'create_booking_user', ['booking_id' => $booking_id]);
        }

        $dbh->commit();

        // 予約確認メールをゲストに送信
        try {
            send_booking_confirmation_email($booking_id, $dbh);
        } catch (Exception $mail_e) {
            // メール送信エラーは予約処理に影響させない
            error_log("Booking confirmation email failed: " . $mail_e->getMessage());
        }

        // 管理者に通知メール送信
        try {
            $admin_subject = t('email_admin_subject_new') ?? '新規予約通知';
            $admin_body = "新規予約が入りました。\n\n"
                . "予約番号: {$booking_number}\n"
                . "ゲスト名: {$booking['guest_name']}\n"
                . "チェックイン: {$booking['check_in']}\n"
                . "チェックアウト: {$booking['check_out']}\n"
                . "合計金額: ¥" . number_format($booking['total_price']);
            send_admin_notification($dbh, $admin_subject, $admin_body);
        } catch (Exception $admin_e) {
            // 管理者通知エラーは予約処理に影響させない
            error_log("Admin notification email failed: " . $admin_e->getMessage());
        }

        // LINE通知（Messaging API）
        try {
            $stmt_line = $dbh->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'notify_line'");
            $stmt_line->execute();
            $notify_line = $stmt_line->fetchColumn();

            if (!empty($notify_line) && $notify_line == '1') {
                require_once __DIR__ . '/includes/line_messaging.php';
                sendLineNewBooking($dbh, [
                    'booking_number' => $booking_number,
                    'guest_name' => $booking['guest_name'],
                    'check_in' => $booking['check_in'],
                    'check_out' => $booking['check_out'],
                    'num_guests' => $booking['num_guests'],
                    'num_children' => $booking['num_children'],
                    'total_price' => $booking['total_price']
                ]);
            }
        } catch (Exception $line_e) {
            // LINE通知エラーは予約処理に影響させない
            error_log("LINE notification failed in book_review: " . $line_e->getMessage());
        }

        // セッションから仮予約データを削除
        unset($_SESSION['pending_booking']);
        $_SESSION['last_booking_id'] = $booking_id;
        session_write_close();

        header("Location: confirm.php?token=" . $booking_token);
        exit();

    } catch (Exception $e) {
        $dbh->rollBack();
        $errors[] = t('book_error_process', $e->getMessage());
    }
}

// 部屋情報を取得
$stmt_room = $dbh->prepare("SELECT r.*, rt.name AS type_name, rt.name_en AS type_name_en FROM rooms r LEFT JOIN room_types rt ON r.room_type_id = rt.id WHERE r.id = :room_id");
$stmt_room->execute([':room_id' => $booking['room_id']]);
$room = $stmt_room->fetch(PDO::FETCH_ASSOC);

if (!$room) {
    unset($_SESSION['pending_booking']);
    header('Location: rooms.php');
    exit();
}

// 宿泊数計算
$check_in_date = new DateTime($booking['check_in']);
$check_out_date = new DateTime($booking['check_out']);
$nights = $check_in_date->diff($check_out_date)->days;

require_once 'includes/header.php';
$csrf_token = generate_csrf_token();
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-4xl mx-auto pt-20 px-4 relative z-10">
        <!-- プログレスバー (Progress Bar) -->
        <div class="flex items-center justify-center mb-16 animate-fade-in-up">
            <div class="flex flex-col items-center">
                <div
                    class="w-12 h-12 rounded-full bg-brand-gold text-white flex items-center justify-center font-bold text-xl shadow-lg ring-4 ring-brand-gold/20 mb-2">
                    <span class="material-icons">check</span>
                </div>
                <span
                    class="text-xs font-bold text-brand-gold uppercase tracking-wider"><?php echo h(t('booking_step_info')); ?></span>
            </div>

            <div class="w-16 h-0.5 bg-brand-gold/30 mx-2 mb-6"></div>

            <div class="flex flex-col items-center">
                <div
                    class="w-12 h-12 rounded-full bg-brand-dark text-white flex items-center justify-center font-bold text-xl shadow-lg ring-4 ring-brand-dark/20 mb-2 scale-110">
                    2
                </div>
                <span
                    class="text-xs font-bold text-brand-dark uppercase tracking-wider"><?php echo h(t('booking_step_confirm')); ?></span>
            </div>

            <div class="w-16 h-0.5 bg-gray-300 mx-2 mb-6"></div>

            <div class="flex flex-col items-center opacity-40">
                <div
                    class="w-12 h-12 rounded-full bg-gray-200 text-gray-500 flex items-center justify-center font-bold text-xl mb-2">
                    3
                </div>
                <span
                    class="text-xs font-bold text-gray-500 uppercase tracking-wider"><?php echo h(t('booking_step_complete')); ?></span>
            </div>
        </div>

        <div class="text-center mb-12 animate-fade-in-up" style="animation-delay: 0.1s;">
            <h2 class="text-3xl md:text-4xl font-display font-bold text-brand-dark">
                <?php echo h(t('confirm_step_title') ?? 'Confirm Reservation'); ?>
            </h2>
            <p class="text-gray-500 mt-3 font-serif">
                <?php echo h(t('confirm_step_desc') ?? 'Please review your booking details.'); ?>
            </p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border-l-4 border-brand-red p-6 rounded-r shadow-sm mb-8 animate-fade-in-up">
                <h3 class="text-brand-red font-bold flex items-center gap-2 mb-2">
                    <span class="material-icons">error_outline</span> <?php echo h(t('error_title') ?? 'Error'); ?>
                </h3>
                <ul class="list-disc list-inside text-gray-700 text-sm pl-2">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo h($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Content -->
        <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-2xl border border-white/50 overflow-hidden animate-fade-in-up"
            style="animation-delay: 0.2s;">
            <!-- Header -->
            <div class="bg-brand-dark p-8 text-white text-center relative overflow-hidden">
                <div class="absolute inset-0 bg-[url('assets/images/pattern-washi.png')] opacity-10"></div>
                <div class="relative z-10">
                    <h3 class="text-2xl font-display font-bold mb-2">
                        <?php echo h($current_lang === 'en' && !empty($room['name_en']) ? $room['name_en'] : $room['name']); ?>
                    </h3>
                    <p class="text-brand-gold text-sm font-bold tracking-widest uppercase opacity-90">
                        <?php echo h($current_lang === 'en' && !empty($room['type_name_en']) ? $room['type_name_en'] : $room['type_name']); ?>
                    </p>
                </div>
            </div>

            <div class="p-8 md:p-12 grid grid-cols-1 md:grid-cols-2 gap-12 md:divide-x md:divide-gray-100">
                <!-- Left: Booking Info -->
                <div class="space-y-8">
                    <h4
                        class="font-bold text-gray-400 text-sm uppercase tracking-widest border-b-2 border-brand-gold/20 pb-2 mb-6 w-fit">
                        <?php echo h(t('booking_info_title') ?? 'Booking Info'); ?>
                    </h4>

                    <div class="grid grid-cols-2 gap-4">
                        <div class="bg-brand-bg p-5 rounded-2xl text-center border border-gray-100">
                            <span
                                class="block text-xs text-gray-400 uppercase tracking-widest mb-2 font-bold"><?php echo h(t('check_in') ?? 'Check-in'); ?></span>
                            <span
                                class="block font-bold text-xl text-brand-dark font-display"><?php echo h($booking['check_in']); ?></span>
                            <?php if ($booking['check_in_time']): ?>
                                <span
                                    class="block text-xs text-brand-gold font-bold mt-1 bg-white inline-block px-2 py-0.5 rounded-full border border-brand-gold/20"><?php echo h($booking['check_in_time']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="bg-brand-bg p-5 rounded-2xl text-center border border-gray-100">
                            <span
                                class="block text-xs text-gray-400 uppercase tracking-widest mb-2 font-bold"><?php echo h(t('check_out') ?? 'Check-out'); ?></span>
                            <span
                                class="block font-bold text-xl text-brand-dark font-display"><?php echo h($booking['check_out']); ?></span>
                            <?php if ($booking['check_out_time']): ?>
                                <span
                                    class="block text-xs text-brand-gold font-bold mt-1 bg-white inline-block px-2 py-0.5 rounded-full border border-brand-gold/20"><?php echo h($booking['check_out_time']); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex justify-between items-center py-3 border-b border-gray-100 border-dashed">
                            <span
                                class="text-sm font-bold text-gray-500"><?php echo h(t('label_guests') ?? 'Guests'); ?></span>
                            <span class="font-bold text-brand-dark">
                                <?php echo h($booking['num_guests']); ?> <?php echo h(t('unit_adults') ?? 'Adults'); ?>
                                <?php if ($booking['num_children'] > 0)
                                    echo ', ' . h($booking['num_children']) . ' ' . h(t('unit_children') ?? 'Children'); ?>
                            </span>
                        </div>

                        <div class="flex justify-between items-center py-3 border-b border-gray-100 border-dashed">
                            <span
                                class="text-sm font-bold text-gray-500"><?php echo h(t('label_pets') ?? 'Pets'); ?></span>
                            <span class="font-bold text-brand-dark">
                                <?php echo $booking['has_pet'] ?
                                    '<span class="text-brand-gold flex items-center gap-1 bg-brand-gold/10 px-2 py-1 rounded"><i class="material-icons text-sm">pets</i> ' . h(t('text_yes') ?? 'Yes') . '</span>' :
                                    '<span class="text-gray-400">' . h(t('text_no') ?? 'No') . '</span>';
                                ?>
                            </span>
                        </div>
                    </div>

                    <div class="pt-6 flex justify-between items-end">
                        <span
                            class="font-bold text-sm uppercase tracking-widest text-gray-400"><?php echo h(t('label_total_price') ?? 'Total Price'); ?></span>
                        <span
                            class="font-display text-5xl font-bold text-brand-red tracking-tight">¥<?php echo number_format($booking['total_price']); ?></span>
                    </div>
                </div>

                <!-- Right: Guest Info -->
                <div class="space-y-8">
                    <h4
                        class="font-bold text-gray-400 text-sm uppercase tracking-widest border-b-2 border-brand-gold/20 pb-2 mb-6 w-fit">
                        <?php echo h(t('guest_info_title') ?? 'Guest Info'); ?>
                    </h4>

                    <dl class="space-y-6 text-sm">
                        <div class="flex flex-col gap-1">
                            <dt class="text-xs text-gray-400 uppercase tracking-wider font-bold">
                                <?php echo h(t('form_name')); ?>
                            </dt>
                            <dd class="font-bold text-brand-dark text-lg border-b border-gray-100 pb-2">
                                <?php echo h($booking['guest_name']); ?>
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-xs text-gray-400 uppercase tracking-wider font-bold">
                                <?php echo h(t('form_email')); ?>
                            </dt>
                            <dd class="font-bold text-brand-dark text-lg border-b border-gray-100 pb-2">
                                <?php echo h($booking['guest_email']); ?>
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1">
                            <dt class="text-xs text-gray-400 uppercase tracking-wider font-bold">
                                <?php echo h(t('form_tel')); ?>
                            </dt>
                            <dd class="font-bold text-brand-dark text-lg border-b border-gray-100 pb-2">
                                <?php echo h($booking['guest_tel']); ?>
                            </dd>
                        </div>
                        <?php if (!empty($booking['notes'])): ?>
                            <div class="pt-2">
                                <dt class="text-xs text-gray-400 uppercase tracking-wider font-bold mb-2">
                                    <?php echo h(t('form_notes') ?? 'Notes'); ?>
                                </dt>
                                <dd
                                    class="bg-yellow-50 p-4 rounded-xl text-gray-700 italic border border-yellow-100/50 text-sm leading-relaxed">
                                    "<?php echo nl2br(h($booking['notes'])); ?>"
                                </dd>
                            </div>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>

            <!-- Footer Actions -->
            <div
                class="bg-gray-50 px-8 md:px-12 py-8 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-6">
                <a href="book.php?id=<?php echo h($booking['room_id']); ?>&check_in=<?php echo h($booking['check_in']); ?>&check_out=<?php echo h($booking['check_out']); ?>&num_guests=<?php echo h($booking['num_guests']); ?>"
                    class="btn-outline flex items-center gap-2 group border-gray-300 text-gray-500 hover:text-brand-dark hover:border-brand-dark">
                    <span class="material-icons group-hover:-translate-x-1 transition-transform">arrow_back</span>
                    <?php echo h(t('btn_back') ?? 'Modify'); ?>
                </a>

                <form action="book_review.php" method="POST" class="w-full md:w-auto">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                    <input type="hidden" name="action" value="confirm">
                    <button type="submit"
                        class="w-full btn-primary text-lg py-4 px-10 shadow-xl hover:shadow-2xl hover:-translate-y-1 bg-brand-gold border-2 border-brand-gold hover:bg-white hover:text-brand-gold transition-all duration-300">
                        <span class="material-icons">check_circle</span>
                        <?php echo h(t('btn_confirm_and_book')); ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="mt-12 text-center text-gray-400 text-sm animate-fade-in-up" style="animation-delay: 0.3s;">
            <span class="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-gray-100"><i
                    class="material-icons text-brand-gold text-sm">lock</i>
                <?php echo h(t('secure_transaction') ?? 'Secure Transaction'); ?></span>
        </div>

    </div>
</div>

<?php require_once 'includes/footer.php'; ?>