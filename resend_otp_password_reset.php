<?php
session_start();
require "db.php";

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

// CHECK SESSION (must already be in reset flow)
if (!isset($_SESSION['reset_email']) || !isset($_SESSION['reset_role'])) {
    header("Location: forgot_password.php");
    exit;
}

$email = $_SESSION['reset_email'];
$role  = $_SESSION['reset_role'];

// GENERATE NEW OTP
$otp = rand(100000, 999999);
$expiry = date("Y-m-d H:i:s", strtotime("+10 minutes"));

// UPDATE DATABASE
$update = "UPDATE users SET otp_code=?, otp_expiry=? WHERE email=? AND status=?";
$stmt = $conn->prepare($update);
$stmt->bind_param("ssss", $otp, $expiry, $email, $role);
$stmt->execute();

// SEND EMAIL AGAIN
$mail = new PHPMailer(true);

try {

    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;

    $mail->Username = 'info.dngroup1@gmail.com';
    $mail->Password = 'ikqj qkej hvgo ywvp';

    $mail->SMTPSecure = 'tls';
    $mail->Port = 587;

    $mail->setFrom('info.dngroup1@gmail.com', 'LendLink');
    $mail->addAddress($email);

    $mail->isHTML(true);
    $mail->Subject = "LendLink OTP Resend";

    $mail->Body = "
        <div style='font-family:Arial'>
            <h2>New OTP Code</h2>
            <p>Your new verification code is:</p>

            <h1 style='color:#FFD966; letter-spacing:5px;'>$otp</h1>

            <p>This code will expire in <b>10 minutes</b>.</p>
        </div>
    ";

    $mail->send();

    // REDIRECT BACK TO OTP PAGE
    header("Location: verify_reset_otp.php?resent=success");
    exit;

} catch (Exception $e) {

    echo "❌ Failed to resend OTP: " . $mail->ErrorInfo;
}
?>