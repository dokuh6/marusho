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
    $description = filter_input(INPUT_POST, 'description');
    $description_en = filter_input(INPUT_POST, 'description_en');
    $capacity = filter_input(INPUT_POST, 'capacity', FILTER_VALIDATE_INT);

    if ($name && $capacity) {
        try {
            $sql = "INSERT INTO room_types (name, name_en, description, description_en, capacity) VALUES (:name, :name_en, :description, :description_en, :capacity)";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':name' => $name,
                ':name_en' => $name_en,
                ':description' => $description,
                ':description_en' => $description_en,
                ':capacity' => $capacity
            ]);
            $message = "新しい部屋タイプ「" . h($name) . "」を追加しました。";
            log_admin_action($dbh, $_SESSION['user']['id'], 'add_room_type', ['name' => $name]);
        } catch (PDOException $e) {
            $error = "追加に失敗しました: " . h($e->getMessage());
        }
    } else {
        $error = "部屋タイプ名と収容人数は必須です。";
    }
}

// 削除処理（POST + CSRF検証）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    validate_csrf_token();
    $id_to_delete = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if ($id_to_delete) {
        try {
            $sql = "DELETE FROM room_types WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->bindParam(':id', $id_to_delete, PDO::PARAM_INT);
            if ($stmt->execute()) {
                $message = "部屋タイプを削除しました。";
                log_admin_action($dbh, $_SESSION['user']['id'], 'delete_room_type', ['room_type_id' => $id_to_delete]);
            } else {
                $error = "削除に失敗しました。";
            }
        } catch (PDOException $e) {
            $error = "削除に失敗しました。この部屋タイプを使用している部屋が存在する可能性があります。";
        }
    }
}


// --- データ表示 (Read) ---
try {
    $stmt = $dbh->query("SELECT * FROM room_types ORDER BY id ASC");
    $room_types = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "部屋タイプ情報の取得に失敗しました: " . h($e->getMessage());
    $room_types = [];
}

require_once 'admin_header.php';
$csrf_token = generate_csrf_token();
?>

<!-- Tailwind Layout -->
<div>
    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6"><?php echo h(t('admin_room_types')); ?></h2>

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
            <?php echo h(t('admin_room_types_add')); ?>
        </h3>

        <form action="room_types.php" method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="action" value="add">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="name"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type_name_jp')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="name_en"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type_name_en')); ?></label>
                    <input type="text" id="name_en" name="name_en"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="capacity"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_capacity')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="number" id="capacity" name="capacity" min="1" required
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="description"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_desc_jp')); ?></label>
                    <textarea id="description" name="description" rows="3"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
                </div>
                <div>
                    <label for="description_en"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_desc_en')); ?></label>
                    <textarea id="description_en" name="description_en" rows="3"
                        class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"></textarea>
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
    <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4"><?php echo h(t('admin_room_types_list')); ?>
    </h3>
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
                            画像</th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_room_type_name_jp')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_room_type_name_en')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_visible')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_capacity')); ?>
                        </th>
                        <th scope="col"
                            class="px-6 py-3 text-left text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                            <?php echo h(t('admin_operation')); ?>
                        </th>
                    </tr>
                </thead>
                <tbody class="bg-white dark:bg-surface-dark divide-y divide-gray-200 dark:divide-gray-700">
                    <?php foreach ($room_types as $type): ?>
                        <tr>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                <?php echo h($type['id']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <?php if (!empty($type['main_image'])): ?>
                                    <img src="../assets/<?php echo h($type['main_image']); ?>" alt="Image"
                                        class="h-10 w-12 object-cover rounded shadow-sm">
                                <?php else: ?>
                                    <span class="text-xs text-gray-400 italic"><?php echo h(t('admin_no_image')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium text-gray-900 dark:text-white">
                                <?php echo h($type['name']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-gray-400">
                                <?php echo h($type['name_en']); ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <?php if (!empty($type['is_visible'])): ?>
                                    <span
                                        class="bg-green-100 text-green-800 text-xs px-2 py-1 rounded-full font-medium shadow-sm"><?php echo h(t('admin_public_on')); ?></span>
                                <?php else: ?>
                                    <span
                                        class="bg-gray-100 text-gray-600 text-xs px-2 py-1 rounded-full font-medium shadow-sm"><?php echo h(t('admin_public_off')); ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900 dark:text-gray-200">
                                <?php echo h($type['capacity']); ?>名
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                <a href="edit_room_type.php?id=<?php echo h($type['id']); ?>"
                                    class="text-primary hover:text-blue-900 mr-4 flex inline-flex items-center gap-1">
                                    <span class="material-icons text-lg">edit</span> <?php echo h(t('admin_edit')); ?>
                                </a>
                                <form method="POST" action="room_types.php" style="display:inline"
                                    onsubmit="return confirm('<?php echo h(t('admin_delete_fail_constraint')); ?>');">
                                    <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?php echo h($type['id']); ?>">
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