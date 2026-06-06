<?php
// resend-otp.php
require_once 'config.php';
require_once 'mailer.php';

$email = $_GET['email'] ?? '';
$context = $_GET['context'] ?? 'registration';

if (empty($email)) {
    header("Location: login.php");
    exit;
}

$stmt = $pdo->prepare("SELECT id, name FROM users WHERE email = ?");
$stmt->execute([$email]);
$user = $stmt->fetch();

if ($user) {
    $otp = sprintf("%06d", mt_rand(100000, 999999));
    $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
    
    $stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
    $stmt->execute([$otp, $expires, $user['id']]);
    
    sendOTP($email, $user['name'], $otp, $context);
}

header("Location: verify-otp.php?email=" . urlencode($email) . "&context=" . urlencode($context) . "&resent=1");
exit;
?>
