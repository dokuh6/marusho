<?php
require_once 'admin_check.php';
require_once __DIR__ . '/../includes/line_messaging.php';

// Check permission (Strictly Manager)
require_permission(ROLE_MANAGER);

// Fetch Current Settings
$settings = [];
try {
    $stmt = $dbh->query("SELECT * FROM site_settings");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    $error = "設定取得エラー: " . $e->getMessage();
}

// LINE Messaging APIテスト送信
$line_test_result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'test_line') {
    validate_csrf_token();
    $test_token = $_POST['line_channel_token'] ?? '';
    $test_user_id = $_POST['line_user_id'] ?? '';

    if (!empty($test_token) && !empty($test_user_id)) {
        $line_test_result = sendLineTestMessage($dbh, $test_token, $test_user_id);
    } else {
        $line_test_result = ['success' => false, 'error' => 'チャネルトークンとユーザーIDを入力してください'];
    }
}

// トークン検証
$token_verify_result = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_token') {
    validate_csrf_token();
    $verify_token = $_POST['line_channel_token'] ?? '';

    if (!empty($verify_token)) {
        $token_verify_result = testLineChannelToken($verify_token);
    } else {
        $token_verify_result = ['success' => false, 'error' => 'トークンを入力してください'];
    }
}

// Handle POST (Settings Save)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (!isset($_POST['action']) || $_POST['action'] === 'save_settings')) {
    validate_csrf_token();

    try {
        $dbh->beginTransaction();

        // 1. Hero Image Upload
        if (isset($_FILES['top_hero_image']) && $_FILES['top_hero_image']['error'] === UPLOAD_ERR_OK) {
            $upload_result = upload_image($_FILES['top_hero_image'], 'hero/', 'hero_main');

            if ($upload_result['status']) {
                $sql = "INSERT INTO site_settings (setting_key, setting_value) VALUES ('top_hero_image', :val) ON DUPLICATE KEY UPDATE setting_value = :val";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':val' => $upload_result['path']]);

                if (!empty($settings['top_hero_image'])) {
                    $old_path = __DIR__ . '/../assets/' . $settings['top_hero_image'];
                    if (file_exists($old_path))
                        unlink($old_path);
                }
            } else {
                throw new Exception("画像アップロードエラー: " . $upload_result['error']);
            }
        } elseif (isset($_POST['delete_hero_image']) && $_POST['delete_hero_image'] == '1') {
            if (!empty($settings['top_hero_image'])) {
                $old_path = __DIR__ . '/../assets/' . $settings['top_hero_image'];
                if (file_exists($old_path))
                    unlink($old_path);

                $sql = "UPDATE site_settings SET setting_value = NULL WHERE setting_key = 'top_hero_image'";
                $stmt = $dbh->prepare($sql);
                $stmt->execute();
            }
        }

        // 2. LINE Messaging API設定 & 管理者メール & GA4 & SNS
        $text_settings = ['line_channel_token', 'line_user_id', 'admin_email', 'ga4_tracking_id', 'instagram_url', 'google_maps_embed_url'];
        foreach ($text_settings as $key) {
            if (isset($_POST[$key])) {
                $value = trim($_POST[$key]);
                $sql = "INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :val) ON DUPLICATE KEY UPDATE setting_value = :val";
                $stmt = $dbh->prepare($sql);
                $stmt->execute([':key' => $key, ':val' => $value]);
            }
        }

        // 3. 通知設定フラグ
        $notify_flags = ['notify_web_push', 'notify_line'];
        foreach ($notify_flags as $flag) {
            $value = isset($_POST[$flag]) ? '1' : '0';
            $sql = "INSERT INTO site_settings (setting_key, setting_value) VALUES (:key, :val) ON DUPLICATE KEY UPDATE setting_value = :val";
            $stmt = $dbh->prepare($sql);
            $stmt->execute([':key' => $flag, ':val' => $value]);
        }

        $dbh->commit();

        // 設定を再取得
        $stmt = $dbh->query("SELECT * FROM site_settings");
        $settings = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        $_SESSION['message'] = "設定を保存しました。";
        header("Location: settings.php");
        exit();

    } catch (Exception $e) {
        $dbh->rollBack();
        $error = "エラー: " . h($e->getMessage());
    }
}

$message = $_SESSION['message'] ?? '';
unset($_SESSION['message']);

// Push購読数を取得
$push_subscription_count = 0;
try {
    $stmt = $dbh->query("SELECT COUNT(*) FROM push_subscriptions");
    $push_subscription_count = $stmt->fetchColumn();
} catch (PDOException $e) {
    // テーブルがまだ存在しない場合はエラーを無視
}

include 'admin_header.php';
?>

<div class="max-w-4xl mx-auto">
    <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100 mb-6">サイト設定</h2>

    <?php if ($message): ?>
        <div class="bg-green-50 border-l-4 border-green-500 text-green-700 p-4 mb-6 rounded" role="alert">
            <?php echo h($message); ?>
        </div>
    <?php endif; ?>
    <?php if (isset($error) && $error): ?>
        <div class="bg-red-50 border-l-4 border-red-500 text-red-700 p-4 mb-6 rounded" role="alert">
            <?php echo h($error); ?>
        </div>
    <?php endif; ?>

    <form method="POST" enctype="multipart/form-data" class="admin-form space-y-6">
        <input type="hidden" name="action" value="save_settings">

        <!-- トップページ設定 -->
        <div class="bg-white dark:bg-surface-dark rounded-lg shadow p-6">
            <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 flex items-center gap-2">
                <span class="material-icons text-blue-500">image</span>
                トップページ設定
            </h3>

            <div class="mb-4">
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-2">トップメイン画像 (Hero Image)</label>

                <?php if (!empty($settings['top_hero_image'])): ?>
                    <div class="mb-3">
                        <img src="../assets/<?php echo h($settings['top_hero_image']); ?>" alt="Current Hero"
                            class="max-w-full h-auto max-h-48 rounded border">
                        <div class="mt-2">
                            <p class="text-sm text-gray-500">現在の設定画像</p>
                            <label class="text-red-500 cursor-pointer text-sm">
                                <input type="checkbox" name="delete_hero_image" value="1" class="mr-1"> この画像を削除する
                            </label>
                        </div>
                    </div>
                <?php else: ?>
                    <div
                        class="mb-3 bg-gray-100 dark:bg-gray-700 rounded h-32 flex items-center justify-center text-gray-500">
                        画像未設定
                    </div>
                <?php endif; ?>

                <input type="file" name="top_hero_image" accept="image/*"
                    class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
                <p class="text-sm text-gray-500 mt-1">※推奨サイズ: 1920x800px</p>
            </div>
        </div>

        <!-- 管理者メール設定 -->
        <div class="bg-white dark:bg-surface-dark rounded-lg shadow p-6">
            <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 flex items-center gap-2">
                <span class="material-icons text-blue-500">email</span>
                管理者メール設定
            </h3>

            <div class="mb-4">
                <label class="block font-medium text-gray-700 dark:text-gray-300 mb-2">
                    管理者メールアドレス
                    <span class="text-xs text-gray-500 ml-2">（お問い合わせ通知の配信先）</span>
                </label>
                <textarea name="admin_email" rows="3"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 dark:bg-gray-700 dark:text-white text-sm font-mono"
                    placeholder="admin@example.com&#10;manager@example.com"><?php echo h($settings['admin_email'] ?? ''); ?></textarea>
                <p class="text-sm text-gray-500 mt-1">
                    ※複数アドレスに送信する場合は、改行またはカンマで区切ってください。
                </p>
            </div>
        </div>

        <!-- 通知設定 -->
        <div class="bg-white dark:bg-surface-dark rounded-lg shadow p-6">
            <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 flex items-center gap-2">
                <span class="material-icons text-yellow-500">notifications</span>
                新規予約通知設定
            </h3>

            <!-- Web Push通知 -->
            <div class="mb-6 pb-6 border-b border-gray-200 dark:border-gray-700">
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h4 class="font-medium text-gray-700 dark:text-gray-300">Web Push通知</h4>
                        <p class="text-sm text-gray-500">ブラウザを閉じていても通知を受け取れます</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="notify_web_push" value="1" class="sr-only peer" <?php echo (!empty($settings['notify_web_push']) && $settings['notify_web_push'] == '1') ? 'checked' : ''; ?>>
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-blue-300 dark:peer-focus:ring-blue-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-blue-600">
                        </div>
                    </label>
                </div>

                <div class="bg-gray-50 dark:bg-gray-800 rounded p-3 text-sm">
                    <p class="text-gray-600 dark:text-gray-400 mb-2">
                        <span class="material-icons text-sm align-middle">info</span>
                        登録済みデバイス: <strong><?php echo $push_subscription_count; ?>台</strong>
                    </p>
                    <p class="text-gray-500 text-xs">
                        ※各デバイスで管理画面にアクセスし、通知を許可すると自動的に登録されます。
                    </p>
                </div>
            </div>

            <!-- LINE Messaging API -->
            <div>
                <div class="flex items-center justify-between mb-3">
                    <div>
                        <h4 class="font-medium text-gray-700 dark:text-gray-300 flex items-center gap-2">
                            LINE Messaging API
                            <span
                                class="text-xs bg-green-100 dark:bg-green-900/30 text-green-800 dark:text-green-400 px-2 py-0.5 rounded">推奨</span>
                        </h4>
                        <p class="text-sm text-gray-500">LINEアプリへ通知を送信します</p>
                    </div>
                    <label class="relative inline-flex items-center cursor-pointer">
                        <input type="checkbox" name="notify_line" value="1" class="sr-only peer" <?php echo (!empty($settings['notify_line']) && $settings['notify_line'] == '1') ? 'checked' : ''; ?>>
                        <div
                            class="w-11 h-6 bg-gray-200 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-green-300 dark:peer-focus:ring-green-800 rounded-full peer dark:bg-gray-700 peer-checked:after:translate-x-full rtl:peer-checked:after:-translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:start-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all dark:border-gray-600 peer-checked:bg-green-500">
                        </div>
                    </label>
                </div>

                <!-- チャネルアクセストークン -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        チャネルアクセストークン（長期）
                    </label>
                    <input type="text" name="line_channel_token" id="line_channel_token"
                        value="<?php echo h($settings['line_channel_token'] ?? ''); ?>" placeholder="チャネルアクセストークンを入力"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 dark:bg-gray-700 dark:text-white text-sm font-mono">
                </div>

                <!-- ユーザーID -->
                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                        送信先ユーザーID
                    </label>
                    <input type="text" name="line_user_id" id="line_user_id"
                        value="<?php echo h($settings['line_user_id'] ?? ''); ?>"
                        placeholder="Uxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx"
                        class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 dark:bg-gray-700 dark:text-white text-sm font-mono">
                    <p class="text-xs text-gray-500 mt-1">
                        ※ユーザーIDはLINE DevelopersコンソールまたはWebhookで取得できます。
                    </p>
                </div>

                <!-- テストボタン -->
                <div class="flex gap-2 mb-3">
                    <button type="button" id="verify-token-btn"
                        class="px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition text-sm font-medium">
                        <span class="material-icons text-sm align-middle mr-1">verified</span>
                        トークン検証
                    </button>
                    <button type="button" id="test-line-btn"
                        class="px-4 py-2 bg-green-500 text-white rounded-lg hover:bg-green-600 transition text-sm font-medium">
                        <span class="material-icons text-sm align-middle mr-1">send</span>
                        テスト送信
                    </button>
                </div>

                <?php if ($token_verify_result): ?>
                    <div
                        class="mt-3 p-3 rounded <?php echo $token_verify_result['success'] ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'; ?>">
                        <?php if ($token_verify_result['success']): ?>
                            <span class="material-icons text-sm align-middle">check_circle</span>
                            トークンは有効です。Bot名: <?php echo h($token_verify_result['botName'] ?? ''); ?>
                        <?php else: ?>
                            <span class="material-icons text-sm align-middle">error</span>
                            <?php echo h($token_verify_result['error']); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($line_test_result): ?>
                    <div
                        class="mt-3 p-3 rounded <?php echo $line_test_result['success'] ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700'; ?>">
                        <?php if ($line_test_result['success']): ?>
                            <span class="material-icons text-sm align-middle">check_circle</span>
                            <?php echo h($line_test_result['message']); ?>
                        <?php else: ?>
                            <span class="material-icons text-sm align-middle">error</span>
                            <?php echo h($line_test_result['error']); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- 設定手順 -->
                <details class="mt-4 bg-gray-50 dark:bg-gray-800 rounded-lg">
                    <summary class="px-4 py-3 cursor-pointer text-sm font-medium text-gray-700 dark:text-gray-300">
                        <span class="material-icons text-sm align-middle mr-1">help_outline</span>
                        設定手順を見る
                    </summary>
                    <div class="px-4 pb-4 text-sm text-gray-600 dark:text-gray-400">
                        <ol class="list-decimal list-inside space-y-2 mt-2">
                            <li><a href="https://developers.line.biz/" target="_blank"
                                    class="text-blue-600 hover:underline">LINE Developers</a> にアクセスしてログイン</li>
                            <li>プロバイダーを作成（なければ）</li>
                            <li>「新規チャネル作成」→「Messaging API」を選択</li>
                            <li>チャネルを作成後、「Messaging API設定」タブを開く</li>
                            <li>「チャネルアクセストークン（長期）」の「発行」をクリック</li>
                            <li>発行されたトークンを上のフィールドにコピー</li>
                            <li>LINE公式アカウントを友だち追加</li>
                            <li>Webhookを設定してユーザーIDを取得（またはBot情報から確認）</li>
                        </ol>
                        <div
                            class="mt-3 p-2 bg-yellow-50 dark:bg-yellow-900/20 rounded text-yellow-700 dark:text-yellow-300">
                            <span class="material-icons text-sm align-middle">info</span>
                            LINE Notifyは2025年3月末でサービス終了のため、Messaging APIへの移行を推奨します。
                        </div>
                    </div>
                </details>
            </div>
        </div>

        <!-- SEO / アクセス解析設定 -->
        <div class="bg-white dark:bg-surface-dark rounded-lg shadow p-6">
            <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 flex items-center gap-2">
                <span class="material-icons text-green-500">analytics</span>
                SEO / アクセス解析
            </h3>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Google Analytics 4 測定ID
                    <span class="text-xs text-gray-500 ml-2">（例: G-XXXXXXXXXX）</span>
                </label>
                <input type="text" name="ga4_tracking_id" value="<?php echo h($settings['ga4_tracking_id'] ?? ''); ?>"
                    placeholder="G-XXXXXXXXXX" pattern="G-[A-Z0-9]+"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 dark:bg-gray-700 dark:text-white text-sm font-mono">
                <p class="text-xs text-gray-500 mt-1">
                    ※GA4の管理画面で取得した測定IDを入力してください。空欄にすると無効になります。
                </p>
            </div>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Google Maps 埋め込みURL
                    <span class="text-xs text-gray-500 ml-2">（iframe src属性のURL）</span>
                </label>
                <input type="url" name="google_maps_embed_url"
                    value="<?php echo h($settings['google_maps_embed_url'] ?? ''); ?>"
                    placeholder="https://www.google.com/maps/embed?pb=..."
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-green-500 focus:border-green-500 dark:bg-gray-700 dark:text-white text-sm font-mono">
                <p class="text-xs text-gray-500 mt-1">
                    ※Googleマップ → 「共有」→「地図を埋め込む」からsrc URLをコピーしてください。
                </p>
            </div>
        </div>

        <!-- SNS連携設定 -->
        <div class="bg-white dark:bg-surface-dark rounded-lg shadow p-6">
            <h3 class="text-lg font-bold text-gray-700 dark:text-gray-200 mb-4 flex items-center gap-2">
                <span class="material-icons text-pink-500">share</span>
                SNS連携
            </h3>

            <div class="mb-4">
                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                    Instagram URL
                </label>
                <input type="url" name="instagram_url" value="<?php echo h($settings['instagram_url'] ?? ''); ?>"
                    placeholder="https://www.instagram.com/yourhandle/"
                    class="w-full px-3 py-2 border border-gray-300 dark:border-gray-600 rounded-lg focus:ring-2 focus:ring-pink-500 focus:border-pink-500 dark:bg-gray-700 dark:text-white text-sm">
                <p class="text-xs text-gray-500 mt-1">
                    ※入力するとフッターにInstagramリンクが表示されます。
                </p>
            </div>
        </div>

        <!-- 保存ボタン（追従型） -->
        <div class="sticky bottom-4 z-30 mt-6 flex justify-end">
            <button type="submit"
                class="px-6 py-3 bg-blue-600 text-white font-bold rounded-lg hover:bg-blue-700 transition shadow-lg flex items-center gap-2">
                <span class="material-icons">save</span>
                設定を保存
            </button>
        </div>
    </form>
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

        // トークン検証
        var verifyBtn = document.getElementById('verify-token-btn');
        if (verifyBtn) {
            verifyBtn.addEventListener('click', function () {
                var tokenInput = document.getElementById('line_channel_token');
                if (!tokenInput.value.trim()) {
                    alert('チャネルアクセストークンを入力してください');
                    return;
                }
                var form = document.querySelector('form.admin-form');
                var actionInput = form.querySelector('input[name="action"]');
                actionInput.value = 'verify_token';
                form.submit();
            });
        }

        // LINE テスト送信
        var testBtn = document.getElementById('test-line-btn');
        if (testBtn) {
            testBtn.addEventListener('click', function () {
                var tokenInput = document.getElementById('line_channel_token');
                var userIdInput = document.getElementById('line_user_id');

                if (!tokenInput.value.trim()) {
                    alert('チャネルアクセストークンを入力してください');
                    return;
                }
                if (!userIdInput.value.trim()) {
                    alert('送信先ユーザーIDを入力してください');
                    return;
                }

                var form = document.querySelector('form.admin-form');
                var actionInput = form.querySelector('input[name="action"]');
                actionInput.value = 'test_line';
                form.submit();
            });
        }
    });
</script>

<?php require_once 'admin_footer.php'; ?>