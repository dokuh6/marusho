</div>
</div>
</main>
</div>

<!-- Dark Mode Toggle Script -->
<script>
    function toggleDarkMode() {
        var html = document.documentElement;
        var isDark = html.classList.contains('dark');

        if (isDark) {
            html.classList.remove('dark');
            html.classList.add('light');
            localStorage.setItem('admin-theme', 'light');
        } else {
            html.classList.remove('light');
            html.classList.add('dark');
            localStorage.setItem('admin-theme', 'dark');
        }
        updateDarkModeIcons();
    }

    function updateDarkModeIcons() {
        var isDark = document.documentElement.classList.contains('dark');
        var darkIcons = document.querySelectorAll('.dark-icon');
        var lightIcons = document.querySelectorAll('.light-icon');
        darkIcons.forEach(function (el) { el.style.display = isDark ? 'inline' : 'none'; });
        lightIcons.forEach(function (el) { el.style.display = isDark ? 'none' : 'inline'; });
    }

    // ページ読み込み時にアイコンを初期化
    document.addEventListener('DOMContentLoaded', updateDarkModeIcons);
</script>

<!-- Mobile Sidebar Script -->
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const sidebar = document.getElementById('sidebar');
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const closeSidebarBtn = document.getElementById('closeSidebar');
        const overlay = document.getElementById('sidebarOverlay');

        function toggleSidebar() {
            // Toggle the transform class
            sidebar.classList.toggle('-translate-x-full');

            // Toggle overlay
            if (overlay) {
                overlay.classList.toggle('hidden');
            }
        }

        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', toggleSidebar);
        }

        if (closeSidebarBtn) {
            closeSidebarBtn.addEventListener('click', toggleSidebar);
        }

        if (overlay) {
            overlay.addEventListener('click', toggleSidebar);
        }
    });
</script>

<!-- Notification Script (Existing) -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Notification Logic
        if ("Notification" in window) {
            if (Notification.permission !== "granted" && Notification.permission !== "denied") {
                Notification.requestPermission();
            }
        }

        let lastBookingId = null;

        function checkNewBookings() {
            fetch('api/check_new_booking.php')
                .then(response => response.json())
                .then(data => {
                    if (data.latest_id) {
                        if (lastBookingId === null) {
                            lastBookingId = data.latest_id; // Initial load
                        } else if (data.latest_id > lastBookingId) {
                            // New booking found
                            lastBookingId = data.latest_id;
                            if (Notification.permission === "granted") {
                                new Notification("<?php echo h(t('admin_new_booking') ?? 'New Booking'); ?>", {
                                    body: "<?php echo h(t('admin_new_booking_body', '') ?? 'New booking from: '); ?>" + data.guest_name,
                                    icon: "https://placehold.co/192x192/0f4c81/ffffff?text=M"
                                });
                            } else {
                                // Fallback: visual alert
                                // alert("New Booking: " + data.guest_name);
                                console.log("New Booking: " + data.guest_name);
                            }
                        }
                    }
                })
                .catch(err => console.error(err));
        }

        // Poll every 60 seconds
        setInterval(checkNewBookings, 60000);
        // Initial check
        checkNewBookings();
    });
</script>

<!-- Service Worker Script (Existing) -->
<script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('sw.js')
            .then(reg => console.log('Service Worker Registered'))
            .catch(err => console.log('Service Worker Error', err));
    }
</script>

</body>

</html>