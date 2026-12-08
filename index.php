<?php
// Start session to remember language
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Set default language
$lang_code = isset($_SESSION['lang']) ? $_SESSION['lang'] : 'en';

// Handle language switch via URL (e.g., index.php?lang=rw)
if (isset($_GET['lang'])) {
    $allowed_langs = ['en', 'rw', 'sw', 'fr'];
    if (in_array($_GET['lang'], $allowed_langs)) {
        $lang_code = $_GET['lang'];
        $_SESSION['lang'] = $lang_code;
    }
    // Redirect to remove the ?lang= from URL
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// Load translations
$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$t = file_exists($lang_file) ? include($lang_file) : include(__DIR__ . "/lang/en.php");
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['hero_title']); ?></title>

    <!-- Browser Logo -->
    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link rel="apple-touch-icon" sizes="512x512" href="lendlink.png">

    <!-- Bootstrap CSS + Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <style>
        /* ===== THEME VARIABLES ===== */
        :root {
            --bg-body: #f8fafc;
            --bg-surface: #ffffff;
            --bg-navbar: #ffffff;
            --bg-footer: #ffffff;
            --text-primary: #0f172a;
            --text-secondary: #334155;
            --text-navbar: #0f172a;
            --nav-accent: #b8860b;
            --accent: #FFD966;
            --accent-hover: #ffcd42;
            --border-subtle: #f0f2f5;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.06);
            --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.12);
            --hero-overlay: linear-gradient(105deg, rgba(0,0,0,0.75) 0%, rgba(0,0,0,0.65) 100%);
            --transition-speed: 0.3s;
        }

        /* ===== DARK THEME ===== */
        body.dark-theme {
            --bg-body: #0f172a;
            --bg-surface: #1e293b;
            --bg-navbar: #0f172a;
            --bg-footer: #0f172a;
            --text-primary: #f8fafc;
            --text-secondary: #cbd5e1;
            --text-navbar: #f8fafc;
            --nav-accent: #FFD966;
            --border-subtle: #334155;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.4);
            --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.6);
            --hero-overlay: linear-gradient(105deg, rgba(15,23,42,0.9) 0%, rgba(15,23,42,0.85) 100%);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            background: var(--bg-body);
            color: var(--text-primary);
            scroll-behavior: smooth;
            transition: background var(--transition-speed) ease, color var(--transition-speed) ease;
        }

        /* Navbar styling */
        .navbar {
            background: var(--bg-navbar) !important;
            padding: 14px 32px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            border-bottom: 1px solid rgba(255,215,0,0.15);
            transition: background var(--transition-speed) ease;
            position: sticky;
            top: 0;
            z-index: 1030;
        }

        .navbar-toggler {
            border-color: rgba(255,215,0,0.4);
        }
        body.dark-theme .navbar-toggler-icon {
            filter: invert(1);
        }

        @media (max-width: 991.98px) {
            .navbar-collapse {
                max-height: calc(100vh - 80px);
                overflow-y: auto;
            }
        }

        .navbar-brand img {
            width: 170px;
            filter: brightness(1.05);
            transition: transform 0.2s;
        }

        .navbar-brand:hover img {
            transform: scale(1.02);
        }

        .nav-link {
            color: var(--text-navbar) !important;
            margin-left: 24px;
            font-weight: 500;
            font-size: 1rem;
            letter-spacing: -0.2px;
            transition: color 0.2s;
        }

        .nav-link:hover {
            color: var(--nav-accent) !important;
            transform: translateY(-1px);
        }

        .btn-auth {
            margin-left: 12px;
            border-radius: 40px;
            padding: 8px 22px;
            font-weight: 600;
            transition: all 0.2s;
            letter-spacing: -0.2px;
        }

        .btn-outline-warning {
            border-color: var(--nav-accent);
            color: var(--nav-accent);
        }

        .btn-outline-warning:hover {
            background: var(--accent);
            color: #0a0c10;
            border-color: var(--accent);
            transform: scale(1.02);
        }

        .btn-warning {
            background: var(--accent);
            border: none;
            color: #0a0c10;
            font-weight: 600;
        }

        .btn-warning:hover {
            background: var(--accent-hover);
            transform: scale(1.02);
            box-shadow: 0 6px 14px rgba(255,217,102,0.3);
        }

        /* ===== THEME & LANGUAGE CONTROLS ===== */
        .theme-lang-controls {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-left: 16px;
        }

        .btn-icon {
            background: transparent;
            border: 1px solid rgba(255,215,0,0.4);
            color: var(--text-navbar);
            border-radius: 50%;
            width: 38px;
            height: 38px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            padding: 0;
        }

        .btn-icon:hover, .btn-icon:focus-visible {
            background: rgba(255,215,0,0.15);
            border-color: var(--accent);
            color: var(--nav-accent);
            transform: translateY(-2px);
            outline: none;
        }

        .btn-icon i {
            font-size: 1.1rem;
        }

        .lang-dropdown {
            position: relative;
            display: inline-block;
        }

        .btn-lang {
            width: auto;
            border-radius: 40px;
            padding: 0 14px;
            gap: 8px;
        }

        .btn-lang .lang-code {
            font-weight: 700;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
        }

        .btn-lang .lang-caret {
            font-size: 0.7rem;
            transition: transform 0.2s;
        }

        .lang-dropdown:has(.lang-menu.show) .lang-caret {
            transform: rotate(180deg);
        }

        .lang-menu {
            display: none;
            position: absolute;
            top: 120%;
            right: 0;
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 12px;
            box-shadow: 0 12px 26px rgba(0,0,0,0.2);
            min-width: 160px;
            z-index: 1050;
            overflow: hidden;
        }

        .lang-menu.show {
            display: block;
            animation: fadeSlide 0.2s ease;
        }

        @keyframes fadeSlide {
            from { opacity: 0; transform: translateY(-6px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .lang-menu a {
            display: flex;
            align-items: center;
            padding: 10px 16px;
            color: var(--text-primary);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            transition: background 0.15s;
        }

        .lang-menu a:hover, .lang-menu a.active {
            background: rgba(255,215,0,0.15);
            color: var(--nav-accent);
        }

        .lang-menu a.active {
            font-weight: 700;
        }

        /* ===== HERO SECTION ===== */
        .hero {
            min-height: 92vh;
            display: flex;
            align-items: center;
            background: var(--hero-overlay),
                        url('https://images.unsplash.com/photo-1520607162513-77705c0f0d4a?q=80&w=1400&auto=format&fit=crop') center/cover no-repeat;
            color: white;
            text-align: center;
            padding: 60px 24px;
            transition: background var(--transition-speed) ease;
        }

        .hero-content {
            max-width: 1200px;
            margin: 0 auto;
            width: 100%;
        }

        .hero-logo {
            width: 320px;
            margin-bottom: 24px;
            filter: drop-shadow(0 8px 18px rgba(0,0,0,0.3));
            transition: transform 0.3s;
        }

        .hero-logo:hover {
            transform: scale(1.01);
        }

        .hero h1 {
            font-size: 3.8rem;
            font-weight: 800;
            background: linear-gradient(135deg, #FFFFFF 70%, var(--accent) 100%);
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
            letter-spacing: -0.02em;
            margin-top: 8px;
        }

        .hero p {
            font-size: 1.35rem;
            margin-top: 20px;
            max-width: 700px;
            margin-left: auto;
            margin-right: auto;
            opacity: 0.95;
            font-weight: 400;
            color: #f1f5f9;
        }

        /* section title common */
        .section-title {
            text-align: center;
            margin-top: 5rem;
            margin-bottom: 2.8rem;
            font-weight: 800;
            font-size: 2.6rem;
            letter-spacing: -0.02em;
            background: linear-gradient(145deg, var(--text-primary), var(--text-secondary));
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
            position: relative;
        }
        .section-title:after {
            content: '';
            display: block;
            width: 80px;
            height: 4px;
            background: var(--accent);
            margin: 18px auto 0;
            border-radius: 4px;
        }

        /* category cards */
        .category-card {
            background: var(--bg-surface);
            border-radius: 28px;
            padding: 32px 18px;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: var(--shadow-card);
            border: 1px solid var(--border-subtle);
            cursor: default;
            height: 100%;
        }

        .category-card:hover {
            transform: translateY(-10px);
            box-shadow: var(--shadow-hover);
            border-color: rgba(255,217,102,0.5);
        }

        .category-card i {
            font-size: 3.2rem;
            background: linear-gradient(135deg, var(--accent), #ffc107);
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
            margin-bottom: 20px;
        }

        .category-card h4 {
            font-weight: 700;
            margin-top: 8px;
            color: var(--text-primary);
        }

        .category-card p {
            color: var(--text-secondary);
            font-size: 0.85rem;
            margin-top: 6px;
        }

        /* feature boxes */
        .feature-box {
            background: var(--bg-surface);
            padding: 34px 20px;
            border-radius: 28px;
            text-align: center;
            box-shadow: var(--shadow-card);
            transition: all 0.25s ease;
            height: 100%;
            border: 1px solid var(--border-subtle);
        }

        .feature-box:hover {
            transform: translateY(-6px);
            box-shadow: var(--shadow-hover);
            border-color: var(--accent);
        }

        .feature-box i {
            font-size: 2.8rem;
            background: linear-gradient(145deg, var(--accent), #e6b422);
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
            margin-bottom: 22px;
        }

        .feature-box h4 {
            font-weight: 700;
            margin-bottom: 12px;
            color: var(--text-primary);
        }

        .feature-box p {
            color: var(--text-secondary);
            line-height: 1.5;
            font-size: 0.95rem;
        }

        /* footer refinement */
        footer {
            background: var(--bg-footer);
            color: var(--text-navbar);
            margin-top: 90px;
            padding: 24px 24px 18px;
            text-align: center;
            border-top: 1px solid var(--border-subtle);
            transition: background var(--transition-speed) ease;
        }

        .footer-logo {
            width: 130px;
            margin-bottom: 8px;
            opacity: 0.95;
        }

        footer p {
            margin-bottom: 0;
            font-size: 0.85rem;
            letter-spacing: 0.2px;
        }

        footer p:last-of-type {
            margin-top: 4px;
            color: #94a3b8;
        }

        /* small DN-Group logo + name link */
        .dn-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-left: 3px;
            color: var(--nav-accent);
            font-weight: 600;
            text-decoration: none;
            vertical-align: middle;
        }

        .dn-link img {
            height: 18px;
            width: auto;
            border-radius: 3px;
        }

        .dn-link:hover {
            color: var(--accent);
            text-decoration: underline;
        }

        /* ========== RESPONSIVENESS ========== */
        @media (max-width: 992px) {
            .navbar { padding: 12px 24px; }
            .hero h1 { font-size: 2.8rem; }
            .hero p { font-size: 1.2rem; }
            .hero-logo { width: 260px; }
            .section-title { font-size: 2.2rem; margin-top: 3.5rem; }
        }

        @media (max-width: 768px) {
            .navbar-brand img { width: 140px; }
            .nav-link { margin-left: 0; margin-top: 6px; }
            .btn-auth { margin: 6px 6px 6px 0; display: inline-block; width: auto; }
            .theme-lang-controls { margin-left: 0; margin-top: 12px; }
            .hero { min-height: 80vh; padding: 40px 16px; }
            .hero h1 { font-size: 2.2rem; line-height: 1.3; }
            .hero p { font-size: 1rem; }
            .hero-logo { width: 210px; margin-bottom: 16px; }
            .section-title { font-size: 1.9rem; margin-top: 3rem; margin-bottom: 2rem; }
            .category-card, .feature-box { padding: 24px 12px; }
            footer { margin-top: 60px; padding: 20px 16px 16px; }
            .footer-logo { width: 110px; }
        }

        @media (max-width: 480px) {
            .hero h1 { font-size: 1.8rem; }
            .hero-logo { width: 170px; }
            .section-title { font-size: 1.7rem; }
            .category-card i, .feature-box i { font-size: 2.4rem; }
            .btn-auth { padding: 6px 16px; font-size: 0.85rem; }
        }

        .container { padding-left: 1.5rem; padding-right: 1.5rem; }
        .row.g-4 { --bs-gutter-y: 1.8rem; }
        a, button { transition: all 0.2s; }
    </style>

    <!-- PRO ENHANCEMENT: Apply theme before paint to prevent flash of light mode -->
    <script>
        (function() {
            try {
                if (localStorage.getItem('lendlink-theme') === 'dark') {
                    document.documentElement.classList.add('dark-theme');
                    document.body.classList.add('dark-theme');
                }
            } catch (e) {}
        })();
    </script>
</head>
<body>

<!-- ========== NAVBAR ========== -->
<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">
            <img src="lendlink.png" alt="LendLink Logo">
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="index.php"><?php echo htmlspecialchars($t['nav_home']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="categories.php"><?php echo htmlspecialchars($t['nav_categories']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="how-it-works.php"><?php echo htmlspecialchars($t['nav_how']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="contact.php"><?php echo htmlspecialchars($t['nav_contact']); ?></a></li>
                <li class="nav-item"><a href="login.php" class="btn btn-outline-warning btn-auth"><?php echo htmlspecialchars($t['nav_login']); ?></a></li>
                <li class="nav-item"><a href="register.php" class="btn btn-warning btn-auth"><?php echo htmlspecialchars($t['nav_register']); ?></a></li>
                
                <!-- Theme & Language Controls -->
                <li class="nav-item theme-lang-controls">
                    <!-- Theme Toggle (Icon Only) -->
                    <button class="btn-icon" id="themeToggle" onclick="toggleTheme()" aria-label="Toggle dark mode" title="Toggle Theme">
                        <i class="fa-solid fa-moon" id="themeIcon"></i>
                    </button>
                    
                    <!-- Language Dropdown -->
                    <div class="lang-dropdown">
                        <button class="btn-icon btn-lang" onclick="toggleLangMenu(event)" aria-haspopup="true" aria-expanded="false" id="langBtn" title="Switch Language">
                            <i class="fa-solid fa-globe"></i>
                            <span class="lang-code"><?php echo strtoupper($lang_code); ?></span>
                            <i class="fa-solid fa-chevron-down lang-caret"></i>
                        </button>
                        <div class="lang-menu" id="langMenu">
                            <a href="?lang=en" class="<?php echo $lang_code == 'en' ? 'active' : ''; ?>">English</a>
                            <a href="?lang=rw" class="<?php echo $lang_code == 'rw' ? 'active' : ''; ?>">Kinyarwanda</a>
                            <a href="?lang=sw" class="<?php echo $lang_code == 'sw' ? 'active' : ''; ?>">Kiswahili</a>
                            <a href="?lang=fr" class="<?php echo $lang_code == 'fr' ? 'active' : ''; ?>">Français</a>
                        </div>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ========== HERO SECTION ========== -->
<section class="hero">
    <div class="container hero-content">
        <img src="lendlink.png" alt="LendLink Logo" class="hero-logo">
        <h1><?php echo htmlspecialchars($t['hero_title']); ?></h1>
        <p><?php echo htmlspecialchars($t['hero_subtitle']); ?></p>
    </div>
</section>

<!-- ========== POPULAR CATEGORIES ========== -->
<div class="container">
    <h2 class="section-title"><?php echo htmlspecialchars($t['categories_title']); ?></h2>
    <div class="row g-4">
        <div class="col-md-3 col-sm-6">
            <div class="category-card">
                <i class="fa-solid fa-car"></i>
                <h4><?php echo htmlspecialchars($t['cat_vehicles']); ?></h4>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="category-card">
                <i class="fa-solid fa-laptop"></i>
                <h4><?php echo htmlspecialchars($t['cat_electronics']); ?></h4>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="category-card">
                <i class="fa-solid fa-toolbox"></i>
                <h4><?php echo htmlspecialchars($t['cat_tools']); ?></h4>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="category-card">
                <i class="fa-solid fa-couch"></i>
                <h4><?php echo htmlspecialchars($t['cat_furniture']); ?></h4>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="category-card">
                <i class="fa-solid fa-earth"></i>
                <h4><?php echo htmlspecialchars($t['cat_others']); ?></h4>
                <p><?php echo htmlspecialchars($t['cat_others_desc']); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ========== HOW LENDLINK WORKS ========== -->
<div class="container">
    <h2 class="section-title"><?php echo htmlspecialchars($t['how_title']); ?></h2>
    <div class="row g-4">
        <div class="col-md-3 col-sm-6">
            <div class="feature-box">
                <i class="fa-solid fa-user-plus"></i>
                <h4><?php echo htmlspecialchars($t['how_step1_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['how_step1_desc']); ?></p>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="feature-box">
                <i class="fa-solid fa-box-open"></i>
                <h4><?php echo htmlspecialchars($t['how_step2_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['how_step2_desc']); ?></p>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="feature-box">
                <i class="fa-solid fa-calendar-check"></i>
                <h4><?php echo htmlspecialchars($t['how_step3_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['how_step3_desc']); ?></p>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="feature-box">
                <i class="fa-solid fa-handshake"></i>
                <h4><?php echo htmlspecialchars($t['how_step4_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['how_step4_desc']); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ========== WHY CHOOSE LENDLINK ========== -->
<div class="container">
    <h2 class="section-title"><?php echo htmlspecialchars($t['why_title']); ?></h2>
    <div class="row g-4">
        <div class="col-md-4">
            <div class="feature-box">
                <i class="fa-solid fa-lock"></i>
                <h4><?php echo htmlspecialchars($t['why_secure_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['why_secure_desc']); ?></p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-box">
                <i class="fa-solid fa-calendar-check"></i>
                <h4><?php echo htmlspecialchars($t['why_smart_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['why_smart_desc']); ?></p>
            </div>
        </div>
        <div class="col-md-4">
            <div class="feature-box">
                <i class="fa-solid fa-bell"></i>
                <h4><?php echo htmlspecialchars($t['why_notify_title']); ?></h4>
                <p><?php echo htmlspecialchars($t['why_notify_desc']); ?></p>
            </div>
        </div>
    </div>
</div>

<!-- ========== FOOTER ========== -->
<footer>
    <img src="lendlink.png" alt="LendLink Logo" class="footer-logo">
    <p>© <span id="footerYear"></span> LendLink. Powered by
        <a href="http://localhost/dngroup/index.php" class="dn-link" target="_blank" rel="noopener">
             DN-Group <img src="logo.png" alt="DN-Group Logo">
        </a>
    </p>
</footer>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    /* ============================================
       THEME TOGGLE (ICON ONLY)
       ============================================ */
    function toggleTheme() {
        const body = document.body;
        const icon = document.getElementById('themeIcon');
        
        body.classList.toggle('dark-theme');
        
        // Toggle icon based on theme
        if (body.classList.contains('dark-theme')) {
            icon.className = 'fa-solid fa-sun'; 
            localStorage.setItem('lendlink-theme', 'dark');
        } else {
            icon.className = 'fa-solid fa-moon'; 
            localStorage.setItem('lendlink-theme', 'light');
        }
    }

    // Apply saved theme on load
    function applySavedTheme() {
        const savedTheme = localStorage.getItem('lendlink-theme');
        const icon = document.getElementById('themeIcon');
        
        if (savedTheme === 'dark') {
            document.body.classList.add('dark-theme');
            icon.className = 'fa-solid fa-sun';
        } else {
            icon.className = 'fa-solid fa-moon';
        }
    }

    /* ============================================
       LANGUAGE DROPDOWN
       ============================================ */
    function toggleLangMenu(e) {
        e.stopPropagation();
        const menu = document.getElementById('langMenu');
        const btn = document.getElementById('langBtn');
        
        menu.classList.toggle('show');
        // PRO: Update ARIA attributes for accessibility
        const isExpanded = menu.classList.contains('show');
        btn.setAttribute('aria-expanded', isExpanded);
    }

    // Close menu when clicking outside
    document.addEventListener('click', function(e) {
        const menu = document.getElementById('langMenu');
        const btn = document.getElementById('langBtn');
        const dropdown = e.target.closest('.lang-dropdown');
        
        if (!dropdown && menu.classList.contains('show')) {
            menu.classList.remove('show');
            btn.setAttribute('aria-expanded', 'false');
        }
    });

    /* ============================================
       INIT
       ============================================ */
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        
        // PRO: Dynamic footer year (always current)
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>