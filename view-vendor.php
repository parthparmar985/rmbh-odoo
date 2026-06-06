<?php
require_once 'config.php';
require_once 'auth.php';

requireLogin();
requireRole(['ADMIN', 'OFFICER']);

$id = $_GET['id'] ?? null;
if (!$id) {
    header("Location: vendors.php");
    exit;
}

// Fetch Vendor Data
$stmt = $pdo->prepare("
    SELECT vp.*, u.name, u.email, u.profile_photo, u.created_at as user_created 
    FROM vendor_profiles vp 
    JOIN users u ON vp.user_id = u.id 
    WHERE vp.id = ?
");
$stmt->execute([$id]);
$vendor = $stmt->fetch();

if (!$vendor) {
    header("Location: vendors.php");
    exit;
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'UPDATE') {
        $company_name = trim($_POST['company_name']);
        $category = trim($_POST['category']);
        $gst = trim($_POST['gst_details']);
        $phone = trim($_POST['contact_phone']);
        $status = $_POST['status'];
        
        $stmt = $pdo->prepare("UPDATE vendor_profiles SET company_name = ?, category = ?, gst_details = ?, contact_phone = ?, status = ? WHERE id = ?");
        if ($stmt->execute([$company_name, $category, $gst, $phone, $status, $id])) {
            $success = "Vendor details successfully updated.";
            // Refresh data
            $vendor['company_name'] = $company_name;
            $vendor['category'] = $category;
            $vendor['gst_details'] = $gst;
            $vendor['contact_phone'] = $phone;
            $vendor['status'] = $status;
        } else {
            $error = "Failed to update vendor.";
        }
    } elseif ($action === 'DELETE') {
        // Delete the user completely, cascades to vendor_profiles
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$vendor['user_id']]);
        header("Location: vendors.php?deleted=1");
        exit;
    }
}

require_once 'header.php';
?>

<div class="mb-6 flex items-center justify-between">
    <div class="flex items-center gap-4">
        <a href="vendors.php" class="bg-white border border-slate-200 text-slate-500 hover:text-slate-800 hover:bg-slate-50 p-2.5 rounded-xl transition-all shadow-sm">
            <i data-lucide="arrow-left" class="w-5 h-5"></i>
        </a>
        <div>
            <h2 class="text-3xl font-bold text-slate-900 tracking-tight">Vendor Details</h2>
            <p class="text-slate-500 text-sm mt-1">View, edit, or remove this supplier</p>
        </div>
    </div>
</div>

<?php if ($success): ?>
    <div class="bg-emerald-50 text-emerald-700 p-4 rounded-xl mb-6 text-sm font-bold border border-emerald-100 flex items-start gap-3">
        <i data-lucide="check-circle" class="w-5 h-5 shrink-0"></i>
        <span><?= htmlspecialchars($success) ?></span>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    
    <!-- Profile Card -->
    <div class="lg:col-span-1">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
            <div class="p-6 text-center border-b border-slate-100 relative">
                <?php if (!empty($vendor['profile_photo'])): ?>
                    <img src="<?= htmlspecialchars($vendor['profile_photo']) ?>" class="w-24 h-24 rounded-full object-cover mx-auto mb-4 border-4 border-indigo-50 shadow-sm relative z-10">
                <?php else: ?>
                    <div class="w-24 h-24 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-3xl mx-auto mb-4 border-4 border-indigo-100 shadow-sm relative z-10">
                        <?= strtoupper(substr($vendor['company_name'], 0, 1)) ?>
                    </div>
                <?php endif; ?>
                <h3 class="text-xl font-bold text-slate-900"><?= htmlspecialchars($vendor['company_name']) ?></h3>
                <p class="text-slate-500 text-sm font-medium mt-1"><?= htmlspecialchars($vendor['category'] ?: 'General Supplier') ?></p>
                
                <div class="mt-5">
                    <?php 
                        $statusColors = [
                            'PENDING' => 'bg-amber-100 text-amber-800 border-amber-200',
                            'APPROVED' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
                            'REJECTED' => 'bg-red-100 text-red-800 border-red-200',
                            'BLOCKED' => 'bg-slate-100 text-slate-800 border-slate-200'
                        ];
                        $color = $statusColors[$vendor['status']] ?? 'bg-slate-100 text-slate-800 border-slate-200';
                    ?>
                    <span class="px-4 py-1.5 rounded-full text-xs font-bold border <?= $color ?>">
                        Status: <?= $vendor['status'] ?>
                    </span>
                </div>
            </div>
            <div class="p-6 bg-slate-50">
                <div class="space-y-5 text-sm">
                    <div class="flex flex-col gap-1">
                        <span class="text-slate-400 font-medium text-xs uppercase tracking-wider">Contact Person</span>
                        <span class="text-slate-800 font-bold flex items-center gap-2"><i data-lucide="user" class="w-4 h-4 text-slate-400"></i> <?= htmlspecialchars($vendor['name']) ?></span>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="text-slate-400 font-medium text-xs uppercase tracking-wider">Email Address</span>
                        <span class="text-slate-800 font-bold flex items-center gap-2"><i data-lucide="mail" class="w-4 h-4 text-slate-400"></i> <?= htmlspecialchars($vendor['email']) ?></span>
                    </div>
                    <div class="flex flex-col gap-1">
                        <span class="text-slate-400 font-medium text-xs uppercase tracking-wider">Registered On</span>
                        <span class="text-slate-800 font-bold flex items-center gap-2"><i data-lucide="calendar" class="w-4 h-4 text-slate-400"></i> <?= date('M d, Y', strtotime($vendor['user_created'])) ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Danger Zone -->
        <div class="mt-6 bg-red-50 rounded-2xl shadow-sm border border-red-100 p-6">
            <h3 class="text-red-800 font-bold mb-2 flex items-center gap-2"><i data-lucide="alert-triangle" class="w-5 h-5"></i> Danger Zone</h3>
            <p class="text-red-600 text-xs mb-5 font-medium">Deleting this vendor will permanently remove their profile, login access, quotes, and all associated data from the system.</p>
            <form method="POST" onsubmit="return confirm('WARNING: Are you absolutely sure you want to permanently delete this vendor? This cannot be undone.');">
                <input type="hidden" name="action" value="DELETE">
                <button type="submit" class="w-full bg-white border border-red-200 text-red-600 hover:bg-red-600 hover:text-white hover:border-red-600 font-bold py-2.5 rounded-xl transition-all shadow-sm flex items-center justify-center gap-2">
                    <i data-lucide="trash-2" class="w-4 h-4"></i> Delete Vendor
                </button>
            </form>
        </div>
    </div>
    
    <!-- Edit Form -->
    <div class="lg:col-span-2">
        <div class="bg-white rounded-2xl shadow-sm border border-slate-200 p-8">
            <h3 class="text-xl font-bold text-slate-900 mb-6 border-b border-slate-100 pb-4">Edit Vendor Information</h3>
            
            <form method="POST" class="space-y-6">
                <input type="hidden" name="action" value="UPDATE">
                
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">Company Name</label>
                        <input type="text" name="company_name" value="<?= htmlspecialchars($vendor['company_name']) ?>" required class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">Category</label>
                        <select name="category" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all bg-white font-medium">
                            <option value="IT" <?= $vendor['category'] == 'IT' ? 'selected' : '' ?>>IT & Software</option>
                            <option value="Hardware" <?= $vendor['category'] == 'Hardware' ? 'selected' : '' ?>>Hardware</option>
                            <option value="Logistics" <?= $vendor['category'] == 'Logistics' ? 'selected' : '' ?>>Logistics & Transport</option>
                            <option value="Constructions" <?= $vendor['category'] == 'Constructions' ? 'selected' : '' ?>>Constructions</option>
                            <option value="Raw Materials" <?= $vendor['category'] == 'Raw Materials' ? 'selected' : '' ?>>Raw Materials</option>
                            <option value="General" <?= $vendor['category'] == 'General' ? 'selected' : '' ?>>General Supplier</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">GST Details</label>
                        <input type="text" name="gst_details" value="<?= htmlspecialchars($vendor['gst_details']) ?>" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all font-mono">
                    </div>
                    <div>
                        <label class="block text-sm font-semibold text-slate-700 mb-2">Contact Number</label>
                        <input type="text" name="contact_phone" value="<?= htmlspecialchars($vendor['contact_phone']) ?>" class="w-full px-4 py-3 rounded-xl border border-slate-200 focus:ring-2 focus:ring-indigo-600 focus:border-indigo-600 outline-none transition-all">
                    </div>
                    
                    <div class="md:col-span-2 mt-2">
                        <label class="block text-sm font-semibold text-slate-700 mb-4">Account Status</label>
                        <div class="flex flex-wrap gap-6 p-4 bg-slate-50 border border-slate-200 rounded-xl">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="status" value="APPROVED" <?= $vendor['status'] == 'APPROVED' ? 'checked' : '' ?> class="w-5 h-5 text-emerald-600 focus:ring-emerald-500">
                                <span class="text-sm font-bold text-slate-700">Active (Approved)</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="status" value="PENDING" <?= $vendor['status'] == 'PENDING' ? 'checked' : '' ?> class="w-5 h-5 text-amber-600 focus:ring-amber-500">
                                <span class="text-sm font-bold text-slate-700">Pending</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="status" value="BLOCKED" <?= $vendor['status'] == 'BLOCKED' ? 'checked' : '' ?> class="w-5 h-5 text-slate-600 focus:ring-slate-500">
                                <span class="text-sm font-bold text-slate-700">Blocked</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="status" value="REJECTED" <?= $vendor['status'] == 'REJECTED' ? 'checked' : '' ?> class="w-5 h-5 text-red-600 focus:ring-red-500">
                                <span class="text-sm font-bold text-slate-700">Rejected</span>
                            </label>
                        </div>
                    </div>
                </div>
                
                <div class="pt-8 border-t border-slate-100 flex justify-end mt-8">
                    <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-8 rounded-xl shadow-lg shadow-indigo-600/30 transition-all flex items-center gap-2">
                        <i data-lucide="save" class="w-5 h-5"></i>
                        Save Changes
                    </button>
                </div>
            </form>
            
        </div>
    </div>
</div>

<?php require_once 'footer.php'; ?>
