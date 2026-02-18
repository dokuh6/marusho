<?php
require_once 'includes/header.php';
$csrf_token = generate_csrf_token();
?>

<div class="min-h-[70vh] flex items-center justify-center bg-brand-bg py-12 px-4 relative">
    <div class="texture-overlay"></div>

    <div class="max-w-md w-full bg-white rounded-xl shadow-2xl p-8 border border-gray-100 relative z-10">
        <div class="text-center mb-8">
            <h2 class="text-2xl font-display font-bold text-brand-dark mb-2">
                <?php echo h(t('check_booking_title') ?? 'Check Booking'); ?>
            </h2>
            <p class="text-gray-500 font-serif text-sm">
                <?php echo h(t('check_booking_desc') ?? 'Enter your booking number and email to retrieve your reservation.'); ?>
            </p>
        </div>

        <form action="confirm.php" method="GET" class="space-y-6">
            <div>
                <label for="booking_number" class="block text-sm font-bold text-gray-700 mb-1">
                    <?php echo h(t('booking_number') ?? 'Booking Number'); ?> <span
                        class="text-xs font-normal text-gray-400">(e.g. 20240101-ABC1)</span>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                        <span class="material-icons text-lg">receipt_long</span>
                    </span>
                    <input type="text" id="booking_number" name="booking_number" required class="input-field pl-10"
                        placeholder="YYYYMMDD-XXXX">
                </div>
            </div>

            <div>
                <label for="guest_email" class="block text-sm font-bold text-gray-700 mb-1">
                    <?php echo h(t('form_email')); ?>
                </label>
                <div class="relative">
                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                        <span class="material-icons text-lg">email</span>
                    </span>
                    <input type="email" id="guest_email" name="guest_email" required class="input-field pl-10"
                        placeholder="your@email.com">
                </div>
            </div>

            <button type="submit" class="w-full btn-primary justify-center shadow-lg">
                <span class="material-icons">search</span>
                <?php echo h(t('btn_check_booking') ?? 'Find Booking'); ?>
            </button>
        </form>

        <div class="mt-8 text-center bg-gray-50 p-4 -mx-8 -mb-8 rounded-b-xl border-t border-gray-100">
            <a href="login.php"
                class="text-sm text-gray-500 hover:text-brand-dark transition-colors flex items-center justify-center gap-1">
                <span class="material-icons text-sm">login</span>
                <?php echo h(t('check_booking_login_link') ?? 'Sign in to view all bookings'); ?>
            </a>
        </div>
    </div>
</div>

<?php require_once 'includes/footer.php'; ?>