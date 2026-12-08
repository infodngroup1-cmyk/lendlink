<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] != "customer") {
    header("Location: login.php");
    exit;
}

require "db.php";

$customer_id = $_SESSION['user_id'];
$customer_name = $_SESSION['name'] ?? "";

// Get product ID from GET or POST
$product_id = isset($_GET['product_id']) ? intval($_GET['product_id']) : (isset($_POST['product_id']) ? intval($_POST['product_id']) : 0);

// Also get owner_id if passed from messages page
$owner_id_param = isset($_GET['owner_id']) ? intval($_GET['owner_id']) : 0;

// If owner_id is provided but no product_id, find any product from that owner
if ($owner_id_param > 0 && $product_id <= 0) {
    $find_product_sql = "SELECT id FROM products WHERE owner_id = $owner_id_param LIMIT 1";
    $find_result = $conn->query($find_product_sql);
    if ($find_result && $find_result->num_rows > 0) {
        $product_id = $find_result->fetch_assoc()['id'];
    }
}

if ($product_id <= 0) {
    header("Location: browse-products.php");
    exit;
}

// Get product and owner info
$product_sql = "
    SELECT p.*, u.id as owner_id, u.fullname as owner_name, u.email as owner_email, u.profile_picture as owner_pic
    FROM products p
    JOIN users u ON p.owner = u.fullname
    WHERE p.id = ?
";
$product_stmt = $conn->prepare($product_sql);
$product_stmt->bind_param("i", $product_id);
$product_stmt->execute();
$product = $product_stmt->get_result()->fetch_assoc();

if (!$product) {
    header("Location: browse-products.php");
    exit;
}

$owner_id = $product['owner_id'];
$owner_name = $product['owner_name'];

// File upload function
function uploadFile($file) {
    $target_dir = "uploads/chat_attachments/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $file_extension = strtolower(pathinfo($file["name"], PATHINFO_EXTENSION));
    $file_size = $file["size"];
    
    $allowed_images = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $allowed_audio = ['mp3', 'wav', 'ogg', 'm4a'];
    $allowed_video = ['mp4', 'webm', 'mov'];
    $allowed_docs = ['pdf', 'doc', 'docx', 'txt'];
    $all_allowed = array_merge($allowed_images, $allowed_audio, $allowed_video, $allowed_docs);
    
    if (!in_array($file_extension, $all_allowed)) {
        return ['error' => 'File type not allowed'];
    }
    
    if ($file_size > 20 * 1024 * 1024) {
        return ['error' => 'File too large (max 20MB)'];
    }
    
    if (in_array($file_extension, $allowed_images)) {
        $category = 'image';
    } elseif (in_array($file_extension, $allowed_audio)) {
        $category = 'audio';
    } elseif (in_array($file_extension, $allowed_video)) {
        $category = 'video';
    } else {
        $category = 'document';
    }
    
    $file_name = time() . "_" . preg_replace('/[^a-zA-Z0-9._-]/', '', $file["name"]);
    $target_file = $target_dir . $file_name;
    
    if (move_uploaded_file($file["tmp_name"], $target_file)) {
        return [
            'success' => true,
            'file_path' => $target_file,
            'file_name' => $file["name"],
            'file_size' => $file_size,
            'category' => $category,
            'extension' => $file_extension
        ];
    }
    return ['error' => 'Failed to upload file'];
}

// Handle sending message
if (isset($_POST['send_message'])) {
    $message_text = trim($_POST['message_text'] ?? '');
    $attachment_json = null;
    $attachment_path = "";
    $attachment_type = "";
    $attachment_name = "";
    
    if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] == 0) {
        $upload_result = uploadFile($_FILES['attachment']);
        if (isset($upload_result['success'])) {
            $attachment_path = $upload_result['file_path'];
            $attachment_type = $upload_result['category'];
            $attachment_name = $upload_result['file_name'];
            $attachments = [$upload_result];
            $attachment_json = json_encode($attachments);
        } else {
            $error = $upload_result['error'];
        }
    }
    
    if (!empty($message_text) || $attachment_json !== null) {
        $message_text_safe = mysqli_real_escape_string($conn, $message_text);
        $attachment_json_safe = $attachment_json !== null ? "'" . mysqli_real_escape_string($conn, $attachment_json) . "'" : "NULL";
        $attachment_path_safe = mysqli_real_escape_string($conn, $attachment_path);
        $attachment_type_safe = mysqli_real_escape_string($conn, $attachment_type);
        $attachment_name_safe = mysqli_real_escape_string($conn, $attachment_name);
        
        $insert_sql = "INSERT INTO messages 
            (product_id, customer_id, customer_name, owner_id, owner_name, message_text, sender, status, 
             attachment_path, attachment_type, attachment_name, attachments, sent_time) 
            VALUES ($product_id, $customer_id, '$customer_name', $owner_id, '$owner_name', '$message_text_safe', 
                    'customer', 'sent', '$attachment_path_safe', '$attachment_type_safe', '$attachment_name_safe', 
                    $attachment_json_safe, NOW())";
        
        if ($conn->query($insert_sql)) {
            header("Location: message-owner.php?product_id=" . $product_id . "&sent=1");
            exit;
        } else {
            $error = "Failed to send message: " . $conn->error;
        }
    } else {
        $error = "Please enter a message or attach a file";
    }
}

// Get conversation history
$conversation_sql = "SELECT * FROM messages 
                    WHERE ((customer_id = $customer_id AND owner_id = $owner_id) 
                       OR (customer_id = $owner_id AND owner_id = $customer_id))
                    AND product_id = $product_id
                    ORDER BY sent_time ASC";
$conversation_result = $conn->query($conversation_sql);
$messages = [];
if ($conversation_result) {
    while($row = $conversation_result->fetch_assoc()) {
        $messages[] = $row;
    }
}

// Mark owner messages as delivered when customer views them
$update_sql = "UPDATE messages SET delivered_time = NOW(), status = 'delivered' 
               WHERE owner_id = $owner_id AND customer_id = $customer_id AND status = 'sent' AND sender = 'owner'";
$conn->query($update_sql);

// Get customer profile
$customer_sql = "SELECT fullname, profile_picture FROM users WHERE id = $customer_id";
$customer_result = $conn->query($customer_sql);
$customer = $customer_result->fetch_assoc();
$profile_pic = $customer['profile_picture'] ?? '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Chat with <?php echo htmlspecialchars($owner_name); ?> - LendLink</title>

    <link rel="icon" type="image/png" sizes="512x512" href="lendlink.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f0f2f5; }

        .navbar { background: #0a0c10; padding: 14px 32px; border-bottom: 1px solid rgba(200,180,100,0.15); }
        .navbar-brand img { width: 170px; }
        .nav-link { color: #f1f5f9 !important; margin-left: 24px; font-weight: 500; }
        .nav-link:hover { color: #c9a53b !important; }
        .nav-link.active { color: #c9a53b !important; border-bottom: 2px solid #c9a53b; }
        .user-badge { background: rgba(201,165,59,0.15); border-radius: 40px; padding: 8px 18px; color: #c9a53b; font-weight: 500; margin-left: 12px; }
        .profile-img { width: 46px; height: 46px; border-radius: 50%; object-fit: cover; border: 2px solid #c9a53b; margin-left: 12px; }
        .btn-logout { background: #dc2626; border-radius: 40px; padding: 8px 22px; color: white; font-weight: 600; margin-left: 12px; text-decoration: none; display: inline-block; }
        .btn-logout:hover { background: #b91c1c; }

        .back-btn { background: #f1f5f9; border: none; border-radius: 40px; padding: 8px 20px; color: #1e293b; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .back-btn:hover { background: #e2e8f0; transform: translateX(-3px); }

        .chat-container { max-width: 1000px; margin: 30px auto; padding: 0 20px; }
        .chat-card { background: white; border-radius: 28px; overflow: hidden; box-shadow: 0 12px 28px rgba(0,0,0,0.1); display: flex; flex-direction: column; height: calc(100vh - 140px); min-height: 550px; }
        
        .chat-header { background: linear-gradient(135deg, #0a0c10, #1a1f2e); padding: 20px 24px; border-bottom: 1px solid rgba(200,180,100,0.2); display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
        .owner-avatar { width: 55px; height: 55px; border-radius: 50%; background: #fef3c7; display: flex; align-items: center; justify-content: center; }
        .owner-avatar i { font-size: 28px; color: #c9a53b; }
        .owner-avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; }
        .owner-info h3 { color: white; font-size: 1.2rem; font-weight: 700; margin-bottom: 4px; }
        .owner-info p { color: #94a3b8; font-size: 0.8rem; margin: 0; }
        .product-badge { background: rgba(201,165,59,0.2); padding: 6px 14px; border-radius: 30px; font-size: 0.75rem; color: #c9a53b; margin-left: auto; }
        
        .chat-messages { flex: 1; overflow-y: auto; padding: 24px; background: #f8fafc; display: flex; flex-direction: column; gap: 16px; }
        
        .message { display: flex; margin-bottom: 8px; animation: fadeIn 0.3s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        
        /* CUSTOMER VIEW: Customer messages on RIGHT, Owner messages on LEFT */
        .message.sent { justify-content: flex-end; }
        .message.received { justify-content: flex-start; }
        
        .message-bubble { max-width: 70%; padding: 12px 16px; border-radius: 20px; position: relative; }
        .message.sent .message-bubble { background: linear-gradient(135deg, #c9a53b, #b8942e); color: white; border-bottom-right-radius: 4px; }
        .message.received .message-bubble { background: white; color: #1e293b; border: 1px solid #e2e8f0; border-bottom-left-radius: 4px; }
        
        .message-text { font-size: 0.9rem; line-height: 1.4; word-wrap: break-word; }
        .message-time { font-size: 0.65rem; margin-top: 8px; opacity: 0.7; display: flex; align-items: center; gap: 6px; }
        .message.sent .message-time { justify-content: flex-end; }
        
        .attachment-container { margin-top: 10px; }
        .attachment-image { max-width: 200px; max-height: 150px; border-radius: 12px; cursor: pointer; transition: transform 0.2s; }
        .attachment-image:hover { transform: scale(1.02); }
        .attachment-video { max-width: 250px; border-radius: 12px; }
        .attachment-audio { width: 200px; margin-top: 5px; }
        .attachment-document { display: inline-flex; align-items: center; gap: 10px; padding: 8px 12px; background: rgba(0,0,0,0.05); border-radius: 12px; text-decoration: none; color: inherit; }
        .message.received .attachment-document { background: #f1f5f9; }
        .message.sent .attachment-document { background: rgba(255,255,255,0.2); }
        .attachment-document i { font-size: 1.3rem; }
        
        .chat-input { padding: 20px 24px; background: white; border-top: 1px solid #eef2f6; }
        .input-group-custom { display: flex; gap: 12px; align-items: flex-end; flex-wrap: wrap; }
        .input-group-custom textarea { flex: 1; border-radius: 24px; padding: 12px 18px; border: 1px solid #e2e8f0; resize: none; font-family: inherit; font-size: 0.9rem; transition: 0.2s; }
        .input-group-custom textarea:focus { outline: none; border-color: #c9a53b; box-shadow: 0 0 0 3px rgba(201,165,59,0.1); }
        
        .attach-btn { background: #f1f5f9; border: none; border-radius: 50%; width: 44px; height: 44px; display: flex; align-items: center; justify-content: center; cursor: pointer; transition: 0.2s; color: #64748b; }
        .attach-btn:hover { background: #e2e8f0; color: #c9a53b; }
        
        .send-btn { background: #c9a53b; border: none; border-radius: 44px; padding: 0 28px; height: 44px; font-weight: 600; color: #0a0c10; transition: 0.2s; }
        .send-btn:hover { background: #b8942e; transform: translateY(-2px); }
        
        .file-preview { margin-top: 12px; padding: 10px; background: #f1f5f9; border-radius: 16px; display: none; align-items: center; gap: 12px; }
        .file-preview.show { display: flex; }
        .remove-file { background: none; border: none; color: #dc2626; cursor: pointer; }
        
        .empty-messages { text-align: center; padding: 60px 20px; color: #64748b; }
        .empty-messages i { font-size: 4rem; color: #c9a53b; opacity: 0.5; margin-bottom: 16px; }
        
        .image-modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.9); z-index: 1000; justify-content: center; align-items: center; cursor: pointer; }
        .image-modal img { max-width: 90%; max-height: 90%; border-radius: 8px; }
        .image-modal .close-modal { position: absolute; top: 20px; right: 40px; color: white; font-size: 40px; cursor: pointer; }
        
        .alert-custom { position: fixed; top: 20px; right: 20px; z-index: 1001; min-width: 300px; animation: slideIn 0.3s ease; }
        @keyframes slideIn { from { transform: translateX(100%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        
        footer { background: #0a0c10; color: #e2e8f0; margin-top: 30px; padding: 30px 24px; text-align: center; }
        .footer-logo { width: 160px; margin-bottom: 12px; }
        
        @media (max-width: 768px) {
            .navbar { padding: 12px 20px; }
            .navbar-brand img { width: 130px; }
            .nav-link { margin-left: 0; margin-top: 6px; }
            .user-badge, .profile-img { margin-left: 0; margin-top: 6px; }
            .chat-container { margin: 15px auto; }
            .chat-card { height: calc(100vh - 100px); }
            .chat-header { flex-direction: column; text-align: center; }
            .product-badge { margin-left: 0; }
            .message-bubble { max-width: 85%; }
            .input-group-custom { flex-direction: column; }
            .input-group-custom textarea { width: 100%; }
            .send-btn { width: 100%; }
            .alert-custom { left: 20px; right: 20px; min-width: auto; }
        }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container-fluid">
        <a class="navbar-brand" href="customer-dashboard.php">
            <img src="lendlink.png" alt="LendLink Logo">
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav ms-auto align-items-center">
                <li class="nav-item"><a class="nav-link" href="customer-dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="browse-products.php">Browse Products</a></li>
                <li class="nav-item"><a class="nav-link" href="my-bookings.php">My Bookings</a></li>
                <li class="nav-item"><a class="nav-link active" href="my-messages.php">Messages</a></li>
                <li class="nav-item">
                    <a href="customer_profile.php" style="text-decoration:none;">
                        <?php if(!empty($profile_pic)): ?>
                            <img src="<?php echo htmlspecialchars($profile_pic); ?>" class="profile-img" alt="Profile">
                        <?php else: ?>
                            <span class="user-badge"><i class="fas fa-user"></i> <?php echo htmlspecialchars($customer_name); ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item"><a href="logout.php" class="btn-logout"><i class="fas fa-sign-out-alt me-1"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</nav>

<div class="chat-container">
    <div class="chat-card">
        <div class="chat-header">
            <a href="my-messages.php" class="back-btn">
                <i class="fas fa-arrow-left"></i> Back
            </a>
            <div class="owner-avatar">
                <?php if(!empty($product['owner_pic'])): ?>
                    <img src="<?php echo htmlspecialchars($product['owner_pic']); ?>" alt="Owner">
                <?php else: ?>
                    <i class="fas fa-store"></i>
                <?php endif; ?>
            </div>
            <div class="owner-info">
                <h3><?php echo htmlspecialchars($owner_name); ?></h3>
                <p><i class="fas fa-map-marker-alt me-1"></i> <?php echo htmlspecialchars($product['location'] ?? 'Online'); ?></p>
            </div>
            <div class="product-badge">
                <i class="fas fa-box me-1"></i> <?php echo htmlspecialchars($product['product_name']); ?>
            </div>
        </div>

        <div class="chat-messages" id="chatMessages">
            <?php if(count($messages) > 0): ?>
                <?php foreach($messages as $msg): ?>
                    <?php 
                    // For CUSTOMER view: customer sent = sent (right side), owner sent = received (left side)
                    $is_sent = ($msg['sender'] == 'customer'); 
                    ?>
                    <div class="message <?php echo $is_sent ? 'sent' : 'received'; ?>">
                        <div class="message-bubble">
                            <?php if(!empty($msg['message_text'])): ?>
                                <div class="message-text"><?php echo nl2br(htmlspecialchars($msg['message_text'])); ?></div>
                            <?php endif; ?>
                            
                            <?php 
                            $has_attachment = false;
                            $attachments_to_show = [];
                            
                            if(!empty($msg['attachments'])) {
                                $attachments_to_show = json_decode($msg['attachments'], true);
                                if(is_array($attachments_to_show)) {
                                    $has_attachment = true;
                                }
                            }
                            elseif(!empty($msg['attachment_path']) && file_exists($msg['attachment_path'])) {
                                $attachments_to_show = [[
                                    'file_path' => $msg['attachment_path'],
                                    'file_name' => $msg['attachment_name'] ?? basename($msg['attachment_path']),
                                    'category' => $msg['attachment_type'] ?? 'document'
                                ]];
                                $has_attachment = true;
                            }
                            ?>
                            
                            <?php if($has_attachment && !empty($attachments_to_show)): ?>
                                <div class="attachment-container">
                                    <?php foreach($attachments_to_show as $attachment): ?>
                                        <?php $category = $attachment['category'] ?? 'document'; ?>
                                        <?php $file_path = $attachment['file_path'] ?? ''; ?>
                                        <?php $file_name = $attachment['file_name'] ?? 'File'; ?>
                                        
                                        <?php if($category == 'image' && !empty($file_path)): ?>
                                            <img src="<?php echo htmlspecialchars($file_path); ?>" class="attachment-image" onclick="openImageModal(this.src)" alt="Image">
                                        <?php elseif($category == 'video' && !empty($file_path)): ?>
                                            <video controls class="attachment-video">
                                                <source src="<?php echo htmlspecialchars($file_path); ?>">
                                            </video>
                                        <?php elseif($category == 'audio' && !empty($file_path)): ?>
                                            <audio controls class="attachment-audio">
                                                <source src="<?php echo htmlspecialchars($file_path); ?>">
                                            </audio>
                                        <?php else: ?>
                                            <a href="<?php echo htmlspecialchars($file_path); ?>" download class="attachment-document">
                                                <i class="fas fa-file-alt"></i>
                                                <span><?php echo htmlspecialchars($file_name); ?></span>
                                                <i class="fas fa-download"></i>
                                            </a>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="message-time">
                                <i class="far fa-clock"></i> <?php echo date('h:i A, d M', strtotime($msg['sent_time'])); ?>
                                <?php if($is_sent): ?>
                                    <?php if($msg['status'] == 'delivered' || !empty($msg['delivered_time'])): ?>
                                        <i class="fas fa-check-double" style="color: #22c55e;"></i>
                                        <span style="font-size: 0.6rem;">Delivered</span>
                                    <?php else: ?>
                                        <i class="fas fa-check"></i>
                                        <span style="font-size: 0.6rem;">Sent</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-messages">
                    <i class="fas fa-comments"></i>
                    <h4>Start a Conversation</h4>
                    <p>Send a message to <?php echo htmlspecialchars($owner_name); ?> about <?php echo htmlspecialchars($product['product_name']); ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div class="chat-input">
            <?php if(isset($error)): ?>
                <div class="alert alert-danger alert-custom alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-1"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" id="messageForm">
                <input type="hidden" name="product_id" value="<?php echo $product_id; ?>">
                <div class="input-group-custom">
                    <textarea name="message_text" id="messageText" rows="2" placeholder="Type your message here..." class="form-control"></textarea>
                    <label class="attach-btn" for="fileInput">
                        <i class="fas fa-paperclip"></i>
                    </label>
                    <input type="file" name="attachment" id="fileInput" style="display: none;" accept="image/*,audio/*,video/*,.pdf,.doc,.docx,.txt">
                    <button type="submit" name="send_message" class="send-btn">
                        <i class="fas fa-paper-plane me-1"></i> Send
                    </button>
                </div>
                <div id="filePreview" class="file-preview">
                    <i class="fas fa-file"></i>
                    <span id="fileName"></span>
                    <button type="button" class="remove-file" onclick="clearFile()"><i class="fas fa-times"></i></button>
                </div>
            </form>
        </div>
    </div>
</div>

<div id="imageModal" class="image-modal" onclick="closeImageModal()">
    <span class="close-modal">&times;</span>
    <img id="modalImage" src="">
</div>

<footer>
    <img src="lendlink.png" alt="LendLink Logo" class="footer-logo">
    <p>Smart Rental Marketplace Platform</p>
    <p>© <?php echo date("Y M "); ?> LendLink .  Powerd by DN- Group.</p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
    const chatMessages = document.getElementById('chatMessages');
    if(chatMessages) chatMessages.scrollTop = chatMessages.scrollHeight;

    const fileInput = document.getElementById('fileInput');
    const filePreview = document.getElementById('filePreview');
    const fileNameSpan = document.getElementById('fileName');

    fileInput.addEventListener('change', function() {
        if(this.files && this.files[0]) {
            fileNameSpan.textContent = this.files[0].name;
            filePreview.classList.add('show');
        } else {
            filePreview.classList.remove('show');
        }
    });

    function clearFile() {
        fileInput.value = '';
        filePreview.classList.remove('show');
    }

    function openImageModal(src) {
        const modal = document.getElementById('imageModal');
        const modalImg = document.getElementById('modalImage');
        modal.style.display = 'flex';
        modalImg.src = src;
    }

    function closeImageModal() {
        document.getElementById('imageModal').style.display = 'none';
    }

    const textarea = document.getElementById('messageText');
    if(textarea) {
        textarea.addEventListener('keydown', function(e) {
            if(e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                document.getElementById('messageForm').submit();
            }
        });

        textarea.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = Math.min(this.scrollHeight, 120) + 'px';
        });
    }

    setInterval(function() {
        fetch(window.location.href)
            .then(response => response.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newMessages = doc.querySelector('.chat-messages');
                if(newMessages && chatMessages) {
                    const oldScroll = chatMessages.scrollHeight;
                    chatMessages.innerHTML = newMessages.innerHTML;
                    if(chatMessages.scrollHeight > oldScroll) {
                        chatMessages.scrollTop = chatMessages.scrollHeight;
                    }
                }
            })
            .catch(err => console.log('Refresh error:', err));
    }, 15000);
</script>

</body>
</html>