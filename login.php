<?php
require_once 'includes/init.php';

$errors = [];

// 登録完了メッセージがあれば取得
$success_message = '';
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF対策: トークン検証
    validate_csrf_token();

    // フォーム入力を取得
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $ip_address = $_SERVER['REMOTE_ADDR'];
    $limit_time = date('Y-m-d H:i:s', strtotime('-30 minutes'));
    $max_attempts = 5;

    try {
        // Check rate limit
        $stmt_check = $dbh->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = :ip AND attempt_time > :limit_time AND is_success = 0");
        $stmt_check->execute([':ip' => $ip_address, ':limit_time' => $limit_time]);
        $attempts = $stmt_check->fetchColumn();

        if ($attempts >= $max_attempts) {
            $errors[] = t('login_error_rate_limit') ?? "Too many login attempts. Please try again later.";
        } else {
            // Attempt Login
            if (!$email || empty($password)) {
                $errors[] = t('login_error_no_input');
            } else {
                // メールアドレスでユーザーを検索
                $sql = "SELECT * FROM users WHERE email = :email";
                $stmt = $dbh->prepare($sql);
                $stmt->bindParam(':email', $email, PDO::PARAM_STR);
                $stmt->execute();
                $user = $stmt->fetch(PDO::FETCH_ASSOC);

                // ユーザーが存在し、パスワードが一致するか検証
                if ($user && password_verify($password, $user['password'])) {
                    // Login Success
                    $stmt_log = $dbh->prepare("INSERT INTO login_attempts (ip_address, is_success) VALUES (:ip, 1)");
                    $stmt_log->execute([':ip' => $ip_address]);

                    // ログイン成功
                    session_regenerate_id(true); // セッション固定化攻撃対策
                    // Update session to match user_id check in header
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['user'] = [
                        'id' => $user['id'],
                        'name' => $user['name'],
                        'role' => $user['role']
                    ];

                    // ログ記録 (Application Log)
                    log_admin_action($dbh, $user['id'], 'login', ['ip' => $ip_address]);

                    // 管理者・スタッフ・清掃員であれば管理者ページへ、一般ユーザーはマイページへ
                    if ($user['role'] == ROLE_MANAGER || $user['role'] == ROLE_STAFF || $user['role'] == ROLE_CLEANER) {
                        header('Location: admin/index.php');
                    } else {
                        header('Location: mypage.php');
                    }
                    exit();
                } else {
                    // Login Failed
                    $errors[] = t('login_error_wrong_credentials');

                    // Log failure
                    $stmt_log = $dbh->prepare("INSERT INTO login_attempts (ip_address, is_success) VALUES (:ip, 0)");
                    $stmt_log->execute([':ip' => $ip_address]);
                }
            }
        }
    } catch (PDOException $e) {
        $errors[] = t('error_db');
        error_log("Login DB Error: " . $e->getMessage());
    }
}

$csrf_token = generate_csrf_token();
require_once 'includes/header.php';
?>

<div class="min-h-screen bg-brand-bg flex items-center justify-center py-12 px-4 sm:px-6 lg:px-8 relative">
    <div class="texture-overlay"></div>

    <div
        class="max-w-4xl w-full bg-white rounded-2xl shadow-2xl overflow-hidden flex relative z-10 flex-col md:flex-row">

        <!-- Left Side: Image -->
        <div class="hidden md:block md:w-1/2 relative">
            <img src="assets/images/entrance.jpg" alt="Login" class="absolute inset-0 w-full h-full object-cover">
            <div class="absolute inset-0 bg-brand-dark/40 mix-blend-multiply"></div>
            <div class="absolute bottom-0 left-0 p-12 text-white z-10">
                <h2 class="text-4xl font-display font-bold mb-4">
                    <?php echo h(t('login_welcome_title') ?? 'Welcome Back'); ?>
                </h2>
                <p class="text-lg font-serif opacity-90">
                    <?php echo h(t('login_welcome_desc') ?? 'Sign in to manage your bookings and view your history.'); ?>
                </p>
            </div>
        </div>

        <!-- Right Side: Form -->
        <div class="w-full md:w-1/2 p-8 md:p-12 flex flex-col justify-center">
            <div class="text-center md:text-left mb-8">
                <h1 class="text-3xl font-bold text-brand-dark mb-2"><?php echo h(t('login_title')); ?></h1>
                <p class="text-gray-500 text-sm">
                    <?php echo h(t('login_desc') ?? 'Please enter your email and password.'); ?>
                </p>
            </div>

            <?php if ($success_message): ?>
                <div class="bg-green-50 text-green-700 p-4 rounded-lg mb-6 flex items-center gap-2 animate-fade-in-up">
                    <span class="material-icons text-green-500">check_circle</span>
                    <span><?php echo h(t($success_message)); ?></span>
                </div>
            <?php endif; ?>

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

            <form action="login.php" method="POST" class="space-y-6">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                <div>
                    <label for="email" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_email')); ?>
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
                    <label for="password" class="block text-sm font-bold text-gray-700 mb-1">
                        <?php echo h(t('form_password')); ?>
                    </label>
                    <div class="relative group">
                        <span
                            class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400 group-focus-within:text-brand-gold transition-colors">
                            <span class="material-icons">lock</span>
                        </span>
                        <input type="password" id="password" name="password" required
                            class="input-field pl-10 transition-all duration-300 focus:ring-2 focus:ring-brand-gold/50 focus:border-brand-gold"
                            placeholder="••••••••">
                    </div>
                    <div class="flex justify-end mt-1">
                        <a href="forgot_password.php"
                            class="text-xs text-brand-gold hover:text-brand-dark transition-colors font-bold">
                            <?php echo h(t('login_forgot_password') ?? 'Forgot Password?'); ?>
                        </a>
                    </div>
                </div>

                <button type="submit"
                    class="w-full btn-primary justify-center text-lg py-3 shadow-lg hover:shadow-xl transform hover:-translate-y-0.5 transition-all duration-300">
                    <span class="material-icons mr-2">login</span>
                    <?php echo h(t('btn_login')); ?>
                </button>
            </form>

            <div class="mt-8 pt-6 border-t border-gray-100 text-center">
                <p class="text-sm text-gray-500 mb-4">
                    <?php echo h(t('login_no_account') ?? "Don't have an account?"); ?>
                </p>
                <a href="register.php"
                    class="inline-block px-6 py-2 border-2 border-brand-dark text-brand-dark rounded-full font-bold hover:bg-brand-dark hover:text-white transition-all duration-300">
                    <?php echo h(t('btn_register_now') ?? 'Create Account'); ?>
                </a>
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