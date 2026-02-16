<?php
require_once 'admin_check.php';
require_once '../includes/config.php'; // 料金定数などのため

// Manager and Staff Only
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: bookings.php');
    exit();
}

// --- 更新処理 (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    $guest_name = filter_input(INPUT_POST, 'guest_name');
    $guest_email = filter_input(INPUT_POST, 'guest_email', FILTER_VALIDATE_EMAIL);
    $guest_phone = filter_input(INPUT_POST, 'guest_phone'); // Phone number input
    $check_in_date = filter_input(INPUT_POST, 'check_in_date');
    $check_out_date = filter_input(INPUT_POST, 'check_out_date');
    $num_guests = filter_input(INPUT_POST, 'num_guests', FILTER_VALIDATE_INT);
    $num_children = filter_input(INPUT_POST, 'num_children', FILTER_VALIDATE_INT) ?? 0;
    $check_in_time = filter_input(INPUT_POST, 'check_in_time');
    $check_out_time = filter_input(INPUT_POST, 'check_out_time');
    $notes = filter_input(INPUT_POST, 'notes');
    $status = filter_input(INPUT_POST, 'status');
    $checkin_status = filter_input(INPUT_POST, 'checkin_status');
    $payment_status = filter_input(INPUT_POST, 'payment_status'); // Add payment_status
    $has_pet = filter_input(INPUT_POST, 'has_pet') ? 1 : 0;
    $total_price = filter_input(INPUT_POST, 'total_price', FILTER_VALIDATE_INT);

    if ($guest_name && $check_in_date && $check_out_date && $num_guests && $status && $total_price) {
        if (strtotime($check_in_date) >= strtotime($check_out_date)) {
            $error = t('error_checkout_after_checkin');
        } else {
            try {
                // 重複チェック (自分自身 $id は除外)
                // まず、この予約が紐づいている部屋IDを取得
                $stmt_room = $dbh->prepare("SELECT room_id FROM booking_rooms WHERE booking_id = :id");
                $stmt_room->execute([':id' => $id]);
                $room_row = $stmt_room->fetch(PDO::FETCH_ASSOC);

                if ($room_row) {
                    $room_id = $room_row['room_id'];
                    $sql_check = "SELECT b.id FROM bookings b
                                  JOIN booking_rooms br ON b.id = br.booking_id
                                  WHERE br.room_id = :room_id
                                  AND b.status = 'confirmed'
                                  AND b.id != :current_id
                                  AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)";
                    $stmt_check = $dbh->prepare($sql_check);
                    $stmt_check->execute([
                        ':room_id' => $room_id,
                        ':current_id' => $id,
                        ':check_in_date' => $check_in_date,
                        ':check_out_date' => $check_out_date
                    ]);

                    if ($stmt_check->fetch()) {
                        throw new Exception(t('book_error_taken'));
                    }
                }

                $sql = "UPDATE bookings SET
                            guest_name = :guest_name,
                            guest_email = :guest_email,
                            guest_phone = :guest_phone,
                            check_in_date = :check_in_date,
                            check_out_date = :check_out_date,
                            num_guests = :num_guests,
                            num_children = :num_children,
                            check_in_time = :check_in_time,
                            check_out_time = :check_out_time,
                            notes = :notes,
                            total_price = :total_price,
                            status = :status,
                            checkin_status = :checkin_status,
                            payment_status = :payment_status,
                            has_pet = :has_pet
                        WHERE id = :id";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([
                    ':guest_name' => $guest_name,
                    ':guest_email' => $guest_email ? $guest_email : '',
                    ':guest_phone' => $guest_phone ? $guest_phone : '', // Bind phone
                    ':check_in_date' => $check_in_date,
                    ':check_out_date' => $check_out_date,
                    ':num_guests' => $num_guests,
                    ':num_children' => $num_children,
                    ':check_in_time' => $check_in_time,
                    ':check_out_time' => $check_out_time,
                    ':notes' => $notes,
                    ':total_price' => $total_price,
                    ':status' => $status,
                    ':checkin_status' => $checkin_status,
                    ':payment_status' => $payment_status,
                    ':has_pet' => $has_pet,
                    ':id' => $id
                ]);

                log_admin_action($dbh, $_SESSION['user']['id'], 'update_booking', ['booking_id' => $id]);

                // メール送信
                require_once '../includes/functions.php';
                send_booking_modification_email($id, $dbh);

                // === LINE通知送信 ===
                try {
                    $stmt_notify = $dbh->query("SELECT setting_value FROM site_settings WHERE setting_key = 'notify_line'");
                    $notify_line = $stmt_notify->fetchColumn();
                    
                    if ($notify_line == '1') {
                        require_once '../includes/line_messaging.php';
                        $message = "✏️ 予約変更\n";
                        $message .= "━━━━━━━━━━━━━━\n";
                        $message .= "👤 お客様名: {$guest_name}\n";
                        $message .= "📅 チェックイン: {$check_in_date}\n";
                        $message .= "📅 チェックアウト: {$check_out_date}\n";
                        $message .= "👥 人数: {$num_guests}名\n";
                        $message .= "💰 合計金額: ¥" . number_format($total_price) . "\n";
                        $message .= "━━━━━━━━━━━━━━\n";
                        $message .= "管理者が予約を変更しました。";
                        
                        sendLineMessage($dbh, $message);
                    }
                } catch (Exception $e) {
                    error_log("LINE notification failed in edit_booking: " . $e->getMessage());
                }

                $_SESSION['message'] = t('admin_update_success');
                header('Location: bookings.php');
                exit();
            } catch (PDOException $e) {
                // guest_phoneカラムがない場合のエラーハンドリングなどを考慮
                $error = t('admin_update_fail', h($e->getMessage()));
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    } else {
        $error = t('admin_input_error');
    }
}

// --- データ表示 (GET) ---
try {
    // 編集対象の予約情報を取得 (User情報も結合して、電話番号がない場合のフォールバックに使用)
    $sql = "SELECT b.*, u.phone as user_phone, u.name as user_name, u.email as user_email
            FROM bookings b
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.id = :id";
    $stmt = $dbh->prepare($sql);
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$booking) {
        header('Location: bookings.php');
        exit();
    }

    // 宿泊者名簿の取得
    $stmt_guests = $dbh->prepare("SELECT * FROM booking_guests WHERE booking_id = :id");
    $stmt_guests->execute([':id' => $id]);
    $booking_guests = $stmt_guests->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Edit booking error: " . $e->getMessage());
    $_SESSION['error'] = 'データの取得中にエラーが発生しました。';
    header('Location: bookings.php');
    exit();
}

$csrf_token = generate_csrf_token();
require_once 'admin_header.php';
?>
<!-- Tailwind Layout -->
<div class="max-w-4xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?php echo h(t('admin_bookings_title')); ?>
            <span
                class="bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 text-sm py-1 px-3 rounded-full ml-2">ID:
                <?php echo h($id); ?></span>
        </h2>
        <a href="bookings.php"
            class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> <?php echo h(t('admin_cancel')); ?>
        </a>
    </div>

    <?php if (isset($error)): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
        <form action="edit_booking.php?id=<?php echo h($id); ?>" method="POST" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

            <!-- Guest Info -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                <div class="md:col-span-2">
                    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-2">ゲスト情報</h3>
                </div>
                <div>
                    <label for="guest_name"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_name')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="guest_name" name="guest_name"
                        value="<?php echo h($booking['guest_name'] ?: ($booking['user_name'] ?? '')); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="guest_phone"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_tel')); ?></label>
                    <input type="tel" id="guest_phone" name="guest_phone"
                        value="<?php echo h($booking['guest_phone'] ?? ($booking['user_phone'] ?? '')); ?>"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div class="md:col-span-2">
                    <label for="guest_email"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_email')); ?></label>
                    <input type="email" id="guest_email" name="guest_email"
                        value="<?php echo h($booking['guest_email'] ?: ($booking['user_email'] ?? '')); ?>"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <!-- Booking Guests Registry -->
            <div class="pb-6 border-b border-gray-100 dark:border-gray-700">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200">宿泊者名簿 (法令対応)</h3>
                    <a href="../guest_register.php?token=<?php echo h($booking['booking_token']); ?>" target="_blank"
                        class="text-sm bg-blue-50 text-blue-600 px-3 py-1 rounded hover:bg-blue-100 transition flex items-center gap-1">
                        <span class="material-icons text-sm">open_in_new</span> 入力画面（客用）を開く
                    </a>
                </div>

                <?php if (empty($booking_guests)): ?>
                    <p class="text-gray-500 text-sm italic py-2">名簿の登録はありません。</p>
                <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                            <thead class="bg-gray-50 dark:bg-gray-800">
                                <tr>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        氏名</th>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        住所</th>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        住所</th>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        職業</th>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        国籍</th>
                                    <th scope="col"
                                        class="px-3 py-2 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                        パスポート</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                                <?php foreach ($booking_guests as $bg): ?>
                                    <tr>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-900 dark:text-white">
                                            <?php echo h($bg['name']); ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300">
                                            <?php echo h($bg['address']); ?>
                                        </td>
                                        <td class="px-3 py-2 whitespace-nowrap text-sm text-gray-500 dark:text-gray-300">
                                            <?php echo h($bg['occupation']); ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Booking Details -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pb-6 border-b border-gray-100 dark:border-gray-700">
                <div class="md:col-span-2">
                    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-2">宿泊詳細</h3>
                </div>

                <div>
                    <label for="check_in_date"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('booking_info_check_in')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="date" id="check_in_date" name="check_in_date"
                        value="<?php echo h($booking['check_in_date']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="check_out_date"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('booking_info_check_out')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="date" id="check_out_date" name="check_out_date"
                        value="<?php echo h($booking['check_out_date']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>

                <div>
                    <label for="num_guests"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_num_guests')); ?>
                        (<?php echo h(t('pricing_adult')); ?>) <span class="text-red-500">*</span></label>
                    <input type="number" id="num_guests" name="num_guests" min="1"
                        value="<?php echo h($booking['num_guests']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="num_children"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_children')); ?>
                        (<?php echo h(t('pricing_child')); ?>)</label>
                    <input type="number" id="num_children" name="num_children" min="0"
                        value="<?php echo h($booking['num_children']); ?>"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>

                <!-- ペット同伴 -->
                <div class="md:col-span-2">
                    <div class="flex items-center gap-3 py-2">
                        <input type="checkbox" id="has_pet" name="has_pet" value="1"
                            <?php echo (!empty($booking['has_pet'])) ? 'checked' : ''; ?>
                            class="w-5 h-5 text-primary bg-gray-100 border-gray-300 rounded focus:ring-primary focus:ring-2 dark:bg-gray-700 dark:border-gray-600">
                        <label for="has_pet"
                            class="text-sm font-medium text-gray-700 dark:text-gray-300 flex items-center gap-2">
                            <span class="material-icons text-base text-amber-500">pets</span>
                            ペット同伴
                            <span
                                class="text-gray-500 text-xs">(+¥<?php echo number_format(defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000); ?>/泊)</span>
                        </label>
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label for="total_price"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_total_price')); ?>
                        <span class="text-red-500">*</span></label>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <div class="relative rounded-md shadow-sm flex-grow">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                <span class="text-gray-500 sm:text-sm">¥</span>
                            </div>
                            <input type="number" id="total_price" name="total_price"
                                value="<?php echo h((int) $booking['total_price']); ?>" required
                                class="block w-full rounded-md border-gray-300 pl-7 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        </div>
                        <button type="button"
                            class="bg-yellow-500 hover:bg-yellow-600 text-white font-medium px-4 py-2 rounded-md shadow-sm transition whitespace-nowrap flex items-center justify-center"
                            onclick="calculatePrice()">
                            <span class="material-icons align-middle text-sm mr-1">calculate</span>
                            <?php echo h(t('admin_hint_recalc')); ?>
                        </button>
                    </div>
                    <p class="text-xs text-gray-500 mt-1">※人数や日程を変更した場合、「再計算する」ボタンを押すと金額が更新されます。</p>
                </div>

                <div>
                    <label for="check_in_time"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_check_in_time_label')); ?></label>
                    <select id="check_in_time" name="check_in_time"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                        <?php for ($i = 15; $i <= 22; $i++): ?>
                            <?php $t = $i . ':00';
                            $sel = ($booking['check_in_time'] == $t) ? 'selected' : ''; ?>
                            <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                            <?php $t = $i . ':30';
                            $sel = ($booking['check_in_time'] == $t) ? 'selected' : ''; ?>
                            <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                        <?php endfor; ?>
                        <?php if ($booking['check_in_time'] && !preg_match('/^(1[5-9]|2[0-2]):(00|30)$/', $booking['check_in_time'])): ?>
                            <option value="<?php echo h($booking['check_in_time']); ?>" selected>
                                <?php echo h($booking['check_in_time']); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
                <div>
                    <label for="check_out_time"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_check_out_time_label')); ?></label>
                    <select id="check_out_time" name="check_out_time"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                        <?php for ($i = 6; $i <= 11; $i++): ?>
                            <?php $t = $i . ':00';
                            $sel = ($booking['check_out_time'] == $t) ? 'selected' : ''; ?>
                            <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                            <?php $t = $i . ':30';
                            $sel = ($booking['check_out_time'] == $t) ? 'selected' : ''; ?>
                            <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                        <?php endfor; ?>
                        <?php if ($booking['check_out_time'] && !preg_match('/^([6-9]|10|11):(00|30)$/', $booking['check_out_time'])): ?>
                            <option value="<?php echo h($booking['check_out_time']); ?>" selected>
                                <?php echo h($booking['check_out_time']); ?>
                            </option>
                        <?php endif; ?>
                    </select>
                </div>
            </div>



            <div class="pb-6 border-b border-gray-100 dark:border-gray-700">
                <label for="notes"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_notes_label')); ?></label>
                <textarea id="notes" name="notes" rows="4"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"><?php echo h($booking['notes']); ?></textarea>
            </div>

            <div>
                <label for="status"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('history_status')); ?>
                    <span class="text-red-500">*</span></label>
                <select id="status" name="status"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <option value="confirmed" <?php echo ($booking['status'] === 'confirmed') ? 'selected' : ''; ?>>
                        <?php echo h(t('status_confirmed')); ?>
                    </option>
                    <option value="cancelled" <?php echo ($booking['status'] === 'cancelled') ? 'selected' : ''; ?>>
                        <?php echo h(t('status_cancelled')); ?>
                    </option>
                </select>
            </div>

            <div>
                <label for="checkin_status"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">チェックイン状況</label>
                <select id="checkin_status" name="checkin_status"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <option value="waiting" <?php echo ($booking['checkin_status'] === 'waiting') ? 'selected' : ''; ?>>
                        到着待ち
                    </option>
                    <option value="checked_in" <?php echo ($booking['checkin_status'] === 'checked_in') ? 'selected' : ''; ?>>
                        滞在中（チェックイン済）
                    </option>
                    <option value="checked_out" <?php echo ($booking['checkin_status'] === 'checked_out') ? 'selected' : ''; ?>>
                        チェックアウト済
                    </option>
                    <option value="needs_cleaning" <?php echo ($booking['checkin_status'] === 'needs_cleaning') ? 'selected' : ''; ?>>
                        清掃待ち
                    </option>
                    <option value="cleaning" <?php echo ($booking['checkin_status'] === 'cleaning') ? 'selected' : ''; ?>>
                        清掃中
                    </option>
                    <option value="cleaned" <?php echo ($booking['checkin_status'] === 'cleaned') ? 'selected' : ''; ?>>
                        清掃完了
                    </option>
                </select>
            </div>

            <div>
                <label for="payment_status"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">支払い状況</label>
                <select id="payment_status" name="payment_status"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <option value="unpaid" <?php echo ($booking['payment_status'] === 'unpaid') ? 'selected' : ''; ?>>
                        未払い
                    </option>
                    <option value="paid" <?php echo ($booking['payment_status'] === 'paid') ? 'selected' : ''; ?>>
                        支払済
                    </option>
                </select>
            </div>



            <div class="pt-4 flex items-center gap-4">
                <button type="submit"
                    class="bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition">
                    <?php echo h(t('admin_update')); ?>
                </button>
                <a href="bookings.php"
                    class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white font-medium">
                    <?php echo h(t('admin_cancel')); ?>
                </a>
            </div>
        </form>
    </div>
</div>

<script>
    // PHPから定数を受け取る
    const ADULT_PRICE = <?php echo PRICE_PER_ADULT; ?>;
    const CHILD_PRICE = <?php echo PRICE_PER_CHILD; ?>;
    const PET_FEE = <?php echo defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000; ?>;

    function calculatePrice() {
        const checkInInput = document.getElementById('check_in_date');
        const checkOutInput = document.getElementById('check_out_date');
        const numGuestsInput = document.getElementById('num_guests');
        const numChildrenInput = document.getElementById('num_children');
        const hasPetInput = document.getElementById('has_pet');
        const totalPriceInput = document.getElementById('total_price');

        const checkIn = new Date(checkInInput.value);
        const checkOut = new Date(checkOutInput.value);
        const adults = parseInt(numGuestsInput.value) || 0;
        const children = parseInt(numChildrenInput.value) || 0;
        const hasPet = hasPetInput.checked;

        if (checkIn && checkOut && checkOut > checkIn) {
            const diffTime = Math.abs(checkOut - checkIn);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

            let total = diffDays * (adults * ADULT_PRICE + children * CHILD_PRICE);

            if (hasPet) {
                total += (diffDays * PET_FEE);
            }

            totalPriceInput.value = total;

            // Simple alert used, but could be replaced with a toast or modal if defined
            alert('<?php echo h(t('admin_recalc_msg')); ?>' + total.toLocaleString());
        } else {
            alert('<?php echo h(t('book_error_dates')); ?>');
        }
    }
</script>

<?php require_once 'admin_footer.php'; ?>