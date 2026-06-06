<?php
// verify-otp.php
require_once 'config.php';

session_start();

$email = $_GET['email'] ?? '';
$context = $_GET['context'] ?? 'registration'; // registration, login, reset

if (empty($email)) {
    header("Location: login.php");
    exit;
}

$error = '';
$success = '';

if (isset($_GET['resent']) && $_GET['resent'] == 1) {
    $success = 'A new OTP has been sent to your email.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $otp = trim($_POST['otp'] ?? '');
    
    $stmt = $pdo->prepare("SELECT id, name, role, otp_code, otp_expires_at, is_verified, profile_photo FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if ($user) {
        if ($user['otp_code'] === $otp && strtotime($user['otp_expires_at']) > time()) {
            // Success!
            $stmt = $pdo->prepare("UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ?");
            $stmt->execute([$user['id']]);
            
            if ($context === 'reset') {
                $_SESSION['reset_authorized'] = $email;
                header("Location: reset-password.php");
                exit;
            } else {
                $_SESSION['verification_success'] = "Email verified successfully! You can now log in.";
                header("Location: login.php");
                exit;
            }
        } else {
            $error = 'Invalid or expired OTP. Please check your email and try again.';
        }
    } else {
        $error = 'User not found.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Email - VendorBridge ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-white min-h-screen flex overflow-x-hidden">

    <!-- Left Side: Form -->
    <div class="w-full lg:w-1/2 min-h-screen bg-slate-50/50 relative flex flex-col justify-center">
        <div class="max-w-xl w-full mx-auto px-6 py-12">
            
            <div class="flex items-center gap-2 text-slate-900 font-bold text-2xl tracking-tight mb-8">
                <i data-lucide="boxes" class="text-indigo-600"></i> VendorBridge
            </div>

            <!-- OTP Card Container -->
            <div class="bg-white rounded-3xl shadow-2xl border border-slate-200/85 overflow-hidden p-8 md:p-12">
                <div class="mb-10 text-center md:text-left">
                    <div class="w-16 h-16 bg-indigo-50 rounded-full flex items-center justify-center text-indigo-600 mb-6 mx-auto md:mx-0 shadow-sm border border-indigo-100">
                        <i data-lucide="shield-check" class="w-8 h-8"></i>
                    </div>
                    <h1 class="text-4xl font-extrabold text-slate-900 tracking-tight mb-3">Check your email</h1>
                    <p class="text-slate-500 text-sm">We've sent a 6-digit verification code to <span class="font-bold text-slate-800"><?= htmlspecialchars($email) ?></span>.</p>
                </div>

                <?php if ($error): ?>
                    <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl mb-8 text-sm font-semibold border border-rose-100 flex items-start gap-3">
                        <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="bg-emerald-50 text-emerald-700 p-4 rounded-2xl mb-8 text-sm font-semibold border border-emerald-100 flex items-start gap-3">
                        <i data-lucide="check-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>
                        <span><?= htmlspecialchars($success) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-6" novalidate>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Secure OTP Code</label>
                        <input type="text" name="otp" required maxlength="6" pattern="\d{6}"
                               class="w-full px-5 py-4 text-center tracking-[0.5em] text-2xl font-bold rounded-2xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-300 bg-slate-50 hover:bg-white" 
                               placeholder="000000">
                    </div>

                    <button type="submit" class="w-full bg-indigo-600 text-white font-bold py-4 rounded-2xl hover:bg-indigo-700 hover:shadow-lg hover:shadow-indigo-600/30 transition-all text-base flex justify-center items-center gap-2 mt-8 shadow-md shadow-indigo-600/20">
                        Verify & Continue
                        <i data-lucide="arrow-right" class="w-5 h-5"></i>
                    </button>
                </form>

                <div class="mt-8 text-center text-sm font-medium text-slate-600">
                    Didn't receive the email? <a href="resend-otp.php?email=<?= urlencode($email) ?>&context=<?= urlencode($context) ?>" class="text-indigo-600 hover:text-indigo-800 font-bold hover:underline">Click to resend</a>
                </div>
                
                <div class="mt-6 text-center md:text-left">
                    <a href="login.php" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-500 hover:text-indigo-600 transition-colors">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i> Back to login
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Side: Image/Branding -->
    <div class="hidden lg:flex w-1/2 bg-slate-900 fixed h-screen top-0 right-0 overflow-hidden items-center justify-center">
        <div class="absolute inset-0 bg-indigo-600/20 z-10"></div>
        <img src="https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&q=80" alt="Office" class="absolute inset-0 w-full h-full object-cover opacity-60">
        
        <div class="relative z-20 max-w-lg text-center px-12">
            <div class="inline-flex items-center justify-center p-5 bg-white/10 backdrop-blur-md rounded-3xl mb-8 border border-white/20">
                <i data-lucide="mail-check" class="w-14 h-14 text-white"></i>
            </div>
            <h2 class="text-5xl font-bold text-white mb-6 tracking-tight leading-tight">Secure Your<br>Workspace</h2>
            <p class="text-indigo-100 text-lg leading-relaxed">Enterprise-grade security ensures that your procurement operations remain safe, verified, and strictly confidential.</p>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
