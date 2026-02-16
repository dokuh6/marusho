<?php
require_once 'includes/init.php';
require_once 'includes/header.php';

// Pagination setup
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
$limit = 10;
$offset = ($page - 1) * $limit;

try {
    // Count total
    $count_stmt = $dbh->query("SELECT COUNT(*) FROM news WHERE is_visible = 1 AND published_at <= CURDATE()");
    $total_news = $count_stmt->fetchColumn();
    $total_pages = ceil($total_news / $limit);

    // Fetch items
    $stmt = $dbh->prepare("SELECT * FROM news WHERE is_visible = 1 AND published_at <= CURDATE() ORDER BY published_at DESC LIMIT :limit OFFSET :offset");
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    $news_list = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $news_list = [];
}
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <div class="pt-20 pb-12 bg-brand-dark/5 relative z-10">
        <div class="max-w-4xl mx-auto px-4 text-center">
            <h1 class="text-4xl md:text-5xl font-display font-bold text-brand-dark mb-4 animate-fade-in-up">
                <?php echo h(t('news_title')); ?>
            </h1>
            <p class="text-brand-dark/70 font-serif text-lg animate-fade-in-up" style="animation-delay: 0.1s;">
                <?php echo h(t('news_subtitle')); ?>
            </p>
        </div>
    </div>

    <div class="max-w-4xl mx-auto px-4 relative z-10 mt-12">
        <?php if (empty($news_list)): ?>
            <div class="text-center py-20 bg-white/50 backdrop-blur-sm rounded-xl">
                <span class="material-icons text-5xl text-gray-300 mb-4">newspaper</span>
                <p class="text-gray-500 font-serif"><?php echo h(t('news_empty')); ?></p>
            </div>
        <?php else: ?>
            <div class="space-y-8">
                <?php foreach ($news_list as $index => $news):
                    $title = ($current_lang === 'en' && !empty($news['title_en'])) ? $news['title_en'] : $news['title'];
                    $content = ($current_lang === 'en' && !empty($news['content_en'])) ? $news['content_en'] : $news['content'];
                    $excerpt = mb_strimwidth(strip_tags($content), 0, 200, '...');
                    $img = !empty($news['main_image']) ? 'assets/' . h($news['main_image']) : null;
                    $delay = min(($index * 0.1), 0.5); // Stagger animation
                    ?>
                    <article
                        class="bg-white rounded-xl shadow-lg shadow-black/5 overflow-hidden flex flex-col md:flex-row transition-all duration-300 hover:shadow-xl hover:-translate-y-1 animate-fade-in-up group"
                        style="animation-delay: <?php echo $delay; ?>s;">
                        <?php if ($img): ?>
                            <div class="md:w-1/3 h-64 md:h-auto relative overflow-hidden">
                                <img src="<?php echo $img; ?>" alt="<?php echo h($title); ?>"
                                    class="absolute inset-0 w-full h-full object-cover transition-transform duration-700 group-hover:scale-110">
                                <div class="absolute inset-0 bg-black/10 group-hover:bg-transparent transition-colors"></div>
                            </div>
                        <?php endif; ?>

                        <div class="p-8 md:w-2/3 flex flex-col justify-between items-start">
                            <div class="w-full">
                                <div class="flex items-center gap-2 mb-3">
                                    <span
                                        class="bg-brand-gold/10 text-brand-dark text-xs font-bold px-2 py-1 rounded uppercase tracking-wider"><?php echo h(t('label_news')); ?></span>
                                    <time
                                        class="text-sm text-gray-400 font-mono"><?php echo h(date('Y.m.d', strtotime($news['published_at']))); ?></time>
                                </div>

                                <h2
                                    class="text-2xl font-bold text-brand-dark mb-3 leading-tight group-hover:text-brand-gold transition-colors">
                                    <a href="news_detail.php?id=<?php echo h($news['id']); ?>">
                                        <?php echo h($title); ?>
                                    </a>
                                </h2>
                                <p class="text-gray-600 text-sm leading-relaxed mb-6 line-clamp-3">
                                    <?php echo h($excerpt); ?>
                                </p>
                            </div>

                            <a href="news_detail.php?id=<?php echo h($news['id']); ?>"
                                class="text-brand-gold font-bold text-sm tracking-widest uppercase hover:text-brand-dark transition-colors inline-flex items-center gap-2 border-b-2 border-transparent hover:border-brand-dark pb-1">
                                <?php echo h(t('btn_read_more')); ?> <span class="material-icons text-sm">arrow_forward</span>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
                <div class="flex justify-center mt-16 gap-2">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>"
                            class="w-10 h-10 flex items-center justify-center rounded-full transition-all <?php echo $i === $page ? 'bg-brand-dark text-white shadow-lg scale-110' : 'bg-white text-gray-500 hover:bg-gray-100 hover:text-brand-dark'; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>