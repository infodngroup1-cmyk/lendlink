<?php
session_start();
require "db.php";

// SECURITY CHECK
if (!isset($_SESSION['role']) || $_SESSION['role'] != "owner") {
    header("Location: login.php");
    exit;
}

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

$owner_id = $_SESSION['user_id'];

/* GET CONVERSATIONS + LAST MESSAGE */
$sql = "
SELECT 
    m.customer_id,
    m.customer_name,
    m.product_id,
    p.product_name,
    m.message_text,
    m.sent_time
FROM messages m
JOIN products p ON m.product_id = p.id
WHERE m.owner_id = ?
AND m.sent_time = (
    SELECT MAX(sent_time)
    FROM messages
    WHERE customer_id = m.customer_id
    AND product_id = m.product_id
    AND owner_id = m.owner_id
)
ORDER BY m.sent_time DESC
";

$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("SQL ERROR: " . $conn->error);
}

$stmt->bind_param("i", $owner_id);
$stmt->execute();
$result = $stmt->get_result();
$chats = $result->fetch_all(MYSQLI_ASSOC);

// GET USER INFO FOR NAVBAR
$stmt_user = $conn->prepare("SELECT fullname, profile_picture FROM users WHERE id = ?");
$stmt_user->bind_param("i", $owner_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$fullname = $user['fullname'] ?? 'User';
$profile_picture = $user['profile_picture'] ?? '';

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
    <title>LendLink - <?php echo htmlspecialchars($t['msg_title']); ?></title>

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
        .messages-section { flex: 1; padding: 40px 24px; }

        .messages-header {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            border-radius: 28px; padding: 32px 28px; margin-bottom: 40px;
            border: 1px solid rgba(255, 215, 102, 0.2);
        }
        .messages-header h1 {
            font-size: 2rem; font-weight: 800;
            background: linear-gradient(135deg, #FFFFFF 70%, var(--accent) 100%);
            background-clip: text; -webkit-background-clip: text; color: transparent;
            margin-bottom: 12px;
        }
        .messages-header p { color: #94a3b8; margin-bottom: 0; }
        .messages-header i { color: var(--accent); margin-right: 8px; }

        .section-title {
            font-size: 1.6rem; font-weight: 700; color: var(--text-primary);
            margin-bottom: 24px; position: relative; display: inline-block;
        }
        .section-title:after {
            content: ''; display: block; width: 50px; height: 3px;
            background: var(--accent); margin-top: 8px; border-radius: 3px;
        }

        /* Message Cards */
        .message-card {
            background: var(--bg-surface); border-radius: 20px; padding: 20px; margin-bottom: 16px;
            display: flex; align-items: flex-start; gap: 16px;
            box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle);
            transition: all 0.3s ease; cursor: pointer;
        }

        .message-card:hover {
            transform: translateX(8px); border-color: var(--accent);
            box-shadow: var(--shadow-hover);
        }

        .message-icon {
            width: 55px; height: 55px; background: rgba(255, 215, 102, 0.15);
            border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;
        }
        .message-icon i { font-size: 1.8rem; color: var(--nav-accent); }

        .message-content { flex: 1; }

        .message-header {
            display: flex; justify-content: space-between; align-items: baseline;
            flex-wrap: wrap; margin-bottom: 8px;
        }

        .customer-name { font-weight: 700; font-size: 1.1rem; color: var(--text-primary); }
        .message-time { font-size: 0.75rem; color: var(--text-secondary); }

        .product-badge {
            background: var(--bg-body); padding: 4px 12px; border-radius: 20px;
            font-size: 0.75rem; color: var(--text-secondary);
            display: inline-flex; align-items: center; gap: 6px; margin-bottom: 10px;
        }
        .product-badge i { font-size: 0.7rem; color: var(--nav-accent); }

        .message-preview {
            color: var(--text-secondary); font-size: 0.9rem; line-height: 1.5;
            margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border-subtle);
        }
        .message-preview i { color: var(--nav-accent); margin-right: 6px; font-size: 0.8rem; }

        .empty-state {
            background: var(--bg-surface); border-radius: 24px; padding: 60px 20px;
            text-align: center; border: 1px solid var(--border-subtle);
        }
        .empty-state i { font-size: 4rem; color: var(--accent); margin-bottom: 20px; opacity: 0.7; }
        .empty-state h5 { color: var(--text-primary); margin-bottom: 10px; font-weight: 700; }
        .empty-state p { color: var(--text-secondary); }

        a { text-decoration: none; }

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
            .messages-section { padding: 30px 16px; }
            .messages-header { padding: 24px 20px; }
            .messages-header h1 { font-size: 1.4rem; }
            .section-title { font-size: 1.4rem; }
            .message-card { flex-direction: column; align-items: flex-start; }
            .message-icon { width: 45px; height: 45px; }
            .message-icon i { font-size: 1.4rem; }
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
                <li class="nav-item"><a class="nav-link active" href="owner-message.php"><?php echo htmlspecialchars($t['dash_nav_messages']); ?></a></li>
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

<!-- ===== MESSAGES CONTENT ===== -->
<section class="messages-section">
    <div class="container">

        <!-- MESSAGES HEADER -->
        <div class="messages-header">
            <h1>
                <i class="fas fa-envelope"></i>
                <?php echo htmlspecialchars($t['msg_customer_msgs']); ?>
            </h1>
            <p><i class="fas fa-comments"></i> <?php echo htmlspecialchars($t['msg_subtitle']); ?></p>
        </div>

        <!-- MESSAGES LIST -->
        <h4 class="section-title">
            <i class="fas fa-inbox me-2"></i><?php echo htmlspecialchars($t['msg_all_convos']); ?>
        </h4>

        <?php if (count($chats) > 0): ?>

            <?php foreach ($chats as $c): ?>

                <a href="owner-chat.php?customer_id=<?= $c['customer_id'] ?>&product_id=<?= $c['product_id'] ?>">
                    <div class="message-card">
                        <div class="message-icon">
                            <i class="fas fa-user-circle"></i>
                        </div>
                        
                        <div class="message-content">
                            <div class="message-header">
                                <div class="customer-name">
                                    <?= htmlspecialchars($c['customer_name']) ?>
                                </div>
                                <div class="message-time">
                                    <i class="far fa-clock me-1"></i>
                                    <?= date("d M Y, H:i", strtotime($c['sent_time'])) ?>
                                </div>
                            </div>

                            <div class="product-badge">
                                <i class="fas fa-box"></i>
                                <?= htmlspecialchars($c['product_name']) ?>
                            </div>

                            <div class="message-preview">
                                <?php if (!empty($c['message_text'])): ?>
                                    <i class="fas fa-comment-dots"></i>
                                    <?= htmlspecialchars(substr($c['message_text'], 0, 80)) ?>
                                    <?= strlen($c['message_text']) > 80 ? '...' : '' ?>
                                <?php else: ?>
                                    <i class="fas fa-comment-slash"></i>
                                    <i style="color: var(--text-secondary);"><?php echo htmlspecialchars($t['msg_no_content']); ?></i>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </a>

            <?php endforeach; ?>

        <?php else: ?>

            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h5><?php echo htmlspecialchars($t['msg_no_msgs']); ?></h5>
                <p><?php echo htmlspecialchars($t['msg_no_msgs_desc']); ?></p>
                <a href="my-products.php" style="display: inline-block; margin-top: 20px; background: var(--accent); color: #0a0c10; padding: 10px 24px; border-radius: 40px; text-decoration: none; font-weight: 700;">
                    <i class="fas fa-plus me-2"></i><?php echo htmlspecialchars($t['msg_view_products']); ?>
                </a>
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

    // Init
    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>