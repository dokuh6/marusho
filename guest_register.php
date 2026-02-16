<?php
require_once 'includes/init.php';

$booking_token = filter_input(INPUT_GET, 'token');
$errors = [];
$success_message = '';

if (!$booking_token) {
    header('Location: index.php');
    exit;
}

// 予約情報の取得
$stmt = $dbh->prepare("SELECT * FROM bookings WHERE booking_token = :token");
$stmt->execute([':token' => $booking_token]);
$booking = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$booking) {
    header('Location: index.php');
    exit;
}

if ($booking['status'] === 'cancelled') {
    $errors[] = t('error_invalid_request') . " (Booking Cancelled)";
}

// フォーム送信処理
if ($_SERVER['REQUEST_METHOD'] === 'POST' && empty($errors)) {
    validate_csrf_token();

    try {
        $dbh->beginTransaction();

        $stmt_del = $dbh->prepare("DELETE FROM booking_guests WHERE booking_id = :id");
        $stmt_del->execute([':id' => $booking['id']]);

        $guests = $_POST['guests'] ?? [];

        $stmt_ins = $dbh->prepare("INSERT INTO booking_guests 
            (booking_id, name, address, occupation, nationality, passport_number) 
            VALUES (:booking_id, :name, :address, :occupation, :nationality, :passport_number)");

        $count = 0;
        foreach ($guests as $guest) {
            if (empty($guest['name'])) {
                continue;
            }

            if (empty($guest['address']) || empty($guest['occupation'])) {
                throw new Exception(t('admin_input_error') . " (Guest " . ($count + 1) . ")");
            }

            $stmt_ins->execute([
                ':booking_id' => $booking['id'],
                ':name' => $guest['name'],
                ':address' => $guest['address'],
                ':occupation' => $guest['occupation'],
                ':nationality' => $guest['nationality'] ?? null,
                ':passport_number' => $guest['passport_number'] ?? null
            ]);
            $count++;
        }

        $dbh->commit();
        $success_message = t('guest_registry_saved');

    } catch (Exception $e) {
        $dbh->rollBack();
        $errors[] = t('error_db') . ": " . $e->getMessage();
    }
}

// 既存の名簿データを取得
$stmt_guests = $dbh->prepare("SELECT * FROM booking_guests WHERE booking_id = :id");
$stmt_guests->execute([':id' => $booking['id']]);
$current_guests = $stmt_guests->fetchAll(PDO::FETCH_ASSOC);

if (empty($current_guests)) {
    $total_guests = $booking['num_guests'] + $booking['num_children'];
    if ($total_guests < 1)
        $total_guests = 1;
    $guest_data = array_fill(0, $total_guests, [
        'name' => '',
        'address' => '',
        'occupation' => '',
        'nationality' => '',
        'passport_number' => ''
    ]);
} else {
    $guest_data = $current_guests;
}

require_once 'includes/header.php';
$csrf_token = generate_csrf_token();
?>

<div class="relative min-h-screen bg-brand-bg pb-24">
    <div class="texture-overlay"></div>

    <!-- Header -->
    <div class="pt-12 pb-8 bg-brand-dark/5 relative z-10 px-4">
        <div class="max-w-3xl mx-auto text-center">
            <span class="material-icons text-4xl text-brand-gold mb-2">assignment_ind</span>
            <h1 class="text-3xl font-display font-bold text-brand-dark mb-2">
                <?php echo h(t('guest_registry_title')); ?>
            </h1>
            <p class="text-gray-600 dark:text-gray-300 text-sm">
                <?php echo h(t('guest_registry_desc')); ?>
            </p>
        </div>
    </div>

    <div class="max-w-3xl mx-auto px-4 relative z-10 mt-8">

        <?php if ($success_message): ?>
            <!-- Success Message -->
            <div class="card-glass p-8 text-center animate-fade-in-up">
                <div class="w-20 h-20 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-6 shadow-inner">
                    <span class="material-icons text-4xl text-green-600 animate-bounce-slow">check_circle</span>
                </div>
                <h2 class="text-2xl font-bold text-brand-dark mb-4">
                    <?php echo h($success_message); ?>
                </h2>
                <div class="flex justify-center gap-4">
                    <a href="confirm.php?token=<?php echo h($booking_token); ?>" class="btn-primary">
                        <?php echo h(t('btn_back_to_confirm')); ?>
                    </a>
                </div>
            </div>
        <?php else: ?>

            <?php if (!empty($errors)): ?>
                <div
                    class="mb-6 p-4 rounded-lg bg-red-50 text-brand-red border border-red-200 flex items-start gap-3 animate-fade-in-up">
                    <span class="material-icons mt-0.5">error</span>
                    <ul class="list-disc list-inside text-sm">
                        <?php foreach ($errors as $e): ?>
                            <li><?php echo h($e); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" id="guest-form" class="space-y-8 animate-fade-in-up">
                <input type="hidden" name="csrf_token" value="<?php echo h($csrf_token); ?>">

                <!-- Booking Summary Card -->
                <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 flex flex-wrap gap-6 text-sm">
                    <div class="flex-1 min-w-[140px]">
                        <span
                            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-1"><?php echo h(t('booking_number')); ?></span>
                        <span
                            class="font-mono font-bold text-brand-dark text-lg"><?php echo h($booking['booking_number'] ?: $booking['id']); ?></span>
                    </div>
                    <div class="flex-1 min-w-[140px]">
                        <span
                            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-1"><?php echo h(t('form_name')); ?></span>
                        <span class="font-bold text-gray-700"><?php echo h($booking['guest_name']); ?></span>
                    </div>
                    <div class="flex-1 min-w-[140px]">
                        <span
                            class="block text-xs font-bold text-gray-400 uppercase tracking-wider mb-1"><?php echo h(t('booking_info_check_in')); ?></span>
                        <span class="font-bold text-gray-700 flex items-center gap-1">
                            <span class="material-icons text-sm text-brand-gold">event</span>
                            <?php echo h($booking['check_in_date']); ?>
                        </span>
                    </div>
                </div>

                <div id="guests-container" class="space-y-6">
                    <?php foreach ($guest_data as $index => $guest): ?>
                        <div class="guest-row bg-white rounded-xl shadow-md border border-gray-100 overflow-hidden relative group transition-all hover:shadow-lg"
                            data-index="<?php echo $index; ?>">
                            <!-- Row Header -->
                            <div class="bg-gray-50 px-6 py-3 border-b border-gray-100 flex justify-between items-center">
                                <h3 class="font-bold text-gray-700 text-sm flex items-center gap-2">
                                    <span
                                        class="bg-brand-dark text-white text-xs rounded-full w-6 h-6 flex items-center justify-center font-mono row-number">
                                        <?php echo $index + 1; ?>
                                    </span>
                                    <span class="row-label text-brand-dark">
                                        <?php echo ($index === 0) ? h(t('guest_main')) : h(t('guest_sub')); ?>
                                    </span>
                                </h3>
                                <div class="flex items-center gap-2">
                                    <?php if ($index === 0): ?>
                                        <button type="button" onclick="copyBookerInfo(this)"
                                            class="text-xs flex items-center gap-1 text-primary hover:text-primary-dark transition font-semibold px-2 py-1 rounded hover:bg-primary/5">
                                            <span class="material-icons text-sm">content_copy</span>
                                            <?php echo h(t('btn_copy_booker')); ?>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" onclick="removeGuestRow(this)"
                                            class="text-gray-400 hover:text-brand-red p-1 transition-colors"
                                            title="<?php echo h(t('btn_remove')); ?>">
                                            <span class="material-icons">close</span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Row Body -->
                            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Name -->
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">
                                        <?php echo h(t('col_name')); ?> <span class="text-brand-red">*</span>
                                    </label>
                                    <input type="text" name="guests[<?php echo $index; ?>][name]"
                                        value="<?php echo h($guest['name']); ?>" required class="input-field"
                                        placeholder="ex. Taro Yamada">
                                </div>

                                <!-- Address -->
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">
                                        <?php echo h(t('col_address')); ?> <span class="text-brand-red">*</span>
                                    </label>
                                    <input type="text" name="guests[<?php echo $index; ?>][address]"
                                        value="<?php echo h($guest['address']); ?>" required class="input-field"
                                        placeholder="ex. 1-2-3 Shinjuku, Tokyo">
                                </div>

                                <!-- Occupation -->
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">
                                        <?php echo h(t('col_occupation')); ?> <span class="text-brand-red">*</span>
                                    </label>
                                    <input type="text" name="guests[<?php echo $index; ?>][occupation]"
                                        value="<?php echo h($guest['occupation']); ?>" required class="input-field"
                                        placeholder="ex. Office Worker">
                                </div>

                                <!-- Nationality -->
                                <div>
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">
                                        <?php echo h(t('col_nationality')); ?>
                                        <span class="font-normal text-gray-400 text-[10px] ml-1">(Required for
                                            non-residents)</span>
                                    </label>
                                    <input type="text" name="guests[<?php echo $index; ?>][nationality]"
                                        value="<?php echo h($guest['nationality'] ?? ''); ?>" class="input-field"
                                        placeholder="ex. Japan">
                                </div>

                                <!-- Passport Number -->
                                <div class="md:col-span-2">
                                    <label class="block text-xs font-bold text-gray-500 uppercase mb-1">
                                        <?php echo h(t('col_passport')); ?>
                                        <span class="font-normal text-gray-400 text-[10px] ml-1">(Required for
                                            non-residents)</span>
                                    </label>
                                    <input type="text" name="guests[<?php echo $index; ?>][passport_number]"
                                        value="<?php echo h($guest['passport_number'] ?? ''); ?>" class="input-field"
                                        placeholder="">
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Add Button -->
                <div class="flex justify-center pt-2">
                    <button type="button" onclick="addGuestRow()"
                        class="btn-outline flex items-center gap-2 py-3 border-dashed border-2 hover:border-solid">
                        <span class="material-icons">add_circle</span>
                        <?php echo h(t('btn_add_guest')); ?>
                    </button>
                </div>

                <!-- Submit Area -->
                <div
                    class="sticky bottom-4 z-40 bg-white/90 backdrop-blur-md p-4 rounded-xl shadow-2xl border border-gray-200 flex flex-col items-center gap-2 mt-8">
                    <button type="submit"
                        class="w-full sm:w-auto btn-primary py-4 px-12 text-lg shadow-xl flex items-center justify-center gap-2">
                        <span class="material-icons">save</span>
                        <?php echo h(t('guest_registry_submit')); ?>
                    </button>
                    <p class="text-xs text-gray-400 text-center">
                        <?php echo h(t('guest_registry_privacy_notice')); ?>
                    </p>
                </div>

            </form>
        <?php endif; ?>
    </div>
</div>

<!-- Template -->
<template id="guest-row-template">
    <div class="guest-row bg-white rounded-xl shadow-md border border-gray-100 overflow-hidden relative group transition-all hover:shadow-lg animate-fade-in-up"
        data-index="">
        <div class="bg-gray-50 px-6 py-3 border-b border-gray-100 flex justify-between items-center">
            <h3 class="font-bold text-gray-700 text-sm flex items-center gap-2">
                <span
                    class="bg-gray-400 text-white text-xs rounded-full w-6 h-6 flex items-center justify-center font-mono row-number"></span>
                <span class="row-label text-gray-600"><?php echo h(t('guest_sub')); ?></span>
            </h3>
            <button type="button" onclick="removeGuestRow(this)"
                class="text-gray-400 hover:text-brand-red p-1 transition-colors">
                <span class="material-icons">close</span>
            </button>
        </div>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('col_name')); ?>
                    <span class="text-brand-red">*</span></label>
                <input type="text" name="" required class="input-name input-field" placeholder="ex. Jiro Yamada">
            </div>
            <div class="md:col-span-2">
                <label class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('col_address')); ?>
                    <span class="text-brand-red">*</span></label>
                <input type="text" name="" required class="input-address input-field"
                    placeholder="ex. 1-2-3 Shinjuku, Tokyo">
            </div>
            <div>
                <label
                    class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('col_occupation')); ?>
                    <span class="text-brand-red">*</span></label>
                <input type="text" name="" required class="input-occupation input-field" placeholder="ex. Student">
            </div>
            <div>
                <label
                    class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('col_nationality')); ?></label>
                <input type="text" name="" class="input-nationality input-field" placeholder="ex. Japan">
            </div>
            <div class="md:col-span-2">
                <label
                    class="block text-xs font-bold text-gray-500 uppercase mb-1"><?php echo h(t('col_passport')); ?></label>
                <input type="text" name="" class="input-passport input-field">
            </div>
        </div>
    </div>
</template>

<script>
    const BOOKER_NAME = <?php echo json_encode($booking['guest_name']); ?>;

    function addGuestRow() {
        const container = document.getElementById('guests-container');
        const template = document.getElementById('guest-row-template');
        const count = container.querySelectorAll('.guest-row').length;

        const clone = template.content.cloneNode(true);
        const row = clone.querySelector('.guest-row');
        row.dataset.index = count;

        row.querySelector('.row-number').textContent = count + 1;
        row.querySelector('.input-name').name = `guests[${count}][name]`;
        row.querySelector('.input-address').name = `guests[${count}][address]`;
        row.querySelector('.input-occupation').name = `guests[${count}][occupation]`;
        row.querySelector('.input-nationality').name = `guests[${count}][nationality]`;
        row.querySelector('.input-passport').name = `guests[${count}][passport_number]`;

        container.appendChild(clone);
    }

    function removeGuestRow(btn) {
        if (!confirm('<?php echo h(t('confirm_delete')); ?>')) return;
        const row = btn.closest('.guest-row');
        row.remove();
        reindexRows();
    }

    function reindexRows() {
        const container = document.getElementById('guests-container');
        const rows = container.querySelectorAll('.guest-row');
        rows.forEach((row, index) => {
            row.dataset.index = index;
            const numBadge = row.querySelector('.row-number');
            if (numBadge) numBadge.textContent = index + 1;

            const label = row.querySelector('.row-label');
            if (label) label.textContent = (index === 0) ? '<?php echo h(t('guest_main')); ?>' : '<?php echo h(t('guest_sub')); ?>';

            const inputs = row.querySelectorAll('input');
            inputs.forEach(input => {
                const name = input.getAttribute('name');
                if (name) input.setAttribute('name', name.replace(/guests\[\d+\]/, `guests[${index}]`));
            });
        });
    }

    function copyBookerInfo(btn) {
        const row = btn.closest('.guest-row');
        const nameInput = row.querySelector('input[name*="[name]"]');
        if (nameInput) {
            nameInput.value = BOOKER_NAME;
            nameInput.classList.add('bg-green-50');
            setTimeout(() => nameInput.classList.remove('bg-green-50'), 500);
        }
    }
</script>

<?php require_once 'includes/footer.php'; ?>