<?php
session_start();

// SECURITY CHECK
if (!isset($_SESSION['role']) || $_SESSION['role'] != "owner") {
    header("Location: login.php");
    exit;
}

require "db.php";

// --- LANGUAGE SETUP ---
$lang_code = isset($_SESSION['lang']) ? $_SESSION['lang'] : 'en';

if (isset($_GET['lang'])) {
    $allowed_langs = ['en', 'rw', 'sw', 'fr'];
    if (in_array($_GET['lang'], $allowed_langs)) {
        $lang_code = $_GET['lang'];
        $_SESSION['lang'] = $lang_code;
    }
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$t = file_exists($lang_file) ? include($lang_file) : include(__DIR__ . "/lang/en.php");

$owner = $_SESSION['name'];
$user_id = $_SESSION['user_id'];

/* =========================
   SAFE QUERY FUNCTIONS
========================= */
function getCount($conn, $sql, $owner) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    $stmt->bind_param("s", $owner);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res ? (int)($res->fetch_assoc()['total'] ?? 0) : 0;
}

function getSum($conn, $sql, $owner) {
    $stmt = $conn->prepare($sql);
    if (!$stmt) return 0;
    $stmt->bind_param("s", $owner);
    $stmt->execute();
    $res = $stmt->get_result();
    return $res ? (float)($res->fetch_assoc()['total'] ?? 0) : 0;
}

/* =========================
   REAL DATA FROM DATABASE
========================= */
$active_products = getCount($conn, "SELECT COUNT(*) AS total FROM products WHERE owner = ? AND status = 'available'", $owner);
$pending_requests = getCount($conn, "SELECT COUNT(*) AS total FROM rental_requests WHERE owner = ? AND status = 'pending'", $owner);
$total_earnings = getSum($conn, "SELECT SUM(total_price) AS total FROM bookings WHERE owner_name = ? AND status = 'completed'", $owner);
$total_bookings = getCount($conn, "SELECT COUNT(*) AS total FROM bookings WHERE owner_name = ? AND status IN ('active', 'completed')", $owner);

/* =========================
   RECENT RENTED PRODUCTS
========================= */
$recent_rentals_sql = "
    SELECT b.*, p.product_name, p.image 
    FROM bookings b
    JOIN products p ON b.product_id = p.id
    WHERE b.owner_name = ? 
    ORDER BY b.created_at DESC 
    LIMIT 5
";
$recent_stmt = $conn->prepare($recent_rentals_sql);
$recent_stmt->bind_param("s", $owner);
$recent_stmt->execute();
$recent_rentals = $recent_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* =========================
   USER INFO (PROFILE)
========================= */
$stmt = $conn->prepare("SELECT fullname, profile_picture FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$fullname = $user['fullname'] ?? 'User';
$profile_picture = $user['profile_picture'] ?? '';

// Get initial(s) for fallback profile display
$name_parts = explode(' ', trim($fullname));
$initials = strtoupper(substr($name_parts[0], 0, 1));
if (count($name_parts) > 1) {
    $initials .= strtoupper(substr(end($name_parts), 0, 1));
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['dash_nav_dashboard']); ?></title>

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
            --transition-speed: 0.3s;
        }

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
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', Roboto, 'Helvetica Neue', sans-serif;
            background: var(--bg-body);
            color: var(--text-primary);
            scroll-behavior: smooth;
            transition: background var(--transition-speed) ease, color var(--transition-speed) ease;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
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

        .navbar-toggler { border-color: rgba(255,215,0,0.4); }
        body.dark-theme .navbar-toggler-icon { filter: invert(1); }
        @media (max-width: 991.98px) {
            .navbar-collapse { max-height: calc(100vh - 80px); overflow-y: auto; }
        }

        .navbar-brand img { width: 170px; transition: transform 0.2s; }
        .navbar-brand:hover img { transform: scale(1.02); }

        .nav-link {
            color: var(--text-navbar) !important;
            margin-left: 16px;
            font-weight: 500;
            font-size: 0.95rem;
            transition: color 0.2s;
        }
        .nav-link:hover { color: var(--nav-accent) !important; transform: translateY(-1px); }
        .nav-link.active { color: var(--nav-accent) !important; border-bottom: 2px solid var(--nav-accent); }

        /* Theme & Language Controls */
        .theme-lang-controls { display: flex; align-items: center; gap: 12px; margin-left: 16px; }
        .btn-icon {
            background: transparent; border: 1px solid rgba(255,215,0,0.4); color: var(--text-navbar);
            border-radius: 50%; width: 38px; height: 38px; display: flex; align-items: center;
            justify-content: center; cursor: pointer; transition: all 0.2s; padding: 0;
        }
        .btn-icon:hover, .btn-icon:focus-visible { background: rgba(255,215,0,0.15); border-color: var(--accent); color: var(--nav-accent); outline: none; }
        .btn-icon i { font-size: 1.1rem; }
        
        .lang-dropdown { position: relative; display: inline-block; }
        .btn-lang { width: auto; border-radius: 40px; padding: 0 14px; gap: 8px; }
        .btn-lang .lang-code { font-weight: 700; font-size: 0.85rem; letter-spacing: 0.5px; }
        .btn-lang .lang-caret { font-size: 0.7rem; transition: transform 0.2s; }
        .lang-dropdown:has(.lang-menu.show) .lang-caret { transform: rotate(180deg); }
        
        .lang-menu {
            display: none; position: absolute; top: 120%; right: 0; background: var(--bg-surface);
            border: 1px solid var(--border-subtle); border-radius: 12px; box-shadow: 0 12px 26px rgba(0,0,0,0.2);
            min-width: 160px; z-index: 1050; overflow: hidden;
        }
        .lang-menu.show { display: block; animation: fadeSlide 0.2s ease; }
        @keyframes fadeSlide { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .lang-menu a { display: flex; align-items: center; padding: 10px 16px; color: var(--text-primary); text-decoration: none; font-size: 0.9rem; font-weight: 500; transition: background 0.15s; }
        .lang-menu a:hover, .lang-menu a.active { background: rgba(255,215,0,0.15); color: var(--nav-accent); }
        .lang-menu a.active { font-weight: 700; }

        /* ===== PROFILE DROPDOWN ===== */
        .profile-dropdown-wrapper { position: relative; margin-left: 16px; }
        
        .profile-trigger {
            display: flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            border: none;
            background: transparent;
            padding: 0;
        }

        .profile-initials {
            width: 40px; height: 40px; border-radius: 50%;
            background: var(--accent); color: #0a0c10;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700; font-size: 1rem;
            border: 2px solid transparent; transition: all 0.2s;
        }
        .profile-trigger:hover .profile-initials { border-color: var(--accent-hover); transform: scale(1.05); }

        .profile-img {
            width: 40px; height: 40px; border-radius: 50%;
            border: 2px solid var(--accent); object-fit: cover;
            transition: transform 0.2s;
        }
        .profile-trigger:hover .profile-img { transform: scale(1.05); }

        .profile-menu {
            display: none;
            position: absolute;
            top: 130%;
            right: 0;
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            border-radius: 16px;
            box-shadow: 0 12px 30px rgba(0,0,0,0.15);
            min-width: 200px;
            z-index: 1050;
            overflow: hidden;
            animation: fadeSlide 0.2s ease;
        }
        .profile-menu.show { display: block; }
        
        .profile-menu-header {
            padding: 16px;
            border-bottom: 1px solid var(--border-subtle);
            background: var(--bg-body);
        }
        .profile-menu-header h6 { margin: 0; font-weight: 700; color: var(--text-primary); }
        .profile-menu-header p { margin: 0; font-size: 0.8rem; color: var(--text-secondary); }

        .profile-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            color: var(--text-primary);
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            transition: background 0.15s;
        }
        .profile-menu a:hover { background: rgba(255,215,0,0.1); color: var(--nav-accent); }
        
        .profile-menu a.btn-logout {
            color: #dc2626;
            border-top: 1px solid var(--border-subtle);
        }
        .profile-menu a.btn-logout:hover {
            background: rgba(220, 38, 38, 0.1);
            color: #b91c1c;
        }

        /* ===== DASHBOARD CONTENT ===== */
        .dashboard-section { flex: 1; padding: 40px 24px; }

        .welcome-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border-radius: 28px;
            padding: 32px 28px;
            margin-bottom: 40px;
            border: 1px solid rgba(255, 215, 102, 0.2);
        }
        .welcome-header h1 {
            font-size: 2rem; font-weight: 800;
            background: linear-gradient(135deg, #FFFFFF 70%, var(--accent) 100%);
            background-clip: text; -webkit-background-clip: text; color: transparent;
            margin-bottom: 12px;
        }
        .welcome-header p { color: #94a3b8; margin-bottom: 0; }
        .welcome-header i { color: var(--accent); margin-right: 8px; }

        .stat-card {
            background: var(--bg-surface);
            border-radius: 24px; padding: 28px 20px; text-align: center;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle);
            transition: all 0.3s ease; height: 100%;
        }
        .stat-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        .stat-card i {
            font-size: 2.5rem;
            background: linear-gradient(135deg, var(--accent), #b8942e);
            background-clip: text; -webkit-background-clip: text; color: transparent;
            margin-bottom: 16px;
        }
        .stat-card h3 { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin-bottom: 8px; }
        .stat-card h5 { font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }
        .stat-card p { color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 0; }

        .dashboard-card {
            background: var(--bg-surface);
            border-radius: 24px; padding: 28px 24px;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle);
            transition: all 0.3s ease; height: 100%; cursor: pointer;
        }
        .dashboard-card:hover { transform: translateY(-8px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        .dashboard-card i {
            font-size: 2.8rem;
            background: linear-gradient(135deg, var(--accent), #b8942e);
            background-clip: text; -webkit-background-clip: text; color: transparent;
            margin-bottom: 20px;
        }
        .dashboard-card h4 { font-weight: 700; color: var(--text-primary); margin-bottom: 10px; }
        .dashboard-card p { color: var(--text-secondary); margin-bottom: 0; font-size: 0.9rem; }

        .section-title {
            font-size: 1.6rem; font-weight: 700; color: var(--text-primary);
            margin-bottom: 24px; position: relative; display: inline-block;
        }
        .section-title:after {
            content: ''; display: block; width: 50px; height: 3px;
            background: var(--accent); margin-top: 8px; border-radius: 3px;
        }

        /* Recent Rentals */
        .recent-rentals { margin-top: 40px; }
        .rental-item {
            background: var(--bg-surface); border-radius: 20px; padding: 16px 20px;
            margin-bottom: 12px; display: flex; align-items: center; gap: 16px;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle);
            transition: 0.2s;
        }
        .rental-item:hover { transform: translateX(5px); border-color: rgba(255,215,102,0.5); }
        .rental-icon {
            width: 50px; height: 50px; background: rgba(255, 215, 102, 0.15);
            border-radius: 16px; display: flex; align-items: center; justify-content: center;
        }
        .rental-icon i { font-size: 1.5rem; color: var(--nav-accent); }
        .rental-info { flex: 1; }
        .rental-name { font-weight: 700; color: var(--text-primary); margin-bottom: 4px; }
        .rental-detail { font-size: 0.75rem; color: var(--text-secondary); }
        .rental-amount { font-weight: 700; color: var(--nav-accent); }
        .rental-status { padding: 4px 12px; border-radius: 30px; font-size: 0.7rem; font-weight: 600; }
        .status-active { background: #dcfce7; color: #16a34a; }
        .status-completed { background: #e0f2fe; color: #0284c7; }

        /* ===== FOOTER ===== */
        footer {
            background: var(--bg-footer); color: var(--text-navbar);
            margin-top: auto; padding: 24px 24px 18px; text-align: center;
            border-top: 1px solid var(--border-subtle);
            transition: background var(--transition-speed) ease;
        }
        .footer-logo { width: 130px; margin-bottom: 8px; opacity: 0.95; }
        footer p { margin-bottom: 0; font-size: 0.85rem; }
        footer p:last-of-type { margin-top: 4px; color: #94a3b8; }
        .dn-link { display: inline-flex; align-items: center; gap: 6px; margin-left: 3px; color: var(--nav-accent); font-weight: 600; text-decoration: none; vertical-align: middle; }
        .dn-link img { height: 18px; width: auto; border-radius: 3px; }
        .dn-link:hover { color: var(--accent); text-decoration: underline; }

        @media (max-width: 992px) {
            .navbar { padding: 12px 24px; }
            .dashboard-section { padding: 30px 20px; }
            .welcome-header h1 { font-size: 1.6rem; }
        }
        @media (max-width: 768px) {
            .navbar-brand img { width: 140px; }
            .nav-link { margin-left: 0; margin-top: 6px; }
            .theme-lang-controls { margin-left: 0; margin-top: 12px; }
            .profile-dropdown-wrapper { margin-left: 0; margin-top: 12px; }
            .welcome-header { padding: 24px 20px; }
            .welcome-header h1 { font-size: 1.4rem; }
            .section-title { font-size: 1.4rem; }
            .rental-item { flex-wrap: wrap; }
            footer { padding: 20px 16px 16px; }
        }
        @media (max-width: 480px) {
            .stat-card h3 { font-size: 1.4rem; }
            .dashboard-card i { font-size: 2.2rem; }
            .dashboard-card h4 { font-size: 1.2rem; }
        }
    </style>

    <!-- Prevent theme flash -->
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

<!-- ===== NAVBAR ===== -->
<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="owner-dashboard.php">
            <img src="lendlink.png" alt="LendLink Logo">
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link active" href="owner-dashboard.php"><?php echo htmlspecialchars($t['dash_nav_dashboard']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="my-products.php"><?php echo htmlspecialchars($t['dash_nav_products']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-message.php"><?php echo htmlspecialchars($t['dash_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-requests.php"><?php echo htmlspecialchars($t['dash_nav_requests']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-earnings.php"><?php echo htmlspecialchars($t['dash_nav_earnings']); ?></a></li>
                
                <!-- Theme & Language Controls -->
                <li class="nav-item theme-lang-controls">
                    <button class="btn-icon" id="themeToggle" onclick="toggleTheme()" aria-label="Toggle dark mode" title="Toggle Theme">
                        <i class="fa-solid fa-moon" id="themeIcon"></i>
                    </button>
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

                <!-- PROFILE DROPDOWN (Includes Profile & Logout) -->
                <li class="nav-item profile-dropdown-wrapper">
                    <button class="profile-trigger" onclick="toggleProfileMenu(event)" aria-haspopup="true" aria-expanded="false" id="profileBtn">
                        <?php if(!empty($profile_picture)): ?>
                            <img src="<?php echo htmlspecialchars($profile_picture); ?>" class="profile-img" alt="Profile">
                        <?php else: ?>
                            <div class="profile-initials">
                                <?php echo htmlspecialchars($initials); ?>
                            </div>
                        <?php endif; ?>
                    </button>
                    
                    <div class="profile-menu" id="profileMenu">
                        <div class="profile-menu-header">
                            <h6><?php echo htmlspecialchars($fullname); ?></h6>
                            <p>Owner Account</p>
                        </div>
                        <a href="profile.php">
                            <i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($t['dash_nav_profile']); ?>
                        </a>
                        <!-- Professional Red Logout Button -->
                        <a href="logout.php" class="btn-logout">
                            <i class="fa-solid fa-arrow-right-from-bracket"></i> <?php echo htmlspecialchars($t['dash_logout']); ?>
                        </a>
                    </div>
                </li>

            </ul>
        </div>
    </div>
</nav>

<!-- ===== DASHBOARD CONTENT ===== -->
<section class="dashboard-section">
    <div class="container">

        <!-- WELCOME HEADER -->
        <div class="welcome-header">
            <h1>
                <i class="fas fa-chalkboard-user"></i>
                <?php echo htmlspecialchars($t['dash_welcome']); ?>, <?php echo htmlspecialchars($fullname); ?>!
            </h1>
            <p><i class="fas fa-tachometer-alt"></i> <?php echo htmlspecialchars($t['dash_subtitle']); ?></p>
        </div>

        <!-- STATS CARDS -->
        <div class="row g-4 mb-5">
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <i class="fas fa-box-open"></i>
                    <h3><?php echo $active_products; ?></h3>
                    <h5><?php echo htmlspecialchars($t['dash_active_products']); ?></h5>
                    <p><?php echo htmlspecialchars($t['dash_active_products_desc']); ?></p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <i class="fas fa-envelope"></i>
                    <h3><?php echo $pending_requests; ?></h3>
                    <h5><?php echo htmlspecialchars($t['dash_messages']); ?></h5>
                    <p><?php echo htmlspecialchars($t['dash_messages_desc']); ?></p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <i class="fas fa-dollar-sign"></i>
                    <h3><?php echo number_format($total_earnings, 0); ?> FRw</h3>
                    <h5><?php echo htmlspecialchars($t['dash_earnings']); ?></h5>
                    <p><?php echo htmlspecialchars($t['dash_earnings_desc']); ?></p>
                </div>
            </div>
            <div class="col-md-3 col-sm-6">
                <div class="stat-card">
                    <i class="fas fa-calendar-check"></i>
                    <h3><?php echo $total_bookings; ?></h3>
                    <h5><?php echo htmlspecialchars($t['dash_bookings']); ?></h5>
                    <p><?php echo htmlspecialchars($t['dash_bookings_desc']); ?></p>
                </div>
            </div>
        </div>

        <!-- QUICK ACTIONS -->
        <h4 class="section-title"><?php echo htmlspecialchars($t['dash_quick_actions']); ?></h4>

        <div class="row g-4 mt-1">
            <div class="col-md-4">
                <div class="dashboard-card" onclick="location.href='my-products.php'">
                    <i class="fas fa-boxes"></i>
                    <h4><?php echo htmlspecialchars($t['dash_my_products']); ?></h4>
                    <p><?php echo htmlspecialchars($t['dash_my_products_desc']); ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="dashboard-card" onclick="location.href='owner-message.php'">
                    <i class="fas fa-envelope-open-text"></i>
                    <h4><?php echo htmlspecialchars($t['dash_messages']); ?></h4>
                    <p><?php echo htmlspecialchars($t['dash_view_messages']); ?></p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="dashboard-card" onclick="location.href='owner-earnings.php'">
                    <i class="fas fa-chart-line"></i>
                    <h4><?php echo htmlspecialchars($t['dash_earnings']); ?></h4>
                    <p><?php echo htmlspecialchars($t['dash_track_earnings']); ?></p>
                </div>
            </div>
        </div>

        <!-- RECENT RENTED PRODUCTS -->
        <div class="recent-rentals">
            <h4 class="section-title"><i class="fas fa-clock me-2"></i><?php echo htmlspecialchars($t['dash_recent_rented']); ?></h4>
            
            <?php if(count($recent_rentals) > 0): ?>
                <?php foreach($recent_rentals as $rental): ?>
                    <div class="rental-item">
                        <div class="rental-icon">
                            <i class="fas fa-car"></i>
                        </div>
                        <div class="rental-info">
                            <div class="rental-name"><?php echo htmlspecialchars($rental['product_name']); ?></div>
                            <div class="rental-detail">
                                <i class="fas fa-user me-1"></i> <?php echo htmlspecialchars($rental['customer_name']); ?> &nbsp;|&nbsp;
                                <i class="fas fa-calendar me-1"></i> <?php echo date('d M Y', strtotime($rental['start_date'])); ?> - <?php echo date('d M Y', strtotime($rental['end_date'])); ?>
                            </div>
                        </div>
                        <div class="rental-amount"><?php echo number_format($rental['total_price'], 0); ?> FRw</div>
                        <span class="rental-status status-<?php echo $rental['status']; ?>">
                            <?php echo ucfirst($rental['status']); ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="rental-item" style="justify-content: center;">
                    <div class="rental-info text-center">
                        <div class="rental-name"><?php echo htmlspecialchars($t['dash_no_rentals']); ?></div>
                        <div class="rental-detail"><?php echo htmlspecialchars($t['dash_no_rentals_desc']); ?></div>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</section>

<!-- ===== FOOTER ===== -->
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
    // Theme Logic
    function toggleTheme() {
        const body = document.body;
        const icon = document.getElementById('themeIcon');
        body.classList.toggle('dark-theme');
        if (body.classList.contains('dark-theme')) {
            icon.className = 'fa-solid fa-sun'; 
            localStorage.setItem('lendlink-theme', 'dark');
        } else {
            icon.className = 'fa-solid fa-moon'; 
            localStorage.setItem('lendlink-theme', 'light');
        }
    }

    function applySavedTheme() {
        if (localStorage.getItem('lendlink-theme') === 'dark') {
            document.body.classList.add('dark-theme');
            document.getElementById('themeIcon').className = 'fa-solid fa-sun';
        } else {
            document.getElementById('themeIcon').className = 'fa-solid fa-moon';
        }
    }

    // Language Logic
    function toggleLangMenu(e) {
        e.stopPropagation();
        const menu = document.getElementById('langMenu');
        const btn = document.getElementById('langBtn');
        
        // Close profile menu if open
        document.getElementById('profileMenu').classList.remove('show');
        
        menu.classList.toggle('show');
        btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }

    // Profile Menu Logic
    function toggleProfileMenu(e) {
        e.stopPropagation();
        const menu = document.getElementById('profileMenu');
        const btn = document.getElementById('profileBtn');
        
        // Close lang menu if open
        document.getElementById('langMenu').classList.remove('show');
        
        menu.classList.toggle('show');
        btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }

    // Close menus when clicking outside
    document.addEventListener('click', function(e) {
        const langMenu = document.getElementById('langMenu');
        const langBtn = document.getElementById('langBtn');
        const profileMenu = document.getElementById('profileMenu');
        const profileBtn = document.getElementById('profileBtn');
        
        if (!e.target.closest('.lang-dropdown') && langMenu.classList.contains('show')) {
            langMenu.classList.remove('show');
            langBtn.setAttribute('aria-expanded', 'false');
        }
        if (!e.target.closest('.profile-dropdown-wrapper') && profileMenu.classList.contains('show')) {
            profileMenu.classList.remove('show');
            profileBtn.setAttribute('aria-expanded', 'false');
        }
    });

    // Init
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>