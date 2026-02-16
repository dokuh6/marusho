<?php
require_once 'includes/init.php';

$errors = [];
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);

    if (!$email) {
        $errors[] = t('register_error_email');
    } else {
        try {
            $stmt = $dbh->prepare("SELECT id, name FROM users WHERE email = :email");
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user) {
                $token = bin2hex(random_bytes(32));
                $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

                $update_stmt = $dbh->prepare("UPDATE users SET reset_token = :token, reset_expires_at = :expires_at WHERE id = :id");
                $update_stmt->execute([
                    ':token' => $token,
                    ':expires_at' => $expires_at,
                    ':id' => $user['id']
                ]);

                $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                $reset_link = $protocol . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/reset_password.php?token=' . $token;

                $placeholders = ['reset_link' => $reset_link];
                if (send_email_template($email, 'password_reset', $placeholders, $dbh)) {
                    $success_message = t('email_sent_desc');
                } else {
                    $errors[] = t('error_db');
                }
            } else {
                // ユーザーが存在しない場合でも同じメッセージを表示（メールアドレスの存在有無を隠す）
                $success_message = t('email_sent_desc');
            }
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

    <div class="max-w-md w-full bg-white rounded-xl shadow-2xl p-8 border border-gray-100 relative z-10">
        <h2 class="text-2xl font-bold text-center text-brand-dark mb-2">
            <?php echo h(t('forgot_password_title')); ?>
        </h2>
        <p class="text-center text-gray-500 text-sm mb-8">
            <?php echo h(t('forgot_password_desc') ?? 'Enter your email to receive a reset link.'); ?>
        </p>

        <?php if ($success_message): ?>
            <div class="bg-green-50 text-green-700 p-6 rounded-lg text-center mb-6 border border-green-200">
                <div
                    class="w-12 h-12 bg-green-100 text-green-600 rounded-full flex items-center justify-center mx-auto mb-3">
                    <span class="material-icons">check</span>
                </div>
                <h3 class="font-bold text-lg mb-2"><?php echo h(t('email_sent_title')); ?></h3>
                <p class="text-sm"><?php echo h($success_message); ?></p>
            </div>
            <div class="text-center">
                <a href="login.php" class="btn-primary inline-flex items-center gap-2">
                    <span class="material-icons text-sm">arrow_back</span>
                    <?php echo h(t('login_title')); ?>
                </a>
            </div>
        <?php else: ?>

            <?php if (!empty($errors)): ?>
                <div class="bg-red-50 text-brand-red p-4 rounded-lg mb-6 text-sm border border-red-200">
                    <ul class="list-disc list-inside">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo h($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="forgot_password.php" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">

                <div>
                    <label for="email" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_email')); ?>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                            <span class="material-icons text-lg">email</span>
                        </span>
                        <input type="email" id="email" name="email" required class="input-field pl-10"
                            placeholder="your@email.com">
                    </div>
                </div>

                <button type="submit" class="w-full btn-primary justify-center shadow-lg">
                    <?php echo h(t('btn_send_reset_link')); ?>
                </button>
            </form>

            <div class="mt-8 text-center bg-gray-50 p-4 -mx-8 -mb-8 rounded-b-xl border-t border-gray-100">
                <a href="login.php"
                    class="text-sm text-gray-500 hover:text-brand-dark transition-colors flex items-center justify-center gap-1">
                    <span class="material-icons text-sm">arrow_back</span>
                    <?php echo h(t('nav_back_to_login')); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>