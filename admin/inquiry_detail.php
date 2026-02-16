<?php
/**
 * お問い合わせ詳細
 */
require_once 'admin_check.php';
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    header('Location: inquiries.php');
    exit;
}

// データ取得
try {
    $stmt = $dbh->prepare("SELECT * FROM contact_inquiries WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $inquiry = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$inquiry) {
        header('Location: inquiries.php');
        exit;
    }

    // 未読の場合は既読に更新
    if ($inquiry['status'] === 'new') {
        $stmt_update = $dbh->prepare("UPDATE contact_inquiries SET status = 'read' WHERE id = :id");
        $stmt_update->execute([':id' => $id]);
        $inquiry['status'] = 'read';
    }

} catch (PDOException $e) {
    header('Location: inquiries.php');
    exit;
}

// ステータス更新処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    validate_csrf_token();
    $status = $_POST['status'] ?? '';

    $allowed_statuses = ['new', 'read', 'replied'];
    if (in_array($status, $allowed_statuses)) {
        try {
            $stmt = $dbh->prepare("UPDATE contact_inquiries SET status = :status WHERE id = :id");
            $stmt->execute([':status' => $status, ':id' => $id]);
            $inquiry['status'] = $status;
            $_SESSION['message'] = 'ステータスを更新しました。';
            header('Location: inquiry_detail.php?id=' . $id);
            exit;
        } catch (PDOException $e) {
            $error = '更新に失敗しました。';
        }
    }
}

$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

$status_labels = [
    'new' => '未読',
    'read' => '既読',
    'replied' => '返信済'
];
$category_labels = [
    'general' => '一般的な質問',
    'reservation' => '予約について',
    'other' => 'その他'
];

require_once 'admin_header.php';
?>

<div class="max-w-3xl mx-auto">
    <!-- 戻るリンク -->
    <a href="inquiries.php" class="inline-flex items-center text-gray-600 hover:text-primary mb-6">
        <span class="material-icons text-sm">arrow_back</span>
        <span class="ml-1">一覧に戻る</span>
    </a>

    <?php if ($message): ?>
        <div class="mb-4 p-4 bg-green-100 text-green-700 rounded-lg">
            <?php echo h($message); ?>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-lg overflow-hidden">
        <!-- ヘッダー -->
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700">
            <div class="flex justify-between items-center">
                <h1 class="text-xl font-bold text-gray-800 dark:text-white">お問い合わせ詳細 <span
                        class="text-sm font-normal text-gray-500">ID: <?php echo h($inquiry['id']); ?></span></h1>
            </div>
        </div>

        <!-- 内容 -->
        <div class="p-6">
            <!-- 基本情報 -->
            <div class="grid grid-cols-2 gap-4 mb-6">
                <div>
                    <label class="text-xs text-gray-500 uppercase tracking-wide">お名前</label>
                    <p class="font-medium text-gray-800 dark:text-white">
                        <?php echo h($inquiry['name']); ?>
                    </p>
                </div>
                <div>
                    <label class="text-xs text-gray-500 uppercase tracking-wide">メールアドレス</label>
                    <p class="font-medium text-gray-800 dark:text-white">
                        <a href="mailto:<?php echo h($inquiry['email']); ?>" class="text-primary hover:underline">
                            <?php echo h($inquiry['email']); ?>
                        </a>
                    </p>
                </div>
                <?php if ($inquiry['phone']): ?>
                    <div>
                        <label class="text-xs text-gray-500 uppercase tracking-wide">電話番号</label>
                        <p class="font-medium text-gray-800 dark:text-white">
                            <a href="tel:<?php echo h($inquiry['phone']); ?>" class="text-primary hover:underline">
                                <?php echo h($inquiry['phone']); ?>
                            </a>
                        </p>
                    </div>
                <?php endif; ?>
                <div>
                    <label class="text-xs text-gray-500 uppercase tracking-wide">種別</label>
                    <p class="font-medium text-gray-800 dark:text-white">
                        <?php echo h($category_labels[$inquiry['category']] ?? $inquiry['category']); ?>
                    </p>
                </div>
                <div>
                    <label class="text-xs text-gray-500 uppercase tracking-wide">受信日時</label>
                    <p class="font-medium text-gray-800 dark:text-white">
                        <?php echo date('Y年n月j日 H:i', strtotime($inquiry['created_at'])); ?>
                    </p>
                </div>
                <div>
                    <label class="text-xs text-gray-500 uppercase tracking-wide">IPアドレス</label>
                    <p class="text-sm text-gray-600">
                        <?php echo h($inquiry['ip_address']); ?>
                    </p>
                </div>
            </div>

            <!-- 件名 -->
            <div class="mb-6">
                <label class="text-xs text-gray-500 uppercase tracking-wide">件名</label>
                <p class="text-lg font-bold text-gray-800 dark:text-white">
                    <?php echo h($inquiry['subject']); ?>
                </p>
            </div>

            <!-- メッセージ -->
            <div class="mb-6">
                <label class="text-xs text-gray-500 uppercase tracking-wide">メッセージ</label>
                <div
                    class="mt-2 p-4 bg-gray-50 dark:bg-gray-800 rounded-lg whitespace-pre-wrap text-gray-700 dark:text-gray-300">
                    <?php echo h($inquiry['message']); ?>
                </div>
            </div>

            <!-- ステータス変更 -->
            <div class="border-t pt-6">
                <form method="POST" class="flex items-center gap-4">
                    <input type="hidden" name="action" value="update_status">
                    <input type="hidden" name="csrf_token" value="<?php echo h(generate_csrf_token()); ?>">

                    <label class="text-sm font-medium text-gray-700 dark:text-gray-300">ステータス:</label>
                    <select name="status"
                        class="border border-gray-300 dark:border-gray-600 rounded-lg px-4 py-2 bg-white dark:bg-gray-800">
                        <?php foreach ($status_labels as $key => $label): ?>
                            <option value="<?php echo $key; ?>" <?php echo $inquiry['status'] === $key ? 'selected' : ''; ?>>
                                <?php echo h($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit"
                        class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-opacity-90 text-sm font-medium">
                        更新
                    </button>
                </form>
            </div>

            <!-- アクションボタン -->
            <div class="mt-6 flex gap-4">
                <a href="mailto:<?php echo h($inquiry['email']); ?>?subject=Re: <?php echo h($inquiry['subject']); ?>"
                    class="flex-1 flex items-center justify-center gap-2 px-4 py-3 bg-green-600 text-white rounded-lg hover:bg-green-700 font-medium">
                    <span class="material-icons">reply</span>
                    メールで返信
                </a>
                <?php if ($inquiry['phone']): ?>
                    <a href="tel:<?php echo h($inquiry['phone']); ?>"
                        class="flex-1 flex items-center justify-center gap-2 px-4 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 font-medium">
                        <span class="material-icons">phone</span>
                        電話する
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>