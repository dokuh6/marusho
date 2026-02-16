<?php
require_once 'includes/init.php';

$errors = [];
$success_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    // フォームからの入力を取得
    $name = filter_input(INPUT_POST, 'name');
    $email = filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL);
    $password = filter_input(INPUT_POST, 'password');
    $password_confirm = filter_input(INPUT_POST, 'password_confirm');
    $phone = filter_input(INPUT_POST, 'phone');

    // バリデーション
    if (empty($name)) {
        $errors[] = t('register_error_name');
    }
    if (!$email) {
        $errors[] = t('register_error_email');
    }
    if (empty($password) || mb_strlen($password) < 8) {
        $errors[] = t('register_error_password_length');
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        // パスワード強度チェック: 英字と数字の両方を含む必要がある
        $errors[] = t('register_error_password_strength') ?? 'パスワードには英字と数字の両方を含めてください。';
    }
    if ($password !== $password_confirm) {
        $errors[] = t('register_error_password_mismatch');
    }

    if ($phone && mb_strlen($phone) > 20) {
        $errors[] = 'Phone number must be within 20 characters.';
    }

    // メールアドレスの重複チェック
    if (empty($errors)) {
        try {
            $sql = "SELECT COUNT(*) FROM users WHERE email = :email";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt->execute();
            if ($stmt->fetchColumn() > 0) {
                $errors[] = t('register_error_email_in_use');
            }
        } catch (PDOException $e) {
            $errors[] = t('error_db');
        }
    }

    // エラーがなければユーザー登録
    if (empty($errors)) {
        try {
            // パスワードをハッシュ化
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $current_time = date('Y-m-d H:i:s');
            $notes_default = "";
            $phone_val = $phone ? $phone : "";

            $sql = "INSERT INTO users (`name`, `email`, `password`, `phone`, `role`, `notes`, `created_at`, `updated_at`)
                    VALUES (:name, :email, :password, :phone, 0, :notes, :created_at, :updated_at)";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':name', $name, PDO::PARAM_STR);
            $stmt->bindParam(':email', $email, PDO::PARAM_STR);
            $stmt->bindParam(':password', $hashed_password, PDO::PARAM_STR);
            $stmt->bindParam(':phone', $phone_val, PDO::PARAM_STR);
            $stmt->bindParam(':notes', $notes_default, PDO::PARAM_STR);
            $stmt->bindParam(':created_at', $current_time, PDO::PARAM_STR);
            $stmt->bindParam(':updated_at', $current_time, PDO::PARAM_STR);

            if ($stmt->execute()) {
                // 登録成功 - ウェルカムメール送信 (テンプレート使用)
                try {
                    // ログインURLを生成
                    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'];
                    $login_url = $protocol . '://' . $host . dirname($_SERVER['REQUEST_URI']) . '/login.php';

                    // テンプレートを使用して送信
                    $placeholders = [
                        'name' => h($name),
                        'login_url' => $login_url
                    ];

                    $mail_result = send_email_template($email, 'user_registered', $placeholders, $dbh);

                    if (!$mail_result) {
                        error_log("Welcome email failed for user: " . $email);
                    }
                } catch (Exception $e) {
                    error_log("Welcome email exception: " . $e->getMessage());
                }

                $_SESSION['success_message'] = "login_success_message";
                header('Location: login.php');
                exit();
            } else {
                $errors[] = t('register_error_failed');
            }

        } catch (PDOException $e) {
            $errors[] = t('error_db');
        }
    }
}

$csrf_token = generate_csrf_token();
require_once 'includes/header.php';
?>

<div class="min-h-screen bg-brand-bg flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8 relative">
    <div class="texture-overlay"></div>

    <div
        class="max-w-4xl w-full bg-white rounded-2xl shadow-2xl overflow-hidden flex relative z-10 flex-col md:flex-row-reverse animate-fade-in-up">

        <!-- Right Side: Image -->
        <div class="hidden md:block md:w-1/2 relative">
            <img src="assets/images/room_deluxe.jpg" alt="Register" class="absolute inset-0 w-full h-full object-cover">
            <div class="absolute inset-0 bg-brand-dark/40 mix-blend-multiply"></div>
            <div class="absolute bottom-0 left-0 p-12 text-white z-10">
                <h2 class="text-4xl font-display font-bold mb-4">
                    <?php echo h(t('register_welcome_title') ?? 'Join Us'); ?>
                </h2>
                <p class="text-lg font-serif opacity-90">
                    <?php echo h(t('register_welcome_desc') ?? 'Create an account to book your stay and enjoy exclusive benefits.'); ?>
                </p>
            </div>
        </div>

        <!-- Left Side: Form -->
        <div class="w-full md:w-1/2 p-8 md:p-12">
            <div class="text-center md:text-left mb-8">
                <h1 class="text-3xl font-bold text-brand-dark mb-2"><?php echo h(t('register_title')); ?></h1>
                <p class="text-gray-500 text-sm">
                    <?php echo h(t('register_desc') ?? 'Please fill in your details to register.'); ?>
                </p>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="bg-red-50 text-brand-red p-4 rounded-lg mb-6 flex items-start gap-2 animate-fade-in-up">
                    <span class="material-icons text-red-500 mt-0.5">error</span>
                    <ul class="list-disc list-inside text-sm">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo h($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form action="register.php" method="POST" class="space-y-4">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                <div>
                    <label for="name" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_name')); ?> <span class="text-brand-red">*</span>
                    </label>
                    <div class="relative group">
                        <span
                            class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                            <span class="material-icons">person</span>
                        </span>
                        <input type="text" id="name" name="name" required
                            class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="Yamada Taro" value="<?php echo h($name ?? ''); ?>">
                    </div>
                </div>

                <div>
                    <label for="email" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_email')); ?> <span class="text-brand-red">*</span>
                    </label>
                    <div class="relative group">
                        <span
                            class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                            <span class="material-icons">email</span>
                        </span>
                        <input type="email" id="email" name="email" required
                            class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="your@email.com" value="<?php echo h($email ?? ''); ?>">
                    </div>
                </div>

                <div>
                    <label for="phone" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_tel')); ?>
                    </label>
                    <div class="relative group">
                        <span
                            class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                            <span class="material-icons">phone</span>
                        </span>
                        <input type="tel" id="phone" name="phone"
                            class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="090-1234-5678" value="<?php echo h($phone ?? ''); ?>">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="password" class="block text-sm font-bold text-gray-700 mb-1">
                            <?php echo h(t('form_password')); ?> <span class="text-brand-red">*</span>
                        </label>
                        <div class="relative group">
                            <span
                                class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                                <span class="material-icons">lock</span>
                            </span>
                            <input type="password" id="password" name="password" required
                                class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                                placeholder="8+ chars">
                        </div>
                    </div>
                    <div>
                        <label for="password_confirm" class="block text-sm font-bold text-gray-700 mb-1">
                            <?php echo h(t('form_password_confirm')); ?> <span class="text-brand-red">*</span>
                        </label>
                        <div class="relative group">
                            <span
                                class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                                <span class="material-icons">lock_clock</span>
                            </span>
                            <input type="password" id="password_confirm" name="password_confirm" required
                                class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                                placeholder="Confirm">
                        </div>
                    </div>
                </div>

                <button type="submit"
                    class="w-full btn-primary justify-center text-lg py-3 mt-4 shadow-lg hover:shadow-xl transform hover:-translate-y-0.5 transition-all duration-300">
                    <span class="material-icons mr-2">person_add</span>
                    <?php echo h(t('btn_register')); ?>
                </button>
            </form>

            <div class="mt-6 pt-6 border-t border-gray-100 text-center">
                <p class="text-sm text-gray-500 mb-2">
                    <?php echo h(t('register_have_account') ?? "Already have an account?"); ?>
                </p>
                <a href="login.php" class="text-brand-gold hover:text-brand-dark font-bold transition-colors">
                    <?php echo h(t('btn_login')); ?>
                </a>
            </div>

            <!-- Trust Badge -->
            <div class="mt-8 pt-6 border-t border-gray-100 flex justify-center text-xs text-gray-400">
                <span class="flex items-center gap-1">
                    <i class="material-icons text-xs">verified_user</i>
                    <?php echo h(t('secure_registration') ?? 'Secure Registration'); ?>
                </span>
            </div>
        </div>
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