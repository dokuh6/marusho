<?php
require_once 'includes/init.php';

// Initialize variables
$errors = [];
$message = '';
$booking = null;
$can_edit = false;
$nights = 0;

// URL parameters
$booking_id = filter_input(INPUT_GET, 'booking_id', FILTER_VALIDATE_INT);
$token = filter_input(INPUT_GET, 'token');
$booking_number = filter_input(INPUT_GET, 'booking_number');
$email = filter_input(INPUT_GET, 'guest_email');

// If submitting form, these might be in POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $booking_id = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
    $token = filter_input(INPUT_POST, 'token');
    $booking_number = filter_input(INPUT_POST, 'booking_number');
    $email = filter_input(INPUT_POST, 'guest_email');
}

// Access Control Logic (Shared with confirm.php mostly)
if (!$booking_id && !$token && !$booking_number) {
    header('Location: index.php');
    exit();
}

$user_id = isset($_SESSION['user']['id']) ? $_SESSION['user']['id'] : null;

// Determine identification method
if ($token) {
    $search_by_token = true;
} elseif ($booking_number && $email) {
    $search_by_token = false;
    $search_by_number_email = true;
} else {
    $search_by_token = false;
    // Check session permissions for ID-only access
    if (isset($_SESSION['last_booking_id']) && $_SESSION['last_booking_id'] == $booking_id) {
        $can_edit = true;
    } elseif (isset($user_id)) {
        // Will verify owner after fetch
    } else {
        $errors[] = t('error_permission_denied');
    }
}

// Fetch Booking
if (empty($errors)) {
    try {
        $sql = "SELECT
                    b.*,
                    r.name as room_name,
                    r.name_en as room_name_en,
                    r.price as room_price,
                    r.price_adult,
                    r.price_child,
                    br.room_id
                FROM bookings b
                JOIN booking_rooms br ON b.id = br.booking_id
                JOIN rooms r ON br.room_id = r.id";

        if ($search_by_token) {
            $sql .= " WHERE b.booking_token = :token";
        } elseif (isset($search_by_number_email) && $search_by_number_email) {
            $sql .= " WHERE b.booking_number = :booking_number AND b.guest_email = :email";
        } else {
            if ($booking_number) {
                $sql .= " WHERE b.booking_number = :booking_number";
            } else {
                $sql .= " WHERE b.id = :booking_id";
            }
        }

        $stmt = $dbh->prepare($sql);

        if ($search_by_token) {
            $stmt->bindParam(':token', $token, PDO::PARAM_STR);
        } elseif (isset($search_by_number_email) && $search_by_number_email) {
            $stmt->bindParam(':booking_number', $booking_number, PDO::PARAM_STR);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
        } else {
            if ($booking_number) {
                $stmt->bindParam(':booking_number', $booking_number, PDO::PARAM_STR);
            } else {
                $stmt->bindParam(':booking_id', $booking_id, PDO::PARAM_INT);
            }
        }

        $stmt->execute();
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($booking) {
            // Verify ownership if not already verified by token/email
            if ($search_by_token || (isset($search_by_number_email) && $search_by_number_email)) {
                // セキュリティ: チェックアウト日から一定期間過ぎたら編集不可
                $expiry_date = date('Y-m-d', strtotime($booking['check_out_date'] . ' + 30 days'));
                if (date('Y-m-d') > $expiry_date) {
                    $errors[] = t('error_token_expired');
                    $can_edit = false;
                } else {
                    $can_edit = true;
                }
            } elseif (isset($user_id) && $booking['user_id'] == $user_id) {
                $can_edit = true;
            }
        }

        if (!$can_edit && empty($errors)) {
            $errors[] = t('error_permission_denied');
        }

    } catch (PDOException $e) {
        $errors[] = t('error_db') . ": " . h($e->getMessage());
    }
}

// Handle Update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $can_edit && empty($errors)) {
    validate_csrf_token();

    $new_guest_name = filter_input(INPUT_POST, 'guest_name');
    $new_guest_phone = filter_input(INPUT_POST, 'guest_phone');
    $new_notes = filter_input(INPUT_POST, 'notes');
    $new_check_in_time = filter_input(INPUT_POST, 'check_in_time');
    $new_check_out_time = filter_input(INPUT_POST, 'check_out_time');

    // Advanced fields
    $new_check_in_date = filter_input(INPUT_POST, 'check_in_date');
    $new_check_out_date = filter_input(INPUT_POST, 'check_out_date');
    $new_num_guests = filter_input(INPUT_POST, 'num_guests', FILTER_VALIDATE_INT);
    $new_num_children = filter_input(INPUT_POST, 'num_children', FILTER_VALIDATE_INT) ?? 0;
    $new_has_pet = filter_input(INPUT_POST, 'has_pet', FILTER_VALIDATE_INT) ? 1 : 0;

    if ($new_guest_name && $new_check_in_date && $new_check_out_date && $new_num_guests) {
        if (strtotime($new_check_in_date) >= strtotime($new_check_out_date)) {
            $errors[] = t('edit_booking_error_checkout');
        } else {
            // Availability Check
            try {
                $sql_check = "SELECT b.id FROM bookings b
                              JOIN booking_rooms br ON b.id = br.booking_id
                              WHERE br.room_id = :room_id
                              AND b.status = 'confirmed'
                              AND b.id != :current_id
                              AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)";
                $stmt_check = $dbh->prepare($sql_check);
                $stmt_check->execute([
                    ':room_id' => $booking['room_id'],
                    ':current_id' => $booking['id'],
                    ':check_in_date' => $new_check_in_date,
                    ':check_out_date' => $new_check_out_date
                ]);

                if ($stmt_check->fetch()) {
                    $errors[] = t('edit_booking_error_taken');
                } else {
                    // Recalculate Price
                    $diffTime = abs(strtotime($new_check_out_date) - strtotime($new_check_in_date));
                    $diffDays = ceil($diffTime / (60 * 60 * 24));

                    // 部屋ごとの料金を使用（未設定の場合はデフォルト）
                    $p_adult = $booking['price_adult'] ?? PRICE_PER_ADULT;
                    $p_child = $booking['price_child'] ?? PRICE_PER_CHILD;

                    $new_total_price = $diffDays * ($new_num_guests * $p_adult + $new_num_children * $p_child);

                    // ペット料金加算
                    if ($new_has_pet) {
                        $pet_fee_per_night = defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000;
                        $new_total_price += ($diffDays * $pet_fee_per_night);
                    }

                    // Update DB
                    $sql_update = "UPDATE bookings SET
                        guest_name = :guest_name,
                        guest_phone = :guest_phone,
                        check_in_date = :check_in_date,
                        check_out_date = :check_out_date,
                        num_guests = :num_guests,
                        num_children = :num_children,
                        has_pet = :has_pet,
                        check_in_time = :check_in_time,
                        check_out_time = :check_out_time,
                        notes = :notes,
                        total_price = :total_price,
                        updated_at = NOW()
                        WHERE id = :id";

                    $stmt_update = $dbh->prepare($sql_update);
                    $stmt_update->execute([
                        ':guest_name' => $new_guest_name,
                        ':guest_phone' => $new_guest_phone,
                        ':check_in_date' => $new_check_in_date,
                        ':check_out_date' => $new_check_out_date,
                        ':num_guests' => $new_num_guests,
                        ':num_children' => $new_num_children,
                        ':has_pet' => $new_has_pet,
                        ':check_in_time' => $new_check_in_time,
                        ':check_out_time' => $new_check_out_time,
                        ':notes' => $new_notes,
                        ':total_price' => $new_total_price,
                        ':id' => $booking['id']
                    ]);

                    if (isset($_SESSION['user']['id'])) {
                        log_admin_action($dbh, $_SESSION['user']['id'], 'update_booking_user', ['booking_id' => $booking['id']]);
                    }

                    // メール送信
                    send_booking_modification_email($booking['id'], $dbh);

                    // === LINE通知送信 ===
                    try {
                        $stmt_notify = $dbh->query("SELECT setting_value FROM site_settings WHERE setting_key = 'notify_line'");
                        $notify_line = $stmt_notify->fetchColumn();

                        if ($notify_line == '1') {
                            require_once __DIR__ . '/includes/line_messaging.php';
                            $message = "✏️ 予約変更（お客様）\n";
                            $message .= "━━━━━━━━━━━━━━\n";
                            $message .= "👤 お客様名: {$new_guest_name}\n";
                            $message .= "📅 チェックイン: {$new_check_in_date}\n";
                            $message .= "📅 チェックアウト: {$new_check_out_date}\n";
                            $message .= "👥 人数: {$new_num_guests}名\n";
                            if ($new_has_pet) {
                                $message .= "🐾 ペット同伴: あり\n";
                            }
                            $message .= "💰 合計金額: ¥" . number_format($new_total_price) . "\n";
                            $message .= "━━━━━━━━━━━━━━\n";
                            $message .= "お客様が予約内容を変更しました。";

                            sendLineMessage($dbh, $message);
                        }
                    } catch (Exception $e) {
                        error_log("LINE notification failed in frontend edit_booking: " . $e->getMessage());
                    }

                    // Redirect back to confirm with success
                    // Build query string based on access method
                    $params = [];
                    if ($token) {
                        $params[] = "token=" . urlencode($token);
                    } elseif ($booking_number && $email) {
                        $params[] = "booking_number=" . urlencode($booking_number);
                        $params[] = "guest_email=" . urlencode($email);
                    } else {
                        $params[] = "booking_id=" . urlencode($booking['id']);
                    }

                    header('Location: confirm.php?' . implode('&', $params));
                    exit();
                }
            } catch (Exception $e) {
                $errors[] = t('edit_booking_error_update', h($e->getMessage()));
            }
        }
    } else {
        $errors[] = t('edit_booking_error_required');
    }
}

require_once 'includes/header.php';
$csrf_token = generate_csrf_token();

// ペット料金を取得
$pet_fee = defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000;
?>

<div class="max-w-4xl mx-auto my-12 px-4">
    <div
        class="bg-surface-light dark:bg-surface-dark rounded-xl shadow-lg border border-gray-200 dark:border-gray-700 p-8">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-white mb-6"><?php echo h(t('edit_booking_title')); ?></h2>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded mb-6">
                <?php foreach ($errors as $e): ?>
                    <p><?php echo h($e); ?></p>
                <?php endforeach; ?>
            </div>
            <?php if (!$can_edit): ?>
                <a href="index.php" class="text-primary hover:underline"><?php echo h(t('btn_back_to_top')); ?></a>
            </div>
        </div>
        <?php require_once 'includes/footer.php';
        exit(); ?>
    <?php endif; ?>
<?php endif; ?>

<form action="edit_booking.php" method="POST" class="space-y-6">
    <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
    <input type="hidden" name="booking_id" value="<?php echo h($booking['id']); ?>">
    <?php if ($token): ?><input type="hidden" name="token" value="<?php echo h($token); ?>"><?php endif; ?>
    <?php if ($booking_number): ?><input type="hidden" name="booking_number"
            value="<?php echo h($booking_number); ?>"><?php endif; ?>
    <?php if ($email): ?><input type="hidden" name="guest_email" value="<?php echo h($email); ?>"><?php endif; ?>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Basic Info -->
        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_name')); ?></label>
            <input type="text" name="guest_name" value="<?php echo h($booking['guest_name']); ?>" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_phone')); ?></label>
            <input type="tel" name="guest_phone" value="<?php echo h($booking['guest_phone'] ?? ''); ?>"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <!-- Dates & Guests (Important) -->
        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_checkin_date')); ?></label>
            <input type="date" name="check_in_date" id="check_in_date"
                value="<?php echo h($booking['check_in_date']); ?>" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_checkout_date')); ?></label>
            <input type="date" name="check_out_date" id="check_out_date"
                value="<?php echo h($booking['check_out_date']); ?>" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_adults')); ?></label>
            <input type="number" name="num_guests" id="num_guests" value="<?php echo h($booking['num_guests']); ?>"
                min="1" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_children')); ?></label>
            <input type="number" name="num_children" id="num_children"
                value="<?php echo h($booking['num_children']); ?>" min="0"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
        </div>

        <!-- Times -->
        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_arrival_time')); ?></label>
            <select name="check_in_time"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
                <option value=""><?php echo h(t('edit_booking_select')); ?></option>
                <?php for ($i = 15; $i <= 22; $i++): ?>
                    <?php $t = $i . ':00';
                    $sel = ($booking['check_in_time'] == $t) ? 'selected' : ''; ?>
                    <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                    <?php $t = $i . ':30';
                    $sel = ($booking['check_in_time'] == $t) ? 'selected' : ''; ?>
                    <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                <?php endfor; ?>
            </select>
        </div>

        <div>
            <label
                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_departure_time')); ?></label>
            <select name="check_out_time"
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border">
                <option value=""><?php echo h(t('edit_booking_select')); ?></option>
                <?php for ($i = 6; $i <= 11; $i++): ?>
                    <?php $t = $i . ':00';
                    $sel = ($booking['check_out_time'] == $t) ? 'selected' : ''; ?>
                    <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                    <?php $t = $i . ':30';
                    $sel = ($booking['check_out_time'] == $t) ? 'selected' : ''; ?>
                    <option value="<?php echo $t; ?>" <?php echo $sel; ?>><?php echo $t; ?></option>
                <?php endfor; ?>
            </select>
        </div>
    </div>

    <!-- Pet Checkbox -->
    <div class="mt-2">
        <label
            class="inline-flex items-center space-x-2 cursor-pointer bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-600 p-3 rounded-md w-full">
            <input type="checkbox" name="has_pet" value="1" <?php echo isset($booking['has_pet']) && $booking['has_pet'] ? 'checked' : ''; ?> id="has_pet_checkbox"
                class="form-checkbox h-5 w-5 text-primary border-gray-300 rounded focus:ring-primary">
            <span
                class="text-sm font-medium text-gray-700 dark:text-gray-300"><?php echo h(t('has_pet_per_night', number_format($pet_fee))); ?></span>
        </label>
    </div>

    <div>
        <label
            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('edit_booking_notes')); ?></label>
        <textarea name="notes" rows="3"
            class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600 dark:text-white p-2 border"><?php echo h($booking['notes']); ?></textarea>
    </div>

    <!-- Price Comparison (Before/After) -->
    <div
        class="bg-gradient-to-r from-blue-50 to-purple-50 dark:from-blue-900/30 dark:to-purple-900/30 p-6 rounded-xl border border-blue-100 dark:border-blue-800">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-center">
            <!-- Original Price -->
            <div class="text-center">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">
                    <?php echo h(t('edit_booking_original') ?? '変更前'); ?></p>
                <p class="text-xl font-bold text-gray-600 dark:text-gray-300" id="original_price">
                    ¥<?php echo number_format($booking['total_price']); ?></p>
            </div>
            <!-- Arrow -->
            <div class="hidden md:flex justify-center">
                <span class="material-icons text-3xl text-gray-400" id="price_arrow">arrow_forward</span>
            </div>
            <!-- New Price -->
            <div class="text-center">
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-1">
                    <?php echo h(t('edit_booking_new') ?? '変更後'); ?></p>
                <p class="text-2xl font-bold text-primary" id="display_price">
                    ¥<?php echo number_format($booking['total_price']); ?></p>
                <p class="text-sm mt-1" id="price_diff"></p>
            </div>
        </div>
    </div>

    <!-- Action Buttons -->
    <div class="flex flex-col sm:flex-row justify-between items-center gap-4 pt-4">
        <a href="javascript:history.back()"
            class="inline-flex items-center gap-2 text-gray-600 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 transition-colors">
            <span class="material-icons">arrow_back</span>
            <?php echo h(t('edit_booking_back')); ?>
        </a>
        <button type="submit"
            class="w-full sm:w-auto bg-primary hover:bg-primary-dark text-white font-bold py-3 px-8 rounded-lg shadow-lg transition-all duration-200 transform hover:scale-[1.02] flex items-center justify-center gap-2">
            <span class="material-icons">save</span>
            <?php echo h(t('edit_booking_save')); ?>
        </button>
    </div>
</form>
</div>
</div>

<script>
    const ADULT_PRICE = <?php echo $booking['price_adult'] ?? PRICE_PER_ADULT; ?>;
    const CHILD_PRICE = <?php echo $booking['price_child'] ?? PRICE_PER_CHILD; ?>;
    const PET_FEE = <?php echo $pet_fee; ?>;
    const ORIGINAL_PRICE = <?php echo $booking['total_price']; ?>;

    function calculatePrice() {
        const checkInInput = document.getElementById('check_in_date');
        const checkOutInput = document.getElementById('check_out_date');
        const numGuestsInput = document.getElementById('num_guests');
        const numChildrenInput = document.getElementById('num_children');
        const hasPetCheckbox = document.getElementById('has_pet_checkbox');
        const priceDisplay = document.getElementById('display_price');
        const priceDiff = document.getElementById('price_diff');
        const priceArrow = document.getElementById('price_arrow');

        const checkIn = new Date(checkInInput.value);
        const checkOut = new Date(checkOutInput.value);
        const adults = parseInt(numGuestsInput.value) || 0;
        const children = parseInt(numChildrenInput.value) || 0;
        const hasPet = hasPetCheckbox ? hasPetCheckbox.checked : false;

        if (checkIn && checkOut && checkOut > checkIn) {
            const diffTime = Math.abs(checkOut - checkIn);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

            let total = diffDays * (adults * ADULT_PRICE + children * CHILD_PRICE);

            // ペット料金加算
            if (hasPet) {
                total += diffDays * PET_FEE;
            }

            priceDisplay.textContent = '¥' + total.toLocaleString();
            
            // 差額表示
            const diff = total - ORIGINAL_PRICE;
            if (diff > 0) {
                priceDiff.textContent = '+¥' + diff.toLocaleString();
                priceDiff.className = 'text-sm mt-1 text-red-500 font-semibold';
                priceArrow.className = 'material-icons text-3xl text-red-400';
                priceArrow.textContent = 'trending_up';
            } else if (diff < 0) {
                priceDiff.textContent = '-¥' + Math.abs(diff).toLocaleString();
                priceDiff.className = 'text-sm mt-1 text-green-500 font-semibold';
                priceArrow.className = 'material-icons text-3xl text-green-400';
                priceArrow.textContent = 'trending_down';
            } else {
                priceDiff.textContent = '変更なし';
                priceDiff.className = 'text-sm mt-1 text-gray-400';
                priceArrow.className = 'material-icons text-3xl text-gray-400';
                priceArrow.textContent = 'arrow_forward';
            }
        }
    }

    // Attach listeners
    ['check_in_date', 'check_out_date', 'num_guests', 'num_children'].forEach(id => {
        document.getElementById(id).addEventListener('change', calculatePrice);
        document.getElementById(id).addEventListener('input', calculatePrice);
    });

    // ペットチェックボックスにもリスナーを追加
    const petCheckbox = document.getElementById('has_pet_checkbox');
    if (petCheckbox) {
        petCheckbox.addEventListener('change', calculatePrice);
    }
    
    // 初期計算
    calculatePrice();
</script>

<?php require_once 'includes/footer.php'; ?>