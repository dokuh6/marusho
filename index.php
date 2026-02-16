<?php
require_once 'includes/init.php';
require_once 'includes/header.php';

// --- Fetch CMS Data ---
$settings = [];
try {
    $stmt = $dbh->query("SELECT * FROM site_settings");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    // Fail silently
}

$hero_image = !empty($settings['top_hero_image']) ? 'assets/' . h($settings['top_hero_image']) : 'assets/images/hero_default.jpg';
if (empty($settings['top_hero_image'])) {
    $hero_image = 'https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&q=80&w=1920';
}

// Fetch News (Latest 3)
try {
    $stmt = $dbh->query("SELECT * FROM news WHERE is_visible = 1 AND published_at <= CURDATE() ORDER BY published_at DESC LIMIT 3");
    $latest_news = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $latest_news = [];
}
?>

<!-- JSON-LD 構造化データ（LodgingBusiness） -->
<script type="application/ld+json">
{
    "@context": "https://schema.org",
    "@type": "LodgingBusiness",
    "name": "ゲストハウスマル正",
    "alternateName": "Guesthouse Marusho",
    "description": "<?php echo h(t('seo_description') ?? '岐阜県美濃市のゲストハウス'); ?>",
    "url": "<?php echo h($base_url ?? ''); ?>/",
    "telephone": "090-8860-9417",
    "email": "horime.com@gmail.com",
    "address": {
        "@type": "PostalAddress",
        "streetAddress": "曽代350-1",
        "addressLocality": "美濃市",
        "addressRegion": "岐阜県",
        "postalCode": "501-3714",
        "addressCountry": "JP"
    },
    "geo": {
        "@type": "GeoCoordinates",
        "latitude": 35.5426,
        "longitude": 136.9048
    },
    "checkinTime": "15:00",
    "checkoutTime": "10:00",
    "priceRange": "¥2,500 - ¥4,500",
    "currenciesAccepted": "JPY",
    "paymentAccepted": "Cash",
    "starRating": {
        "@type": "Rating",
        "ratingValue": "3"
    },
    "numberOfRooms": 6,
    "petsAllowed": true,
    "amenityFeature": [
        {"@type": "LocationFeatureSpecification", "name": "無料Wi-Fi", "value": true},
        {"@type": "LocationFeatureSpecification", "name": "無料駐車場", "value": true},
        {"@type": "LocationFeatureSpecification", "name": "共用キッチン", "value": true},
        {"@type": "LocationFeatureSpecification", "name": "ペット可", "value": true}
    ]
}
</script>


<!-- Hero Section -->
<div class="relative w-full min-h-screen overflow-hidden flex items-center justify-center bg-brand-dark">
    <!-- Image with Ken Burns Effect -->
    <div class="absolute inset-0 z-0">
        <img src="<?php echo $hero_image; ?>" alt="Hero Image"
            class="w-full h-full object-cover animate-kenburns opacity-70">
        <div class="absolute inset-0 bg-black/40"></div> <!-- Dark overlay -->
        <div class="texture-overlay"></div> <!-- Washi texture -->
    </div>

    <!-- Hero Content (Vertical Writing) -->
    <div class="relative z-10 text-white flex flex-col items-center p-8 select-none">
        <div
            class="writing-vertical text-5xl md:text-7xl font-display font-bold tracking-widest leading-loose drop-shadow-lg mb-8 animate-fade-in-up border-r border-white/30 pr-8 mr-8 h-[60vh]">
            <?php echo t('hero_title_vertical'); ?>
        </div>
        <div
            class="absolute bottom-8 right-8 writing-vertical text-sm font-serif tracking-widest opacity-80 animate-pulse-slow">
            <?php echo h(t('hero_subtitle')); ?>
        </div>
    </div>

    <!-- Scroll Down Indicator -->
    <div class="absolute bottom-10 left-1/2 transform -translate-x-1/2 text-white animate-bounce">
        <span class="material-icons text-4xl">keyboard_arrow_down</span>
    </div>
</div>

<!-- Main Content Container with negative margin overlap -->
<div class="relative z-20 -mt-24 pb-24 px-4">
    <div class="max-w-7xl mx-auto">

        <!-- Search Widget -->
        <div id="search-section"
            class="card-glass p-8 mb-24 transform transition-transform hover:-translate-y-1 duration-500">
            <div class="flex items-center justify-between mb-8 pb-4 border-b border-gray-200/50">
                <h3 class="text-2xl font-bold text-brand-dark flex items-center gap-3 font-display">
                    <span
                        class="bg-brand-gold text-white rounded-full w-8 h-8 flex items-center justify-center text-sm">1</span>
                    <?php echo h(t('index_search_title')); ?>
                </h3>
                <span class="text-xs bg-brand-red text-white py-1 px-3 rounded-full font-bold shadow-md animate-pulse">
                    <?php echo h(t('best_rate_guarantee')); ?>
                </span>
            </div>

            <form class="grid grid-cols-1 md:grid-cols-4 lg:grid-cols-5 gap-6 items-end" action="search_results.php"
                method="GET">
                <div class="md:col-span-1">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-2 uppercase tracking-wider"><?php echo h(t('form_check_in')); ?></label>
                    <input type="date" name="check_in_date" class="input-field font-serif" required>
                </div>
                <div class="md:col-span-1">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-2 uppercase tracking-wider"><?php echo h(t('form_check_out')); ?></label>
                    <input type="date" name="check_out_date" class="input-field font-serif" required>
                </div>
                <div class="grid grid-cols-2 gap-4 md:col-span-1">
                    <div>
                        <label
                            class="block text-xs font-bold text-gray-500 mb-2 uppercase tracking-wider"><?php echo h(t('unit_adults')); ?></label>
                        <select name="num_guests" class="input-field font-serif">
                            <?php for ($i = 1; $i <= 10; $i++): ?>
                                <option value="<?php echo $i; ?>"><?php echo $i; ?><?php echo h(t('search_guests_unit')); ?>
                                </option><?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label
                            class="block text-xs font-bold text-gray-500 mb-2 uppercase tracking-wider"><?php echo h(t('unit_children')); ?></label>
                        <select name="num_children" class="input-field font-serif">
                            <?php for ($i = 0; $i <= 5; $i++): ?>
                                <option value="<?php echo $i; ?>">
                                    <?php echo $i; ?>     <?php echo h(t('search_children_unit')); ?>
                                </option><?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="md:col-span-1 flex items-end pb-3">
                    <label class="flex items-center space-x-3 cursor-pointer group">
                        <input type="checkbox" name="has_pet" value="1"
                            class="form-checkbox h-5 w-5 text-brand-gold border-gray-300 rounded focus:ring-brand-gold">
                        <span
                            class="text-sm font-bold text-gray-700 group-hover:text-brand-gold transition-colors"><?php echo h(t('has_pet')); ?></span>
                    </label>
                </div>
                <div class="md:col-span-1 lg:col-span-1">
                    <button type="submit" class="w-full btn-primary justify-center shadow-lg">
                        <span class="material-icons">search</span>
                        <?php echo h(t('btn_search')); ?>
                    </button>
                </div>
            </form>
        </div>


        <!-- Story / About Section -->
        <section class="mb-32">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-16 items-center">
                <div class="relative">
                    <div class="absolute -top-4 -left-4 w-24 h-24 border-t-2 border-l-2 border-brand-gold opacity-50">
                    </div>
                    <img src="https://images.unsplash.com/photo-1493976040374-85c8e12f0c0e?auto=format&fit=crop&q=80&w=800"
                        alt="About Image"
                        class="w-full rounded-lg shadow-2xl grayscale hover:grayscale-0 transition-all duration-700">
                    <div
                        class="absolute -bottom-4 -right-4 w-24 h-24 border-b-2 border-r-2 border-brand-gold opacity-50">
                    </div>
                </div>
                <div>
                    <span
                        class="text-brand-gold font-serif tracking-widest text-sm uppercase mb-2 block"><?php echo h(t('index_story_subtitle')); ?></span>
                    <h2 class="text-3xl md:text-4xl font-display font-bold text-brand-dark mb-8 leading-snug">
                        <?php echo t('index_story_title'); // Allow HTML for <br> ?>
                    </h2>
                    <p class="text-gray-600 leading-loose mb-6 font-serif">
                        <?php echo h(t('index_description')); ?>
                    </p>
                    <p class="text-gray-600 leading-loose mb-8 font-serif">
                        <?php echo h(t('index_story_text')); ?>
                    </p>
                    <a href="rooms.php" class="btn-outline">
                        <?php echo h(t('btn_view_rooms')); ?>
                        <span class="material-icons text-sm">arrow_forward</span>
                    </a>
                </div>
            </div>
        </section>

        <!-- Rooms (Z-Layout) -->
        <section class="mb-32">
            <div class="text-center mb-16">
                <span
                    class="text-brand-gold font-serif tracking-widest text-sm uppercase mb-2 block"><?php echo h(t('index_rooms_subtitle')); ?></span>
                <h2 class="text-3xl md:text-4xl font-display font-bold text-brand-dark"><?php echo h(t('nav_rooms')); ?>
                </h2>
                <div class="w-16 h-1 bg-brand-gold mx-auto mt-6"></div>
            </div>

            <div class="space-y-24">
                <?php
                // Re-fetch rooms logic
                try {
                    $stmt = $dbh->query("SELECT * FROM room_types WHERE is_visible = 1 LIMIT 3");
                    $room_types = $stmt->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $e) {
                    $room_types = [];
                }

                foreach ($room_types as $index => $type):
                    $type_name = ($current_lang === 'en' && !empty($type['name_en'])) ? $type['name_en'] : $type['name'];
                    $type_desc = ($current_lang === 'en' && !empty($type['description_en'])) ? $type['description_en'] : $type['description'];
                    $img_src = !empty($type['main_image']) ? 'assets/' . h($type['main_image']) : 'https://via.placeholder.com/800x600?text=No+Image';
                    $is_reverse = ($index % 2 !== 0);
                    ?>
                    <div class="flex flex-col md:flex-row gap-12 items-center group">
                        <div
                            class="w-full md:w-1/2 <?php echo $is_reverse ? 'md:order-2' : ''; ?> overflow-hidden rounded-lg shadow-xl">
                            <img src="<?php echo $img_src; ?>" alt="<?php echo h($type_name); ?>"
                                class="w-full h-80 md:h-96 object-cover transform group-hover:scale-105 transition-transform duration-700">
                        </div>
                        <div class="w-full md:w-1/2 <?php echo $is_reverse ? 'md:order-1 md:text-right' : ''; ?>">
                            <h3 class="text-2xl font-bold font-display text-brand-dark mb-4"><?php echo h($type_name); ?>
                            </h3>
                            <div
                                class="text-brand-gold mb-4 flex items-center gap-2 <?php echo $is_reverse ? 'md:justify-end' : ''; ?>">
                                <span class="material-icons">person</span>
                                <?php echo sprintf(t('room_max_capacity'), h($type['capacity'])); ?>
                            </div>
                            <p class="text-gray-600 leading-relaxed mb-6 line-clamp-3">
                                <?php echo h(strip_tags($type_desc)); ?>
                            </p>
                            <a href="rooms.php?room_type_id=<?php echo $type['id']; ?>" class="btn-primary">
                                <?php echo h(t('btn_view_details')); ?>
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="text-center mt-16">
                <a href="rooms.php" class="btn-outline px-8 py-3"><?php echo h(t('btn_show_all_rooms')); ?></a>
            </div>
        </section>

        <!-- News Section -->
        <?php if (!empty($latest_news)): ?>
            <section class="mb-32 pt-24 border-t border-gray-200">
                <div class="flex justify-between items-end mb-12">
                    <div>
                        <span
                            class="text-brand-gold font-serif tracking-widest text-sm uppercase mb-2 block"><?php echo h(t('index_news_subtitle')); ?></span>
                        <h2 class="text-3xl font-display font-bold text-brand-dark"><?php echo h(t('news_title')); ?></h2>
                    </div>
                    <a href="news_list.php"
                        class="text-brand-dark hover:text-brand-gold transition-colors flex items-center gap-1">
                        <?php echo h(t('btn_view_all')); ?> <span class="material-icons">arrow_forward</span>
                    </a>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                    <?php foreach ($latest_news as $news):
                        $news_title = ($current_lang === 'en' && !empty($news['title_en'])) ? $news['title_en'] : $news['title'];
                        $news_content = ($current_lang === 'en' && !empty($news['content_en'])) ? $news['content_en'] : $news['content'];
                        $news_excerpt = mb_strimwidth(strip_tags($news_content), 0, 100, '...');
                        $news_img = !empty($news['main_image']) ? 'assets/' . h($news['main_image']) : 'https://placehold.co/600x400/eee/999?text=News';
                        ?>
                        <article
                            class="bg-white rounded-xl overflow-hidden shadow-lg hover:shadow-2xl transition-all duration-300 group flex flex-col h-full">
                            <div class="relative h-48 overflow-hidden">
                                <img src="<?php echo $news_img; ?>" alt="<?php echo h($news_title); ?>"
                                    class="w-full h-full object-cover transform group-hover:scale-110 transition-transform duration-700">
                                <div
                                    class="absolute top-4 left-4 bg-white/90 backdrop-blur text-brand-dark text-xs font-bold px-3 py-1 rounded shadow">
                                    <?php echo date('Y.m.d', strtotime($news['published_at'])); ?>
                                </div>
                            </div>
                            <div class="p-6 flex flex-col flex-grow">
                                <h4
                                    class="font-bold text-lg mb-3 text-brand-dark line-clamp-2 group-hover:text-brand-gold transition-colors">
                                    <?php echo h($news_title); ?>
                                </h4>
                                <p class="text-sm text-gray-500 line-clamp-3 mb-4 flex-grow">
                                    <?php echo h($news_excerpt); ?>
                                </p>
                                <a href="news_detail.php?id=<?php echo h($news['id']); ?>"
                                    class="text-brand-gold font-bold text-sm hover:underline self-end">
                                    <?php echo h(t('btn_read_article')); ?>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Information / Guide -->
        <section class="bg-white rounded-2xl shadow-xl p-8 md:p-16 relative overflow-hidden">
            <div class="absolute top-0 right-0 w-64 h-64 bg-brand-gold/10 rounded-full blur-3xl -mr-32 -mt-32"></div>
            <div class="absolute bottom-0 left-0 w-64 h-64 bg-brand-dark/5 rounded-full blur-3xl -ml-32 -mb-32"></div>

            <h3 class="text-3xl font-display font-bold text-center text-brand-dark mb-4 relative z-10">
                <?php echo h(t('info_guide_title')); ?>
            </h3>
            <div class="w-16 h-1 bg-brand-gold mx-auto mb-16"></div>

            <!-- マル正について（施設案内） -->
            <div class="relative z-10 mb-16">
                <h4
                    class="text-xl font-bold border-b-2 border-brand-gold pb-3 mb-8 text-brand-dark flex items-center gap-3">
                    <span class="bg-brand-gold text-white rounded-full w-10 h-10 flex items-center justify-center">
                        <span class="material-icons text-lg">apartment</span>
                    </span>
                    <?php echo h(t('index_about_title')); ?>
                </h4>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- 1階 -->
                    <div
                        class="bg-gradient-to-br from-brand-gold/5 to-brand-gold/10 rounded-xl p-6 border border-brand-gold/20 hover:shadow-lg transition-all duration-300">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-icons text-brand-gold text-2xl">kitchen</span>
                            <div>
                                <span
                                    class="font-bold text-brand-dark text-lg"><?php echo h(t('facility_1f')); ?></span>
                                <span class="text-sm text-gray-500"><?php echo h(t('facility_1f_sub')); ?></span>
                            </div>
                        </div>
                        <p class="text-sm text-gray-600 leading-relaxed"><?php echo h(t('facility_1f_desc')); ?></p>
                    </div>
                    <!-- 2階 -->
                    <div
                        class="bg-gradient-to-br from-brand-gold/5 to-brand-gold/10 rounded-xl p-6 border border-brand-gold/20 hover:shadow-lg transition-all duration-300">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-icons text-brand-gold text-2xl">bed</span>
                            <div>
                                <span
                                    class="font-bold text-brand-dark text-lg"><?php echo h(t('facility_2f')); ?></span>
                                <span class="text-sm text-gray-500"><?php echo h(t('facility_2f_sub')); ?></span>
                            </div>
                        </div>
                        <p class="text-sm text-gray-600 leading-relaxed"><?php echo h(t('facility_2f_desc')); ?></p>
                    </div>
                    <!-- 駐車場 -->
                    <div
                        class="bg-gradient-to-br from-brand-gold/5 to-brand-gold/10 rounded-xl p-6 border border-brand-gold/20 hover:shadow-lg transition-all duration-300">
                        <div class="flex items-center gap-2 mb-3">
                            <span class="material-icons text-brand-gold text-2xl">local_parking</span>
                            <span
                                class="font-bold text-brand-dark text-lg"><?php echo h(t('facility_parking')); ?></span>
                        </div>
                        <p class="text-sm text-gray-600 leading-relaxed"><?php echo h(t('facility_parking_desc')); ?>
                        </p>
                    </div>
                </div>
            </div>

            <!-- 料金・チェックイン/アウト -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 relative z-10 mb-16">
                <!-- 宿泊料金 -->
                <div
                    class="bg-white border border-gray-200 rounded-xl p-8 shadow-sm hover:shadow-md transition-all duration-300">
                    <h4
                        class="text-lg font-bold border-b border-brand-gold/30 pb-3 mb-6 text-brand-dark flex items-center gap-3">
                        <span class="bg-brand-gold/10 rounded-lg p-2">
                            <span class="material-icons text-brand-gold">payments</span>
                        </span>
                        <?php echo h(t('info_pricing_title')); ?>
                    </h4>
                    <div class="space-y-4">
                        <div class="flex justify-between items-center py-3 border-b border-gray-100">
                            <div>
                                <span class="font-bold text-brand-dark"><?php echo h(t('pricing_adult')); ?></span>
                                <span class="text-sm text-gray-500 ml-1"><?php echo h(t('pricing_adult_sub')); ?></span>
                            </div>
                            <span
                                class="text-xl font-bold text-brand-gold">¥<?php echo number_format(PRICE_PER_ADULT); ?></span>
                        </div>
                        <div class="flex justify-between items-center py-3 border-b border-gray-100">
                            <div>
                                <span class="font-bold text-brand-dark"><?php echo h(t('pricing_child')); ?></span>
                                <span class="text-sm text-gray-500 ml-1"><?php echo h(t('pricing_child_sub')); ?></span>
                            </div>
                            <span
                                class="text-xl font-bold text-brand-gold">¥<?php echo number_format(PRICE_PER_CHILD); ?></span>
                        </div>
                        <div class="bg-gray-50 rounded-lg p-4 mt-4">
                            <p class="text-sm text-gray-600 flex items-start gap-2">
                                <span class="material-icons text-brand-gold text-lg mt-0.5">info</span>
                                <span><?php echo h(t('pricing_infant_note')); ?> <strong
                                        class="text-brand-gold"><?php echo h(t('pricing_infant_free')); ?></strong><?php echo h(t('pricing_bedding_note')); ?></span>
                            </p>
                        </div>
                        <div class="flex justify-between items-center py-3 border-b border-gray-100">
                            <div class="flex items-center gap-2">
                                <span class="material-icons text-brand-dark text-lg">pets</span>
                                <span class="font-bold text-brand-dark"><?php echo h(t('info_pricing_pet')); ?></span>
                            </div>
                            <span
                                class="text-xl font-bold text-brand-gold">¥<?php echo number_format(defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000); ?></span>
                        </div>
                        <p class="text-xs text-gray-500 mt-2"><?php echo h(t('info_payment_note')); ?></p>
                        <div class="bg-brand-red/5 border border-brand-red/20 rounded-lg p-4 mt-4">
                            <p class="text-sm text-brand-red font-bold flex items-center gap-2">
                                <span class="material-icons text-lg">account_balance_wallet</span>
                                <?php echo h(t('pricing_payment_label')); ?> <?php echo h(t('pricing_payment_text')); ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- チェックイン・チェックアウト -->
                <div
                    class="bg-white border border-gray-200 rounded-xl p-8 shadow-sm hover:shadow-md transition-all duration-300">
                    <h4
                        class="text-lg font-bold border-b border-brand-gold/30 pb-3 mb-6 text-brand-dark flex items-center gap-3">
                        <span class="bg-brand-gold/10 rounded-lg p-2">
                            <span class="material-icons text-brand-gold">schedule</span>
                        </span>
                        <?php echo h(t('info_checkin_title')); ?>
                    </h4>
                    <div class="space-y-6">
                        <div
                            class="flex items-center gap-4 p-4 bg-gradient-to-r from-green-50 to-transparent rounded-lg border-l-4 border-green-500">
                            <div class="bg-green-100 rounded-full p-3">
                                <span class="material-icons text-green-600">login</span>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 mb-1"><?php echo h(t('check_in')); ?></p>
                                <p class="text-lg font-bold text-brand-dark"><?php echo h(t('time_from_15')); ?></p>
                                <p class="text-xs text-gray-500 mt-1"><?php echo h(t('info_late_arrival')); ?></p>
                            </div>
                        </div>
                        <div
                            class="flex items-center gap-4 p-4 bg-gradient-to-r from-blue-50 to-transparent rounded-lg border-l-4 border-blue-500">
                            <div class="bg-blue-100 rounded-full p-3">
                                <span class="material-icons text-blue-600">logout</span>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 mb-1"><?php echo h(t('check_out')); ?></p>
                                <p class="text-lg font-bold text-brand-dark"><?php echo h(t('time_until_10')); ?></p>
                            </div>
                        </div>
                        <div class="bg-amber-50 border border-amber-200 rounded-lg p-4 mt-4">
                            <p class="text-sm text-amber-800 flex items-start gap-2">
                                <span class="material-icons text-lg mt-0.5">warning</span>
                                <span><?php echo h(t('info_checkin_note')); ?></span>
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 予約について・キャンセルポリシー -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 relative z-10">
                <!-- 宿泊予約について -->
                <div
                    class="bg-white border border-gray-200 rounded-xl p-8 shadow-sm hover:shadow-md transition-all duration-300">
                    <h4
                        class="text-lg font-bold border-b border-brand-gold/30 pb-3 mb-6 text-brand-dark flex items-center gap-3">
                        <span class="bg-brand-gold/10 rounded-lg p-2">
                            <span class="material-icons text-brand-gold">book_online</span>
                        </span>
                        <?php echo h(t('info_booking_title')); ?>
                    </h4>
                    <ul class="space-y-4">
                        <li class="flex items-start gap-3">
                            <span
                                class="bg-brand-gold text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-bold flex-shrink-0 mt-0.5">1</span>
                            <span class="text-sm text-gray-600"><?php echo h(t('info_booking_1')); ?></span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span
                                class="bg-brand-gold text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-bold flex-shrink-0 mt-0.5">2</span>
                            <span class="text-sm text-gray-600"><?php echo h(t('info_booking_2')); ?></span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span
                                class="bg-brand-gold text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-bold flex-shrink-0 mt-0.5">3</span>
                            <span class="text-sm text-gray-600"><?php echo h(t('info_booking_3')); ?></span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span
                                class="bg-brand-gold text-white rounded-full w-6 h-6 flex items-center justify-center text-xs font-bold flex-shrink-0 mt-0.5">4</span>
                            <span class="text-sm text-gray-600"><?php echo h(t('info_booking_4')); ?></span>
                        </li>
                    </ul>
                </div>

                <!-- キャンセルについて -->
                <div
                    class="bg-white border border-gray-200 rounded-xl p-8 shadow-sm hover:shadow-md transition-all duration-300">
                    <h4
                        class="text-lg font-bold border-b border-brand-gold/30 pb-3 mb-6 text-brand-dark flex items-center gap-3">
                        <span class="bg-brand-gold/10 rounded-lg p-2">
                            <span class="material-icons text-brand-gold">cancel</span>
                        </span>
                        <?php echo h(t('info_cancel_title')); ?>
                    </h4>
                    <p class="text-sm text-gray-600 mb-6"><?php echo h(t('info_cancel_desc')); ?></p>

                    <!-- 通常期間のキャンセル料 -->
                    <div class="mb-6">
                        <p class="text-xs font-bold text-gray-500 mb-3 uppercase tracking-wide">
                            <?php echo h(t('cancel_policy_normal')); ?>
                        </p>
                        <div class="grid grid-cols-3 gap-2">
                            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-3 text-center">
                                <p class="text-xs text-gray-500 mb-1"><?php echo h(t('cancel_policy_5days')); ?></p>
                                <p class="text-lg font-bold text-yellow-600">30%</p>
                            </div>
                            <div class="bg-orange-50 border border-orange-200 rounded-lg p-3 text-center">
                                <p class="text-xs text-gray-500 mb-1"><?php echo h(t('cancel_policy_2days')); ?></p>
                                <p class="text-lg font-bold text-orange-600">50%</p>
                            </div>
                            <div class="bg-red-50 border border-red-200 rounded-lg p-3 text-center">
                                <p class="text-xs text-gray-500 mb-1"><?php echo h(t('cancel_policy_1day')); ?></p>
                                <p class="text-lg font-bold text-red-600">100%</p>
                            </div>
                        </div>
                    </div>

                    <!-- 繁忙期のキャンセル料 -->
                    <div class="bg-gray-50 rounded-lg p-4">
                        <p class="text-xs font-bold text-gray-500 mb-2 flex items-center gap-1">
                            <span class="material-icons text-sm">event_busy</span>
                            <?php echo h(t('cancel_policy_peak')); ?>
                        </p>
                        <p class="text-xs text-gray-600"><?php echo h(t('info_cancel_policy_note')); ?></p>
                        <p class="text-xs text-gray-500 mt-2"><?php echo h(t('info_cancel_policy_except')); ?></p>
                    </div>
                </div>
            </div>
        </section>

        <!-- アクセスマップ -->
        <section class="mb-32">
            <div class="text-center mb-16">
                <span class="text-brand-gold font-serif tracking-widest text-sm uppercase mb-2 block">
                    <?php echo h(t('access_subtitle') ?? 'ゲストハウスへの行き方'); ?>
                </span>
                <h2 class="text-3xl md:text-4xl font-display font-bold text-brand-dark">
                    <?php echo h(t('access_title') ?? 'アクセス'); ?>
                </h2>
                <div class="w-16 h-1 bg-brand-gold mx-auto mt-6"></div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
                <!-- 地図 -->
                <div
                    class="rounded-xl overflow-hidden shadow-lg border border-gray-200 aspect-[4/3] lg:aspect-auto lg:min-h-[400px] bg-gray-100">
                    <?php
                    $maps_url = '';
                    try {
                        $stmt_maps = $dbh->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'google_maps_embed_url'");
                        $stmt_maps->execute();
                        $maps_url = $stmt_maps->fetchColumn() ?: '';
                    } catch (Exception $e) {
                    }

                    if (!empty($maps_url)):
                        ?>
                        <iframe src="<?php echo h($maps_url); ?>" width="100%" height="100%"
                            style="border:0; min-height:400px;" allowfullscreen="" loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade" class="w-full h-full"></iframe>
                    <?php else: ?>
                        <!-- Google Maps Embed URLが設定されていない場合のフォールバック -->
                        <iframe
                            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3242.8!2d136.9048!3d35.5426!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2z44Ky44K544OI44OP44Km44K544Oe44Or5q2j!5e0!3m2!1sja!2sjp!4v1700000000000"
                            width="100%" height="100%" style="border:0; min-height:400px;" allowfullscreen="" loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade" class="w-full h-full"></iframe>
                    <?php endif; ?>
                </div>

                <!-- 交通案内 -->
                <div class="space-y-6">
                    <!-- 住所 -->
                    <div
                        class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-all">
                        <div class="flex items-start gap-4">
                            <div class="bg-brand-gold/10 rounded-lg p-3 flex-shrink-0">
                                <span class="material-icons text-brand-gold text-2xl">location_on</span>
                            </div>
                            <div>
                                <h4 class="font-bold text-brand-dark mb-2">
                                    <?php echo h(t('access_address_label') ?? '住所'); ?>
                                </h4>
                                <p class="text-gray-600 text-sm leading-relaxed">
                                    〒501-3714<br>
                                    <?php echo h(t('contact_location_text') ?? '岐阜県美濃市曽代350-1'); ?>
                                </p>
                                <a href="https://maps.google.com/?q=岐阜県美濃市曽代350-1" target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 text-brand-gold text-sm font-bold mt-3 hover:underline">
                                    <span class="material-icons text-sm">open_in_new</span>
                                    Google Mapsで開く
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- お車 -->
                    <div
                        class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-all">
                        <div class="flex items-start gap-4">
                            <div class="bg-blue-50 rounded-lg p-3 flex-shrink-0">
                                <span class="material-icons text-blue-600 text-2xl">directions_car</span>
                            </div>
                            <div>
                                <h4 class="font-bold text-brand-dark mb-2">
                                    <?php echo h(t('access_by_car') ?? 'お車でお越しの場合'); ?>
                                </h4>
                                <p class="text-gray-600 text-sm leading-relaxed">
                                    <?php echo h(t('access_by_car_desc') ?? '東海北陸自動車道「美並IC」より約15分。無料駐車場完備。'); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- 電車 -->
                    <div
                        class="bg-white border border-gray-200 rounded-xl p-6 shadow-sm hover:shadow-md transition-all">
                        <div class="flex items-start gap-4">
                            <div class="bg-green-50 rounded-lg p-3 flex-shrink-0">
                                <span class="material-icons text-green-600 text-2xl">train</span>
                            </div>
                            <div>
                                <h4 class="font-bold text-brand-dark mb-2">
                                    <?php echo h(t('access_by_train') ?? '電車でお越しの場合'); ?>
                                </h4>
                                <p class="text-gray-600 text-sm leading-relaxed">
                                    <?php echo h(t('access_by_train_desc') ?? '長良川鉄道「梅山駅」より徒歩約15分。'); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- 電話 -->
                    <div
                        class="bg-gradient-to-r from-brand-gold/5 to-brand-gold/10 border border-brand-gold/20 rounded-xl p-6">
                        <div class="flex items-center gap-4">
                            <div class="bg-brand-gold/10 rounded-lg p-3 flex-shrink-0">
                                <span class="material-icons text-brand-gold text-2xl">phone</span>
                            </div>
                            <div>
                                <p class="text-sm text-gray-500 mb-1">
                                    <?php echo h(t('contact_label_phone') ?? 'お電話'); ?>
                                </p>
                                <a href="tel:090-8860-9417"
                                    class="text-xl font-bold text-brand-dark hover:text-brand-gold transition-colors">090-8860-9417</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </div>
</div>

<!-- 空室カレンダー FAB + オーバーレイ -->
<div id="calendar-fab" onclick="toggleCalendarPanel()"
    class="fixed bottom-20 md:bottom-8 right-4 md:right-8 z-40 cursor-pointer group"
    title="<?php echo h(t('calendar_availability_title') ?? '空室カレンダー'); ?>">
    <div class="relative">
        <div
            class="w-14 h-14 rounded-full bg-brand-gold text-white shadow-xl hover:shadow-2xl flex items-center justify-center transition-all duration-300 group-hover:scale-110 group-hover:bg-brand-dark">
            <span class="material-icons text-2xl" id="fab-icon">event_available</span>
        </div>
        <!-- パルスアニメーション -->
        <span class="absolute inset-0 rounded-full bg-brand-gold/30 animate-ping pointer-events-none"
            id="fab-ping"></span>
    </div>
    <span
        class="hidden md:block absolute -top-10 right-0 bg-brand-dark text-white text-xs font-bold px-3 py-1.5 rounded-lg whitespace-nowrap opacity-0 group-hover:opacity-100 transition-opacity shadow-lg pointer-events-none">
        <?php echo h(t('calendar_availability_title') ?? '空室カレンダー'); ?>
    </span>
</div>

<!-- カレンダーパネル -->
<div id="calendar-panel" class="fixed inset-0 z-50 hidden">
    <!-- 背景オーバーレイ -->
    <div class="absolute inset-0 bg-black/40 backdrop-blur-sm" onclick="toggleCalendarPanel()"></div>
    <!-- パネル本体 -->
    <div id="calendar-panel-inner"
        class="absolute bottom-0 right-0 md:bottom-24 md:right-8 w-full md:w-[420px] md:max-h-[75vh] bg-white md:rounded-2xl shadow-2xl transform translate-y-full md:translate-y-8 opacity-0 transition-all duration-300 ease-out overflow-hidden">
        <!-- ヘッダー -->
        <div class="flex items-center justify-between px-5 py-4 bg-brand-dark text-white md:rounded-t-2xl">
            <div class="flex items-center gap-3">
                <span class="material-icons text-brand-gold">event</span>
                <h3 class="font-bold text-sm tracking-wide">
                    <?php echo h(t('calendar_availability_title') ?? '空室カレンダー'); ?></h3>
            </div>
            <div class="flex items-center gap-4">
                <!-- 凡例 -->
                <div class="hidden sm:flex items-center gap-3 text-[10px] font-bold">
                    <span class="flex items-center gap-1">
                        <span class="w-2 h-2 rounded-full bg-green-400"></span>
                        <?php echo h(t('calendar_status_available') ?? '空室'); ?>
                    </span>
                    <span class="flex items-center gap-1">
                        <span class="w-2 h-2 rounded-full bg-amber-400"></span>
                        <?php echo h(t('calendar_status_few') ?? '残少'); ?>
                    </span>
                    <span class="flex items-center gap-1">
                        <span class="w-2 h-2 rounded-full bg-red-400"></span>
                        <?php echo h(t('calendar_status_full') ?? '満室'); ?>
                    </span>
                </div>
                <button onclick="toggleCalendarPanel()" class="text-white/70 hover:text-white transition-colors">
                    <span class="material-icons text-xl">close</span>
                </button>
            </div>
        </div>
        <!-- モバイル凡例 -->
        <div
            class="flex sm:hidden items-center justify-center gap-3 text-[10px] font-bold py-2 bg-gray-50 border-b border-gray-100">
            <span class="flex items-center gap-1">
                <span class="w-2 h-2 rounded-full bg-green-500"></span>
                <?php echo h(t('calendar_status_available') ?? '空室'); ?>
            </span>
            <span class="flex items-center gap-1">
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <?php echo h(t('calendar_status_few') ?? '残少'); ?>
            </span>
            <span class="flex items-center gap-1">
                <span class="w-2 h-2 rounded-full bg-red-500"></span>
                <?php echo h(t('calendar_status_full') ?? '満室'); ?>
            </span>
        </div>
        <!-- カレンダー -->
        <div class="p-4 overflow-y-auto" style="max-height: calc(75vh - 100px);">
            <div id="index-calendar" class="text-sm"></div>
            <p class="text-[11px] text-gray-400 mt-3 flex items-center gap-1 justify-center">
                <span class="material-icons text-xs">touch_app</span>
                <?php echo h(t('calendar_click_to_search') ?? '日付をクリックすると空室検索フォームに反映されます'); ?>
            </p>
        </div>
    </div>
</div>

<style>
    /* FABパルス停止（パネル開いた後） */
    #calendar-fab.visited #fab-ping {
        display: none;
    }

    /* パネルアニメーション */
    #calendar-panel.active #calendar-panel-inner {
        transform: translateY(0);
        opacity: 1;
    }

    /* モバイルでは下からスライドアップ */
    @media (max-width: 767px) {
        #calendar-panel-inner {
            max-height: 85vh;
            border-radius: 1.5rem 1.5rem 0 0;
        }

        #calendar-panel-inner .bg-brand-dark {
            border-radius: 1.5rem 1.5rem 0 0;
        }
    }
</style>

<!-- FullCalendar -->
<script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
<script>
    var calendarInstance = null;
    var calendarPanelOpen = false;

    function toggleCalendarPanel() {
        var panel = document.getElementById('calendar-panel');
        var fab = document.getElementById('calendar-fab');
        var fabIcon = document.getElementById('fab-icon');

        calendarPanelOpen = !calendarPanelOpen;

        if (calendarPanelOpen) {
            panel.classList.remove('hidden');
            // 次フレームでアニメーション開始
            requestAnimationFrame(function () {
                panel.classList.add('active');
            });
            fab.classList.add('visited');
            fabIcon.textContent = 'close';
            document.body.style.overflow = 'hidden';

            // カレンダー初期化（初回のみ）
            if (!calendarInstance) {
                var calendarEl = document.getElementById('index-calendar');
                calendarInstance = new FullCalendar.Calendar(calendarEl, {
                    initialView: 'dayGridMonth',
                    locale: '<?php echo $current_lang ?? "ja"; ?>',
                    headerToolbar: { left: 'prev', center: 'title', right: 'next' },
                    events: 'api/calendar_data.php',
                    height: 'auto',
                    contentHeight: 'auto',
                    validRange: { start: '<?php echo date("Y-m-d"); ?>' },
                    titleFormat: { year: 'numeric', month: 'short' },
                    dayMaxEventRows: 1,
                    dateClick: function (info) {
                        // 検索フォームにチェックイン日を設定
                        var form = document.querySelector('#search-section form');
                        if (!form) return;
                        var checkInInput = form.querySelector('input[name="check_in_date"]');
                        var checkOutInput = form.querySelector('input[name="check_out_date"]');
                        if (checkInInput) {
                            checkInInput.value = info.dateStr;
                            var d = new Date(info.dateStr);
                            d.setDate(d.getDate() + 1);
                            var nextDay = d.toISOString().split('T')[0];
                            if (checkOutInput) checkOutInput.value = nextDay;
                        }
                        // パネルを閉じて検索フォームへ
                        toggleCalendarPanel();
                        setTimeout(function () {
                            document.getElementById('search-section').scrollIntoView({ behavior: 'smooth', block: 'center' });
                            if (checkInInput) {
                                checkInInput.classList.add('ring-2', 'ring-brand-gold');
                                setTimeout(function () {
                                    checkInInput.classList.remove('ring-2', 'ring-brand-gold');
                                }, 2000);
                            }
                        }, 350);
                    }
                });
                calendarInstance.render();
            }
        } else {
            panel.classList.remove('active');
            fabIcon.textContent = 'event_available';
            document.body.style.overflow = '';
            // アニメーション完了後に非表示
            setTimeout(function () {
                panel.classList.add('hidden');
            }, 300);
        }
    }

    // ESCで閉じる
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && calendarPanelOpen) toggleCalendarPanel();
    });
</script>

<script>
    // Check-in/out auto date
    document.addEventListener('DOMContentLoaded', function () {
        const checkInInputs = document.querySelectorAll('input[name="check_in_date"]');
        checkInInputs.forEach(function (checkInInput) {
            checkInInput.addEventListener('change', function () {
                const form = this.closest('form');
                if (!form) return;
                const checkOutInput = form.querySelector('input[name="check_out_date"]');
                if (checkOutInput && this.value) {
                    const checkInDate = new Date(this.value);
                    checkInDate.setDate(checkInDate.getDate() + 1);
                    const year = checkInDate.getFullYear();
                    const month = String(checkInDate.getMonth() + 1).padStart(2, '0');
                    const day = String(checkInDate.getDate()).padStart(2, '0');
                    checkOutInput.value = `${year}-${month}-${day}`;
                }
            });
        });
    });
</script>

<?php require_once 'includes/footer.php'; ?>