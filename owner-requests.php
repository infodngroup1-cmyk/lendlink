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
    $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
    if (isset($_GET['status'])) $redirect_url .= "?status=" . urlencode($_GET['status']);
    header("Location: " . $redirect_url);
    exit;
}
$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$t = file_exists($lang_file) ? include($lang_file) : include(__DIR__ . "/lang/en.php");

$owner_name = $_SESSION['name'];
$owner_id = $_SESSION['user_id'];
$message = "";
$error = "";

// HANDLE APPROVE / REJECT VIA POST (MODAL)
if (isset($_POST['action']) && isset($_POST['request_id'])) {
    $request_id = intval($_POST['request_id']);
    $action = $_POST['action']; // 'approve' or 'reject'
    $reply_message = trim($_POST['reply_message'] ?? '');
    
    // Get request details
    $get_request = $conn->prepare("SELECT * FROM rental_requests WHERE id = ? AND owner = ?");
    $get_request->bind_param("is", $request_id, $owner_name);
    $get_request->execute();
    $request_data = $get_request->get_result()->fetch_assoc();
    
    if ($request_data) {
        if ($action == 'approve') {
            // Update request status
            $update_request = $conn->prepare("UPDATE rental_requests SET status = 'approved' WHERE id = ?");
            $update_request->bind_param("i", $request_id);
            $update_request->execute();
            
            // Insert into bookings table
            $booking_id = "BK-" . strtoupper(substr(md5(time() . $request_id), 0, 10));
            $start_date = date('Y-m-d H:i:s');
            
            if ($request_data['duration_unit'] == 'hours') {
                $end_date = date('Y-m-d H:i:s', strtotime("+" . $request_data['duration_value'] . " hours"));
            } elseif ($request_data['duration_unit'] == 'weeks') {
                $end_date = date('Y-m-d H:i:s', strtotime("+" . ($request_data['duration_value'] * 7) . " days"));
            } else {
                $end_date = date('Y-m-d H:i:s', strtotime("+" . $request_data['duration_value'] . " days"));
            }
            
            $insert_booking = $conn->prepare("
                INSERT INTO bookings (
                    booking_id, request_id, product_id, customer_id, customer_name, 
                    customer_email, customer_phone, owner_id, owner_name, product_name, 
                    price_per_day, total_price, duration_value, duration_unit, duration_text, 
                    status, start_date, end_date, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?, NOW())
            ");
            
            $insert_booking->bind_param(
                "ssiisssissddsssss",
                $booking_id, $request_id, $request_data['product_id'], $request_data['customer_id'],
                $request_data['fullname'], $request_data['email'], $request_data['phone'],
                $owner_id, $owner_name, $request_data['product_name'], $request_data['price_per_day'],
                $request_data['total_price'], $request_data['duration_value'], $request_data['duration_unit'],
                $request_data['duration_text'], $start_date, $end_date
            );
            
            if ($insert_booking->execute()) {
                // Update product status
                $update_product = $conn->prepare("UPDATE products SET status = 'rented', rented_from = ?, rented_to = ? WHERE id = ?");
                $update_product->bind_param("ssi", $start_date, $end_date, $request_data['product_id']);
                $update_product->execute();
                
                // Insert request status
                $insert_status = $conn->prepare("
                    INSERT INTO request_status (request_id, booking_id, product_id, customer_id, owner_id, action, old_status, new_status, notes, created_at)
                    VALUES (?, ?, ?, ?, ?, 'approve', 'pending', 'approved', 'Request approved by owner', NOW())
                ");
                $insert_status->bind_param("ssiii", $request_id, $booking_id, $request_data['product_id'], $request_data['customer_id'], $owner_id);
                $insert_status->execute();
                
                $message = $t['req_msg_success_approve'];
            } else {
                $error = $t['req_err_booking'] . $insert_booking->error;
            }
        } elseif ($action == 'reject') {
            // Update request status
            $update_request = $conn->prepare("UPDATE rental_requests SET status = 'rejected' WHERE id = ?");
            $update_request->bind_param("i", $request_id);
            $update_request->execute();
            
            // Insert request status
            $insert_status = $conn->prepare("
                INSERT INTO request_status (request_id, product_id, customer_id, owner_id, action, old_status, new_status, notes, created_at)
                VALUES (?, ?, ?, ?, 'reject', 'pending', 'rejected', 'Request rejected by owner', NOW())
            ");
            $insert_status->bind_param("iiii", $request_id, $request_data['product_id'], $request_data['customer_id'], $owner_id);
            $insert_status->execute();
            
            $message = $t['req_msg_success_reject'];
        }
        
        // If the owner typed a message, insert it into the messages table
        if (!empty($reply_message)) {
            $stmt_msg = $conn->prepare("
                INSERT INTO messages (product_id, customer_id, customer_name, owner_id, owner_name, message_text, sender, sent_time)
                VALUES (?, ?, ?, ?, ?, ?, 'owner', NOW())
            ");
            $stmt_msg->bind_param("iisiss", $request_data['product_id'], $request_data['customer_id'], $request_data['fullname'], $owner_id, $owner_name, $reply_message);
            $stmt_msg->execute();
            $message .= " " . $t['req_msg_sent_with_action'];
        }
    } else {
        $error = $t['req_err_not_found'];
    }
}

// FETCH REQUESTS (JOIN PRODUCTS TO GET IMAGES)
$status_filter = $_GET['status'] ?? 'all';
$sql = "
    SELECT r.*, p.image as product_image, p.images as product_images
    FROM rental_requests r
    LEFT JOIN products p ON r.product_id = p.id
    WHERE r.owner = ?
";
if ($status_filter != 'all') {
    $sql .= " AND r.status = ?";
}
$sql .= " ORDER BY r.request_date DESC";

$stmt = $conn->prepare($sql);
if ($status_filter != 'all') {
    $stmt->bind_param("ss", $owner_name, $status_filter);
} else {
    $stmt->bind_param("s", $owner_name);
}
$stmt->execute();
$requests = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// STATS
$total_pending = 0; $total_approved = 0; $total_rejected = 0;
foreach ($requests as $req) {
    if ($req['status'] == 'pending') $total_pending++;
    elseif ($req['status'] == 'approved') $total_approved++;
    elseif ($req['status'] == 'rejected') $total_rejected++;
}

// NAVBAR USER INFO
$stmt_user = $conn->prepare("SELECT fullname, profile_picture FROM users WHERE id = ?");
$stmt_user->bind_param("i", $owner_id);
$stmt_user->execute();
$user = $stmt_user->get_result()->fetch_assoc();
$fullname = $user['fullname'] ?? $owner_name;
$profile_picture = $user['profile_picture'] ?? "";
$name_parts = explode(' ', trim($fullname));
$initials = strtoupper(substr($name_parts[0], 0, 1));
if (count($name_parts) > 1) $initials .= strtoupper(substr(end($name_parts), 0, 1));
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['req_title']); ?></title>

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

        /* Navbar & Controls (Same as other pages) */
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
        .requests-section { flex: 1; padding: 40px 24px; }
        .page-header { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; margin-bottom: 28px; }
        .page-title { font-size: 1.8rem; font-weight: 800; color: var(--text-primary); margin: 0; }
        .page-title i { color: var(--nav-accent); margin-right: 10px; }
        
        /* Stats Cards */
        .stats-row { display: flex; gap: 20px; margin-bottom: 32px; flex-wrap: wrap; }
        .stat-card { background: var(--bg-surface); border-radius: 20px; padding: 20px 24px; flex: 1; min-width: 150px; box-shadow: var(--shadow-card); border-left: 4px solid; border-top: 1px solid var(--border-subtle); border-right: 1px solid var(--border-subtle); border-bottom: 1px solid var(--border-subtle); transition: 0.2s; }
        .stat-card:hover { transform: translateY(-3px); box-shadow: var(--shadow-hover); }
        .stat-card.pending { border-left-color: #f59e0b; }
        .stat-card.approved { border-left-color: #22c55e; }
        .stat-card.rejected { border-left-color: #ef4444; }
        .stat-card.total { border-left-color: var(--accent); }
        .stat-number { font-size: 2rem; font-weight: 800; color: var(--text-primary); }
        .stat-label { color: var(--text-secondary); font-size: 0.85rem; font-weight: 600; }
        
        /* Filter Tabs */
        .filter-tabs { display: flex; gap: 12px; margin-bottom: 28px; flex-wrap: wrap; }
        .filter-btn { padding: 8px 24px; border-radius: 40px; text-decoration: none; font-weight: 600; font-size: 0.9rem; transition: 0.2s; background: var(--bg-surface); color: var(--text-secondary); border: 1px solid var(--border-subtle); }
        .filter-btn:hover { transform: translateY(-2px); border-color: var(--accent); color: var(--text-primary); }
        .filter-btn.all.active { background: var(--accent); color: #0a0c10; border-color: var(--accent); }
        .filter-btn.pending.active { background: #f59e0b; color: white; border-color: #f59e0b; }
        .filter-btn.approved.active { background: #22c55e; color: white; border-color: #22c55e; }
        .filter-btn.rejected.active { background: #ef4444; color: white; border-color: #ef4444; }

        /* Request Cards */
        .request-card { background: var(--bg-surface); border-radius: 24px; margin-bottom: 20px; overflow: hidden; box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); transition: 0.2s; }
        .request-card:hover { transform: translateY(-2px); box-shadow: var(--shadow-hover); border-color: var(--accent); }
        
        .request-header { background: var(--bg-body); padding: 16px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; }
        .request-id { font-weight: 700; color: var(--nav-accent); }
        .request-date { font-size: 0.8rem; color: var(--text-secondary); }
        .status-badge { padding: 4px 12px; border-radius: 30px; font-size: 0.75rem; font-weight: 600; }
        .status-pending { background: rgba(245, 158, 11, 0.15); color: #d97706; }
        .status-approved { background: rgba(34, 197, 94, 0.15); color: #16a34a; }
        .status-rejected { background: rgba(239, 68, 68, 0.15); color: #dc2626; }
        
        .request-body { padding: 20px 24px; }
        
        /* Image & Product Section */
        .product-row { display: flex; gap: 20px; margin-bottom: 16px; align-items: flex-start; flex-wrap: wrap; }
        .req-img { width: 90px; height: 90px; object-fit: contain; border-radius: 12px; border: 1px solid var(--border-subtle); background: var(--bg-body); padding: 4px; flex-shrink: 0; }
        .product-details-wrapper { flex: 1; }
        
        .customer-info { display: flex; gap: 20px; flex-wrap: wrap; margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--border-subtle); }
        .customer-info-item { font-size: 0.85rem; color: var(--text-secondary); }
        .customer-info-item i { color: var(--nav-accent); width: 20px; }
        
        .product-details { background: var(--bg-body); border-radius: 16px; padding: 16px; margin-bottom: 16px; }
        .product-name { font-weight: 700; font-size: 1rem; margin-bottom: 8px; color: var(--text-primary); }
        .rental-duration { font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 8px; }
        .total-price { font-size: 1.2rem; font-weight: 800; color: var(--nav-accent); }
        
        .request-message { background: rgba(255, 215, 102, 0.1); border-radius: 16px; padding: 12px 16px; margin-top: 12px; font-size: 0.85rem; color: var(--text-secondary); border-left: 3px solid var(--accent); }
        
        .action-buttons { display: flex; gap: 12px; margin-top: 16px; flex-wrap: wrap; }
        .btn-chat { background: var(--bg-body); border: 1px solid var(--border-subtle); padding: 10px 24px; border-radius: 40px; color: var(--text-primary); font-weight: 600; transition: 0.2s; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
        .btn-chat:hover { background: var(--border-subtle); transform: translateY(-2px); color: var(--nav-accent); }
        
        .btn-approve { background: #22c55e; border: none; padding: 10px 24px; border-radius: 40px; color: white; font-weight: 600; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; }
        .btn-approve:hover { background: #16a34a; transform: translateY(-2px); box-shadow: 0 6px 12px rgba(34, 197, 94, 0.3); }
        
        .btn-reject { background: #ef4444; border: none; padding: 10px 24px; border-radius: 40px; color: white; font-weight: 600; transition: 0.2s; display: inline-flex; align-items: center; gap: 6px; }
        .btn-reject:hover { background: #dc2626; transform: translateY(-2px); box-shadow: 0 6px 12px rgba(239, 68, 68, 0.3); }
        
        /* Empty State */
        .empty-state { background: var(--bg-surface); border-radius: 24px; padding: 50px 30px; text-align: center; border: 1px solid var(--border-subtle); }
        .empty-state i { font-size: 4rem; color: var(--nav-accent); opacity: 0.5; margin-bottom: 16px; }
        .empty-state h3 { font-weight: 700; color: var(--text-primary); margin-bottom: 8px; }
        .empty-state p { color: var(--text-secondary); }

        /* Modal Customization */
        .modal-content { background: var(--bg-surface); border-radius: 20px; border: 1px solid var(--border-subtle); }
        .modal-header { border-bottom: 1px solid var(--border-subtle); }
        .modal-footer { border-top: 1px solid var(--border-subtle); }
        .modal-title { color: var(--text-primary); font-weight: 800; }
        .modal-body { color: var(--text-primary); }
        .form-control { border-radius: 12px; padding: 12px; border: 1px solid var(--border-subtle); background: var(--bg-body); color: var(--text-primary); }
        .form-control:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(255,215,102,0.2); background: var(--bg-surface); }
        .btn-close { filter: invert(0); }
        body.dark-theme .btn-close { filter: invert(1); }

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
            .requests-section { padding: 30px 16px; }
            .page-title { font-size: 1.4rem; }
            .request-header { flex-direction: column; align-items: flex-start; }
            .action-buttons { flex-direction: column; }
            .btn-chat, .btn-approve, .btn-reject { width: 100%; justify-content: center; }
            .product-row { flex-direction: column; align-items: center; text-align: center; }
            footer { padding: 20px 16px 16px; }
        }
    </style>

    <!-- Prevent theme flash -->
    <script>
        (function() {
            try { if (localStorage.getItem('lendlink-theme') === 'dark') { document.documentElement.classList.add('dark-theme'); document.body.classList.add('dark-theme'); } } catch (e) {}
        })();
    </script>
</head>
<body>

<!-- ===== NAVBAR ===== -->
<nav class="navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="owner-dashboard.php"><img src="lendlink.png" alt="LendLink Logo"></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="owner-dashboard.php"><?php echo htmlspecialchars($t['dash_nav_dashboard']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="my-products.php"><?php echo htmlspecialchars($t['dash_nav_products']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-message.php"><?php echo htmlspecialchars($t['dash_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link active" href="owner-requests.php"><?php echo htmlspecialchars($t['dash_nav_requests']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-earnings.php"><?php echo htmlspecialchars($t['dash_nav_earnings']); ?></a></li>
                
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
                            <p>Owner Account</p>
                        </div>
                        <a href="profile.php"><i class="fas fa-user-circle"></i> <?php echo htmlspecialchars($t['dash_nav_profile']); ?></a>
                        <a href="logout.php" class="btn-logout"><i class="fa-solid fa-arrow-right-from-bracket"></i> <?php echo htmlspecialchars($t['dash_logout']); ?></a>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ===== REQUESTS SECTION ===== -->
<section class="requests-section">
    <div class="container">
        <div class="page-header">
            <h2 class="page-title"><i class="fas fa-clipboard-list"></i> <?php echo htmlspecialchars($t['req_title']); ?></h2>
        </div>

        <!-- Stats Cards -->
        <div class="stats-row">
            <div class="stat-card pending">
                <div class="stat-number"><?php echo $total_pending; ?></div>
                <div class="stat-label"><?php echo htmlspecialchars($t['req_pending']); ?></div>
            </div>
            <div class="stat-card approved">
                <div class="stat-number"><?php echo $total_approved; ?></div>
                <div class="stat-label"><?php echo htmlspecialchars($t['req_approved']); ?></div>
            </div>
            <div class="stat-card rejected">
                <div class="stat-number"><?php echo $total_rejected; ?></div>
                <div class="stat-label"><?php echo htmlspecialchars($t['req_rejected']); ?></div>
            </div>
            <div class="stat-card total">
                <div class="stat-number"><?php echo count($requests); ?></div>
                <div class="stat-label"><?php echo htmlspecialchars($t['req_total']); ?></div>
            </div>
        </div>

        <!-- Success/Error Messages -->
        <?php if($message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert" style="border-radius: 12px; border-left: 4px solid #22c55e;">
                <i class="fas fa-check-circle me-2"></i> <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert" style="border-radius: 12px; border-left: 4px solid #dc2626;">
                <i class="fas fa-exclamation-circle me-2"></i> <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <a href="?status=all" class="filter-btn all <?php echo $status_filter == 'all' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['req_all']); ?></a>
            <a href="?status=pending" class="filter-btn pending <?php echo $status_filter == 'pending' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['req_status_pending']); ?></a>
            <a href="?status=approved" class="filter-btn approved <?php echo $status_filter == 'approved' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['req_status_approved']); ?></a>
            <a href="?status=rejected" class="filter-btn rejected <?php echo $status_filter == 'rejected' ? 'active' : ''; ?>"><?php echo htmlspecialchars($t['req_status_rejected']); ?></a>
        </div>

        <!-- Requests List -->
        <?php if(count($requests) > 0): ?>
            <?php foreach($requests as $request): ?>
                <div class="request-card">
                    <div class="request-header">
                        <div>
                            <span class="request-id"><i class="fas fa-ticket-alt me-1"></i> <?php echo htmlspecialchars($request['request_id']); ?></span>
                            <span class="request-date ms-3"><i class="far fa-calendar-alt me-1"></i> <?php echo date('d M Y, H:i', strtotime($request['request_date'])); ?></span>
                        </div>
                        <span class="status-badge status-<?php echo $request['status']; ?>">
                            <?php 
                                if($request['status'] == 'pending') echo htmlspecialchars($t['req_status_pending']);
                                elseif($request['status'] == 'approved') echo htmlspecialchars($t['req_status_approved']);
                                elseif($request['status'] == 'rejected') echo htmlspecialchars($t['req_status_rejected']);
                                else echo ucfirst($request['status']); 
                            ?>
                        </span>
                    </div>
                    <div class="request-body">
                        
                        <div class="customer-info">
                            <span class="customer-info-item"><i class="fas fa-user"></i> <?php echo htmlspecialchars($request['fullname']); ?></span>
                            <span class="customer-info-item"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($request['phone']); ?></span>
                            <span class="customer-info-item"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($request['email']); ?></span>
                        </div>

                        <!-- Product Row with Image -->
                        <div class="product-row">
                            <?php if(!empty($request['product_image'])): ?>
                                <img src="<?php echo htmlspecialchars($request['product_image']); ?>" class="req-img" alt="Product">
                            <?php else: ?>
                                <div class="req-img d-flex align-items-center justify-content-center">
                                    <i class="fas fa-box fa-2x" style="color: var(--border-subtle);"></i>
                                </div>
                            <?php endif; ?>

                            <div class="product-details-wrapper">
                                <div class="product-details">
                                    <div class="product-name"><i class="fas fa-box me-2"></i> <?php echo htmlspecialchars($request['product_name']); ?></div>
                                    <div class="rental-duration"><i class="fas fa-clock me-2"></i> <?php echo htmlspecialchars($t['req_duration']); ?>: <?php echo htmlspecialchars($request['duration_text'] ?? $request['duration_value'] . ' ' . $request['duration_unit']); ?></div>
                                    <div class="rental-duration"><i class="fas fa-tag me-2"></i> <?php echo htmlspecialchars($t['req_price']); ?>: <?php echo number_format($request['price_per_day'], 0); ?> FRw <?php echo htmlspecialchars($t['req_day']); ?></div>
                                    <div class="total-price mt-2"><?php echo htmlspecialchars($t['req_total_price']); ?>: <?php echo number_format($request['total_price'], 0); ?> FRw</div>
                                </div>
                            </div>
                        </div>
                        
                        <?php if(!empty($request['message'])): ?>
                            <div class="request-message">
                                <i class="fas fa-comment-dots me-2"></i> <?php echo nl2br(htmlspecialchars($request['message'])); ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Action Buttons -->
                        <div class="action-buttons">
                            <!-- Chat Button (Always visible) -->
                            <a href="owner-chat.php?customer_id=<?php echo $request['customer_id']; ?>&product_id=<?php echo $request['product_id']; ?>" class="btn-chat">
                                <i class="fas fa-comment-dots"></i> <?php echo htmlspecialchars($t['req_btn_chat']); ?>
                            </a>

                            <?php if($request['status'] == 'pending'): ?>
                                <!-- Approve Button triggers Modal -->
                                <button type="button" class="btn-approve" data-bs-toggle="modal" data-bs-target="#actionModal" 
                                        data-id="<?php echo $request['id']; ?>" 
                                        data-action="approve" 
                                        data-product="<?php echo htmlspecialchars($request['product_name']); ?>">
                                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($t['req_btn_approve']); ?>
                                </button>
                                
                                <!-- Reject Button triggers Modal -->
                                <button type="button" class="btn-reject" data-bs-toggle="modal" data-bs-target="#actionModal" 
                                        data-id="<?php echo $request['id']; ?>" 
                                        data-action="reject" 
                                        data-product="<?php echo htmlspecialchars($request['product_name']); ?>">
                                    <i class="fas fa-times-circle"></i> <?php echo htmlspecialchars($t['req_btn_reject']); ?>
                                </button>
                            <?php elseif($request['status'] == 'approved'): ?>
                                <span class="btn-chat" style="background: rgba(34, 197, 94, 0.15); color: #16a34a; border-color: transparent;">
                                    <i class="fas fa-check"></i> <?php echo htmlspecialchars($t['req_already_approved']); ?>
                                </span>
                                <a href="owner-bookings.php" class="btn-chat">
                                    <i class="fas fa-calendar-alt"></i> <?php echo htmlspecialchars($t['req_view_bookings']); ?>
                                </a>
                            <?php elseif($request['status'] == 'rejected'): ?>
                                <span class="btn-chat" style="background: rgba(239, 68, 68, 0.15); color: #dc2626; border-color: transparent;">
                                    <i class="fas fa-times"></i> <?php echo htmlspecialchars($t['req_rejected_label']); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h3><?php echo htmlspecialchars($t['req_empty_title']); ?></h3>
                <p>
                    <?php 
                        if ($status_filter != 'all') {
                            echo sprintf(htmlspecialchars($t['req_empty_filtered']), htmlspecialchars($t['req_status_' . $status_filter]));
                        } else {
                            echo htmlspecialchars($t['req_empty_all']);
                        }
                    ?>
                </p>
            </div>
        <?php endif; ?>
    </div>
</section>

<!-- ===== ACTION MODAL (APPROVE / REJECT) ===== -->
<div class="modal fade" id="actionModal" tabindex="-1" aria-labelledby="actionModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="actionModalLabel">Action</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="request_id" id="modal_request_id">
                    <input type="hidden" name="action" id="modal_action">
                    
                    <p class="mb-3" style="font-weight: 600; color: var(--text-primary);">
                        Product: <span id="modal_product_name" style="color: var(--nav-accent);"></span>
                    </p>

                    <div class="mb-3">
                        <label class="form-label" style="font-weight: 600; color: var(--text-primary);">Message (Optional)</label>
                        <textarea name="reply_message" class="form-control" rows="4" placeholder="<?php echo htmlspecialchars($t['req_modal_msg_ph']); ?>"></textarea>
                        <small class="text-muted mt-2 d-block" style="color: var(--text-secondary) !important;">This message will be sent to the customer's chat inbox.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" style="border-radius: 40px;"><?php echo htmlspecialchars($t['req_modal_cancel']); ?></button>
                    <button type="submit" class="btn btn-primary" id="modal_submit_btn" style="border-radius: 40px;"><?php echo htmlspecialchars($t['req_modal_confirm']); ?></button>
                </div>
            </form>
        </div>
    </div>
</div>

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
        if (body.classList.contains('dark-theme')) { icon.className = 'fa-solid fa-sun'; localStorage.setItem('lendlink-theme', 'dark'); } 
        else { icon.className = 'fa-solid fa-moon'; localStorage.setItem('lendlink-theme', 'light'); }
    }
    function applySavedTheme() {
        if (localStorage.getItem('lendlink-theme') === 'dark') { document.body.classList.add('dark-theme'); document.getElementById('themeIcon').className = 'fa-solid fa-sun'; } 
        else { document.getElementById('themeIcon').className = 'fa-solid fa-moon'; }
    }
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

    // Modal Logic
    var actionModal = document.getElementById('actionModal')
    actionModal.addEventListener('show.bs.modal', function (event) {
        var button = event.relatedTarget; // Button that triggered the modal
        var requestId = button.getAttribute('data-id');
        var action = button.getAttribute('data-action');
        var productName = button.getAttribute('data-product');
        
        var modalTitle = actionModal.querySelector('.modal-title');
        var modalRequestId = actionModal.querySelector('#modal_request_id');
        var modalAction = actionModal.querySelector('#modal_action');
        var modalProductName = actionModal.querySelector('#modal_product_name');
        var modalSubmitBtn = actionModal.querySelector('#modal_submit_btn');

        modalRequestId.value = requestId;
        modalAction.value = action;
        modalProductName.innerText = productName;

        if (action === 'approve') {
            modalTitle.innerText = "<?php echo htmlspecialchars($t['req_modal_approve_title']); ?>";
            modalSubmitBtn.className = 'btn btn-success';
            modalSubmitBtn.style.borderRadius = '40px';
        } else {
            modalTitle.innerText = "<?php echo htmlspecialchars($t['req_modal_reject_title']); ?>";
            modalSubmitBtn.className = 'btn btn-danger';
            modalSubmitBtn.style.borderRadius = '40px';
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