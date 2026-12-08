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
    
    // Preserve the request_id when changing language
    $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
    if (isset($_GET['id'])) {
        $redirect_url .= "?id=" . urlencode($_GET['id']);
    }
    header("Location: " . $redirect_url);
    exit;
}
$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$t = file_exists($lang_file) ? include($lang_file) : include(__DIR__ . "/lang/en.php");

$customer_id = $_SESSION['user_id'];

/* =========================
   GET CUSTOMER INFO
========================= */
$stmtCustomer = $conn->prepare("SELECT fullname, email, phone, profile_picture FROM users WHERE id = ?");
$stmtCustomer->bind_param("i", $customer_id);
$stmtCustomer->execute();
$customer = $stmtCustomer->get_result()->fetch_assoc();

if (!$customer) {
    die("Customer not found");
}

$fullname = $customer['fullname'];
$profile_picture = $customer['profile_picture'] ?? '';
$name_parts = explode(' ', trim($fullname));
$initials = strtoupper(substr($name_parts[0], 0, 1));
if (count($name_parts) > 1) {
    $initials .= strtoupper(substr(end($name_parts), 0, 1));
}

/* =========================
   VALIDATE REQUEST ID
========================= */
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: customer-requests.php");
    exit;
}

$request_id = intval($_GET['id']);

/* FETCH REQUEST DETAILS */
$stmtReq = $conn->prepare("
    SELECT r.*, p.image as product_image, p.price as price_day, p.price_hour, p.price_week, p.location
    FROM rental_requests r
    JOIN products p ON r.product_id = p.id
    WHERE r.id = ? AND r.customer_id = ?
");
$stmtReq->bind_param("ii", $request_id, $customer_id);
$stmtReq->execute();
$request = $stmtReq->get_result()->fetch_assoc();

if (!$request) {
    die("Request not found.");
}

// Cannot edit approved or completed requests
if ($request['status'] == 'approved') {
    $_SESSION['req_error'] = $t['req_edit_err_approved'];
    header("Location: customer-requests.php");
    exit;
}

$error = "";

/* =========================
   HANDLE UPDATE
========================= */
if (isset($_POST['update_request'])) {
    $duration_value = intval($_POST['duration_value']);
    $duration_unit = $_POST['duration_unit'];
    $requested_quantity = intval($_POST['requested_quantity']);
    $message = trim($_POST['message']);
    
    // Get product max quantity
    $maxQtyStmt = $conn->prepare("SELECT quantity FROM products WHERE id = ?");
    $maxQtyStmt->bind_param("i", $request['product_id']);
    $maxQtyStmt->execute();
    $max_qty = $maxQtyStmt->get_result()->fetch_assoc()['quantity'] ?? 1;

    if ($requested_quantity > $max_qty) {
        $error = "Sorry, only <strong>{$max_qty}</strong> item(s) available.";
    } else {
        // Recalculate price based on the product's specific pricing
        $price_per_day = $request['price_day'];
        $price_hour = !empty($request['price_hour']) ? $request['price_hour'] : ($price_per_day / 24);
        $price_week = !empty($request['price_week']) ? $request['price_week'] : ($price_per_day * 7);

        $total_price = 0;
        $duration_text = "";

        if ($duration_unit == 'hours') {
            $total_price = $price_hour * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' hour(s)';
        } elseif ($duration_unit == 'weeks') {
            $total_price = $price_week * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' week(s)';
        } else {
            $total_price = $price_per_day * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' day(s)';
        }

        $updateStmt = $conn->prepare("
            UPDATE rental_requests 
            SET duration_value=?, duration_unit=?, duration_text=?, requested_quantity=?, total_price=?, message=?, request_date=NOW()
            WHERE id=? AND customer_id=?
        ");
        $updateStmt->bind_param("issidsii", 
            $duration_value, $duration_unit, $duration_text, 
            $requested_quantity, $total_price, $message, 
            $request_id, $customer_id
        );

        if ($updateStmt->execute()) {
            $_SESSION['req_success'] = $t['req_edit_success'];
            header("Location: customer-requests.php");
            exit;
        } else {
            $error = "Failed to update request.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['req_edit_page_title']); ?></title>

    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link rel="apple-touch-icon" sizes="512x512" href="lendlink.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">

    <style>
        /* ===== THEME VARIABLES ===== */
        :root {
            --bg-body: #f8fafc; --bg-surface: #ffffff; --bg-navbar: #ffffff; --bg-footer: #ffffff;
            --text-primary: #0f172a; --text-secondary: #334155; --text-navbar: #0f172a;
            --nav-accent: #b8860b; --accent: #FFD966; --accent-hover: #ffcd42; --border-subtle: #f0f2f5;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.06); --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.12);
            --transition-speed: 0.3s;
        }
        body.dark-theme {
            --bg-body: #0f172a; --bg-surface: #1e293b; --bg-navbar: #0f172a; --bg-footer: #0f172a;
            --text-primary: #f8fafc; --text-secondary: #cbd5e1; --text-navbar: #f8fafc;
            --nav-accent: #FFD966; --border-subtle: #334155;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.4); --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.6);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-body); color: var(--text-primary); display: flex; flex-direction: column; min-height: 100vh; transition: background var(--transition-speed) ease, color var(--transition-speed) ease; }

        /* FIX FOR READONLY INPUTS */
        input, textarea, select, .form-control { color: var(--text-primary) !important; background-color: var(--bg-body) !important; }
        input[readonly], .form-control[readonly] { background-color: var(--bg-body) !important; color: var(--text-primary) !important; opacity: 1 !important; }
        .form-control::placeholder { color: var(--text-secondary) !important; opacity: 0.7; }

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

        /* Main Content */
        .request-section { flex: 1; padding: 50px 24px; }
        .request-card { background: var(--bg-surface); border-radius: 28px; padding: 40px; box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); max-width: 750px; margin: 0 auto; transition: all 0.3s; }
        .request-card:hover { box-shadow: var(--shadow-hover); }

        .page-title { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin-bottom: 8px; }
        .page-title i { color: var(--nav-accent); margin-right: 10px; }
        .page-subtitle { color: var(--text-secondary); font-size: 0.95rem; margin-bottom: 28px; padding-bottom: 16px; border-bottom: 1px solid var(--border-subtle); }
        
        .btn-back { background: var(--bg-body); color: var(--text-primary); border: 1px solid var(--border-subtle); padding: 10px 20px; border-radius: 40px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; margin-bottom: 24px; transition: 0.2s; }
        .btn-back:hover { background: var(--border-subtle); transform: translateX(-3px); color: var(--text-primary); }

        /* Product Info */
        .product-info { background: var(--bg-body); padding: 24px; border-radius: 20px; margin-bottom: 28px; border: 1px dashed var(--border-subtle); display: flex; align-items: center; gap: 20px; }
        
        .prod-img { width: 80px; height: 80px; border-radius: 12px; object-fit: contain; background: var(--bg-surface); border: 1px solid var(--border-subtle); flex-shrink: 0; }
        
        .product-name { font-size: 1.2rem; font-weight: 800; color: var(--text-primary); margin-bottom: 4px; }
        .product-meta { font-size: 0.85rem; color: var(--text-secondary); font-weight: 600; }
        .product-meta i { color: var(--nav-accent); margin-right: 4px; }

        /* Messages */
        .error-box { background: rgba(239, 68, 68, 0.1); border-left: 4px solid #dc2626; padding: 16px 20px; border-radius: 12px; margin-bottom: 24px; color: #dc2626; font-weight: 500; }
        
        /* Form */
        .form-label { font-weight: 700; margin-bottom: 8px; color: var(--text-primary); font-size: 0.9rem; }
        .form-control, .form-select { border-radius: 48px; padding: 14px 20px; border: 1px solid var(--border-subtle); background: var(--bg-body); color: var(--text-primary); transition: 0.2s; }
        .form-control:focus, .form-select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(255,215,102,0.2); background: var(--bg-surface); outline: none; }
        textarea.form-control { border-radius: 24px; resize: vertical; }
        
        .duration-group { display: flex; gap: 12px; }
        .duration-group .form-control { flex: 2; }
        .duration-group .form-select { flex: 1.5; }
        
        .price-preview { background: rgba(255, 215, 102, 0.15); padding: 16px 24px; border-radius: 48px; margin-top: 16px; font-size: 1.1rem; font-weight: 700; color: var(--text-primary); border: 1px solid var(--accent); display: flex; align-items: center; }
        .price-preview i { color: var(--nav-accent); margin-right: 12px; font-size: 1.3rem; }
        
        .btn-send { background: var(--accent); border: none; width: 100%; padding: 16px; border-radius: 48px; font-weight: 800; color: #0a0c10; font-size: 1.05rem; transition: 0.2s; margin-top: 24px; display: flex; justify-content: center; align-items: center; }
        .btn-send:hover { background: var(--accent-hover); transform: translateY(-2px); box-shadow: 0 6px 14px rgba(255,217,102,0.3); }
        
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
            .request-section { padding: 30px 16px; }
            .request-card { padding: 24px; }
            .page-title { font-size: 1.5rem; }
            .duration-group { flex-direction: column; }
            .product-info { flex-direction: column; text-align: center; }
            footer { padding: 20px 16px 16px; }
        }
    </style>
    <script>
        (function() { try { if (localStorage.getItem('lendlink-theme') === 'dark') { document.documentElement.classList.add('dark-theme'); document.body.classList.add('dark-theme'); } } catch (e) {} })();
    </script>
</head>
<body>

<!-- ===== NAVBAR ===== -->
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
                <li class="nav-item"><a class="nav-link active" href="customer-requests.php"><?php echo htmlspecialchars($t['cust_nav_requests']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="customer-message.php"><?php echo htmlspecialchars($t['cust_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="customer-payments.php"><?php echo htmlspecialchars($t['cust_nav_payments']); ?></a></li>
                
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
                            <a href="?lang=en&id=<?php echo $request_id; ?>" class="<?php echo $lang_code == 'en' ? 'active' : ''; ?>">English</a>
                            <a href="?lang=rw&id=<?php echo $request_id; ?>" class="<?php echo $lang_code == 'rw' ? 'active' : ''; ?>">Kinyarwanda</a>
                            <a href="?lang=sw&id=<?php echo $request_id; ?>" class="<?php echo $lang_code == 'sw' ? 'active' : ''; ?>">Kiswahili</a>
                            <a href="?lang=fr&id=<?php echo $request_id; ?>" class="<?php echo $lang_code == 'fr' ? 'active' : ''; ?>">Français</a>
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

<!-- ===== REQUEST EDIT SECTION ===== -->
<section class="request-section">
    <div class="container">
        <div class="request-card">
            
            <a href="customer-requests.php" class="btn-back"><i class="fas fa-arrow-left"></i> <?php echo htmlspecialchars($t['req_edit_back']); ?></a>
            
            <h2 class="page-title"><i class="fas fa-edit"></i> <?php echo htmlspecialchars($t['req_edit_page_title']); ?></h2>
            <div class="page-subtitle"><?php echo htmlspecialchars($t['req_edit_subtitle']); ?></div>

            <!-- ERROR MESSAGE -->
            <?php if(!empty($error)): ?>
                <div class="error-box">
                    <i class="fas fa-times-circle me-2"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <!-- PRODUCT INFO (Static) -->
            <div class="product-info">
                <?php if(!empty($request['product_image'])): ?>
                    <img src="<?php echo htmlspecialchars($request['product_image']); ?>" class="prod-img" alt="Product">
                <?php else: ?>
                    <div class="prod-img d-flex align-items-center justify-content-center">
                        <i class="fas fa-box fa-2x" style="color: var(--border-subtle);"></i>
                    </div>
                <?php endif; ?>
                
                <div>
                    <div class="product-name"><?php echo htmlspecialchars($request['product_name']); ?></div>
                    <div class="product-meta"><i class="fas fa-user"></i> <?php echo htmlspecialchars($t['req_rent_owner']); ?>: <?php echo htmlspecialchars($request['owner']); ?></div>
                </div>
            </div>

            <!-- EDIT FORM -->
            <form method="POST">
                <div class="row">
                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-cubes me-1"></i> <?php echo htmlspecialchars($t['req_rent_qty']); ?> <span class="text-danger">*</span></label>
                        <input type="number" name="requested_quantity" id="requestedQuantity" class="form-control" min="1" value="<?php echo htmlspecialchars($request['requested_quantity']); ?>" required>
                    </div>

                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-clock me-1"></i> <?php echo htmlspecialchars($t['req_rent_duration']); ?> <span class="text-danger">*</span></label>
                        <div class="duration-group">
                            <input type="number" name="duration_value" id="durationValue" class="form-control" placeholder="0" min="1" value="<?php echo htmlspecialchars($request['duration_value']); ?>" required>
                            <select name="duration_unit" id="durationUnit" class="form-select" required>
                                <option value="hours" <?php echo $request['duration_unit'] == 'hours' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_hours']); ?></option>
                                <option value="days" <?php echo $request['duration_unit'] == 'days' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_days']); ?></option>
                                <option value="weeks" <?php echo $request['duration_unit'] == 'weeks' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_weeks']); ?></option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="price-preview" id="pricePreview">
                    <i class="fas fa-calculator"></i> <?php echo htmlspecialchars($t['req_rent_total']); ?>: <span id="totalPriceDisplay" style="margin-left: 8px;">0</span> FRw
                </div>

                <div class="mb-4 mt-4">
                    <label class="form-label"><i class="fas fa-comment me-1"></i> <?php echo htmlspecialchars($t['req_rent_msg']); ?></label>
                    <textarea name="message" class="form-control" rows="4" placeholder="<?php echo htmlspecialchars($t['req_rent_msg_ph']); ?>"><?php echo htmlspecialchars($request['message']); ?></textarea>
                </div>

                <button type="submit" name="update_request" class="btn-send">
                    <i class="fas fa-save me-2"></i> <?php echo htmlspecialchars($t['req_edit_btn']); ?>
                </button>
            </form>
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
        const body = document.body; const icon = document.getElementById('themeIcon');
        body.classList.toggle('dark-theme');
        if (body.classList.contains('dark-theme')) { icon.className = 'fa-solid fa-sun'; localStorage.setItem('lendlink-theme', 'dark'); } 
        else { icon.className = 'fa-solid fa-moon'; localStorage.setItem('lendlink-theme', 'light'); }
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

    // ===== PRICE CALCULATION LOGIC =====
    const priceDay = <?php echo $request['price_day']; ?>;
    const priceHour = <?php echo !empty($request['price_hour']) ? $request['price_hour'] : ($request['price_day'] / 24); ?>;
    const priceWeek = <?php echo !empty($request['price_week']) ? $request['price_week'] : ($request['price_day'] * 7); ?>;
    
    function calculateTotal() {
        let durationValue = parseFloat(document.getElementById('durationValue').value) || 0;
        let durationUnit = document.getElementById('durationUnit').value;
        let quantity = parseInt(document.getElementById('requestedQuantity').value) || 1;
        let total = 0;
        
        if (durationValue > 0) {
            if (durationUnit === 'hours') {
                total = priceHour * durationValue * quantity;
            } else if (durationUnit === 'weeks') {
                total = priceWeek * durationValue * quantity;
            } else { // days
                total = priceDay * durationValue * quantity;
            }
        }
        
        document.getElementById('totalPriceDisplay').innerText = Math.round(total).toLocaleString();
    }
    
    if(document.getElementById('requestedQuantity')) {
        document.getElementById('requestedQuantity').addEventListener('input', calculateTotal);
        document.getElementById('durationValue').addEventListener('input', calculateTotal);
        document.getElementById('durationUnit').addEventListener('change', calculateTotal);
        calculateTotal(); // Run on page load to pre-fill the price
    }

    // Init
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>
</body>
</html>