<?php
require_once 'includes/init.php';

$errors = [];
$success_message = '';
$token = filter_input(INPUT_GET, 'token');
$valid_token = false;

// POSTの場合はフォームからトークンを取得
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = filter_input(INPUT_POST, 'token');
}

// トークンの検証
if ($token) {
    try {
        $stmt = $dbh->prepare("SELECT id FROM users WHERE reset_token = :token AND reset_expires_at > NOW()");
        $stmt->execute([':token' => $token]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user) {
            $valid_token = true;
        } else {
            $errors[] = t('error_invalid_token') . ' ' . t('error_token_expired');
        }
    } catch (PDOException $e) {
        error_log($e->getMessage());
        $errors[] = t('error_db');
    }
} else {
    $errors[] = t('error_invalid_token');
}

// パスワード更新処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $valid_token) {
    validate_csrf_token();

    $password = $_POST['password'];
    $password_confirm = $_POST['password_confirm'];

    if (strlen($password) < 8) {
        $errors[] = t('register_error_password_length');
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        // パスワード強度チェック: 英字と数字の両方を含む必要がある
        $errors[] = t('register_error_password_strength') ?? 'パスワードには英字と数字の両方を含めてください。';
    } elseif ($password !== $password_confirm) {
        $errors[] = t('register_error_password_mismatch');
    }

    if (empty($errors)) {
        try {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);

            $update_stmt = $dbh->prepare("UPDATE users SET password = :password, reset_token = NULL, reset_expires_at = NULL WHERE id = :id");
            $update_stmt->execute([
                ':password' => $hashed_password,
                ':id' => $user['id']
            ]);

            $success_message = t('reset_success_desc');
            $valid_token = false; // 処理完了後はフォームを隠すため
        } catch (PDOException $e) {
            error_log($e->getMessage());
            $errors[] = t('error_db');
        }
    }
}

require_once 'includes/header.php';
?>

<div class="min-h-[70vh] flex items-center justify-center bg-brand-bg py-12 px-4 relative">
    <div class="texture-overlay"></div>

    <div
        class="max-w-md w-full bg-white rounded-2xl shadow-2xl p-8 border border-gray-100 relative z-10 animate-fade-in-up">

        <div class="text-center mb-8">
            <h2 class="text-2xl font-bold text-brand-dark mb-4">
                <?php echo h(t('reset_password_title')); ?>
            </h2>
        </div>

        <?php if ($success_message): ?>
            <div class="bg-green-50 border border-green-200 text-green-700 p-6 rounded-lg text-center mb-6">
                <div
                    class="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="material-icons">check_circle</span>
                </div>
                <h3 class="font-bold text-lg mb-2 text-brand-dark"><?php echo h(t('reset_success_title')); ?></h3>
                <p class="text-sm mb-6"><?php echo h($success_message); ?></p>
                <a href="login.php" class="btn-primary inline-flex items-center gap-2 px-6">
                    <span class="material-icons text-sm">login</span>
                    <?php echo h(t('nav_login')); ?>
                </a>
            </div>
        <?php elseif ($valid_token): ?>
            <p class="text-gray-500 text-sm mb-6 text-center">
                <?php echo h(t('reset_password_desc') ?? 'Create a new secure password.'); ?>
            </p>

            <?php if (!empty($errors)): ?>
                <div class="bg-red-50 border border-red-200 text-brand-red p-4 rounded-lg mb-6 text-sm flex items-start gap-2">
                    <span class="material-icons text-red-500 mt-0.5">error</span>
                    <ul class="list-disc list-inside">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo h($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="reset_password.php" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">
                <input type="hidden" name="token" value="<?php echo h($token); ?>">

                <div>
                    <label for="password" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_password')); ?> <span class="text-xs font-normal text-gray-400">(Min 8
                            chars)</span>
                    </label>
                    <div class="relative group">
                        <input type="password" id="password" name="password" required minlength="8"
                            class="input-field pr-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="••••••••">
                        <button type="button"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none"
                            onclick="togglePassword('password', this)">
                            <span class="material-icons">visibility</span>
                        </button>
                    </div>
                </div>

                <div>
                    <label for="password_confirm" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_password_confirm')); ?>
                    </label>
                    <div class="relative group">
                        <input type="password" id="password_confirm" name="password_confirm" required minlength="8"
                            class="input-field pr-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="••••••••">
                        <button type="button"
                            class="absolute inset-y-0 right-0 px-3 flex items-center text-gray-400 hover:text-gray-600 focus:outline-none"
                            onclick="togglePassword('password_confirm', this)">
                            <span class="material-icons">visibility</span>
                        </button>
                    </div>
                </div>

                <button type="submit"
                    class="w-full btn-primary justify-center shadow-lg hover:shadow-xl transform hover:-translate-y-0.5 transition-all duration-300">
                    <?php echo h(t('btn_reset_password')); ?>
                </button>
            </form>

        <?php else: ?>
            <div class="bg-red-50 border border-red-200 text-brand-red p-6 rounded-lg text-center mb-6">
                <div class="w-12 h-12 bg-red-100 text-brand-red rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="material-icons">error_outline</span>
                </div>
                <h3 class="font-bold text-lg mb-2"><?php echo h(t('link_invalid_title')); ?></h3>
                <p class="text-sm mb-2">
                    <?php foreach ($errors as $error)
                        echo h($error) . "<br>"; ?>
                </p>
                <div class="mt-4">
                    <a href="forgot_password.php" class="btn-outline text-brand-red border-brand-red hover:bg-red-50">
                        <?php echo h(t('btn_try_again')); ?>
                    </a>
                </div>
            </div>
            <div class="text-center">
                <a href="login.php"
                    class="text-sm text-gray-500 hover:text-brand-dark transition-colors flex items-center justify-center gap-1">
                    <span class="material-icons text-sm">home</span>
                    <?php echo h(t('nav_back_to_login')); ?>
                </a>
            </div>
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