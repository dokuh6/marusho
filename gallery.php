<?php
/**
 * フォトギャラリー / 施設案内ページ
 * Lightbox形式の写真ギャラリー、カテゴリフィルター付き
 */
require_once 'includes/init.php';

// ページタイトル設定
$page_title = t('gallery_title') ?? 'フォトギャラリー';

require_once 'includes/header.php';

// ギャラリー画像を取得
try {
    $stmt = $dbh->query("SELECT * FROM gallery_images WHERE is_visible = 1 ORDER BY sort_order ASC, id DESC");
    $images = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $images = [];
}

// カテゴリごとにグループ化
$categories = [
    'common' => t('gallery_category_common') ?? '共用スペース',
    'room' => t('gallery_category_room') ?? '客室',
    'exterior' => t('gallery_category_exterior') ?? '外観',
    'surroundings' => t('gallery_category_surroundings') ?? '周辺環境'
];
$current_lang = $_SESSION['lang'] ?? 'ja';
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <!-- Hero Header -->
    <div class="pt-20 pb-12 bg-brand-dark/5 relative z-10">
        <div class="max-w-6xl mx-auto px-4 text-center">
            <span class="text-brand-gold font-serif tracking-widest text-sm uppercase mb-2 block animate-fade-in-up">
                <?php echo h(t('gallery_subtitle') ?? '施設のご案内'); ?>
            </span>
            <h1 class="text-4xl md:text-5xl font-display font-bold text-brand-dark mb-4 animate-fade-in-up">
                <?php echo h(t('gallery_title') ?? 'フォトギャラリー'); ?>
            </h1>
            <div class="w-16 h-1 bg-brand-gold mx-auto mt-4"></div>
        </div>
    </div>

    <div class="max-w-6xl mx-auto px-4 relative z-10 mt-12">
        <?php if (empty($images)): ?>
            <div class="text-center py-24">
                <span class="material-icons text-6xl text-gray-300 mb-4">photo_library</span>
                <p class="text-lg text-gray-400">
                    <?php echo h(t('gallery_no_images') ?? '画像がまだ登録されていません'); ?>
                </p>
            </div>
        <?php else: ?>
            <!-- カテゴリフィルター -->
            <div class="flex items-center justify-center gap-3 mb-12 flex-wrap" id="gallery-filter">
                <button class="gallery-filter-btn active px-5 py-2 text-sm font-bold rounded-full transition-all"
                    data-category="all">
                    <?php echo h(t('gallery_category_all') ?? 'すべて'); ?>
                </button>
                <?php foreach ($categories as $key => $label): ?>
                    <?php
                    // このカテゴリに画像があるかチェック
                    $has_images = false;
                    foreach ($images as $img) {
                        if ($img['category'] === $key) {
                            $has_images = true;
                            break;
                        }
                    }
                    if (!$has_images)
                        continue;
                    ?>
                    <button class="gallery-filter-btn px-5 py-2 text-sm font-bold rounded-full transition-all"
                        data-category="<?php echo h($key); ?>">
                        <?php echo h($label); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <!-- ギャラリーグリッド -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6" id="gallery-grid">
                <?php foreach ($images as $index => $img):
                    $caption = ($current_lang === 'en' && !empty($img['caption_en'])) ? $img['caption_en'] : $img['caption'];
                    ?>
                    <div class="gallery-item group cursor-pointer" data-category="<?php echo h($img['category']); ?>"
                        onclick="openLightbox(<?php echo $index; ?>)">
                        <div class="relative overflow-hidden rounded-xl shadow-lg aspect-[4/3] bg-gray-100">
                            <img src="assets/<?php echo h($img['image_path']); ?>" alt="<?php echo h($caption); ?>"
                                class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110"
                                loading="lazy">
                            <!-- オーバーレイ -->
                            <div
                                class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                                <div class="absolute bottom-0 left-0 right-0 p-4">
                                    <p class="text-white font-bold text-sm">
                                        <?php echo h($caption); ?>
                                    </p>
                                    <p class="text-white/70 text-xs mt-1">
                                        <?php echo h($categories[$img['category']] ?? ''); ?>
                                    </p>
                                </div>
                            </div>
                            <!-- 拡大アイコン -->
                            <div
                                class="absolute top-3 right-3 opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                                <span
                                    class="material-icons text-white bg-black/40 rounded-full p-1.5 text-sm backdrop-blur-sm">zoom_in</span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($images)): ?>
    <!-- Lightbox -->
    <div id="lightbox" class="fixed inset-0 z-[9999] bg-black/95 hidden items-center justify-center"
        onclick="closeLightbox(event)">
        <!-- 閉じるボタン -->
        <button onclick="closeLightbox(event)"
            class="absolute top-4 right-4 z-50 text-white/80 hover:text-white transition-colors">
            <span class="material-icons text-4xl">close</span>
        </button>

        <!-- 前へ -->
        <button id="lb-prev" onclick="event.stopPropagation(); navigateLightbox(-1)"
            class="absolute left-4 top-1/2 -translate-y-1/2 z-50 text-white/60 hover:text-white transition-colors p-2 rounded-full bg-white/10 backdrop-blur-sm hover:bg-white/20">
            <span class="material-icons text-3xl">chevron_left</span>
        </button>

        <!-- 画像 -->
        <div class="max-w-5xl max-h-[85vh] p-4" onclick="event.stopPropagation()">
            <img id="lb-image" src="" alt="" class="max-w-full max-h-[75vh] object-contain rounded-lg shadow-2xl mx-auto">
            <p id="lb-caption" class="text-center text-white mt-4 font-serif text-lg"></p>
            <p id="lb-counter" class="text-center text-white/50 text-sm mt-1"></p>
        </div>

        <!-- 次へ -->
        <button id="lb-next" onclick="event.stopPropagation(); navigateLightbox(1)"
            class="absolute right-4 top-1/2 -translate-y-1/2 z-50 text-white/60 hover:text-white transition-colors p-2 rounded-full bg-white/10 backdrop-blur-sm hover:bg-white/20">
            <span class="material-icons text-3xl">chevron_right</span>
        </button>
    </div>

    <style>
        .gallery-filter-btn {
            background: white;
            color: #374151;
            border: 1px solid #e5e7eb;
        }

        .gallery-filter-btn:hover,
        .gallery-filter-btn.active {
            background: var(--color-brand-gold, #c4a265);
            color: white;
            border-color: var(--color-brand-gold, #c4a265);
        }

        .gallery-item {
            transition: opacity 0.4s ease, transform 0.4s ease;
        }

        .gallery-item.hidden-item {
            display: none;
        }
    </style>

    <script>
        // ギャラリーデータ
        var galleryImages = <?php echo json_encode(array_values(array_map(function ($img) use ($current_lang, $categories) {
            return [
                'src' => 'assets/' . $img['image_path'],
                'caption' => ($current_lang === 'en' && !empty($img['caption_en'])) ? $img['caption_en'] : $img['caption'],
                'category' => $img['category'],
                'categoryLabel' => $categories[$img['category']] ?? ''
            ];
        }, $images))); ?>;

        var currentIndex = 0;
        var filteredIndices = galleryImages.map(function (_, i) { return i; });

        // カテゴリフィルター
        document.querySelectorAll('.gallery-filter-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                document.querySelectorAll('.gallery-filter-btn').forEach(function (b) { b.classList.remove('active'); });
                this.classList.add('active');

                var cat = this.dataset.category;
                filteredIndices = [];

                document.querySelectorAll('.gallery-item').forEach(function (item, i) {
                    if (cat === 'all' || item.dataset.category === cat) {
                        item.classList.remove('hidden-item');
                        filteredIndices.push(i);
                    } else {
                        item.classList.add('hidden-item');
                    }
                });
            });
        });

        // Lightbox
        function openLightbox(index) {
            currentIndex = filteredIndices.indexOf(index);
            if (currentIndex === -1) currentIndex = 0;
            showLightboxImage();
            document.getElementById('lightbox').classList.remove('hidden');
            document.getElementById('lightbox').classList.add('flex');
            document.body.style.overflow = 'hidden';
        }

        function closeLightbox(e) {
            if (e && e.target !== e.currentTarget && !e.target.closest('[onclick*="closeLightbox"]')) return;
            document.getElementById('lightbox').classList.add('hidden');
            document.getElementById('lightbox').classList.remove('flex');
            document.body.style.overflow = '';
        }

        function navigateLightbox(dir) {
            currentIndex = (currentIndex + dir + filteredIndices.length) % filteredIndices.length;
            showLightboxImage();
        }

        function showLightboxImage() {
            var realIndex = filteredIndices[currentIndex];
            var img = galleryImages[realIndex];
            document.getElementById('lb-image').src = img.src;
            document.getElementById('lb-image').alt = img.caption;
            document.getElementById('lb-caption').textContent = img.caption || '';
            document.getElementById('lb-counter').textContent = (currentIndex + 1) + ' / ' + filteredIndices.length;
        }

        // キーボードナビゲーション
        document.addEventListener('keydown', function (e) {
            var lb = document.getElementById('lightbox');
            if (lb.classList.contains('hidden')) return;
            if (e.key === 'Escape') closeLightbox(e);
            if (e.key === 'ArrowLeft') navigateLightbox(-1);
            if (e.key === 'ArrowRight') navigateLightbox(1);
        });
    </script>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>