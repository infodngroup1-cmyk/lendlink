<?php
session_start();
require "db.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// --- TIMEZONE SYNC ---
// Forces PHP and MySQL to use the exact same timezone (Africa/Kigali)
date_default_timezone_set('Africa/Kigali');
$conn->query("SET time_zone = '+02:00'");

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

$message = "";
$success_message = "";

if (!isset($_SESSION['email'])) {
    header("Location: register.php");
    exit;
}

$email = $_SESSION['email'];

// Fetch user's name for the email greeting
$user_query = $conn->prepare("SELECT fullname FROM users WHERE email=?");
$user_query->bind_param("s", $email);
$user_query->execute();
$user_result = $user_query->get_result();
$user_data = $user_result->fetch_assoc();
$fullname = $user_data ? $user_data['fullname'] : "User";

// --- VERIFY OTP LOGIC ---
if (isset($_POST['verify'])) {
    // Clean the input (digits only)
    $otp = preg_replace('/\D/', '', (string)($_POST['otp'] ?? ''));

    // 1. Get the actual OTP and Time status from the DB
    $stmt = $conn->prepare("SELECT id, otp_code, (otp_expiry > NOW()) AS is_valid FROM users WHERE email=? LIMIT 1");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();

    if (!$row || empty($row['otp_code'])) {
        $message = $t['verify_err_invalid']; // Code missing or already used
    } else {
        // 2. Compare the codes securely
        $db_otp = trim((string)$row['otp_code']);
        $input_otp = trim((string)$otp);

        if ($db_otp === $input_otp) {
            // Code is correct! Check time.
            if ((int)$row['is_valid'] === 1) {
                // Success! Mark as verified and clear the OTP.
                $update = "UPDATE users SET is_verified=1, otp_code=NULL, otp_expiry=NULL WHERE id=?";
                $stmt2 = $conn->prepare($update);
                $stmt2->bind_param("i", $row['id']);
                $stmt2->execute();

                unset($_SESSION['email']);
                header("Location: login.php?verified=1");
                exit;
            } else {
                $message = $t['verify_err_expired'] ?? "❌ OTP has expired. Please resend a new one.";
            }
        } else {
            $message = $t['verify_err_invalid'];
        }
    }
}

// --- RESEND OTP LOGIC ---
if (isset($_POST['resend'])) {
    $new_otp = (string)random_int(100000, 999999);

    $update_sql = "UPDATE users SET otp_code=?, otp_expiry=DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE email=?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param("ss", $new_otp, $email);
    
    if ($stmt->execute()) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.gmail.com';
            $mail->SMTPAuth = true;
            $mail->Username = 'info.dngroup1@gmail.com';
            $mail->Password = 'onbn hyni xjad cnmi';
            $mail->SMTPSecure = 'tls';
            $mail->Port = 587;

            $mail->setFrom('info.dngroup1@gmail.com', 'LendLink');
            $mail->addAddress($email);
            $mail->isHTML(true);
            $mail->Subject = $t['verify_email_subject'];

            $mail->Body = "
                <div style='font-family:Arial, sans-serif; padding: 20px; background: #f8fafc; border-radius: 8px;'>
                    <h2 style='color: #0f172a;'>LendLink Verification</h2>
                    <p style='color: #334155;'>{$t['verify_email_body_hello']} {$fullname},</p>
                    <p style='color: #334155;'>{$t['verify_email_body_text']}</p>
                    <h1 style='color: #b8860b; letter-spacing: 4px; background: #fff; padding: 10px; display: inline-block; border-radius: 6px;'>$new_otp</h1>
                    <p style='color: #64748b; font-size: 0.9rem;'>{$t['verify_email_body_expiry']}</p>
                </div>
            ";

            $mail->send();
            $success_message = $t['verify_resend_success'];
        } catch (Exception $e) {
            $message = $t['verify_resend_err'] . $mail->ErrorInfo;
        }
    } else {
        $message = "Database error. Please try again.";
    }
}

// Get seconds left for the timer
$seconds_left = 0;
$tq = $conn->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), otp_expiry) AS secs FROM users WHERE email=? AND otp_expiry IS NOT NULL LIMIT 1");
$tq->bind_param("s", $email);
$tq->execute();
$trow = $tq->get_result()->fetch_assoc();
if ($trow) {
    $seconds_left = max(0, (int)$trow['secs']);
}
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['verify_title']); ?></title>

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

        /* Navbar */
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
            background: rgba(255,217,102,0.15);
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

        .verify-form { padding: 32px 28px; }

        .verify-form .form-control {
            border-radius: 48px;
            padding: 14px 24px;
            border: 1px solid var(--border-subtle);
            font-size: 1rem;
            text-align: center;
            letter-spacing: 4px;
            font-weight: 600;
            background: var(--bg-body);
            color: var(--text-primary);
            transition: all 0.2s;
        }

        .verify-form .form-control:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(255,217,102,0.25);
            outline: none;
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

        .otp-timer {
            text-align: center;
            margin-top: -12px;
            margin-bottom: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            color: var(--text-secondary);
        }
        .otp-timer.expired { color: #c62828; }

        .resend-note {
            text-align: center;
            margin-top: 24px;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .btn-resend {
            background: none;
            border: none;
            padding: 0;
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
            background: var(--bg-footer);
            color: var(--text-navbar);
            margin-top: auto;
            padding: 24px 24px 18px;
            text-align: center;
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
            .theme-lang-controls { margin-top: 12px; margin-left: 0; }
            .verify-section { padding: 40px 20px; }
            .card-header-custom h2 { font-size: 1.6rem; }
            .card-header-custom .icon-circle { width: 55px; height: 55px; }
            .card-header-custom .icon-circle i { font-size: 26px; }
            .verify-form { padding: 24px 20px; }
            footer { padding: 20px 16px 16px; }
        }

        @media (max-width: 480px) {
            .card-header-custom h2 { font-size: 1.4rem; }
            .verify-form .form-control { padding: 12px 16px; font-size: 0.9rem; letter-spacing: 2px; }
        }
    </style>
    <!-- PRO: Prevent theme flash -->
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

<!-- ========== NAVBAR (Simplified for Verification) ========== -->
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
                        <i class="fas fa-envelope-open-text"></i>
                    </div>
                    <h2><?php echo htmlspecialchars($t['verify_title']); ?></h2>
                    <p><?php echo htmlspecialchars($t['verify_subtitle']); ?></p>
                </div>
                <div class="verify-form">
                    
                    <!-- Display Error Message -->
                    <?php if($message): ?>
                        <div class="alert alert-custom-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i> <?php echo htmlspecialchars($message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Display Success Message (e.g., when OTP is resent) -->
                    <?php if($success_message): ?>
                        <div class="alert alert-custom-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($success_message); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="mb-4">
                            <!-- numbers only, 6 digits -->
                            <input type="text" name="otp" class="form-control" placeholder="000000" maxlength="6"
                                   inputmode="numeric" autocomplete="one-time-code" required autofocus>
                        </div>

                        <!-- Countdown timer -->
                        <div class="otp-timer" id="otpTimer" data-seconds="<?php echo (int)$seconds_left; ?>" aria-live="polite">
                            <i class="far fa-hourglass-half me-1"></i>
                            <span id="otpTimerText"></span>
                        </div>

                        <!-- I REMOVED THE DISABLED ATTRIBUTE LOGIC FROM JS SO BUTTON ALWAYS WORKS -->
                        <button type="submit" name="verify" id="verifyBtn" class="btn btn-verify w-100">
                            <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($t['verify_btn']); ?>
                        </button>

                        <div class="resend-note">
                            <i class="far fa-clock me-1"></i> <?php echo htmlspecialchars($t['verify_resend_text']); ?> 
                            <button type="submit" name="resend" class="btn-resend" formnovalidate><?php echo htmlspecialchars($t['verify_resend_link']); ?></button>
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

    // OTP Timer (Just shows the time, NEVER disables the button)
    function startOtpTimer() {
        const box = document.getElementById('otpTimer');
        const text = document.getElementById('otpTimerText');
        const expiresLabel = <?php echo json_encode($t['verify_expires_in'] ?? 'Code expires in'); ?>;
        const expiredLabel = <?php echo json_encode($t['verify_err_expired'] ?? ''); ?>;
        let secs = parseInt(box.dataset.seconds, 10) || 0;

        function render() {
            if (secs <= 0) {
                box.classList.add('expired');
                text.textContent = expiredLabel;
                return false;
            }
            const m = String(Math.floor(secs / 60)).padStart(2, '0');
            const s = String(secs % 60).padStart(2, '0');
            text.textContent = expiresLabel + ' ' + m + ':' + s;
            return true;
        }

        if (!render()) return;
        const timer = setInterval(function() {
            secs--;
            if (!render()) clearInterval(timer);
        }, 1000);
    }

    document.addEventListener('DOMContentLoaded', function() {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
        startOtpTimer();
    });
</script>

</body>
</html>