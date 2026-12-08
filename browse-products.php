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

/* FETCH CUSTOMER PROFILE */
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

/* SEARCH & FETCH PRODUCTS */
$search = $_GET['search'] ?? "";

if (!empty($search)) {
    $stmt = $conn->prepare("
        SELECT p.*, u.fullname as owner_name 
        FROM products p
        JOIN users u ON p.owner = u.fullname
        WHERE (p.product_name LIKE ? OR p.location LIKE ? OR p.price LIKE ? OR p.details LIKE ? OR u.fullname LIKE ?)
        AND p.status = 'available' AND p.quantity > 0
        ORDER BY p.id DESC LIMIT 20
    ");
    $like = "%$search%";
    $stmt->bind_param("sssss", $like, $like, $like, $like, $like);
} else {
    $stmt = $conn->prepare("
        SELECT p.*, u.fullname as owner_name 
        FROM products p
        JOIN users u ON p.owner = u.fullname
        WHERE p.status = 'available' AND p.quantity > 0
        ORDER BY p.id DESC LIMIT 20
    ");
}

$stmt->execute();
$products = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['browse_title']); ?></title>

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

        /* Navbar & Controls */
        .navbar { background: var(--bg-navbar) !important; padding: 14px 32px; box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08); border-bottom: 1px solid rgba(255,215,0,0.15); position: sticky; top: 0; z-index: 1030; transition: background var(--transition-speed) ease; }
        .navbar-toggler { border-color: rgba(255,215,0,0.4); }
        body.dark-theme .navbar-toggler-icon { filter: invert(1); }
        .navbar-brand img { width: 170px; transition: transform 0.2s; }
        .navbar-brand:hover img { transform: scale(1.02); }
        .nav-link { color: var(--text-navbar) !important; margin-left: 16px; font-weight: 500; font-size: 0.95rem; transition: color 0.2s; }
        .nav-link:hover { color: var(--nav-accent) !important; transform: translateY(-1px); }
        .nav-link.active { color: var(--nav-accent) !important; border-bottom: 2px solid var(--nav-accent); }
        
        .theme-lang-controls { display: flex; align-items: center; gap: 12px; margin-left: 16px; }
        .btn-icon { background: transparent; border: 1px solid rgba(255,215,0,0.4); color: var(--text-navbar); border-radius: 50%; width: 38px; height: 38px; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s; padding: 0; }
        .btn-icon:hover, .btn-icon:focus-visible { background: rgba(255,215,0,0.15); border-color: var(--accent); color: var(--nav-accent); outline: none; }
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

        /* Search & Products */
        .search-section { padding: 50px 24px 30px; }
        .search-box { max-width: 750px; margin: 0 auto; position: relative; }
        .search-box .form-control { border-radius: 50px; padding: 16px 24px; font-size: 1rem; border: 1px solid var(--border-subtle); background: var(--bg-surface); color: var(--text-primary); box-shadow: var(--shadow-card); transition: all 0.3s; }
        .search-box .form-control::placeholder { color: var(--text-secondary); opacity: 0.7; }
        .search-box .form-control:focus { border-color: var(--accent); box-shadow: 0 0 0 4px rgba(255,215,102,0.2); background: var(--bg-surface); }
        .search-box .btn-search { position: absolute; top: 6px; right: 6px; border-radius: 50px; background: var(--accent); color: #0a0c10; border: none; padding: 10px 28px; font-weight: 700; transition: 0.2s; height: calc(100% - 12px); }
        .search-box .btn-search:hover { background: var(--accent-hover); transform: scale(1.02); }

        .products-section { flex: 1; padding: 20px 24px 60px; }
        .section-title { font-size: 1.6rem; font-weight: 800; color: var(--text-primary); margin-bottom: 28px; position: relative; display: inline-block; }
        .section-title:after { content: ''; display: block; width: 50px; height: 3px; background: var(--accent); margin-top: 8px; border-radius: 3px; }

        .product-card { background: var(--bg-surface); border-radius: 24px; overflow: hidden; box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); transition: 0.3s; height: 100%; display: flex; flex-direction: column; }
        .product-card:hover { transform: translateY(-8px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        
        .product-img { height: 240px; background: #ffffff; position: relative; overflow: hidden; display: flex; align-items: center; justify-content: center; }
        body.dark-theme .product-img { background: #1a2235; }
        .gallery-container { position: relative; width: 100%; height: 100%; }
        .gallery-slide { display: none; width: 100%; height: 100%; }
        .gallery-slide.active { display: block; }
        .gallery-slide img { width: 100%; height: 100%; object-fit: contain; padding: 10px; }
        
        .gallery-nav { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(0,0,0,0.5); color: white; border: none; width: 32px; height: 32px; border-radius: 50%; cursor: pointer; z-index: 10; transition: 0.2s; backdrop-filter: blur(4px); }
        .gallery-nav:hover { background: var(--nav-accent); color: #0a0c10; }
        .gallery-prev { left: 10px; } .gallery-next { right: 10px; }
        .gallery-dots { position: absolute; bottom: 12px; left: 50%; transform: translateX(-50%); display: flex; gap: 6px; z-index: 10; }
        .gallery-dot { width: 8px; height: 8px; border-radius: 50%; background: rgba(0,0,0,0.3); cursor: pointer; transition: 0.2s; }
        body.dark-theme .gallery-dot { background: rgba(255,255,255,0.3); }
        .gallery-dot.active { background: var(--nav-accent); width: 20px; border-radius: 10px; }
        
        .no-image { display: flex; align-items: center; justify-content: center; height: 100%; }
        .no-image i { font-size: 4rem; color: var(--nav-accent); opacity: 0.3; }
        
        .product-body { padding: 24px; flex: 1; display: flex; flex-direction: column; }
        .product-title { font-size: 1.25rem; font-weight: 800; color: var(--text-primary); margin-bottom: 6px; }
        .product-owner { font-size: 0.75rem; color: var(--nav-accent); margin-bottom: 10px; font-weight: 600; text-transform: uppercase; }
        .product-description { font-size: 0.85rem; color: var(--text-secondary); line-height: 1.5; margin-bottom: 16px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .product-location { font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 16px; }
        
        .pricing-box { background: var(--bg-body); border-radius: 12px; padding: 12px; margin-bottom: 16px; border: 1px dashed var(--border-subtle); }
        .price-item { font-size: 1rem; font-weight: 800; color: var(--nav-accent); margin-bottom: 4px; display: flex; justify-content: space-between; align-items: center; }
        .price-item span { font-size: 0.75rem; font-weight: 600; color: var(--text-secondary); background: var(--bg-surface); padding: 2px 8px; border-radius: 8px; border: 1px solid var(--border-subtle); }
        
        .quantity-badge { background: rgba(79, 70, 229, 0.15); color: #4f46e5; padding: 6px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; margin-bottom: 12px; }
        .badge-status { background: rgba(34, 197, 94, 0.15); color: #16a34a; padding: 6px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; margin-bottom: 12px; margin-left: 8px; }
        
        .btn-rent, .btn-msg { width: 100%; border: none; padding: 14px; border-radius: 40px; font-weight: 700; font-size: 0.9rem; transition: 0.2s; margin-top: auto; display: flex; align-items: center; justify-content: center; }
        .btn-rent { background: var(--accent); color: #0a0c10; margin-bottom: 8px; }
        .btn-rent:hover { background: var(--accent-hover); transform: translateY(-2px); box-shadow: 0 6px 14px rgba(255,215,102,0.3); }
        .btn-msg { background: var(--bg-body); color: var(--text-primary); border: 1px solid var(--border-subtle); }
        .btn-msg:hover { background: var(--border-subtle); transform: translateY(-2px); }
        
        .empty-state { background: var(--bg-surface); border-radius: 24px; padding: 60px 30px; text-align: center; border: 1px dashed var(--border-subtle); }
        .empty-state i { font-size: 5rem; color: var(--nav-accent); opacity: 0.3; margin-bottom: 20px; }
        .empty-state h3 { font-weight: 800; color: var(--text-primary); margin-bottom: 10px; }
        .empty-state p { color: var(--text-secondary); font-size: 1.05rem; }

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
            .search-section { padding: 30px 16px 15px; }
            .search-box .btn-search { padding: 10px 16px; }
            .products-section { padding: 15px 16px 40px; }
            .section-title { font-size: 1.4rem; }
            .product-img { height: 200px; }
            footer { padding: 20px 16px 16px; }
        }
    </style>
    <script>
        (function() { try { if (localStorage.getItem('lendlink-theme') === 'dark') { document.documentElement.classList.add('dark-theme'); document.body.classList.add('dark-theme'); } } catch (e) {} })();
    </script>
</head>
<body>

<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="customer-dashboard.php"><img src="lendlink.png" alt="LendLink Logo"></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="customer-dashboard.php"><?php echo htmlspecialchars($t['cust_nav_dashboard']); ?></a></li>
                <li class="nav-item"><a class="nav-link active" href="browse-products.php"><?php echo htmlspecialchars($t['cust_nav_products']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="customer-requests.php"><?php echo htmlspecialchars($t['cust_nav_requests']); ?></a></li>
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

<?php if(isset($_SESSION['request_success'])): ?>
    <div class="container mt-4">
        <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px; border-left: 4px solid #22c55e;">
            <i class="fas fa-check-circle me-2"></i> <?php echo $_SESSION['request_success']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
    <?php unset($_SESSION['request_success']); ?>
<?php endif; ?>

<section class="search-section">
    <div class="container">
        <div class="search-box">
            <form method="GET">
                <input type="text" name="search" class="form-control" placeholder="<?php echo htmlspecialchars($t['browse_search_ph']); ?>" value="<?php echo htmlspecialchars($search); ?>">
                <button class="btn btn-search" type="submit"><i class="fas fa-search me-1"></i> <?php echo htmlspecialchars($t['browse_search_btn']); ?></button>
            </form>
        </div>
    </div>
</section>

<section class="products-section">
    <div class="container">
        <h3 class="section-title">
            <i class="fas fa-search me-2"></i> 
            <?php echo !empty($search) ? htmlspecialchars($t['browse_results']) : htmlspecialchars($t['browse_available']); ?>
        </h3>

        <?php if (count($products) > 0): ?>
            <div class="row g-4">
                <?php foreach ($products as $product): 
                    $images = [];
                    if(!empty($product['images'])) $images = json_decode($product['images'], true);
                    if(empty($images) && !empty($product['image'])) $images = [$product['image']];
                    $quantity = $product['quantity'] ?? 1;
                ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="product-card">
                            <div class="product-img">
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
                                        <div class="no-image"><i class="fas fa-cube"></i></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <div class="product-body">
                                <h5 class="product-title"><?php echo htmlspecialchars($product['product_name']); ?></h5>
                                <div class="product-owner"><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($t['browse_owner']); ?>: <?php echo htmlspecialchars($product['owner_name']); ?></div>
                                <p class="product-description"><?php echo htmlspecialchars(substr($product['details'] ?? '', 0, 80)); ?>...</p>
                                <div class="product-location"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($product['location']); ?></div>
                                
                                <div class="pricing-box">
                                    <?php if(!empty($product['price_hour'])): ?>
                                        <div class="price-item"><?php echo number_format($product['price_hour'], 0); ?> FRw <span><?php echo htmlspecialchars($t['browse_price_hour']); ?></span></div>
                                    <?php endif; ?>
                                    <?php if(!empty($product['price'])): ?>
                                        <div class="price-item"><?php echo number_format($product['price'], 0); ?> FRw <span><?php echo htmlspecialchars($t['browse_price_day']); ?></span></div>
                                    <?php endif; ?>
                                    <?php if(!empty($product['price_week'])): ?>
                                        <div class="price-item"><?php echo number_format($product['price_week'], 0); ?> FRw <span><?php echo htmlspecialchars($t['browse_price_week']); ?></span></div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="mb-3">
                                    <span class="quantity-badge"><i class="fas fa-cubes"></i> <?php echo $quantity; ?> <?php echo htmlspecialchars($t['browse_qty']); ?></span>
                                    <span class="badge-status"><i class="fas fa-check-circle me-1"></i> <?php echo htmlspecialchars($t['browse_status_available']); ?></span>
                                </div>
                                
                                <form method="POST" action="request-rent.php">
                                    <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                    <button class="btn-rent"><i class="fas fa-handshake me-2"></i> <?php echo htmlspecialchars($t['browse_btn_rent']); ?></button>
                                </form>
                                
                                <a href="message-owner.php?product_id=<?php echo $product['id']; ?>" class="btn-msg">
                                    <i class="fas fa-comment me-2"></i> <?php echo htmlspecialchars($t['browse_btn_msg']); ?>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-box-open"></i>
                <h3><?php echo htmlspecialchars($t['browse_no_products']); ?></h3>
                <p><?php echo !empty($search) ? htmlspecialchars($t['browse_no_search_desc']) : htmlspecialchars($t['browse_no_products_desc']); ?></p>
            </div>
        <?php endif; ?>
    </div>
</section>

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
    function toggleTheme() { const body = document.body; const icon = document.getElementById('themeIcon'); body.classList.toggle('dark-theme'); if (body.classList.contains('dark-theme')) { icon.className = 'fa-solid fa-sun'; localStorage.setItem('lendlink-theme', 'dark'); } else { icon.className = 'fa-solid fa-moon'; localStorage.setItem('lendlink-theme', 'light'); } }
    function applySavedTheme() { if (localStorage.getItem('lendlink-theme') === 'dark') { document.body.classList.add('dark-theme'); document.getElementById('themeIcon').className = 'fa-solid fa-sun'; } else { document.getElementById('themeIcon').className = 'fa-solid fa-moon'; } }
    function toggleLangMenu(e) { e.stopPropagation(); const menu = document.getElementById('langMenu'); const btn = document.getElementById('langBtn'); document.getElementById('profileMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show')); }
    function toggleProfileMenu(e) { e.stopPropagation(); const menu = document.getElementById('profileMenu'); const btn = document.getElementById('profileBtn'); document.getElementById('langMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show')); }
    document.addEventListener('click', function(e) {
        const langMenu = document.getElementById('langMenu'); const langBtn = document.getElementById('langBtn');
        const profileMenu = document.getElementById('profileMenu'); const profileBtn = document.getElementById('profileBtn');
        if (!e.target.closest('.lang-dropdown') && langMenu.classList.contains('show')) { langMenu.classList.remove('show'); langBtn.setAttribute('aria-expanded', 'false'); }
        if (!e.target.closest('.profile-dropdown-wrapper') && profileMenu.classList.contains('show')) { profileMenu.classList.remove('show'); profileBtn.setAttribute('aria-expanded', 'false'); }
    });

    function changeSlide(productId, direction, event) {
        if(event) event.stopPropagation();
        const container = document.querySelector(`.gallery-container[data-product-id="${productId}"]`);
        if(!container) return;
        const slides = container.querySelectorAll('.gallery-slide');
        const dots = document.querySelectorAll(`#dots-${productId} .gallery-dot`);
        let activeIndex = -1;
        for(let i = 0; i < slides.length; i++) { if(slides[i].classList.contains('active')) { activeIndex = i; break; } }
        if(activeIndex === -1) return;
        let newIndex = activeIndex + direction;
        if(newIndex < 0) newIndex = slides.length - 1;
        if(newIndex >= slides.length) newIndex = 0;
        slides[activeIndex].classList.remove('active'); slides[newIndex].classList.add('active');
        if(dots.length) { dots[activeIndex].classList.remove('active'); dots[newIndex].classList.add('active'); }
    }
    function goToSlide(productId, index, event) {
        if(event) event.stopPropagation();
        const container = document.querySelector(`.gallery-container[data-product-id="${productId}"]`);
        if(!container) return;
        const slides = container.querySelectorAll('.gallery-slide');
        const dots = document.querySelectorAll(`#dots-${productId} .gallery-dot`);
        for(let i = 0; i < slides.length; i++) { slides[i].classList.remove('active'); if(dots.length) dots[i].classList.remove('active'); }
        slides[index].classList.add('active'); if(dots.length) dots[index].classList.add('active');
    }

    document.addEventListener('DOMContentLoaded', function() { applySavedTheme(); document.getElementById('footerYear').textContent = new Date().getFullYear(); });
</script>
</body>
</html>