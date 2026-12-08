<?php
session_start();
require "db.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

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

// --- TIMEZONE SYNC ---
date_default_timezone_set('Africa/Kigali');
$conn->query("SET time_zone = '+02:00'");

// CHECK SESSION (must come from forgot password)
if (!isset($_SESSION['reset_email']) || !isset($_SESSION['reset_role'])) {
    header("Location: forgot_password.php");
    exit;
}

$email = $_SESSION['reset_email'];
$role  = $_SESSION['reset_role'];
$message = "";
$success_message = "";

// --- VERIFY OTP ---
if (isset($_POST['verify'])) {
    $otp = trim((string)$_POST['otp']);

    // VERIFY OTP + EMAIL + ROLE + NOT EXPIRED
    $sql = "SELECT id FROM users 
            WHERE email=? 
            AND status=? 
            AND otp_code=? 
            AND otp_expiry > NOW()";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("sss", $email, $role, $otp);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows == 1) {
        // OTP correct → allow password reset
        $_SESSION['otp_verified'] = true;
        header("Location: reset_password.php");
        exit;
    } else {
        $message = $t['vro_err_invalid'];
    }
}

// --- RESEND OTP ---
if (isset($_POST['resend'])) {
    $new_otp = rand(100000, 999999);

    // Let SQL handle the exact time calculation
    $update = "UPDATE users SET otp_code=?, otp_expiry=DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE email=? AND status=?";
    $stmt2 = $conn->prepare($update);
    $stmt2->bind_param("sss", $new_otp, $email, $role);
    
    if ($stmt2->execute()) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'info.dngroup1@gmail.com';
            $mail->Password = 'onbn hyni xjad cnmi'; // Updated App Password
            $mail->SMTPSecure = 'tls';
            $mail->Port = 587;

            $mail->setFrom('info.dngroup1@gmail.com', 'LendLink');
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = "LendLink Password Reset OTP";

            $mail->Body = "
                <div style='font-family:Arial, sans-serif; padding: 20px; background: #f8fafc; border-radius: 8px;'>
                    <h2 style='color: #0f172a;'>Password Reset Request</h2>
                    <p style='color: #334155;'>Hello,</p>
                    <p style='color: #334155;'>Your new OTP code to reset your password is:</p>
                    <h1 style='color: #b8860b; letter-spacing: 4px; background: #fff; padding: 10px; display: inline-block; border-radius: 6px;'>$new_otp</h1>
                    <p style='color: #64748b; font-size: 0.9rem;'>This code will expire in 10 minutes.</p>
                    <hr style='border: 1px solid #e2e8f0;'>
                    <small style='color: #94a3b8;'>If you did not request this, please ignore this email.</small>
                </div>
            ";

            $mail->send();
            $success_message = $t['vro_success_resend'];
        } catch (Exception $e) {
            $message = $t['vro_err_resend'] . $mail->ErrorInfo;
        }
    } else {
        $message = "Database error. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['vro_title']); ?></title>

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

        /* ===== FIX FOR INPUTS IN DARK MODE ===== */
        body.dark-theme input, 
        body.dark-theme select, 
        body.dark-theme textarea {
            color: #ffffff !important;
            background-color: var(--bg-body) !important;
        }
        
        body.dark-theme ::placeholder {
            color: #cbd5e1 !important;
            opacity: 1 !important;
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

        /* Controls */
        .theme-lang-controls { display: flex; align-items: center; gap: 12px; margin-left: auto; }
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

        /* ===== VERIFICATION SECTION ===== */
        .verify-section {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 60px 24px;
        }

        .verify-card {
            background: var(--bg-surface);
            border-radius: 32px;
            box-shadow: var(--shadow-card);
            border: 1px solid var(--border-subtle);
            overflow: hidden;
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .verify-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-hover);
        }

        .card-header-custom {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
            padding: 28px 24px;
            text-align: center;
            border-bottom: 3px solid var(--accent);
        }

        .card-header-custom .icon-circle {
            width: 70px;
            height: 70px;
            background: rgba(255, 215, 102, 0.15);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
        }

        .card-header-custom .icon-circle i {
            font-size: 32px;
            color: var(--accent);
        }

        .card-header-custom h2 {
            margin: 0;
            font-weight: 800;
            font-size: 1.9rem;
            background: linear-gradient(135deg, #FFFFFF 70%, var(--accent) 100%);
            background-clip: text;
            -webkit-background-clip: text;
            color: transparent;
        }

        .card-header-custom p {
            color: #94a3b8;
            margin-top: 8px;
            margin-bottom: 0;
            font-size: 0.9rem;
        }

        .verify-form {
            padding: 32px 28px;
        }

        .verify-form .info-text {
            text-align: center;
            color: var(--text-secondary);
            font-size: 0.9rem;
            margin-bottom: 24px;
        }

        .verify-form .info-text i {
            color: var(--nav-accent);
            margin-right: 6px;
        }

        .verify-form .form-control {
            border-radius: 48px;
            padding: 14px 20px;
            border: 1px solid var(--border-subtle);
            font-size: 1.2rem;
            text-align: center;
            letter-spacing: 8px;
            font-weight: 600;
            background: var(--bg-body);
            color: var(--text-primary);
            transition: all 0.2s;
        }

        .verify-form .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(255,215,102,0.2);
            outline: none;
            background: var(--bg-surface);
        }

        .verify-form .btn-verify {
            border-radius: 48px;
            padding: 12px 0;
            font-weight: 700;
            background: var(--accent);
            color: #0a0c10;
            border: none;
            transition: all 0.2s;
        }

        .verify-form .btn-verify:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(255,217,102,0.3);
        }

        .resend-link {
            text-align: center;
            margin-top: 24px;
            padding-top: 16px;
            border-top: 1px solid var(--border-subtle);
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .btn-resend {
            background: none;
            border: none;
            color: var(--nav-accent);
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            font-size: 0.9rem;
            transition: color 0.2s;
        }

        .btn-resend:hover {
            color: var(--accent);
            text-decoration: underline;
        }

        .alert-custom-danger {
            border-radius: 12px;
            border-left: 4px solid #c62828;
            background: #ffebee;
            color: #b71c1c;
            padding: 16px;
            margin-bottom: 24px;
            font-weight: 500;
        }

        .alert-custom-success {
            border-radius: 12px;
            border-left: 4px solid #2e7d32;
            background: #e8f5e9;
            color: #1b5e20;
            padding: 16px;
            margin-bottom: 24px;
            font-weight: 500;
        }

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
            .theme-lang-controls { margin-left: 0; margin-top: 12px; }
            .verify-section { padding: 40px 20px; }
            .card-header-custom h2 { font-size: 1.6rem; }
            .card-header-custom .icon-circle { width: 55px; height: 55px; }
            .card-header-custom .icon-circle i { font-size: 26px; }
            .verify-form { padding: 24px 20px; }
            .verify-form .form-control { letter-spacing: 4px; font-size: 1rem; }
            footer { padding: 20px 16px 16px; }
        }

        @media (max-width: 480px) {
            .card-header-custom h2 { font-size: 1.4rem; }
            .verify-form .form-control { padding: 12px 16px; letter-spacing: 3px; font-size: 0.9rem; }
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

<!-- ========== NAVBAR (Simplified: Logo, Theme, Language only) ========== -->
<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php">
            <img src="lendlink.png" alt="LendLink Logo">
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav w-100 justify-content-end align-items-lg-center">
                <!-- Only Theme & Language Controls -->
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
            </ul>
        </div>
    </div>
</nav>

<!-- ========== VERIFICATION SECTION ========== -->
<section class="verify-section">
    <div class="container">
        <div class="col-md-6 col-lg-4 mx-auto">
            <div class="verify-card">
                <div class="card-header-custom">
                    <div class="icon-circle">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <h2><?php echo htmlspecialchars($t['vro_title']); ?></h2>
                    <p><?php echo htmlspecialchars($t['vro_subtitle']); ?></p>
                </div>
                <div class="verify-form">
                    <div class="info-text">
                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($t['vro_info']); ?>
                    </div>

                    <!-- Display Error Message -->
                    <?php if($message): ?>
                        <div class="alert alert-custom-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Display Success Message (Resend) -->
                    <?php if($success_message): ?>
                        <div class="alert alert-custom-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($success_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-4">
                            <input type="text"
                                   name="otp"
                                   class="form-control"
                                   maxlength="6"
                                   placeholder="000000"
                                   inputmode="numeric"
                                   required autofocus>
                        </div>

                        <button type="submit" name="verify" class="btn btn-verify w-100">
                            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($t['vro_btn']); ?>
                        </button>

                        <div class="resend-link">
                            <?php echo htmlspecialchars($t['vro_resend_text']); ?> 
                            <button type="submit" name="resend" class="btn-resend" formnovalidate>
                                <?php echo htmlspecialchars($t['vro_resend_btn']); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ========== FOOTER ========== -->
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
        menu.classList.toggle('show');
        btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }

    document.addEventListener('click', function(e) {
        const menu = document.getElementById('langMenu');
        const btn = document.getElementById('langBtn');
        if (!e.target.closest('.lang-dropdown') && menu.classList.contains('show')) {
            menu.classList.remove('show');
            btn.setAttribute('aria-expanded', 'false');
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