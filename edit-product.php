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

// CHECK PRODUCT ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: my-products.php");
    exit;
}

$product_id = $_GET['id'];
$owner = $_SESSION['name'];
$error = "";

// FETCH PRODUCT
$sql = "SELECT * FROM products WHERE id = ? AND owner = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param("is", $product_id, $owner);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    header("Location: my-products.php");
    exit;
}

$product = $result->fetch_assoc();

// COMBINE ALL EXISTING IMAGES INTO ONE ARRAY FOR DISPLAY
$current_images = [];
if (!empty($product['image'])) {
    $current_images[] = $product['image'];
}
if (!empty($product['images'])) {
    $extra_images = json_decode($product['images'], true) ?: [];
    $current_images = array_merge($current_images, $extra_images);
}
$current_images = array_unique($current_images);

// UPDATE PRODUCT
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $product_name = trim($_POST['product_name']);
    $details = trim($_POST['details']);
    $location = trim($_POST['location']);
    $quantity = intval($_POST['quantity']);

    // PRICING
    $price_hour = !empty($_POST['price_hour']) ? trim($_POST['price_hour']) : null;
    $price_day  = !empty($_POST['price_day']) ? trim($_POST['price_day']) : null;
    $price_week = !empty($_POST['price_week']) ? trim($_POST['price_week']) : null;

    if ($price_hour === null && $price_day === null && $price_week === null) {
        $error = "Please provide at least one pricing option (Hour, Day, or Week).";
    } else {
        // 1. HANDLE REMOVED IMAGES
        $removed_images = isset($_POST['removed_images']) ? $_POST['removed_images'] : [];
        $kept_images = array_diff($current_images, $removed_images);

        // 2. HANDLE NEW UPLOADS
        $new_uploads = [];
        if (isset($_FILES['new_images']) && !empty($_FILES['new_images']['name'][0])) {
            $upload_dir = "uploads/products/";
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            for ($i = 0; $i < count($_FILES['new_images']['name']); $i++) {
                if ($_FILES['new_images']['error'][$i] == 0) {
                    $ext = strtolower(pathinfo($_FILES['new_images']['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                        $img_name = time() . "_" . uniqid() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '', $_FILES['new_images']['name'][$i]);
                        $target = $upload_dir . $img_name;
                        if (move_uploaded_file($_FILES['new_images']['tmp_name'][$i], $target)) {
                            $new_uploads[] = $target;
                        }
                    }
                }
            }
        }

        // 3. MERGE KEPT AND NEW IMAGES
        $final_images = array_values(array_merge($kept_images, $new_uploads));

        // Set the first image as main image (for compatibility with other pages), or null if empty
        $main_image = !empty($final_images) ? $final_images[0] : null;
        $images_json = !empty($final_images) ? json_encode($final_images) : null;

        // UPDATE QUERY
        $update_sql = "UPDATE products SET 
            product_name = ?, 
            price_hour = ?, 
            price = ?, 
            price_week = ?, 
            details = ?, 
            location = ?, 
            quantity = ?, 
            image = ?, 
            images = ? 
            WHERE id = ? AND owner = ?";
            
        $update_stmt = $conn->prepare($update_sql);
        $update_stmt->bind_param("sdddssisssi", 
            $product_name, 
            $price_hour, 
            $price_day, 
            $price_week, 
            $details, 
            $location, 
            $quantity, 
            $main_image, 
            $images_json,
            $product_id, 
            $owner
        );

        if ($update_stmt->execute()) {
            header("Location: my-products.php");
            exit;
        } else {
            $error = $t['edit_error'];
        }
    }
}

// GET USER INFO FOR NAVBAR
$user_id = $_SESSION['user_id'];
$sql_user = "SELECT fullname, profile_picture FROM users WHERE id = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $user_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$fullname = $user['fullname'] ?? "User";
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
    <title>LendLink - <?php echo htmlspecialchars($t['edit_title']); ?></title>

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

        /* ===== FORM SECTION ===== */
        .form-section { flex: 1; padding: 50px 20px; }

        .form-card {
            background: var(--bg-surface);
            border-radius: 25px;
            padding: 40px;
            box-shadow: var(--shadow-card);
            border: 1px solid var(--border-subtle);
            transition: all 0.3s ease;
        }
        .form-card:hover { box-shadow: var(--shadow-hover); }

        .page-title {
            font-weight: 800;
            margin-bottom: 30px;
            color: var(--text-primary);
        }

        .form-label {
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--text-primary);
            font-size: 0.95rem;
        }

        .form-control {
            border-radius: 15px;
            padding: 14px;
            border: 1px solid var(--border-subtle);
            background: var(--bg-body);
            color: var(--text-primary);
            transition: all 0.2s;
        }
        .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(255,215,102,0.2);
            background: var(--bg-surface);
        }
        textarea { resize: none; }

        .btn-submit {
            background: var(--accent);
            color: #0a0c10;
            border: none;
            border-radius: 30px;
            padding: 14px;
            width: 100%;
            font-weight: 700;
            transition: 0.3s;
        }
        .btn-submit:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(255,217,102,0.3);
        }

        /* ===== ADVANCED IMAGE MANAGEMENT ===== */
        .image-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 10px;
            margin-bottom: 20px;
        }
        
        .image-preview-card {
            position: relative;
            width: 100px;
            height: 100px;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid var(--border-subtle);
            background: var(--bg-body);
            transition: 0.2s;
        }
        .image-preview-card.is-new {
            border-color: #22c55e; /* Green for new images */
        }
        .image-preview-card img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        /* The remove cross button */
        .btn-remove-img {
            position: absolute;
            top: 4px;
            right: 4px;
            background: rgba(220, 38, 38, 0.9);
            color: white;
            border: none;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            cursor: pointer;
            transition: 0.2s;
            box-shadow: 0 2px 6px rgba(0,0,0,0.3);
            z-index: 10;
        }
        .btn-remove-img:hover { background: #b91c1c; transform: scale(1.1); }
        
        .quantity-hint { font-size: 0.8rem; color: var(--text-secondary); margin-top: 5px; }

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
            .form-card { padding: 25px; }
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
                            <a href="?lang=en&id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'en' ? 'active' : ''; ?>">English</a>
                            <a href="?lang=rw&id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'rw' ? 'active' : ''; ?>">Kinyarwanda</a>
                            <a href="?lang=sw&id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'sw' ? 'active' : ''; ?>">Kiswahili</a>
                            <a href="?lang=fr&id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'fr' ? 'active' : ''; ?>">Français</a>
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

<!-- ===== FORM SECTION ===== -->
<section class="form-section">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="form-card">
                    <h2 class="page-title">
                        <i class="fas fa-edit" style="color: var(--nav-accent);"></i>
                        <?php echo htmlspecialchars($t['edit_title']); ?>
                    </h2>

                    <?php if($error): ?>
                        <div class="alert alert-danger" style="border-radius: 12px; border-left: 4px solid #dc2626;"><?php echo $error; ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" id="productForm">
                        <!-- PRODUCT NAME -->
                        <div class="mb-4">
                            <label class="form-label"><?php echo htmlspecialchars($t['add_product_name']); ?></label>
                            <input type="text" name="product_name" class="form-control" value="<?php echo htmlspecialchars($product['product_name']); ?>" required>
                        </div>

                        <!-- PRICING SECTION -->
                        <div class="mb-4 p-3" style="background: var(--bg-body); border-radius: 15px; border: 1px dashed var(--border-subtle);">
                            <label class="form-label mb-3"><i class="fas fa-tags" style="color: var(--nav-accent);"></i> Pricing Options</label>
                            <div class="row">
                                <!-- HOURLY -->
                                <div class="col-md-4 mb-3 mb-md-0">
                                    <label class="form-label" style="font-size: 0.85rem;"><?php echo htmlspecialchars($t['add_price_hour']); ?></label>
                                    <input type="number" step="0.01" name="price_hour" class="form-control" value="<?php echo htmlspecialchars($product['price_hour'] ?? ''); ?>" placeholder="e.g. 5000">
                                </div>
                                <!-- DAILY -->
                                <div class="col-md-4 mb-3 mb-md-0">
                                    <label class="form-label" style="font-size: 0.85rem;"><?php echo htmlspecialchars($t['add_price_day']); ?></label>
                                    <input type="number" step="0.01" name="price_day" class="form-control" value="<?php echo htmlspecialchars($product['price'] ?? ''); ?>" placeholder="e.g. 50000">
                                </div>
                                <!-- WEEKLY -->
                                <div class="col-md-4">
                                    <label class="form-label" style="font-size: 0.85rem;"><?php echo htmlspecialchars($t['add_price_week']); ?></label>
                                    <input type="number" step="0.01" name="price_week" class="form-control" value="<?php echo htmlspecialchars($product['price_week'] ?? ''); ?>" placeholder="e.g. 300000">
                                </div>
                            </div>
                            <div class="quantity-hint mt-2"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($t['add_price_hint']); ?></div>
                        </div>

                        <div class="row">
                            <!-- QUANTITY -->
                            <div class="col-md-6 mb-4">
                                <label class="form-label"><?php echo htmlspecialchars($t['add_quantity']); ?></label>
                                <input type="number" name="quantity" id="quantity" class="form-control" min="1" value="<?php echo htmlspecialchars($product['quantity'] ?? 1); ?>" required>
                                <div class="quantity-hint"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($t['add_quantity_hint']); ?></div>
                            </div>
                            <!-- LOCATION -->
                            <div class="col-md-6 mb-4">
                                <label class="form-label"><?php echo htmlspecialchars($t['add_location']); ?></label>
                                <input type="text" name="location" class="form-control" value="<?php echo htmlspecialchars($product['location']); ?>" placeholder="<?php echo htmlspecialchars($t['add_location_ph']); ?>" required>
                            </div>
                        </div>

                        <!-- DETAILS -->
                        <div class="mb-4">
                            <label class="form-label"><?php echo htmlspecialchars($t['add_details']); ?></label>
                            <textarea name="details" rows="5" class="form-control" required><?php echo htmlspecialchars($product['details'] ?? ''); ?></textarea>
                        </div>

                        <!-- ====== IMAGE MANAGEMENT SECTION ====== -->
                        <div class="mb-4 p-3" style="background: var(--bg-body); border-radius: 15px; border: 1px dashed var(--border-subtle);">
                            <label class="form-label mb-2"><i class="fas fa-images" style="color: var(--nav-accent);"></i> <?php echo htmlspecialchars($t['edit_current_images']); ?></label>
                            <div class="quantity-hint mb-3"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($t['edit_remove_hint']); ?></div>
                            
                            <div class="image-grid" id="currentImagesGrid">
                                <?php foreach($current_images as $img): ?>
                                    <div class="image-preview-card" data-path="<?php echo htmlspecialchars($img); ?>">
                                        <img src="<?php echo htmlspecialchars($img); ?>" alt="Product Image">
                                        <!-- The Cross Button -->
                                        <button type="button" class="btn-remove-img" onclick="removeExistingImage(this)"><i class="fas fa-times"></i></button>
                                    </div>
                                <?php endforeach; ?>
                                
                                <?php if(empty($current_images)): ?>
                                    <div class="text-muted w-100" style="font-size: 0.9rem;">No images uploaded yet.</div>
                                <?php endif; ?>
                            </div>
                            
                            <!-- Hidden container for removed image paths -->
                            <div id="removedImagesContainer"></div>

                            <hr style="border-color: var(--border-subtle); margin: 20px 0;">

                            <label class="form-label mb-2"><i class="fas fa-cloud-upload-alt" style="color: var(--nav-accent);"></i> <?php echo htmlspecialchars($t['edit_new_images']); ?></label>
                            <input type="file" name="new_images[]" id="newImages" class="form-control" accept="image/*" multiple>
                            <div class="quantity-hint mt-2"><i class="fas fa-info-circle"></i> <?php echo htmlspecialchars($t['edit_new_hint']); ?></div>
                            
                            <div class="image-grid mt-3" id="newImagesPreviewGrid"></div>
                        </div>

                        <!-- BUTTON -->
                        <button type="submit" class="btn-submit">
                            <i class="fas fa-save"></i> <?php echo htmlspecialchars($t['edit_btn']); ?>
                        </button>
                    </form>
                </div>
            </div>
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

    /* ==========================================
       IMAGE MANAGEMENT LOGIC
    ========================================== */

    // 1. Remove existing image
    function removeExistingImage(btn) {
        const card = btn.closest('.image-preview-card');
        const imgPath = card.getAttribute('data-path');
        
        // Add to hidden input so PHP knows to delete it
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'removed_images[]';
        hiddenInput.value = imgPath;
        document.getElementById('removedImagesContainer').appendChild(hiddenInput);
        
        // Hide the image visually
        card.style.display = 'none';
    }

    // 2. Preview new images
    const newImagesInput = document.getElementById('newImages');
    const newImagesPreviewGrid = document.getElementById('newImagesPreviewGrid');
    
    newImagesInput.addEventListener('change', function() {
        newImagesPreviewGrid.innerHTML = ''; // clear old previews if selecting again
        
        Array.from(this.files).forEach(file => {
            if(file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const div = document.createElement('div');
                    div.className = 'image-preview-card is-new';
                    div.innerHTML = `
                        <img src="${e.target.result}" alt="New Image">
                        <div style="position:absolute; bottom:0; left:0; width:100%; background:rgba(34,197,94,0.8); color:white; font-size:10px; text-align:center; padding:2px;">NEW</div>
                    `;
                    newImagesPreviewGrid.appendChild(div);
                }
                reader.readAsDataURL(file);
            }
        });
    });

    // Init
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>