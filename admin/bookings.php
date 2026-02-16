<?php
require_once 'admin_check.php';

// --- POST Actions (State Modification) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 清掃スタッフは清掃ステータスのみ変更可能
    $action = $_POST['action'] ?? '';
    if ($action === 'update_checkin' && isset($_POST['checkin_status'])) {
        $cleaning_statuses = ['needs_cleaning', 'cleaning', 'cleaned'];
        if (in_array($_POST['checkin_status'], $cleaning_statuses)) {
            // 清掃スタッフでも清掃ステータスは変更可能
            require_permission([ROLE_MANAGER, ROLE_STAFF, ROLE_CLEANER]);
        } else {
            require_permission([ROLE_MANAGER, ROLE_STAFF]);
        }
    } else {
        require_permission([ROLE_MANAGER, ROLE_STAFF]);
    }
    validate_csrf_token();

    $booking_id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);

    if ($booking_id && isset($_POST['action'])) {
        try {
            if ($_POST['action'] === 'update_payment') {
                $status = $_POST['payment_status'] === 'paid' ? 'paid' : 'unpaid';
                $sql = "UPDATE bookings SET payment_status = :status WHERE id = :id";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':status' => $status, ':id' => $booking_id]);
                $_SESSION['message'] = "予約ID {$booking_id} の支払ステータスを更新しました。";

                log_admin_action($dbh, $_SESSION['user']['id'], 'update_payment_status', [
                    'booking_id' => $booking_id,
                    'status' => $status
                ]);
            } elseif ($_POST['action'] === 'update_checkin') {
                // 許可されたステータス値のホワイトリスト
                $allowed_statuses = ['waiting', 'checked_in', 'checked_out', 'needs_cleaning', 'cleaning', 'cleaned'];
                $status = in_array($_POST['checkin_status'], $allowed_statuses) ? $_POST['checkin_status'] : 'waiting';
                $sql = "UPDATE bookings SET checkin_status = :status WHERE id = :id";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':status' => $status, ':id' => $booking_id]);
                $_SESSION['message'] = "予約ID {$booking_id} のステータスを更新しました。";

                log_admin_action($dbh, $_SESSION['user']['id'], 'update_checkin_status', [
                    'booking_id' => $booking_id,
                    'status' => $status
                ]);
            }
            // Add redirect to prevent resubmission
            header("Location: bookings.php?tab=" . (filter_input(INPUT_GET, 'tab') ?? 'future'));
            exit;

        } catch (PDOException $e) {
            $error = "更新エラー: " . h($e->getMessage());
        }
    }
}

// --- キャンセル操作（POST + CSRF検証） ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cancel_booking') {
    require_permission([ROLE_MANAGER, ROLE_STAFF]);
    validate_csrf_token();
    $booking_id_to_cancel = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $redirect_tab = filter_input(INPUT_POST, 'tab') ?? 'future';
    if ($booking_id_to_cancel) {
        try {
            // 予約情報を取得（通知用）
            $stmt_booking = $dbh->prepare("SELECT guest_name, check_in_date, check_out_date FROM bookings WHERE id = :id");
            $stmt_booking->execute([':id' => $booking_id_to_cancel]);
            $booking_info = $stmt_booking->fetch(PDO::FETCH_ASSOC);

            $sql = "UPDATE bookings SET status = 'cancelled' WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([':id' => $booking_id_to_cancel]);
            $_SESSION['message'] = "予約ID {$booking_id_to_cancel} をキャンセルしました。";
            log_admin_action($dbh, $_SESSION['user']['id'], 'cancel_booking', ['booking_id' => $booking_id_to_cancel]);

            // === LINE通知送信 ===
            try {
                $stmt_notify = $dbh->query("SELECT setting_value FROM site_settings WHERE setting_key = 'notify_line'");
                $notify_line = $stmt_notify->fetchColumn();

                if ($notify_line == '1' && $booking_info) {
                    require_once '../includes/line_messaging.php';
                    $message = "❌ 予約キャンセル（管理者）\n";
                    $message .= "━━━━━━━━━━━━━━\n";
                    $message .= "👤 お客様名: " . $booking_info['guest_name'] . "\n";
                    $message .= "📅 チェックイン: " . $booking_info['check_in_date'] . "\n";
                    $message .= "📅 チェックアウト: " . $booking_info['check_out_date'] . "\n";
                    $message .= "━━━━━━━━━━━━━━\n";
                    $message .= "管理者が予約をキャンセルしました。";

                    sendLineMessage($dbh, $message);
                }
            } catch (Exception $e) {
                error_log("LINE notification failed in admin cancel: " . $e->getMessage());
            }

            header("Location: bookings.php?tab=" . urlencode($redirect_tab));
            exit;
        } catch (PDOException $e) {
            $error = "キャンセルエラー: " . h($e->getMessage());
        }
    }
}

// --- Display Logic ---
$message = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

// Filters
$tab = $_GET['tab'] ?? 'future';
$keyword = $_GET['keyword'] ?? '';

// Base Query
$sql = "SELECT
            b.id,
            COALESCE(u.name, b.guest_name) AS customer_name,
            -- u.name_en removed as it does not exist
            r.name AS room_name,
            b.check_in_date,
            b.check_out_date,
            b.check_in_time,
            b.check_out_time,
            b.num_guests,
            b.num_children,
            b.num_children,
            b.has_pet,
            b.notes,
            b.total_price,
            b.status,
            b.payment_status,
            b.checkin_status
        FROM bookings AS b
        LEFT JOIN users AS u ON b.user_id = u.id
        JOIN booking_rooms AS br ON b.id = br.booking_id
        JOIN rooms AS r ON br.room_id = r.id
        WHERE 1=1";

$params = [];
$today = date('Y-m-d');

// Tab Filters
switch ($tab) {
    case 'checked_in':
        // 滞在中（チェックイン済み、まだチェックアウトしていない）
        $sql .= " AND b.checkin_status = 'checked_in' AND b.status = 'confirmed'";
        break;
    case 'checked_out':
        // チェックアウト済み（清掃待ち含む）
        $sql .= " AND b.checkin_status IN ('checked_out', 'needs_cleaning') AND b.status = 'confirmed'";
        break;
    case 'cleaning':
        // 清掃管理タブ: 清掃待ち、清掃中のみ表示（清掃完了は履歴へ）
        $sql .= " AND b.checkin_status IN ('needs_cleaning', 'cleaning') AND b.status = 'confirmed'";
        break;
    case 'cancelled':
        $sql .= " AND b.status = 'cancelled'";
        break;
    case 'history':
        // 過去の予約: 清掃完了済み、またはcheck_out_date < 今日
        $sql .= " AND (b.checkin_status = 'cleaned' OR b.check_out_date < :today)";
        $params[':today'] = $today;
        break;
    case 'future':
    default:
        // 今後の予約: 到着待ち、まだチェックインしていない
        $sql .= " AND b.check_in_date >= :today AND b.status = 'confirmed' AND b.checkin_status = 'waiting'";
        $params[':today'] = $today;
        break;
}

if ($keyword) {
    $sql .= " AND (b.guest_name LIKE :keyword OR u.name LIKE :keyword)";
    $params[':keyword'] = '%' . $keyword . '%';
}

$sql .= " ORDER BY b.check_in_date ASC, b.check_in_time ASC";

try {
    $stmt = $dbh->prepare($sql);
    $stmt->execute($params);
    $bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "データ取得エラー: " . h($e->getMessage());
    $bookings = [];
}

// Grouping by Date
$grouped_bookings = [];
foreach ($bookings as $b) {
    $date = $b['check_in_date'];
    if (!isset($grouped_bookings[$date])) {
        $grouped_bookings[$date] = [];
    }
    $grouped_bookings[$date][] = $b;
}

// Helper for date formatting
function format_date_header($date_str)
{
    $date = new DateTime($date_str);
    $today = new DateTime();
    $tomorrow = new DateTime('+1 day');

    $prefix = '';
    $diff = $today->diff($date)->format("%r%a");

    if ($diff == 0)
        $prefix = '今日 - ';
    elseif ($diff == 1)
        $prefix = '明日 - ';

    return $prefix . $date->format('n月j日');
}

require_once 'admin_header.php';
?>

<!-- Add custom styles for the floating action button or specific overrides -->
<!-- Custom styles removed to use full width -->

<div class="w-full">

    <!-- Search Bar -->
    <div class="relative mb-6">
        <form method="GET" action="bookings.php">
            <input type="hidden" name="tab" value="<?php echo h($tab); ?>">
            <input
                class="w-full pl-10 pr-4 py-3 bg-white dark:bg-surface-dark border border-gray-200 dark:border-border-dark rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent shadow-sm placeholder-gray-400 dark:placeholder-gray-500"
                placeholder="ゲスト名または予約IDで検索" type="text" name="keyword" value="<?php echo h($keyword); ?>" />
            <button type="submit"
                class="material-icons absolute left-3 top-3 text-gray-400 bg-transparent border-none cursor-pointer">search</button>
        </form>
    </div>

    <!-- Tabs/Chips -->
    <div class="flex gap-3 overflow-x-auto hide-scrollbar mb-6 pb-1">
        <?php
        $tabs = [
            'future' => '今後の予約',
            'checked_in' => '滞在中',
            'checked_out' => 'チェックアウト済',
            'cleaning' => '清掃管理',
            'cancelled' => 'キャンセル',
            'history' => '過去の履歴'
        ];

        foreach ($tabs as $key => $label):
            $isActive = ($tab === $key);
            $baseClass = "flex-shrink-0 px-4 py-1.5 text-sm font-medium rounded-full shadow-sm transition-colors whitespace-nowrap";
            $activeClass = "bg-primary text-white";
            $inactiveClass = "bg-white dark:bg-surface-dark border border-gray-200 dark:border-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800";
            $class = $isActive ? "$baseClass $activeClass" : "$baseClass $inactiveClass";
            ?>
            <a href="?tab=<?php echo $key; ?>&keyword=<?php echo h($keyword); ?>" class="<?php echo $class; ?>">
                <?php echo $label; ?>
            </a>
        <?php endforeach; ?>

        <!-- CSV Export Button -->
        <?php if ($_SESSION['user']['role'] != ROLE_CLEANER): ?>
            <button type="button" onclick="openExportModal()"
                class="flex-shrink-0 px-4 py-1.5 text-sm font-medium rounded-full shadow-sm transition-colors whitespace-nowrap bg-green-600 text-white hover:bg-green-700 flex items-center gap-1">
                <span class="material-icons text-sm">download</span>
                CSV
            </button>
        <?php endif; ?>
    </div>

    <!-- CSV Export Modal -->
    <div id="exportModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center p-4">
        <div class="bg-white dark:bg-surface-dark rounded-xl shadow-xl max-w-md w-full p-6">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-lg font-bold text-gray-800 dark:text-white">CSVエクスポート</h3>
                <button type="button" onclick="closeExportModal()" class="text-gray-400 hover:text-gray-600">
                    <span class="material-icons">close</span>
                </button>
            </div>

            <form id="exportForm" action="export_csv.php" method="GET" target="_blank">
                <!-- Report Type -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">レポートタイプ</label>
                    <select name="type"
                        class="w-full border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200">
                        <option value="bookings">予約一覧</option>
                        <option value="monthly_report">月別売上レポート</option>
                        <option value="room_report">部屋別売上レポート</option>
                    </select>
                </div>

                <!-- Date Range -->
                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">開始日</label>
                        <input type="date" name="date_from" value="<?php echo date('Y-m-01'); ?>"
                            class="w-full border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">終了日</label>
                        <input type="date" name="date_to" value="<?php echo date('Y-m-t'); ?>"
                            class="w-full border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-800 text-gray-800 dark:text-gray-200">
                    </div>
                </div>

                <!-- Status Filter (only for bookings) -->
                <div id="statusFilters" class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">ステータスフィルター</label>
                    <div class="grid grid-cols-2 gap-4">
                        <select name="status"
                            class="border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-800 text-sm">
                            <option value="">全ステータス</option>
                            <option value="confirmed">確定</option>
                            <option value="cancelled">キャンセル</option>
                        </select>
                        <select name="payment_status"
                            class="border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-800 text-sm">
                            <option value="">全支払状況</option>
                            <option value="paid">支払済</option>
                            <option value="unpaid">未払い</option>
                        </select>
                    </div>
                </div>

                <div class="flex gap-3 mt-6">
                    <button type="button" onclick="closeExportModal()"
                        class="flex-1 px-4 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-800 font-medium">
                        キャンセル
                    </button>
                    <button type="submit"
                        class="flex-1 px-4 py-2 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium flex items-center justify-center gap-2">
                        <span class="material-icons text-sm">download</span>
                        ダウンロード
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openExportModal() {
            document.getElementById('exportModal').classList.remove('hidden');
        }
        function closeExportModal() {
            document.getElementById('exportModal').classList.add('hidden');
        }
        // レポートタイプ変更時にステータスフィルターの表示/非表示を切り替え
        document.querySelector('select[name="type"]').addEventListener('change', function () {
            document.getElementById('statusFilters').style.display = this.value === 'bookings' ? 'block' : 'none';
        });
        // モーダル外クリックで閉じる
        document.getElementById('exportModal').addEventListener('click', function (e) {
            if (e.target === this) closeExportModal();
        });
    </script>


    <!-- Messages -->
    <?php if ($message): ?>
        <div class="mb-4 p-4 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 rounded-lg">
            <?php echo h($message); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($error) && $error): ?>
        <div class="mb-4 p-4 bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400 rounded-lg">
            <?php echo h($error); ?>
        </div>
    <?php endif; ?>

    <!-- Booking Content -->
    <div class="space-y-4">
        <?php if (empty($grouped_bookings)): ?>
            <div class="text-center py-10 text-gray-500">
                表示する予約はありません。
            </div>
        <?php else: ?>
            <?php foreach ($grouped_bookings as $date => $day_bookings): ?>
                <div class="text-xs font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mb-2 mt-6">
                    <?php echo h(format_date_header($date)); ?>
                </div>

                <?php foreach ($day_bookings as $booking): ?>
                    <div
                        class="bg-white dark:bg-surface-dark rounded-xl p-5 shadow-soft border border-transparent dark:border-border-dark mb-4">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <h3 class="font-bold text-lg text-gray-800 dark:text-white">
                                    <?php echo h($booking['customer_name']); ?>
                                </h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    <?php
                                    // Show ID since we don't have English name
                                    echo 'ID: ' . h($booking['id']);
                                    ?>
                                </p>
                            </div>

                            <!-- Status Badge -->
                            <?php
                            $badgeClass = 'bg-gray-100 text-gray-600';
                            $statusText = $booking['status']; // Default
                
                            if ($booking['status'] === 'cancelled') {
                                $badgeClass = 'bg-red-100 text-red-700';
                                $statusText = 'キャンセル';
                            } elseif ($booking['payment_status'] === 'unpaid' && $booking['checkin_status'] === 'waiting') {
                                $badgeClass = 'bg-yellow-100 text-yellow-800'; // 未払いかつ未チェックイン
                                $statusText = '未払い';
                            } elseif ($booking['checkin_status'] === 'checked_in') {
                                $badgeClass = 'bg-blue-100 text-blue-700';
                                $statusText = '滞在中';
                            } elseif ($booking['checkin_status'] === 'checked_out') {
                                $badgeClass = 'bg-purple-100 text-purple-700';
                                $statusText = 'チェックアウト済';
                            } elseif ($booking['checkin_status'] === 'needs_cleaning') {
                                $badgeClass = 'bg-orange-100 text-orange-700';
                                $statusText = '清掃待ち';
                            } elseif ($booking['checkin_status'] === 'cleaning') {
                                $badgeClass = 'bg-amber-100 text-amber-700';
                                $statusText = '清掃中';
                            } elseif ($booking['checkin_status'] === 'cleaned') {
                                $badgeClass = 'bg-emerald-100 text-emerald-700';
                                $statusText = '清掃完了';
                            } elseif ($booking['checkin_status'] === 'waiting') {
                                $badgeClass = 'bg-green-100 text-green-700';
                                $statusText = '到着待ち';
                            }
                            ?>
                            <div class="flex flex-col items-end gap-1">
                                <span class="<?php echo $badgeClass; ?> text-xs px-2 py-1 rounded font-medium">
                                    <?php echo h($statusText); ?>
                                </span>

                                <!-- Payment Toggle Form -->

                            </div>
                        </div>

                        <!-- Details Grid -->
                        <div class="flex items-center gap-4 text-sm text-gray-600 dark:text-gray-300 mb-4 flex-wrap">
                            <div class="flex items-center gap-1">
                                <span class="material-icons text-gray-400 text-base">calendar_today</span>
                                <span><?php echo date('n/j', strtotime($booking['check_in_date'])); ?> -
                                    <?php echo date('n/j', strtotime($booking['check_out_date'])); ?></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="material-icons text-gray-400 text-base">person</span>
                                <span><?php echo h($booking['num_guests']); ?>名<?php if ($booking['has_pet'])
                                       echo ' <span class="text-xs bg-orange-100 text-orange-800 px-1 rounded">ペット</span>'; ?></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="material-icons text-gray-400 text-base">bed</span>
                                <span><?php echo h($booking['room_name']); ?></span>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="material-icons text-gray-400 text-base">payments</span>
                                <span>¥<?php echo number_format($booking['total_price']); ?></span>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex gap-3">
                            <?php if ($_SESSION['user']['role'] != ROLE_CLEANER): ?>
                                <?php if ($booking['status'] !== 'cancelled'): ?>

                                    <!-- Payment Status Button -->
                                    <form method="POST" class="flex-1">
                                        <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                        <input type="hidden" name="action" value="update_payment">
                                        <input type="hidden" name="payment_status"
                                            value="<?php echo $booking['payment_status'] === 'paid' ? 'unpaid' : 'paid'; ?>">

                                        <?php if ($booking['payment_status'] === 'unpaid'): ?>
                                            <button type="submit"
                                                class="w-full bg-white dark:bg-transparent border border-primary text-primary font-bold py-2.5 rounded-lg text-sm transition hover:bg-gray-50 dark:hover:bg-primary/10 shadow-sm">
                                                支払済にする
                                            </button>
                                        <?php else: ?>
                                            <button type="submit"
                                                class="w-full bg-white dark:bg-transparent border border-gray-200 dark:border-gray-600 text-gray-400 dark:text-gray-500 font-bold py-2.5 rounded-lg text-sm transition hover:bg-gray-50 dark:hover:bg-gray-800 shadow-sm">
                                                未払いに戻す
                                            </button>
                                        <?php endif; ?>
                                    </form>

                                    <!-- Primary Action -->
                                    <?php if ($booking['checkin_status'] === 'waiting'): ?>
                                        <form method="POST" class="flex-1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="action" value="update_checkin">
                                            <input type="hidden" name="checkin_status" value="checked_in">
                                            <button type="submit"
                                                class="w-full bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm">
                                                チェックイン
                                            </button>
                                        </form>
                                    <?php elseif ($booking['checkin_status'] === 'checked_in'): ?>
                                        <form method="POST" class="flex-1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="action" value="update_checkin">
                                            <input type="hidden" name="checkin_status" value="checked_out">
                                            <button type="submit"
                                                class="w-full bg-purple-600 hover:bg-purple-700 text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm">
                                                チェックアウト
                                            </button>
                                        </form>
                                    <?php elseif ($booking['checkin_status'] === 'checked_out'): ?>
                                        <form method="POST" class="flex-1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="action" value="update_checkin">
                                            <input type="hidden" name="checkin_status" value="needs_cleaning">
                                            <button type="submit"
                                                class="w-full bg-orange-500 hover:bg-orange-600 text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm">
                                                清掃依頼
                                            </button>
                                        </form>
                                    <?php elseif ($booking['checkin_status'] === 'needs_cleaning'): ?>
                                        <form method="POST" class="flex-1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="action" value="update_checkin">
                                            <input type="hidden" name="checkin_status" value="cleaning">
                                            <button type="submit"
                                                class="w-full bg-amber-500 hover:bg-amber-600 text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm">
                                                清掃開始
                                            </button>
                                        </form>
                                    <?php elseif ($booking['checkin_status'] === 'cleaning'): ?>
                                        <form method="POST" class="flex-1">
                                            <input type="hidden" name="booking_id" value="<?php echo $booking['id']; ?>">
                                            <input type="hidden" name="action" value="update_checkin">
                                            <input type="hidden" name="checkin_status" value="cleaned">
                                            <button type="submit"
                                                class="w-full bg-emerald-500 hover:bg-emerald-600 text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm">
                                                清掃完了
                                            </button>
                                        </form>
                                    <?php elseif ($booking['checkin_status'] === 'cleaned'): ?>
                                        <span
                                            class="flex-1 bg-emerald-100 text-emerald-700 font-bold py-2.5 rounded-lg text-sm text-center block">
                                            ✓ 清掃完了
                                        </span>
                                    <?php else: ?>
                                        <!-- Fallback -->
                                        <a href="edit_booking.php?id=<?php echo $booking['id']; ?>"
                                            class="flex-1 bg-primary text-white font-bold py-2.5 rounded-lg text-sm transition shadow-sm text-center block">
                                            詳細
                                        </a>
                                    <?php endif; ?>

                                    <!-- Secondary Action (Review/Edit) -->
                                    <a href="edit_booking.php?id=<?php echo $booking['id']; ?>"
                                        class="px-3 border border-gray-200 dark:border-gray-600 rounded-lg text-gray-500 dark:text-gray-400 hover:bg-gray-50 dark:hover:bg-gray-800 flex items-center justify-center text-decoration-none">
                                        <span class="material-icons text-lg">more_horiz</span>
                                    </a>

                                <?php else: ?>
                                    <a href="edit_booking.php?id=<?php echo $booking['id']; ?>"
                                        class="flex-1 bg-gray-100 dark:bg-gray-800 text-gray-500 dark:text-gray-400 font-bold py-2.5 rounded-lg text-sm transition text-center block">
                                        キャンセル済
                                    </a>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-xs text-gray-400">閲覧のみ</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php
// Form Token Injection for the dynamic forms above if needed, 
// though we are generating forms inside the loop directly.
// We need to inject the token into the forms we just created.
?>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var token = "<?php echo h(generate_csrf_token()); ?>";
        var forms = document.querySelectorAll('form[method="POST"]');
        forms.forEach(function (form) {
            if (!form.querySelector('input[name="csrf_token"]')) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'csrf_token';
                input.value = token;
                form.appendChild(input);
            }
        });
    });
</script>

<!-- Add New Booking Float Button (Optional, but useful) -->
<?php if ($_SESSION['user']['role'] != ROLE_CLEANER): ?>
    <a href="add_booking.php"
        class="fixed bottom-24 right-6 bg-primary text-white p-4 rounded-full shadow-lg hover:bg-opacity-90 transition z-40 flex items-center justify-center">
        <span class="material-icons">add</span>
    </a>
<?php endif; ?>

<?php require_once 'admin_footer.php'; ?>