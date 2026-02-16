<?php
require_once 'includes/init.php';

$booking_id = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT) ?? filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
$token = filter_input(INPUT_GET, 'token') ?? filter_input(INPUT_POST, 'token');
$booking_number = filter_input(INPUT_GET, 'booking_number') ?? filter_input(INPUT_POST, 'booking_number');
$email = filter_input(INPUT_GET, 'email') ?? filter_input(INPUT_POST, 'email') ?? filter_input(INPUT_GET, 'guest_email') ?? filter_input(INPUT_POST, 'guest_email');

if (!$booking_id) {
    header('Location: index.php');
    exit;
}

// 予約情報を取得
try {
    $stmt = $dbh->prepare("SELECT b.*, r.name as room_name, rt.name as type_name 
                           FROM bookings b 
                           JOIN booking_rooms br ON b.id = br.booking_id 
                           JOIN rooms r ON br.room_id = r.id 
                           JOIN room_types rt ON r.room_type_id = rt.id 
                           WHERE b.id = :id");
    $stmt->execute([':id' => $booking_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("cancel_booking.php DB error: " . $e->getMessage());
    header('Location: index.php');
    exit;
}

if (!$booking) {
    header('Location: index.php');
    exit;
}

// アクセス権限チェック
$allowed = false;
$action_user = null;

if ($token && isset($booking['booking_token']) && $booking['booking_token'] === $token) {
    $allowed = true;
} elseif ($booking_number && $email) {
    if (isset($booking['booking_number']) && $booking['booking_number'] === $booking_number && $booking['guest_email'] === $email) {
        $allowed = true;
    }
} elseif (isset($_SESSION['user']['id']) && $booking['user_id'] == $_SESSION['user']['id']) {
    $allowed = true;
    $action_user = $_SESSION['user']['id'];
} elseif (isset($_SESSION['user']['role']) && $_SESSION['user']['role'] == 1) {
    $allowed = true;
    $action_user = $_SESSION['user']['id'];
} elseif (isset($_SESSION['last_booking_id']) && $_SESSION['last_booking_id'] == $booking_id) {
    $allowed = true;
}

if (!$allowed) {
    error_log("Unauthorized cancellation attempt for Booking ID: $booking_id");
    header('Location: index.php');
    exit;
}

// 既にキャンセル済みの場合はリダイレクト
if ($booking['status'] === 'cancelled') {
    $redirect_url = "confirm.php?booking_id=" . $booking_id;
    if ($token)
        $redirect_url .= "&token=" . $token;
    elseif ($booking_number && $email)
        $redirect_url .= "&booking_number=" . $booking_number . "&guest_email=" . $email;
    header("Location: " . $redirect_url);
    exit;
}

// キャンセル料の計算
$cancel_info = calculate_cancellation_fee($booking['check_in_date'], $booking['total_price'], $dbh);

// POST: キャンセル実行
$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel') {
    validate_csrf_token();

    try {
        // キャンセル実行
        $updateStmt = $dbh->prepare("UPDATE bookings SET status = 'cancelled', cancellation_fee = :fee, cancelled_at = NOW() WHERE id = :id");
        $updateStmt->execute([
            ':fee' => $cancel_info['fee'],
            ':id' => $booking_id
        ]);

        // ログ記録
        if ($action_user) {
            log_admin_action($dbh, $action_user, 'cancel_booking_user', [
                'booking_id' => $booking_id,
                'cancellation_fee' => $cancel_info['fee'],
                'cancellation_rate' => $cancel_info['rate']
            ]);
        }

        // メール送信
        send_cancellation_email($booking_id, $dbh);

        // LINE通知送信
        try {
            $stmt_notify = $dbh->query("SELECT setting_value FROM site_settings WHERE setting_key = 'notify_line'");
            $notify_line = $stmt_notify->fetchColumn();

            if ($notify_line == '1') {
                require_once __DIR__ . '/includes/line_messaging.php';
                $message = "❌ 予約キャンセル\n";
                $message .= "━━━━━━━━━━━━━━\n";
                $message .= "👤 お客様名: " . $booking['guest_name'] . "\n";
                $message .= "📅 チェックイン: " . $booking['check_in_date'] . "\n";
                $message .= "📅 チェックアウト: " . $booking['check_out_date'] . "\n";
                if ($cancel_info['fee'] > 0) {
                    $message .= "💰 キャンセル料: ¥" . number_format($cancel_info['fee']) . " (" . $cancel_info['rate'] . "%)\n";
                }
                $message .= "━━━━━━━━━━━━━━\n";
                $message .= "お客様が予約をキャンセルしました。";

                sendLineMessage($dbh, $message);
            }
        } catch (Exception $e) {
            error_log("LINE notification failed in cancel_booking: " . $e->getMessage());
        }

        // リダイレクト
        $redirect_url = "confirm.php?booking_id=" . $booking_id;
        if ($token)
            $redirect_url .= "&token=" . $token;
        elseif ($booking_number && $email)
            $redirect_url .= "&booking_number=" . $booking_number . "&guest_email=" . $email;
        header("Location: " . $redirect_url);
        exit;

    } catch (Exception $e) {
        $errors[] = t('cancel_error_process') ?? 'キャンセル処理中にエラーが発生しました。';
        error_log("Cancellation error: " . $e->getMessage());
    }
}

// GET: キャンセル確認ページを表示
require_once 'includes/header.php';
$csrf_token = generate_csrf_token();

// 宿泊数計算
$check_in_dt = new DateTime($booking['check_in_date']);
$check_out_dt = new DateTime($booking['check_out_date']);
$nights = $check_in_dt->diff($check_out_dt)->days;
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-2xl mx-auto pt-24 px-4 relative z-10">
        <!-- ページタイトル -->
        <div class="text-center mb-10 animate-fade-in-up">
            <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-red-100 mb-4">
                <span class="material-icons text-brand-red text-3xl">warning</span>
            </div>
            <h2 class="text-3xl font-display font-bold text-brand-dark">
                <?php echo h(t('cancel_confirm_title') ?? '予約キャンセルの確認'); ?>
            </h2>
            <p class="text-gray-500 mt-3 font-serif">
                <?php echo h(t('cancel_confirm_desc') ?? '以下の内容をご確認のうえ、キャンセルを実行してください。'); ?>
            </p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border-l-4 border-brand-red p-6 rounded-r shadow-sm mb-8 animate-fade-in-up">
                <ul class="list-disc list-inside text-red-700 text-sm">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo h($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- 予約情報カード -->
        <div class="bg-white/80 backdrop-blur-xl rounded-3xl shadow-2xl border border-white/50 overflow-hidden animate-fade-in-up"
            style="animation-delay: 0.1s;">
            <!-- ヘッダー -->
            <div class="bg-brand-dark p-6 text-white relative overflow-hidden">
                <div class="absolute inset-0 bg-[url('assets/images/pattern-washi.png')] opacity-10"></div>
                <div class="relative z-10 flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-display font-bold">
                            <?php echo h($booking['room_name'] ?? ''); ?>
                        </h3>
                        <p class="text-brand-gold text-sm tracking-wider">
                            <?php echo h($booking['type_name'] ?? ''); ?>
                        </p>
                    </div>
                    <?php if (!empty($booking['booking_number'])): ?>
                        <div class="text-right">
                            <span
                                class="text-xs text-gray-400 uppercase tracking-wider"><?php echo h(t('booking_number') ?? '予約番号'); ?></span>
                            <p class="font-bold text-brand-gold"><?php echo h($booking['booking_number']); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- 予約詳細 -->
            <div class="p-8 space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div class="bg-brand-bg p-4 rounded-2xl text-center border border-gray-100">
                        <span
                            class="block text-xs text-gray-400 uppercase tracking-widest mb-1 font-bold"><?php echo h(t('check_in') ?? 'チェックイン'); ?></span>
                        <span
                            class="block font-bold text-lg text-brand-dark font-display"><?php echo h($booking['check_in_date']); ?></span>
                    </div>
                    <div class="bg-brand-bg p-4 rounded-2xl text-center border border-gray-100">
                        <span
                            class="block text-xs text-gray-400 uppercase tracking-widest mb-1 font-bold"><?php echo h(t('check_out') ?? 'チェックアウト'); ?></span>
                        <span
                            class="block font-bold text-lg text-brand-dark font-display"><?php echo h($booking['check_out_date']); ?></span>
                    </div>
                </div>

                <div class="flex justify-between items-center py-3 border-b border-gray-100">
                    <span class="text-sm font-bold text-gray-500"><?php echo h(t('label_guests') ?? '人数'); ?></span>
                    <span class="font-bold text-brand-dark">
                        <?php echo h($booking['num_guests']); ?> <?php echo h(t('unit_adults') ?? '名'); ?>
                        <?php if ($booking['num_children'] > 0)
                            echo ', ' . h($booking['num_children']) . ' ' . h(t('unit_children') ?? 'お子様'); ?>
                    </span>
                </div>

                <div class="flex justify-between items-center py-3 border-b border-gray-100">
                    <span
                        class="text-sm font-bold text-gray-500"><?php echo h(t('booking_info_nights') ?? '宿泊数'); ?></span>
                    <span class="font-bold text-brand-dark"><?php echo $nights; ?>
                        <?php echo h(t('unit_nights') ?? '泊'); ?></span>
                </div>

                <div class="flex justify-between items-center py-3">
                    <span
                        class="text-sm font-bold text-gray-500"><?php echo h(t('label_total_price') ?? '予約金額'); ?></span>
                    <span
                        class="font-bold text-xl text-brand-dark">¥<?php echo number_format($booking['total_price']); ?></span>
                </div>
            </div>

            <!-- キャンセル料セクション -->
            <div class="border-t-2 border-dashed border-gray-200 mx-8"></div>

            <div class="p-8">
                <h4 class="font-bold text-sm uppercase tracking-widest text-gray-400 mb-4">
                    <span class="material-icons text-sm align-middle mr-1">receipt_long</span>
                    <?php echo h(t('cancel_fee_section_title') ?? 'キャンセル料'); ?>
                </h4>

                <?php if ($cancel_info['rate'] === 0): ?>
                    <!-- 無料キャンセル -->
                    <div class="bg-green-50 border border-green-200 rounded-2xl p-6 text-center">
                        <span class="material-icons text-green-500 text-4xl mb-2">check_circle</span>
                        <p class="font-bold text-green-700 text-lg mb-1">
                            <?php echo h(t('cancel_fee_free') ?? '無料キャンセル'); ?>
                        </p>
                        <p class="text-sm text-green-600">
                            <?php echo h(t('cancel_fee_free_desc') ?? 'チェックインまで十分な日数があるため、キャンセル料はかかりません。'); ?>
                        </p>
                        <p class="text-xs text-gray-500 mt-2">
                            <?php echo h(t('cancel_days_before') ?? 'チェックインまで'); ?>:
                            <?php echo $cancel_info['days_before']; ?>     <?php echo h(t('unit_days') ?? '日'); ?>
                        </p>
                    </div>
                <?php else: ?>
                    <!-- キャンセル料あり -->
                    <div class="bg-red-50 border border-red-200 rounded-2xl p-6 text-center">
                        <span class="material-icons text-brand-red text-4xl mb-2">monetization_on</span>
                        <p class="text-sm text-gray-600 mb-2">
                            <?php echo h(t('cancel_days_before') ?? 'チェックインまで'); ?>:
                            <?php echo $cancel_info['days_before']; ?>     <?php echo h(t('unit_days') ?? '日'); ?>
                            <?php if ($cancel_info['is_peak']): ?>
                                <span
                                    class="inline-block bg-orange-100 text-orange-700 text-xs px-2 py-0.5 rounded-full ml-1 font-bold">
                                    <?php echo h(t('cancel_peak_period') ?? '繁忙期'); ?>
                                </span>
                            <?php endif; ?>
                        </p>
                        <p class="font-bold text-brand-red text-3xl font-display mb-1">
                            ¥<?php echo number_format($cancel_info['fee']); ?>
                        </p>
                        <p class="text-sm text-red-600">
                            <?php echo h(t('cancel_fee_rate') ?? '宿泊料金の'); ?>     <?php echo $cancel_info['rate']; ?>%
                        </p>
                    </div>
                <?php endif; ?>

                <!-- キャンセルポリシー表 -->
                <div class="mt-6 bg-gray-50 rounded-xl p-5 text-sm">
                    <h5 class="font-bold text-gray-600 mb-3 flex items-center gap-1">
                        <span class="material-icons text-xs">info</span>
                        <?php echo h(t('cancel_policy_title') ?? 'キャンセルポリシー'); ?>
                    </h5>

                    <!-- 通常期 -->
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">
                        <?php echo h(t('cancel_policy_normal') ?? '通常期間'); ?>
                    </p>
                    <div class="grid grid-cols-3 gap-2 mb-4">
                        <div
                            class="text-center p-2 rounded-lg <?php echo (!$cancel_info['is_peak'] && $cancel_info['rate'] == 30) ? 'bg-red-100 ring-2 ring-red-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_5days') ?? '5日前'); ?></p>
                            <p class="font-bold text-brand-dark">30%</p>
                        </div>
                        <div
                            class="text-center p-2 rounded-lg <?php echo (!$cancel_info['is_peak'] && $cancel_info['rate'] == 50) ? 'bg-red-100 ring-2 ring-red-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_2days') ?? '2日前'); ?></p>
                            <p class="font-bold text-brand-dark">50%</p>
                        </div>
                        <div
                            class="text-center p-2 rounded-lg <?php echo (!$cancel_info['is_peak'] && $cancel_info['rate'] == 100) ? 'bg-red-100 ring-2 ring-red-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_1day') ?? '前日～'); ?></p>
                            <p class="font-bold text-brand-dark">100%</p>
                        </div>
                    </div>

                    <!-- 繁忙期 -->
                    <p class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">
                        <?php echo h(t('cancel_policy_peak') ?? '繁忙期'); ?>
                    </p>
                    <div class="grid grid-cols-3 gap-2">
                        <div
                            class="text-center p-2 rounded-lg <?php echo ($cancel_info['is_peak'] && $cancel_info['rate'] == 50) ? 'bg-orange-100 ring-2 ring-orange-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_peak_7days') ?? '7日前'); ?></p>
                            <p class="font-bold text-brand-dark">50%</p>
                        </div>
                        <div
                            class="text-center p-2 rounded-lg <?php echo ($cancel_info['is_peak'] && $cancel_info['rate'] == 70) ? 'bg-orange-100 ring-2 ring-orange-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_peak_5days') ?? '5日前'); ?></p>
                            <p class="font-bold text-brand-dark">70%</p>
                        </div>
                        <div
                            class="text-center p-2 rounded-lg <?php echo ($cancel_info['is_peak'] && $cancel_info['rate'] == 100) ? 'bg-orange-100 ring-2 ring-orange-300' : 'bg-white'; ?>">
                            <p class="text-xs text-gray-500"><?php echo h(t('cancel_peak_3days') ?? '3日前～'); ?></p>
                            <p class="font-bold text-brand-dark">100%</p>
                        </div>
                    </div>
                    <p class="text-xs text-gray-500 mt-3">
                        <?php echo h(t('info_cancel_policy_except') ?? '（天災及びアクシデントによる場合は除きます）'); ?>
                    </p>
                </div>
            </div>

            <!-- アクションボタン -->
            <div
                class="bg-gray-50 px-8 py-6 border-t border-gray-100 flex flex-col md:flex-row justify-between items-center gap-4">
                <?php
                // 戻るリンクの生成
                $back_url = "confirm.php?booking_id=" . $booking_id;
                if ($token)
                    $back_url .= "&token=" . $token;
                elseif ($booking_number && $email)
                    $back_url .= "&booking_number=" . $booking_number . "&guest_email=" . $email;
                ?>
                <a href="<?php echo h($back_url); ?>"
                    class="btn-outline flex items-center gap-2 group border-gray-300 text-gray-500 hover:text-brand-dark hover:border-brand-dark px-6 py-3 rounded-full border transition-all">
                    <span class="material-icons group-hover:-translate-x-1 transition-transform">arrow_back</span>
                    <?php echo h(t('btn_back_to_booking') ?? '予約詳細に戻る'); ?>
                </a>

                <form action="cancel_booking.php" method="POST"
                    onsubmit="return confirm('<?php echo h(t('cancel_final_confirm') ?? '本当にキャンセルしますか？この操作は取り消せません。'); ?>');">
                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="booking_id" value="<?php echo h($booking_id); ?>">
                    <?php if ($token): ?>
                        <input type="hidden" name="token" value="<?php echo h($token); ?>">
                    <?php endif; ?>
                    <?php if ($booking_number): ?>
                        <input type="hidden" name="booking_number" value="<?php echo h($booking_number); ?>">
                    <?php endif; ?>
                    <?php if ($email): ?>
                        <input type="hidden" name="email" value="<?php echo h($email); ?>">
                    <?php endif; ?>
                    <button type="submit"
                        class="bg-brand-red text-white px-8 py-3 rounded-full font-bold shadow-lg hover:shadow-xl hover:-translate-y-0.5 transition-all flex items-center gap-2">
                        <span class="material-icons">cancel</span>
                        <?php if ($cancel_info['fee'] > 0): ?>
                            <?php echo h(t('btn_cancel_with_fee') ?? 'キャンセルする'); ?>
                            (¥<?php echo number_format($cancel_info['fee']); ?>)
                        <?php else: ?>
                            <?php echo h(t('btn_cancel_free') ?? '無料キャンセルする'); ?>
                        <?php endif; ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>