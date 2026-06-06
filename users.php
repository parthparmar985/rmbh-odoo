<?php
require_once 'config.php';
require_once 'auth.php';

requireLogin();
requireRole(['ADMIN']); // ONLY Admins can manage users

// Handle actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['user_id'])) {
    $action = $_POST['action'];
    $user_id = $_POST['user_id'];
    
    if ($action === 'UPDATE_ROLE' && isset($_POST['new_role'])) {
        $new_role = $_POST['new_role'];
        if (in_array($new_role, ['ADMIN', 'OFFICER', 'APPROVER', 'VENDOR'])) {
            $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            $stmt->execute([$new_role, $user_id]);
        }
    } elseif ($action === 'DELETE') {
        // Don't allow deleting yourself
        if ($user_id != $_SESSION['user_id']) {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
        }
    }
    header("Location: users.php");
    exit;
}

require_once 'header.php';

// Fetch all users
$stmt = $pdo->query("SELECT id, name, email, role, phone, country, created_at, profile_photo FROM users ORDER BY created_at DESC");
$users = $stmt->fetchAll();
?>

<div class="mb-8 flex justify-between items-end">
    <div>
        <h2 class="text-3xl font-bold text-slate-800 tracking-tight">User Management</h2>
        <p class="text-slate-500 text-sm mt-1">Manage system access, view profiles, and assign roles to users.</p>
    </div>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-500 font-bold">
                    <th class="p-5">User Details</th>
                    <th class="p-5">Contact Info</th>
                    <th class="p-5">Registered Date</th>
                    <th class="p-5">System Role</th>
                    <th class="p-5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($users as $u): ?>
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="p-5">
                        <div class="flex items-center gap-4">
                            <?php if (!empty($u['profile_photo'])): ?>
                                <img src="<?= htmlspecialchars($u['profile_photo']) ?>" class="w-12 h-12 rounded-full object-cover border border-slate-200 shadow-sm">
                            <?php else: ?>
                                <div class="w-12 h-12 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center font-bold text-lg border border-indigo-200 shadow-sm">
                                    <?= strtoupper(substr($u['name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div>
                                <p class="font-bold text-slate-900 text-sm"><?= htmlspecialchars($u['name']) ?></p>
                                <p class="text-xs text-slate-500 font-medium"><?= htmlspecialchars($u['email']) ?></p>
                            </div>
                        </div>
                    </td>
                    <td class="p-5 text-sm text-slate-600 font-medium">
                        <?= htmlspecialchars($u['phone'] ?: 'No phone provided') ?><br>
                        <span class="text-xs text-slate-400 font-normal flex items-center gap-1 mt-0.5">
                            <i data-lucide="map-pin" class="w-3 h-3"></i> <?= htmlspecialchars($u['country'] ?: 'Unknown Country') ?>
                        </span>
                    </td>
                    <td class="p-5 text-sm text-slate-500 font-medium">
                        <?= date('M d, Y', strtotime($u['created_at'])) ?>
                    </td>
                    <td class="p-5">
                        <form method="POST" class="flex items-center gap-2">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <input type="hidden" name="action" value="UPDATE_ROLE">
                            <select name="new_role" onchange="this.form.submit()" class="text-sm font-semibold border border-slate-300 rounded-lg py-2 px-3 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-all cursor-pointer <?= $u['role'] === 'ADMIN' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' : 'bg-white text-slate-700' ?>" <?= $u['id'] == $_SESSION['user_id'] ? 'disabled' : '' ?>>
                                <option value="ADMIN" <?= $u['role'] === 'ADMIN' ? 'selected' : '' ?>>Administrator</option>
                                <option value="OFFICER" <?= $u['role'] === 'OFFICER' ? 'selected' : '' ?>>Procurement Officer</option>
                                <option value="APPROVER" <?= $u['role'] === 'APPROVER' ? 'selected' : '' ?>>Approver</option>
                                <option value="VENDOR" <?= $u['role'] === 'VENDOR' ? 'selected' : '' ?>>Vendor</option>
                            </select>
                        </form>
                    </td>
                    <td class="p-5 text-right">
                        <?php if ($u['id'] != $_SESSION['user_id']): ?>
                        <form method="POST" onsubmit="return confirm('Are you sure you want to permanently delete this user? This action cannot be undone.');">
                            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                            <button type="submit" name="action" value="DELETE" class="text-red-500 hover:bg-red-50 border border-transparent hover:border-red-100 p-2.5 rounded-xl transition-all shadow-sm" title="Delete User">
                                <i data-lucide="trash-2" class="w-5 h-5"></i>
                            </button>
                        </form>
                        <?php else: ?>
                            <span class="text-xs text-slate-400 italic font-medium px-3">Current User</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'footer.php'; ?>
