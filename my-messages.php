<?php
session_start();
require "db.php";

$customer_id = $_SESSION['user_id'];

/* ================= GROUP LAST MESSAGE PER OWNER ================= */
$stmt = $conn->prepare("
    SELECT m1.*
    FROM messages m1
    INNER JOIN (
        SELECT owner_id, MAX(id) AS last_id
        FROM messages
        WHERE customer_id = ?
        GROUP BY owner_id
    ) m2 ON m1.id = m2.last_id
    ORDER BY m1.sent_time DESC
");

$stmt->bind_param("i", $customer_id);
$stmt->execute();
$chats = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
<title>My Messages</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>

<body class="bg-light">

<div class="container mt-4">
<h3>My Conversations</h3>

<?php foreach ($chats as $c): ?>

<a href="message-owner.php?product_id=<?php echo $c['product_id']; ?>"
   class="d-block p-3 bg-white mb-2 rounded shadow-sm text-decoration-none">

    <b><?php echo htmlspecialchars($c['owner_name']); ?></b><br>

    <small>
        <?php echo htmlspecialchars(substr($c['message_text'],0,40)); ?>...
    </small>

    <div style="float:right;">
        <?php echo $c['status']=='delivered' ? '✔✔' : '✔'; ?>
    </div>

</a>

<?php endforeach; ?>

</div>

</body>
</html>