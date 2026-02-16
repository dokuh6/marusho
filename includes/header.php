<?php
// Central initialization (handles session, DB, language)
require_once __DIR__ . '/init.php';

// Security Headers are now handled in init.php

// Default root path if not set
if (!isset($root_path)) {
  $root_path = '';
}

// ヒーローセクションがあるページかどうかを判定
// これらのページは背景が暗いため、ヘッダーは初期状態で白文字
$current_page = basename($_SERVER['PHP_SELF'] ?? '');
$hero_pages = ['index.php', 'rooms.php'];
$has_hero = in_array($current_page, $hero_pages);
?>
<!DOCTYPE html>
<html lang="<?php echo h($current_lang); ?>">

<head>
  <meta charset="utf-8" />
  <meta content="width=device-width, initial-scale=1.0" name="viewport" />
  <?php
  // SEO: ページごとのメタ情報設定
  $site_name = t('site_title');
  $default_description = t('seo_description') ?? '岐阜県美濃市のゲストハウスマル正。清流長良川を眼下に望む宿泊施設です。';
  $page_title = isset($page_meta_title) ? $page_meta_title . ' | ' . $site_name : $site_name;
  $page_description = isset($page_meta_description) ? $page_meta_description : $default_description;
  $page_keywords = isset($page_meta_keywords) ? $page_meta_keywords : (t('seo_keywords') ?? '');
  $base_url = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
  $current_url = $base_url . ($_SERVER['REQUEST_URI'] ?? '/');
  $og_image = isset($page_og_image) ? $page_og_image : $base_url . '/assets/images/og-image.jpg';
  ?>
  <title><?php echo h($page_title); ?></title>
  <meta name="description" content="<?php echo h($page_description); ?>">
  <?php if ($page_keywords): ?>
    <meta name="keywords" content="<?php echo h($page_keywords); ?>">
  <?php endif; ?>
  <link rel="canonical" href="<?php echo h($current_url); ?>">

  <!-- OGP (Open Graph Protocol) -->
  <meta property="og:title" content="<?php echo h($page_title); ?>">
  <meta property="og:description" content="<?php echo h($page_description); ?>">
  <meta property="og:type" content="<?php echo ($current_page === 'index.php') ? 'website' : 'article'; ?>">
  <meta property="og:url" content="<?php echo h($current_url); ?>">
  <meta property="og:image" content="<?php echo h($og_image); ?>">
  <meta property="og:site_name" content="<?php echo h($site_name); ?>">
  <meta property="og:locale" content="<?php echo ($current_lang === 'en') ? 'en_US' : 'ja_JP'; ?>">

  <!-- Twitter Card -->
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?php echo h($page_title); ?>">
  <meta name="twitter:description" content="<?php echo h($page_description); ?>">
  <meta name="twitter:image" content="<?php echo h($og_image); ?>">

  <?php
  // GA4トラッキング（site_settingsから取得）
  $ga4_tracking_id = '';
  try {
    $stmt_ga4 = $dbh->prepare("SELECT setting_value FROM site_settings WHERE setting_key = 'ga4_tracking_id'");
    $stmt_ga4->execute();
    $ga4_tracking_id = $stmt_ga4->fetchColumn() ?: '';
  } catch (Exception $e) {
    // GA4設定が取得できない場合は無視
  }
  if (!empty($ga4_tracking_id) && preg_match('/^G-[A-Z0-9]+$/', $ga4_tracking_id)):
    ?>
    <!-- Google Analytics 4 -->
    <script async src="https://www.googletagmanager.com/gtag/js?id=<?php echo h($ga4_tracking_id); ?>"></script>
    <script>
      window.dataLayer = window.dataLayer || [];
      function gtag() { dataLayer.push(arguments); }
      gtag('js', new Date());
      gtag('config', '<?php echo h($ga4_tracking_id); ?>');
    </script>
  <?php endif; ?>

  <script src="https://cdn.tailwindcss.com?plugins=forms,typography,aspect-ratio"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link
    href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@300;400;500;700&family=Noto+Serif+JP:wght@400;600&family=Shippori+Mincho:wght@400;600&display=swap"
    rel="stylesheet">
  <link href="https://fonts.googleapis.com/icon?family=Material+Icons" rel="stylesheet" />
  <link href="<?php echo $root_path; ?>assets/css/style.css" rel="stylesheet" />
  <script>
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            brand: {
              dark: "#1a1c20",
              gold: "#c5a059",
              red: "#b93a32",
              bg: "#f9f8f6",
              accent: "#2d3436",
            },
            primary: "#1a1c20",   // Mapping old primary to new brand-dark for compatibility
            secondary: "#c5a059", // Mapping old secondary to brand-gold
            "surface-light": "#ffffff",
            "surface-dark": "#2d3436",
          },
          fontFamily: {
            sans: ['"Noto Sans JP"', "sans-serif"],
            serif: ['"Noto Serif JP"', "serif"],
            display: ['"Shippori Mincho"', "serif"],
          },
          backgroundImage: {
            'washi': "url('https://www.transparenttextures.com/patterns/washi.png')",
          },
          animation: {
            'fade-in-up': 'fadeInUp 1s ease-out forwards',
            'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
            'kenburns': 'kenburns 20s ease-out infinite alternate',
          },
          keyframes: {
            fadeInUp: {
              '0%': { opacity: '0', transform: 'translateY(20px)' },
              '100%': { opacity: '1', transform: 'translateY(0)' },
            },
            kenburns: {
              '0%': { transform: 'scale(1.0)' },
              '100%': { transform: 'scale(1.1) translate(-1%, -1%)' },
            }
          }
        },
      },
    };
  </script>
</head>

<body
  class="bg-background-light dark:bg-background-dark text-text-light dark:text-text-dark transition-colors duration-200 min-h-screen flex flex-col pb-20 md:pb-0">

  <!-- Top Bar Removed -->

  <!-- Main Header -->
  <header id="main-header"
    class="fixed top-0 w-full z-50 transition-all duration-500 <?php echo $has_hero ? 'bg-transparent' : 'bg-white/95 backdrop-blur-md shadow-md'; ?>"
    data-has-hero="<?php echo $has_hero ? 'true' : 'false'; ?>">
    <div class="max-w-7xl mx-auto px-4 <?php echo $has_hero ? 'h-20' : 'h-16'; ?> flex justify-between items-center">

      <!-- Logo -->
      <a href="<?php echo $root_path; ?>index.php" class="flex items-center gap-3 group">
        <div class="bg-brand-red text-white p-1 rounded shadow-lg group-hover:scale-110 transition-transform">
          <span class="material-icons text-2xl">holiday_village</span>
        </div>
        <div class="flex flex-col">
          <span
            class="text-xl md:text-2xl font-bold tracking-widest font-display <?php echo $has_hero ? 'text-white' : 'text-brand-dark'; ?> transition-colors duration-300"
            id="header-logo-text"><?php echo h(t('site_title')); ?></span>
          <span class="text-xs tracking-[0.2em] font-serif text-brand-gold uppercase">Guesthouse Marusho</span>
        </div>
      </a>

      <!-- Desktop Nav -->
      <?php $nav_text_class = $has_hero ? 'text-white' : 'text-brand-dark'; ?>
      <nav class="hidden md:flex gap-6 font-serif font-medium text-sm items-center">
        <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
          href="<?php echo $root_path; ?>index.php"><?php echo h(t('nav_home') ?? 'HOME'); ?></a>
        <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
          href="<?php echo $root_path; ?>rooms.php"><?php echo h(t('nav_rooms')); ?></a>
        <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
          href="<?php echo $root_path; ?>gallery.php"><?php echo h(t('gallery_title') ?? 'ギャラリー'); ?></a>
        <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
          href="<?php echo $root_path; ?>check_booking.php"><?php echo h(t('nav_check_booking')); ?></a>
        <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
          href="<?php echo $root_path; ?>contact.php"><?php echo h(t('contact_title') ?? 'お問い合わせ'); ?></a>

        <?php if (isset($_SESSION['user'])): ?>
          <a class="nav-link <?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors tracking-wider"
            href="<?php echo $root_path; ?>mypage.php"><?php echo h(t('nav_mypage')); ?></a>
          <!-- Logout Button -->
          <a class="bg-brand-accent/80 hover:bg-brand-gold text-white px-5 py-2 rounded-full transition-colors border border-white/20 backdrop-blur-sm"
            href="<?php echo $root_path; ?>logout.php"><?php echo h(t('nav_logout')); ?></a>
        <?php else: ?>
          <div class="flex items-center gap-2">
            <a class="<?php echo $nav_text_class; ?> hover:text-brand-gold transition-colors font-serif mr-2 header-login-link"
              href="<?php echo $root_path; ?>login.php"><?php echo h(t('nav_login')); ?></a>
            <a class="bg-brand-red text-white px-5 py-2 rounded-full shadow-lg hover:bg-red-700 transition-colors transform hover:-translate-y-0.5"
              href="<?php echo $root_path; ?>register.php"><?php echo h(t('nav_register')); ?></a>
          </div>
        <?php endif; ?>

        <!-- Language Switcher (Integrated) -->
        <?php $lang_border_class = $has_hero ? 'border-white/30' : 'border-gray-200'; ?>
        <?php $lang_inactive_class = $has_hero ? 'text-white/70 hover:text-white' : 'text-gray-500 hover:text-brand-dark'; ?>
        <?php $lang_sep_class = $has_hero ? 'text-white/30' : 'text-gray-300'; ?>
        <div class="border-l <?php echo $lang_border_class; ?> pl-6 ml-2 flex gap-2">
          <a href="?lang=ja"
            class="<?php echo $current_lang === 'ja' ? 'text-brand-gold font-bold' : $lang_inactive_class; ?> transition-colors text-xs">JP</a>
          <span class="<?php echo $lang_sep_class; ?> text-xs">|</span>
          <a href="?lang=en"
            class="<?php echo $current_lang === 'en' ? 'text-brand-gold font-bold' : $lang_inactive_class; ?> transition-colors text-xs">EN</a>
        </div>
      </nav>

      <!-- Mobile Lang Switcher (Simplified) -->
      <div class="md:hidden flex items-center gap-3">
        <a href="?lang=ja"
          class="<?php echo ($current_lang == 'ja') ? 'text-brand-gold font-bold' : 'text-gray-400'; ?>">JP</a>
        <span class="text-gray-500">/</span>
        <a href="?lang=en"
          class="<?php echo ($current_lang == 'en') ? 'text-brand-gold font-bold' : 'text-gray-400'; ?>">EN</a>
      </div>
    </div>
  </header>

  <script>
    document.addEventListener('scroll', function () {
      const header = document.getElementById('main-header');
      const logoText = document.getElementById('header-logo-text');
      const navLinks = document.querySelectorAll('.nav-link');
      const headerLoginLink = document.querySelector('.header-login-link');
      const langContainer = document.querySelector('.border-l');
      const langLinks = document.querySelectorAll('.border-l a');
      const langSep = document.querySelector('.border-l span');

      // ヒーローセクションがないページでは初期状態のままにする
      const hasHero = header.dataset.hasHero === 'true';

      if (window.scrollY > 50 || !hasHero) {
        header.classList.remove('bg-transparent', 'h-20');
        header.classList.add('bg-white/95', 'backdrop-blur-md', 'shadow-md', 'h-16');

        logoText.classList.remove('text-white');
        logoText.classList.add('text-brand-dark');

        navLinks.forEach(link => {
          link.classList.remove('text-white');
          link.classList.add('text-brand-dark');
        });

        if (headerLoginLink) {
          headerLoginLink.classList.remove('text-white');
          headerLoginLink.classList.add('text-brand-dark');
        }

        // Lang Switcher: Dark Mode
        if (langContainer) {
          langContainer.classList.remove('border-white/30');
          langContainer.classList.add('border-gray-200');
        }
        if (langSep) {
          langSep.classList.remove('text-white/30');
          langSep.classList.add('text-gray-300');
        }
        langLinks.forEach(link => {
          // If not active (gold), change color
          if (!link.classList.contains('text-brand-gold')) {
            link.classList.remove('text-white/70', 'hover:text-white');
            link.classList.add('text-gray-500', 'hover:text-brand-dark');
          }
        });

      } else if (hasHero) {
        header.classList.add('bg-transparent', 'h-20');
        header.classList.remove('bg-white/95', 'backdrop-blur-md', 'shadow-md', 'h-16');

        logoText.classList.add('text-white');
        logoText.classList.remove('text-brand-dark');

        navLinks.forEach(link => {
          link.classList.add('text-white');
          link.classList.remove('text-brand-dark');
        });

        if (headerLoginLink) {
          headerLoginLink.classList.add('text-white');
          headerLoginLink.classList.remove('text-brand-dark');
        }

        // Lang Switcher: Light Mode (Transparent bg)
        if (langContainer) {
          langContainer.classList.add('border-white/30');
          langContainer.classList.remove('border-gray-200');
        }
        if (langSep) {
          langSep.classList.add('text-white/30');
          langSep.classList.remove('text-gray-300');
        }
        langLinks.forEach(link => {
          if (!link.classList.contains('text-brand-gold')) {
            link.classList.add('text-white/70', 'hover:text-white');
            link.classList.remove('text-gray-500', 'hover:text-brand-dark');
          }
        });
      }
    });

    // Initial check
    document.dispatchEvent(new Event('scroll'));
  </script>

  <main class="flex-grow w-full">