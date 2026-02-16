<?php
require_once 'includes/init.php';

// ログインチェック
if (!isset($_SESSION['user'])) {
    $_SESSION['error_message'] = t('change_password_login_required');
    header('Location: login.php');
    exit();
}

require_once 'includes/header.php';

$csrf_token = generate_csrf_token();
$error = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if (empty($current_password) || empty($new_password) || empty($confirm_password)) {
        $error = t('change_password_error_required');
    } elseif ($new_password !== $confirm_password) {
        $error = t('change_password_error_mismatch');
    } elseif (strlen($new_password) < 8) {
        $error = t('change_password_error_length');
    } elseif (!preg_match('/[A-Za-z]/', $new_password) || !preg_match('/[0-9]/', $new_password)) {
        // パスワード強度チェック: 英字と数字の両方を含む必要がある
        $error = t('register_error_password_strength') ?? 'パスワードには英字と数字の両方を含めてください。';
    } else {
        // 現在のパスワードを確認
        try {
            $sql = "SELECT password FROM users WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':id', $_SESSION['user']['id'], PDO::PARAM_INT);
            $stmt->execute();
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($current_password, $user['password'])) {
                // パスワード更新
                $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $update_sql = "UPDATE users SET password = :password WHERE id = :id";
                $update_stmt = $dbh->prepare($update_sql);
                $update_stmt->bindParam(':password', $new_password_hash, PDO::PARAM_STR);
                $update_stmt->bindParam(':id', $_SESSION['user']['id'], PDO::PARAM_INT);

                if ($update_stmt->execute()) {
                    $message = t('change_password_success');
                } else {
                    $error = t('change_password_error_update');
                }
            } else {
                $error = t('change_password_error_wrong');
            }
        } catch (PDOException $e) {
            $error = t('error_db') . ": " . h($e->getMessage());
        }
    }
}
?>

<div class="min-h-[70vh] flex items-center justify-center bg-brand-bg py-12 px-4 relative">
    <div class="texture-overlay"></div>

    <div class="max-w-md w-full bg-white rounded-xl shadow-2xl p-8 border border-gray-100 relative z-10">
        <h2 class="text-2xl font-bold mb-6 text-center text-brand-dark flex items-center justify-center gap-2">
            <span class="material-icons text-brand-gold">lock_reset</span>
            <?php echo h(t('change_password_title')); ?>
        </h2>

        <?php if ($message): ?>
            <div class="mb-6 p-6 rounded-lg bg-green-50 text-green-700 border border-green-200 text-center">
                <div
                    class="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="material-icons">check_circle</span>
                </div>
                <p class="mb-6 font-bold"><?php echo h($message); ?></p>
                <a href="mypage.php" class="btn-primary w-full justify-center">
                    <?php echo h(t('btn_back_to_mypage')); ?>
                </a>
            </div>
        <?php else: ?>

            <?php if ($error): ?>
                <div class="mb-6 p-4 rounded-lg bg-red-50 text-brand-red border border-red-200 text-sm flex items-center gap-2">
                    <span class="material-icons">error</span>
                    <p><?php echo h($error); ?></p>
                </div>
            <?php endif; ?>

            <form action="change_password.php" method="POST" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                <div>
                    <label for="current_password" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('change_password_current')); ?>
                    </label>
                    <div class="relative">
                        <input type="password" id="current_password" name="current_password" required
                            class="input-field pr-10">
                        <button type="button"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none"
                            onclick="togglePassword('current_password', this)">
                            <span class="material-icons">visibility</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="new_password" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('change_password_new')); ?> <span class="text-xs font-normal text-gray-400">(Min 8
                            chars)</span>
                    </label>
                    <div class="relative">
                        <input type="password" id="new_password" name="new_password" required minlength="8"
                            class="input-field pr-10">
                        <button type="button"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none"
                            onclick="togglePassword('new_password', this)">
                            <span class="material-icons">visibility</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="confirm_password" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('change_password_confirm')); ?>
                    </label>
                    <div class="relative">
                        <input type="password" id="confirm_password" name="confirm_password" required minlength="8"
                            class="input-field pr-10">
                        <button type="button"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none"
                            onclick="togglePassword('confirm_password', this)">
                            <span class="material-icons">visibility</span>
                        </button>
                    </div>
                </div>

                <div class="flex gap-4 pt-4">
                    <a href="mypage.php" class="w-1/2 btn-outline flex items-center justify-center">
                        <?php echo h(t('change_password_cancel')); ?>
                    </a>
                    <button type="submit" class="w-1/2 btn-primary justify-center shadow-lg">
                        <?php echo h(t('change_password_btn')); ?>
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<script>
    function togglePassword(inputId, btn) {
        const input = document.getElementById(inputId);
        const icon = btn.querySelector('.material-icons');
        if (input.type === 'password') {
            input.type = 'text';
            icon.textContent = 'visibility_off';
        } else {
            input.type = 'password';
            icon.textContent = 'visibility';
        }
    }
</script>

<?php require_once 'includes/footer.php'; ?>