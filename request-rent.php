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
    
    $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
    $params = [];
    if (isset($_GET['product_id'])) $params[] = "product_id=" . urlencode($_GET['product_id']);
    if (isset($_GET['edit'])) $params[] = "edit=" . urlencode($_GET['edit']);
    if (!empty($params)) $redirect_url .= "?" . implode("&", $params);
    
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
   GET PRODUCT & OWNER INFO
========================= */
if (!isset($_POST['product_id']) && !isset($_GET['product_id'])) {
    header("Location: browse-products.php");
    exit;
}

$product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : intval($_GET['product_id']);

$stmtProduct = $conn->prepare("
    SELECT p.*, u.fullname as owner_name, u.id as owner_id, u.phone as owner_phone, u.email as owner_email
    FROM products p
    JOIN users u ON p.owner = u.fullname
    WHERE p.id = ?
");
$stmtProduct->bind_param("i", $product_id);
$stmtProduct->execute();
$product = $stmtProduct->get_result()->fetch_assoc();

if (!$product) {
    die("Product not found");
}

$available_quantity = $product['quantity'] ?? 1;
$error = "";
$warning = "";

/* =========================
   EXTRACT ALL PRODUCT IMAGES
========================= */
$all_images = [];
if (!empty($product['image'])) {
    $all_images[] = $product['image'];
}
if (!empty($product['images'])) {
    $gallery_imgs = json_decode($product['images'], true);
    if (is_array($gallery_imgs)) {
        foreach ($gallery_imgs as $img) {
            if (!in_array($img, $all_images)) {
                $all_images[] = $img;
            }
        }
    }
}

/* =========================
   CHECK EXISTING REQUESTS
========================= */
$existingRequest = null;
$queue_position = 0;
$edit_mode = isset($_GET['edit']) && $_GET['edit'] == 1;

$checkRequest = $conn->prepare("
    SELECT * FROM rental_requests 
    WHERE customer_id = ? AND product_id = ? 
    ORDER BY request_date DESC LIMIT 1
");
$checkRequest->bind_param("ii", $customer_id, $product_id);
$checkRequest->execute();
$existingRequest = $checkRequest->get_result()->fetch_assoc();

// Calculate queue position
$queueStmt = $conn->prepare("SELECT COUNT(*) as q_count FROM rental_requests WHERE product_id = ? AND status = 'pending'");
$queueStmt->bind_param("i", $product_id);
$queueStmt->execute();
$queue_position = $queueStmt->get_result()->fetch_assoc()['q_count'];

/* =========================
   HANDLE UPDATE REQUEST
========================= */
if (isset($_POST['update_request']) && $existingRequest) {
    $duration_value = intval($_POST['duration_value']);
    $duration_unit = $_POST['duration_unit'];
    $requested_quantity = intval($_POST['requested_quantity']);
    $message = trim($_POST['message']);
    
    if ($requested_quantity > $available_quantity) {
        $error = "Sorry, only <strong>{$available_quantity}</strong> item(s) available.";
    } else {
        // Recalculate price
        $price_per_day = $product['price'];
        $total_price = 0;
        $duration_text = "";

        if ($duration_unit == 'hours') {
            $hour_price = !empty($product['price_hour']) ? $product['price_hour'] : ($price_per_day / 24);
            $total_price = $hour_price * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' hour(s)';
        } elseif ($duration_unit == 'weeks') {
            $week_price = !empty($product['price_week']) ? $product['price_week'] : ($price_per_day * 7);
            $total_price = $week_price * $duration_value * $requested_quantity;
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
            $existingRequest['id'], $customer_id
        );

        if ($updateStmt->execute()) {
            $_SESSION['request_success'] = "✅ Your request for <strong>" . htmlspecialchars($product['product_name']) . "</strong> has been successfully updated.";
            header("Location: customer-requests.php");
            exit;
        } else {
            $error = "Failed to update request.";
        }
    }
}

/* =========================
   HANDLE NEW REQUEST (INSERT)
========================= */
if (isset($_POST['send_request'])) {
    $message = trim($_POST['message']);
    $duration_value = intval($_POST['duration_value']);
    $duration_unit = $_POST['duration_unit'];
    $requested_quantity = intval($_POST['requested_quantity']);
    
    if ($requested_quantity > $available_quantity) {
        $error = "Sorry, only <strong>{$available_quantity}</strong> item(s) available. You requested {$requested_quantity}.";
    } else {
        $price_per_day = $product['price'];
        $total_price = 0;
        $duration_text = "";

        if ($duration_unit == 'hours') {
            $hour_price = !empty($product['price_hour']) ? $product['price_hour'] : ($price_per_day / 24);
            $total_price = $hour_price * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' hour(s)';
        } elseif ($duration_unit == 'weeks') {
            $week_price = !empty($product['price_week']) ? $product['price_week'] : ($price_per_day * 7);
            $total_price = $week_price * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' week(s)';
        } else {
            $total_price = $price_per_day * $duration_value * $requested_quantity;
            $duration_text = $duration_value . ' day(s)';
        }
        
        $request_id = "REQ-" . strtoupper(substr(md5(time() . $customer_id), 0, 10));
        $owner = $product['owner'];
        $product_name = $product['product_name'];
        $status = 'pending';
        
        $stmtInsert = $conn->prepare("
            INSERT INTO rental_requests
            (request_id, owner, fullname, phone, email, product_name, price_per_day, total_price, duration_value, duration_unit, duration_text, message, status, product_id, customer_id, requested_quantity, request_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");

        $stmtInsert->bind_param(
            "ssssssddsssssiis",
            $request_id, $owner, $customer['fullname'], $customer['phone'], $customer['email'],
            $product_name, $price_per_day, $total_price, $duration_value, $duration_unit,
            $duration_text, $message, $status, $product_id, $customer_id, $requested_quantity
        );

        if ($stmtInsert->execute()) {
            $msg_text = "New Rental Request: " . $request_id . "\nProduct: " . $product_name . "\nQuantity: " . $requested_quantity . "\nDuration: " . $duration_text . "\nTotal: " . number_format($total_price) . " FRw\nMessage: " . $message;
            
            $stmtMsg = $conn->prepare("
                INSERT INTO messages (product_id, customer_id, customer_name, owner_id, owner_name, message_text, sender, sent_time)
                VALUES (?, ?, ?, ?, ?, ?, 'customer', NOW())
            ");
            $stmtMsg->bind_param("iisiss", $product_id, $customer_id, $customer['fullname'], $product['owner_id'], $owner, $msg_text);
            $stmtMsg->execute();

            $_SESSION['request_success'] = "✅ Your new rental request for <strong>" . htmlspecialchars($product_name) . "</strong> has been sent!";
            header("Location: customer-requests.php");
            exit;
        } else {
            $error = "Failed to send request: " . $stmtInsert->execute();
        }
    }
}

// Pre-fill form values if in edit mode
$form_qty = ($edit_mode && $existingRequest) ? $existingRequest['requested_quantity'] : 1;
$form_dur_val = ($edit_mode && $existingRequest) ? $existingRequest['duration_value'] : "";
$form_dur_unit = ($edit_mode && $existingRequest) ? $existingRequest['duration_unit'] : "days";
$form_msg = ($edit_mode && $existingRequest) ? $existingRequest['message'] : "";
?>
<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>LendLink - <?php echo htmlspecialchars($t['req_rent_title']); ?></title>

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
        .product-info { background: var(--bg-body); padding: 24px; border-radius: 20px; margin-bottom: 28px; border: 1px dashed var(--border-subtle); }
        
        /* Slider */
        .slider-wrapper { position: relative; height: 350px; background: var(--bg-surface); border-radius: 16px; border: 1px solid var(--border-subtle); margin-bottom: 20px; display: flex; justify-content: center; align-items: center; overflow: hidden; }
        .slider-wrapper img { max-width: 100%; max-height: 100%; object-fit: contain; transition: transform 0.3s; }
        .slider-btn { position: absolute; top: 50%; transform: translateY(-50%); background: rgba(0, 0, 0, 0.5); color: white; border: none; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; z-index: 10; transition: 0.2s; backdrop-filter: blur(4px); }
        .slider-btn:hover { background: var(--nav-accent); color: #0a0c10; }
        .slider-prev { left: 16px; } .slider-next { right: 16px; }
        .no-image-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: var(--text-secondary); }
        .no-image-placeholder i { font-size: 4rem; color: var(--border-subtle); margin-bottom: 10px; }

        .product-name { font-size: 1.4rem; font-weight: 800; color: var(--text-primary); margin-bottom: 12px; text-align: center; }
        .product-meta { display: flex; gap: 12px; flex-wrap: wrap; margin-top: 12px; justify-content: center; }
        .product-meta-item { background: var(--bg-surface); padding: 8px 16px; border-radius: 40px; font-size: 0.85rem; font-weight: 600; color: var(--text-primary); border: 1px solid var(--border-subtle); }
        .product-meta-item i { color: var(--nav-accent); margin-right: 6px; }

        .owner-contact-box { display: flex; justify-content: center; gap: 20px; flex-wrap: wrap; margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-subtle); }
        .owner-contact-item { color: var(--text-secondary); font-size: 0.9rem; font-weight: 500; }
        .owner-contact-item i { color: var(--nav-accent); margin-right: 6px; }
        
        /* Messages */
        .warning-box { background: rgba(245, 158, 11, 0.1); border-left: 4px solid #f59e0b; padding: 16px 20px; border-radius: 12px; margin-bottom: 24px; color: #d97706; font-weight: 500; }
        .error-box { background: rgba(239, 68, 68, 0.1); border-left: 4px solid #dc2626; padding: 16px 20px; border-radius: 12px; margin-bottom: 24px; color: #dc2626; font-weight: 500; }
        .queue-box { background: rgba(2, 132, 199, 0.1); border-left: 4px solid #0284c7; padding: 16px 20px; border-radius: 12px; margin-bottom: 24px; color: #0284c7; font-weight: 500; }

        /* Action Choice Box */
        .action-choice-box { background: rgba(255, 215, 102, 0.1); border: 1px solid var(--accent); padding: 20px; border-radius: 16px; margin-bottom: 28px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .action-choice-box p { margin: 0; font-weight: 600; color: var(--text-primary); font-size: 1rem; }
        .action-buttons { display: flex; gap: 10px; }
        .btn-choice { padding: 10px 20px; border-radius: 30px; font-weight: 700; font-size: 0.9rem; text-decoration: none; transition: 0.2s; }
        .btn-choice-edit { background: var(--bg-surface); color: var(--nav-accent); border: 1px solid var(--nav-accent); }
        .btn-choice-edit:hover { background: var(--nav-accent); color: #0a0c10; }
        .btn-choice-new { background: var(--accent); color: #0a0c10; border: 1px solid var(--accent); }
        .btn-choice-new:hover { background: var(--accent-hover); }
        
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
        .btn-update { background: #0284c7; color: white; }
        .btn-update:hover { background: #0369a1; box-shadow: 0 6px 14px rgba(2, 132, 199, 0.3); }
        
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
            .slider-wrapper { height: 250px; }
            .action-choice-box { flex-direction: column; text-align: center; }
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
                            <a href="?lang=en&product_id=<?php echo $product_id; ?>&edit=<?php echo $edit_mode ? 1 : 0; ?>" class="<?php echo $lang_code == 'en' ? 'active' : ''; ?>">English</a>
                            <a href="?lang=rw&product_id=<?php echo $product_id; ?>&edit=<?php echo $edit_mode ? 1 : 0; ?>" class="<?php echo $lang_code == 'rw' ? 'active' : ''; ?>">Kinyarwanda</a>
                            <a href="?lang=sw&product_id=<?php echo $product_id; ?>&edit=<?php echo $edit_mode ? 1 : 0; ?>" class="<?php echo $lang_code == 'sw' ? 'active' : ''; ?>">Kiswahili</a>
                            <a href="?lang=fr&product_id=<?php echo $product_id; ?>&edit=<?php echo $edit_mode ? 1 : 0; ?>" class="<?php echo $lang_code == 'fr' ? 'active' : ''; ?>">Français</a>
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

<section class="request-section">
    <div class="container">
        <div class="request-card">
            
            <a href="browse-products.php" class="btn-back"><i class="fas fa-arrow-left"></i> <?php echo htmlspecialchars($t['req_rent_back']); ?></a>
            
            <h2 class="page-title">
                <i class="fas fa-handshake"></i> 
                <?php echo $edit_mode ? htmlspecialchars($t['req_rent_edit_title']) : htmlspecialchars($t['req_rent_title']); ?>
            </h2>
            <div class="page-subtitle"><?php echo htmlspecialchars($t['req_rent_subtitle']); ?></div>

            <!-- EXISTING REQUEST CHOICE BOX -->
            <?php if($existingRequest && !$edit_mode): ?>
                <div class="action-choice-box">
                    <p><i class="fas fa-info-circle text-warning me-2"></i> <?php echo htmlspecialchars($t['req_rent_existing_notice']); ?></p>
                    <div class="action-buttons">
                        <a href="?product_id=<?php echo $product_id; ?>&edit=1" class="btn-choice btn-choice-edit">
                            <i class="fas fa-edit me-1"></i> <?php echo htmlspecialchars($t['req_rent_btn_edit']); ?>
                        </a>
                        <!-- Just a link to the same page without edit=1 to clear the form -->
                        <a href="?product_id=<?php echo $product_id; ?>" class="btn-choice btn-choice-new">
                            <i class="fas fa-plus-circle me-1"></i> <?php echo htmlspecialchars($t['req_rent_btn_new']); ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <!-- CANCEL EDIT BUTTON -->
            <?php if($edit_mode): ?>
                <div class="alert alert-info d-flex justify-content-between align-items-center" style="border-radius: 12px; border-left: 4px solid #0284c7; background: rgba(2, 132, 199, 0.1); color: #0284c7;">
                    <span><i class="fas fa-edit me-2"></i> You are currently editing your latest request.</span>
                    <a href="?product_id=<?php echo $product_id; ?>" class="btn btn-sm btn-outline-info" style="border-radius: 20px; font-weight: 700;"><?php echo htmlspecialchars($t['req_rent_cancel_edit']); ?></a>
                </div>
            <?php endif; ?>

            <!-- WARNING MESSAGE -->
            <?php if(!empty($warning)): ?>
                <div class="warning-box">
                    <i class="fas fa-exclamation-triangle me-2"></i> <?php echo $warning; ?>
                </div>
            <?php endif; ?>

            <!-- ERROR MESSAGE -->
            <?php if(!empty($error)): ?>
                <div class="error-box">
                    <i class="fas fa-times-circle me-2"></i> <?php echo $error; ?>
                </div>
            <?php endif; ?>

            <!-- QUEUE POSITION MESSAGE -->
            <?php if($queue_position > 0 && !$edit_mode): ?>
                <div class="queue-box">
                    <i class="fas fa-users me-2"></i> <?php echo sprintf(htmlspecialchars($t['req_rent_queue']), $queue_position); ?>
                </div>
            <?php endif; ?>

            <!-- PRODUCT INFO -->
            <div class="product-info">
                <!-- ===== NEW SLIDER GALLERY ===== -->
                <div class="slider-wrapper">
                    <?php if(count($all_images) > 0): ?>
                        <?php if(count($all_images) > 1): ?>
                            <button type="button" class="slider-btn slider-prev" onclick="changeSlide(-1)"><i class="fas fa-chevron-left"></i></button>
                        <?php endif; ?>
                        <img src="<?php echo htmlspecialchars($all_images[0]); ?>" id="mainProductImage" alt="<?php echo htmlspecialchars($product['product_name']); ?>">
                        <?php if(count($all_images) > 1): ?>
                            <button type="button" class="slider-btn slider-next" onclick="changeSlide(1)"><i class="fas fa-chevron-right"></i></button>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="no-image-placeholder"><i class="fas fa-image"></i><span>No Images Available</span></div>
                    <?php endif; ?>
                </div>
                <!-- ===== END SLIDER ===== -->

                <div class="product-name"><?php echo htmlspecialchars($product['product_name']); ?></div>
                
                <div class="product-meta">
                    <span class="product-meta-item"><i class="fas fa-user"></i> <?php echo htmlspecialchars($t['req_rent_owner']); ?>: <?php echo htmlspecialchars($product['owner_name']); ?></span>
                    <span class="product-meta-item"><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($product['location']); ?></span>
                    <span class="product-meta-item"><i class="fas fa-cubes"></i> <?php echo htmlspecialchars($t['req_rent_avail']); ?>: <?php echo $available_quantity; ?> <?php echo htmlspecialchars($t['req_rent_items']); ?></span>
                </div>

                <div class="owner-contact-box">
                    <div class="owner-contact-item"><i class="fas fa-phone-alt"></i> <?php echo htmlspecialchars($product['owner_phone']); ?></div>
                    <div class="owner-contact-item"><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($product['owner_email']); ?></div>
                </div>
            </div>

            <!-- REQUEST FORM -->
            <form method="POST">
                <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">

                <div class="row">
                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-user me-1"></i> <?php echo htmlspecialchars($t['req_rent_name']); ?></label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($customer['fullname']); ?>" readonly>
                    </div>
                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($t['req_rent_phone']); ?></label>
                        <input type="text" class="form-control" value="<?php echo htmlspecialchars($customer['phone']); ?>" readonly>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label"><i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($t['req_rent_email']); ?></label>
                    <input type="email" class="form-control" value="<?php echo htmlspecialchars($customer['email']); ?>" readonly>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-cubes me-1"></i> <?php echo htmlspecialchars($t['req_rent_qty']); ?> <span class="text-danger">*</span></label>
                        <input type="number" name="requested_quantity" id="requestedQuantity" class="form-control" min="1" max="<?php echo $available_quantity; ?>" value="<?php echo $form_qty; ?>" required>
                        <small style="color: var(--text-secondary); margin-top: 6px; display: block;">
                            <?php echo htmlspecialchars($t['req_rent_max_qty']); ?>: <?php echo $available_quantity; ?>
                        </small>
                    </div>

                    <div class="col-md-6 mb-4">
                        <label class="form-label"><i class="fas fa-clock me-1"></i> <?php echo htmlspecialchars($t['req_rent_duration']); ?> <span class="text-danger">*</span></label>
                        <div class="duration-group">
                            <input type="number" name="duration_value" id="durationValue" class="form-control" placeholder="0" min="1" value="<?php echo $form_dur_val; ?>" required>
                            <select name="duration_unit" id="durationUnit" class="form-select" required>
                                <option value="hours" <?php echo $form_dur_unit == 'hours' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_hours']); ?></option>
                                <option value="days" <?php echo $form_dur_unit == 'days' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_days']); ?></option>
                                <option value="weeks" <?php echo $form_dur_unit == 'weeks' ? 'selected' : ''; ?>><?php echo htmlspecialchars($t['req_rent_weeks']); ?></option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="price-preview" id="pricePreview">
                    <i class="fas fa-calculator"></i> <?php echo htmlspecialchars($t['req_rent_total']); ?>: <span id="totalPriceDisplay" style="margin-left: 8px;">0</span> FRw
                </div>

                <div class="mb-4 mt-4">
                    <label class="form-label"><i class="fas fa-comment me-1"></i> <?php echo htmlspecialchars($t['req_rent_msg']); ?></label>
                    <textarea name="message" class="form-control" rows="4" placeholder="<?php echo htmlspecialchars($t['req_rent_msg_ph']); ?>"><?php echo htmlspecialchars($form_msg); ?></textarea>
                </div>

                <?php if($edit_mode): ?>
                    <button type="submit" name="update_request" class="btn-send btn-update">
                        <i class="fas fa-save me-2"></i> <?php echo htmlspecialchars($t['req_rent_update_btn']); ?>
                    </button>
                <?php else: ?>
                    <button type="submit" name="send_request" class="btn-send">
                        <i class="fas fa-paper-plane me-2"></i> <?php echo htmlspecialchars($t['req_rent_btn']); ?>
                    </button>
                <?php endif; ?>
            </form>
        </div>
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

    const productImages = <?php echo json_encode($all_images); ?>;
    let currentImageIndex = 0;
    function changeSlide(direction) {
        if(productImages.length <= 1) return;
        currentImageIndex += direction;
        if(currentImageIndex < 0) { currentImageIndex = productImages.length - 1; } 
        else if(currentImageIndex >= productImages.length) { currentImageIndex = 0; }
        document.getElementById('mainProductImage').src = productImages[currentImageIndex];
    }

    const priceDay = <?php echo $product['price']; ?>;
    const priceHour = <?php echo !empty($product['price_hour']) ? $product['price_hour'] : ($product['price'] / 24); ?>;
    const priceWeek = <?php echo !empty($product['price_week']) ? $product['price_week'] : ($product['price'] * 7); ?>;
    const maxQuantity = <?php echo $available_quantity; ?>;
    
    function calculateTotal() {
        let durationValue = parseFloat(document.getElementById('durationValue').value) || 0;
        let durationUnit = document.getElementById('durationUnit').value;
        let quantity = parseInt(document.getElementById('requestedQuantity').value) || 1;
        let total = 0;
        if (durationValue > 0) {
            if (durationUnit === 'hours') { total = priceHour * durationValue * quantity; } 
            else if (durationUnit === 'weeks') { total = priceWeek * durationValue * quantity; } 
            else { total = priceDay * durationValue * quantity; }
        }
        document.getElementById('totalPriceDisplay').innerText = Math.round(total).toLocaleString();
    }
    function validateQuantity() {
        let input = document.getElementById('requestedQuantity');
        let quantity = parseInt(input.value);
        if (quantity > maxQuantity) { input.value = maxQuantity; alert('Only ' + maxQuantity + ' item(s) available!'); }
        if (quantity < 1) { input.value = 1; }
        calculateTotal();
    }
    
    if(document.getElementById('requestedQuantity')) {
        document.getElementById('requestedQuantity').addEventListener('input', validateQuantity);
        document.getElementById('durationValue').addEventListener('input', calculateTotal);
        document.getElementById('durationUnit').addEventListener('change', calculateTotal);
        calculateTotal(); // Calculate on page load (crucial for edit mode)
    }

    document.addEventListener('DOMContentLoaded', function() { applySavedTheme(); document.getElementById('footerYear').textContent = new Date().getFullYear(); });
</script>
</body>
</html>