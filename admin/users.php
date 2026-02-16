<?php
require_once 'admin_check.php';

// Check if Manager (Role 1) or Staff
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$message = '';
$error = '';

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}
if (isset($_SESSION['error_message'])) {
    $error = $_SESSION['error_message'];
    unset($_SESSION['error_message']);
}

// ユーザー一覧取得
$search_query = filter_input(INPUT_GET, 'q');
try {
    $sql = "SELECT `id`, `name`, `email`, `phone`, `role`, `created_at` FROM users";
    $where = [];
    $params = [];

    if ($search_query) {
        $where[] = "(name LIKE :q OR email LIKE :q)";
        $params[':q'] = "%" . $search_query . "%";
    }

    if (!empty($where)) {
        $sql .= " WHERE " . implode(" AND ", $where);
    }
    $sql .= " ORDER BY id DESC";

    $stmt = $dbh->prepare($sql);
    foreach ($params as $key => $val) {
        $stmt->bindValue($key, $val, PDO::PARAM_STR);
    }
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "ユーザー情報の取得に失敗しました: " . h($e->getMessage());
    $users = [];
}

require_once 'admin_header.php';
?>

<!-- Tailwind Layout -->
<div>
    <div class="flex flex-col md:flex-row md:items-center justify-between mb-6 gap-4">
        <!-- Search Form -->
        <form action="users.php" method="get" class="flex w-full md:w-auto">
            <div class="relative flex-grow md:w-64">
                <input type="text" name="q" placeholder="氏名またはメールアドレス" value="<?php echo h($search_query); ?>"
                    class="w-full pl-10 pr-4 py-2 border border-gray-300 rounded-l-lg focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                <span class="material-icons absolute left-3 top-2.5 text-gray-400 text-sm">search</span>
            </div>
            <button type="submit"
                class="bg-primary hover:bg-primary-hover text-white font-medium py-2 px-4 rounded-r-lg transition">
                検索
            </button>
        </form>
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

    <!-- User List Table (Pattern B) -->
    <div
        class="bg-white dark:bg-surface-dark shadow rounded-lg overflow-hidden border border-gray-100 dark:border-border-dark">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-800">
                    <tr>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            ID</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            氏名</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            メールアドレス</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            電話番号</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            権限</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            登録日</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            操作</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                    <?php if (empty($users)): ?>
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-gray-500 dark:text-gray-400">
                                ユーザーが見つかりません。
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($users as $user): ?>
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    <?php echo h($user['id']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                    <?php echo h($user['name']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    <?php echo h($user['email']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    <?php echo h($user['phone']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm">
                                    <?php
                                    $role_class = 'bg-gray-100 dark:bg-gray-700 text-gray-800 dark:text-gray-200';
                                    $role_label = '一般';
                                    switch ($user['role']) {
                                        case ROLE_MANAGER:
                                            $role_class = 'bg-red-100 dark:bg-red-900/30 text-red-800 dark:text-red-400';
                                            $role_label = '管理者';
                                            break;
                                        case ROLE_STAFF:
                                            $role_class = 'bg-blue-100 dark:bg-blue-900/30 text-blue-800 dark:text-blue-400';
                                            $role_label = 'フロント';
                                            break;
                                        case ROLE_CLEANER:
                                            $role_class = 'bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-400';
                                            $role_label = '清掃';
                                            break;
                                    }
                                    ?>
                                    <span
                                        class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full <?php echo $role_class; ?>">
                                        <?php echo h($role_label); ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    <?php echo h(date('Y-m-d', strtotime($user['created_at']))); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <?php
                                    // スタッフは一般ユーザーのみ編集可能
                                    $can_edit = true;
                                    if ($_SESSION['user']['role'] != ROLE_MANAGER && $user['role'] != ROLE_USER) {
                                        $can_edit = false;
                                    }
                                    ?>
                                    <?php if ($can_edit): ?>
                                        <a href="user_detail.php?id=<?php echo h($user['id']); ?>"
                                            class="text-primary hover:text-blue-900 flex inline-flex items-center gap-1">
                                            詳細・編集
                                        </a>
                                    <?php else: ?>
                                        <span class="text-gray-400 cursor-not-allowed">権限なし</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>