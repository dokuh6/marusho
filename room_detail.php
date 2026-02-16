<?php
require_once 'includes/header.php';

// 1. URLから部屋IDを取得し、検証する
$room_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$room_id) {
    header('Location: index.php');
    exit();
}

// 2. データベースから特定の部屋情報を取得する
try {
    $sql = "SELECT
                r.id,
                r.name,
                r.name_en,
                r.price,
                r.price_adult,
                r.price_child,
                r.amenities,
                rt.name AS type_name,
                rt.name_en AS type_name_en,
                rt.capacity,
                rt.description,
                rt.description_en
            FROM rooms AS r
            JOIN room_types AS rt ON r.room_type_id = rt.id
            WHERE r.id = :id";

    $stmt = $dbh->prepare($sql);
    $stmt->bindParam(':id', $room_id, PDO::PARAM_INT);
    $stmt->execute();
    $room = $stmt->fetch(PDO::FETCH_ASSOC);

    // 部屋が見つかった場合、関連画像を取得
    if ($room) {
        $stmt_images = $dbh->prepare("SELECT image_path, is_main FROM room_images WHERE room_id = :id ORDER BY is_main DESC, id ASC");
        $stmt_images->bindParam(':id', $room_id, PDO::PARAM_INT);
        $stmt_images->execute();
        $images = $stmt_images->fetchAll(PDO::FETCH_ASSOC);

        // 画像をメインとサブに分類
        $main_image = null;
        $sub_images = [];
        $all_gallery_images = []; // ギャラリー用の全画像
        foreach ($images as $image) {
            if ($image['is_main']) {
                $main_image = $image['image_path'];
                $all_gallery_images[] = $image['image_path']; // メイン画像も含める
            } else {
                $sub_images[] = $image['image_path'];
                $all_gallery_images[] = $image['image_path'];
            }
        }
    }

    // シーズン情報の取得
    $stmt_rates = $dbh->query("SELECT * FROM seasonal_rates");
    $seasonal_rates = $stmt_rates->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Room detail DB error: " . $e->getMessage());
    $_SESSION['error_message'] = 'データの取得中にエラーが発生しました。';
    header('Location: rooms.php');
    exit();
}

// 部屋が見つからない場合
if (!$room) {
    header("HTTP/1.0 404 Not Found");
    // Simple 404 view
    echo "<div class='min-h-screen flex items-center justify-center bg-brand-bg'>";
    echo "<div class='text-center'>";
    echo "<h2 class='text-2xl font-bold text-brand-dark mb-4'>" . h(t('room_detail_not_found')) . "</h2>";
    echo "<a href='rooms.php' class='btn-primary'>" . h(t('btn_back_to_rooms')) . "</a>";
    echo "</div></div>";
    require_once 'includes/footer.php';
    exit();
}

// アメニティをデコード（JSON形式の場合）
$amenities = [];
if (!empty($room['amenities'])) {
    $amenities = json_decode($room['amenities'], true) ?: [];
}
// デフォルトアメニティ（DBに設定がない場合）
if (empty($amenities)) {
    $amenities = [
        ['icon' => 'people', 'label' => sprintf(t('amenity_guests_max'), $room['capacity'])],
        ['icon' => 'wifi', 'label' => t('amenity_wifi')],
        ['icon' => 'ac_unit', 'label' => t('amenity_ac')],
        ['icon' => 'shower', 'label' => t('amenity_shower')],
    ];
}
?>

<!-- Hero Section -->
<div class="relative w-full h-[60vh] overflow-hidden">
    <?php if ($main_image): ?>
        <img src="assets/<?php echo h($main_image); ?>" alt="<?php echo h($room['name']); ?>"
            class="w-full h-full object-cover animate-kenburns fixed-bg">
    <?php else: ?>
        <div class="w-full h-full bg-brand-dark flex items-center justify-center text-white">
            <span class="material-icons text-6xl opacity-50">image_not_supported</span>
        </div>
    <?php endif; ?>
    <div class="absolute inset-0 bg-black/40"></div>
    <div class="texture-overlay"></div>

    <div
        class="absolute bottom-0 left-0 w-full p-8 md:p-16 bg-gradient-to-t from-brand-dark/90 to-transparent text-white">
        <div class="max-w-7xl mx-auto">
            <span class="bg-brand-gold text-white px-3 py-1 rounded text-sm font-bold mb-4 inline-block tracking-wider">
                <?php echo h($current_lang === 'en' && !empty($room['type_name_en']) ? $room['type_name_en'] : $room['type_name']); ?>
            </span>
            <h1 class="text-4xl md:text-5xl font-display font-bold tracking-widest mb-2 shadow-text">
                <?php echo h($current_lang === 'en' && !empty($room['name_en']) ? $room['name_en'] : $room['name']); ?>
            </h1>
        </div>
    </div>
</div>

<div class="relative z-10 bg-brand-bg pt-16 pb-24">
    <div class="max-w-7xl mx-auto px-4">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">

            <!-- Left Column: Details -->
            <div class="lg:col-span-2 space-y-16">

                <!-- Description -->
                <section class="prose prose-lg max-w-none text-gray-600 font-serif leading-loose">
                    <p
                        class="first-letter:text-5xl first-letter:font-display first-letter:text-brand-gold first-letter:float-left first-letter:mr-3">
                        <?php echo nl2br(h($current_lang === 'en' && !empty($room['description_en']) ? $room['description_en'] : $room['description'])); ?>
                    </p>
                </section>

                <!-- Gallery with Lightbox -->
                <?php if (!empty($all_gallery_images)): ?>
                    <section>
                        <h3 class="text-2xl font-display font-bold text-brand-dark mb-6 flex items-center gap-3">
                            <span class="w-8 h-1 bg-brand-gold"></span> <?php echo h(t('news_gallery_title')); ?>
                        </h3>
                        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
                            <?php foreach ($all_gallery_images as $index => $gallery_image): ?>
                                <div class="relative overflow-hidden rounded-lg shadow-md aspect-video group cursor-pointer"
                                    onclick="openLightbox(<?php echo $index; ?>)">
                                    <?php if ($index === 0 && $main_image): ?>
                                        <span
                                            class="absolute top-2 left-2 z-10 bg-brand-gold text-white text-xs px-2 py-1 rounded font-bold">MAIN</span>
                                    <?php endif; ?>
                                    <img src="assets/<?php echo h($gallery_image); ?>" alt="Gallery Image"
                                        class="w-full h-full object-cover transform group-hover:scale-110 transition-transform duration-500">
                                    <div
                                        class="absolute inset-0 bg-black/0 group-hover:bg-black/30 transition-colors duration-300 flex items-center justify-center">
                                        <span
                                            class="material-icons text-white text-3xl opacity-0 group-hover:opacity-100 transition-opacity duration-300">zoom_in</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <!-- Amenities -->
                <section class="bg-white rounded-xl p-8 shadow-sm border border-gray-100">
                    <h3 class="text-xl font-bold text-brand-dark mb-6 border-b border-gray-100 pb-4">
                        <?php echo h(t('room_amenities_title')); ?>
                    </h3>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-6">
                        <?php foreach ($amenities as $amenity): ?>
                            <div class="flex flex-col items-center text-center p-4 bg-gray-50 rounded-lg">
                                <span
                                    class="material-icons text-brand-gold text-3xl mb-2"><?php echo h($amenity['icon']); ?></span>
                                <span class="text-sm font-bold text-gray-700"><?php echo h($amenity['label']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- Calendar (Compact on Desktop) -->
                <section>
                    <h3 class="text-2xl font-display font-bold text-brand-dark mb-6 flex items-center gap-3">
                        <span class="w-8 h-1 bg-brand-gold"></span> <?php echo h(t('label_availability')); ?>
                    </h3>
                    <div class="bg-white p-4 md:p-6 rounded-xl shadow-lg border border-gray-100">
                        <p class="text-sm text-gray-500 mb-4 flex items-center gap-2">
                            <span class="material-icons text-brand-gold text-lg">touch_app</span>
                            <?php echo h(t('calendar_click_hint')); ?>
                        </p>
                        <div id='calendar' class="text-sm font-serif max-w-xl mx-auto"></div>
                    </div>
                </section>

                <!-- Information Section (Expanded like index.php) -->
                <section class="bg-white rounded-2xl shadow-lg p-8 relative overflow-hidden border border-gray-100">
                    <div class="absolute top-0 right-0 w-48 h-48 bg-brand-gold/5 rounded-full blur-3xl -mr-24 -mt-24">
                    </div>

                    <h3
                        class="text-xl font-display font-bold text-brand-dark mb-8 flex items-center gap-3 relative z-10">
                        <span class="bg-brand-gold text-white rounded-full w-10 h-10 flex items-center justify-center">
                            <span class="material-icons text-lg">info</span>
                        </span>
                        <?php echo h(t('info_guide_title')); ?>
                    </h3>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 relative z-10">
                        <!-- チェックイン・チェックアウト -->
                        <div class="bg-gray-50 rounded-xl p-6 border border-gray-100">
                            <h4 class="text-sm font-bold text-brand-dark mb-4 flex items-center gap-2">
                                <span class="material-icons text-brand-gold">schedule</span>
                                <?php echo h(t('info_checkin_title')); ?>
                            </h4>
                            <div class="space-y-3">
                                <div
                                    class="flex items-center gap-3 p-3 bg-white rounded-lg border-l-4 border-green-500">
                                    <span class="material-icons text-green-600">login</span>
                                    <div>
                                        <span class="text-xs text-gray-500"><?php echo h(t('check_in')); ?></span>
                                        <p class="font-bold text-brand-dark"><?php echo h(t('time_from_15')); ?></p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3 p-3 bg-white rounded-lg border-l-4 border-blue-500">
                                    <span class="material-icons text-blue-600">logout</span>
                                    <div>
                                        <span class="text-xs text-gray-500"><?php echo h(t('check_out')); ?></span>
                                        <p class="font-bold text-brand-dark"><?php echo h(t('time_until_10')); ?></p>
                                    </div>
                                </div>
                            </div>
                            <p class="text-xs text-gray-500 mt-3"><?php echo h(t('info_checkin_note')); ?></p>
                        </div>

                        <!-- キャンセルポリシー -->
                        <div class="bg-gray-50 rounded-xl p-6 border border-gray-100">
                            <h4 class="text-sm font-bold text-brand-dark mb-4 flex items-center gap-2">
                                <span class="material-icons text-brand-gold">cancel</span>
                                <?php echo h(t('info_cancel_title')); ?>
                            </h4>
                            <p class="text-xs text-gray-600 mb-4"><?php echo h(t('info_cancel_desc')); ?></p>
                            <div class="grid grid-cols-3 gap-2">
                                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-2 text-center">
                                    <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_5days')); ?></p>
                                    <p class="text-sm font-bold text-yellow-600">30%</p>
                                </div>
                                <div class="bg-orange-50 border border-orange-200 rounded-lg p-2 text-center">
                                    <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_2days')); ?></p>
                                    <p class="text-sm font-bold text-orange-600">50%</p>
                                </div>
                                <div class="bg-red-50 border border-red-200 rounded-lg p-2 text-center">
                                    <p class="text-xs text-gray-500"><?php echo h(t('cancel_policy_1day')); ?></p>
                                    <p class="text-sm font-bold text-red-600">100%</p>
                                </div>
                            </div>
                        </div>

                        <!-- 宿泊料金 -->
                        <div class="bg-gray-50 rounded-xl p-6 border border-gray-100">
                            <h4 class="text-sm font-bold text-brand-dark mb-4 flex items-center gap-2">
                                <span class="material-icons text-brand-gold">payments</span>
                                <?php echo h(t('info_pricing_title')); ?>
                            </h4>
                            <ul class="space-y-2 text-sm">
                                <li class="flex justify-between">
                                    <span class="text-gray-600"><?php echo h(t('pricing_adult')); ?></span>
                                    <span
                                        class="font-bold text-brand-gold">¥<?php echo number_format(PRICE_PER_ADULT); ?></span>
                                </li>
                                <li class="flex justify-between">
                                    <span class="text-gray-600"><?php echo h(t('pricing_child')); ?></span>
                                    <span
                                        class="font-bold text-brand-gold">¥<?php echo number_format(PRICE_PER_CHILD); ?></span>
                                </li>
                                <li class="flex justify-between">
                                    <span class="text-gray-600"><?php echo h(t('info_pricing_pet')); ?></span>
                                    <span
                                        class="font-bold text-brand-gold">¥<?php echo number_format(defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000); ?></span>
                                </li>
                            </ul>
                            <p class="text-xs text-brand-red mt-3 font-bold">
                                <?php echo h(t('pricing_payment_label')); ?> <?php echo h(t('pricing_payment_text')); ?>
                            </p>
                        </div>

                        <!-- 宿泊予約について -->
                        <div class="bg-gray-50 rounded-xl p-6 border border-gray-100">
                            <h4 class="text-sm font-bold text-brand-dark mb-4 flex items-center gap-2">
                                <span class="material-icons text-brand-gold">book_online</span>
                                <?php echo h(t('info_booking_title')); ?>
                            </h4>
                            <ul class="space-y-2 text-xs text-gray-600">
                                <li class="flex items-start gap-2">
                                    <span
                                        class="bg-brand-gold text-white rounded-full w-4 h-4 flex items-center justify-center text-xs flex-shrink-0 mt-0.5">1</span>
                                    <span><?php echo h(t('info_booking_1')); ?></span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span
                                        class="bg-brand-gold text-white rounded-full w-4 h-4 flex items-center justify-center text-xs flex-shrink-0 mt-0.5">2</span>
                                    <span><?php echo h(t('info_booking_2')); ?></span>
                                </li>
                                <li class="flex items-start gap-2">
                                    <span
                                        class="bg-brand-gold text-white rounded-full w-4 h-4 flex items-center justify-center text-xs flex-shrink-0 mt-0.5">3</span>
                                    <span><?php echo h(t('info_booking_3')); ?></span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Right Column: Sticky Booking -->
            <div class="lg:col-span-1">
                <div class="sticky top-24">
                    <div
                        class="bg-white rounded-xl shadow-2xl p-6 border-t-4 border-brand-gold relative overflow-hidden">

                        <div class="text-center mb-6">
                            <p class="text-gray-500 text-xs uppercase tracking-widest mb-1">
                                <?php echo h(t('label_price_per_night')); ?>
                            </p>
                            <div class="flex items-center justify-center gap-1 text-brand-dark">
                                <span class="text-2xl">¥</span>
                                <span
                                    class="text-4xl font-bold font-display"><?php echo h(number_format($room['price'])); ?></span>
                                <span class="text-sm text-gray-500">~</span>
                            </div>
                        </div>

                        <form action="book.php" method="GET" class="space-y-5">
                            <input type="hidden" name="id" value="<?php echo h($room['id']); ?>">

                            <div class="space-y-4 bg-gray-50 p-4 rounded-lg">
                                <div>
                                    <label
                                        class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('form_check_in')); ?></label>
                                    <input type="date" id="check_in_date" name="check_in" required
                                        class="input-field bg-white">
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('form_check_out')); ?></label>
                                    <input type="date" id="check_out_date" name="check_out" required
                                        class="input-field bg-white">
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label
                                        class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('unit_adults')); ?></label>
                                    <input type="number" name="num_guests" min="1"
                                        max="<?php echo h($room['capacity']); ?>" value="1" required
                                        class="input-field">
                                </div>
                                <div>
                                    <label
                                        class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('unit_children')); ?></label>
                                    <input type="number" name="num_children" min="0"
                                        max="<?php echo h($room['capacity']); ?>" value="0" class="input-field">
                                </div>
                            </div>

                            <label
                                class="flex items-center space-x-3 cursor-pointer p-3 border border-dashed border-brand-gold/50 rounded-lg hover:bg-brand-gold/5 transition-colors">
                                <input type="checkbox" name="has_pet" value="1"
                                    class="form-checkbox h-5 w-5 text-brand-gold border-gray-300 rounded focus:ring-brand-gold">
                                <div>
                                    <span
                                        class="block text-sm font-bold text-brand-dark"><?php echo h(t('has_pet')); ?></span>
                                    <span
                                        class="block text-xs text-gray-500">+¥<?php echo number_format(defined('PET_FEE_PER_NIGHT') ? PET_FEE_PER_NIGHT : 2000); ?>
                                        /<?php echo h(t('text_night')); ?></span>
                                </div>
                            </label>

                            <button type="submit"
                                class="w-full btn-primary justify-center text-lg py-4 shadow-xl hover:shadow-2xl hover:scale-[1.02]">
                                <?php echo h(t('label_check_and_book')); ?>
                            </button>
                        </form>

                        <div class="mt-4 text-center">
                            <p class="text-xs text-gray-400"><?php echo h(t('label_best_rate')); ?></p>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<!-- SNS シェアボタン -->
<div class="relative z-10 bg-brand-bg pb-8">
    <div class="max-w-7xl mx-auto px-4">
        <div class="bg-white rounded-2xl shadow-lg p-8 border border-gray-100">
            <h3
                class="text-lg font-display font-bold text-brand-dark mb-6 text-center flex items-center justify-center gap-3">
                <span class="w-8 h-1 bg-brand-gold"></span>
                <?php echo h(t('share_this_room') ?? 'この部屋をシェアする'); ?>
                <span class="w-8 h-1 bg-brand-gold"></span>
            </h3>
            <?php
            $share_url = urlencode($current_url);
            $share_title = urlencode(($current_lang === 'en' && !empty($room['name_en']) ? $room['name_en'] : $room['name']) . ' | ' . $site_name);
            $share_text = urlencode($page_description);
            ?>
            <div class="flex flex-wrap justify-center gap-4">
                <!-- LINE -->
                <a href="https://social-plugins.line.me/lineit/share?url=<?php echo $share_url; ?>" target="_blank"
                    rel="noopener noreferrer"
                    class="group flex items-center gap-3 px-6 py-3 bg-[#06C755] text-white rounded-full text-sm font-bold shadow hover:shadow-lg hover:-translate-y-0.5 transition-all">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                        <path
                            d="M19.365 9.863c.349 0 .63.285.63.631 0 .348-.281.63-.63.63H17.61v1.125h1.755c.349 0 .63.283.63.63 0 .349-.281.63-.63.63h-2.386c-.345 0-.627-.281-.627-.63V8.108c0-.345.282-.63.63-.63h2.386c.346 0 .627.285.627.63 0 .349-.281.63-.63.63H17.61v1.125h1.755zm-3.855 3.016c0 .27-.174.51-.432.596-.064.021-.133.031-.199.031-.211 0-.391-.09-.51-.25l-2.443-3.317v2.94c0 .344-.279.627-.631.627-.346 0-.626-.283-.626-.627V8.108c0-.27.173-.51.43-.595.06-.023.136-.033.194-.033.195 0 .375.104.495.254l2.462 3.33V8.108c0-.345.282-.63.63-.63.345 0 .63.285.63.63v4.771zm-5.741 0c0 .344-.282.627-.631.627-.345 0-.627-.283-.627-.627V8.108c0-.345.282-.63.627-.63.349 0 .631.285.631.63v4.771zm-2.466.627H4.917c-.345 0-.63-.283-.63-.627V8.108c0-.345.285-.63.63-.63.348 0 .63.285.63.63v4.141h1.756c.348 0 .629.283.629.63 0 .346-.281.63-.629.63M24 10.314C24 4.943 18.615.572 12 .572S0 4.943 0 10.314c0 4.811 4.27 8.842 10.035 9.608.391.082.923.258 1.058.59.12.301.079.766.038 1.08l-.164 1.02c-.045.301-.24 1.186 1.049.645 1.291-.539 6.916-4.078 9.436-6.975C23.176 14.393 24 12.458 24 10.314" />
                    </svg>
                    LINE
                </a>

                <!-- X (Twitter) -->
                <a href="https://twitter.com/intent/tweet?url=<?php echo $share_url; ?>&text=<?php echo $share_title; ?>"
                    target="_blank" rel="noopener noreferrer"
                    class="group flex items-center gap-3 px-6 py-3 bg-black text-white rounded-full text-sm font-bold shadow hover:shadow-lg hover:-translate-y-0.5 transition-all">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                        <path
                            d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
                    </svg>
                    X
                </a>

                <!-- Facebook -->
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo $share_url; ?>" target="_blank"
                    rel="noopener noreferrer"
                    class="group flex items-center gap-3 px-6 py-3 bg-[#1877F2] text-white rounded-full text-sm font-bold shadow hover:shadow-lg hover:-translate-y-0.5 transition-all">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor">
                        <path
                            d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z" />
                    </svg>
                    Facebook
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Lightbox Modal -->
<div id="lightbox" class="fixed inset-0 z-50 hidden bg-black/90 flex items-center justify-center"
    onclick="closeLightbox()">
    <button onclick="closeLightbox()"
        class="absolute top-4 right-4 text-white hover:text-brand-gold transition-colors z-50">
        <span class="material-icons text-4xl">close</span>
    </button>
    <button onclick="event.stopPropagation(); prevImage()"
        class="absolute left-4 top-1/2 -translate-y-1/2 text-white hover:text-brand-gold transition-colors z-50">
        <span class="material-icons text-5xl">chevron_left</span>
    </button>
    <button onclick="event.stopPropagation(); nextImage()"
        class="absolute right-4 top-1/2 -translate-y-1/2 text-white hover:text-brand-gold transition-colors z-50">
        <span class="material-icons text-5xl">chevron_right</span>
    </button>
    <img id="lightbox-image" src="" alt="Gallery" class="max-w-[90vw] max-h-[90vh] object-contain"
        onclick="event.stopPropagation()">
    <div class="absolute bottom-4 left-1/2 -translate-x-1/2 text-white text-sm">
        <span id="lightbox-counter"></span>
    </div>
</div>

<!-- FullCalendar & Scripts -->
<script src='https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js'></script>
<script>
    // ギャラリー画像配列
    const galleryImages = <?php echo json_encode($all_gallery_images ?? []); ?>;
    let currentImageIndex = 0;

    // ライトボックス関数
    function openLightbox(index) {
        currentImageIndex = index;
        updateLightboxImage();
        document.getElementById('lightbox').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeLightbox() {
        document.getElementById('lightbox').classList.add('hidden');
        document.body.style.overflow = '';
    }

    function updateLightboxImage() {
        document.getElementById('lightbox-image').src = 'assets/' + galleryImages[currentImageIndex];
        document.getElementById('lightbox-counter').textContent = (currentImageIndex + 1) + ' / ' + galleryImages.length;
    }

    function prevImage() {
        currentImageIndex = (currentImageIndex - 1 + galleryImages.length) % galleryImages.length;
        updateLightboxImage();
    }

    function nextImage() {
        currentImageIndex = (currentImageIndex + 1) % galleryImages.length;
        updateLightboxImage();
    }

    // キーボード操作
    document.addEventListener('keydown', function (e) {
        const lightbox = document.getElementById('lightbox');
        if (lightbox.classList.contains('hidden')) return;

        if (e.key === 'Escape') closeLightbox();
        if (e.key === 'ArrowLeft') prevImage();
        if (e.key === 'ArrowRight') nextImage();
    });

    // FullCalendar
    document.addEventListener('DOMContentLoaded', function () {
        var calendarEl = document.getElementById('calendar');
        var isMobile = window.innerWidth < 768;
        var calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: isMobile ? 'listWeek' : 'dayGridMonth',
            locale: '<?php echo $current_lang ?? "ja"; ?>',
            selectable: true,
            headerToolbar: { left: 'prev', center: 'title', right: 'next' },
            events: 'api/get_public_availability.php?room_id=<?php echo $room_id; ?>',
            height: isMobile ? 'auto' : 380,
            contentHeight: isMobile ? 'auto' : 340,
            aspectRatio: 1.8,
            validRange: { start: '<?php echo date("Y-m-d"); ?>' },
            dateClick: function (info) {
                // 満室でなければチェックイン日に設定
                const checkInInput = document.getElementById('check_in_date');
                const checkOutInput = document.getElementById('check_out_date');

                checkInInput.value = info.dateStr;

                // チェックアウト日を自動設定（翌日）
                const checkInDate = new Date(info.dateStr);
                checkInDate.setDate(checkInDate.getDate() + 1);
                const nextDay = checkInDate.toISOString().split('T')[0];
                checkOutInput.value = nextDay;

                // 視覚的フィードバック
                checkInInput.classList.add('ring-2', 'ring-brand-gold');
                setTimeout(() => {
                    checkInInput.classList.remove('ring-2', 'ring-brand-gold');
                }, 1000);

                // フォームにスクロール
                document.querySelector('form[action="book.php"]').scrollIntoView({ behavior: "smooth", block: "center" });
            },
            select: function (info) {
                const checkIn = info.startStr;
                let checkOut = info.endStr;
                if (!info.endStr) {
                    var date = new Date(info.start);
                    date.setDate(date.getDate() + 1);
                    checkOut = date.toISOString().split('T')[0];
                }
                document.getElementById('check_in_date').value = checkIn;
                document.getElementById('check_out_date').value = checkOut;
                document.querySelector('form[action="book.php"]').scrollIntoView({ behavior: "smooth", block: "center" });
            }
        });
        calendar.render();
    });

    // Auto-set check-out date
    document.getElementById('check_in_date').addEventListener('change', function () {
        if (this.value) {
            const date = new Date(this.value);
            date.setDate(date.getDate() + 1);
            const nextDay = date.toISOString().split('T')[0];
            const checkOut = document.getElementById('check_out_date');
            if (!checkOut.value || checkOut.value <= this.value) {
                checkOut.value = nextDay;
            }
        }
    });
</script>

<?php require_once 'includes/footer.php'; ?>