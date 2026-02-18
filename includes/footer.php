</main>

<!-- Desktop Footer -->
<footer class="bg-brand-dark text-gray-400 py-8 px-4 mt-auto hidden md:block relative overflow-hidden">
    <!-- Washi texture overlay -->
    <div class="absolute inset-0 opacity-5 pointer-events-none"
        style="background-image: url('https://www.transparenttextures.com/patterns/washi.png');"></div>

    <div class="max-w-7xl mx-auto relative z-10">
        <div class="flex justify-between items-center gap-8">
            <!-- Brand -->
            <div class="flex items-center gap-4">
                <div class="flex items-center gap-3">
                    <span class="material-icons text-brand-red text-3xl">holiday_village</span>
                    <div>
                        <h3 class="text-white font-bold text-lg font-display tracking-widest">
                            <?php echo h(t('site_title')); ?>
                        </h3>
                        <span class="text-xs text-brand-gold tracking-[0.2em] uppercase">Guesthouse Marusho</span>
                    </div>
                </div>
                <span class="text-gray-600 mx-4">|</span>
                <div class="text-sm font-serif text-gray-400 flex items-center gap-4">
                    <span class="flex items-center gap-1">
                        <span class="material-icons text-xs text-brand-gold">phone</span>
                        090-8860-9417
                    </span>
                    <span class="flex items-center gap-1">
                        <span class="material-icons text-xs text-brand-gold">email</span>
                        horime.com@gmail.com
                    </span>
                </div>
            </div>

            <!-- Navigation Links -->
            <nav class="flex gap-6 text-sm font-serif items-center">
                <a href="<?php echo $root_path; ?>index.php"
                    class="hover:text-brand-gold transition-colors"><?php echo h(t('nav_home')); ?></a>
                <a href="<?php echo $root_path; ?>rooms.php"
                    class="hover:text-brand-gold transition-colors"><?php echo h(t('nav_rooms')); ?></a>
                <a href="<?php echo $root_path; ?>gallery.php"
                    class="hover:text-brand-gold transition-colors"><?php echo h(t('gallery_title') ?? 'ギャラリー'); ?></a>
                <a href="<?php echo $root_path; ?>contact.php"
                    class="hover:text-brand-gold transition-colors"><?php echo h(t('contact_title') ?? 'お問い合わせ'); ?></a>
                <a href="<?php echo $root_path; ?>login.php"
                    class="hover:text-brand-gold transition-colors"><?php echo h(t('nav_login')); ?></a>
            </nav>

            <!-- Social -->
            <?php
            // site_settingsからSNS URLを取得
            $instagram_url_footer = '';
            try {
                $stmt_sns = $dbh->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('instagram_url')");
                $stmt_sns->execute();
                while ($row_sns = $stmt_sns->fetch(PDO::FETCH_ASSOC)) {
                    if ($row_sns['setting_key'] === 'instagram_url')
                        $instagram_url_footer = $row_sns['setting_value'] ?? '';
                }
            } catch (Exception $e) {
            }
            ?>
            <div class="flex gap-2">
                <?php if (!empty($instagram_url_footer)): ?>
                    <a href="<?php echo h($instagram_url_footer); ?>" target="_blank" rel="noopener noreferrer"
                        class="w-8 h-8 rounded-full bg-white/10 flex items-center justify-center hover:bg-gradient-to-tr hover:from-[#f09433] hover:via-[#e6683c] hover:to-[#bc1888] hover:text-white transition-all text-sm"
                        title="Instagram">
                        <i class="material-icons text-sm">camera_alt</i>
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <div
            class="mt-6 pt-4 border-t border-gray-700/50 text-xs font-serif text-gray-500 flex justify-between items-center">
            <span>&copy; 2024 <?php echo h(t('site_title')); ?>. All Rights Reserved.</span>
            <div class="flex gap-4">
                <a href="#" class="hover:text-white transition-colors">利用規約</a>
                <a href="#" class="hover:text-white transition-colors">プライバシーポリシー</a>
            </div>
        </div>
    </div>
</footer>

<!-- Mobile Bottom Navigation (Fixed) -->
<nav
    class="md:hidden fixed bottom-0 left-0 w-full bg-white dark:bg-brand-dark border-t border-gray-200 dark:border-gray-800 z-50 shadow-[0_-4px_6px_-1px_rgba(0,0,0,0.1)] pb-safe">
    <div class="grid grid-cols-5 h-16">
        <a href="<?php echo $root_path; ?>rooms.php"
            class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'rooms.php' ? 'text-brand-red' : ''; ?>">
            <span class="material-icons mb-1 text-2xl">hotel</span>
            <span class="font-serif"><?php echo h(t('nav_rooms')); ?></span>
        </a>
        <a href="<?php echo $root_path; ?>check_booking.php"
            class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'check_booking.php' ? 'text-brand-red' : ''; ?>">
            <span class="material-icons mb-1 text-2xl">event_note</span>
            <span class="font-serif"><?php echo h(t('nav_check_booking')); ?></span>
        </a>
        <a href="<?php echo $root_path; ?>gallery.php"
            class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'gallery.php' ? 'text-brand-red' : ''; ?>">
            <span class="material-icons mb-1 text-2xl">photo_library</span>
            <span class="font-serif"><?php echo h(t('gallery_title') ?? 'ギャラリー'); ?></span>
        </a>
        <a href="<?php echo $root_path; ?>contact.php"
            class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'contact.php' ? 'text-brand-red' : ''; ?>">
            <span class="material-icons mb-1 text-2xl">mail</span>
            <span class="font-serif"><?php echo h(t('contact_title') ?? '問合せ'); ?></span>
        </a>
        <?php if (isset($_SESSION['user'])): ?>
            <a href="<?php echo $root_path; ?>mypage.php"
                class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'mypage.php' ? 'text-brand-red' : ''; ?>">
                <span class="material-icons mb-1 text-2xl">person</span>
                <span class="font-serif"><?php echo h(t('nav_mypage')); ?></span>
            </a>
        <?php else: ?>
            <a href="<?php echo $root_path; ?>login.php"
                class="flex flex-col items-center justify-center text-[10px] text-gray-500 dark:text-gray-400 hover:text-brand-red <?php echo basename($_SERVER['PHP_SELF']) == 'login.php' ? 'text-brand-red' : ''; ?>">
                <span class="material-icons mb-1 text-2xl">login</span>
                <span class="font-serif"><?php echo h(t('nav_login')); ?></span>
            </a>
        <?php endif; ?>
    </div>
</nav>
<style>
    /* Safe area padding for iPhone X+ */
    .pb-safe {
        padding-bottom: env(safe-area-inset-bottom);
    }
</style>
</body>

</html>