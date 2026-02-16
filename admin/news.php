<?php
require_once 'admin_check.php';

// Check permission (Manager or Staff can manage news)
require_permission([ROLE_MANAGER, ROLE_STAFF]);

// Handle Delete Action
if (isset($_POST['action']) && $_POST['action'] === 'delete' && isset($_POST['id'])) {
    validate_csrf_token();
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id) {
        try {
            $stmt = $dbh->prepare("DELETE FROM news WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['message'] = "お知らせを削除しました。";
        } catch (PDOException $e) {
            $_SESSION['error'] = "削除エラー: " . $e->getMessage();
        }
    }
    header("Location: news.php");
    exit();
}

// Fetch News
try {
    $stmt = $dbh->query("SELECT * FROM news ORDER BY published_at DESC, created_at DESC");
    $news_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "データ取得エラー: " . $e->getMessage();
    $news_list = [];
}

$message = $_SESSION['message'] ?? '';
$error = $_SESSION['error'] ?? '';
unset($_SESSION['message'], $_SESSION['error']);

include 'admin_header.php';
?>

<div>
    <div class="mb-8 flex justify-between items-center">
        <div>
            <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">お知らせ管理</h2>
            <p class="text-gray-500 dark:text-gray-400 mt-1">システムからのお知らせを管理します。</p>
        </div>
        <a href="edit_news.php"
            class="bg-blue-600 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded-lg shadow-sm transition-colors flex items-center gap-2">
            <span class="material-icons text-sm">add</span>
            新規作成
        </a>
    </div>

    <?php if ($message): ?>
        <div class="bg-green-50 dark:bg-green-900/20 border-l-4 border-green-500 text-green-700 dark:text-green-400 p-4 mb-6 rounded shadow-sm"
            role="alert">
            <p><?php echo h($message); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-50 dark:bg-red-900/20 border-l-4 border-red-500 text-red-700 dark:text-red-400 p-4 mb-6 rounded shadow-sm"
            role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-lg shadow overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            ID</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            公開日</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            タイトル</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            ステータス</th>
                        <th scope="col"
                            class="px-6 py-3 text-right text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            操作</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                    <?php if (empty($news_list)): ?>
                        <tr>
                            <td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500 dark:text-gray-400">
                                お知らせはありません。</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($news_list as $news): ?>
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    <?php echo h($news['id']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    <?php echo h(date('Y年n月j日', strtotime($news['published_at']))); ?>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-900 dark:text-gray-200 font-medium">
                                    <?php echo h($news['title']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <?php if ($news['is_visible']): ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-400">
                                            公開中
                                        </span>
                                    <?php else: ?>
                                        <span
                                            class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-300">
                                            非公開
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex justify-end gap-3">
                                        <a href="edit_news.php?id=<?php echo h($news['id']); ?>"
                                            class="text-blue-600 hover:text-blue-900 dark:text-blue-400 dark:hover:text-blue-300 flex items-center gap-1">
                                            <span class="material-icons text-sm">edit</span>
                                            編集
                                        </a>
                                        <form method="POST" style="display:inline-block;"
                                            onsubmit="return confirm('本当に削除しますか？');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?php echo h($news['id']); ?>">
                                            <button type="submit"
                                                class="text-red-600 hover:text-red-900 dark:text-red-400 dark:hover:text-red-300 flex items-center gap-1 bg-transparent border-0 cursor-pointer p-0">
                                                <span class="material-icons text-sm">delete</span>
                                                削除
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php
// CSRF Token generation for forms
$csrf_token = generate_csrf_token();
?>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var token = "<?php echo h($csrf_token); ?>";
        var forms = document.querySelectorAll('form[method="POST"]');
        forms.forEach(function (form) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            input.value = token;
            form.appendChild(input);
        });
    });
</script>

<?php require_once 'admin_footer.php'; ?>