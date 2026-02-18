<!DOCTYPE html>
<html lang="<?php echo h($current_lang ?? 'ja'); ?>">
<script>
    // FOUC防止：ページ読み込み前にダークモード設定を適用
    (function () {
        var theme = localStorage.getItem('admin-theme');
        if (theme === 'dark' || (!theme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.add('light');
        }
    })();
</script>

<head>
    <meta charset="utf-8" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport" />
    <title><?php echo h(t('admin_dashboard_title')); ?> - <?php echo h(t('site_title')); ?></title>
    <link rel="manifest" href="manifest.json">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="apple-touch-icon" href="https://placehold.co/192x192/0f4c81/ffffff?text=M">

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com" rel="preconnect" />
    <link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect" />
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;700;800&amp;display=swap"
        rel="stylesheet" />
    <!-- Material Symbols -->
    <link
        href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap"
        rel="stylesheet" />
    <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet" />

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
    <!-- Theme Configuration -->
    <script>
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    colors: {
                        "primary": "#137fec",
                        "primary-hover": "#0f6bd0",
                        "background-light": "#f6f7f8",
                        "background-dark": "#101922",
                        "sidebar-dark": "#1a232e",
                        "surface-light": "#ffffff",
                        "surface-dark": "#1a232e",
                    },
                    fontFamily: {
                        "display": ["Manrope", "sans-serif"],
                        "body": ["Manrope", "sans-serif"],
                    },
                    borderRadius: {
                        "DEFAULT": "0.25rem",
                        "lg": "0.5rem",
                        "xl": "0.75rem",
                        "2xl": "1rem",
                        "full": "9999px"
                    },
                },
            },
        }
    </script>
    <style>
        /* Custom scrollbar for sidebar */
        .sidebar-scroll::-webkit-scrollbar {
            width: 4px;
        }

        .sidebar-scroll::-webkit-scrollbar-track {
            background: #1a232e;
        }

        .sidebar-scroll::-webkit-scrollbar-thumb {
            background: #334155;
            border-radius: 2px;
        }
    </style>
</head>

<body
    class="bg-background-light dark:bg-background-dark text-slate-900 dark:text-white font-display antialiased overflow-hidden">

    <div class="flex h-screen w-full overflow-hidden">
        <!-- Sidebar -->
        <aside id="sidebar"
            class="fixed inset-y-0 left-0 transform -translate-x-full md:relative md:translate-x-0 w-64 flex flex-col bg-sidebar-dark text-white shadow-xl transition-transform duration-300 z-50 h-full flex-shrink-0">
            <!-- Sidebar Header -->
            <div class="flex items-center gap-3 px-6 py-6 border-b border-white/10">
                <div class="flex items-center justify-center w-8 h-8 rounded-lg bg-primary text-white">
                    <span class="material-symbols-outlined text-[20px]">hotel</span>
                </div>
                <h1 class="text-lg font-bold tracking-wide">GuestHost</h1>
                <button id="closeSidebar" class="md:hidden ml-auto text-slate-400 hover:text-white">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>

            <!-- User Profile -->
            <div class="px-6 py-6 border-b border-white/10">
                <div class="flex items-center gap-3">
                    <div class="relative w-10 h-10 rounded-full overflow-hidden bg-white/10 border border-white/20">
                        <img alt="Admin Profile" class="w-full h-full object-cover"
                            src="https://placehold.co/100x100/137fec/ffffff?text=A" />
                    </div>
                    <div class="flex flex-col">
                        <span
                            class="text-sm font-semibold text-white"><?php echo h($_SESSION['user']['name'] ?? 'Admin'); ?></span>
                        <span class="text-xs text-slate-400">管理者</span>
                    </div>
                </div>
            </div>

            <!-- Navigation -->
            <nav class="flex-1 overflow-y-auto px-4 py-6 space-y-1 sidebar-scroll">
                <?php
                $current_page = basename($_SERVER['PHP_SELF']);

                // Menu Definition
                $menu_items = [
                    'index.php' => ['label' => 'ダッシュボード', 'icon' => 'dashboard'],
                    'bookings.php' => ['label' => '予約管理', 'icon' => 'calendar_month'],
                    'rooms.php' => ['label' => '部屋管理', 'icon' => 'bed'],
                    'gallery.php' => ['label' => 'ギャラリー', 'icon' => 'photo_library'],
                    'users.php' => ['label' => '顧客管理', 'icon' => 'group'],
                    'settings.php' => ['label' => '設定', 'icon' => 'settings'],
                ];

                // Sub-menus or additional items (expanding original list)
                $advanced_menu = [
                    'System' => [
                        'room_types.php' => ['label' => '部屋タイプ', 'icon' => 'category'],
                        'calendar.php' => ['label' => 'カレンダー', 'icon' => 'event'],
                        'inquiries.php' => ['label' => 'お問い合わせ', 'icon' => 'contact_support'],
                        'email_templates.php' => ['label' => 'メールテンプレート', 'icon' => 'mail'],
                        'email_logs.php' => ['label' => 'メール履歴', 'icon' => 'history'],
                        'news.php' => ['label' => 'お知らせ', 'icon' => 'campaign'],
                    ]
                ];

                // Render Main Menu
                foreach ($menu_items as $url => $item) {
                    $is_active = ($current_page === $url);
                    $active_class = $is_active ? 'bg-primary text-white shadow-md shadow-primary/20' : 'text-slate-400 hover:text-white hover:bg-white/5';
                    $icon_color = $is_active ? '' : 'group-hover:text-primary';

                    echo '<a class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all group ' . $active_class . '" href="' . $url . '">';
                    echo '<span class="material-symbols-outlined text-[20px] transition-colors ' . $icon_color . '">' . $item['icon'] . '</span>';
                    echo '<span class="text-sm font-medium">' . $item['label'] . '</span>';
                    echo '</a>';
                }

                // Divider
                echo '<div class="my-4 border-t border-white/10"></div>';
                echo '<p class="px-4 text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">その他</p>';

                // Render Advanced Menu
                foreach ($advanced_menu['System'] as $url => $item) {
                    $is_active = ($current_page === $url);
                    $active_class = $is_active ? 'bg-primary text-white shadow-md shadow-primary/20' : 'text-slate-400 hover:text-white hover:bg-white/5';
                    $icon_color = $is_active ? '' : 'group-hover:text-primary';

                    echo '<a class="flex items-center gap-3 px-4 py-3 rounded-lg transition-all group ' . $active_class . '" href="' . $url . '">';
                    echo '<span class="material-symbols-outlined text-[20px] transition-colors ' . $icon_color . '">' . $item['icon'] . '</span>';
                    echo '<span class="text-sm font-medium">' . $item['label'] . '</span>';
                    echo '</a>';
                }
                ?>
            </nav>

            <!-- Sidebar Footer -->
            <div class="p-4 border-t border-white/10">
                <a href="../logout.php"
                    class="flex items-center justify-center w-full gap-2 px-4 py-2 text-sm text-slate-400 hover:text-white hover:bg-white/5 rounded-lg transition-all">
                    <span class="material-symbols-outlined text-[18px]">logout</span>
                    <span>ログアウト</span>
                </a>
            </div>
        </aside>

        <!-- Main Content Area -->
        <main class="flex-1 flex flex-col h-full overflow-hidden relative bg-background-light dark:bg-background-dark">

            <!-- Overlay for mobile sidebar -->
            <div id="sidebarOverlay" class="fixed inset-0 bg-black/50 z-40 hidden md:hidden glass"></div>

            <!-- Top Header -->
            <header
                class="h-16 flex items-center justify-between px-4 md:px-8 bg-white dark:bg-surface-dark border-b border-slate-200 dark:border-slate-800 shrink-0">
                <div class="flex items-center gap-4">
                    <button id="mobileMenuBtn"
                        class="md:hidden p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700 rounded-lg">
                        <span class="material-symbols-outlined">menu</span>
                    </button>
                    <h2 class="text-xl font-bold text-slate-800 dark:text-white">
                        <?php
                        // Simple logic to get page title
                        $titles = [
                            'index.php' => 'ダッシュボード',
                            'bookings.php' => '予約管理',
                            'rooms.php' => '部屋管理',
                            'settings.php' => '設定',
                            'users.php' => '顧客管理',
                            'news.php' => 'お知らせ管理',
                            'email_templates.php' => 'メールテンプレート',
                            'calendar.php' => 'カレンダー',
                            'inquiries.php' => 'お問い合わせ管理',
                            'inquiry_detail.php' => 'お問い合わせ詳細',
                            'user_detail.php' => '顧客詳細',
                            'edit_booking.php' => '予約編集',
                            'add_booking.php' => '予約追加',
                            'edit_room.php' => '部屋編集',
                            'room_types.php' => '部屋タイプ管理',
                            'seasonal_rates.php' => 'シーズン料金管理',
                            'email_logs.php' => 'メール送信履歴',
                            'email_log_detail.php' => 'メール詳細',
                            'edit_news.php' => 'お知らせ編集',
                            'edit_room_type.php' => '部屋タイプ編集',
                            'gallery.php' => 'ギャラリー管理'
                        ];
                        echo $titles[$current_page] ?? '管理画面';
                        ?>
                    </h2>
                </div>

                <div class="flex items-center gap-4">
                    <a href="../index.php" target="_blank"
                        class="hidden md:flex items-center gap-2 text-sm font-medium text-slate-500 hover:text-primary transition-colors">
                        <span class="material-symbols-outlined text-[20px]">visibility</span>
                        サイトを表示
                    </a>
                    <!-- ダークモード切替トグル -->
                    <button id="darkModeToggle" onclick="toggleDarkMode()"
                        class="p-2 rounded-full text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700 transition-all duration-300"
                        title="ダークモード切替">
                        <span class="material-symbols-outlined dark-icon" style="display:none;">light_mode</span>
                        <span class="material-symbols-outlined light-icon">dark_mode</span>
                    </button>
                    <button class="p-2 rounded-full text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-700 relative">
                        <span class="material-symbols-outlined">notifications</span>
                    </button>
                </div>
            </header>

            <!-- Scrollable Content -->
            <div class="flex-1 overflow-y-auto p-4 md:p-8 scroll-smooth">
                <div class="max-w-7xl mx-auto space-y-8">