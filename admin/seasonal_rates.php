<?php
require_once 'admin_check.php';

// Manager Only
require_permission(ROLE_MANAGER);

$message = '';
$error = '';

if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}

// --- データ処理 (POST: 新規追加, GET: 削除) ---

// 新規追加処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    validate_csrf_token();
    $name = filter_input(INPUT_POST, 'name');
    $start_date = filter_input(INPUT_POST, 'start_date');
    $end_date = filter_input(INPUT_POST, 'end_date');
    $multiplier = filter_input(INPUT_POST, 'multiplier', FILTER_VALIDATE_FLOAT);

    if ($name && $start_date && $end_date && $multiplier) {
        if (strtotime($start_date) > strtotime($end_date)) {
            $error = "終了日は開始日より後の日付を指定してください。";
        } else {
            try {
                $sql = "INSERT INTO seasonal_rates (name, start_date, end_date, multiplier) VALUES (:name, :start_date, :end_date, :multiplier)";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':name' => $name, ':start_date' => $start_date, ':end_date' => $end_date, ':multiplier' => $multiplier]);
                $message = "新しいシーズン設定「" . h($name) . "」を追加しました。";

                log_admin_action($dbh, $_SESSION['user']['id'], 'add_seasonal_rate', ['name' => $name]);
            } catch (PDOException $e) {
                $error = "追加に失敗しました: " . h($e->getMessage());
            }
        }
    } else {
        $error = "すべての項目を正しく入力してください。";
    }
}

// 削除処理（POST + CSRF検証）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    validate_csrf_token();
    $id_to_delete = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id_to_delete) {
        try {
            $sql = "DELETE FROM seasonal_rates WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            if ($stmt->execute([':id' => $id_to_delete])) {
                $message = "シーズン設定を削除しました。";
                log_admin_action($dbh, $_SESSION['user']['id'], 'delete_seasonal_rate', ['rate_id' => $id_to_delete]);
            } else {
                $error = "削除に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "削除に失敗しました: " . h($e->getMessage());
        }
    }
}


// --- データ表示 (Read) ---
try {
    $stmt_rates = $dbh->query("SELECT * FROM seasonal_rates ORDER BY start_date ASC");
    $seasonal_rates = $stmt_rates->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "情報取得に失敗しました: " . h($e->getMessage());
    $seasonal_rates = [];
}

require_once 'admin_header.php';
$csrf_token = generate_csrf_token();
?>

<div>
    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6">シーズン料金設定</h2>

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

    <!-- Add Form -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6 mb-10">
        <h3
            class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
            新規シーズン登録
        </h3>

        <form action="seasonal_rates.php" method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="action" value="add">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">シーズン名
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" required placeholder="例: GW, お盆"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="multiplier" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">料金倍率
                        <span class="text-red-500">*</span></label>
                    <input type="number" id="multiplier" name="multiplier" min="0.1" max="5.0" step="0.01" required
                        value="1.00"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    <p class="text-xs text-gray-500 mt-1">※ 1.00 = 通常料金, 1.20 = 20%増</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="start_date" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">開始日
                        <span class="text-red-500">*</span></label>
                    <input type="date" id="start_date" name="start_date" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="end_date" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">終了日
                        <span class="text-red-500">*</span></label>
                    <input type="date" id="end_date" name="end_date" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="pt-4">
                <button type="submit"
                    class="w-full md:w-auto bg-primary hover:bg-opacity-90 text-white font-bold py-3 px-6 rounded-lg shadow transition">
                    登録する
                </button>
            </div>
        </form>
    </div>

    <!-- List Table -->
    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4">登録済みシーズン一覧</h3>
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
                            シーズン名</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            期間</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            倍率</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            操作</th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                    <?php if (empty($seasonal_rates)): ?>
                        <tr>
                            <td colspan="5" class="px-6 py-4 text-center text-gray-500 dark:text-gray-400">
                                登録されているシーズン情報はありません。</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($seasonal_rates as $rate): ?>
                            <tr>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                    <?php echo h($rate['id']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                    <?php echo h($rate['name']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                    <?php echo h($rate['start_date']); ?> 〜
                                    <?php echo h($rate['end_date']); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-bold text-gray-900 dark:text-gray-200">
                                    x
                                    <?php echo h(number_format($rate['multiplier'], 2)); ?>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                    <form method="POST" action="seasonal_rates.php" style="display:inline"
                                        onsubmit="return confirm('本当に削除しますか？');">
                                        <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?php echo h($rate['id']); ?>">
                                        <button type="submit"
                                            class="text-red-500 hover:text-red-700 inline-flex items-center gap-1 bg-transparent border-none cursor-pointer p-0">
                                            <span class="material-icons text-lg">delete</span> 削除
                                        </button>
                                    </form>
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