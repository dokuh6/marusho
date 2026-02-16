<?php
require_once 'admin_check.php';
require_once '../includes/functions.php';
require_once '../includes/config.php';

// Manager and Staff Only
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$message = '';
$error = '';
$room_id = filter_input(INPUT_GET, 'room_id', FILTER_VALIDATE_INT);
$check_in = filter_input(INPUT_GET, 'check_in');
$check_out = filter_input(INPUT_GET, 'check_out');

// デフォルト値
if (!$check_in) {
    $check_in = date('Y-m-d');
}
if (!$check_out) {
    $check_out = date('Y-m-d', strtotime('+1 day'));
}

// 部屋一覧取得
try {
    $sql_rooms = "SELECT id, name, price FROM rooms ORDER BY id";
    $stmt_rooms = $dbh->query($sql_rooms);
    $rooms = $stmt_rooms->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "部屋情報の取得に失敗しました。";
    $rooms = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();

    $room_id = filter_input(INPUT_POST, 'room_id', FILTER_VALIDATE_INT);
    $check_in = filter_input(INPUT_POST, 'check_in');
    $check_out = filter_input(INPUT_POST, 'check_out');
    $guest_name = filter_input(INPUT_POST, 'guest_name');
    $guest_email = filter_input(INPUT_POST, 'guest_email', FILTER_VALIDATE_EMAIL);
    $num_guests = filter_input(INPUT_POST, 'num_guests', FILTER_VALIDATE_INT);
    $num_children = filter_input(INPUT_POST, 'num_children', FILTER_VALIDATE_INT) ?? 0;
    $check_in_time = filter_input(INPUT_POST, 'check_in_time');
    $check_out_time = filter_input(INPUT_POST, 'check_out_time');
    $notes = filter_input(INPUT_POST, 'notes');
    $total_price = filter_input(INPUT_POST, 'total_price', FILTER_VALIDATE_INT); // 管理者が手入力または計算結果を送信

    // 入力チェック
    if (!$room_id || !$check_in || !$check_out || !$guest_name || !$num_guests || !$total_price) {
        $error = t('admin_input_error');
    } elseif (strtotime($check_in) >= strtotime($check_out)) {
        $error = t('error_checkout_after_checkin');
    } else {
        try {
            $dbh->beginTransaction();

            // 部屋のロックと空き確認
            $sql_check = "SELECT b.id FROM bookings b
                          JOIN booking_rooms br ON b.id = br.booking_id
                          WHERE br.room_id = :room_id
                          AND b.status = 'confirmed'
                          AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)
                          FOR UPDATE"; // 簡易的なロック（厳密にはroomsテーブルロックが望ましいがここでは行ロック）

            $stmt_check = $dbh->prepare($sql_check);
            $stmt_check->execute([
                ':room_id' => $room_id,
                ':check_in_date' => $check_in,
                ':check_out_date' => $check_out
            ]);

            if ($stmt_check->fetch()) {
                throw new Exception(t('book_error_taken'));
            }

            // 予約作成
            // 管理者作成の予約は user_id = NULL とする（ゲスト予約扱い）
            // 将来的には既存ユーザーを選択するUIを追加することも可能
            $booking_token = bin2hex(random_bytes(32));

            $sql = "INSERT INTO bookings (booking_token, user_id, guest_name, guest_email, check_in_date, check_out_date, check_in_time, check_out_time, num_guests, num_children, notes, total_price, status)
                    VALUES (:booking_token, NULL, :guest_name, :guest_email, :check_in_date, :check_out_date, :check_in_time, :check_out_time, :num_guests, :num_children, :notes, :total_price, 'confirmed')";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':booking_token' => $booking_token,
                ':guest_name' => $guest_name,
                ':guest_email' => $guest_email ? $guest_email : '', // email任意の場合は空文字
                ':check_in_date' => $check_in,
                ':check_out_date' => $check_out,
                ':check_in_time' => $check_in_time,
                ':check_out_time' => $check_out_time,
                ':num_guests' => $num_guests,
                ':num_children' => $num_children,
                ':notes' => $notes,
                ':total_price' => $total_price
            ]);
            $booking_id = $dbh->lastInsertId();

            // 部屋紐付け
            $sql_br = "INSERT INTO booking_rooms (booking_id, room_id) VALUES (:booking_id, :room_id)";
            $stmt_br = $dbh->prepare($sql_br);
            $stmt_br->execute([':booking_id' => $booking_id, ':room_id' => $room_id]);

            log_admin_action($dbh, $_SESSION['user']['id'], 'create_booking', ['booking_id' => $booking_id]);

            $dbh->commit();

            // 完了後にカレンダーへリダイレクト
            $_SESSION['message'] = t('admin_add_success');
            header('Location: calendar.php');
            exit();

        } catch (Exception $e) {
            $dbh->rollBack();
            $error = t('admin_add_fail') . ": " . h($e->getMessage());
        }
    }
}

$csrf_token = generate_csrf_token();
require_once 'admin_header.php';
?>

<!-- Tailwind Layout -->
<div class="max-w-3xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?php echo h(t('admin_add_booking')); ?></h2>
        <a href="calendar.php"
            class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> <?php echo h(t('admin_cancel')); ?>
        </a>
    </div>

    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
        <form action="add_booking.php" method="post" class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

            <div id="availability-warning-container"></div>

            <div>
                <label for="room_select"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('booking_info_room')); ?>
                    <span class="text-red-500">*</span></label>
                <select name="room_id" id="room_select" required
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                    <?php foreach ($rooms as $room): ?>
                        <option value="<?php echo h($room['id']); ?>" data-price="<?php echo h($room['price']); ?>" <?php echo $room_id == $room['id'] ? 'selected' : ''; ?>>
                            <?php echo h($room['name']); ?>
                            (¥<?php echo number_format($room['price']); ?>/<?php echo h(t('room_price_per_night', '')); ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="check_in"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('booking_info_check_in')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="date" name="check_in" id="check_in" value="<?php echo h($check_in); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="check_out"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('booking_info_check_out')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="date" name="check_out" id="check_out" value="<?php echo h($check_out); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="guest_name"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_name')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="text" name="guest_name" id="guest_name" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="guest_email"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_email')); ?>
                        (Optional)</label>
                    <input type="email" name="guest_email" id="guest_email"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="num_guests"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_num_guests')); ?>
                        (<?php echo number_format(PRICE_PER_ADULT); ?>円) <span class="text-red-500">*</span></label>
                    <input type="number" name="num_guests" id="num_guests" value="1" min="1" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="num_children"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('form_children')); ?>
                        (<?php echo number_format(PRICE_PER_CHILD); ?>円)</label>
                    <input type="number" name="num_children" id="num_children" value="0" min="0"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="check_in_time"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_check_in_time_label')); ?></label>
                    <select name="check_in_time" id="check_in_time"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                        <?php for ($i = 15; $i <= 22; $i++): ?>
                            <option value="<?php echo $i; ?>:00"><?php echo $i; ?>:00</option>
                            <option value="<?php echo $i; ?>:30"><?php echo $i; ?>:30</option>
                        <?php endfor; ?>
                    </select>
                </div>
                <div>
                    <label for="check_out_time"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_check_out_time_label')); ?></label>
                    <select name="check_out_time" id="check_out_time"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                        <?php for ($i = 6; $i <= 11; $i++): ?>
                            <option value="<?php echo $i; ?>:00"><?php echo $i; ?>:00</option>
                            <option value="<?php echo $i; ?>:30"><?php echo $i; ?>:30</option>
                        <?php endfor; ?>
                    </select>
                </div>
            </div>

            <div>
                <label for="notes"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('book_notes_label')); ?></label>
                <textarea name="notes" id="notes" rows="3"
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
            </div>

            <div>
                <label for="total_price"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_total_price')); ?>
                    <span class="text-red-500">*</span></label>
                <div class="relative rounded-md shadow-sm">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                        <span class="text-gray-500 sm:text-sm">¥</span>
                    </div>
                    <input type="number" name="total_price" id="total_price" required
                        class="block w-full rounded-md border-gray-300 pl-7 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">※自動計算されますが、手動で変更可能です</p>
            </div>

            <div class="pt-4 flex items-center gap-4">
                <button type="submit"
                    class="bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition">
                    <?php echo h(t('admin_add')); ?>
                </button>
                <a href="calendar.php"
                    class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white font-medium">
                    <?php echo h(t('admin_cancel')); ?>
                </a>
            </div>
        </form>
    </div>
</div>

<script>
    // JS側でも定数を使いたいが、PHPから渡すのが手っ取り早い
    const ADULT_PRICE = <?php echo PRICE_PER_ADULT; ?>;
    const CHILD_PRICE = <?php echo PRICE_PER_CHILD; ?>;

    function calculatePrice() {
        const roomSelect = document.getElementById('room_select');
        const checkInInput = document.getElementById('check_in');
        const checkOutInput = document.getElementById('check_out');
        const numGuestsInput = document.getElementById('num_guests');
        const numChildrenInput = document.getElementById('num_children');
        const totalPriceInput = document.getElementById('total_price');

        const selectedOption = roomSelect.options[roomSelect.selectedIndex];
        if (!selectedOption || !selectedOption.value) return;

        // const pricePerNight = parseInt(selectedOption.dataset.price); // Deprecated
        const checkIn = new Date(checkInInput.value);
        const checkOut = new Date(checkOutInput.value);
        const adults = parseInt(numGuestsInput.value) || 0;
        const children = parseInt(numChildrenInput.value) || 0;

        if (checkIn && checkOut && checkOut > checkIn) {
            const diffTime = Math.abs(checkOut - checkIn);
            const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

            // 新しい計算ロジック
            const total = diffDays * (adults * ADULT_PRICE + children * CHILD_PRICE);
            totalPriceInput.value = total;
        }
    }

    // 空室チェック関数
    function checkAvailability() {
        const roomSelect = document.getElementById('room_select');
        const checkInInput = document.getElementById('check_in');
        const checkOutInput = document.getElementById('check_out');
        const submitBtn = document.querySelector('button[type="submit"]');
        const roomId = roomSelect.value;
        const checkIn = checkInInput.value;
        const checkOut = checkOutInput.value;
        const warningContainer = document.getElementById('availability-warning-container');

        if (!roomId || !checkIn || !checkOut) {
            warningContainer.innerHTML = '';
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            return;
        }

        // API呼び出し
        fetch(`api/check_availability.php?room_id=${roomId}&check_in=${checkIn}&check_out=${checkOut}`)
            .then(response => response.json())
            .then(data => {
                const existingWarning = document.getElementById('availability_warning');

                if (!data.available) {
                    // 送信ボタン無効化
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-50', 'cursor-not-allowed');

                    if (!existingWarning) {
                        warningContainer.innerHTML = `
                            <div id="availability_warning" class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-4">
                                <div class="flex">
                                    <div class="flex-shrink-0">
                                        <span class="material-icons text-yellow-400">warning</span>
                                    </div>
                                    <div class="ml-3">
                                        <p class="text-sm text-yellow-700 font-bold">追加できません: ${data.message}</p>
                                    </div>
                                </div>
                            </div>
                        `;
                    } else {
                        // テキスト更新が必要な場合
                        existingWarning.querySelector('p').innerText = '追加できません: ' + data.message;
                    }
                } else {
                    // 送信ボタン有効化
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
                    warningContainer.innerHTML = '';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                // エラー時はとりあえず有効化しておく（通信エラーでブロックしないように）
                submitBtn.disabled = false;
                submitBtn.classList.remove('opacity-50', 'cursor-not-allowed');
            });
    }

    document.getElementById('room_select').addEventListener('change', () => { calculatePrice(); checkAvailability(); });
    document.getElementById('check_in').addEventListener('change', () => { calculatePrice(); checkAvailability(); });
    document.getElementById('check_out').addEventListener('change', () => { calculatePrice(); checkAvailability(); });
    document.getElementById('num_guests').addEventListener('change', calculatePrice);
    document.getElementById('num_guests').addEventListener('input', calculatePrice);
    document.getElementById('num_children').addEventListener('change', calculatePrice);
    document.getElementById('num_children').addEventListener('input', calculatePrice);

    // 初期表示時に計算
    calculatePrice();
    checkAvailability();
</script>

<?php require_once 'admin_footer.php'; ?>