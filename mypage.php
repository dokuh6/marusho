<?php
require_once 'includes/init.php';

// ログインチェック
if (!isset($_SESSION['user'])) {
    $_SESSION['error_message'] = t('error_login_required') ?? "Please login to view this page.";
    header('Location: login.php');
    exit();
}

require_once 'includes/header.php';
$csrf_token = generate_csrf_token();

$user_id = $_SESSION['user']['id'];

// ユーザーの予約履歴を取得
try {
    $sql = "SELECT
                b.id,
                b.booking_number,
                b.check_in_date,
                b.check_out_date,
                b.total_price,
                b.status,
                r.name AS room_name,
                r.name_en AS room_name_en
            FROM bookings AS b
            JOIN booking_rooms AS br ON b.id = br.booking_id
            JOIN rooms AS r ON br.room_id = r.id
            WHERE b.user_id = :user_id
            ORDER BY b.check_in_date DESC";

    $stmt = $dbh->prepare($sql);
    $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
    $stmt->execute();
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Mypage DB error: " . $e->getMessage());
    $_SESSION['error_message'] = 'データの取得中にエラーが発生しました。';
    header('Location: index.php');
    exit();
}
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-6xl mx-auto pt-12 px-4 relative z-10">
        <!-- Welcome Header -->
        <div
            class="card-glass p-8 mb-8 flex flex-col md:flex-row justify-between items-start md:items-center gap-6 animate-fade-in-up">
            <div>
                <h2 class="text-3xl font-display font-bold text-brand-dark mb-2">
                    <?php echo h(t('mypage_title')); ?>
                </h2>
                <p class="text-gray-600 font-serif">
                    <?php echo h(t('mypage_welcome', $_SESSION['user']['name'])); ?>
                </p>
            </div>
            <a href="change_password.php" class="btn-outline flex items-center gap-2 text-sm">
                <span class="material-icons">lock</span>
                <?php echo h(t('btn_change_password') ?? 'Change Password'); ?>
            </a>
        </div>

        <?php
        if (isset($_SESSION['message'])) {
            echo '<div class="mb-6 p-4 rounded-lg bg-green-50 text-green-800 border-l-4 border-green-500 shadow-sm flex items-center gap-3 animate-fade-in-up"><span class="material-icons text-green-600">check_circle</span>' . h($_SESSION['message']) . '</div>';
            unset($_SESSION['message']);
        }
        if (isset($_SESSION['error_message'])) {
            echo '<div class="mb-6 p-4 rounded-lg bg-red-50 text-red-800 border-l-4 border-brand-red shadow-sm flex items-center gap-3 animate-fade-in-up"><span class="material-icons text-brand-red">error</span>' . h($_SESSION['error_message']) . '</div>';
            unset($_SESSION['error_message']);
        }

        // 統計情報の計算
        $total_bookings = count($bookings);
        $confirmed_count = count(array_filter($bookings, fn($b) => $b['status'] === 'confirmed'));
        $upcoming_bookings = array_filter($bookings, fn($b) => $b['status'] === 'confirmed' && strtotime($b['check_in_date']) >= strtotime('today'));
        ?>

        <!-- Stats Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-12 animate-fade-in-up" style="animation-delay: 0.1s;">
            <div
                class="bg-white/90 backdrop-blur rounded-xl p-6 shadow-lg border border-white/50 relative overflow-hidden group">
                <div class="absolute right-0 top-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity">
                    <span class="material-icons text-6xl text-brand-gold">calendar_month</span>
                </div>
                <div class="relative z-10">
                    <p class="text-sm font-bold text-gray-500 uppercase tracking-wider mb-1">
                        <?php echo h(t('stats_total') ?? 'Total Bookings'); ?>
                    </p>
                    <p class="text-4xl font-display font-bold text-brand-dark"><?php echo $total_bookings; ?></p>
                </div>
            </div>

            <div
                class="bg-gradient-to-br from-brand-dark to-gray-900 rounded-xl p-6 shadow-lg border border-gray-700 relative overflow-hidden group text-white">
                <div class="absolute right-0 top-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity">
                    <span class="material-icons text-6xl text-white">event_available</span>
                </div>
                <div class="relative z-10">
                    <p class="text-sm font-bold text-brand-gold uppercase tracking-wider mb-1">
                        <?php echo h(t('stats_upcoming') ?? 'Upcoming Stays'); ?>
                    </p>
                    <p class="text-4xl font-display font-bold"><?php echo count($upcoming_bookings); ?></p>
                </div>
            </div>

            <div
                class="bg-white/90 backdrop-blur rounded-xl p-6 shadow-lg border border-white/50 relative overflow-hidden group">
                <div class="absolute right-0 top-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity">
                    <span class="material-icons text-6xl text-brand-gold">verified</span>
                </div>
                <div class="relative z-10">
                    <p class="text-sm font-bold text-gray-500 uppercase tracking-wider mb-1">
                        <?php echo h(t('stats_confirmed') ?? 'Confirmed'); ?>
                    </p>
                    <p class="text-4xl font-display font-bold text-brand-dark"><?php echo $confirmed_count; ?></p>
                </div>
            </div>
        </div>

        <!-- Booking History -->
        <div class="card-glass p-8 animate-fade-in-up" style="animation-delay: 0.2s;">
            <h3 class="text-xl font-bold mb-8 text-brand-dark flex items-center gap-2 border-b border-gray-100 pb-4">
                <span class="material-icons text-brand-gold">history</span>
                <?php echo h(t('mypage_history_title')); ?>
            </h3>

            <?php if (empty($bookings)): ?>
                <div class="text-center py-16">
                    <div class="w-20 h-20 bg-brand-bg rounded-full flex items-center justify-center mx-auto mb-6">
                        <span class="material-icons text-4xl text-brand-gold/50">hotel</span>
                    </div>
                    <p class="text-gray-500 font-serif mb-6"><?php echo h(t('mypage_no_bookings')); ?></p>
                    <a href="rooms.php" class="btn-primary">
                        <?php echo h(t('btn_browse_rooms') ?? 'Browse Rooms'); ?>
                    </a>
                </div>
            <?php else: ?>
                <div class="space-y-6">
                    <?php foreach ($bookings as $booking): ?>
                        <?php
                        $is_upcoming = $booking['status'] === 'confirmed' && strtotime($booking['check_in_date']) >= strtotime('today');
                        $is_past = $booking['status'] === 'confirmed' && strtotime($booking['check_out_date']) < strtotime('today');

                        $status_styles = [
                            'confirmed' => [
                                'bg' => 'bg-green-50',
                                'text' => 'text-green-700',
                                'icon' => 'check_circle',
                                'label' => t('status_confirmed')
                            ],
                            'cancelled' => [
                                'bg' => 'bg-red-50',
                                'text' => 'text-brand-red',
                                'icon' => 'cancel',
                                'label' => t('status_cancelled')
                            ],
                            'pending' => [
                                'bg' => 'bg-yellow-50',
                                'text' => 'text-yellow-700',
                                'icon' => 'hourglass_empty',
                                'label' => t('status_pending')
                            ]
                        ];

                        $status_key = $booking['status'] ?? 'pending';
                        $style = $status_styles[$status_key] ?? $status_styles['pending'];

                        // Override for upcoming/past logic if confirmed
                        if ($booking['status'] === 'confirmed') {
                            if ($is_upcoming) {
                                $style = ['bg' => 'bg-brand-gold/10', 'text' => 'text-brand-dark', 'icon' => 'calendar_today', 'label' => t('status_upcoming')];
                            } elseif ($is_past) {
                                $style = ['bg' => 'bg-gray-100', 'text' => 'text-gray-500', 'icon' => 'history', 'label' => t('status_completed')];
                            } else {
                                $style = ['bg' => 'bg-blue-50', 'text' => 'text-blue-700', 'icon' => 'hotel', 'label' => t('status_staying')];
                            }
                        }
                        ?>

                        <div
                            class="bg-white rounded-xl p-6 shadow-sm border border-gray-100 transition-all hover:shadow-md hover:border-brand-gold/30 <?php echo $booking['status'] === 'cancelled' ? 'opacity-75 grayscale-[0.5]' : ''; ?>">
                            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                                <!-- Booking Info -->
                                <div class="flex-1">
                                    <div class="flex flex-wrap items-center gap-3 mb-2">
                                        <span
                                            class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider <?php echo $style['bg'] . ' ' . $style['text']; ?>">
                                            <i class="material-icons text-xs"><?php echo $style['icon']; ?></i>
                                            <?php echo h($style['label']); ?>
                                        </span>
                                        <span
                                            class="text-xs font-mono text-gray-400">#<?php echo h(!empty($booking['booking_number']) ? $booking['booking_number'] : $booking['id']); ?></span>
                                    </div>

                                    <h4 class="text-xl font-bold text-brand-dark mb-2">
                                        <?php echo h($current_lang === 'en' && !empty($booking['room_name_en']) ? $booking['room_name_en'] : $booking['room_name']); ?>
                                    </h4>

                                    <div class="flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-600">
                                        <span class="flex items-center gap-1">
                                            <span class="material-icons text-sm text-gray-400">login</span>
                                            <?php echo h(t('label_check_in_short')); ?> <span
                                                class="font-bold"><?php echo h($booking['check_in_date']); ?></span>
                                        </span>
                                        <span class="flex items-center gap-1">
                                            <span class="material-icons text-sm text-gray-400">logout</span>
                                            <?php echo h(t('label_check_out_short')); ?> <span
                                                class="font-bold"><?php echo h($booking['check_out_date']); ?></span>
                                        </span>
                                    </div>
                                </div>

                                <!-- Price & Actions -->
                                <div
                                    class="flex flex-col sm:flex-row items-start sm:items-center gap-6 border-t lg:border-t-0 lg:border-l border-gray-100 pt-4 lg:pt-0 lg:pl-6">
                                    <div class="text-right min-w-[100px]">
                                        <p class="text-xs text-gray-400 uppercase tracking-wider mb-1">
                                            <?php echo h(t('label_total')); ?>
                                        </p>
                                        <p class="text-2xl font-display font-bold text-brand-dark">
                                            ¥<?php echo h(number_format($booking['total_price'])); ?>
                                        </p>
                                    </div>

                                    <div class="flex gap-2">
                                        <?php if ($booking['status'] === 'confirmed' && $is_upcoming): ?>
                                            <a href="edit_booking.php?booking_id=<?php echo h($booking['id']); ?>"
                                                class="btn-outline px-4 py-2 text-sm flex items-center gap-1">
                                                <i class="material-icons text-sm">edit</i>
                                                <?php echo h(t('action_modify')); ?>
                                            </a>

                                            <button onclick="openCancelModal(<?php echo h($booking['id']); ?>)"
                                                class="btn-outline px-4 py-2 text-sm flex items-center gap-1 text-brand-red border-brand-red/30 hover:bg-brand-red/5">
                                                <i class="material-icons text-sm">cancel</i> <?php echo h(t('action_cancel')); ?>
                                            </button>
                                        <?php elseif ($booking['status'] === 'confirmed'): ?>
                                            <a href="confirm.php?booking_id=<?php echo h($booking['id']); ?>"
                                                class="btn-outline px-4 py-2 text-sm flex items-center gap-1">
                                                <i class="material-icons text-sm">visibility</i>
                                                <?php echo h(t('btn_details')); ?>
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Cancel Modal (Reusable) -->
<div id="cancel-modal"
    class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4">
    <div class="bg-white rounded-xl shadow-2xl max-w-sm w-full p-8 animate-fade-in-up">
        <div class="text-center mb-6">
            <span class="material-icons text-brand-red text-5xl mb-4">warning_amber</span>
            <h3 class="text-xl font-bold text-brand-dark mb-2">
                <?php echo h(t('cancel_confirm_title')); ?>
            </h3>
            <p class="text-gray-500 text-sm"><?php echo h(t('cancel_confirm_text')); ?></p>
        </div>

        <form action="cancel_booking.php" method="POST" class="flex flex-col gap-3">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="booking_id" id="modal-booking-id" value="">

            <button type="submit"
                class="w-full bg-brand-red text-white font-bold py-3 rounded hover:bg-red-700 transition">
                <?php echo h(t('btn_yes_cancel')); ?>
            </button>
            <button type="button" onclick="closeCancelModal()"
                class="w-full bg-gray-100 text-gray-700 font-bold py-3 rounded hover:bg-gray-200 transition">
                <?php echo h(t('btn_no_keep')); ?>
            </button>
        </form>
    </div>
</div>

<script>
    function openCancelModal(bookingId) {
        document.getElementById('modal-booking-id').value = bookingId;
        document.getElementById('cancel-modal').classList.remove('hidden');
    }

    function closeCancelModal() {
        document.getElementById('cancel-modal').classList.add('hidden');
    }
</script>

<?php require_once 'includes/footer.php'; ?>