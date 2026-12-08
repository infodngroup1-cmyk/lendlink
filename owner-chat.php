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
    $redirect_url = strtok($_SERVER["REQUEST_URI"], '?');
    $params = [];
    if (isset($_GET['customer_id'])) $params[] = "customer_id=" . urlencode($_GET['customer_id']);
    if (isset($_GET['product_id'])) $params[] = "product_id=" . urlencode($_GET['product_id']);
    if (!empty($params)) $redirect_url .= "?" . implode("&", $params);
    header("Location: " . $redirect_url);
    exit;
}
$lang_file = __DIR__ . "/lang/{$lang_code}.php";
$t = file_exists($lang_file) ? include($lang_file) : include(__DIR__ . "/lang/en.php");

$owner_id = $_SESSION['user_id'];
$owner_name = $_SESSION['name'] ?? "Owner";

/* GET DATA */
$customer_id = intval($_GET['customer_id'] ?? 0);
$product_id  = intval($_GET['product_id'] ?? 0);

if ($customer_id <= 0 || $product_id <= 0) {
    die("Invalid chat");
}

/* GET CUSTOMER + PRODUCT INFO */
$stmt = $conn->prepare("
    SELECT u.fullname AS customer_name, u.profile_picture AS customer_pic, p.product_name
    FROM users u, products p
    WHERE u.id = ? AND p.id = ?
");
$stmt->bind_param("ii", $customer_id, $product_id);
$stmt->execute();
$info = $stmt->get_result()->fetch_assoc();

if (!$info) {
    die("Chat not found");
}

$customer_name = $info['customer_name'];
$customer_pic = $info['customer_pic'] ?? '';
$product_name = $info['product_name'];

/* GET NAVBAR USER INFO */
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

// File upload function
function uploadAttachment($file) {
    $target_dir = "uploads/chat_attachments/";
    if (!is_dir($target_dir)) mkdir($target_dir, 0777, true);

    $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $file_size = $file["size"];

    $allowed_images = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowed_audio = ['mp3', 'wav', 'ogg', 'm4a'];
    $allowed_video = ['mp4', 'webm', 'mov'];
    $allowed_docs = ['pdf', 'doc', 'docx', 'txt'];
    $all_allowed = array_merge($allowed_images, $allowed_audio, $allowed_video, $allowed_docs);

    if (!in_array($file_extension, $all_allowed)) return ['error' => 'File type not allowed'];
    if ($file_size > 20 * 1024 * 1024) return ['error' => 'File too large (max 20MB)'];

    $category = 'document';
    if (in_array($file_extension, $allowed_images)) $category = 'image';
    elseif (in_array($file_extension, $allowed_audio)) $category = 'audio';
    elseif (in_array($file_extension, $allowed_video)) $category = 'video';

    $file_name = time() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '', $file["name"]);
    $target_file = $target_dir . $file_name;

    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return ['success' => true, 'file_path' => $target_file, 'file_name' => $file["name"], 'file_size' => $file_size, 'category' => $category, 'extension' => $file_extension];
    }
    return ['error' => 'Failed to upload file'];
}

/* SEND MESSAGE (OWNER REPLY) */
if (isset($_POST['send'])) {
    $message = trim($_POST['message'] ?? '');
    $reply_to_id = !empty($_POST['reply_to_id']) ? intval($_POST['reply_to_id']) : null;
    $attachment_path = "";
    $attachment_type = "";
    $attachment_name = "";
    $attachments_json = null;
    $error = "";

    // Handle file upload
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
        $upload_result = uploadAttachment($_FILES['attachment']);
        if (isset($upload_result['success'])) {
            $attachment_path = $upload_result['file_path'];
            $attachment_type = $upload_result['category'];
            $attachment_name = $upload_result['file_name'];
            $attachments_json = json_encode([[
                'file_path' => $attachment_path,
                'file_name' => $attachment_name,
                'file_size' => $upload_result['file_size'],
                'category' => $attachment_type
            ]]);
        } else {
            $error = $t['chat_file_err'];
        }
    }

    if (empty($error) && (!empty($message) || !empty($attachment_path))) {
        $stmt_ins = $conn->prepare("
            INSERT INTO messages
            (product_id, customer_id, customer_name, owner_id, owner_name, message_text, reply_to_id, sender, status, attachment_path, attachment_type, attachment_name, attachments, sent_time)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'owner', 'sent', ?, ?, ?, ?, NOW())
        ");

        // FIXED: message_text is now bound as a string (s), not an integer
        $stmt_ins->bind_param(
            "iisississss",
            $product_id, $customer_id, $customer_name, $owner_id, $owner_name,
            $message, $reply_to_id, $attachment_path, $attachment_type, $attachment_name, $attachments_json
        );

        if ($stmt_ins->execute()) {
            header("Location: owner-chat.php?customer_id=$customer_id&product_id=$product_id");
            exit;
        } else {
            $error = $t['chat_send_err'] . " " . $conn->error;
        }
    } elseif (empty($error)) {
        $error = $t['chat_empty_err'];
    }
}

/* GET CHAT MESSAGES */
$messages_sql = "
    SELECT m.*, r.message_text as reply_text, r.sender as reply_sender
    FROM messages m
    LEFT JOIN messages r ON m.reply_to_id = r.id
    WHERE ((m.customer_id = $customer_id AND m.owner_id = $owner_id) OR (m.customer_id = $owner_id AND m.owner_id = $customer_id))
    AND m.product_id = $product_id
    ORDER BY m.sent_time ASC
";
$messages_result = $conn->query($messages_sql);
$messages = [];
if ($messages_result) {
    while ($row = $messages_result->fetch_assoc()) { $messages[] = $row; }
}

/* MARK AS DELIVERED */
$conn->query("UPDATE messages SET status = 'delivered', delivered_time = NOW() WHERE owner_id = $owner_id AND customer_id = $customer_id AND status = 'sent' AND sender = 'customer'");
?>

<!DOCTYPE html>
<html lang="<?php echo $lang_code; ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <title>LendLink - Chat</title>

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
            --chat-bg: #f0f2f5;
            --bubble-owner: #FFD966;
            --bubble-owner-text: #0a0c10;
            --bubble-customer: #ffffff;
            --bubble-customer-text: #0f172a;
            /* Composer (WhatsApp style) */
            --composer-bg: #f0f2f5;
            --reply-bg: rgba(0,0,0,0.06);
            --reply-accent: #2f9ee0;
        }
        body.dark-theme {
            --bg-body: #0f172a; --bg-surface: #1e293b; --bg-navbar: #0f172a; --bg-footer: #0f172a;
            --text-primary: #f8fafc; --text-secondary: #cbd5e1; --text-navbar: #f8fafc;
            --nav-accent: #FFD966; --border-subtle: #334155;
            --shadow-card: 0 12px 26px -8px rgba(0, 0, 0, 0.4); --shadow-hover: 0 24px 40px -12px rgba(0, 0, 0, 0.6);
            --chat-bg: #0b1120;
            --bubble-owner: #b8860b;
            --bubble-owner-text: #ffffff;
            --bubble-customer: #1e293b;
            --bubble-customer-text: #f8fafc;
            --composer-bg: #2a2d31;
            --reply-bg: #1e2124;
            --reply-accent: #53bdeb;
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

        /* ===== CHAT UI ===== */
        .chat-wrapper { flex: 1; max-width: 1000px; width: 100%; margin: 30px auto; padding: 0 20px; display: flex; flex-direction: column; }
        .chat-card { background: var(--bg-surface); border-radius: 24px; overflow: hidden; box-shadow: var(--shadow-card); border: 1px solid var(--border-subtle); display: flex; flex-direction: column; height: calc(100vh - 140px); height: calc(100dvh - 140px); min-height: 550px; }

        .chat-header { background: var(--bg-surface); padding: 16px 24px; border-bottom: 1px solid var(--border-subtle); display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .back-btn { background: var(--bg-body); border: 1px solid var(--border-subtle); border-radius: 50px; padding: 8px 20px; color: var(--text-primary); font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; font-size: 0.9rem; }
        .back-btn:hover { background: var(--border-subtle); transform: translateX(-3px); color: var(--text-primary); }

        .customer-avatar { width: 50px; height: 50px; border-radius: 50%; background: rgba(255,215,102,0.15); display: flex; align-items: center; justify-content: center; border: 2px solid var(--accent); overflow: hidden; }
        .customer-avatar i { font-size: 24px; color: var(--nav-accent); }
        .customer-avatar img { width: 100%; height: 100%; object-fit: cover; }

        .customer-info h3 { color: var(--text-primary); font-size: 1.1rem; font-weight: 800; margin-bottom: 2px; }
        .customer-info p { color: var(--text-secondary); font-size: 0.8rem; margin: 0; font-weight: 500; }

        .product-badge { background: rgba(255,215,102,0.15); padding: 6px 14px; border-radius: 30px; font-size: 0.75rem; color: var(--nav-accent); font-weight: 700; margin-left: auto; border: 1px solid rgba(255,215,102,0.3); }

        .chat-messages { flex: 1; overflow-y: auto; padding: 24px; background: var(--chat-bg); display: flex; flex-direction: column; gap: 16px; }

        /* Message Row */
        .message { display: flex; align-items: center; gap: 10px; margin-bottom: 4px; animation: fadeIn 0.3s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }

        .message.sent { justify-content: flex-end; }
        .message.received { justify-content: flex-start; }

        .message-bubble { max-width: 70%; padding: 12px 16px; border-radius: 20px; position: relative; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
        .message.sent .message-bubble { background: var(--bubble-owner); color: var(--bubble-owner-text); border-bottom-right-radius: 4px; }
        .message.received .message-bubble { background: var(--bubble-customer); color: var(--bubble-customer-text); border: 1px solid var(--border-subtle); border-bottom-left-radius: 4px; }

        .message-text { font-size: 0.95rem; line-height: 1.4; word-wrap: break-word; }

        /* Reply Quote Box inside Bubble */
        .reply-quote { background: rgba(0,0,0,0.1); padding: 8px 12px; border-radius: 10px; margin-bottom: 8px; border-left: 4px solid var(--reply-accent); font-size: 0.8rem; display: flex; flex-direction: column; gap: 2px; }
        .message.received .reply-quote { background: var(--bg-body); }
        .reply-quote strong { color: var(--reply-accent); }
        .message.sent .reply-quote strong { color: #0b5d8c; }
        body.dark-theme .message.sent .reply-quote strong { color: #bfe7ff; }

        .message-time { font-size: 0.7rem; margin-top: 6px; opacity: 0.7; display: flex; align-items: center; gap: 6px; justify-content: flex-end; }
        .message.received .message-time { justify-content: flex-start; }

        /* Side Reply Button */
        .msg-reply-btn {
            background: var(--bg-surface);
            border: 1px solid var(--border-subtle);
            color: var(--text-secondary);
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.2s;
            opacity: 0;
            flex-shrink: 0;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
            touch-action: manipulation;
        }
        .message:hover .msg-reply-btn { opacity: 1; }
        .msg-reply-btn:hover { background: var(--accent); color: #0a0c10; transform: scale(1.1); border-color: var(--accent); }

        /* Attachments */
        .attachment-container { margin-top: 8px; }
        .attachment-image { max-width: 200px; max-height: 150px; border-radius: 12px; cursor: pointer; transition: transform 0.2s; }
        .attachment-image:hover { transform: scale(1.02); }
        .attachment-video { max-width: 250px; border-radius: 12px; }
        .attachment-audio { width: 200px; margin-top: 5px; }
        .attachment-document { display: inline-flex; align-items: center; gap: 10px; padding: 8px 12px; background: rgba(0,0,0,0.1); border-radius: 12px; text-decoration: none; color: inherit; }
        .message.received .attachment-document { background: var(--bg-body); }
        .attachment-document i { font-size: 1.3rem; }

        /* ===== COMPOSER (WhatsApp style) ===== */
        .chat-input { padding: 10px 16px; padding-bottom: calc(10px + env(safe-area-inset-bottom)); background: var(--bg-surface); border-top: 1px solid var(--border-subtle); }
        .composer { background: var(--composer-bg); border-radius: 14px; overflow: hidden; }

        .reply-preview-box { display: none; align-items: center; gap: 10px; margin: 8px 8px 0; padding: 8px 10px 8px 12px; background: var(--reply-bg); border-left: 4px solid var(--reply-accent); border-radius: 8px; }
        .reply-preview-box.show { display: flex; animation: fadeSlide 0.15s ease; }
        .reply-content { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
        .reply-content strong { color: var(--reply-accent); font-size: 0.85rem; font-weight: 700; }
        .reply-content span { color: var(--text-secondary); font-size: 0.85rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .btn-cancel-reply { background: none; border: none; color: var(--text-secondary); font-size: 1rem; padding: 4px 6px; cursor: pointer; flex-shrink: 0; }
        .btn-cancel-reply:hover { color: #dc2626; }

        .composer-row { display: flex; align-items: flex-end; gap: 2px; padding: 6px 8px; }
        .composer-icon { width: 40px; height: 40px; margin: 0; flex-shrink: 0; display: flex; align-items: center; justify-content: center; background: none; border: none; border-radius: 50%; color: var(--text-secondary); font-size: 1.25rem; cursor: pointer; transition: 0.2s; touch-action: manipulation; }
        .composer-icon:hover, .composer-icon.active { color: var(--nav-accent); background: var(--reply-bg); }
        .composer-row textarea { flex: 1; min-width: 0; min-height: 40px; max-height: 120px; padding: 9px 6px; border: none; outline: none; background: transparent; color: var(--text-primary); resize: none; font-family: inherit; font-size: 16px; line-height: 1.4; }
        .composer-row textarea::placeholder { color: var(--text-secondary); opacity: 0.8; }
        .send-btn { width: 40px; height: 40px; flex-shrink: 0; border: none; border-radius: 50%; background: var(--accent); color: #0a0c10; display: flex; align-items: center; justify-content: center; transition: 0.2s; cursor: pointer; touch-action: manipulation; }
        .send-btn:hover { background: var(--accent-hover); transform: scale(1.05); }

        .file-preview { display: none; align-items: center; gap: 12px; margin: 8px 8px 0; padding: 8px 12px; background: var(--reply-bg); border-radius: 8px; color: var(--text-primary); font-size: 0.85rem; }
        .file-preview.show { display: flex; }
        .file-preview span { flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .remove-file { background: none; border: none; color: #dc2626; cursor: pointer; font-size: 1rem; }

        .emoji-panel { display: none; flex-wrap: wrap; gap: 2px; padding: 8px; border-top: 1px solid var(--border-subtle); }
        .emoji-panel.show { display: flex; }
        .emoji-panel button { width: 40px; height: 40px; background: none; border: none; border-radius: 8px; font-size: 1.4rem; cursor: pointer; touch-action: manipulation; }
        .emoji-panel button:hover { background: var(--reply-bg); }

        .empty-messages { text-align: center; padding: 60px 20px; color: var(--text-secondary); margin: auto; }
        .empty-messages i { font-size: 4rem; color: var(--nav-accent); opacity: 0.3; margin-bottom: 16px; }

        .image-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 2000; justify-content: center; align-items: center; cursor: pointer; }
        .image-modal img { max-width: 90%; max-height: 90%; border-radius: 8px; }
        .image-modal .close-modal { position: absolute; top: 20px; right: 40px; color: white; font-size: 40px; cursor: pointer; }

        .alert-custom { position: fixed; top: 20px; right: 20px; z-index: 2001; min-width: 300px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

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
            .chat-wrapper { margin: 15px auto; padding: 0 10px; }
            .chat-card { height: calc(100vh - 120px); height: calc(100dvh - 120px); min-height: 450px; border-radius: 16px; }
            .chat-header { flex-direction: column; text-align: center; padding: 16px; gap: 10px; }
            .product-badge { margin-left: 0; }
            .chat-messages { padding: 16px 12px; }
            .message-bubble { max-width: 80%; }
            .msg-reply-btn { opacity: 1; } /* Always visible on mobile */
            .chat-input { padding: 8px 8px; padding-bottom: calc(8px + env(safe-area-inset-bottom)); }
            footer { padding: 20px 16px 16px; }
        }
    </style>
    <script>
        (function() { try { if (localStorage.getItem('lendlink-theme') === 'dark') { document.documentElement.classList.add('dark-theme'); } } catch (e) {} })();
    </script>
</head>
<body>
<script>
    try { if (localStorage.getItem('lendlink-theme') === 'dark') document.body.classList.add('dark-theme'); } catch (e) {}
</script>

<!-- NAVBAR -->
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
                <li class="nav-item"><a class="nav-link active" href="owner-message.php"><?php echo htmlspecialchars($t['dash_nav_messages']); ?></a></li>
                <li class="nav-item"><a class="nav-link" href="owner-requests.php"><?php echo htmlspecialchars($t['dash_nav_requests']); ?></a></li>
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
                            <a href="?lang=en&customer_id=<?php echo $customer_id; ?>&product_id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'en' ? 'active' : ''; ?>">English</a>
                            <a href="?lang=rw&customer_id=<?php echo $customer_id; ?>&product_id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'rw' ? 'active' : ''; ?>">Kinyarwanda</a>
                            <a href="?lang=sw&customer_id=<?php echo $customer_id; ?>&product_id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'sw' ? 'active' : ''; ?>">Kiswahili</a>
                            <a href="?lang=fr&customer_id=<?php echo $customer_id; ?>&product_id=<?php echo $product_id; ?>" class="<?php echo $lang_code == 'fr' ? 'active' : ''; ?>">Français</a>
                        </div>
                    </div>
                </li>

                <li class="nav-item profile-dropdown-wrapper">
                    <button class="profile-trigger" onclick="toggleProfileMenu(event)" aria-haspopup="true" aria-expanded="false" id="profileBtn">
                        <?php if (!empty($profile_picture)): ?>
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

<!-- CHAT UI -->
<div class="chat-wrapper">
    <div class="chat-card">
        <div class="chat-header">
            <a href="owner-message.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> <?php echo htmlspecialchars($t['chat_back']); ?>
            </a>
            <div class="customer-avatar">
                <?php if (!empty($customer_pic)): ?>
                    <img src="<?php echo htmlspecialchars($customer_pic); ?>" alt="Customer">
                <?php else: ?>
                    <i class="fas fa-user-circle"></i>
                <?php endif; ?>
            </div>
            <div class="customer-info">
                <h3><?php echo htmlspecialchars($customer_name); ?></h3>
                <p><i class="fas fa-user"></i> <?php echo htmlspecialchars($t['chat_customer']); ?></p>
            </div>
            <div class="product-badge">
                <i class="fas fa-box me-1"></i> <?php echo htmlspecialchars($product_name); ?>
            </div>
        </div>

        <div class="chat-messages" id="chatMessages">
            <?php if (count($messages) > 0): ?>
                <?php foreach ($messages as $msg): ?>
                    <?php
                    $is_sent = ($msg['sender'] == 'owner');
                    // Data for the reply preview
                    $reply_name = $is_sent ? 'You' : $customer_name;
                    $reply_text = !empty($msg['message_text'])
                        ? mb_substr($msg['message_text'], 0, 60)
                        : '📎 Attachment';
                    ?>
                    <div class="message <?php echo $is_sent ? 'sent' : 'received'; ?>">

                        <!-- Reply Button on Left for Sent -->
                        <?php if ($is_sent): ?>
                            <button type="button" class="msg-reply-btn" aria-label="Reply"
                                data-id="<?php echo (int)$msg['id']; ?>"
                                data-name="<?php echo htmlspecialchars($reply_name); ?>"
                                data-text="<?php echo htmlspecialchars($reply_text); ?>">
                                <i class="fas fa-reply"></i>
                            </button>
                        <?php endif; ?>

                        <div class="message-bubble">
                            <!-- Reply Quote -->
                            <?php if (!empty($msg['reply_to_id']) && !empty($msg['reply_text'])): ?>
                                <div class="reply-quote">
                                    <strong><?php echo $msg['reply_sender'] == 'owner' ? 'You' : htmlspecialchars($customer_name); ?></strong>
                                    <span><?php
                                        $rq = $msg['reply_text'];
                                        echo htmlspecialchars(mb_strlen($rq) > 60 ? mb_substr($rq, 0, 60) . '...' : $rq);
                                    ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($msg['message_text'])): ?>
                                <div class="message-text"><?php echo nl2br(htmlspecialchars($msg['message_text'])); ?></div>
                            <?php endif; ?>

                            <!-- Attachments Render -->
                            <?php
                            $has_attachment = false;
                            $attachments_to_show = [];
                            if (!empty($msg['attachments'])) {
                                $attachments_to_show = json_decode($msg['attachments'], true);
                                if (is_array($attachments_to_show)) $has_attachment = true;
                            } elseif (!empty($msg['attachment_path']) && file_exists($msg['attachment_path'])) {
                                $attachments_to_show = [[
                                    'file_path' => $msg['attachment_path'],
                                    'file_name' => $msg['attachment_name'] ?? basename($msg['attachment_path']),
                                    'category' => $msg['attachment_type'] ?? 'document'
                                ]];
                                $has_attachment = true;
                            }
                            ?>

                            <?php if ($has_attachment && !empty($attachments_to_show)): ?>
                                <div class="attachment-container">
                                    <?php foreach ($attachments_to_show as $attachment): ?>
                                        <?php $category = $attachment['category'] ?? 'document'; $file_path = $attachment['file_path'] ?? ''; $file_name = $attachment['file_name'] ?? 'File'; ?>
                                        <?php if ($category == 'image' && !empty($file_path)): ?>
                                            <img src="<?php echo htmlspecialchars($file_path); ?>" class="attachment-image" onclick="openImageModal(this.src)" alt="Image">
                                        <?php elseif ($category == 'video' && !empty($file_path)): ?>
                                            <video controls class="attachment-video"><source src="<?php echo htmlspecialchars($file_path); ?>"></video>
                                        <?php elseif ($category == 'audio' && !empty($file_path)): ?>
                                            <audio controls class="attachment-audio"><source src="<?php echo htmlspecialchars($file_path); ?>"></audio>
                                        <?php else: ?>
                                            <a href="<?php echo htmlspecialchars($file_path); ?>" download class="attachment-document">
                                                <i class="fas fa-file-alt"></i><span><?php echo htmlspecialchars($file_name); ?></span><i class="fas fa-download"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="message-time">
                                <i class="far fa-clock"></i> <?php echo date('h:i A, d M', strtotime($msg['sent_time'])); ?>
                                <?php if ($is_sent): ?>
                                    <?php if ($msg['status'] == 'delivered' || !empty($msg['delivered_time'])): ?>
                                        <i class="fas fa-check-double" style="color: #22c55e;"></i>
                                    <?php else: ?>
                                        <i class="fas fa-check"></i>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Reply Button on Right for Received -->
                        <?php if (!$is_sent): ?>
                            <button type="button" class="msg-reply-btn" aria-label="Reply"
                                data-id="<?php echo (int)$msg['id']; ?>"
                                data-name="<?php echo htmlspecialchars($reply_name); ?>"
                                data-text="<?php echo htmlspecialchars($reply_text); ?>">
                                <i class="fas fa-reply"></i>
                            </button>
                        <?php endif; ?>

                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-messages">
                    <i class="fas fa-comments"></i>
                    <h4><?php echo htmlspecialchars($t['chat_start_convo']); ?></h4>
                    <p><?php echo htmlspecialchars($t['chat_start_desc']); ?> <?php echo htmlspecialchars($customer_name); ?> about <?php echo htmlspecialchars($product_name); ?></p>
                </div>
            <?php endif; ?>
        </div>

        <!-- COMPOSER -->
        <div class="chat-input">
            <form method="POST" enctype="multipart/form-data" id="messageForm">
                <input type="hidden" name="send" value="1">
                <input type="hidden" name="reply_to_id" id="replyToIdInput" value="">

                <div class="composer">
                    <!-- Reply preview (like WhatsApp) -->
                    <div class="reply-preview-box" id="replyPreviewBox">
                        <div class="reply-content">
                            <strong id="replyPreviewName"></strong>
                            <span id="replyPreviewText"></span>
                        </div>
                        <button type="button" class="btn-cancel-reply" id="cancelReplyBtn" aria-label="Cancel reply">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>

                    <!-- Selected file preview -->
                    <div id="filePreview" class="file-preview">
                        <i class="fas fa-file"></i>
                        <span id="fileName"></span>
                        <button type="button" class="remove-file" onclick="clearFile()" aria-label="Remove file"><i class="fas fa-times"></i></button>
                    </div>

                    <div class="composer-row">
                        <label class="composer-icon" for="fileInput" title="Attach"><i class="fas fa-paperclip"></i></label>
                        <input type="file" name="attachment" id="fileInput" hidden accept="image/*,audio/*,video/*,.pdf,.doc,.docx,.txt">
                        <button type="button" class="composer-icon" id="emojiBtn" title="Emoji" aria-label="Emoji"><i class="far fa-face-smile"></i></button>
                        <textarea name="message" id="messageText" rows="1" enterkeyhint="send" autocomplete="off"
                            placeholder="<?php echo htmlspecialchars($t['chat_type_msg']); ?>"></textarea>
                        <button type="submit" class="send-btn" id="sendBtn" aria-label="<?php echo htmlspecialchars($t['chat_send']); ?>">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>

                    <div class="emoji-panel" id="emojiPanel"></div>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="imageModal" class="image-modal" onclick="closeImageModal()">
    <span class="close-modal">&times;</span>
    <img id="modalImage" src="" alt="">
</div>

<?php if (isset($error) && !empty($error)): ?>
<div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
    <i class="fas fa-exclamation-circle me-1"></i> <?php echo htmlspecialchars($error); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
</div>
<?php endif; ?>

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
    // ===== ELEMENTS =====
    const chatMessages = document.getElementById('chatMessages');
    const msgForm      = document.getElementById('messageForm');
    const textarea     = document.getElementById('messageText');
    const replyBox     = document.getElementById('replyPreviewBox');
    const replyIdInput = document.getElementById('replyToIdInput');
    const fileInput    = document.getElementById('fileInput');
    const filePreview  = document.getElementById('filePreview');
    const fileNameSpan = document.getElementById('fileName');
    const emojiPanel   = document.getElementById('emojiPanel');
    const emojiBtn     = document.getElementById('emojiBtn');

    // Scroll to bottom on load
    if (chatMessages) chatMessages.scrollTop = chatMessages.scrollHeight;

    // ===== THEME =====
    function toggleTheme() {
        const body = document.body; const icon = document.getElementById('themeIcon');
        body.classList.toggle('dark-theme');
        const dark = body.classList.contains('dark-theme');
        icon.className = dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
        try { localStorage.setItem('lendlink-theme', dark ? 'dark' : 'light'); } catch (e) {}
    }
    function applySavedTheme() {
        let dark = false;
        try { dark = localStorage.getItem('lendlink-theme') === 'dark'; } catch (e) {}
        document.body.classList.toggle('dark-theme', dark);
        document.getElementById('themeIcon').className = dark ? 'fa-solid fa-sun' : 'fa-solid fa-moon';
    }

    // ===== MENUS =====
    function toggleLangMenu(e) {
        e.stopPropagation(); const menu = document.getElementById('langMenu'); const btn = document.getElementById('langBtn');
        document.getElementById('profileMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }
    function toggleProfileMenu(e) {
        e.stopPropagation(); const menu = document.getElementById('profileMenu'); const btn = document.getElementById('profileBtn');
        document.getElementById('langMenu').classList.remove('show'); menu.classList.toggle('show'); btn.setAttribute('aria-expanded', menu.classList.contains('show'));
    }
    document.addEventListener('click', function (e) {
        const langMenu = document.getElementById('langMenu'); const langBtn = document.getElementById('langBtn');
        const profileMenu = document.getElementById('profileMenu'); const profileBtn = document.getElementById('profileBtn');
        if (!e.target.closest('.lang-dropdown') && langMenu.classList.contains('show')) { langMenu.classList.remove('show'); langBtn.setAttribute('aria-expanded', 'false'); }
        if (!e.target.closest('.profile-dropdown-wrapper') && profileMenu.classList.contains('show')) { profileMenu.classList.remove('show'); profileBtn.setAttribute('aria-expanded', 'false'); }
        // Close emoji panel when clicking outside the composer
        if (!e.target.closest('.composer') && emojiPanel.classList.contains('show')) {
            emojiPanel.classList.remove('show'); emojiBtn.classList.remove('active');
        }
    });

    // ===== REPLY =====
    // Keep focus in the textarea when tapping reply buttons (stops the keyboard closing/reopening)
    function keepFocus(e) { e.preventDefault(); }
    chatMessages.addEventListener('mousedown', function (e) { if (e.target.closest('.msg-reply-btn')) keepFocus(e); });

    // Event delegation: works for all messages, also after auto-refresh replaces them
    chatMessages.addEventListener('click', function (e) {
        const btn = e.target.closest('.msg-reply-btn');
        if (btn) setupReply(btn.dataset.id, btn.dataset.name, btn.dataset.text);
    });

    function setupReply(id, name, text) {
        replyIdInput.value = id;
        document.getElementById('replyPreviewName').textContent = name;
        document.getElementById('replyPreviewText').textContent = text;
        replyBox.classList.add('show');

        // IMPORTANT: focus immediately, inside the tap. Phones only open the
        // keyboard when focus() runs directly in the user's tap (not in setTimeout).
        textarea.focus({ preventScroll: true });
        textarea.scrollIntoView({ behavior: 'smooth', block: 'end' });

        // After the keyboard opens the screen shrinks: scroll again (scroll only)
        setTimeout(function () {
            textarea.scrollIntoView({ block: 'end' });
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }, 400);
    }

    function cancelReply() {
        replyIdInput.value = '';
        replyBox.classList.remove('show');
    }
    const cancelBtn = document.getElementById('cancelReplyBtn');
    cancelBtn.addEventListener('mousedown', keepFocus);
    cancelBtn.addEventListener('click', function () { cancelReply(); textarea.focus(); });

    // ===== TEXTAREA: auto-grow + Enter to send =====
    function autoGrow() {
        textarea.style.height = 'auto';
        textarea.style.height = Math.min(textarea.scrollHeight, 120) + 'px';
    }
    textarea.addEventListener('input', autoGrow);

    textarea.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
            e.preventDefault();
            sendMessage();
        }
    });

    function sendMessage() {
        if (textarea.value.trim() === '' && !(fileInput.files && fileInput.files.length)) return;
        if (msgForm.requestSubmit) msgForm.requestSubmit(); else msgForm.submit();
    }

    // Don't send empty messages with the send button either
    msgForm.addEventListener('submit', function (e) {
        if (textarea.value.trim() === '' && !(fileInput.files && fileInput.files.length)) {
            e.preventDefault();
            textarea.focus();
        }
    });

    // Tapping send keeps the keyboard open until the page reloads
    document.getElementById('sendBtn').addEventListener('mousedown', keepFocus);

    // ===== EMOJI PANEL =====
    ['😀','😂','😊','😍','😘','😉','👍','🙏','👌','🔥','🎉','😢','😮','❤️','✅','👋','🤝','💯','🙌','😎'].forEach(function (em) {
        const b = document.createElement('button');
        b.type = 'button';
        b.textContent = em;
        b.addEventListener('mousedown', keepFocus);
        b.addEventListener('click', function () {
            const start = textarea.selectionStart ?? textarea.value.length;
            const end = textarea.selectionEnd ?? textarea.value.length;
            textarea.setRangeText(em, start, end, 'end');
            textarea.focus();
            autoGrow();
        });
        emojiPanel.appendChild(b);
    });
    emojiBtn.addEventListener('click', function () {
        emojiPanel.classList.toggle('show');
        emojiBtn.classList.toggle('active', emojiPanel.classList.contains('show'));
    });

    // ===== FILE UPLOAD =====
    fileInput.addEventListener('change', function () {
        if (this.files && this.files[0]) {
            fileNameSpan.textContent = this.files[0].name;
            filePreview.classList.add('show');
        } else {
            filePreview.classList.remove('show');
        }
    });
    function clearFile() { fileInput.value = ''; filePreview.classList.remove('show'); }

    // ===== IMAGE MODAL =====
    function openImageModal(src) {
        document.getElementById('imageModal').style.display = 'flex';
        document.getElementById('modalImage').src = src;
    }
    function closeImageModal() { document.getElementById('imageModal').style.display = 'none'; }

    // ===== AUTO REFRESH CHAT =====
    setInterval(function () {
        // Don't refresh while typing, replying or with a file selected
        const typing = document.activeElement === textarea || textarea.value.trim() !== '';
        const busy = replyBox.classList.contains('show') || (fileInput.files && fileInput.files.length);
        if (typing || busy) return;

        fetch(window.location.href, { cache: 'no-store' })
            .then(response => response.text())
            .then(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const newMessages = doc.querySelector('.chat-messages');
                if (newMessages && chatMessages) {
                    const isAtBottom = chatMessages.scrollHeight - chatMessages.scrollTop - chatMessages.clientHeight < 40;
                    if (chatMessages.innerHTML.trim() !== newMessages.innerHTML.trim()) {
                        chatMessages.innerHTML = newMessages.innerHTML;
                        if (isAtBottom) chatMessages.scrollTop = chatMessages.scrollHeight;
                    }
                }
            })
            .catch(err => console.log('Refresh error:', err));
    }, 15000);

    // ===== INIT =====
    document.addEventListener('DOMContentLoaded', function () {
        applySavedTheme();
        document.getElementById('footerYear').textContent = new Date().getFullYear();
    });
</script>

</body>
</html>