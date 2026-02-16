<?php
// Central initialization
require_once __DIR__ . '/includes/init.php';

$errors = [];
$room = null;

// Initialize variables to default or empty
$room_id = null;
$check_in = '';
$check_out = '';
$num_guests = 0;
$num_children = 0;
$check_in_time = '';
$check_out_time = '';
$notes = '';
$total_price = 0;
$guest_name = '';
$guest_email = '';
$guest_tel = '';
$nights = 0;
$has_pet = 0;

// --- POSTリクエスト処理 (フォームが送信された場合) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    // 1. 入力値の取得と検証
    $room_id = filter_input(INPUT_POST, 'room_id', FILTER_VALIDATE_INT);
    $check_in = filter_input(INPUT_POST, 'check_in');
    $check_out = filter_input(INPUT_POST, 'check_out');
    $num_guests = filter_input(INPUT_POST, 'num_guests', FILTER_VALIDATE_INT);
    $num_children = filter_input(INPUT_POST, 'num_children', FILTER_VALIDATE_INT) ?? 0;
    $check_in_time = filter_input(INPUT_POST, 'check_in_time');
    $check_out_time = filter_input(INPUT_POST, 'check_out_time');
    $notes = filter_input(INPUT_POST, 'notes');
    $has_pet = filter_input(INPUT_POST, 'has_pet', FILTER_VALIDATE_INT) ? 1 : 0;
    $total_price = filter_input(INPUT_POST, 'total_price', FILTER_VALIDATE_FLOAT);
    $guest_name = filter_input(INPUT_POST, 'guest_name');
    $guest_email = filter_input(INPUT_POST, 'guest_email', FILTER_VALIDATE_EMAIL);
    $guest_tel = filter_input(INPUT_POST, 'guest_tel');

    // 電話番号のバリデーション: 10-15桁, 数字・ハイフン・プラスのみ許可
    if ($guest_tel && !preg_match('/^[0-9+\-]{10,15}$/', $guest_tel)) {
        $guest_tel = false; // 無効な電話番号扱い
        $errors[] = t('book_error_phone');
    }

    if (!$room_id || !$check_in || !$check_out || !$num_guests || !$total_price || !$guest_name || !$guest_email) {
        $errors[] = t('book_error_incomplete');
    }

    // フォームに値を戻すために変数へ代入
    if ($guest_tel === false && isset($_POST['guest_tel'])) {
        $guest_tel = $_POST['guest_tel'];
    }
    if (!$guest_name && isset($_POST['guest_name']))
        $guest_name = $_POST['guest_name'];

    if (empty($errors)) {
        // 予約データをセッションに保存してレビューページへリダイレクト
        try {
            // 部屋情報を取得して検証
            $stmt_room = $dbh->prepare("SELECT r.*, rt.name AS type_name, rt.name_en AS type_name_en FROM rooms r LEFT JOIN room_types rt ON r.room_type_id = rt.id WHERE r.id = :room_id");
            $stmt_room->execute([':room_id' => $room_id]);
            $room = $stmt_room->fetch(PDO::FETCH_ASSOC);

            if (!$room) {
                $errors[] = t('book_error_room_not_found');
            } else {
                // 日付の検証
                $check_in_date = new DateTime($check_in);
                $check_out_date = new DateTime($check_out);
                $today = new DateTime();
                $today->setTime(0, 0, 0);

                if ($check_out_date <= $check_in_date) {
                    $errors[] = t('book_error_dates');
                } elseif ($check_in_date < $today) {
                    $errors[] = t('error_checkin_not_in_past');
                } else {
                    // 宿泊数計算
                    $nights = $check_in_date->diff($check_out_date)->days;

                    // シーズン料金を考慮した価格計算
                    $stmt_rates = $dbh->query("SELECT * FROM seasonal_rates");
                    $seasonal_rates = $stmt_rates->fetchAll(PDO::FETCH_ASSOC);

                    $calc_total = 0;
                    $current_date = clone $check_in_date;

                    while ($current_date < $check_out_date) {
                        $date_str = $current_date->format('Y-m-d');
                        $daily_base = ($num_guests * $room['price']) + ($num_children * ($room['price_child'] ?? floor($room['price'] * 0.5)));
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

                    // ペット料金加算
                    if ($has_pet) {
                        $pet_fee_per_night = defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000;
                        $calc_total += ($nights * $pet_fee_per_night);
                    }

                    $total_price = $calc_total;

                    // セッションに予約データを保存
                    $_SESSION['pending_booking'] = [
                        'room_id' => $room_id,
                        'check_in' => $check_in,
                        'check_out' => $check_out,
                        'num_guests' => $num_guests,
                        'num_children' => $num_children,
                        'check_in_time' => $check_in_time,
                        'check_out_time' => $check_out_time,
                        'notes' => $notes,
                        'has_pet' => $has_pet,
                        'total_price' => $total_price,
                        'guest_name' => $guest_name,
                        'guest_email' => $guest_email,
                        'guest_tel' => $guest_tel,
                        'created_at' => time()
                    ];

                    // レビューページへリダイレクト
                    header('Location: book_review.php');
                    exit();
                }
            }
        } catch (Exception $e) {
            $errors[] = t('book_error_process', $e->getMessage());
        }
    }
    // GETリクエスト処理 (ページの初期表示)
} else {
    $room_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    $check_in = filter_input(INPUT_GET, 'check_in');
    $check_out = filter_input(INPUT_GET, 'check_out');
    $num_guests = filter_input(INPUT_GET, 'num_guests', FILTER_VALIDATE_INT);
    $num_children = filter_input(INPUT_GET, 'num_children', FILTER_VALIDATE_INT) ?? 0;
    $has_pet = filter_input(INPUT_GET, 'has_pet', FILTER_VALIDATE_INT) ? 1 : 0;

    if (!$room_id || !$check_in || !$check_out || !$num_guests) {
        $errors[] = t('book_error_invalid');
    } else {
        if (strtotime($check_in) >= strtotime($check_out)) {
            $errors[] = t('book_error_dates');
        }
    }

    // ユーザー情報の自動入力（ログイン時かつGET時のみ）
    if (isset($_SESSION['user']['id'])) {
        try {
            $sql_user = "SELECT name, email, phone FROM users WHERE id = :id";
            $stmt_user = $dbh->prepare($sql_user);
            $stmt_user->bindParam(':id', $_SESSION['user']['id'], PDO::PARAM_INT);
            $stmt_user->execute();
            $user_info = $stmt_user->fetch(PDO::FETCH_ASSOC);

            if ($user_info) {
                $guest_name = $user_info['name'];
                $guest_email = $user_info['email'];
                $guest_tel = $user_info['phone'];
            }
        } catch (PDOException $e) {
            error_log("User fetch failed in book.php: " . $e->getMessage());
        }
    }
}

// 共通処理: 部屋情報の取得と料金計算
if ($room_id) {
    try {
        // price_adult, price_child を取得
        $sql = "SELECT r.id, r.name, r.name_en, r.price, r.price_adult, r.price_child, rt.capacity, rt.name AS type_name, rt.name_en AS type_name_en FROM rooms r JOIN room_types rt ON r.room_type_id = rt.id WHERE r.id = :id";
        $stmt = $dbh->prepare($sql);
        $stmt->bindParam(':id', $room_id, PDO::PARAM_INT);
        $stmt->execute();
        $room = $stmt->fetch(PDO::FETCH_ASSOC);

        // 未設定の場合のフォールバック
        if ($room && (!isset($room['price_adult']) || $room['price_adult'] === null)) {
            $room['price_adult'] = defined('PRICE_PER_ADULT') ? PRICE_PER_ADULT : 4500;
        }
        if ($room && (!isset($room['price_child']) || $room['price_child'] === null)) {
            $room['price_child'] = defined('PRICE_PER_CHILD') ? PRICE_PER_CHILD : 2500;
        }

        if (!$room) {
            $errors[] = t('book_error_room_not_found');
        } elseif ($num_guests > $room['capacity']) {
            $errors[] = t('book_error_capacity', $room['capacity']);
        }

    } catch (PDOException $e) {
        $errors[] = t('error_db') . ": " . h($e->getMessage());
    }
}

// 料金・泊数の計算 (GET時またはPOSTエラー時の再計算)
if ($room && $check_in && $check_out) {
    try {
        $datetime1 = new DateTime($check_in);
        $datetime2 = new DateTime($check_out);
        $interval = $datetime1->diff($datetime2);
        $nights = $interval->days;

        $p_adult = $room['price_adult'];
        $p_child = $room['price_child'];

        // シーズン情報取得 (再計算用)
        $stmt_rates = $dbh->query("SELECT * FROM seasonal_rates");
        $seasonal_rates = $stmt_rates->fetchAll(PDO::FETCH_ASSOC);

        $calc_total_display = 0;
        $curr = clone $datetime1;
        while ($curr < $datetime2) {
            $d_str = $curr->format('Y-m-d');
            $base = ($num_guests * $p_adult + ($num_children ?? 0) * $p_child);
            $mult = 1.0;
            foreach ($seasonal_rates as $r) {
                if ($d_str >= $r['start_date'] && $d_str <= $r['end_date']) {
                    if ($r['multiplier'] > $mult)
                        $mult = (float) $r['multiplier'];
                }
            }
            $calc_total_display += floor($base * $mult);
            $curr->modify('+1 day');
        }

        // ペット料金
        if (isset($has_pet) && $has_pet) {
            $pet_fee_per_night = defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000;
            $calc_total_display += ($nights * $pet_fee_per_night);
        }

        $calc_price = $calc_total_display;
        $total_price = $calc_price;

    } catch (Exception $e) {
        // 日付形式不正など
    }
}

require_once 'includes/header.php';
?>

<?php
$csrf_token = generate_csrf_token();
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-4xl mx-auto pt-16 px-4 relative z-10">
        <!-- プログレスバー (Progress Bar) -->
        <div class="flex items-center justify-center mb-12">
            <div class="flex items-center">
                <div
                    class="w-10 h-10 rounded-full bg-brand-gold text-white flex items-center justify-center font-bold shadow-lg ring-4 ring-brand-gold/30">
                    1</div>
                <span
                    class="ml-3 font-bold text-brand-dark hidden sm:block"><?php echo h(t('booking_step_info') ?? '情報入力'); ?></span>
            </div>
            <div class="w-16 h-1 bg-gray-300 mx-4"></div>
            <div class="flex items-center opacity-50">
                <div
                    class="w-10 h-10 rounded-full bg-gray-300 text-gray-600 flex items-center justify-center font-bold">
                    2</div>
                <span
                    class="ml-3 font-bold text-gray-500 hidden sm:block"><?php echo h(t('booking_step_confirm') ?? '内容確認'); ?></span>
            </div>
            <div class="w-16 h-1 bg-gray-300 mx-4"></div>
            <div class="flex items-center opacity-50">
                <div
                    class="w-10 h-10 rounded-full bg-gray-300 text-gray-600 flex items-center justify-center font-bold">
                    3</div>
                <span
                    class="ml-3 font-bold text-gray-500 hidden sm:block"><?php echo h(t('booking_step_complete') ?? '完了'); ?></span>
            </div>
        </div>

        <div class="text-center mb-10">
            <h2 class="text-3xl font-display font-bold text-brand-dark"><?php echo h(t('booking_title')); ?></h2>
            <p class="text-gray-500 mt-2 font-serif"><?php echo h(t('booking_subtitle')); ?></p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border-l-4 border-brand-red p-6 rounded-r shadow-sm mb-8">
                <h3 class="text-brand-red font-bold flex items-center gap-2 mb-2">
                    <span class="material-icons">error_outline</span> <?php echo h(t('error_title')); ?>
                </h3>
                <ul class="list-disc list-inside text-gray-700 text-sm pl-2">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo h($error); ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (!$room): ?>
                    <div class="mt-4">
                        <a href="rooms.php" class="btn-outline text-sm py-2 px-4"><?php echo h(t('btn_back_to_rooms')); ?></a>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if ($room): ?>
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">

                <!-- Booking Summary (Right Column on Desktop, Top on Mobile) -->
                <div class="lg:col-span-1 lg:order-2">
                    <div class="card-glass p-6 sticky top-24">
                        <h3
                            class="text-lg font-bold text-brand-dark mb-4 border-b border-brand-gold/30 pb-2 flex items-center gap-2">
                            <span class="material-icons text-brand-gold">receipt_long</span>
                            <?php echo h(t('booking_summary_title')); ?>
                        </h3>

                        <div class="space-y-4 text-sm font-serif">
                            <div>
                                <span
                                    class="block text-gray-500 text-xs uppercase tracking-wider mb-1"><?php echo h(t('booking_info_room')); ?></span>
                                <span
                                    class="font-bold text-brand-dark text-base"><?php echo h($current_lang === 'en' && !empty($room['name_en']) ? $room['name_en'] : $room['name']); ?></span>
                                <span
                                    class="block text-xs text-brand-gold"><?php echo h($current_lang === 'en' && !empty($room['type_name_en']) ? $room['type_name_en'] : $room['type_name']); ?></span>
                            </div>

                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <span
                                        class="block text-gray-500 text-xs uppercase tracking-wider mb-1"><?php echo h(t('label_check_in')); ?></span>
                                    <span class="font-bold text-brand-dark"><?php echo h($check_in); ?></span>
                                </div>
                                <div>
                                    <span
                                        class="block text-gray-500 text-xs uppercase tracking-wider mb-1"><?php echo h(t('label_check_out')); ?></span>
                                    <span class="font-bold text-brand-dark"><?php echo h($check_out); ?></span>
                                </div>
                            </div>

                            <div class="flex justify-between items-center py-2 border-t border-gray-100">
                                <span class="text-gray-600"><?php echo h(t('booking_info_nights_count', $nights)); ?></span>
                                <span class="text-gray-600">
                                    <?php echo h($num_guests); ?>     <?php echo h(t('search_guests_unit')); ?>
                                    <?php if ($num_children > 0)
                                        echo ' + ' . h($num_children) . h(t('unit_children')); ?>
                                </span>
                            </div>

                            <?php if ($has_pet): ?>
                                <div class="flex justify-between items-center py-2 border-t border-gray-100 text-brand-gold">
                                    <span class="flex items-center gap-1"><i class="material-icons text-xs">pets</i>
                                        <?php echo h(t('has_pet')); ?></span>
                                    <span><?php echo h(t('text_yes')); ?></span>
                                </div>
                            <?php endif; ?>

                            <div class="pt-4 border-t border-brand-gold/30">
                                <div class="flex justify-between items-end">
                                    <span class="font-bold text-brand-dark"><?php echo h(t('label_total')); ?></span>
                                    <span
                                        class="text-2xl font-bold font-display text-brand-red">¥<?php echo h(number_format($total_price)); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Customer Form (Left Column) -->
                <div class="lg:col-span-2 lg:order-1">
                    <form action="book.php" method="POST"
                        class="bg-white rounded-xl shadow-xl p-8 border border-gray-100 relative overflow-hidden">
                        <div class="absolute top-0 left-0 w-2 h-full bg-brand-gold"></div>

                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                        <input type="hidden" name="room_id" value="<?php echo h($room_id); ?>">
                        <input type="hidden" name="check_in" value="<?php echo h($check_in); ?>">
                        <input type="hidden" name="check_out" value="<?php echo h($check_out); ?>">
                        <input type="hidden" name="num_guests" value="<?php echo h($num_guests); ?>">
                        <input type="hidden" name="num_children" value="<?php echo h($num_children); ?>">
                        <input type="hidden" name="total_price" value="<?php echo h($total_price); ?>">

                        <h3 class="text-xl font-bold text-brand-dark mb-6 flex items-center gap-2">
                            <span class="material-icons text-brand-gold">person</span>
                            <?php echo h(t('booking_customer_form_title')); ?>
                        </h3>

                        <!-- Pet Option (Re-confirm or edit) -->
                        <div class="mb-8 p-4 bg-gray-50 rounded-lg border border-dashed border-gray-300">
                            <label class="flex items-center space-x-3 cursor-pointer">
                                <input type="checkbox" name="has_pet" value="1" <?php echo isset($has_pet) && $has_pet ? 'checked' : ''; ?>
                                    class="form-checkbox h-5 w-5 text-brand-gold border-gray-300 rounded focus:ring-brand-gold transition duration-150 ease-in-out">
                                <div>
                                    <span
                                        class="font-bold text-brand-dark text-sm block"><?php echo t('pet_option_label', number_format(defined('PET_FEE_PER_NIGHT') ? (int) PET_FEE_PER_NIGHT : 2000)); ?></span>
                                    <span class="text-xs text-gray-500"><?php echo h(t('pet_option_desc')); ?></span>
                                </div>
                            </label>
                        </div>

                        <!-- Time Selection -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-8">
                            <div>
                                <label class="block text-sm font-bold text-gray-600 mb-2">
                                    <?php echo h(t('book_check_in_time_label')); ?> <span class="text-brand-red">*</span>
                                </label>
                                <div class="relative">
                                    <select name="check_in_time" class="input-field appearance-none" required>
                                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                                        <?php for ($i = 15; $i <= 22; $i++):
                                            $t = $i . ':00';
                                            $sel = ($check_in_time == $t) ? 'selected' : '';
                                            echo "<option value='$t' $sel>$t</option>";
                                            $t = $i . ':30';
                                            $sel = ($check_in_time == $t) ? 'selected' : '';
                                            echo "<option value='$t' $sel>$t</option>";
                                        endfor; ?>
                                    </select>
                                    <div
                                        class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                        <i class="material-icons text-gray-400">expand_more</i>
                                    </div>
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-600 mb-2">
                                    <?php echo h(t('book_check_out_time_label')); ?>
                                </label>
                                <div class="relative">
                                    <select name="check_out_time" class="input-field appearance-none">
                                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                                        <?php for ($i = 6; $i <= 11; $i++):
                                            $t = $i . ':00';
                                            $sel = ($check_out_time == $t) ? 'selected' : '';
                                            echo "<option value='$t' $sel>$t</option>";
                                            $t = $i . ':30';
                                            $sel = ($check_out_time == $t) ? 'selected' : '';
                                            echo "<option value='$t' $sel>$t</option>";
                                        endfor; ?>
                                    </select>
                                    <div
                                        class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-gray-700">
                                        <i class="material-icons text-gray-400">expand_more</i>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Contact Info -->
                        <div class="space-y-6 mb-8">
                            <div>
                                <label class="block text-sm font-bold text-gray-600 mb-2">
                                    <?php echo h(t('book_name_label')); ?> <span class="text-brand-red">*</span>
                                </label>
                                <input type="text" name="guest_name" value="<?php echo h($guest_name); ?>" required
                                    class="input-field" placeholder="山田 太郎">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-600 mb-2">
                                    <?php echo h(t('book_email_label')); ?> <span class="text-brand-red">*</span>
                                </label>
                                <input type="email" name="guest_email" value="<?php echo h($guest_email); ?>" required
                                    class="input-field" placeholder="example@email.com">
                            </div>
                            <div>
                                <label class="block text-sm font-bold text-gray-600 mb-2">
                                    <?php echo h(t('book_phone_label')); ?> <span class="text-brand-red">*</span>
                                </label>
                                <input type="tel" name="guest_tel" value="<?php echo h($guest_tel); ?>" required
                                    class="input-field" placeholder="090-1234-5678">
                            </div>
                        </div>

                        <!-- Notes -->
                        <div class="mb-8">
                            <label class="block text-sm font-bold text-gray-600 mb-2">
                                <?php echo h(t('book_notes_label')); ?> <span
                                    class="text-xs font-normal text-gray-400">(<?php echo h(t('optional') ?? '任意'); ?>)</span>
                            </label>
                            <textarea name="notes" rows="4" class="input-field"
                                placeholder="<?php echo h(t('book_notes_placeholder')); ?>"><?php echo h($notes); ?></textarea>
                        </div>

                        <button type="submit"
                            class="w-full btn-primary justify-center text-lg py-4 shadow-xl hover:shadow-2xl">
                            <?php echo h(t('btn_to_confirmation')); ?>
                            <span class="material-icons border-l border-white/20 pl-2 ml-2">arrow_forward</span>
                        </button>
                        <p class="text-center text-xs text-gray-400 mt-4">
                            <span class="material-icons text-sm align-middle">lock</span>
                            <?php echo h(t('ssl_security_note')); ?>
                        </p>

                    </form>
                </div>

            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>