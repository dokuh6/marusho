<?php
require_once 'admin_check.php';

// Check permission
require_permission([ROLE_MANAGER]);

// Handle Post Request
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$message = '';
$error = '';

if (!$id) {
    header("Location: email_templates.php");
    exit();
}

// Fetch Template
try {
    $stmt = $dbh->prepare("SELECT * FROM email_templates WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $template = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$template) {
        header("Location: email_templates.php");
        exit();
    }
} catch (PDOException $e) {
    error_log("Email template error: " . $e->getMessage());
    $_SESSION['error'] = 'テンプレートの取得中にエラーが発生しました。';
    header('Location: email_templates.php');
    exit();
}

// Handle Form Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();

    $subject = filter_input(INPUT_POST, 'subject');
    $body = $_POST['body']; // HTML content allowed

    if (empty($subject) || empty($body)) {
        $error = "件名と本文は必須です。";
    } else {
        try {
            $stmt = $dbh->prepare("UPDATE email_templates SET subject = :subject, body = :body WHERE id = :id");
            $stmt->execute([
                ':subject' => $subject,
                ':body' => $body,
                ':id' => $id
            ]);
            $message = "テンプレートを更新しました。";

            // Refresh data
            $stmt = $dbh->prepare("SELECT * FROM email_templates WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $template = $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            $error = "更新エラー: " . $e->getMessage();
        }
    }
}

include 'admin_header.php';
$csrf_token = generate_csrf_token();
?>

<div class="max-w-4xl mx-auto">
    <div class="mb-6 flex justify-between items-center">
        <div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">テンプレート編集:
                <?php echo h($template['description']); ?>
            </h2>
            <p class="text-gray-500 dark:text-gray-400 mt-1">コード: <code
                    class="bg-gray-100 dark:bg-gray-700 px-2 py-0.5 rounded"><?php echo h($template['code']); ?></code>
            </p>
        </div>
        <a href="email_templates.php"
            class="text-gray-600 dark:text-gray-400 hover:text-gray-900 dark:hover:text-gray-200">
            &larr; 一覧に戻る
        </a>
    </div>

    <?php if ($message): ?>
        <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p>
                <?php echo h($message); ?>
            </p>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p>
                <?php echo h($error); ?>
            </p>
        </div>
    <?php endif; ?>

    <form method="POST" action="" class="bg-white dark:bg-surface-dark rounded-lg shadow-lg p-6">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

        <div class="mb-6">
            <label for="subject" class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-2">件名</label>
            <input type="text" id="subject" name="subject" value="<?php echo h($template['subject']); ?>" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white py-2 px-3">
        </div>

        <div class="mb-6">
            <label for="body" class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-2">本文 (HTML)</label>
            <p class="text-xs text-gray-500 mb-2">
                使用可能なプレースホルダー:
                <?php
                $placeholders = [];
                switch ($template['code']) {
                    case 'booking_confirmed':
                    case 'booking_modified':
                        $placeholders = ['{{guest_name}}', '{{booking_number}}', '{{room_name}}', '{{room_type}}', '{{check_in_date}}', '{{check_in_time}}', '{{check_out_date}}', '{{check_out_time}}', '{{num_guests}}', '{{num_children}}', '{{total_price}}', '{{notes}}'];
                        break;
                    case 'booking_cancelled':
                        $placeholders = ['{{guest_name}}', '{{booking_number}}', '{{room_name}}', '{{check_in_date}}'];
                        break;
                    case 'user_registered':
                        $placeholders = ['{{name}}', '{{login_url}}'];
                        break;
                    case 'password_reset':
                        $placeholders = ['{{reset_link}}'];
                        break;
                }
                echo implode(', ', array_map('h', $placeholders));
                ?>
            </p>
            <textarea id="body" name="body" rows="20" required
                class="w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white py-2 px-3 font-mono text-sm"><?php echo h($template['body']); ?></textarea>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-6 rounded shadow-lg transition-colors flex items-center gap-2">
                <span class="material-icons">save</span>
                保存する
            </button>
        </div>
    </form>

    <div class="mt-8">
        <h3 class="text-lg font-bold text-gray-800 dark:text-gray-100 mb-4">プレビュー</h3>
        <div class="bg-gray-50 border border-gray-200 rounded p-4 dark:bg-gray-800 dark:border-gray-700">
            <div class="prose max-w-none dark:prose-invert">
                <?php echo $template['body']; // Raw HTML output for preview ?>
            </div>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>