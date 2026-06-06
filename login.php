<?php
// login.php
require_once 'config.php';
require_once 'auth.php';

if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT id, name, email, password, role, is_verified, profile_photo FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['is_verified'] == 0) {
                // User is not verified, send fresh OTP and redirect
                require_once 'mailer.php';
                $otp = sprintf("%06d", mt_rand(100000, 999999));
                $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                $stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
                $stmt->execute([$otp, $expires, $user['id']]);
                
                sendOTP($user['email'], $user['name'], $otp, 'login');
                
                header("Location: verify-otp.php?email=" . urlencode($user['email']) . "&context=login");
                exit;
            }
            
            session_regenerate_id(true); 
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['profile_photo'] = $user['profile_photo'] ?? '';
            unset($_SESSION['recent_photo'], $_SESSION['recent_name'], $_SESSION['recent_email']);
            header("Location: dashboard.php");
            exit;
        } else {
            $error = 'Invalid email credentials or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - VendorBridge ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-white min-h-screen flex overflow-x-hidden">

    <!-- Left Side: Login Form -->
    <div class="w-full lg:w-1/2 min-h-screen bg-slate-50/50 relative flex flex-col justify-center">
        
        <div class="max-w-xl w-full mx-auto px-6 py-12">
            
            <!-- Logo -->
            <div class="flex items-center gap-2 text-slate-900 font-bold text-2xl tracking-tight mb-8">
                <i data-lucide="boxes" class="text-indigo-600"></i> VendorBridge
            </div>

            <!-- Login Card Container -->
            <div class="bg-white rounded-3xl shadow-2xl border border-slate-200/85 overflow-hidden p-8 md:p-12">
                
                <?php if (!empty($_SESSION['recent_photo'])): ?>
                    <div class="flex flex-col lg:flex-row items-center lg:items-start gap-5 mb-10">
                        <img src="<?= htmlspecialchars($_SESSION['recent_photo']) ?>" alt="Profile" class="w-20 h-20 rounded-full object-cover border-4 border-white shadow-md">
                        <div class="text-center lg:text-left mt-2 lg:mt-0">
                            <h1 class="text-3xl font-bold text-slate-900 tracking-tight mb-2">Welcome back, <?= htmlspecialchars(explode(' ', $_SESSION['recent_name'] ?? '')[0] ?? '') ?>!</h1>
                            <p class="text-slate-500 text-sm">Your account is ready. Please sign in.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="mb-10 text-center md:text-left">
                        <h1 class="text-4xl font-extrabold text-slate-900 tracking-tight mb-3">Welcome back</h1>
                        <p class="text-slate-500 text-sm">Please enter your details to sign in.</p>
                    </div>
                <?php endif; ?>

                <?php 
                $success_msg = '';
                if (!empty($_SESSION['verification_success'])) {
                    $success_msg = $_SESSION['verification_success'];
                    unset($_SESSION['verification_success']);
                } elseif (isset($_GET['verified']) && $_GET['verified'] == 1) {
                    $success_msg = 'Your email has been successfully verified. Please log in.';
                }
                ?>
                <?php if ($success_msg): ?>
                    <div class="bg-emerald-50 text-emerald-700 p-4 rounded-2xl mb-8 text-sm font-semibold border border-emerald-100 flex items-start gap-3">
                        <i data-lucide="check-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>
                        <span><?= htmlspecialchars($success_msg) ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl mb-8 text-sm font-semibold border border-rose-100 flex items-start gap-3">
                        <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" action="login.php" class="space-y-6" novalidate>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Email Address</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-5 flex items-center pointer-events-none">
                                <i data-lucide="user" class="h-5 w-5 text-slate-400"></i>
                            </div>
                            <input type="text" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? $_SESSION['recent_email'] ?? '') ?>" 
                                   class="w-full pl-12 pr-5 py-4 rounded-2xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-300 bg-slate-50 hover:bg-white text-base" 
                                   placeholder="name@company.com">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-5 flex items-center pointer-events-none">
                                <i data-lucide="lock" class="h-5 w-5 text-slate-400"></i>
                            </div>
                            <input type="password" name="password" id="password" required 
                                   class="w-full pl-12 pr-12 py-4 rounded-2xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-300 bg-slate-50 hover:bg-white text-base" 
                                   placeholder="••••••••">
                            <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-5 flex items-center text-slate-400 hover:text-slate-600 focus:outline-none">
                                <i data-lucide="eye" id="eye-icon" class="h-5 w-5"></i>
                            </button>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <div class="flex items-center">
                            <input id="remember-me" name="remember-me" type="checkbox" class="h-4 w-4 text-indigo-600 focus:ring-indigo-500 border-slate-300 rounded cursor-pointer">
                            <label for="remember-me" class="ml-2 block text-sm font-semibold text-slate-600 cursor-pointer">Remember me</label>
                        </div>
                        <div class="text-sm">
                            <a href="forgot-password.php" class="font-bold text-indigo-600 hover:text-indigo-800 hover:underline transition-colors">Forgot password?</a>
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-indigo-600 text-white font-bold py-4 rounded-2xl hover:bg-indigo-700 hover:shadow-lg hover:shadow-indigo-600/30 transition-all text-base flex justify-center items-center gap-2 mt-8 shadow-md shadow-indigo-600/20">
                        Login Securely
                        <i data-lucide="arrow-right" class="w-5 h-5"></i>
                    </button>
                </form>
            </div>

            <p class="text-center text-slate-600 mt-8 text-sm font-medium">
                Don't have an account? <a href="signup.php" class="font-bold text-indigo-600 hover:text-indigo-800 hover:underline transition-colors">Register Here</a>
            </p>
        </div>
    </div>

    <!-- Right Side: Image/Branding (Restored original premium design) -->
    <div class="hidden lg:flex w-1/2 bg-slate-900 fixed h-screen top-0 right-0 overflow-hidden items-center justify-center">
        <div class="absolute inset-0 bg-indigo-600/20 z-10"></div>
        <img src="https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&q=80" alt="Office" class="absolute inset-0 w-full h-full object-cover opacity-60">
        
        <div class="relative z-20 max-w-lg text-center px-12">
            <div class="inline-flex items-center justify-center p-5 bg-white/10 backdrop-blur-md rounded-3xl mb-8 border border-white/20">
                <i data-lucide="shield-check" class="w-14 h-14 text-white"></i>
            </div>
            <h2 class="text-5xl font-bold text-white mb-6 tracking-tight leading-tight">Centralized<br>Procurement ERP</h2>
            <p class="text-indigo-100 text-lg leading-relaxed">Streamline your workflows, manage vendors effortlessly, and track every purchase order with absolute transparency.</p>
        </div>
    </div>

    <script>
        lucide.createIcons();
        function togglePassword() {
            const passwordInput = document.getElementById('password');
            const eyeIcon = document.getElementById('eye-icon');
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                eyeIcon.setAttribute('data-lucide', 'eye-off');
            } else {
                passwordInput.type = 'password';
                eyeIcon.setAttribute('data-lucide', 'eye');
            }
            lucide.createIcons();
        }
    </script>
</body>
</html>
