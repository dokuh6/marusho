<?php
require_once 'includes/header.php';

// 1. 入力値の取得と検証
$check_in_date = filter_input(INPUT_GET, 'check_in_date');
$check_out_date = filter_input(INPUT_GET, 'check_out_date');
$num_guests = filter_input(INPUT_GET, 'num_guests', FILTER_VALIDATE_INT);
$num_children = filter_input(INPUT_GET, 'num_children', FILTER_VALIDATE_INT) ?? 0;
// cast to int properly
$has_pet = filter_input(INPUT_GET, 'has_pet', FILTER_VALIDATE_INT) ? 1 : 0;

$errors = [];
if (empty($check_in_date) || empty($check_out_date) || empty($num_guests)) {
    $errors[] = t('error_all_fields_required');
} else {
    if (strtotime($check_in_date) >= strtotime($check_out_date)) {
        $errors[] = t('error_checkout_after_checkin');
    }
    $today = new DateTime('today');
    $check_in_dt = new DateTime($check_in_date);
    if ($check_in_dt < $today) {
        $errors[] = t('error_checkin_not_in_past');
    }
    if ($num_guests <= 0) {
        $errors[] = t('error_guests_positive');
    }
}

$available_rooms = [];
if (empty($errors)) {
    try {
        // 2. 指定期間に予約されている部屋IDのリストを取得
        $sql_booked = "SELECT DISTINCT br.room_id
                       FROM bookings b
                       JOIN booking_rooms br ON b.id = br.booking_id
                       WHERE b.status = 'confirmed'
                       AND (b.check_in_date < :check_out_date AND b.check_out_date > :check_in_date)";

        $stmt_booked = $dbh->prepare($sql_booked);
        $stmt_booked->bindParam(':check_in_date', $check_in_date, PDO::PARAM_STR);
        $stmt_booked->bindParam(':check_out_date', $check_out_date, PDO::PARAM_STR);
        $stmt_booked->execute();
        $booked_room_ids = $stmt_booked->fetchAll(PDO::FETCH_COLUMN, 0);

        // 3. 利用可能な部屋を検索
        $sql_available = "SELECT
                            r.id,
                            r.name,
                            r.name_en,
                            r.price,
                            rt.name AS type_name,
                            rt.name_en AS type_name_en,
                            rt.capacity,
                            rt.description,
                            rt.description_en,
                            (SELECT image_path FROM room_images WHERE room_id = r.id AND is_main = 1 LIMIT 1) AS main_image
                          FROM rooms AS r
                          JOIN room_types AS rt ON r.room_type_id = rt.id
                          WHERE rt.capacity >= :num_guests";

        if (!empty($booked_room_ids)) {
            $exclude_placeholders = [];
            foreach ($booked_room_ids as $k => $id) {
                $exclude_placeholders[] = ":exclude_id_" . $k;
            }
            $sql_available .= " AND r.id NOT IN (" . implode(',', $exclude_placeholders) . ")";
        }
        $sql_available .= " ORDER BY r.price ASC";

        $stmt_available = $dbh->prepare($sql_available);
        $stmt_available->bindParam(':num_guests', $num_guests, PDO::PARAM_INT);

        if (!empty($booked_room_ids)) {
            foreach ($booked_room_ids as $k => $id) {
                $stmt_available->bindValue(":exclude_id_" . $k, $id, PDO::PARAM_INT);
            }
        }

        $stmt_available->execute();
        $available_rooms = $stmt_available->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $errors[] = t('error_db');
    }
}
?>

<div class="relative min-h-screen bg-brand-bg pb-20">
    <div class="texture-overlay"></div>

    <!-- Header Area -->
    <div class="bg-brand-dark text-white pt-24 pb-12 px-4 shadow-md">
        <div class="max-w-6xl mx-auto">
            <h2 class="text-3xl font-display font-bold mb-2"><?php echo h(t('search_results_title')); ?></h2>
            <p class="text-gray-400 font-serif text-sm"><?php echo h(t('best_rate_guarantee_subtitle')); ?></p>
        </div>
    </div>

    <div class="max-w-6xl mx-auto -mt-6 px-4 relative z-10">
        <!-- Search Condition Card -->
        <div class="card-glass p-6 mb-12 flex flex-col md:flex-row items-center justify-between gap-4">
            <div class="flex-grow text-brand-dark">
                <div class="flex flex-wrap gap-4 items-center text-sm font-serif">
                    <div class="bg-white/50 px-4 py-2 rounded-full border border-gray-200">
                        <span
                            class="text-gray-500 text-xs uppercase tracking-wider mr-2"><?php echo h(t('label_check_in')); ?></span>
                        <strong><?php echo h($check_in_date); ?></strong>
                    </div>
                    <span class="text-gray-400 hidden md:inline">→</span>
                    <div class="bg-white/50 px-4 py-2 rounded-full border border-gray-200">
                        <span
                            class="text-gray-500 text-xs uppercase tracking-wider mr-2"><?php echo h(t('label_check_out')); ?></span>
                        <strong><?php echo h($check_out_date); ?></strong>
                    </div>
                    <div class="bg-white/50 px-4 py-2 rounded-full border border-gray-200">
                        <span
                            class="text-gray-500 text-xs uppercase tracking-wider mr-2"><?php echo h(t('label_guests')); ?></span>
                        <strong><?php echo h(t('room_capacity_people', $num_guests)); ?></strong>
                        <?php if ($num_children > 0): ?> + <?php echo h(t('label_child')); ?>
                            <?php echo h($num_children); ?><?php endif; ?>
                    </div>
                    <?php if (isset($has_pet) && $has_pet): ?>
                        <div class="bg-brand-gold/10 text-brand-gold px-4 py-2 rounded-full border border-brand-gold/30">
                            <span
                                class="material-icons text-sm align-middle mr-1">pets</span><?php echo h(t('label_with_pet')); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <a href="javascript:history.back()"
                class="text-sm font-bold text-gray-500 hover:text-brand-dark transition-colors flex items-center gap-1 border-b border-transparent hover:border-gray-500">
                <span class="material-icons text-sm">edit</span> <?php echo h(t('btn_edit_conditions')); ?>
            </a>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="bg-red-50 border-l-4 border-brand-red p-6 rounded-r shadow-sm mb-8">
                <h3 class="text-brand-red font-bold flex items-center gap-2 mb-2">
                    <span class="material-icons">error_outline</span> <?php echo h(t('search_error_title')); ?>
                </h3>
                <ul class="list-disc list-inside text-gray-700 text-sm mb-4 pl-2">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo h($error); ?></li>
                    <?php endforeach; ?>
                </ul>
                <a href="javascript:history.back()"
                    class="inline-block bg-white text-brand-red border border-red-200 hover:bg-red-50 font-bold py-2 px-6 rounded shadow transition-colors text-sm">
                    <?php echo h(t('btn_back_to_fix')); ?>
                </a>
            </div>
        <?php elseif (!empty($available_rooms)): ?>
            <div class="flex flex-col gap-8">
                <?php foreach ($available_rooms as $room):
                    $room_name = ($current_lang === 'en' && !empty($room['name_en'])) ? $room['name_en'] : $room['name'];
                    $type_name = ($current_lang === 'en' && !empty($room['type_name_en'])) ? $room['type_name_en'] : $room['type_name'];
                    $room_desc = ($current_lang === 'en' && !empty($room['description_en'])) ? $room['description_en'] : $room['description'];
                    $img_src = !empty($room['main_image']) ? 'assets/' . h($room['main_image']) : null;
                    ?>
                    <div
                        class="bg-white rounded-xl shadow-lg hover:shadow-2xl transition-all duration-300 overflow-hidden border border-gray-100 flex flex-col md:flex-row group">

                        <!-- Image Column -->
                        <div class="w-full md:w-2/5 h-64 md:h-auto relative overflow-hidden bg-gray-200">
                            <?php if ($img_src): ?>
                                <img src="<?php echo $img_src; ?>" alt="<?php echo h($room_name); ?>"
                                    class="w-full h-full object-cover transform group-hover:scale-105 transition-transform duration-700">
                            <?php else: ?>
                                <div class="flex items-center justify-center h-full text-gray-400 flex-col">
                                    <span class="material-icons text-4xl mb-2">image_not_supported</span>
                                    <span class="text-xs"><?php echo h(t('no_image_available')); ?></span>
                                </div>
                            <?php endif; ?>
                            <div
                                class="absolute top-4 left-4 bg-brand-dark/80 text-white text-xs px-3 py-1 rounded backdrop-blur-sm">
                                <?php echo h($type_name); ?>
                            </div>
                        </div>

                        <!-- Content Column -->
                        <div class="w-full md:w-3/5 p-6 md:p-8 flex flex-col justify-between relative">
                            <!-- Background Logo Decoration -->
                            <div class="absolute right-[-20px] bottom-[-20px] opacity-5 pointer-events-none">
                                <span class="material-icons text-9xl text-brand-gold">holiday_village</span>
                            </div>

                            <div>
                                <div class="flex justify-between items-start mb-3">
                                    <h3
                                        class="text-2xl font-bold font-display text-brand-dark group-hover:text-brand-gold transition-colors">
                                        <?php echo h($room_name); ?>
                                    </h3>
                                    <!-- Trust Badge Implementation could go here -->
                                </div>
                                <div
                                    class="flex items-center gap-4 text-xs text-gray-500 font-serif mb-4 pb-4 border-b border-gray-100">
                                    <span class="flex items-center gap-1"><i class="material-icons text-sm">person</i>
                                        <?php echo h(t('room_capacity_people', $room['capacity'])); ?></span>
                                    <span class="flex items-center gap-1"><i class="material-icons text-sm">wifi</i>
                                        <?php echo h(t('amenity_wifi')); ?></span>
                                    <span class="flex items-center gap-1"><i class="material-icons text-sm">smoke_free</i>
                                        <?php echo h(t('amenity_smoke_free')); ?></span>
                                </div>
                                <p class="text-gray-600 dark:text-gray-300 text-sm leading-relaxed mb-6 line-clamp-3">
                                    <?php echo h($room_desc); ?>
                                </p>
                            </div>

                            <div class="flex flex-col md:flex-row items-end justify-between gap-4 mt-auto">
                                <div>
                                    <span
                                        class="text-xs text-gray-400 block mb-1"><?php echo h(t('price_label_search_result')); ?></span>
                                    <div class="flex items-baseline gap-1 text-brand-red">
                                        <span class="text-lg">¥</span>
                                        <span
                                            class="text-3xl font-bold font-display"><?php echo number_format($room['price']); ?></span>
                                    </div>
                                </div>
                                <a href="book.php?id=<?php echo h($room['id']); ?>&check_in=<?php echo h($check_in_date); ?>&check_out=<?php echo h($check_out_date); ?>&num_guests=<?php echo h($num_guests); ?>&num_children=<?php echo h($num_children); ?>&has_pet=<?php echo h($has_pet); ?>"
                                    class="btn-primary w-full md:w-auto shadow-lg group-hover:bg-brand-gold group-hover:shadow-brand-gold/30">
                                    <?php echo h(t('btn_proceed_to_booking')); ?>
                                    <span
                                        class="material-icons text-sm transition-transform group-hover:translate-x-1">arrow_forward</span>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="bg-white rounded-xl shadow-lg p-12 text-center border border-gray-100">
                <div class="bg-yellow-50 w-20 h-20 rounded-full flex items-center justify-center mx-auto mb-6">
                    <span class="material-icons text-4xl text-yellow-500">search_off</span>
                </div>
                <h3 class="text-xl font-bold text-gray-800 mb-2"><?php echo h(t('search_results_not_found_title')); ?></h3>
                <p class="text-gray-500 mb-8"><?php echo h(t('search_results_none')); ?></p>
                <a href="javascript:history.back()" class="btn-outline">
                    <?php echo h(t('btn_search_again_condition')); ?>
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>