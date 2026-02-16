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
    $name_en = filter_input(INPUT_POST, 'name_en');
    $room_type_id = filter_input(INPUT_POST, 'room_type_id', FILTER_VALIDATE_INT);
    $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);

    if ($name && $room_type_id && $price) {
        try {
            $sql = "INSERT INTO rooms (name, name_en, room_type_id, price) VALUES (:name, :name_en, :room_type_id, :price)";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([':name' => $name, ':name_en' => $name_en, ':room_type_id' => $room_type_id, ':price' => $price]);
            $message = "新しい部屋「" . h($name) . "」を追加しました。";

            log_admin_action($dbh, $_SESSION['user']['id'], 'add_room', ['name' => $name]);
        } catch (PDOException $e) {
            $error = "追加に失敗しました: " . h($e->getMessage());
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
            $sql = "DELETE FROM rooms WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            if ($stmt->execute([':id' => $id_to_delete])) {
                $message = "部屋を削除しました。";
                log_admin_action($dbh, $_SESSION['user']['id'], 'delete_room', ['room_id' => $id_to_delete]);
            } else {
                $error = "削除に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "削除に失敗しました。この部屋を含む予約が存在する可能性があります。";
        }
    }
}


// --- データ表示 (Read) ---
try {
    // 部屋タイプ取得 (フォーム用)
    $stmt_types = $dbh->query("SELECT id, name FROM room_types ORDER BY id ASC");
    $room_types_for_form = $stmt_types->fetchAll(PDO::FETCH_ASSOC);

    // 部屋一覧取得
    $stmt_rooms = $dbh->query("SELECT r.id, r.name, r.name_en, r.price, rt.name as type_name FROM rooms r JOIN room_types rt ON r.room_type_id = rt.id ORDER BY r.id ASC");
    $rooms = $stmt_rooms->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "情報取得に失敗しました: " . h($e->getMessage());
    $rooms = [];
    $room_types_for_form = [];
}

require_once 'admin_header.php';
$csrf_token = generate_csrf_token();
?>
<!-- Tailwind Layout -->
<div>

    <?php if ($message): ?>
        <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($message); ?></p>
        </div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <!-- Add Form (Pattern C) -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6 mb-10">
        <h3
            class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 pb-2 border-b border-gray-200 dark:border-gray-700">
            <?php echo h(t('admin_rooms_add')); ?>
        </h3>

        <form action="rooms.php" method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="action" value="add">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_name_jp')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="name_en"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_name_en')); ?></label>
                    <input type="text" id="name_en" name="name_en"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="room_type_id"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type')); ?>
                        <span class="text-red-500">*</span></label>
                    <select id="room_type_id" name="room_type_id" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                        <?php foreach ($room_types_for_form as $type): ?>
                            <option value="<?php echo h($type['id']); ?>"><?php echo h($type['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="price"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_price')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="number" id="price" name="price" min="0" step="100" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="pt-4">
                <button type="submit"
                    class="w-full md:w-auto bg-primary hover:bg-opacity-90 text-white font-bold py-3 px-6 rounded-lg shadow transition">
                    <?php echo h(t('admin_add')); ?>
                </button>
            </div>
        </form>
    </div>

    <!-- List Table (Pattern B) -->
    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4"><?php echo h(t('admin_rooms_list')); ?></h3>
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
                            <?php echo h(t('admin_room_name_jp')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_room_name_en')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_room_type')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_price')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_operation')); ?>
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                    <?php foreach ($rooms as $room): ?>
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-800 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                <?php echo h($room['id']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                <?php echo h($room['name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <?php echo h($room['name_en']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <?php echo h($room['type_name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200 font-bold">
                                ¥<?php echo h(number_format($room['price'])); ?></td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <a href="edit_room.php?id=<?php echo h($room['id']); ?>"
                                    class="text-primary hover:text-blue-900 mr-4 flex inline-flex items-center gap-1">
                                    <span class="material-icons text-lg">edit</span> <?php echo h(t('admin_edit')); ?>
                                </a>
                                <form method="POST" action="rooms.php" style="display:inline"
                                    onsubmit="return confirm('<?php echo h(t('admin_delete_confirm')); ?>');">
                                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo h($room['id']); ?>">
                                    <button type="submit"
                                        class="text-red-500 hover:text-red-700 inline-flex items-center gap-1 bg-transparent border-none cursor-pointer p-0">
                                        <span class="material-icons text-lg">delete</span>
                                        <?php echo h(t('admin_delete')); ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>