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

// Logged in owner name
$owner = $_SESSION['name'];

// DELETE PRODUCT
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $product_id = $_GET['delete'];
    $delete_sql = "DELETE FROM products WHERE id = ? AND owner = ?";
    $delete_stmt = $conn->prepare($delete_sql);
    $delete_stmt->bind_param("is", $product_id, $owner);
    $delete_stmt->execute();
    header("Location: my-products.php");
    exit;
}

// FETCH PRODUCTS OF LOGGED IN OWNER
$sql = "SELECT * FROM products WHERE owner = ? ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $owner);
$stmt->execute();
$result = $stmt->get_result();
$products = $result->fetch_all(MYSQLI_ASSOC);

// GET USER INFO FOR NAVBAR
$user_id = $_SESSION['user_id'];
$sql_user = "SELECT fullname, profile_picture FROM users WHERE id = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();

$fullname = $user['fullname'] ?? "User";
$profile_picture = $user['profile_picture'] ?? "";

// Get initials for fallback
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
    <title>LendLink - <?php echo htmlspecialchars($t['my_prod_title']); ?></title>

    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link rel="apple-touch-icon" sizes="512x512" href="lendlink.png">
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
        .products-section { flex: 1; padding: 40px 24px; }

        .page-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; margin-bottom: 32px; }
        .page-title { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin: 0; }
        .page-title i { color: var(--nav-accent); margin-right: 10px; }
        
        .btn-add {
            background: var(--accent); border: none; border-radius: 48px; padding: 10px 24px;
            font-weight: 700; color: #0a0c10; transition: 0.2s; text-decoration: none; display: inline-block;
        }
        .btn-add:hover { background: var(--accent-hover); transform: translateY(-2px); color: #0a0c10; box-shadow: 0 6px 14px rgba(255,217,102,0.3); }
        .btn-add i { margin-right: 8px; }

        /* Product Cards */
        .product-card {
            background: var(--bg-surface); border-radius: 20px; overflow: hidden;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle);
            transition: 0.3s; height: 100%;
        }
        .product-card:hover { transform: translateY(-5px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        
        /* Image Gallery */
        .product-image-gallery { position: relative; height: 200px; background: var(--bg-body); overflow: hidden; }
        .gallery-container { position: relative; width: 100%; height: 100%; }
        .gallery-slide { display: none; width: 100%; height: 100%; }
        .gallery-slide.active { display: block; }
        .gallery-slide img { width: 100%; height: 100%; object-fit: cover; }
        
        .gallery-nav {
            position: absolute; top: 50%; transform: translateY(-50%);
            background: rgba(0,0,0,0.5); color: white; border: none; width: 30px; height: 30px;
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            cursor: pointer; transition: 0.2s; z-index: 10;
        }
        .gallery-nav:hover { background: var(--nav-accent); color: #0a0c10; }
        .gallery-prev { left: 8px; }
        .gallery-next { right: 8px; }
        
        .gallery-dots { position: absolute; bottom: 8px; left: 50%; transform: translateX(-50%); display: flex; gap: 5px; z-index: 10; }
        .gallery-dot { width: 8px; height: 8px; border-radius: 50%; background: rgba(255,255,255,0.6); cursor: pointer; transition: 0.2s; }
        .gallery-dot.active { background: var(--accent); width: 20px; border-radius: 10px; }
        
        .status-badge {
            position: absolute; top: 10px; right: 10px; padding: 5px 12px; border-radius: 30px;
            font-size: 0.7rem; font-weight: 700; z-index: 15; backdrop-filter: blur(4px);
        }
        .status-available { background: rgba(34, 197, 94, 0.9); color: white; }
        .status-rented { background: rgba(245, 158, 11, 0.9); color: white; }
        
        .quantity-badge {
            position: absolute; bottom: 10px; left: 10px; padding: 5px 12px; border-radius: 30px;
            font-size: 0.75rem; font-weight: 700; background: rgba(0,0,0,0.7); color: white; z-index: 15; backdrop-filter: blur(4px);
        }
        .quantity-badge i { margin-right: 4px; color: var(--accent); }
        
        .product-body { padding: 20px; }
        .product-header { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; margin-bottom: 8px; }
        .product-title { font-size: 1.1rem; font-weight: 700; color: var(--text-primary); margin: 0; }
        .product-location { font-size: 0.75rem; color: var(--text-secondary); }
        .product-location i { color: var(--nav-accent); margin-right: 3px; }
        
        .product-price { font-size: 1.2rem; font-weight: 800; color: var(--nav-accent); margin-bottom: 10px; }
        .product-price span { font-size: 0.75rem; font-weight: 500; color: var(--text-secondary); }
        
        .product-description { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5; margin-bottom: 16px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        
        .action-buttons { display: flex; gap: 10px; margin-top: 15px; }
        .btn-edit, .btn-delete {
            flex: 1; padding: 10px 0; border-radius: 40px; font-size: 0.8rem; font-weight: 600;
            text-align: center; cursor: pointer; transition: 0.2s; display: flex; align-items: center; justify-content: center; gap: 6px;
        }
        .btn-edit { background: rgba(79, 70, 229, 0.1); color: #4f46e5; border: none; text-decoration: none; }
        .btn-edit:hover { background: #4f46e5; color: white; }
        .btn-delete { background: rgba(220, 38, 38, 0.1); color: #dc2626; border: none; }
        .btn-delete:hover { background: #dc2626; color: white; }

        /* Empty State */
        .empty-state {
            background: var(--bg-surface); border-radius: 24px; padding: 60px 30px;
            text-align: center; border: 1px dashed var(--border-subtle);
        }
        .empty-state i { font-size: 5rem; color: var(--accent); opacity: 0.5; margin-bottom: 20px; }
        .empty-state h3 { font-weight: 800; color: var(--text-primary); margin-bottom: 10px; }
        .empty-state p { color: var(--text-secondary); margin-bottom: 24px; }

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
            .products-section { padding: 30px 16px; }
            .page-title { font-size: 1.4rem; }
            .product-image-gallery { height: 180px; }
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
                <li class="nav-item"><a class="nav-link active" href="my-products.php"><?php echo htmlspecialchars($t['dash_nav_products']); ?></a></li>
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

<!-- ===== MAIN CONTENT ===== -->
<section class="products-section">
    <div class="container">
        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-boxes"></i> <?php echo htmlspecialchars($t['my_prod_title']); ?> (<?php echo count($products); ?>)</h2>
            <a href="add-product.php" class="btn-add"><i class="fas fa-plus-circle"></i> <?php echo htmlspecialchars($t['my_prod_add']); ?></a>
        </div>

        <?php if(count($products) > 0): ?>
            <div class="row g-4">
                <?php foreach($products as $product): 
                    // Decode images JSON
                    $images = [];
                    if(!empty($product['images'])) {
                        $images = json_decode($product['images'], true);
                    }
                    if(empty($images) && !empty($product['image'])) {
                        $images = [$product['image']];
                    }
                    $quantity = $product['quantity'] ?? 1;
                    $available = $product['available_quantity'] ?? $quantity;
                ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="product-card">
                            <!-- Image Gallery -->
                            <div class="product-image-gallery">
                                <div class="gallery-container" data-product-id="<?php echo $product['id']; ?>">
                                    <?php if(!empty($images)): ?>
                                        <?php foreach($images as $idx => $img): ?>
                                            <div class="gallery-slide <?php echo $idx == 0 ? 'active' : ''; ?>">
                                                <img src="<?php echo htmlspecialchars($img); ?>" alt="<?php echo htmlspecialchars($product['product_name']); ?>">
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if(count($images) > 1): ?>
                                            <button class="gallery-nav gallery-prev" onclick="changeSlide(<?php echo $product['id']; ?>, -1, event)"><i class="fas fa-chevron-left"></i></button>
                                            <button class="gallery-nav gallery-next" onclick="changeSlide(<?php echo $product['id']; ?>, 1, event)"><i class="fas fa-chevron-right"></i></button>
                                            <div class="gallery-dots" id="dots-<?php echo $product['id']; ?>">
                                                <?php for($i = 0; $i < count($images); $i++): ?>
                                                    <span class="gallery-dot <?php echo $i == 0 ? 'active' : ''; ?>" onclick="goToSlide(<?php echo $product['id']; ?>, <?php echo $i; ?>, event)"></span>
                                                <?php endfor; ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <div class="gallery-slide active" style="display: flex; align-items: center; justify-content: center;">
                                            <i class="fas fa-cube" style="font-size: 4rem; color: var(--nav-accent); opacity: 0.3;"></i>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <span class="status-badge status-<?php echo $product['status'] == 'available' ? 'available' : 'rented'; ?>">
                                    <?php echo $product['status'] == 'available' ? htmlspecialchars($t['my_prod_available']) : htmlspecialchars($t['my_prod_rented']); ?>
                                </span>
                                <span class="quantity-badge">
                                    <i class="fas fa-cubes"></i> <?php echo $available; ?>/<?php echo $quantity; ?> <?php echo htmlspecialchars($t['my_prod_qty']); ?>
                                </span>
                            </div>
                            
                            <div class="product-body">
                                <div class="product-header">
                                    <h6 class="product-title"><?php echo htmlspecialchars($product['product_name']); ?></h6>
                                    <div class="product-location"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($product['location'] ?? 'N/A'); ?></div>
                                </div>
                                
                                <div class="product-price"><?php echo number_format($product['price'], 0); ?> <span>FRw <?php echo htmlspecialchars($t['my_prod_per_day']); ?></span></div>
                                
                                <p class="product-description"><?php echo htmlspecialchars(substr($product['details'] ?? '', 0, 80)); ?>...</p>
                                
                                <div class="action-buttons">
                                    <a href="edit-product.php?id=<?php echo $product['id']; ?>" class="btn-edit"><i class="fas fa-edit"></i> <?php echo htmlspecialchars($t['my_prod_edit']); ?></a>
                                    <button class="btn-delete" onclick="if(confirm('<?php echo htmlspecialchars($t['my_prod_confirm']); ?>')) window.location.href='my-products.php?delete=<?php echo $product['id']; ?>'"><i class="fas fa-trash"></i> <?php echo htmlspecialchars($t['my_prod_delete']); ?></button>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3><?php echo htmlspecialchars($t['my_prod_empty_title']); ?></h3>
                <p><?php echo htmlspecialchars($t['my_prod_empty_desc']); ?></p>
                <a href="add-product.php" class="btn-add"><i class="fas fa-plus-circle"></i> <?php echo htmlspecialchars($t['my_prod_add_first']); ?></a>
            </div>
        <?php endif; ?>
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

    // Gallery functions for multiple images
    function changeSlide(productId, direction, event) {
        if(event) event.stopPropagation();
        
        const container = document.querySelector(`.gallery-container[data-product-id="${productId}"]`);
        if(!container) return;
        
        const slides = container.querySelectorAll('.gallery-slide');
        const dots = document.querySelectorAll(`#dots-${productId} .gallery-dot`);
        let activeIndex = -1;
        
        for(let i = 0; i < slides.length; i++) {
            if(slides[i].classList.contains('active')) {
                activeIndex = i;
                break;
            }
        }
        
        if(activeIndex === -1) return;
        
        let newIndex = activeIndex + direction;
        if(newIndex < 0) newIndex = slides.length - 1;
        if(newIndex >= slides.length) newIndex = 0;
        
        slides[activeIndex].classList.remove('active');
        slides[newIndex].classList.add('active');
        
        if(dots.length) {
            dots[activeIndex].classList.remove('active');
            dots[newIndex].classList.add('active');
        }
    }
    
    function goToSlide(productId, index, event) {
        if(event) event.stopPropagation();
        
        const container = document.querySelector(`.gallery-container[data-product-id="${productId}"]`);
        if(!container) return;
        
        const slides = container.querySelectorAll('.gallery-slide');
        const dots = document.querySelectorAll(`#dots-${productId} .gallery-dot`);
        
        for(let i = 0; i < slides.length; i++) {
            slides[i].classList.remove('active');
            if(dots.length) dots[i].classList.remove('active');
        }
        
        slides[index].classList.add('active');
        if(dots.length) dots[index].classList.add('active');
    }

    // Init
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>