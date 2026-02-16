<?php
require_once 'admin_check.php';

// Manager Only
require_permission(ROLE_MANAGER);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: room_types.php');
    exit();
}

$message = '';
$error = '';

// --- 更新処理 (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    $name = filter_input(INPUT_POST, 'name');
    $name_en = filter_input(INPUT_POST, 'name_en');
    $description = filter_input(INPUT_POST, 'description');
    $description_en = filter_input(INPUT_POST, 'description_en');
    $capacity = filter_input(INPUT_POST, 'capacity', FILTER_VALIDATE_INT);
    $is_visible = filter_input(INPUT_POST, 'is_visible', FILTER_VALIDATE_INT);
    if ($is_visible === null)
        $is_visible = 0;

    // 画像アップロード処理
    $image_path = null;

    // エラーチェック: アップロードエラーがある場合 (NO_FILE以外) は即座にエラーとする
    if (isset($_FILES['main_image']) && $_FILES['main_image']['error'] !== UPLOAD_ERR_OK && $_FILES['main_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $error = "画像のアップロードに失敗しました。" . get_file_upload_error_message($_FILES['main_image']['error']);
    }

    // アップロード成功時の処理
    if (!$error && isset($_FILES['main_image']) && $_FILES['main_image']['error'] === UPLOAD_ERR_OK) {
        // 絶対パスの取得と構築
        $base_dir = realpath(__DIR__ . '/../assets/images');
        if ($base_dir === false) {
            $base_dir = __DIR__ . '/../assets/images';
            if (!file_exists($base_dir)) {
                $old_mask = umask(0);
                mkdir($base_dir, 0777, true);
                umask($old_mask);
            }
            $base_dir = realpath($base_dir);
        }

        $upload_dir = $base_dir . '/room_types/';

        // ディレクトリが存在しない場合、作成する (umask考慮)
        if (!file_exists($upload_dir)) {
            $old_mask = umask(0);
            $result = mkdir($upload_dir, 0777, true);
            umask($old_mask);

            if (!$result && !is_dir($upload_dir)) {
                $error = "ディレクトリの作成に失敗しました。";
            }
        }

        // 書き込み権限の確認と修正試行
        if (!$error && !is_writable($upload_dir)) {
            // 権限変更を試みる
            if (!@chmod($upload_dir, 0777)) {
                // 失敗した場合、詳細なデバッグ情報を返す
                $stat = stat($upload_dir);
                $owner_uid = $stat['uid'];
                $current_uid = function_exists('posix_geteuid') ? posix_geteuid() : 0;

                // ディレクトリが空（.gitkeepのみなど）なら再作成を試みる
                $files = array_diff(scandir($upload_dir), ['.', '..']);
                if (count($files) <= 1) { // .gitkeepのみ、あるいは空
                    if (@rmdir($upload_dir)) {
                        $old_mask = umask(0);
                        mkdir($upload_dir, 0777, true);
                        umask($old_mask);
                        if (is_writable($upload_dir)) {
                            // 成功
                            goto type_success_check;
                        }
                    }
                }
                $error = "ディレクトリ({$upload_dir})への書き込み権限がありません。サーバー上の権限を確認してください。(Current UID: {$current_uid}, Dir Owner UID: {$owner_uid})";
            }
        }

        type_success_check:

        if (!$error) {
            $tmp_name = $_FILES['main_image']['tmp_name'];
            $name_file = basename($_FILES['main_image']['name']);
            $ext = strtolower(pathinfo($name_file, PATHINFO_EXTENSION));
            $allowed_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

            // 拡張子チェック (MIMEタイプチェックも本来推奨だが、ここでは拡張子を優先)
            if (in_array($ext, $allowed_exts)) {
                $new_filename = 'room_type_' . $id . '_' . time() . '.' . $ext;
                $destination = $upload_dir . $new_filename;

                if (move_uploaded_file($tmp_name, $destination)) {
                    $image_path = 'images/room_types/' . $new_filename;
                } else {
                    $error_details = error_get_last();
                    $error_msg = isset($error_details['message']) ? $error_details['message'] : '不明なシステムエラー';
                    $error = "画像の保存に失敗しました: " . $error_msg;
                }
            } else {
                $error = "許可されていないファイル形式です。";
            }
        }
    }

    if ($name && $capacity && !$error) {
        try {
            $sql = "UPDATE room_types SET name = :name, name_en = :name_en, description = :description, description_en = :description_en, capacity = :capacity, is_visible = :is_visible";
            $params = [
                ':name' => $name,
                ':name_en' => $name_en,
                ':description' => $description,
                ':description_en' => $description_en,
                ':capacity' => $capacity,
                ':is_visible' => $is_visible,
                ':id' => $id
            ];

            if ($image_path) {
                $sql .= ", main_image = :main_image";
                $params[':main_image'] = $image_path;
            }

            $sql .= " WHERE id = :id";

            $stmt = $dbh->prepare($sql);
            $stmt->execute($params);

            log_admin_action($dbh, $_SESSION['user']['id'], 'update_room_type', ['room_type_id' => $id]);

            $_SESSION['message'] = t('admin_update_success');
            header('Location: room_types.php');
            exit();
        } catch (PDOException $e) {
            $error = t('admin_update_fail', h($e->getMessage()));
        }
    } elseif (!$error) {
        $error = t('admin_input_error');
    }
}

// --- データ表示 (GET) ---
try {
    $stmt = $dbh->prepare("SELECT * FROM room_types WHERE id = :id");
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $room_type = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$room_type) {
        header('Location: room_types.php');
        exit();
    }
} catch (PDOException $e) {
    error_log("Edit room type error: " . $e->getMessage());
    $_SESSION['error'] = 'データの取得中にエラーが発生しました。';
    header('Location: room_types.php');
    exit();
}

require_once 'admin_header.php';
$csrf_token = generate_csrf_token();
?>
<!-- Tailwind Layout -->
<div class="max-w-3xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?php echo h(t('admin_edit_room_type')); ?></h2>
        <a href="room_types.php"
            class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> <?php echo h(t('admin_cancel')); ?>
        </a>
    </div>

    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
        <form action="edit_room_type.php?id=<?php echo h($id); ?>" method="POST" enctype="multipart/form-data"
            class="space-y-6">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label for="name"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type_name_jp')); ?>
                        <span class="text-red-500">*</span></label>
                    <input type="text" id="name" name="name" value="<?php echo h($room_type['name']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label for="name_en"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type_name_en')); ?></label>
                    <input type="text" id="name_en" name="name_en" value="<?php echo h($room_type['name_en']); ?>"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div>
                <label for="capacity"
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_capacity')); ?>
                    <span class="text-red-500">*</span></label>
                <input type="number" id="capacity" name="capacity" min="1"
                    value="<?php echo h($room_type['capacity']); ?>" required
                    class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white md:w-1/3">
            </div>

            <div>
                <span
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2"><?php echo h(t('admin_visible')); ?></span>
                <div class="flex items-center space-x-4">
                    <label class="inline-flex items-center">
                        <input type="radio" name="is_visible" value="1" <?php echo (isset($room_type['is_visible']) && $room_type['is_visible']) ? 'checked' : ''; ?>
                            class="form-radio text-primary focus:ring-primary dark:bg-gray-700 dark:border-gray-600">
                        <span
                            class="ml-2 text-gray-700 dark:text-gray-300"><?php echo h(t('admin_visible_on')); ?></span>
                    </label>
                    <label class="inline-flex items-center">
                        <input type="radio" name="is_visible" value="0" <?php echo (!isset($room_type['is_visible']) || !$room_type['is_visible']) ? 'checked' : ''; ?>
                            class="form-radio text-gray-500 focus:ring-gray-500 dark:bg-gray-700 dark:border-gray-600">
                        <span
                            class="ml-2 text-gray-700 dark:text-gray-300"><?php echo h(t('admin_visible_off')); ?></span>
                    </label>
                </div>
            </div>

            <div class="border-t border-gray-100 dark:border-gray-700 pt-6">
                <label
                    class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-3"><?php echo h(t('admin_image_main')); ?></label>

                <div class="flex items-start flex-col sm:flex-row gap-4">
                    <?php if (!empty($room_type['main_image'])): ?>
                        <div class="flex-shrink-0">
                            <img src="../assets/<?php echo h($room_type['main_image']); ?>" alt="Current Image"
                                class="w-40 h-32 object-cover rounded-lg border border-gray-200 dark:border-gray-700">
                            <p class="text-xs text-center text-gray-500 mt-1">Current</p>
                        </div>
                    <?php endif; ?>

                    <div class="flex-grow">
                        <input type="file" id="main_image" name="main_image" accept="image/*"
                            class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-white hover:file:bg-opacity-90 transition">
                        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            <?php echo h(t('admin_image_upload')); ?>
                        </p>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                <div>
                    <label for="description"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_desc_jp')); ?></label>
                    <textarea id="description" name="description" rows="4"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"><?php echo h($room_type['description']); ?></textarea>
                </div>
                <div>
                    <label for="description_en"
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_desc_en')); ?></label>
                    <textarea id="description_en" name="description_en" rows="4"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white"><?php echo h($room_type['description_en']); ?></textarea>
                </div>
            </div>

            <div class="pt-6 flex items-center gap-4">
                <button type="submit"
                    class="bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition">
                    <?php echo h(t('admin_update')); ?>
                </button>
                <a href="room_types.php"
                    class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white font-medium">
                    <?php echo h(t('admin_cancel')); ?>
                </a>
            </div>
        </form>
    </div>
</div>

<?php require_once 'admin_footer.php'; ?>