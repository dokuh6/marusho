<?php
/**
 * お問い合わせ管理 (一覧)
 */
require_once 'admin_check.php';
require_permission([ROLE_MANAGER, ROLE_STAFF]);

// ステータス更新処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_status') {
    validate_csrf_token();
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    $status = $_POST['status'] ?? '';

    $allowed_statuses = ['new', 'read', 'replied'];
    if ($id && in_array($status, $allowed_statuses)) {
        try {
            $stmt = $dbh->prepare("UPDATE contact_inquiries SET status = :status WHERE id = :id");
            $stmt->execute([':status' => $status, ':id' => $id]);
            $_SESSION['message'] = 'ステータスを更新しました。';
        } catch (PDOException $e) {
            $_SESSION['error'] = '更新に失敗しました。';
        }
    }
    header('Location: inquiries.php?status=' . ($_GET['status'] ?? 'all'));
    exit;
}

// フィルター
$status_filter = $_GET['status'] ?? 'all';
$keyword = $_GET['keyword'] ?? '';

// データ取得
$sql = "SELECT * FROM contact_inquiries WHERE 1=1";
$params = [];

if ($status_filter !== 'all' && in_array($status_filter, ['new', 'read', 'replied'])) {
    $sql .= " AND status = :status";
    $params[':status'] = $status_filter;
}

if ($keyword) {
    $sql .= " AND (name LIKE :keyword OR email LIKE :keyword OR subject LIKE :keyword)";
    $params[':keyword'] = '%' . $keyword . '%';
}

$sql .= " ORDER BY created_at DESC";

try {
    $stmt = $dbh->prepare($sql);
    $stmt->execute($params);
    $inquiries = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $inquiries = [];
    $error = 'データ取得エラー: ' . $e->getMessage();
}

// 未読件数取得
$stmt_new = $dbh->query("SELECT COUNT(*) FROM contact_inquiries WHERE status = 'new'");
$new_count = $stmt_new->fetchColumn();

$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

require_once 'admin_header.php';
?>

<div class="max-w-4xl mx-auto">
    <div class="flex justify-between items-center mb-6">
        <div class="flex items-center gap-2">
            <?php if ($new_count > 0): ?>
                <span class="bg-red-500 text-white text-xs px-2 py-1 rounded-full">
                    <?php echo $new_count; ?>件未読
                </span>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="mb-4 p-4 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 rounded-lg">
            <?php echo h($message); ?>
        </div>
    <?php endif; ?>

    <!-- 検索とフィルター -->
    <div class="bg-white dark:bg-surface-dark rounded-xl p-4 shadow-sm mb-6">
        <form method="GET" class="flex flex-wrap gap-4 items-center">
            <input type="text" name="keyword" value="<?php echo h($keyword); ?>" placeholder="名前・メール・件名で検索"
                class="flex-1 min-w-[200px] border border-gray-300 dark:border-gray-600 rounded-lg px-4 py-2 bg-white dark:bg-gray-800 text-sm">

            <select name="status"
                class="border border-gray-300 dark:border-gray-600 rounded-lg px-4 py-2 bg-white dark:bg-gray-800 text-sm">
                <option value="all" <?php echo $status_filter === 'all' ? 'selected' : ''; ?>>すべて</option>
                <option value="new" <?php echo $status_filter === 'new' ? 'selected' : ''; ?>>未読</option>
                <option value="read" <?php echo $status_filter === 'read' ? 'selected' : ''; ?>>既読</option>
                <option value="replied" <?php echo $status_filter === 'replied' ? 'selected' : ''; ?>>返信済</option>
            </select>

            <button type="submit"
                class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-opacity-90 text-sm font-medium">
                検索
            </button>
        </form>
    </div>

    <!-- 一覧 -->
    <div class="space-y-4">
        <?php if (empty($inquiries)): ?>
            <div class="text-center py-12 text-gray-500">
                お問い合わせはありません。
            </div>
        <?php else: ?>
            <?php foreach ($inquiries as $inquiry): ?>
                <?php
                $status_classes = [
                    'new' => 'bg-red-100 dark:bg-red-900/30 text-red-700 dark:text-red-400',
                    'read' => 'bg-yellow-100 dark:bg-yellow-900/30 text-yellow-700 dark:text-yellow-400',
                    'replied' => 'bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400'
                ];
                $status_labels = [
                    'new' => '未読',
                    'read' => '既読',
                    'replied' => '返信済'
                ];
                $category_labels = [
                    'general' => '一般',
                    'reservation' => '予約',
                    'other' => 'その他'
                ];
                ?>
                <div
                    class="bg-white dark:bg-surface-dark rounded-xl p-5 shadow-sm border <?php echo $inquiry['status'] === 'new' ? 'border-red-200' : 'border-transparent'; ?>">
                    <div class="flex justify-between items-start mb-3">
                        <div>
                            <h3 class="font-bold text-gray-800 dark:text-white">
                                <?php echo h($inquiry['name']); ?>
                            </h3>
                            <p class="text-sm text-gray-500">
                                <?php echo h($inquiry['email']); ?>
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span
                                class="text-xs px-2 py-1 rounded bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">
                                <?php echo h($category_labels[$inquiry['category']] ?? $inquiry['category']); ?>
                            </span>
                            <span
                                class="text-xs px-2 py-1 rounded <?php echo $status_classes[$inquiry['status']] ?? 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300'; ?>">
                                <?php echo h($status_labels[$inquiry['status']] ?? $inquiry['status']); ?>
                            </span>
                        </div>
                    </div>

                    <p class="font-medium text-gray-700 dark:text-gray-300 mb-2">
                        <?php echo h($inquiry['subject']); ?>
                    </p>
                    <p class="text-sm text-gray-600 dark:text-gray-400 line-clamp-2 mb-3">
                        <?php echo h(mb_substr($inquiry['message'], 0, 100)); ?>...
                    </p>

                    <div class="flex justify-between items-center text-xs text-gray-500">
                        <span>
                            <?php echo date('Y/m/d H:i', strtotime($inquiry['created_at'])); ?>
                        </span>
                        <a href="inquiry_detail.php?id=<?php echo $inquiry['id']; ?>"
                            class="text-primary hover:underline font-medium">
                            詳細を見る →
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>