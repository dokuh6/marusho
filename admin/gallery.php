<?php
/**
 * ギャラリー画像管理ページ
 * 画像のアップロード、編集、削除、並び替えを管理
 */
require_once 'admin_check.php';

// カテゴリ定義
$categories = [
    'common' => '共用スペース',
    'room' => '客室',
    'exterior' => '外観',
    'surroundings' => '周辺環境'
];

// 画像アップロード処理
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();

    $action = $_POST['action'] ?? '';

    if ($action === 'upload') {
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $category = $_POST['category'] ?? 'common';
            $caption = trim($_POST['caption'] ?? '');
            $caption_en = trim($_POST['caption_en'] ?? '');

            // カテゴリバリデーション
            if (!array_key_exists($category, $categories)) {
                $category = 'common';
            }

            // ファイルバリデーション
            $allowed_types = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
            $file_type = $_FILES['image']['type'];
            $max_size = 5 * 1024 * 1024; // 5MB

            if (!in_array($file_type, $allowed_types)) {
                $_SESSION['flash_error'] = '許可されていないファイル形式です。JPEG, PNG, WebP, GIFのみ対応しています。';
            } elseif ($_FILES['image']['size'] > $max_size) {
                $_SESSION['flash_error'] = 'ファイルサイズが大きすぎます。5MB以下のファイルをアップロードしてください。';
            } else {
                // ファイル保存
                $ext = pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION);
                $filename = 'gallery_' . date('YmdHis') . '_' . uniqid() . '.' . $ext;
                $upload_dir = __DIR__ . '/../assets/images/gallery/';

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $target_path = $upload_dir . $filename;
                if (move_uploaded_file($_FILES['image']['tmp_name'], $target_path)) {
                    // 最大sort_orderを取得
                    $stmt = $dbh->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM gallery_images");
                    $next_order = $stmt->fetchColumn();

                    $stmt = $dbh->prepare("INSERT INTO gallery_images (category, image_path, caption, caption_en, sort_order) VALUES (:cat, :path, :cap, :cap_en, :sort)");
                    $stmt->execute([
                        ':cat' => $category,
                        ':path' => 'images/gallery/' . $filename,
                        ':cap' => $caption,
                        ':cap_en' => $caption_en,
                        ':sort' => $next_order
                    ]);
                    $_SESSION['flash_success'] = '画像をアップロードしました。';
                } else {
                    $_SESSION['flash_error'] = 'ファイルの保存に失敗しました。';
                }
            }
        }
        header('Location: gallery.php');
        exit;
    }

    if ($action === 'delete' && isset($_POST['id'])) {
        $id = (int) $_POST['id'];
        // 画像パスを取得
        $stmt = $dbh->prepare("SELECT image_path FROM gallery_images WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $image = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($image) {
            // ファイル削除
            $file_path = __DIR__ . '/../assets/' . $image['image_path'];
            if (file_exists($file_path)) {
                unlink($file_path);
            }
            // DB削除
            $stmt = $dbh->prepare("DELETE FROM gallery_images WHERE id = :id");
            $stmt->execute([':id' => $id]);
            $_SESSION['flash_success'] = '画像を削除しました。';
        }
        header('Location: gallery.php');
        exit;
    }

    if ($action === 'update' && isset($_POST['id'])) {
        $id = (int) $_POST['id'];
        $caption = trim($_POST['caption'] ?? '');
        $caption_en = trim($_POST['caption_en'] ?? '');
        $category = $_POST['category'] ?? 'common';
        $is_visible = isset($_POST['is_visible']) ? 1 : 0;

        if (!array_key_exists($category, $categories)) {
            $category = 'common';
        }

        $stmt = $dbh->prepare("UPDATE gallery_images SET caption = :cap, caption_en = :cap_en, category = :cat, is_visible = :vis WHERE id = :id");
        $stmt->execute([':cap' => $caption, ':cap_en' => $caption_en, ':cat' => $category, ':vis' => $is_visible, ':id' => $id]);
        $_SESSION['flash_success'] = '画像情報を更新しました。';
        header('Location: gallery.php');
        exit;
    }
}

// 画像一覧取得
$filter_category = $_GET['category'] ?? '';
$sql = "SELECT * FROM gallery_images";
$params = [];
if (!empty($filter_category) && array_key_exists($filter_category, $categories)) {
    $sql .= " WHERE category = :cat";
    $params[':cat'] = $filter_category;
}
$sql .= " ORDER BY sort_order ASC, id DESC";
$stmt = $dbh->prepare($sql);
$stmt->execute($params);
$images = $stmt->fetchAll(PDO::FETCH_ASSOC);

$csrf_token = generate_csrf_token();

require_once 'admin_header.php';
?>

<div class="max-w-7xl mx-auto px-4 py-8">
    <!-- ヘッダー -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white flex items-center gap-3">
                <span class="material-icons text-3xl text-brand-gold">photo_library</span>
                ギャラリー管理
            </h1>
            <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">写真の追加・編集・削除を行います（
                <?php echo count($images); ?>枚）
            </p>
        </div>
    </div>

    <?php if (!empty($_SESSION['flash_success'])): ?>
        <div
            class="mb-6 p-4 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-xl flex items-center gap-3">
            <span class="material-icons text-green-600">check_circle</span>
            <span class="text-green-800 dark:text-green-200 font-medium">
                <?php echo h($_SESSION['flash_success']); ?>
            </span>
        </div>
        <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>

    <?php if (!empty($_SESSION['flash_error'])): ?>
        <div
            class="mb-6 p-4 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-xl flex items-center gap-3">
            <span class="material-icons text-red-600">error</span>
            <span class="text-red-800 dark:text-red-200 font-medium">
                <?php echo h($_SESSION['flash_error']); ?>
            </span>
        </div>
        <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>

    <!-- アップロードフォーム -->
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-200 dark:border-gray-700 p-6 mb-8">
        <h2 class="text-lg font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
            <span class="material-icons text-brand-gold">add_photo_alternate</span>
            画像アップロード
        </h2>
        <form method="POST" enctype="multipart/form-data" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="action" value="upload">

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">画像ファイル <span
                            class="text-red-500">*</span></label>
                    <input type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" required
                        class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-semibold file:bg-brand-gold/10 file:text-brand-gold hover:file:bg-brand-gold/20 transition-all">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">カテゴリ</label>
                    <select name="category"
                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2">
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?php echo h($key); ?>">
                                <?php echo h($label); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">キャプション（日本語）</label>
                    <input type="text" name="caption"
                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2"
                        placeholder="例: リビングルーム">
                </div>
                <div>
                    <label
                        class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Caption（English）</label>
                    <input type="text" name="caption_en"
                        class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2"
                        placeholder="e.g. Living Room">
                </div>
            </div>

            <button type="submit"
                class="inline-flex items-center gap-2 px-6 py-2.5 bg-brand-gold text-white text-sm font-bold rounded-xl hover:bg-brand-gold/90 transition-all shadow-sm">
                <span class="material-icons text-sm">cloud_upload</span>
                アップロード
            </button>
            <span class="text-xs text-gray-500 ml-3">※ JPEG, PNG, WebP, GIF対応。最大5MB。</span>
        </form>
    </div>

    <!-- カテゴリフィルター -->
    <div class="flex items-center gap-2 mb-6 flex-wrap">
        <span class="text-sm font-medium text-gray-700 dark:text-gray-300 mr-2">フィルター:</span>
        <a href="gallery.php"
            class="px-3 py-1.5 text-xs font-bold rounded-full transition-all <?php echo empty($filter_category) ? 'bg-brand-gold text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200'; ?>">
            すべて
        </a>
        <?php foreach ($categories as $key => $label): ?>
            <a href="gallery.php?category=<?php echo h($key); ?>"
                class="px-3 py-1.5 text-xs font-bold rounded-full transition-all <?php echo $filter_category === $key ? 'bg-brand-gold text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 hover:bg-gray-200'; ?>">
                <?php echo h($label); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- 画像一覧 -->
    <?php if (empty($images)): ?>
        <div class="text-center py-16 text-gray-400">
            <span class="material-icons text-6xl mb-4">photo_library</span>
            <p class="text-lg font-medium">画像がまだ登録されていません</p>
            <p class="text-sm mt-2">上のフォームから画像をアップロードしてください</p>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
            <?php foreach ($images as $img): ?>
                <div
                    class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700 overflow-hidden group">
                    <div class="relative aspect-[4/3] overflow-hidden">
                        <img src="../assets/<?php echo h($img['image_path']); ?>" alt="<?php echo h($img['caption']); ?>"
                            class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                        <?php if (!$img['is_visible']): ?>
                            <div class="absolute top-2 right-2 bg-red-500 text-white text-xs font-bold px-2 py-1 rounded-full">非表示
                            </div>
                        <?php endif; ?>
                        <div class="absolute top-2 left-2 bg-black/60 text-white text-xs font-bold px-2 py-1 rounded-full">
                            <?php echo h($categories[$img['category']] ?? $img['category']); ?>
                        </div>
                    </div>
                    <div class="p-4">
                        <p class="text-sm font-medium text-gray-900 dark:text-white truncate">
                            <?php echo h($img['caption'] ?: '(キャプションなし)'); ?>
                        </p>
                        <p class="text-xs text-gray-500 truncate">
                            <?php echo h($img['caption_en']); ?>
                        </p>

                        <div class="flex items-center gap-2 mt-3">
                            <!-- 編集ボタン -->
                            <button
                                onclick="openEditModal(<?php echo $img['id']; ?>, '<?php echo h(addslashes($img['caption'])); ?>', '<?php echo h(addslashes($img['caption_en'])); ?>', '<?php echo h($img['category']); ?>', <?php echo $img['is_visible']; ?>)"
                                class="flex-1 text-center text-xs font-bold text-blue-600 bg-blue-50 dark:bg-blue-900/20 px-3 py-2 rounded-lg hover:bg-blue-100 transition-all">
                                <span class="material-icons text-sm align-middle mr-1">edit</span>編集
                            </button>
                            <!-- 削除ボタン -->
                            <form method="POST" class="flex-1" onsubmit="return confirm('この画像を削除しますか？');">
                                <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?php echo $img['id']; ?>">
                                <button type="submit"
                                    class="w-full text-center text-xs font-bold text-red-600 bg-red-50 dark:bg-red-900/20 px-3 py-2 rounded-lg hover:bg-red-100 transition-all">
                                    <span class="material-icons text-sm align-middle mr-1">delete</span>削除
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- 編集モーダル -->
<div id="editModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl max-w-md w-full p-6">
        <h3 class="text-lg font-bold text-gray-900 dark:text-white mb-4 flex items-center gap-2">
            <span class="material-icons text-brand-gold">edit</span>
            画像情報を編集
        </h3>
        <form method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" id="edit_id">

            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">カテゴリ</label>
                <select name="category" id="edit_category"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2">
                    <?php foreach ($categories as $key => $label): ?>
                        <option value="<?php echo h($key); ?>">
                            <?php echo h($label); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">キャプション（日本語）</label>
                <input type="text" name="caption" id="edit_caption"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2">
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Caption（English）</label>
                <input type="text" name="caption_en" id="edit_caption_en"
                    class="w-full rounded-lg border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-white focus:ring-brand-gold focus:border-brand-gold text-sm py-2">
            </div>
            <div>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="is_visible" id="edit_visible" value="1"
                        class="form-checkbox h-4 w-4 text-brand-gold rounded">
                    <span class="text-sm text-gray-700 dark:text-gray-300">表示する</span>
                </label>
            </div>

            <div class="flex gap-3 pt-2">
                <button type="submit"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-brand-gold text-white text-sm font-bold rounded-xl hover:bg-brand-gold/90 transition-all">
                    <span class="material-icons text-sm">save</span>保存
                </button>
                <button type="button" onclick="closeEditModal()"
                    class="flex-1 inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 text-sm font-bold rounded-xl hover:bg-gray-200 transition-all">
                    キャンセル
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    // 編集モーダル
    function openEditModal(id, caption, captionEn, category, isVisible) {
        document.getElementById('edit_id').value = id;
        document.getElementById('edit_caption').value = caption;
        document.getElementById('edit_caption_en').value = captionEn;
        document.getElementById('edit_category').value = category;
        document.getElementById('edit_visible').checked = isVisible == 1;
        document.getElementById('editModal').classList.remove('hidden');
        document.getElementById('editModal').classList.add('flex');
    }

    function closeEditModal() {
        document.getElementById('editModal').classList.add('hidden');
        document.getElementById('editModal').classList.remove('flex');
    }

    // モーダル外クリックで閉じる
    document.getElementById('editModal').addEventListener('click', function (e) {
        if (e.target === this) closeEditModal();
    });
</script>

<?php require_once 'admin_footer.php'; ?>