<?php
require_once 'admin_check.php';

// Check permission
require_permission([ROLE_MANAGER, ROLE_STAFF]);

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$news = [
    'title' => '',
    'title_en' => '',
    'content' => '',
    'content_en' => '',
    'published_at' => date('Y-m-d'),
    'is_visible' => 1,
    'main_image' => ''
];
$sub_images = [];

if ($id) {
    // Edit Mode: Fetch existing data
    try {
        $stmt = $dbh->prepare("SELECT * FROM news WHERE id = :id");
        $stmt->execute([':id' => $id]);
        $fetched = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fetched) {
            $news = $fetched;
            // Fetch sub images
            $stmt_sub = $dbh->prepare("SELECT * FROM news_images WHERE news_id = :id");
            $stmt_sub->execute([':id' => $id]);
            $sub_images = $stmt_sub->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $_SESSION['error'] = "指定されたお知らせが見つかりません。";
            header("Location: news.php");
            exit();
        }
    } catch (PDOException $e) {
        error_log("Edit news error: " . $e->getMessage());
        $_SESSION['error'] = 'データの取得中にエラーが発生しました。';
        header('Location: news.php');
        exit();
    }
}

// Handle POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validate_csrf_token();

    $title = $_POST['title'] ?? '';
    $title_en = $_POST['title_en'] ?? '';
    $content = $_POST['content'] ?? ''; // HTML content
    $content_en = $_POST['content_en'] ?? ''; // HTML content
    $published_at = $_POST['published_at'] ?? date('Y-m-d');
    $is_visible = isset($_POST['is_visible']) ? 1 : 0;

    try {
        $dbh->beginTransaction();

        if ($id) {
            // Update
            $sql = "UPDATE news SET title = :title, title_en = :title_en, content = :content, content_en = :content_en, published_at = :published_at, is_visible = :is_visible WHERE id = :id";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':title' => $title,
                ':title_en' => $title_en,
                ':content' => $content,
                ':content_en' => $content_en,
                ':published_at' => $published_at,
                ':is_visible' => $is_visible,
                ':id' => $id
            ]);
            $target_id = $id;
            $message = "お知らせを更新しました。";
        } else {
            // Insert
            $sql = "INSERT INTO news (title, title_en, content, content_en, published_at, is_visible, main_image) VALUES (:title, :title_en, :content, :content_en, :published_at, :is_visible, '')";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([
                ':title' => $title,
                ':title_en' => $title_en,
                ':content' => $content,
                ':content_en' => $content_en,
                ':published_at' => $published_at,
                ':is_visible' => $is_visible
            ]);
            $target_id = $dbh->lastInsertId();
            $message = "お知らせを作成しました。";
        }

        // --- Main Image Processing ---
        if (isset($_FILES['main_image_file']) && $_FILES['main_image_file']['error'] === UPLOAD_ERR_OK) {
            $upload_result = upload_image($_FILES['main_image_file'], 'news/', 'news_main_' . $target_id);
            if ($upload_result['status']) {
                // Remove old image if exists
                if ($id && !empty($news['main_image'])) {
                    $old_path = __DIR__ . '/../assets/' . $news['main_image'];
                    if (file_exists($old_path))
                        unlink($old_path);
                }
                // Update DB
                $stmt = $dbh->prepare("UPDATE news SET main_image = :path WHERE id = :id");
                $stmt->execute([':path' => $upload_result['path'], ':id' => $target_id]);
            } else {
                throw new Exception("メイン画像のアップロード失敗: " . $upload_result['error']);
            }
        } elseif (isset($_POST['delete_main_image']) && $_POST['delete_main_image'] == '1') {
            // Delete request
            if (!empty($news['main_image'])) {
                $old_path = __DIR__ . '/../assets/' . $news['main_image'];
                if (file_exists($old_path))
                    unlink($old_path);
                $stmt = $dbh->prepare("UPDATE news SET main_image = NULL WHERE id = :id");
                $stmt->execute([':id' => $target_id]);
            }
        }

        // --- Sub Images Processing ---
        // 1. Delete requested images
        if (isset($_POST['delete_sub_images']) && is_array($_POST['delete_sub_images'])) {
            foreach ($_POST['delete_sub_images'] as $del_id) {
                $stmt = $dbh->prepare("SELECT image_path FROM news_images WHERE id = :id AND news_id = :news_id");
                $stmt->execute([':id' => $del_id, ':news_id' => $target_id]);
                if ($path = $stmt->fetchColumn()) {
                    $file_path = __DIR__ . '/../assets/' . $path;
                    if (file_exists($file_path))
                        unlink($file_path);
                    $stmt = $dbh->prepare("DELETE FROM news_images WHERE id = :id");
                    $stmt->execute([':id' => $del_id]);
                }
            }
        }

        // 2. Upload new images
        if (isset($_FILES['sub_images']) && !empty($_FILES['sub_images']['name'][0])) {
            $files = $_FILES['sub_images'];
            foreach ($files['name'] as $key => $name) {
                if ($files['error'][$key] === UPLOAD_ERR_OK) {
                    $tmp_file = [
                        'name' => $files['name'][$key],
                        'type' => $files['type'][$key],
                        'tmp_name' => $files['tmp_name'][$key],
                        'error' => $files['error'][$key],
                        'size' => $files['size'][$key]
                    ];
                    $upload_result = upload_image($tmp_file, 'news/', 'news_sub_' . $target_id);
                    if ($upload_result['status']) {
                        $stmt = $dbh->prepare("INSERT INTO news_images (news_id, image_path) VALUES (:news_id, :path)");
                        $stmt->execute([':news_id' => $target_id, ':path' => $upload_result['path']]);
                    } else {
                        // Warning but continue
                        // throw new Exception("サブ画像のアップロード失敗: " . $upload_result['error']);
                    }
                }
            }
        }

        $dbh->commit();
        $_SESSION['message'] = $message;
        header("Location: news.php");
        exit();

    } catch (Exception $e) {
        $dbh->rollBack();
        $error = "保存エラー: " . h($e->getMessage());
    }
}

include 'admin_header.php';
?>
<!-- TinyMCE -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/tinymce/6.8.2/tinymce.min.js" referrerpolicy="origin"></script>
<script>
    tinymce.init({
        selector: 'textarea.rich-text',
        height: 400,
        menubar: false,
        plugins: [
            'advlist', 'autolink', 'lists', 'link', 'charmap', 'preview',
            'anchor', 'searchreplace', 'visualblocks', 'code', 'fullscreen',
            'insertdatetime', 'media', 'table', 'code', 'help', 'wordcount'
        ],
        toolbar: 'undo redo | blocks | ' +
            'bold italic forecolor | alignleft aligncenter ' +
            'alignright alignjustify | bullist numlist outdent indent | ' +
            'removeformat | help',
        content_style: 'body { font-family:Helvetica,Arial,sans-serif; font-size:14px }'
    });
</script>

<div class="max-w-4xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100"><?php echo $id ? 'お知らせ編集' : '新規お知らせ登録'; ?></h2>
        <a href="news.php" class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> キャンセル
        </a>
    </div>

    <?php if (isset($error) && $error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded shadow-sm" role="alert">
            <p><?php echo h($error); ?></p>
        </div>
    <?php endif; ?>

    <div class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark p-6">
        <form method="POST" enctype="multipart/form-data" class="space-y-6 admin-form">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">タイトル (日) <span
                            class="text-red-500">*</span></label>
                    <input type="text" name="title" value="<?php echo h($news['title']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">タイトル (英)</label>
                    <input type="text" name="title_en" value="<?php echo h($news['title_en']); ?>"
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">公開日 <span
                            class="text-red-500">*</span></label>
                    <input type="date" name="published_at" value="<?php echo h($news['published_at']); ?>" required
                        class="block w-full rounded-md border-gray-300 shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600 dark:text-white">
                </div>
                <div>
                    <span class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">表示設定</span>
                    <label class="inline-flex items-center">
                        <input type="checkbox" name="is_visible" value="1" <?php echo $news['is_visible'] ? 'checked' : ''; ?>
                            class="rounded border-gray-300 text-primary shadow-sm focus:border-primary focus:ring focus:ring-primary focus:ring-opacity-50 dark:bg-gray-700 dark:border-gray-600">
                        <span class="ml-2 text-gray-700 dark:text-gray-300">サイトに表示する</span>
                    </label>
                </div>
            </div>

            <div class="space-y-6 pt-6 border-t border-gray-100 dark:border-gray-700">
                <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200">画像設定</h3>

                <!-- Main Image -->
                <div class="bg-gray-50 dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <label class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-3">メイン画像</label>

                    <div class="flex items-start gap-6">
                        <div class="flex-shrink-0">
                            <?php if (!empty($news['main_image'])): ?>
                                <div class="relative group">
                                    <img src="../assets/<?php echo h($news['main_image']); ?>" alt="Main Image"
                                        class="w-32 h-32 object-cover rounded shadow-sm border border-gray-300 dark:border-gray-600">
                                    <label
                                        class="absolute bottom-0 left-0 right-0 bg-red-600 bg-opacity-90 text-white text-xs text-center py-1 rounded-b cursor-pointer hover:bg-red-700 transition">
                                        <input type="checkbox" name="delete_main_image" value="1" class="hidden"> 削除する
                                    </label>
                                </div>
                            <?php else: ?>
                                <div
                                    class="w-32 h-32 flex items-center justify-center bg-gray-200 dark:bg-gray-700 rounded text-gray-400">
                                    <span class="text-xs">No Image</span>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="flex-grow">
                            <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">画像を選択</label>
                            <input type="file" name="main_image_file" accept="image/*"
                                class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-primary file:text-white hover:file:bg-opacity-90 transition">
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">※新しい画像をアップロードすると上書きされます</p>
                        </div>
                    </div>
                </div>

                <!-- Sub Images -->
                <div class="bg-gray-50 dark:bg-gray-800 p-4 rounded-lg border border-gray-200 dark:border-gray-700">
                    <label class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-3">サブ画像（複数枚可）</label>

                    <?php if (!empty($sub_images)): ?>
                        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
                            <?php foreach ($sub_images as $img): ?>
                                <div
                                    class="relative bg-white dark:bg-gray-900 p-2 rounded shadow-sm border border-gray-200 dark:border-gray-700 text-center">
                                    <img src="../assets/<?php echo h($img['image_path']); ?>"
                                        class="w-full h-24 object-cover rounded mb-2">
                                    <label
                                        class="inline-flex items-center text-xs text-red-500 cursor-pointer hover:text-red-700">
                                        <input type="checkbox" name="delete_sub_images[]" value="<?php echo h($img['id']); ?>"
                                            class="rounded border-gray-300 text-red-600 shadow-sm focus:border-red-300 focus:ring focus:ring-red-200 focus:ring-opacity-50 mr-1">
                                        削除
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div>
                        <input type="file" name="sub_images[]" multiple accept="image/*"
                            class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-gray-500 file:text-white hover:file:bg-gray-600 transition">
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">※Ctrlキーを押しながら選択で複数アップロード可能です</p>
                    </div>
                </div>
            </div>

            <div class="space-y-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">本文 (日) <span
                            class="text-red-500">*</span></label>
                    <textarea name="content" class="rich-text" rows="10"><?php echo h($news['content']); ?></textarea>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">本文 (英)</label>
                    <textarea name="content_en" class="rich-text"
                        rows="10"><?php echo h($news['content_en']); ?></textarea>
                </div>
            </div>

            <div class="pt-6 flex items-center gap-4">
                <button type="submit"
                    class="bg-primary hover:bg-opacity-90 text-white font-bold py-2.5 px-6 rounded-lg shadow-sm transition">
                    保存
                </button>
                <a href="news.php"
                    class="text-gray-600 hover:text-gray-800 dark:text-gray-400 dark:hover:text-white font-medium">
                    キャンセル
                </a>
            </div>
        </form>
    </div>
</div>

<?php
$csrf_token = generate_csrf_token();
?>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var token = "<?php echo h($csrf_token); ?>";
        var form = document.querySelector('form.admin-form');
        if (form) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'csrf_token';
            input.value = token;
            form.appendChild(input);
        }
    });
</script>

<?php require_once 'admin_footer.php'; ?>