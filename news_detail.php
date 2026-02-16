<?php
require_once 'includes/init.php';
require_once 'includes/header.php';

// Check if ID is provided
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header("Location: news_list.php");
    exit();
}

// Fetch news item
try {
    $stmt = $dbh->prepare("SELECT * FROM news WHERE id = :id AND is_visible = 1");
    $stmt->execute([':id' => $id]);
    $news = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$news) {
        // Not found or not visible
        header("Location: news_list.php");
        exit();
    }
} catch (PDOException $e) {
    error_log("News detail DB error: " . $e->getMessage());
    $_SESSION['error_message'] = 'データの取得中にエラーが発生しました。';
    header('Location: news_list.php');
    exit();
}

// Locale handling
$title = ($current_lang === 'en' && !empty($news['title_en'])) ? $news['title_en'] : $news['title'];
$content = ($current_lang === 'en' && !empty($news['content_en'])) ? $news['content_en'] : $news['content'];
$main_image = !empty($news['main_image']) ? 'assets/' . h($news['main_image']) : null;
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="max-w-4xl mx-auto px-4 pt-12 relative z-10">
        <!-- Back Link -->
        <a href="news_list.php"
            class="inline-flex items-center gap-2 text-gray-500 hover:text-brand-dark transition-colors mb-8 group">
            <span
                class="w-8 h-8 rounded-full bg-white flex items-center justify-center shadow-sm group-hover:scale-110 transition-transform">
                <span class="material-icons text-sm">arrow_back</span>
            </span>
            <span class="text-sm font-bold"><?php echo h(t('btn_back_to_list')); ?></span>
        </a>

        <article class="bg-white rounded-2xl shadow-xl overflow-hidden animate-fade-in-up">
            <!-- Hero Image -->
            <?php if ($main_image): ?>
                <div class="w-full h-64 md:h-96 relative">
                    <img src="<?php echo $main_image; ?>" alt="<?php echo h($title); ?>"
                        class="absolute inset-0 w-full h-full object-cover">
                    <div class="absolute inset-0 bg-gradient-to-t from-black/60 to-transparent"></div>
                    <div class="absolute bottom-0 left-0 w-full p-8 md:p-12 text-white">
                        <time
                            class="block text-brand-gold font-mono mb-2"><?php echo h(date('Y.m.d', strtotime($news['published_at']))); ?></time>
                        <h1 class="text-3xl md:text-4xl font-display font-bold leading-tight shadow-text">
                            <?php echo h($title); ?>
                        </h1>
                    </div>
                </div>
            <?php else: ?>
                <div class="p-8 md:p-12 border-b border-gray-100">
                    <time
                        class="block text-gray-400 font-mono mb-2"><?php echo h(date('Y.m.d', strtotime($news['published_at']))); ?></time>
                    <h1 class="text-3xl md:text-4xl font-display font-bold text-brand-dark leading-tight">
                        <?php echo h($title); ?>
                    </h1>
                </div>
            <?php endif; ?>

            <div class="p-8 md:p-12">
                <div
                    class="prose prose-lg prose-stone max-w-none prose-headings:font-display prose-headings:text-brand-dark prose-a:text-brand-gold hover:prose-a:text-brand-dark prose-img:rounded-xl">
                    <?php echo $content; // Content is HTML from TinyMCE ?>
                </div>

                <!-- Sub Images Gallery -->
                <?php
                try {
                    $stmt = $dbh->prepare("SELECT * FROM news_images WHERE news_id = :id");
                    $stmt->execute([':id' => $id]);
                    $sub_images = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    if ($sub_images):
                        ?>
                        <div class="mt-16 border-t border-gray-100 pt-12">
                            <h3 class="text-xl font-bold text-brand-dark mb-6 flex items-center gap-2">
                                <span class="material-icons text-brand-gold">photo_library</span>
                                <?php echo h(t('news_gallery_title')); ?>
                            </h3>
                            <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                                <?php foreach ($sub_images as $img): ?>
                                    <div class="rounded-xl overflow-hidden shadow-md aspect-[4/3] group cursor-pointer relative">
                                        <img src="assets/<?php echo h($img['image_path']); ?>"
                                            class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                        <div class="absolute inset-0 bg-black/0 group-hover:bg-black/10 transition-colors"></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif;
                } catch (PDOException $e) {
                } ?>

            </div>
        </article>

        <!-- Navigation (?) Could add Next/Prev article links here -->
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>