<?php
// reset-password.php
require_once 'config.php';
session_start();

// Ensure they went through the OTP verification for resetting
if (!isset($_SESSION['reset_authorized'])) {
    header("Location: login.php");
    exit;
}

$email = $_SESSION['reset_authorized'];
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';
    
    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirm_password) {
        $error = 'Passwords do not match.';
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        
        $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
        $stmt->execute([$hashed_password, $email]);
        
        unset($_SESSION['reset_authorized']); // Clear the flag
        $success = 'Password successfully reset! You can now log in.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set New Password - VendorBridge ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-white min-h-screen flex overflow-x-hidden">

    <div class="w-full lg:w-1/2 min-h-screen bg-white relative">
        <div class="h-full flex flex-col justify-center max-w-lg mx-auto px-6 sm:px-12 py-12">
            
            <div class="absolute top-8 left-8 sm:left-12 flex items-center gap-2 text-slate-900 font-bold text-2xl tracking-tight">
                <i data-lucide="boxes" class="text-indigo-600"></i>
                VendorBridge
            </div>

            <?php if ($success): ?>
                <div class="mb-10 text-center lg:text-left mt-12 lg:mt-0">
                    <div class="w-16 h-16 bg-green-50 rounded-full flex items-center justify-center text-green-600 mb-6 mx-auto lg:mx-0 shadow-sm border border-green-100">
                        <i data-lucide="check-circle" class="w-8 h-8"></i>
                    </div>
                    <h1 class="text-4xl font-bold text-slate-900 tracking-tight mb-3">Password Reset</h1>
                    <p class="text-slate-500 text-lg"><?= htmlspecialchars($success) ?></p>
                </div>
                <a href="login.php" class="w-full bg-slate-900 text-white font-semibold py-4 rounded-xl hover:bg-slate-800 transition-all shadow-lg flex justify-center items-center gap-2 text-lg">
                    Go to Login <i data-lucide="arrow-right" class="w-5 h-5"></i>
                </a>
            <?php else: ?>
                <div class="mb-10 text-center lg:text-left mt-12 lg:mt-0">
                    <div class="w-16 h-16 bg-indigo-50 rounded-full flex items-center justify-center text-indigo-600 mb-6 mx-auto lg:mx-0 shadow-sm border border-indigo-100">
                        <i data-lucide="lock" class="w-8 h-8"></i>
                    </div>
                    <h1 class="text-4xl font-bold text-slate-900 tracking-tight mb-3">Set new password</h1>
                    <p class="text-slate-500 text-lg">Your identity has been verified. Please enter a new password below.</p>
                </div>

                <?php if ($error): ?>
                    <div class="bg-red-50 text-red-600 p-4 rounded-xl mb-8 text-sm font-medium border border-red-100 flex items-start gap-3">
                        <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i>
                        <span><?= htmlspecialchars($error) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST" class="space-y-6" novalidate>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">New Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <i data-lucide="lock" class="h-5 w-5 text-slate-400"></i>
                            </div>
                            <input type="password" name="password" required 
                                   class="w-full pl-12 pr-5 py-4 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-400 bg-slate-50 hover:bg-white" 
                                   placeholder="Min. 8 characters">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">Confirm Password</label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                <i data-lucide="check" class="h-5 w-5 text-slate-400"></i>
                            </div>
                            <input type="password" name="confirm_password" required 
                                   class="w-full pl-12 pr-5 py-4 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all placeholder:text-slate-400 bg-slate-50 hover:bg-white" 
                                   placeholder="Repeat password">
                        </div>
                    </div>

                    <button type="submit" class="w-full bg-indigo-600 text-white font-semibold py-4 rounded-xl hover:bg-indigo-700 transition-all shadow-lg shadow-indigo-600/30 flex justify-center items-center gap-2 text-lg">
                        Update Password
                        <i data-lucide="arrow-right" class="w-5 h-5"></i>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Side: Image/Branding -->
    <div class="hidden lg:flex w-1/2 bg-slate-900 fixed h-screen top-0 right-0 overflow-hidden items-center justify-center">
        <div class="absolute inset-0 bg-indigo-600/20 z-10"></div>
        <img src="https://images.unsplash.com/photo-1497366216548-37526070297c?auto=format&fit=crop&q=80" alt="Office" class="absolute inset-0 w-full h-full object-cover opacity-60">
        
        <div class="relative z-20 max-w-lg text-center px-12">
            <div class="inline-flex items-center justify-center p-5 bg-white/10 backdrop-blur-md rounded-3xl mb-8 border border-white/20">
                <i data-lucide="shield" class="w-14 h-14 text-white"></i>
            </div>
            <h2 class="text-5xl font-bold text-white mb-6 tracking-tight leading-tight">Data Protected</h2>
            <p class="text-indigo-100 text-lg leading-relaxed">Your data security is our top priority. Our multi-factor authentication systems ensure your business operations remain highly secure.</p>
        </div>
    </div>

    <script>
        lucide.createIcons();
    </script>
</body>
</html>
