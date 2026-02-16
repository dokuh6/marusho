<?php
require_once 'admin_check.php';
require_once 'admin_header.php';

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($id) {
    $stmt = $dbh->prepare("SELECT * FROM email_logs WHERE id = :id");
    $stmt->execute([':id' => $id]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);
}

if (!$log) {
    echo '<div class="alert alert-danger">指定された履歴が見つかりません。</div>';
    require_once 'admin_footer.php';
    exit;
}
?>

<!-- Tailwind Layout -->
<div class="max-w-7xl mx-auto">
    <div class="flex items-center justify-between mb-6">
        <h2 class="text-2xl font-bold text-gray-800 dark:text-gray-100">メール詳細</h2>
        <a href="email_logs.php"
            class="text-sm text-gray-500 hover:text-primary transition-colors flex items-center gap-1">
            <span class="material-icons text-base">arrow_back</span> 戻る
        </a>
    </div>

    <!-- Detail Card -->
    <div
        class="bg-white dark:bg-surface-dark rounded-xl shadow-sm border border-gray-100 dark:border-border-dark overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-800">
            <h3 class="text-lg font-bold text-gray-800 dark:text-white">
                <span class="font-normal text-gray-500 text-sm block mb-1">件名:</span>
                <?php echo h($log['subject']); ?>
            </h3>
        </div>

        <div class="p-6 space-y-6">
            <!-- Meta Data -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">送信日時</label>
                    <p class="text-gray-900 dark:text-gray-200 font-mono"><?php echo h($log['sent_at']); ?></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">送信先</label>
                    <p class="text-gray-900 dark:text-gray-200 font-mono"><?php echo h($log['to_email']); ?></p>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-500 dark:text-gray-400 mb-1">ステータス</label>
                    <?php if ($log['status'] == 'success'): ?>
                        <span
                            class="bg-green-100 text-green-800 text-xs px-2 py-1 rounded-full font-medium inline-block">成功</span>
                    <?php else: ?>
                        <span
                            class="bg-red-100 text-red-800 text-xs px-2 py-1 rounded-full font-medium inline-block">失敗</span>
                        <div class="text-red-500 text-sm mt-2 p-2 bg-red-50 rounded border border-red-100">
                            <?php echo h($log['error_message']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <hr class="border-gray-200 dark:border-gray-700">

            <!-- Content Area -->
            <div>
                <label class="block text-sm font-bold text-gray-700 dark:text-gray-300 mb-3">メール本文</label>

                <div class="flex gap-2 mb-4">
                    <button type="button"
                        class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors bg-gray-600 text-white hover:bg-gray-700 shadow-sm"
                        id="btn-preview" onclick="toggleView('preview')">HTMLプレビュー</button>
                    <button type="button"
                        class="px-3 py-1.5 text-sm font-medium rounded-md transition-colors bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 dark:bg-transparent dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-800"
                        id="btn-source" onclick="toggleView('source')">ソースコード</button>
                </div>

                <div id="email-preview-container"
                    class="border border-gray-200 dark:border-gray-700 rounded-lg overflow-hidden bg-white"
                    style="display:none;">
                    <iframe id="email-preview-frame" style="width: 100%; height: 600px; border: 0;"></iframe>
                </div>

                <div id="email-source-container"
                    class="border border-gray-200 dark:border-gray-700 rounded-lg p-4 bg-gray-50 dark:bg-gray-900 overflow-x-auto"
                    style="display:block;">
                    <pre
                        class="text-xs font-mono text-gray-600 dark:text-gray-300 whitespace-pre-wrap break-all"><?php echo h($log['body']); ?></pre>
                </div>
            </div>

            <!-- Header Info -->
            <div>
                <button class="text-sm text-gray-500 hover:text-gray-700 underline focus:outline-none" type="button"
                    onclick="document.getElementById('headerDetails').classList.toggle('hidden');">
                    ヘッダー情報を表示 / 非表示
                </button>
                <div class="hidden mt-3" id="headerDetails">
                    <div
                        class="bg-gray-100 dark:bg-gray-800 p-4 rounded-lg font-mono text-xs text-gray-600 dark:text-gray-400 break-all border border-gray-200 dark:border-gray-700">
                        <?php echo nl2br(h($log['headers'])); ?>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<textarea id="raw-email-content" style="display:none;"><?php echo h($log['body']); ?></textarea>

<script>
    function toggleView(view) {
        const previewBtn = document.getElementById('btn-preview');
        const sourceBtn = document.getElementById('btn-source');
        const previewContainer = document.getElementById('email-preview-container');
        const sourceContainer = document.getElementById('email-source-container');

        const activeClass = ['bg-gray-600', 'text-white', 'hover:bg-gray-700', 'shadow-sm'];
        const inactiveClass = ['bg-white', 'border', 'border-gray-300', 'text-gray-700', 'hover:bg-gray-50'];

        if (view === 'preview') {
            previewContainer.style.display = 'block';
            sourceContainer.style.display = 'none';

            // Tailwind classes toggle active/inactive
            activeClass.forEach(c => previewBtn.classList.add(c));
            inactiveClass.forEach(c => previewBtn.classList.remove(c));

            activeClass.forEach(c => sourceBtn.classList.remove(c));
            inactiveClass.forEach(c => sourceBtn.classList.add(c));

            loadPreview();
        } else {
            previewContainer.style.display = 'none';
            sourceContainer.style.display = 'block';

            activeClass.forEach(c => sourceBtn.classList.add(c));
            inactiveClass.forEach(c => sourceBtn.classList.remove(c));

            activeClass.forEach(c => previewBtn.classList.remove(c));
            inactiveClass.forEach(c => previewBtn.classList.add(c));
        }
    }

    function loadPreview() {
        const iframe = document.getElementById('email-preview-frame');
        if (iframe.dataset.loaded) return;

        const content = document.getElementById('raw-email-content').value;
        const doc = iframe.contentWindow.document;
        doc.open();
        doc.write(content);
        doc.close();
        iframe.dataset.loaded = "true";
    }

    // Default to HTML Preview
    toggleView('preview');
</script>

<?php require_once 'admin_footer.php'; ?>