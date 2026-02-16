<?php
require_once 'admin_check.php';

// Check if Manager or Staff
// Staff needs to manage customers.
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$message = '';
$error = '';
$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$user_id) {
    header('Location: users.php');
    exit();
}

// ターゲットユーザーの情報を先に取得（権限チェックのため）
try {
    $stmt_target = $dbh->prepare("SELECT * FROM users WHERE id = :id");
    $stmt_target->execute([':id' => $user_id]);
    $target_user = $stmt_target->fetch(PDO::FETCH_ASSOC);

    if (!$target_user) {
        // 存在しないユーザー
        header('Location: users.php');
        exit();
    }
} catch (PDOException $e) {
    error_log("User detail error: " . $e->getMessage());
    $_SESSION['error'] = 'データの取得中にエラーが発生しました。';
    header('Location: users.php');
    exit();
}

// 権限チェック: Staffは一般ユーザー(ROLE_USER)以外を操作できない
if ($_SESSION['user']['role'] != ROLE_MANAGER) {
    // ターゲットが管理者やスタッフの場合、アクセス拒否（または閲覧のみにするが、ここでは編集画面なので拒否が安全）
    if ($target_user['role'] != ROLE_USER) {
        $_SESSION['error_message'] = "権限がありません。スタッフは一般ユーザーのみ管理できます。";
        header('Location: users.php');
        exit();
    }
}

// ユーザー更新処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    validate_csrf_token();
    $name = filter_input(INPUT_POST, 'name');
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $phone = filter_input(INPUT_POST, 'phone');
    $notes = filter_input(INPUT_POST, 'notes');

    // ロールの処理: マネージャー以外は変更不可（元の値を維持）
    if ($_SESSION['user']['role'] == ROLE_MANAGER) {
        $role = filter_input(INPUT_POST, 'role', FILTER_VALIDATE_INT);
    } else {
        $role = $target_user['role']; // 強制的に元の値を使用
    }

    // Role validation
    if ($name && $email && in_array($role, [ROLE_USER, ROLE_MANAGER, ROLE_STAFF, ROLE_CLEANER], true)) {

        try {
            $sql = "UPDATE users SET `name` = :name, `email` = :email, `phone` = :phone, `role` = :role, `notes` = :notes WHERE `id` = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':name', $name, PDO::PARAM_STR);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt->bindParam(':phone', $phone, PDO::PARAM_STR);
            $stmt->bindParam(':role', $role, PDO::PARAM_INT);
            $stmt->bindParam(':notes', $notes, PDO::PARAM_STR);
            $stmt->bindParam(':id', $user_id, PDO::PARAM_INT);

            if ($stmt->execute()) {
                $message = "ユーザー情報を更新しました。";

                // Log action
                log_admin_action($dbh, $_SESSION['user']['id'], 'update_user', [
                    'target_user_id' => $user_id,
                    'name' => $name,
                    'role' => $role
                ]);

                // 最新の状態に更新
                $target_user['name'] = $name;
                $target_user['email'] = $email;
                $target_user['phone'] = $phone;
                $target_user['role'] = $role;
                $target_user['notes'] = $notes;
            } else {
                $error = "更新に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "データベースエラー: " . h($e->getMessage());
        }
    } else {
        $error = "必須項目（氏名、メールアドレス）が正しく入力されていないか、不正な権限が選択されました。";
    }
}

// パスワード変更処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_password'])) {
    validate_csrf_token();
    // 権限チェックは冒頭で行われているため、ここに来る時点で StaffはUserのみ操作可能

    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($new_password) || empty($confirm_password)) {
        $error = "パスワードを入力してください。";
    } elseif ($new_password !== $confirm_password) {
        $error = "パスワードが一致しません。";
    } elseif (strlen($new_password) < 8) {
        $error = "パスワードは8文字以上で入力してください。";
    } else {
        try {
            $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
            $sql = "UPDATE users SET password = :password WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':password', $password_hash, PDO::PARAM_STR);
            $stmt->bindParam(':id', $user_id, PDO::PARAM_INT);

            if ($stmt->execute()) {
                $message = "パスワードを変更しました。";
                log_admin_action($dbh, $_SESSION['user']['id'], 'update_password', ['target_user_id' => $user_id]);
            } else {
                $error = "パスワード変更に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "データベースエラー: " . h($e->getMessage());
        }
    }
}

// ユーザー削除処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_user'])) {
    validate_csrf_token();
    // 権限チェック済み (StaffはUserのみ)

    if ($user_id == $_SESSION['user']['id']) {
        $error = "自分自身を削除することはできません。";
    } else {
        try {
            $sql = "DELETE FROM users WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':id', $user_id, PDO::PARAM_INT);
            if ($stmt->execute()) {
                $_SESSION['message'] = "ユーザーID " . h($user_id) . " を削除しました。";
                log_admin_action($dbh, $_SESSION['user']['id'], 'delete_user', ['target_user_id' => $user_id]);
                header('Location: users.php');
                exit();
            } else {
                $error = "削除に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "データベースエラー: " . h($e->getMessage());
        }
    }
}

// ユーザー変数をview用にセット
$user = $target_user;

// 予約履歴取得
$user_bookings = [];
if ($user) {
    try {
        $sql = "SELECT
                    b.id,
                    r.name AS room_name,
                    b.check_in_date,
                    b.check_out_date,
                    b.total_price,
                    b.status
                FROM bookings AS b
                JOIN booking_rooms AS br ON b.id = br.booking_id
                JOIN rooms AS r ON br.room_id = r.id
                WHERE b.user_id = :user_id
                ORDER BY b.check_in_date DESC";
        $stmt = $dbh->prepare($sql);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->execute();
        $user_bookings = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // 予約履歴取得失敗は致命的ではないためエラーメッセージを表示しつつ続行
        $error .= " 予約履歴の取得に失敗しました。";
    }
}

$csrf_token = generate_csrf_token();
require_once 'admin_header.php';
?>

<!-- Tailwind Layout -->
<div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">顧客詳細・編集</h2>
        <a href="users.php" class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> 戻る
        </a>
    </div>

    <?php if ($message): ?>
        <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($message); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <?php if ($user): ?>
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
            <!-- Left Column: Forms -->
            <div class="lg:col-span-2 space-y-8">

                <!-- Basic Info Form -->
                <div
                    class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
                    <h3
                        class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
                        基本情報</h3>
                    <form action="user_detail.php?id=<?php echo h($user_id); ?>" method="post" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">ID</label>
                                <input type="text" value="<?php echo h($user['id']); ?>" readonly
                                    class="block w-full rounded-md border-gray-300 bg-gray-50 text-gray-500 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">登録日</label>
                                <input type="text" value="<?php echo h($user['created_at']); ?>" readonly
                                    class="block w-full rounded-md border-gray-300 bg-gray-50 text-gray-500 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">氏名 <span
                                    class="text-red-500">*</span></label>
                            <input type="text" name="name" value="<?php echo h($user['name']); ?>" required
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">メールアドレス <span
                                        class="text-red-500">*</span></label>
                                <input type="email" name="email" value="<?php echo h($user['email']); ?>" required
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">電話番号</label>
                                <input type="text" name="phone" value="<?php echo h($user['phone'] ?? ''); ?>"
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">権限</label>
                            <?php if ($_SESSION['user']['role'] == ROLE_MANAGER): ?>
                                <select name="role"
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                                    <option value="<?php echo ROLE_USER; ?>" <?php echo $user['role'] == ROLE_USER ? 'selected' : ''; ?>>一般ユーザー</option>
                                    <option value="<?php echo ROLE_MANAGER; ?>" <?php echo $user['role'] == ROLE_MANAGER ? 'selected' : ''; ?>>管理者 (Manager)</option>
                                    <option value="<?php echo ROLE_STAFF; ?>" <?php echo $user['role'] == ROLE_STAFF ? 'selected' : ''; ?>>フロント (Staff)</option>
                                    <option value="<?php echo ROLE_CLEANER; ?>" <?php echo $user['role'] == ROLE_CLEANER ? 'selected' : ''; ?>>清掃 (Cleaner)</option>
                                </select>
                            <?php else: ?>
                                <?php
                                $role_name = '一般ユーザー';
                                if ($user['role'] == ROLE_MANAGER)
                                    $role_name = '管理者';
                                elseif ($user['role'] == ROLE_STAFF)
                                    $role_name = 'フロント';
                                elseif ($user['role'] == ROLE_CLEANER)
                                    $role_name = '清掃';
                                ?>
                                <input type="text" value="<?php echo h($role_name); ?>" readonly
                                    class="block w-full rounded-md border-gray-300 bg-gray-50 text-gray-500 shadow-sm dark:bg-gray-800 dark:border-gray-700 dark:text-gray-400">
                            <?php endif; ?>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">特記事項
                                (Notes)</label>
                            <textarea name="notes" rows="4"
                                class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"><?php echo h($user['notes'] ?? ''); ?></textarea>
                        </div>

                        <div class="pt-2 text-right">
                            <button type="submit" name="update_user"
                                class="bg-green-600 hover:bg-green-700 text-white font-bold py-2 px-6 rounded-lg shadow transition">
                                更新する
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Password Change Form -->
                <div
                    class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
                    <h3
                        class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
                        パスワード変更</h3>
                    <form action="user_detail.php?id=<?php echo h($user_id); ?>" method="post" class="space-y-4">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label
                                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">新しいパスワード</label>
                                <input type="password" name="new_password" required
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            </div>
                            <div>
                                <label
                                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">パスワード確認</label>
                                <input type="password" name="confirm_password" required
                                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            </div>
                        </div>

                        <div class="pt-2 text-right">
                            <button type="submit" name="update_password"
                                class="bg-yellow-500 hover:bg-yellow-600 text-white font-bold py-2 px-6 rounded-lg shadow transition">
                                変更する
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Account Actions -->
                <div
                    class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
                    <h3
                        class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
                        アカウント操作</h3>
                    <form action="user_detail.php?id=<?php echo h($user_id); ?>" method="post"
                        onsubmit="return confirm('本当にこのユーザーを削除しますか？\nこの操作は取り消せません。');">
                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                        <button type="submit" name="delete_user"
                            class="bg-red-500 hover:bg-red-600 text-white font-bold py-2 px-6 rounded-lg shadow transition">
                            このユーザーを削除
                        </button>
                    </form>
                </div>

            </div>

            <!-- Right Column: Booking History -->
            <div class="lg:col-span-1">
                <div
                    class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6 sticky top-24">
                    <h3
                        class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
                        予約履歴</h3>

                    <div class="overflow-y-auto max-h-[600px] pr-1">
                        <?php if (empty($user_bookings)): ?>
                            <p class="text-gray-500 dark:text-gray-400 text-center py-4">履歴はありません。</p>
                        <?php else: ?>
                            <div class="space-y-4">
                                <?php foreach ($user_bookings as $booking): ?>
                                    <div
                                        class="p-4 rounded-lg border <?php echo $booking['status'] === 'confirmed' ? 'border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-800' : 'border-red-100 bg-red-50 dark:border-red-900 dark:bg-red-900/10'; ?>">
                                        <div class="flex justify-between items-start mb-2">
                                            <span class="text-xs font-mono text-gray-400">#<?php echo h($booking['id']); ?></span>
                                            <span
                                                class="<?php echo $booking['status'] === 'confirmed' ? 'text-green-600 bg-green-100 dark:bg-green-900/30 dark:text-green-400' : 'text-red-600 bg-red-100 dark:bg-red-900/30 dark:text-red-400'; ?> text-xs px-2 py-0.5 rounded font-medium">
                                                <?php echo h($booking['status'] === 'confirmed' ? '確定' : 'キャンセル'); ?>
                                            </span>
                                        </div>
                                        <div class="mb-2">
                                            <p class="font-bold text-gray-800 dark:text-gray-100">
                                                <?php echo h($booking['room_name']); ?>
                                            </p>
                                            <p class="text-sm text-gray-600 dark:text-gray-400 flex items-center gap-1 mt-1">
                                                <span class="material-icons text-sm">calendar_today</span>
                                                <?php echo h(date('Y/m/d', strtotime($booking['check_in_date']))); ?>
                                                <span class="text-gray-400">~</span>
                                                <?php echo h(date('m/d', strtotime($booking['check_out_date']))); ?>
                                            </p>
                                        </div>
                                        <div class="text-right">
                                            <a href="edit_booking.php?id=<?php echo h($booking['id']); ?>"
                                                class="text-sm text-primary hover:text-blue-800 font-medium">詳細を確認 &rarr;</a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require_once 'admin_footer.php'; ?>