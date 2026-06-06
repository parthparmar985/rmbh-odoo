<?php
// signup.php
require_once 'config.php';
require_once 'auth.php';

if (isLoggedIn()) {
    header("Location: dashboard.php");
    exit;
}

$error = '';
$success = '';

function isWeakPassword($password, &$reason) {
    if (strlen($password) < 8) {
        $reason = "Password must be at least 8 characters long.";
        return true;
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $reason = "Password must contain at least one uppercase letter (A-Z).";
        return true;
    }
    if (!preg_match('/[a-z]/', $password)) {
        $reason = "Password must contain at least one lowercase letter (a-z).";
        return true;
    }
    if (!preg_match('/[0-9]/', $password)) {
        $reason = "Password must contain at least one number (0-9).";
        return true;
    }
    if (!preg_match('/[^a-zA-Z0-9]/', $password)) {
        $reason = "Password must contain at least one special character (e.g., !@#$%^&*).";
        return true;
    }
    
    // Check for common weak patterns or sequential characters
    $weak_patterns = ['12345678', '87654321', 'password', 'qwertyui', 'password123', 'admin123', '1234567', '123456'];
    if (in_array(strtolower($password), $weak_patterns)) {
        $reason = "This password is too common or easy to guess.";
        return true;
    }
    
    // Check for simple repeating characters (e.g. aaaaaaaa)
    if (preg_match('/^(.)\1{7,}$/', $password)) {
        $reason = "Password cannot consist of repeating characters.";
        return true;
    }
    
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $first_name = trim($_POST['first_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $role_selection = $_POST['role'] ?? 'VENDOR';
    $country = trim($_POST['country'] ?? '');
    $additional_info = trim($_POST['additional_info'] ?? '');
    $password = $_POST['password'] ?? '';
    
    $name = $first_name . ' ' . $last_name;
    
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error = 'First Name, Last Name, Email and Password are required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format.';
    } elseif (isWeakPassword($password, $weakReason)) {
        $error = $weakReason;
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $error = 'Email is already registered. Please log in.';
        } else {
            $photoPath = null;
            if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
                $uploadDir = 'uploads/profiles/';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0777, true);
                }
                $fileName = time() . '_' . preg_replace("/[^a-zA-Z0-9.]/", "", basename($_FILES['photo']['name']));
                $targetPath = $uploadDir . $fileName;
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $targetPath)) {
                    $photoPath = $targetPath;
                }
            }

            try {
                $pdo->beginTransaction();
                
                $final_role = in_array($role_selection, ['ADMIN', 'OFFICER', 'VENDOR']) ? $role_selection : 'VENDOR';
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, phone, country, additional_info, profile_photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$name, $email, $hashed_password, $final_role, $phone, $country, $additional_info, $photoPath]);
                $user_id = $pdo->lastInsertId();
                
                if ($final_role === 'VENDOR') {
                    $stmt = $pdo->prepare("INSERT INTO vendor_profiles (user_id, company_name, contact_phone) VALUES (?, ?, ?)");
                    $stmt->execute([$user_id, $name, $phone]);
                }
                
                // OTP Generation
                $otp = sprintf("%06d", mt_rand(100000, 999999));
                $expires = date('Y-m-d H:i:s', strtotime('+15 minutes'));
                
                $stmt = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = ? WHERE id = ?");
                $stmt->execute([$otp, $expires, $user_id]);
                
                $pdo->commit();
                
                // Send Email
                require_once 'mailer.php';
                sendOTP($email, $first_name, $otp, 'registration');
                
                header("Location: verify-otp.php?email=" . urlencode($email) . "&context=registration");
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Registration Error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - VendorBridge ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
        /* Custom scrollbar for form area */
        ::-webkit-scrollbar { width: 6px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
    </style>
</head>
<body class="bg-slate-50 min-h-screen flex overflow-x-hidden">

    <!-- Left Side: Image/Branding (Fixed) -->
    <div class="hidden lg:flex w-[40%] bg-slate-900 fixed h-screen top-0 left-0 overflow-hidden items-center justify-center">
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

    <!-- Right Side: Signup Form (Scrollable) -->
    <div class="w-full lg:w-[60%] lg:ml-[40%] min-h-screen flex flex-col justify-center bg-slate-50/50">
        <div class="max-w-4xl w-full mx-auto px-6 py-12">
            
            <!-- Logo for mobile -->
            <div class="flex items-center gap-2 text-slate-900 font-bold text-2xl tracking-tight lg:hidden mb-8">
                <i data-lucide="boxes" class="text-indigo-600"></i> VendorBridge
            </div>

            <?php if ($success): ?>
                <!-- Success Card -->
                <div class="bg-white rounded-3xl shadow-xl border border-slate-200/80 p-8 text-center">
                    <div class="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto mb-5 border border-emerald-200">
                        <i data-lucide="check-circle" class="w-10 h-10"></i>
                    </div>
                    <h3 class="text-2xl font-bold mb-3 text-slate-800">Registration Complete!</h3>
                    <p class="text-slate-600 mb-8 text-sm"><?= htmlspecialchars($success) ?></p>
                    <a href="login.php" class="inline-flex items-center justify-center gap-2 w-full bg-slate-900 text-white font-medium py-3.5 rounded-xl hover:bg-slate-800 transition-colors shadow-lg shadow-slate-900/20 text-sm">
                        Go to Login
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                    </a>
                </div>
            <?php else: ?>
                
                <!-- Registration Card Container -->
                <div class="bg-white rounded-3xl shadow-2xl border border-slate-200/85 overflow-hidden p-8 md:p-12">
                    
                    <div class="mb-10 text-center md:text-left">
                        <h1 class="text-4xl font-extrabold text-slate-900 tracking-tight mb-2">Create Account</h1>
                        <p class="text-slate-500 text-sm">Fill in your details below to register.</p>
                    </div>

                    <?php if ($error): ?>
                        <div class="bg-rose-50 text-rose-600 p-4 rounded-2xl mb-6 text-sm font-semibold border border-rose-100 flex items-start gap-3">
                            <i data-lucide="alert-circle" class="w-5 h-5 shrink-0 mt-0.5"></i>
                            <span><?= htmlspecialchars($error) ?></span>
                        </div>
                    <?php endif; ?>

                    <form id="signup-form" method="POST" action="signup.php" enctype="multipart/form-data" class="space-y-6" novalidate onsubmit="return validateForm()">
                        
                        <!-- Profile Photo Upload Circle -->
                        <div class="flex flex-col items-center justify-center mb-10">
                            <input type="file" name="photo" id="photo_upload" class="hidden" accept="image/*" onchange="previewPhoto(event)">
                            <div id="photo_circle" onclick="document.getElementById('photo_upload').click()" 
                                 class="w-28 h-28 rounded-full border-2 border-dashed border-slate-300 flex flex-col items-center justify-center bg-slate-50 cursor-pointer hover:bg-slate-100 hover:border-indigo-400 transition-all overflow-hidden relative group shadow-sm">
                                <i data-lucide="camera" id="camera_icon" class="w-8 h-8 text-slate-400 group-hover:text-indigo-500 mb-1 transition-colors"></i>
                                <span id="photo_text" class="text-xs text-slate-500 font-semibold group-hover:text-indigo-600">Upload Photo</span>
                                <img id="photo_preview" class="absolute inset-0 w-full h-full object-cover hidden" alt="Profile Preview">
                                <div class="absolute inset-0 bg-black/50 flex items-center justify-center opacity-0 group-hover:opacity-100 transition-opacity hidden" id="photo_overlay">
                                    <i data-lucide="edit-2" class="w-6 h-6 text-white"></i>
                                </div>
                            </div>
                            <p class="text-xs text-slate-400 mt-3 font-semibold">Click circle to upload profile photo</p>
                        </div>
                        
                        <!-- Form Inputs Grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">First Name</label>
                                <input type="text" name="first_name" required value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>"
                                       class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                       placeholder="Parth">
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Last Name</label>
                                <input type="text" name="last_name" required value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>"
                                       class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                       placeholder="Parmar">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Email Address</label>
                                <input type="email" name="email" id="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                                       class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                       placeholder="parth@example.com">
                                <p id="email-error" class="text-rose-500 text-xs mt-1.5 hidden font-medium">Please enter a valid email address.</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Phone Number</label>
                                <input type="text" name="phone" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>"
                                       class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                       placeholder="+91 7600252428">
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Role</label>
                                <select name="role" required class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base text-slate-700 font-semibold bg-slate-50 hover:bg-white appearance-none cursor-pointer">
                                    <option value="" disabled selected>Select Role...</option>
                                    <option value="ADMIN" <?= (isset($_POST['role']) && $_POST['role'] === 'ADMIN') ? 'selected' : '' ?>>Admin</option>
                                    <option value="OFFICER" <?= (isset($_POST['role']) && $_POST['role'] === 'OFFICER') ? 'selected' : '' ?>>Officer</option>
                                    <option value="VENDOR" <?= (isset($_POST['role']) && $_POST['role'] === 'VENDOR') ? 'selected' : '' ?>>Vendor</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-2">Country</label>
                                <input type="text" name="country" value="<?= htmlspecialchars($_POST['country'] ?? '') ?>"
                                       class="w-full px-5 py-4 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                       placeholder="India">
                            </div>
                        </div>
                        
                        <!-- Password Grid (Split Layout) -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Password Input Column -->
                            <div>
                                <div class="flex justify-between items-center mb-2">
                                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700">Password</label>
                                    <button type="button" id="suggest-btn" onclick="suggestPassword()" class="text-indigo-600 hover:text-indigo-800 underline font-bold focus:outline-none text-xs">Suggest Strong Password</button>
                                </div>
                                <div class="relative">
                                    <input type="password" name="password" id="password" required minlength="8"
                                           oninput="checkPasswordStrength(this.value)"
                                           class="w-full px-5 py-4 pr-12 rounded-2xl border border-slate-300 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all text-base bg-slate-50 hover:bg-white placeholder:text-slate-300" 
                                           placeholder="Minimum 8 characters">
                                    <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-5 flex items-center text-slate-400 hover:text-slate-600 focus:outline-none">
                                        <i data-lucide="eye" id="eye-icon" class="w-5 h-5"></i>
                                    </button>
                                </div>
                                <p id="password-error" class="text-rose-500 text-xs mt-1.5 hidden font-medium">Password does not meet requirements.</p>
                            </div>
                            
                            <!-- Password Strength Panel Column -->
                            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-5 space-y-3 flex flex-col justify-center">
                                <div class="flex justify-between items-center text-xs font-semibold text-slate-600">
                                    <span>Password Strength: <strong id="strength-label" class="text-slate-400 font-bold uppercase">Not entered</strong></span>
                                </div>
                                <!-- Strength segments -->
                                <div class="h-2 w-full bg-slate-200 rounded-full overflow-hidden flex border border-slate-200">
                                    <div id="strength-bar-1" class="h-full w-1/3 border-r border-white bg-slate-200 transition-colors duration-300"></div>
                                    <div id="strength-bar-2" class="h-full w-1/3 border-r border-white bg-slate-200 transition-colors duration-300"></div>
                                    <div id="strength-bar-3" class="h-full w-1/3 bg-slate-200 transition-colors duration-300"></div>
                                </div>
                                
                                <!-- Requirements checklist -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-2 text-xs text-slate-500 mt-2 font-medium">
                                    <div id="req-length" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> At least 8 characters
                                    </div>
                                    <div id="req-upper" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> One uppercase letter
                                    </div>
                                    <div id="req-lower" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> One lowercase letter
                                    </div>
                                    <div id="req-number" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> One number (0-9)
                                    </div>
                                    <div id="req-special" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> One special char (!@#$...)
                                    </div>
                                    <div id="req-sequence" class="flex items-center gap-1.5 text-slate-400">
                                        <i data-lucide="circle" class="w-3.5 h-3.5 shrink-0 text-slate-300"></i> No simple sequences
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="w-full bg-indigo-600 text-white font-bold py-4 rounded-2xl hover:bg-indigo-700 hover:shadow-lg hover:shadow-indigo-600/30 transition-all text-base flex justify-center items-center gap-2 mt-6 shadow-md shadow-indigo-600/20">
                            Complete Registration
                            <i data-lucide="check-circle" class="w-5 h-5"></i>
                        </button>
                    </form>
                </div>
            <?php endif; ?>

            <p class="text-center text-slate-600 mt-8 text-sm font-medium">
                Already have an account? <a href="login.php" class="font-bold text-indigo-600 hover:text-indigo-800 hover:underline transition-colors">Sign In Here</a>
            </p>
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

        function previewPhoto(event) {
            const input = event.target;
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const preview = document.getElementById('photo_preview');
                    const cam = document.getElementById('camera_icon');
                    const txt = document.getElementById('photo_text');
                    const overlay = document.getElementById('photo_overlay');
                    const circle = document.getElementById('photo_circle');
                    
                    preview.src = e.target.result;
                    preview.classList.remove('hidden');
                    overlay.classList.remove('hidden');
                    
                    cam.classList.add('hidden');
                    txt.classList.add('hidden');
                    circle.classList.remove('border-dashed', 'border-slate-300');
                    circle.classList.add('border-indigo-500');
                }
                reader.readAsDataURL(input.files[0]);
            }
        }

        function checkPasswordStrength(password) {
            var hasLength = password.length >= 8;
            var hasUpper = /[A-Z]/.test(password);
            var hasLower = /[a-z]/.test(password);
            var hasNumber = /[0-9]/.test(password);
            var hasSpecial = /[^A-Za-z0-9]/.test(password);
            
            var isCommonSequence = false;
            var lowerPwd = password.toLowerCase();
            var commonSequences = [
                '12345678', '87654321', 'password', 'qwertyui', 
                '1234567', '123456', '12345', 'abcdefgh'
            ];
            if (commonSequences.some(seq => lowerPwd.indexOf(seq) !== -1)) {
                isCommonSequence = true;
            }
            if (/^(.)\1{7,}$/.test(password)) {
                isCommonSequence = true;
            }
            
            var notSequence = !isCommonSequence;
            
            function updateChecklistItem(id, isValid) {
                var el = document.getElementById(id);
                if (!el) return;
                var icon = el.querySelector('i');
                if (isValid) {
                    el.classList.remove('text-slate-400');
                    el.classList.add('text-emerald-600');
                    if (icon) {
                        icon.setAttribute('data-lucide', 'check-circle-2');
                        icon.className = 'w-3.5 h-3.5 shrink-0 text-emerald-500';
                    }
                } else {
                    el.classList.remove('text-emerald-600');
                    el.classList.add('text-slate-400');
                    if (icon) {
                        icon.setAttribute('data-lucide', 'circle');
                        icon.className = 'w-3.5 h-3.5 shrink-0 text-slate-300';
                    }
                }
            }
            
            updateChecklistItem('req-length', hasLength);
            updateChecklistItem('req-upper', hasUpper);
            updateChecklistItem('req-lower', hasLower);
            updateChecklistItem('req-number', hasNumber);
            updateChecklistItem('req-special', hasSpecial);
            updateChecklistItem('req-sequence', notSequence && password.length > 0);
            
            if (typeof lucide !== 'undefined') {
                lucide.createIcons();
            }
            
            var passedChecks = 0;
            if (hasLength) passedChecks++;
            if (hasUpper) passedChecks++;
            if (hasLower) passedChecks++;
            if (hasNumber) passedChecks++;
            if (hasSpecial) passedChecks++;
            if (notSequence && password.length > 0) passedChecks++;
            
            var bar1 = document.getElementById('strength-bar-1');
            var bar2 = document.getElementById('strength-bar-2');
            var bar3 = document.getElementById('strength-bar-3');
            var label = document.getElementById('strength-label');
            
            bar1.className = 'h-full w-1/3 border-r border-white bg-slate-200 transition-colors duration-300';
            bar2.className = 'h-full w-1/3 border-r border-white bg-slate-200 transition-colors duration-300';
            bar3.className = 'h-full w-1/3 bg-slate-200 transition-colors duration-300';
            label.className = 'text-slate-400';
            label.textContent = 'Not entered';
            
            if (password.length === 0) {
                return;
            }
            
            if (passedChecks <= 2) {
                bar1.classList.add('bg-rose-500');
                label.textContent = 'Weak';
                label.classList.add('text-rose-500');
            } else if (passedChecks <= 4) {
                bar1.classList.add('bg-amber-500');
                bar2.classList.add('bg-amber-500');
                label.textContent = 'Medium';
                label.classList.add('text-amber-500');
            } else {
                bar1.classList.add('bg-emerald-500');
                bar2.classList.add('bg-emerald-500');
                bar3.classList.add('bg-emerald-500');
                label.textContent = 'Strong';
                label.classList.add('text-emerald-500');
            }
        }

        function suggestPassword() {
            var length = 14;
            var charset = {
                upper: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ',
                lower: 'abcdefghijklmnopqrstuvwxyz',
                number: '0123456789',
                special: '!@#$%^&*()_+-=[]{}|;:,.<>?'
            };
            
            var pwd = '';
            pwd += charset.upper.charAt(Math.floor(Math.random() * charset.upper.length));
            pwd += charset.lower.charAt(Math.floor(Math.random() * charset.lower.length));
            pwd += charset.number.charAt(Math.floor(Math.random() * charset.number.length));
            pwd += charset.special.charAt(Math.floor(Math.random() * charset.special.length));
            
            var allChars = charset.upper + charset.lower + charset.number + charset.special;
            for (var i = 4; i < length; i++) {
                pwd += allChars.charAt(Math.floor(Math.random() * allChars.length));
            }
            
            pwd = pwd.split('').sort(function(){return 0.5-Math.random()}).join('');
            
            var passwordInput = document.getElementById('password');
            if (passwordInput) {
                passwordInput.type = 'text';
                passwordInput.value = pwd;
                
                var eyeIcon = document.getElementById('eye-icon');
                if (eyeIcon) {
                    eyeIcon.setAttribute('data-lucide', 'eye-off');
                }
                
                checkPasswordStrength(pwd);
            }
        }

        function validateForm() {
            let valid = true;
            const email = document.getElementById('email').value;
            const pwd = document.getElementById('password').value;
            
            if (!/^\S+@\S+\.\S+$/.test(email)) {
                document.getElementById('email-error').classList.remove('hidden');
                valid = false;
            } else {
                document.getElementById('email-error').classList.add('hidden');
            }

            var hasLength = pwd.length >= 8;
            var hasUpper = /[A-Z]/.test(pwd);
            var hasLower = /[a-z]/.test(pwd);
            var hasNumber = /[0-9]/.test(pwd);
            var hasSpecial = /[^A-Za-z0-9]/.test(pwd);
            
            var isCommonSequence = false;
            var lowerPwd = pwd.toLowerCase();
            var commonSequences = [
                '12345678', '87654321', 'password', 'qwertyui', 
                '1234567', '123456', '12345', 'abcdefgh'
            ];
            if (commonSequences.some(seq => lowerPwd.indexOf(seq) !== -1)) {
                isCommonSequence = true;
            }
            if (/^(.)\1{7,}$/.test(pwd)) {
                isCommonSequence = true;
            }

            if (!hasLength || !hasUpper || !hasLower || !hasNumber || !hasSpecial || isCommonSequence) {
                var errorEl = document.getElementById('password-error');
                if (errorEl) {
                    if (isCommonSequence) {
                        errorEl.textContent = 'Password cannot be a common sequence or repeating characters.';
                    } else if (!hasSpecial) {
                        errorEl.textContent = 'Password must contain at least one special character.';
                    } else if (!hasNumber) {
                        errorEl.textContent = 'Password must contain at least one number.';
                    } else if (!hasUpper || !hasLower) {
                        errorEl.textContent = 'Password must contain both uppercase and lowercase letters.';
                    } else {
                        errorEl.textContent = 'Password must be at least 8 characters long.';
                    }
                    errorEl.classList.remove('hidden');
                }
                valid = false;
            } else {
                document.getElementById('password-error').classList.add('hidden');
            }

            return valid;
        }
    </script>
</body>
</html>
