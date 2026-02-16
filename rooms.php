<?php
require_once 'includes/header.php';

try {
    $room_type_id = filter_input(INPUT_GET, 'room_type_id', FILTER_VALIDATE_INT);

    $sql = "SELECT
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
            JOIN room_types AS rt ON r.room_type_id = rt.id";

    $params = [];
    if ($room_type_id) {
        $sql .= " WHERE r.room_type_id = :room_type_id";
        $params[':room_type_id'] = $room_type_id;
    }

    $sql .= " ORDER BY r.price ASC";

    $stmt = $dbh->prepare($sql);
    $stmt->execute($params);
    $rooms = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $rooms = [];
}
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <!-- Page Header -->
    <div class="relative h-[60vh] min-h-[400px] flex items-center justify-center overflow-hidden">
        <div class="absolute inset-0 bg-[url('assets/images/pattern-washi.png')] bg-cover opacity-20 z-0"></div>
        <!-- Hero Background Image (Placeholder or dynamic) -->
        <div class="absolute inset-0 bg-brand-dark/30 z-0"></div>

        <div class="relative z-10 text-center px-4 animate-fade-in-up">
            <h2 class="text-5xl md:text-7xl font-display font-bold tracking-widest text-brand-dark mb-4 drop-shadow-sm">
                <?php echo h(t('rooms_title') ?? 'Guest Rooms'); ?>
            </h2>
            <div class="h-1 w-24 bg-brand-gold mx-auto mb-6"></div>
            <p class="font-serif text-brand-dark/80 tracking-widest uppercase text-base md:text-lg">
                <?php echo h(t('rooms_subtitle') ?? 'Relax & Unwind'); ?>
            </p>
        </div>
    </div>

    <div class="max-w-7xl mx-auto px-4 relative z-20 -mt-24">

        <!-- Search/Filter Section -->
        <section
            class="card-glass p-8 md:p-10 mb-20 shadow-2xl animate-fade-in-up border-t-4 border-brand-gold backdrop-blur-xl bg-white/80">
            <form action="search_results.php" method="GET" class="grid grid-cols-1 md:grid-cols-12 gap-8 items-end">
                <div class="md:col-span-3">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-3 uppercase tracking-wider flex items-center gap-2">
                        <span class="material-icons text-brand-gold">login</span> <?php echo h(t('form_check_in')); ?>
                    </label>
                    <div class="relative">
                        <input type="date" name="check_in_date"
                            value="<?php echo isset($_GET['check_in_date']) ? h($_GET['check_in_date']) : ''; ?>"
                            required
                            class="input-field font-serif bg-white/70 h-12 border-gray-300 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 rounded-lg shadow-sm">
                    </div>
                </div>
                <div class="md:col-span-3">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-3 uppercase tracking-wider flex items-center gap-2">
                        <span class="material-icons text-brand-gold">logout</span> <?php echo h(t('form_check_out')); ?>
                    </label>
                    <div class="relative">
                        <input type="date" name="check_out_date"
                            value="<?php echo isset($_GET['check_out_date']) ? h($_GET['check_out_date']) : ''; ?>"
                            required
                            class="input-field font-serif bg-white/70 h-12 border-gray-300 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 rounded-lg shadow-sm">
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-3 uppercase tracking-wider flex items-center gap-2">
                        <span class="material-icons text-brand-gold">group</span>
                        <?php echo h(t('form_num_guests') ?? 'Guests'); ?>
                    </label>
                    <div class="relative">
                        <input type="number" name="num_guests" min="1"
                            value="<?php echo isset($_GET['num_guests']) ? h($_GET['num_guests']) : '1'; ?>" required
                            class="input-field font-serif bg-white/70 pl-4 h-12 border-gray-300 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 rounded-lg shadow-sm">
                        <span
                            class="absolute right-3 top-3 text-xs text-gray-500 pointer-events-none"><?php echo h(t('search_guests_unit') ?? 'people'); ?></span>
                    </div>
                </div>
                <div class="md:col-span-2">
                    <label
                        class="block text-xs font-bold text-gray-500 mb-3 uppercase tracking-wider flex items-center gap-2">
                        <span class="material-icons text-brand-gold">child_care</span>
                        <?php echo h(t('form_children') ?? 'Kids'); ?>
                    </label>
                    <div class="relative">
                        <input type="number" name="num_children" min="0"
                            value="<?php echo isset($_GET['num_children']) ? h($_GET['num_children']) : '0'; ?>"
                            class="input-field font-serif bg-white/70 pl-4 h-12 border-gray-300 focus:border-brand-gold focus:ring-2 focus:ring-brand-gold/20 rounded-lg shadow-sm">
                        <span
                            class="absolute right-3 top-3 text-xs text-gray-500 pointer-events-none"><?php echo h(t('search_children_unit') ?? 'people'); ?></span>
                    </div>
                </div>
                <div class="md:col-span-2">
                    <button type="submit"
                        class="w-full btn-primary h-12 justify-center shadow-lg hover:shadow-xl hover:-translate-y-1 transition-all text-sm tracking-wide">
                        <span class="material-icons text-lg">search</span> <?php echo h(t('btn_search')); ?>
                    </button>
                </div>
            </form>
        </section>

        <!-- Rooms List -->
        <?php if ($room_type_id): ?>
            <div class="mb-12 text-center animate-fade-in-up">
                <a href="rooms.php"
                    class="inline-flex items-center gap-2 px-6 py-3 rounded-full border border-gray-300 bg-white text-gray-600 hover:bg-brand-dark hover:text-white hover:border-brand-dark transition-all font-serif shadow-sm">
                    <span class="material-icons text-sm">undo</span>
                    <?php echo h(t('btn_show_all_rooms') ?? 'Show All Rooms'); ?>
                </a>
            </div>
        <?php endif; ?>

        <?php if (!empty($rooms)): ?>
            <div class="space-y-20">
                <?php foreach ($rooms as $index => $room):
                    $room_name = ($current_lang === 'en' && !empty($room['name_en'])) ? $room['name_en'] : $room['name'];
                    $type_name = ($current_lang === 'en' && !empty($room['type_name_en'])) ? $room['type_name_en'] : $room['type_name'];
                    $room_desc = ($current_lang === 'en' && !empty($room['description_en'])) ? $room['description_en'] : $room['description'];
                    $img_src = !empty($room['main_image']) ? 'assets/' . h($room['main_image']) : null;

                    // Alternate layout direction for desktop
                    $is_even = $index % 2 === 0;
                    ?>

                    <article
                        class="bg-white rounded-3xl shadow-xl overflow-hidden flex flex-col md:flex-row min-h-[450px] hover:shadow-2xl transition-all duration-500 group animate-fade-in-up border border-gray-100"
                        style="animation-delay: <?php echo $index * 0.1; ?>s;">

                        <!-- Image Section -->
                        <div
                            class="md:w-3/5 relative overflow-hidden h-72 md:h-auto <?php echo $is_even ? 'md:order-1' : 'md:order-2'; ?>">
                            <?php if ($img_src): ?>
                                <img src="<?php echo $img_src; ?>" alt="<?php echo h($room_name); ?>"
                                    class="absolute inset-0 w-full h-full object-cover transition-transform duration-1000 group-hover:scale-105">
                            <?php else: ?>
                                <div class="flex items-center justify-center h-full bg-gray-100 text-gray-400 flex-col">
                                    <span class="material-icons text-7xl mb-4 opacity-30">image_not_supported</span>
                                    <span class="font-serif italic"><?php echo h(t('no_image_available')); ?></span>
                                </div>
                            <?php endif; ?>

                            <!-- Overlay Gradient -->
                            <div
                                class="absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-black/10 group-hover:bg-black/20 transition-colors duration-500">
                            </div>

                            <!-- Badges -->
                            <div class="absolute top-8 left-8 flex flex-col gap-3 items-start">
                                <span
                                    class="bg-white/95 backdrop-blur-md text-brand-dark px-4 py-1.5 text-xs font-bold tracking-widest uppercase rounded-sm shadow-lg border-l-4 border-brand-gold">
                                    <?php echo h($type_name); ?>
                                </span>
                            </div>
                        </div>

                        <!-- Content Section -->
                        <div
                            class="md:w-2/5 p-8 md:p-12 flex flex-col justify-between relative bg-white <?php echo $is_even ? 'md:order-2' : 'md:order-1'; ?>">

                            <!-- Index Number Background -->
                            <div
                                class="absolute -top-6 -right-6 md:top-4 md:right-8 p-0 text-[10rem] leading-none font-display font-bold text-gray-50 select-none pointer-events-none z-0">
                                <?php echo str_pad($index + 1, 2, '0', STR_PAD_LEFT); ?>
                            </div>

                            <div class="relative z-10">
                                <h3
                                    class="text-3xl md:text-4xl font-display font-bold text-brand-dark mb-6 leading-tight group-hover:text-brand-gold transition-colors">
                                    <a href="room_detail.php?id=<?php echo h($room['id']); ?>"
                                        class="hover:underline decoration-brand-gold/30 underline-offset-8 decoration-1">
                                        <?php echo h($room_name); ?>
                                    </a>
                                </h3>

                                <div class="flex flex-wrap gap-4 mb-8 text-sm text-gray-600">
                                    <span
                                        class="flex items-center gap-2 bg-gray-50 px-4 py-2 rounded-full border border-gray-100 shadow-sm">
                                        <i class="material-icons text-brand-gold text-lg">person</i>
                                        <?php echo h(t('room_max_capacity', $room['capacity'])); ?>
                                    </span>
                                </div>

                                <p
                                    class="text-gray-600 font-serif leading-relaxed line-clamp-4 md:line-clamp-5 mb-8 text-justify">
                                    <?php echo h($room_desc); ?>
                                </p>
                            </div>

                            <div
                                class="mt-auto pt-6 border-t border-gray-100 flex flex-col sm:flex-row items-end sm:items-center justify-between gap-6 relative z-10">
                                <div>
                                    <p class="text-xs text-gray-400 uppercase tracking-wider mb-1 font-bold">
                                        <?php echo h(t('room_price_per_night', '')); ?></p>
                                    <div class="flex items-baseline gap-1">
                                        <span class="text-4xl font-bold font-display text-brand-red">
                                            ¥<?php echo number_format($room['price']); ?>
                                        </span>
                                        <span class="text-sm text-gray-400 font-serif"><?php echo h(t('text_from') ?? '~'); ?> /
                                            <?php echo h(t('text_night') ?? 'night'); ?></span>
                                    </div>
                                </div>

                                <a href="room_detail.php?id=<?php echo h($room['id']); ?>"
                                    class="w-full sm:w-auto btn-outline hover:bg-brand-dark hover:text-white hover:border-brand-dark border-brand-gold text-brand-dark transition-all duration-300 flex items-center justify-center gap-2 px-8 py-3 group-hover:shadow-lg">
                                    <?php echo h(t('btn_view_details')); ?> <span
                                        class="material-icons text-sm group-hover:translate-x-1 transition-transform">arrow_forward</span>
                                </a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div
                class="text-center py-32 bg-white/80 backdrop-blur-md rounded-3xl shadow-xl border border-dashed border-gray-300 animate-fade-in-up">
                <span class="material-icons text-7xl text-gray-300 mb-6 block">search_off</span>
                <h3 class="text-2xl font-bold text-gray-600 mb-2"><?php echo h(t('search_results_none')); ?></h3>
                <p class="text-gray-500 font-serif">
                    <?php echo h(t('rooms_none_available') ?? 'Please try different dates or criteria.'); ?></p>
            </div>
        <?php endif; ?>

    </div>
</div>

<script>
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