<?php
require_once 'admin_check.php';

// Manager Only
require_permission(ROLE_MANAGER);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: rooms.php');
    exit();
}

$message = '';
$error = '';

// 画像アップロード処理は includes/functions.php の upload_image() を使用します


// --- 更新処理 (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();
    // トランザクション開始
    $dbh->beginTransaction();

    try {
        // 1. 部屋の基本情報を更新
        $name = filter_input(INPUT_POST, 'name');
        $name_en = filter_input(INPUT_POST, 'name_en');
        $room_type_id = filter_input(INPUT_POST, 'room_type_id', FILTER_VALIDATE_INT);
        $price_adult = filter_input(INPUT_POST, 'price_adult', FILTER_VALIDATE_FLOAT);
        $price_child = filter_input(INPUT_POST, 'price_child', FILTER_VALIDATE_FLOAT);

        // アメニティ情報を処理
        $amenities_icons = $_POST['amenity_icon'] ?? [];
        $amenities_labels = $_POST['amenity_label'] ?? [];
        $amenities_array = [];
        for ($i = 0; $i < count($amenities_icons); $i++) {
            if (!empty($amenities_labels[$i])) {
                $amenities_array[] = [
                    'icon' => $amenities_icons[$i] ?? 'check_circle',
                    'label' => $amenities_labels[$i]
                ];
            }
        }
        $amenities_json = !empty($amenities_array) ? json_encode($amenities_array, JSON_UNESCAPED_UNICODE) : null;

        // price_child is optional? No, prompt says separate them. Assuming required.
        if (!$name || !$room_type_id || $price_adult === false || $price_child === false) {
            throw new Exception("必須項目が入力されていません。");
        }

        // Update both new columns AND legacy 'price' column to ensure frontend consistency.
        // The legacy 'price' column is used by rooms.php and search_results.php for display.
        $sql = "UPDATE rooms SET name = :name, name_en = :name_en, room_type_id = :room_type_id, price = :price, price_adult = :price_adult, price_child = :price_child, amenities = :amenities WHERE id = :id";
        $stmt = $dbh->prepare($sql);
        $stmt->execute([
            ':name' => $name,
            ':name_en' => $name_en,
            ':room_type_id' => $room_type_id,
            ':price' => $price_adult, // Sync legacy price with adult price
            ':price_adult' => $price_adult,
            ':price_child' => $price_child,
            ':amenities' => $amenities_json,
            ':id' => $id
        ]);

        log_admin_action($dbh, $_SESSION['user']['id'], 'update_room', ['room_id' => $id]);

        // 2. 画像の処理
        if (isset($_FILES['main_image']) && $_FILES['main_image']['error'] !== UPLOAD_ERR_OK && $_FILES['main_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            throw new Exception("メイン画像のアップロードに失敗しました。エラーコード: " . $_FILES['main_image']['error']);
        }

        if (isset($_FILES['sub_images']['error']) && is_array($_FILES['sub_images']['error'])) {
            foreach ($_FILES['sub_images']['error'] as $key => $err) {
                if ($err !== UPLOAD_ERR_OK && $err !== UPLOAD_ERR_NO_FILE) {
                    throw new Exception("サブ画像のアップロードに失敗しました (" . $_FILES['sub_images']['name'][$key] . ")。エラーコード: " . $err);
                }
            }
        }

        $main_image_uploaded = isset($_FILES['main_image']) && $_FILES['main_image']['error'] === UPLOAD_ERR_OK;
        $sub_images_uploaded = isset($_FILES['sub_images']) && !empty(array_filter($_FILES['sub_images']['name']));

        // メイン画像がアップロードされた場合、既存のメイン画像を削除
        if ($main_image_uploaded) {
            $stmt = $dbh->prepare("SELECT image_path FROM room_images WHERE room_id = :id AND is_main = 1");
            $stmt->execute([':id' => $id]);
            if ($old_image = $stmt->fetchColumn()) {
                if (file_exists('../' . $old_image))
                    unlink('../' . $old_image);
            }
            $stmt = $dbh->prepare("DELETE FROM room_images WHERE room_id = :id AND is_main = 1");
            $stmt->execute([':id' => $id]);

            // 新しいメイン画像をアップロードしてDBに保存
            $result = upload_image($_FILES['main_image'], 'rooms/', 'room_' . $id);
            if (!$result['status']) {
                throw new Exception($result['error']);
            }
            if ($result['path']) {
                $sql = "INSERT INTO room_images (room_id, image_path, is_main) VALUES (:id, :path, 1)";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':id' => $id, ':path' => $result['path']]);
            }
        }

        // 個別のサブ画像削除処理
        if (isset($_POST['delete_images']) && is_array($_POST['delete_images'])) {
            foreach ($_POST['delete_images'] as $delete_id) {
                $stmt = $dbh->prepare("SELECT image_path FROM room_images WHERE id = :img_id AND room_id = :room_id AND is_main = 0");
                $stmt->execute([':img_id' => $delete_id, ':room_id' => $id]);
                if ($del_path = $stmt->fetchColumn()) {
                    if (file_exists('../' . $del_path))
                        unlink('../' . $del_path);
                    $stmt = $dbh->prepare("DELETE FROM room_images WHERE id = :img_id");
                    $stmt->execute([':img_id' => $delete_id]);
                }
            }
        }

        // サブ画像がアップロードされた場合 (追加)
        if ($sub_images_uploaded) {
            // 既存削除ロジックを廃止し、追加のみ行う（削除は上の個別削除で対応）
            // ただし上限チェックなどは本来すべきだが、簡易実装として追加する

            // 新しいサブ画像をアップロード (4枚まで - 既存枚数考慮なしの簡易実装)
            $sub_image_files = $_FILES['sub_images'];
            $image_count = 0;
            foreach ($sub_image_files['tmp_name'] as $key => $tmp_name) {
                if ($image_count >= 4)
                    break;
                if ($sub_image_files['error'][$key] === UPLOAD_ERR_OK) {
                    $file_info = [
                        'name' => $sub_image_files['name'][$key],
                        'type' => $sub_image_files['type'][$key],
                        'tmp_name' => $tmp_name,
                        'error' => $sub_image_files['error'][$key],
                        'size' => $sub_image_files['size'][$key]
                    ];
                    $result = upload_image($file_info, 'rooms/', 'room_' . $id);
                    if (!$result['status']) {
                        throw new Exception("サブ画像のアップロード失敗: " . $result['error']);
                    }
                    if ($result['path']) {
                        $sql = "INSERT INTO room_images (room_id, image_path, is_main) VALUES (:id, :path, 0)";
                        $stmt = $dbh->prepare($sql);
                        $stmt->execute([':id' => $id, ':path' => $result['path']]);
                        $image_count++;
                    }
                }
            }
        }

        // コミット
        $dbh->commit();
        $_SESSION['message'] = t('admin_update_success');
        header('Location: rooms.php');
        exit();

    } catch (Exception $e) {
        // ロールバック
        $dbh->rollBack();
        $error = t('admin_update_fail', h($e->getMessage()));
    }
}

// --- データ表示 (GET) ---
try {
    // 部屋タイプ取得 (フォーム用)
    $stmt_types = $dbh->query("SELECT id, name FROM room_types ORDER BY id ASC");
    $room_types_for_form = $stmt_types->fetchAll(PDO::FETCH_ASSOC);

    // 編集対象の部屋情報を取得
    $stmt_room = $dbh->prepare("SELECT * FROM rooms WHERE id = :id");
    $stmt_room->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt_room->execute();
    $room = $stmt_room->fetch(PDO::FETCH_ASSOC);

    if (!$room) {
        header('Location: rooms.php');
        exit();
    }

    // この部屋の既存の画像を取得
    $stmt_images = $dbh->prepare("SELECT * FROM room_images WHERE room_id = :id ORDER BY is_main DESC, id ASC");
    $stmt_images->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt_images->execute();
    $images = $stmt_images->fetchAll(PDO::FETCH_ASSOC);

    // 画像をメインとサブに分類
    $main_image = null;
    $sub_images = [];
    foreach ($images as $image) {
        if ($image['is_main']) {
            $main_image = $image;
        } else {
            $sub_images[] = $image;
        }
    }

} catch (PDOException $e) {
    error_log("Edit room error: " . $e->getMessage());
    $_SESSION['error'] = 'データの取得中にエラーが発生しました。';
    header('Location: rooms.php');
    exit();
}

require_once 'admin_header.php';
$csrf_token = generate_csrf_token();
?>
<!-- Tailwind Layout -->
<div class="max-w-4xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?php echo h(t('admin_edit_room')); ?></h2>
        <a href="rooms.php" class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> <?php echo h(t('admin_cancel')); ?>
        </a>
    </div>

    <?php if ($error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
        <form action="edit_room.php?id=<?php echo h($id); ?>" method="POST" enctype="multipart/form-data"
            class="space-y-8">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

            <!-- Basic Info Section -->
            <div class="space-y-6">
                <h3
                    class="text-lg font-bold text-gray-700 dark:text-gray-200 border-b border-gray-100 dark:border-gray-700 pb-2">
                    <?php echo h(t('admin_basic_info')); ?>
                </h3>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="name"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_name_jp')); ?>
                            <span class="text-red-500">*</span></label>
                        <input type="text" id="name" name="name" value="<?php echo h($room['name']); ?>" required
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                    <div>
                        <label for="name_en"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_name_en')); ?></label>
                        <input type="text" id="name_en" name="name_en" value="<?php echo h($room['name_en'] ?? ''); ?>"
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="room_type_id"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_room_type')); ?>
                            <span class="text-red-500">*</span></label>
                        <select id="room_type_id" name="room_type_id" required
                            class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                            <option value=""><?php echo h(t('book_select_placeholder')); ?></option>
                            <?php foreach ($room_types_for_form as $type): ?>
                                <option value="<?php echo h($type['id']); ?>" <?php echo ($type['id'] == $room['room_type_id']) ? 'selected' : ''; ?>>
                                    <?php echo h($type['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- Empty col for spacing/alignment if needed, or just let it span -->
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label for="price_adult"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_price_adult')); ?>
                            <span class="text-red-500">*</span></label>
                        <div class="relative rounded-md shadow-sm">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                <span class="text-gray-500 sm:text-sm">¥</span>
                            </div>
                            <input type="number" id="price_adult" name="price_adult" min="0" step="100"
                                value="<?php echo h($room['price_adult'] ?? 4500); ?>" required
                                class="block w-full rounded-md border-gray-300 pl-7 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        </div>
                    </div>
                    <div>
                        <label for="price_child"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_price_child')); ?>
                            <span class="text-red-500">*</span></label>
                        <div class="relative rounded-md shadow-sm">
                            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3">
                                <span class="text-gray-500 sm:text-sm">¥</span>
                            </div>
                            <input type="number" id="price_child" name="price_child" min="0" step="100"
                                value="<?php echo h($room['price_child'] ?? 2500); ?>" required
                                class="block w-full rounded-md border-gray-300 pl-7 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Amenities Section -->
            <div class="space-y-6 pt-6 border-t border-gray-100 dark:border-gray-700">
                <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200">定員・設備</h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">部屋の設備情報を設定します（フロントページに表示されます）</p>

                <div id="amenities-container" class="space-y-3">
                    <?php
                    $room_amenities = [];
                    if (!empty($room['amenities'])) {
                        $room_amenities = json_decode($room['amenities'], true) ?: [];
                    }
                    // デフォルトアメニティ
                    if (empty($room_amenities)) {
                        $room_amenities = [
                            ['icon' => 'people', 'label' => '最大 ' . ($room['capacity'] ?? 4) . ' 名'],
                            ['icon' => 'wifi', 'label' => '無料Wi-Fi'],
                            ['icon' => 'ac_unit', 'label' => 'エアコン'],
                            ['icon' => 'shower', 'label' => 'シャワー・バス']
                        ];
                    }
                    foreach ($room_amenities as $index => $amenity):
                        ?>
                        <div class="amenity-row flex flex-col md:flex-row md:items-center gap-3 p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700/50 shadow-sm transition-all hover:shadow-md">
                            <div class="w-full md:w-auto">
                                <select name="amenity_icon[]"
                                    class="w-full md:w-48 rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-sm py-2">
                                    <option value="people" <?php echo ($amenity['icon'] ?? '') === 'people' ? 'selected' : ''; ?>>
                                        people 定員</option>
                                    <option value="wifi" <?php echo ($amenity['icon'] ?? '') === 'wifi' ? 'selected' : ''; ?>>wifi
                                        Wi-Fi</option>
                                    <option value="ac_unit" <?php echo ($amenity['icon'] ?? '') === 'ac_unit' ? 'selected' : ''; ?>>ac_unit エアコン</option>
                                    <option value="shower" <?php echo ($amenity['icon'] ?? '') === 'shower' ? 'selected' : ''; ?>>
                                        shower シャワー</option>
                                    <option value="bed" <?php echo ($amenity['icon'] ?? '') === 'bed' ? 'selected' : ''; ?>>bed
                                        ベッド</option>
                                    <option value="tv" <?php echo ($amenity['icon'] ?? '') === 'tv' ? 'selected' : ''; ?>>tv テレビ
                                    </option>
                                    <option value="kitchen" <?php echo ($amenity['icon'] ?? '') === 'kitchen' ? 'selected' : ''; ?>>kitchen キッチン</option>
                                    <option value="local_parking" <?php echo ($amenity['icon'] ?? '') === 'local_parking' ? 'selected' : ''; ?>>local_parking 駐車場</option>
                                    <option value="smoke_free" <?php echo ($amenity['icon'] ?? '') === 'smoke_free' ? 'selected' : ''; ?>>smoke_free 禁煙</option>
                                    <option value="pets" <?php echo ($amenity['icon'] ?? '') === 'pets' ? 'selected' : ''; ?>>pets
                                        ペット可</option>
                                    <option value="check_circle" <?php echo ($amenity['icon'] ?? '') === 'check_circle' ? 'selected' : ''; ?>>check_circle その他</option>
                                </select>
                            </div>
                            
                            <div class="flex items-center gap-2 w-full md:flex-grow">
                                <input type="text" name="amenity_label[]" value="<?php echo h($amenity['label'] ?? ''); ?>"
                                    class="w-full flex-grow rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-sm py-2"
                                    placeholder="設備名を入力">
                                <button type="button" onclick="removeAmenity(this)"
                                    class="flex-shrink-0 text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 p-2 rounded-full transition-colors" title="削除">
                                    <span class="material-icons">delete</span>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="pt-2">
                    <button type="button" onclick="addAmenity()"
                        class="inline-flex items-center gap-2 text-sm font-medium text-primary hover:text-primary/80 transition-colors bg-blue-50 dark:bg-blue-900/20 px-4 py-2 rounded-lg hover:bg-blue-100 dark:hover:bg-blue-900/30">
                        <span class="material-icons text-lg">add_circle</span>
                        設備を追加
                    </button>
                </div>
            </div>

            <!-- Image Upload Section -->
            <div class="space-y-6 pt-6 border-t border-gray-100 dark:border-gray-700">
                <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200"><?php echo h(t('admin_room_images')); ?>
                </h3>
                <p class="text-sm text-gray-500 dark:text-gray-400"><?php echo h(t('admin_image_upload')); ?></p>

                <!-- Main Image -->
                <div class="bg-gray-50 dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <label
                        class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-3"><?php echo h(t('admin_image_main')); ?></label>

                    <div class="flex items-start gap-6">
                        <div class="flex-shrink-0">
                            <?php if ($main_image): ?>
                                <div class="relative group">
                                    <img src="../assets/<?php echo h($main_image['image_path']); ?>" alt="Main Image"
                                        class="w-32 h-32 object-cover rounded shadow-sm border border-gray-300 dark:border-gray-600">
                                    <span
                                        class="absolute bottom-0 left-0 right-0 bg-black bg-opacity-50 text-white text-xs text-center py-1 rounded-b">Current</span>
                                </div>
                            <?php else: ?>
                                <div
                                    class="w-32 h-32 flex items-center justify-center bg-gray-200 dark:bg-gray-700 rounded text-gray-400">
                                    <span class="text-xs"><?php echo h(t('admin_no_image')); ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex-grow">
                            <label
                                class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">変更する場合のみ選択</label>
                            <input type="file" id="main_image" name="main_image"
                                accept="image/jpeg, image/png, image/gif"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-white hover:file:bg-opacity-90 transition">
                        </div>
                    </div>
                </div>

                <!-- Sub Images -->
                <div class="bg-gray-50 dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <label
                        class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-3"><?php echo h(t('admin_image_sub')); ?></label>

                    <?php if (!empty($sub_images)): ?>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                            <?php foreach ($sub_images as $img): ?>
                                <div
                                    class="relative bg-white dark:bg-gray-900 p-2 rounded shadow-sm border border-gray-200 dark:border-gray-700 text-center">
                                    <img src="../assets/<?php echo h($img['image_path']); ?>" alt="Sub Image"
                                        class="w-full h-24 object-cover rounded mb-2">
                                    <label
                                        class="inline-flex items-center text-xs text-red-500 cursor-pointer hover:text-red-700">
                                        <input type="checkbox" name="delete_images[]" value="<?php echo h($img['id']); ?>"
                                            class="rounded border-gray-300 text-red-600 shadow-sm focus:border-red-300 focus:ring focus:ring-red-200 focus:ring-opacity-50 mr-1">
                                        <?php echo h(t('admin_delete')); ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-sm text-gray-500 mb-4"><?php echo h(t('admin_no_image')); ?></p>
                    <?php endif; ?>

                    <div>
                        <label for="sub_images"
                            class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1"><?php echo h(t('admin_image_upload_sub')); ?></label>
                        <input type="file" id="sub_images" name="sub_images[]" multiple
                            accept="image/jpeg, image/png, image/gif"
                            class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-gray-500 file:text-white hover:file:bg-gray-600 transition">
                        <p class="text-xs text-gray-400 mt-1">複数選択可</p>
                    </div>
                </div>
            </div>

            <div class="pt-6 flex items-center gap-4">
                <button type="submit"
                    class="bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition">
                    <?php echo h(t('admin_update')); ?>
                </button>
                <a href="rooms.php"
                    class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white font-medium">
                    <?php echo h(t('admin_cancel')); ?>
                </a>
            </div>
        </form>
    </div>
</div>

<script>
    // アメニティ追加/削除機能
    function addAmenity() {
        const container = document.getElementById('amenities-container');
        const row = document.createElement('div');
        row.className = 'amenity-row flex flex-col md:flex-row md:items-center gap-3 p-3 bg-gray-50 dark:bg-gray-800 rounded-lg border border-gray-200 dark:border-gray-700/50 shadow-sm transition-all hover:shadow-md';
        row.innerHTML = `
        <div class="w-full md:w-auto">
            <select name="amenity_icon[]" class="w-full md:w-48 rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-sm py-2">
                <option value="people">people 定員</option>
                <option value="wifi">wifi Wi-Fi</option>
                <option value="ac_unit">ac_unit エアコン</option>
                <option value="shower">shower シャワー</option>
                <option value="bed">bed ベッド</option>
                <option value="tv">tv テレビ</option>
                <option value="kitchen">kitchen キッチン</option>
                <option value="local_parking">local_parking 駐車場</option>
                <option value="smoke_free">smoke_free 禁煙</option>
                <option value="pets">pets ペット可</option>
                <option value="check_circle" selected>check_circle その他</option>
            </select>
        </div>
        <div class="flex items-center gap-2 w-full md:flex-grow">
            <input type="text" name="amenity_label[]" value=""
                class="w-full flex-grow rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white text-sm py-2"
                placeholder="設備名を入力">
            <button type="button" onclick="removeAmenity(this)" class="flex-shrink-0 text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-red-900/20 p-2 rounded-full transition-colors" title="削除">
                <span class="material-icons">delete</span>
            </button>
        </div>
    `;
        container.appendChild(row);
    }

    function removeAmenity(btn) {
        const rows = document.querySelectorAll('.amenity-row');
        if (rows.length > 1) {
            btn.closest('.amenity-row').remove();
        } else {
            alert('少なくとも1つの設備情報が必要です');
        }
    }
</script>

<?php require_once 'admin_footer.php'; ?>