<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != "customer") {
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

$customer_id = $_SESSION['user_id'];

/* =========================
   FETCH CUSTOMER PROFILE
========================= */
$stmtUser = $conn->prepare("SELECT fullname, profile_picture FROM users WHERE id = ?");
$stmtUser->bind_param("i", $customer_id);
$stmtUser->execute();
$user = $stmtUser->get_result()->fetch_assoc();

$fullname = $user['fullname'] ?? 'User';
$profile_picture = $user['profile_picture'] ?? '';

$name_parts = explode(' ', trim($fullname));
$initials = strtoupper(substr($name_parts[0], 0, 1));
if (count($name_parts) > 1) {
    $initials .= strtoupper(substr(end($name_parts), 0, 1));
}

/* =========================
   FETCH SUMMARY STATS
========================= */
// Total Spent (Active + Completed)
$sumStmt = $conn->prepare("SELECT SUM(total_price) as total FROM bookings WHERE customer_id = ? AND status IN ('active', 'completed')");
$sumStmt->bind_param("i", $customer_id);
$sumStmt->execute();
$total_spent = $sumStmt->get_result()->fetch_assoc()['total'] ?? 0;

// Total Rentals
$countStmt = $conn->prepare("SELECT COUNT(*) as count FROM bookings WHERE customer_id = ?");
$countStmt->bind_param("i", $customer_id);
$countStmt->execute();
$total_rentals = $countStmt->get_result()->fetch_assoc()['count'] ?? 0;

/* =========================
   FETCH MONTHLY CHART DATA
========================= */
$chartStmt = $conn->prepare("
    SELECT DATE_FORMAT(created_at, '%M %Y') as month, 
           DATE_FORMAT(created_at, '%Y-%m') as month_key, 
           SUM(total_price) as amount 
    FROM bookings 
    WHERE customer_id = ? AND status IN ('active', 'completed') 
    GROUP BY DATE_FORMAT(created_at, '%Y-%m') 
    ORDER BY created_at ASC 
    LIMIT 12
");
$chartStmt->bind_param("i", $customer_id);
$chartStmt->execute();
$chart_data = $chartStmt->get_result()->fetch_all(MYSQLI_ASSOC);

$chart_labels = [];
$chart_values = [];
foreach ($chart_data as $row) {
    $chart_labels[] = $row['month'];
    $chart_values[] = $row['amount'];
}

/* =========================
   FETCH BOOKINGS LIST
========================= */
$listStmt = $conn->prepare("
    SELECT b.*, p.image as product_image
    FROM bookings b
    LEFT JOIN products p ON b.product_id = p.id
    WHERE b.customer_id = ?
    ORDER BY b.created_at DESC
");
$listStmt->bind_param("i", $customer_id);
$listStmt->execute();
$bookings = $listStmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['cust_pay_title']); ?></title>

    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link rel="apple-touch-icon" sizes="512x512" href="lendlink.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <style>
        /* ===== THEME VARIABLES ===== */
        :root {
            --bg-body: #f8fafc; --bg-surface: #ffffff; --bg-navbar: #ffffff; --bg-footer: #ffffff;
            --text-primary: #0f172a; --text-secondary: #334155; --text-navbar: #0f172a;
            --nav-accent: #b8860b; --accent: #FFD966; --accent-hover: #ffcd42; --border-subtle: #f0f2f5;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.06); --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.12);
            --transition-speed: 0.3s;
            
            /* Chart colors */
            --chart-text: #334155;
            --chart-grid: #e2e8f0;
        }
        body.dark-theme {
            --bg-body: #0f172a; --bg-surface: #1e293b; --bg-navbar: #0f172a; --bg-footer: #0f172a;
            --text-primary: #f8fafc; --text-secondary: #cbd5e1; --text-navbar: #f8fafc;
            --nav-accent: #FFD966; --border-subtle: #334155;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.4); --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.6);
            
            /* Chart colors */
            --chart-text: #cbd5e1;
            --chart-grid: #334155;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-body); color: var(--text-primary); display: flex; flex-direction: column; min-height: 100vh; transition: background var(--transition-speed) ease, color var(--transition-speed) ease; }

        /* Navbar */
        .navbar { background: var(--bg-navbar) !important; padding: 14px 32px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08); border-bottom: 1px solid rgba(255,215,0,0.15); position: sticky; top: 0; z-index: 1030; transition: background var(--transition-speed) ease; }
        .navbar-toggler { border-color: rgba(255,215,0,0.4); }
        body.dark-theme .navbar-toggler-icon { filter: invert(1); }
        .navbar-brand img { width: 170px; transition: transform 0.2s; }
        .navbar-brand:hover img { transform: scale(1.02); }
        .nav-link { color: var(--text-navbar) !important; margin-left: 16px; font-weight: 500; font-size: 0.95rem; transition: color 0.2s; }
        .nav-link:hover { color: var(--nav-accent) !important; transform: translateY(-1px); }
        .nav-link.active { color: var(--nav-accent) !important; border-bottom: 2px solid var(--nav-accent); }

        /* Controls */
        .theme-lang-controls { display: flex; align-items: center; gap: 12px; margin-left: 16px; }
        .btn-icon { background: transparent; border: 1px solid rgba(255,215,0,0.4); color: var(--text-navbar); border-radius: 50%; width: 38px; height: 38px; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; padding: 0; }
        .btn-icon:hover, .btn-icon:focus-visible { background: rgba(255,215,0,0.15); border-color: var(--accent); color: var(--nav-accent); outline: none; }
        .btn-icon i { font-size: 1.1rem; }
        .lang-dropdown { position: relative; display: inline-block; }
        .btn-lang { width: auto; border-radius: 40px; padding: 0 14px; gap: 8px; }
        .btn-lang .lang-code { font-weight: 700; font-size: 0.85rem; }
        .btn-lang .lang-caret { font-size: 0.7rem; transition: transform 0.2s; }
        .lang-dropdown:has(.lang-menu.show) .lang-caret { transform: rotate(180deg); }
        .lang-menu { display: none; position: absolute; top: 120%; right: 0; background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 12px; box-shadow: 0 12px 26px rgba(0,0,0,0.2); min-width: 160px; z-index: 1050; overflow: hidden; }
        .lang-menu.show { display: block; animation: fadeSlide 0.2s ease; }
        @keyframes fadeSlide { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .lang-menu a { display: flex; align-items: center; padding: 10px 16px; color: var(--text-primary); text-decoration: none; font-size: 0.9rem; font-weight: 500; transition: background 0.15s; }
        .lang-menu a:hover, .lang-menu a.active { background: rgba(255,215,0,0.15); color: var(--nav-accent); }
        .lang-menu a.active { font-weight: 700; }

        /* Profile Dropdown */
        .profile-dropdown-wrapper { position: relative; margin-left: 16px; }
        .profile-trigger { display: flex; align-items: center; gap: 8px; cursor: pointer; border: none; background: transparent; padding: 0; }
        .profile-initials { width: 40px; height: 40px; border-radius: 50%; background: var(--accent); color: #0a0c10; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1rem; border: 2px solid transparent; transition: all 0.2s; }
        .profile-trigger:hover .profile-initials { border-color: var(--accent-hover); transform: scale(1.05); }
        .profile-img { width: 40px; height: 40px; border-radius: 50%; border: 2px solid var(--accent); object-fit: cover; transition: transform 0.2s; }
        .profile-trigger:hover .profile-img { transform: scale(1.05); }
        .profile-menu { display: none; position: absolute; top: 130%; right: 0; background: var(--bg-surface); border: 1px solid var(--border-subtle); border-radius: 16px; box-shadow: 0 12px 30px rgba(0,0,0,0.15); min-width: 200px; z-index: 1050; overflow: hidden; animation: fadeSlide 0.2s ease; }
        .profile-menu.show { display: block; }
        .profile-menu-header { padding: 16px; border-bottom: 1px solid var(--border-subtle); background: var(--bg-body); }
        .profile-menu-header h6 { margin: 0; font-weight: 700; color: var(--text-primary); }
        .profile-menu-header p { margin: 0; font-size: 0.8rem; color: var(--text-secondary); }
        .profile-menu a { display: flex; align-items: center; gap: 12px; padding: 12px 16px; color: var(--text-primary); text-decoration: none; font-weight: 500; font-size: 0.9rem; transition: background 0.15s; }
        .profile-menu a:hover { background: rgba(255,215,0,0.1); color: var(--nav-accent); }
        .profile-menu a.btn-logout { color: #dc2626; border-top: 1px solid var(--border-subtle); }
        .profile-menu a.btn-logout:hover { background: rgba(220, 38, 38, 0.1); color: #b91c1c; }

        /* ===== MAIN CONTENT ===== */
        .payments-section { flex: 1; padding: 40px 24px; }
        .page-header { margin-bottom: 30px; }
        .page-title { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin-bottom: 8px; }
        .page-title i { color: var(--nav-accent); margin-right: 10px; }
        .page-subtitle { color: var(--text-secondary); font-size: 0.95rem; }

        /* Stats Cards */
        .stats-row { display: flex; gap: 20px; margin-bottom: 30px; flex-wrap: wrap; }
        .stat-card { background: var(--bg-surface); border-radius: 20px; padding: 24px; flex: 1; min-width: 200px; box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); display: flex; align-items: center; gap: 16px; transition: 0.2s; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        .stat-icon { width: 60px; height: 60px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 1.8rem; }
        .stat-icon.money { background: rgba(34, 197, 94, 0.15); color: #16a34a; }
        .stat-icon.count { background: rgba(79, 70, 229, 0.15); color: #4f46e5; }
        .stat-info h3 { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin: 0 0 4px 0; }
        .stat-info p { color: var(--text-secondary); margin: 0; font-size: 0.9rem; font-weight: 600; }

        /* Chart Container */
        .chart-container { background: var(--bg-surface); border-radius: 24px; padding: 24px; margin-bottom: 30px; border: 1px solid var(--border-subtle); box-shadow: var(--shadow-card); }
        .chart-title { font-size: 1.2rem; font-weight: 700; color: var(--text-primary); margin-bottom: 20px; display: flex; align-items: center; gap: 10px; }
        .chart-title i { color: var(--nav-accent); }
        canvas { max-height: 300px; }

        /* List Container */
        .list-container { background: var(--bg-surface); border-radius: 24px; padding: 24px; border: 1px solid var(--border-subtle); box-shadow: var(--shadow-card); }
        
        .payment-item {
            display: flex; align-items: center; gap: 16px; padding: 16px;
            border-bottom: 1px solid var(--border-subtle); transition: 0.2s;
        }
        .payment-item:last-child { border-bottom: none; }
        .payment-item:hover { background: var(--bg-body); border-radius: 12px; }

        .pay-img { width: 60px; height: 60px; border-radius: 12px; object-fit: contain; background: var(--bg-body); border: 1px solid var(--border-subtle); flex-shrink: 0; padding: 4px; }
        
        .pay-details { flex: 1; min-width: 150px; }
        .pay-title { font-weight: 700; color: var(--text-primary); font-size: 1.05rem; margin-bottom: 4px; }
        .pay-meta { font-size: 0.8rem; color: var(--text-secondary); display: flex; gap: 12px; flex-wrap: wrap; }
        .pay-meta i { color: var(--nav-accent); margin-right: 4px; }
        
        .pay-amount { text-align: right; min-width: 120px; }
        .pay-price { font-size: 1.2rem; font-weight: 800; color: var(--text-primary); }
        .pay-status { font-size: 0.75rem; font-weight: 700; padding: 4px 10px; border-radius: 20px; margin-top: 4px; display: inline-block; }
        .status-active { background: rgba(34, 197, 94, 0.15); color: #16a34a; }
        .status-completed { background: rgba(2, 132, 199, 0.15); color: #0284c7; }
        .status-cancelled { background: rgba(239, 68, 68, 0.15); color: #dc2626; }

        .empty-state { background: var(--bg-surface); border-radius: 24px; padding: 60px 30px; text-align: center; border: 1px dashed var(--border-subtle); }
        .empty-state i { font-size: 5rem; color: var(--nav-accent); opacity: 0.3; margin-bottom: 20px; }
        .empty-state h3 { font-weight: 800; color: var(--text-primary); margin-bottom: 10px; }
        .empty-state p { color: var(--text-secondary); font-size: 1.05rem; }

        /* Footer */
        footer { background: var(--bg-footer); color: var(--text-navbar); margin-top: auto; padding: 24px 24px 18px; text-align: center; border-top: 1px solid var(--border-subtle); transition: background var(--transition-speed) ease; }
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
            .payments-section { padding: 30px 16px; }
            .payment-item { flex-direction: column; text-align: center; gap: 10px; }
            .pay-amount { text-align: center; width: 100%; }
            .pay-meta { justify-content: center; }
            footer { padding: 20px 16px 16px; }
        }
    </style>
    <script>
        (function() { try { if (localStorage.getItem('lendlink-theme') === 'dark') { document.documentElement.classList.add('dark-theme'); document.body.classList.add('dark-theme'); } } catch (e) {} })();
    </script>
</head>
<body>

<!-- NAVBAR -->
<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="customer-dashboard.php"><img src="lendlink.png" alt="LendLink Logo"></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="customer-dashboard.php"><?php echo htmlspecialchars($t['cust_nav_dashboard']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="browse-products.php"><?php echo htmlspecialchars($t['cust_nav_products']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="customer-requests.php"><?php echo htmlspecialchars($t['cust_nav_requests']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="customer-message.php"><?php echo htmlspecialchars($t['cust_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link active" href="customer-payments.php"><?php echo htmlspecialchars($t['cust_nav_payments']); ?></a></li>
                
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

                <li class="nav-item profile-dropdown-wrapper">
                    <button class="profile-trigger" onclick="toggleProfileMenu(event)" aria-haspopup="true" aria-expanded="false" id="profileBtn">
                        <?php if(!empty($profile_picture)): ?>
                            <img src="<?php echo htmlspecialchars($profile_picture); ?>" class="profile-img" alt="Profile">
                        <?php else: ?>
                            <div class="profile-initials"><?php echo htmlspecialchars($initials); ?></div>
                        <?php endif; ?>
                    </button>
                    <div class="profile-menu" id="profileMenu">
                        <div class="profile-menu-header">
                            <h6><?php echo htmlspecialchars($fullname); ?></h6>
                            <p>Customer Account</p>
                        </div>
                        <a href="customer_profile.php"><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($t['cust_prof_title']); ?></a>
                        <a href="logout.php" class="btn-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> <?php echo htmlspecialchars($t['dash_logout']); ?></a>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- MAIN CONTENT -->
<section class="payments-section">
    <div class="container">
        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-receipt"></i> <?php echo htmlspecialchars($t['cust_pay_title']); ?></h2>
            <p class="page-subtitle"><?php echo htmlspecialchars($t['cust_pay_subtitle']); ?></p>
        </div>

        <!-- Stats Row -->
        <div class="stats-row">
            <div class="stat-card">
                <div class="stat-icon money"><i class="fas fa-wallet"></i></div>
                <div class="stat-info">
                    <h3><?php echo number_format($total_spent, 0); ?> FRw</h3>
                    <p><?php echo htmlspecialchars($t['cust_pay_total_spent']); ?></p>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon count"><i class="fas fa-box-open"></i></div>
                <div class="stat-info">
                    <h3><?php echo $total_rentals; ?></h3>
                    <p><?php echo htmlspecialchars($t['cust_pay_total_rentals']); ?></p>
                </div>
            </div>
        </div>

        <!-- Chart Section -->
        <?php if(count($chart_data) > 0): ?>
        <div class="chart-container">
            <div class="chart-title"><i class="fas fa-chart-line"></i> <?php echo htmlspecialchars($t['cust_pay_chart_title']); ?></div>
            <canvas id="paymentsChart"></canvas>
        </div>
        <?php endif; ?>

        <!-- List Section -->
        <div class="list-container">
            <?php if(count($bookings) > 0): ?>
                <?php foreach($bookings as $b): ?>
                    <div class="payment-item">
                        <?php if(!empty($b['product_image'])): ?>
                            <img src="<?php echo htmlspecialchars($b['product_image']); ?>" class="pay-img" alt="Product">
                        <?php else: ?>
                            <div class="pay-img d-flex align-items-center justify-content-center">
                                <i class="fas fa-box fa-2x" style="color: var(--border-subtle);"></i>
                            </div>
                        <?php endif; ?>

                        <div class="pay-details">
                            <div class="pay-title"><?php echo htmlspecialchars($b['product_name']); ?></div>
                            <div class="pay-meta">
                                <span><i class="fas fa-store"></i> <?php echo htmlspecialchars($t['cust_pay_col_owner']); ?>: <?php echo htmlspecialchars($b['owner_name']); ?></span>
                                <span><i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($t['cust_pay_col_date']); ?>: <?php echo date('d M Y', strtotime($b['created_at'])); ?></span>
                                <span><i class="fas fa-clock"></i> <?php echo htmlspecialchars($b['duration_text']); ?></span>
                            </div>
                        </div>

                        <div class="pay-amount">
                            <div class="pay-price"><?php echo number_format($b['total_price'], 0); ?> FRw</div>
                            <?php 
                                $status_class = 'status-active';
                                $status_text = $t['cust_pay_status_active'];
                                if($b['status'] == 'completed') { $status_class = 'status-completed'; $status_text = $t['cust_pay_status_completed']; }
                                elseif($b['status'] == 'cancelled') { $status_class = 'status-cancelled'; $status_text = $t['cust_pay_status_cancelled']; }
                            ?>
                            <span class="pay-status <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-receipt"></i>
                    <h3><?php echo htmlspecialchars($t['cust_pay_empty']); ?></h3>
                    <p><?php echo htmlspecialchars($t['cust_pay_empty_desc']); ?></p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- FOOTER -->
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
        const body = document.body; const icon = document.getElementById('themeIcon');
        body.classList.toggle('dark-theme');
        if (body.classList.contains('dark-theme')) { icon.className = 'fa-solid fa-sun'; localStorage.setItem('lendlink-theme', 'dark'); } 
        else { icon.className = 'fa-solid fa-moon'; localStorage.setItem('lendlink-theme', 'light'); }
        updateChartTheme();
    }
    function applySavedTheme() {
        if (localStorage.getItem('lendlink-theme') === 'dark') { document.body.classList.add('dark-theme'); document.getElementById('themeIcon').className = 'fa-solid fa-sun'; } 
        else { document.getElementById('themeIcon').className = 'fa-solid fa-moon'; }
    }
    
    // Language Logic
    function toggleLangMenu(e) {
        e.stopPropagation(); const menu = document.getElementById('langMenu'); const btn = document.getElementById('langBtn');
        document.getElementById('profileMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }
    function toggleProfileMenu(e) {
        e.stopPropagation(); const menu = document.getElementById('profileMenu'); const btn = document.getElementById('profileBtn');
        document.getElementById('langMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }
    document.addEventListener('click', function(e) {
        const langMenu = document.getElementById('langMenu'); const langBtn = document.getElementById('langBtn');
        const profileMenu = document.getElementById('profileMenu'); const profileBtn = document.getElementById('profileBtn');
        if (!e.target.closest('.lang-dropdown') && langMenu.classList.contains('show')) { langMenu.classList.remove('show'); langBtn.setAttribute('aria-expanded', 'false'); }
        if (!e.target.closest('.profile-dropdown-wrapper') && profileMenu.classList.contains('show')) { profileMenu.classList.remove('show'); profileBtn.setAttribute('aria-expanded', 'false'); }
    });

    // ===== CHART LOGIC =====
    let spendingChart = null;

    function updateChartTheme() {
        if (!spendingChart) return;
        
        const isDark = document.body.classList.contains('dark-theme');
        const textColor = isDark ? '#cbd5e1' : '#334155';
        const gridColor = isDark ? '#334155' : '#e2e8f0';

        spendingChart.options.scales.x.ticks.color = textColor;
        spendingChart.options.scales.x.grid.color = gridColor;
        spendingChart.options.scales.y.ticks.color = textColor;
        spendingChart.options.scales.y.grid.color = gridColor;
        spendingChart.options.plugins.legend.labels.color = textColor;
        
        spendingChart.update();
    }

    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();

        <?php if(count($chart_data) > 0): ?>
        const ctx = document.getElementById('paymentsChart').getContext('2d');
        const labels = <?php echo json_encode($chart_labels); ?>;
        const values = <?php echo json_encode($chart_values); ?>;
        
        const isDark = document.body.classList.contains('dark-theme');
        const textColor = isDark ? '#cbd5e1' : '#334155';
        const gridColor = isDark ? '#334155' : '#e2e8f0';

        spendingChart = new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: '<?php echo htmlspecialchars($t['cust_pay_chart_label']); ?>',
                    data: values,
                    backgroundColor: 'rgba(255, 215, 102, 0.2)',
                    borderColor: '#FFD966',
                    borderWidth: 3,
                    pointBackgroundColor: '#b8860b',
                    pointBorderColor: '#fff',
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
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