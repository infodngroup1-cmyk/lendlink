<?php
session_start();

// SECURITY CHECK - only owners can access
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

$owner_name = $_SESSION['name'];
$owner_id = $_SESSION['user_id'];

// Get date filter
$period = $_GET['period'] ?? 'all'; // all, today, week, month, year

// Build date condition
$date_condition = "";
if ($period == 'today') {
    $date_condition = "AND DATE(b.created_at) = CURDATE()";
} elseif ($period == 'week') {
    $date_condition = "AND YEARWEEK(b.created_at) = YEARWEEK(CURDATE())";
} elseif ($period == 'month') {
    $date_condition = "AND MONTH(b.created_at) = MONTH(CURDATE()) AND YEAR(b.created_at) = YEAR(CURDATE())";
} elseif ($period == 'year') {
    $date_condition = "AND YEAR(b.created_at) = YEAR(CURDATE())";
}

/* =========================
   TOTAL EARNINGS
========================= */
$total_sql = "SELECT COALESCE(SUM(b.total_price), 0) as total FROM bookings b WHERE b.owner_name = ? AND b.status IN ('active', 'completed') $date_condition";
$total_stmt = $conn->prepare($total_sql);
$total_stmt->bind_param("s", $owner_name);
$total_stmt->execute();
$total_earnings = $total_stmt->get_result()->fetch_assoc()['total'];

/* =========================
   PENDING EARNINGS
========================= */
$pending_sql = "SELECT COALESCE(SUM(b.total_price), 0) as total FROM bookings b WHERE b.owner_name = ? AND b.status = 'active' $date_condition";
$pending_stmt = $conn->prepare($pending_sql);
$pending_stmt->bind_param("s", $owner_name);
$pending_stmt->execute();
$pending_earnings = $pending_stmt->get_result()->fetch_assoc()['total'];

/* =========================
   COMPLETED EARNINGS
========================= */
$completed_sql = "SELECT COALESCE(SUM(b.total_price), 0) as total FROM bookings b WHERE b.owner_name = ? AND b.status = 'completed' $date_condition";
$completed_stmt = $conn->prepare($completed_sql);
$completed_stmt->bind_param("s", $owner_name);
$completed_stmt->execute();
$completed_earnings = $completed_stmt->get_result()->fetch_assoc()['total'];

/* =========================
   TOTAL BOOKINGS COUNT
========================= */
$bookings_sql = "SELECT COUNT(*) as count FROM bookings b WHERE b.owner_name = ? AND b.status IN ('active', 'completed') $date_condition";
$bookings_stmt = $conn->prepare($bookings_sql);
$bookings_stmt->bind_param("s", $owner_name);
$bookings_stmt->execute();
$total_bookings = $bookings_stmt->get_result()->fetch_assoc()['count'];

/* =========================
   ACTIVE RENTALS COUNT
========================= */
$active_sql = "SELECT COUNT(*) as count FROM bookings b WHERE b.owner_name = ? AND b.status = 'active' $date_condition";
$active_stmt = $conn->prepare($active_sql);
$active_stmt->bind_param("s", $owner_name);
$active_stmt->execute();
$active_rentals = $active_stmt->get_result()->fetch_assoc()['count'];

/* =========================
   EARNINGS BY MONTH
========================= */
$monthly_sql = "
    SELECT 
        DATE_FORMAT(b.created_at, '%M %Y') as month,
        DATE_FORMAT(b.created_at, '%Y-%m') as month_key,
        COALESCE(SUM(b.total_price), 0) as earnings,
        COUNT(b.id) as bookings_count
    FROM bookings b
    WHERE b.owner_name = ? AND b.status IN ('active', 'completed')
    GROUP BY DATE_FORMAT(b.created_at, '%Y-%m')
    ORDER BY b.created_at DESC
    LIMIT 6
";
$monthly_stmt = $conn->prepare($monthly_sql);
$monthly_stmt->bind_param("s", $owner_name);
$monthly_stmt->execute();
$monthly_earnings = $monthly_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

/* =========================
   RECENT TRANSACTIONS
========================= */
$transactions_sql = "
    SELECT 
        b.*,
        DATEDIFF(b.end_date, b.start_date) as actual_days
    FROM bookings b
    WHERE b.owner_name = ?
    ORDER BY b.created_at DESC
    LIMIT 20
";
$transactions_stmt = $conn->prepare($transactions_sql);
$transactions_stmt->bind_param("s", $owner_name);
$transactions_stmt->execute();
$transactions = $transactions_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get user info for navbar
$sql_user = "SELECT fullname, profile_picture FROM users WHERE id = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $owner_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$fullname = $user['fullname'] ?? $owner_name;
$profile_picture = $user['profile_picture'] ?? "";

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
    <title>LendLink - <?php echo htmlspecialchars($t['earn_title']); ?></title>

    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link rel="apple-touch-icon" sizes="512x512" href="lendlink.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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
            
            /* Chart colors */
            --chart-text: #334155;
            --chart-grid: #e2e8f0;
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
            
            /* Chart colors */
            --chart-text: #cbd5e1;
            --chart-grid: #334155;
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

        /* ===== STANDARDIZED NAVBAR ===== */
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

        /* Controls */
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

        /* PROFILE DROPDOWN */
        .profile-dropdown-wrapper { position: relative; margin-left: 16px; }
        .profile-trigger { display: flex; align-items: center; gap: 8px; cursor: pointer; border: none; background: transparent; padding: 0; }
        .profile-initials {
            width: 40px; height: 40px; border-radius: 50%; background: var(--accent); color: #0a0c10;
            display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1rem;
            border: 2px solid transparent; transition: all 0.2s;
        }
        .profile-trigger:hover .profile-initials { border-color: var(--accent-hover); transform: scale(1.05); }
        .profile-img {
            width: 40px; height: 40px; border-radius: 50%; border: 2px solid var(--accent);
            object-fit: cover; transition: transform 0.2s;
        }
        .profile-trigger:hover .profile-img { transform: scale(1.05); }
        .profile-menu {
            display: none; position: absolute; top: 130%; right: 0; background: var(--bg-surface);
            border: 1px solid var(--border-subtle); border-radius: 16px; box-shadow: 0 12px 30px rgba(0,0,0,0.15);
            min-width: 200px; z-index: 1050; overflow: hidden; animation: fadeSlide 0.2s ease;
        }
        .profile-menu.show { display: block; }
        .profile-menu-header { padding: 16px; border-bottom: 1px solid var(--border-subtle); background: var(--bg-body); }
        .profile-menu-header h6 { margin: 0; font-weight: 700; color: var(--text-primary); }
        .profile-menu-header p { margin: 0; font-size: 0.8rem; color: var(--text-secondary); }
        .profile-menu a { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: var(--text-primary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: background 0.15s; }
        .profile-menu a:hover { background: rgba(255,215,0,0.1); color: var(--nav-accent); }
        .profile-menu a.btn-logout { color: #dc2626; border-top: 1px solid var(--border-subtle); }
        .profile-menu a.btn-logout:hover { background: rgba(220, 38, 38, 0.1); color: #b91c1c; }

        /* ===== MAIN CONTENT ===== */
        .earnings-section { flex: 1; padding: 40px 24px; }

        .page-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; margin-bottom: 28px; }
        .page-title { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin: 0; }
        .page-title i { color: var(--nav-accent); margin-right: 10px; }

        /* Stats Cards */
        .stats-row { display: flex; gap: 20px; margin-bottom: 32px; flex-wrap: wrap; }
        .stat-card {
            background: var(--bg-surface); border-radius: 24px; padding: 24px; flex: 1; min-width: 200px;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); transition: 0.2s;
        }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        
        .stat-icon { width: 50px; height: 50px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: 16px; }
        .stat-icon.total { background: rgba(217, 119, 6, 0.15); color: #d97706; }
        .stat-icon.pending { background: rgba(2, 132, 199, 0.15); color: #0284c7; }
        .stat-icon.completed { background: rgba(22, 163, 74, 0.15); color: #16a34a; }
        .stat-icon.bookings { background: rgba(100, 116, 139, 0.15); color: #64748b; }
        
        .stat-amount { font-size: 2rem; font-weight: 800; color: var(--text-primary); margin-bottom: 4px; }
        .stat-label { color: var(--text-secondary); font-size: 0.85rem; font-weight: 600; }
        .stat-sub { font-size: 0.75rem; color: var(--text-secondary); opacity: 0.8; margin-top: 8px; }

        /* Filter Tabs */
        .filter-tabs { display: flex; gap: 12px; margin-bottom: 28px; flex-wrap: wrap; }
        .filter-btn {
            padding: 8px 24px; border-radius: 40px; text-decoration: none; font-weight: 600; font-size: 0.9rem;
            transition: 0.2s; background: var(--bg-surface); color: var(--text-secondary); border: 1px solid var(--border-subtle);
        }
        .filter-btn:hover { transform: translateY(-2px); background: var(--bg-body); border-color: var(--accent); color: var(--text-primary); }
        .filter-btn.active { background: var(--accent); color: #0a0c10; border-color: var(--accent); }

        /* Chart Container */
        .chart-container { background: var(--bg-surface); border-radius: 24px; padding: 24px; margin-bottom: 32px; border: 1px solid var(--border-subtle); box-shadow: var(--shadow-card); }
        .chart-title { font-size: 1.2rem; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; }
        .chart-title i { color: var(--nav-accent); margin-right: 8px; }
        canvas { max-height: 300px; }

        /* Transactions Table */
        .transactions-container { background: var(--bg-surface); border-radius: 24px; padding: 24px; border: 1px solid var(--border-subtle); box-shadow: var(--shadow-card); }
        .table-title { font-size: 1.2rem; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; }
        .table-title i { color: var(--nav-accent); margin-right: 8px; }
        
        .table-custom { width: 100%; border-collapse: collapse; }
        .table-custom th { text-align: left; padding: 12px 8px; background: var(--bg-body); font-weight: 600; color: var(--text-primary); border-bottom: 2px solid var(--border-subtle); }
        .table-custom td { padding: 12px 8px; border-bottom: 1px solid var(--border-subtle); color: var(--text-secondary); }
        .table-custom tr:hover { background: var(--bg-body); }
        
        .status-active { background: rgba(22, 163, 74, 0.15); color: #16a34a; padding: 4px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 600; display: inline-block; }
        .status-completed { background: rgba(2, 132, 199, 0.15); color: #0284c7; padding: 4px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 600; display: inline-block; }
        .amount-positive { color: #16a34a; font-weight: 700; }

        /* Empty State */
        .empty-state { text-align: center; padding: 50px; }
        .empty-state i { font-size: 4rem; color: var(--nav-accent); opacity: 0.5; margin-bottom: 16px; }
        .empty-state h4 { font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }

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

        @media (max-width: 768px) {
            .navbar-brand img { width: 140px; }
            .nav-link { margin-left: 0; margin-top: 6px; }
            .theme-lang-controls { margin-left: 0; margin-top: 12px; }
            .profile-dropdown-wrapper { margin-left: 0; margin-top: 12px; }
            .earnings-section { padding: 30px 16px; }
            .page-title { font-size: 1.4rem; }
            .stats-row { flex-direction: column; }
            .stat-card { min-width: auto; }
            .table-custom, .table-custom thead, .table-custom tbody, .table-custom th, .table-custom td, .table-custom tr { display: block; }
            .table-custom tr { margin-bottom: 16px; border: 1px solid var(--border-subtle); border-radius: 16px; padding: 12px; background: var(--bg-surface); }
            .table-custom td { display: flex; justify-content: space-between; align-items: center; border: none; padding: 8px; }
            .table-custom td:before { content: attr(data-label); font-weight: 600; margin-right: 16px; color: var(--text-primary); }
            .table-custom th { display: none; }
            footer { padding: 20px 16px 16px; }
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

<!-- ===== STANDARDIZED NAVBAR ===== -->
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
                <li class="nav-item"><a class="nav-link" href="owner-dashboard.php"><?php echo htmlspecialchars($t['dash_nav_dashboard']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="my-products.php"><?php echo htmlspecialchars($t['dash_nav_products']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-message.php"><?php echo htmlspecialchars($t['dash_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-requests.php"><?php echo htmlspecialchars($t['dash_nav_requests']); ?></a></li>
                <li class="nav-item"><a class="nav-link active" href="owner-earnings.php"><?php echo htmlspecialchars($t['dash_nav_earnings']); ?></a></li>
                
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

                <!-- PROFILE DROPDOWN -->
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
                        <a href="logout.php" class="btn-logout">
                            <i class="fa-solid fa-arrow-right-from-bracket"></i> <?php echo htmlspecialchars($t['dash_logout']); ?>
                        </a>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ===== EARNINGS SECTION ===== -->
<section class="earnings-section">
    <div class="container">
        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-chart-line"></i> <?php echo htmlspecialchars($t['earn_title']); ?></h2>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?period=all" class="filter-btn <?php echo $period == 'all' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['earn_all_time']); ?></a>
            <a href="?period=today" class="filter-btn <?php echo $period == 'today' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['earn_today']); ?></a>
            <a href="?period=week" class="filter-btn <?php echo $period == 'week' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['earn_week']); ?></a>
            <a href="?period=month" class="filter-btn <?php echo $period == 'month' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['earn_month']); ?></a>
            <a href="?period=year" class="filter-btn <?php echo $period == 'year' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['earn_year']); ?></a>
        </div>

        <!-- Stats Cards -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon total">
                    <i class="fas fa-chart-simple fa-xl"></i>
                </div>
                <div class="stat-amount"><?php echo number_format($total_earnings, 0); ?> FRw</div>
                <div class="stat-label"><?php echo htmlspecialchars($t['earn_total']); ?></div>
                <div class="stat-sub"><?php echo sprintf(htmlspecialchars($t['earn_from_rentals']), $total_bookings); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon pending">
                    <i class="fas fa-clock fa-xl"></i>
                </div>
                <div class="stat-amount"><?php echo number_format($pending_earnings, 0); ?> FRw</div>
                <div class="stat-label"><?php echo htmlspecialchars($t['earn_pending']); ?></div>
                <div class="stat-sub"><?php echo sprintf(htmlspecialchars($t['earn_from_active']), $active_rentals); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon completed">
                    <i class="fas fa-check-circle fa-xl"></i>
                </div>
                <div class="stat-amount"><?php echo number_format($completed_earnings, 0); ?> FRw</div>
                <div class="stat-label"><?php echo htmlspecialchars($t['earn_completed']); ?></div>
                <div class="stat-sub"><?php echo htmlspecialchars($t['earn_received']); ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon bookings">
                    <i class="fas fa-calendar-check fa-xl"></i>
                </div>
                <div class="stat-amount"><?php echo $total_bookings; ?></div>
                <div class="stat-label"><?php echo htmlspecialchars($t['earn_bookings']); ?></div>
                <div class="stat-sub"><?php echo sprintf(htmlspecialchars($t['earn_active_now']), $active_rentals); ?></div>
            </div>
        </div>

        <!-- Monthly Earnings Chart -->
        <?php if(count($monthly_earnings) > 0): ?>
        <div class="chart-container">
            <div class="chart-title"><i class="fas fa-chart-column"></i> <?php echo htmlspecialchars($t['earn_chart_title']); ?></div>
            <canvas id="earningsChart" width="400" height="200"></canvas>
        </div>
        <?php endif; ?>

        <!-- Recent Transactions -->
        <div class="transactions-container">
            <div class="table-title"><i class="fas fa-history"></i> <?php echo htmlspecialchars($t['earn_recent_trans']); ?></div>
            
            <?php if(count($transactions) > 0): ?>
                <table class="table-custom">
                    <thead>
                        <tr>
                            <th><?php echo htmlspecialchars($t['earn_col_booking']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_customer']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_product']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_duration']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_amount']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_status']); ?></th>
                            <th><?php echo htmlspecialchars($t['earn_col_date']); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($transactions as $transaction): ?>
                            <tr>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_booking']); ?>"><code><?php echo htmlspecialchars($transaction['booking_id']); ?></code></td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_customer']); ?>"><?php echo htmlspecialchars($transaction['customer_name']); ?></td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_product']); ?>"><?php echo htmlspecialchars($transaction['product_name']); ?></td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_duration']); ?>"><?php echo htmlspecialchars($transaction['duration_text'] ?? $transaction['duration_value'] . ' ' . $transaction['duration_unit']); ?></td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_amount']); ?>" class="amount-positive"><?php echo number_format($transaction['total_price'], 0); ?> FRw</td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_status']); ?>">
                                    <span class="status-<?php echo $transaction['status']; ?>">
                                        <?php 
                                            if($transaction['status'] == 'active') echo htmlspecialchars($t['earn_status_active']);
                                            elseif($transaction['status'] == 'completed') echo htmlspecialchars($t['earn_status_completed']);
                                            else echo ucfirst($transaction['status']); 
                                        ?>
                                    </span>
                                </td>
                                <td data-label="<?php echo htmlspecialchars($t['earn_col_date']); ?>"><?php echo date('d M Y', strtotime($transaction['created_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-receipt"></i>
                    <h4><?php echo htmlspecialchars($t['earn_no_trans']); ?></h4>
                    <p class="text-muted"><?php echo htmlspecialchars($t['earn_no_trans_desc']); ?></p>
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
        updateChartTheme();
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
        document.getElementById('profileMenu').classList.remove('show');
        menu.classList.toggle('show');
        btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }

    // Profile Menu Logic
    function toggleProfileMenu(e) {
        e.stopPropagation();
        const menu = document.getElementById('profileMenu');
        const btn = document.getElementById('profileBtn');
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

    // ===== CHART LOGIC =====
    let earningsChartInstance = null;

    function updateChartTheme() {
        if (!earningsChartInstance) return;
        
        const isDark = document.body.classList.contains('dark-theme');
        const textColor = isDark ? '#cbd5e1' : '#334155';
        const gridColor = isDark ? '#334155' : '#e2e8f0';

        earningsChartInstance.options.scales.x.ticks.color = textColor;
        earningsChartInstance.options.scales.x.grid.color = gridColor;
        earningsChartInstance.options.scales.y.ticks.color = textColor;
        earningsChartInstance.options.scales.y.grid.color = gridColor;
        earningsChartInstance.options.plugins.legend.labels.color = textColor;
        
        earningsChartInstance.update();
    }

    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();

        <?php if(count($monthly_earnings) > 0): ?>
        const ctx = document.getElementById('earningsChart').getContext('2d');
        const chartData = <?php 
            $months = array_reverse($monthly_earnings);
            $labels = array_column($months, 'month');
            $values = array_column($months, 'earnings');
            echo json_encode(['labels' => $labels, 'values' => $values]);
        ?>;
        
        const isDark = document.body.classList.contains('dark-theme');
        const textColor = isDark ? '#cbd5e1' : '#334155';
        const gridColor = isDark ? '#334155' : '#e2e8f0';

        earningsChartInstance = new Chart(ctx, {
            type: 'bar',
            data: {
                labels: chartData.labels,
                datasets: [{
                    label: '<?php echo htmlspecialchars($t['earn_chart_label']); ?>',
                    data: chartData.values,
                    backgroundColor: 'rgba(255, 215, 102, 0.7)',
                    borderColor: '#FFD966',
                    borderWidth: 2,
                    borderRadius: 8,
                    barPercentage: 0.6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { color: textColor }
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.raw.toLocaleString() + ' FRw';
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        ticks: { color: textColor },
                        grid: { color: gridColor, display: false }
                    },
                    y: {
                        beginAtZero: true,
                        ticks: {
                            color: textColor,
                            callback: function(value) {
                                return value.toLocaleString() + ' FRw';
                            }
                        },
                        grid: { color: gridColor }
                    }
                }
            }
        });
        <?php endif; ?>
    });
</script>

</body>
</html>