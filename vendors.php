<?php
require_once 'config.php';
require_once 'auth.php';

requireLogin();
requireRole(['ADMIN', 'OFFICER']);

// Handle Vendor Addition
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'ADD_VENDOR') {
    $company_name = trim($_POST['company_name']);
    $contact_person = trim($_POST['contact_person']); // goes to users.name
    $email = trim($_POST['email']);
    $phone = trim($_POST['phone']);
    $category = trim($_POST['category']); // goes to vendor_profiles.category
    $gst = trim($_POST['gst_details']); // goes to vendor_profiles.gst_details
    
    $temp_password = substr(md5(time()), 0, 8);
    $hashed_password = password_hash($temp_password, PASSWORD_DEFAULT);
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, phone) VALUES (?, ?, ?, 'VENDOR', ?)");
        $stmt->execute([$contact_person, $email, $hashed_password, $phone]);
        $user_id = $pdo->lastInsertId();
        
        $stmt = $pdo->prepare("INSERT INTO vendor_profiles (user_id, company_name, category, gst_details, contact_phone, status) VALUES (?, ?, ?, ?, ?, 'PENDING')");
        $stmt->execute([$user_id, $company_name, $category, $gst, $phone]);
        
        $pdo->commit();
        $success = "Vendor added successfully! Temporary Password: $temp_password";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = "Error adding vendor. Email might be in use.";
    }
}

// Handle Status Updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'UPDATE_STATUS') {
    $vendor_id = $_POST['vendor_id'];
    $new_status = $_POST['status'];
    if (in_array($new_status, ['APPROVED', 'REJECTED', 'PENDING'])) {
        $stmt = $pdo->prepare("UPDATE vendor_profiles SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $vendor_id]);
    }
    header("Location: vendors.php");
    exit;
}

// Active Tab filtering
$activeTab = $_GET['tab'] ?? 'all';
$searchQuery = $_GET['search'] ?? '';

// Base query
$sql = "SELECT v.id, v.company_name, v.category, v.gst_details, v.status, v.created_at, 
               u.name as contact_person, u.email, u.phone, u.profile_photo 
        FROM vendor_profiles v 
        JOIN users u ON v.user_id = u.id 
        WHERE 1=1";
$params = [];

if ($searchQuery) {
    $sql .= " AND (v.company_name LIKE ? OR v.gst_details LIKE ? OR v.category LIKE ? OR u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
    $params[] = "%$searchQuery%";
}

if ($activeTab === 'active') {
    $sql .= " AND v.status = 'APPROVED'";
} elseif ($activeTab === 'pending') {
    $sql .= " AND v.status = 'PENDING'";
} elseif ($activeTab === 'blocked') {
    $sql .= " AND v.status = 'REJECTED'";
}
$sql .= " ORDER BY v.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vendors = $stmt->fetchAll();

// Counts for Tabs
$stmtCounts = $pdo->query("SELECT status, COUNT(*) as cnt FROM vendor_profiles GROUP BY status");
$counts = ['PENDING' => 0, 'APPROVED' => 0, 'REJECTED' => 0];
$totalCount = 0;
while ($row = $stmtCounts->fetch()) {
    $counts[$row['status']] = $row['cnt'];
    $totalCount += $row['cnt'];
}

// If it is an AJAX request, return only the rows
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    header('Content-Type: text/html');
    if (count($vendors) === 0) {
        echo '<tr><td colspan="4" class="p-8 text-center text-slate-500">No vendors found.</td></tr>';
    } else {
        foreach ($vendors as $v) {
            $statusColors = [
                'APPROVED' => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
                'PENDING' => 'bg-amber-100 text-amber-700 border border-amber-200',
                'REJECTED' => 'bg-red-100 text-red-700 border border-red-200'
            ];
            $color = $statusColors[$v['status']] ?? 'bg-slate-100 text-slate-700';
            ?>
            <tr class="hover:bg-slate-50/50 transition-colors">
                <td class="p-5">
                    <div class="flex items-center gap-4">
                        <?php if (!empty($v['profile_photo'])): ?>
                            <img src="<?= htmlspecialchars($v['profile_photo']) ?>" class="w-12 h-12 rounded-full object-cover border border-slate-200 shadow-sm">
                        <?php else: ?>
                            <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-lg border border-indigo-100 shadow-sm">
                                <?= strtoupper(substr($v['company_name'], 0, 1)) ?>
                            </div>
                        <?php endif; ?>
                        <div>
                            <p class="font-bold text-slate-900 text-base"><?= htmlspecialchars($v['company_name']) ?></p>
                            <p class="text-xs text-slate-500 font-medium mt-1"><?= htmlspecialchars($v['contact_person'] ?? 'N/A') ?> • <?= htmlspecialchars($v['email']) ?></p>
                            <p class="text-xs text-slate-400 mt-0.5"><i data-lucide="phone" class="w-3 h-3 inline-block mr-1"></i><?= htmlspecialchars($v['phone'] ?: 'No phone provided') ?></p>
                        </div>
                    </div>
                </td>
                <td class="p-5">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-semibold mb-2">
                        <i data-lucide="tag" class="w-3 h-3"></i> <?= htmlspecialchars($v['category'] ?: 'Uncategorized') ?>
                    </span>
                    <div class="text-xs text-slate-500">
                        <span class="font-semibold text-slate-600">GST:</span> <?= htmlspecialchars($v['gst_details'] ?: 'Not provided') ?>
                    </div>
                </td>
                <td class="p-5">
                    <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $color ?>">
                        <?= $v['status'] ?>
                    </span>
                </td>
                <td class="p-5 text-right">
                    <form method="POST" class="flex justify-end gap-2">
                        <input type="hidden" name="vendor_id" value="<?= $v['id'] ?>">
                        <input type="hidden" name="action" value="UPDATE_STATUS">
                        <select name="status" onchange="this.form.submit()" class="text-sm font-semibold border border-slate-300 rounded-lg py-2 px-3 focus:ring-2 focus:ring-indigo-500 outline-none cursor-pointer bg-white text-slate-700 shadow-sm transition-all hover:border-indigo-400">
                            <option value="PENDING" <?= $v['status'] === 'PENDING' ? 'selected' : '' ?>>Pending</option>
                            <option value="APPROVED" <?= $v['status'] === 'APPROVED' ? 'selected' : '' ?>>Approve</option>
                            <option value="REJECTED" <?= $v['status'] === 'REJECTED' ? 'selected' : '' ?>>Reject</option>
                        </select>
                    </form>
                </td>
            </tr>
            <?php
        }
    }
    exit;
}
require_once 'header.php';
?>

<div class="mb-8 flex justify-between items-end">
    <div>
        <h2 class="text-3xl font-bold text-slate-800 tracking-tight">Vendors</h2>
        <p class="text-slate-500 text-sm mt-1">Manage supplier profiles and registrations.</p>
    </div>
    <button onclick="document.getElementById('add-vendor-modal').classList.remove('hidden')" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2.5 rounded-xl font-semibold shadow-sm transition-colors flex items-center gap-2 text-sm">
        <i data-lucide="plus" class="w-4 h-4"></i> Add Vendor
    </button>
</div>

<?php if(isset($success)): ?>
    <div class="mb-6 p-4 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl flex items-center gap-3 shadow-sm">
        <i data-lucide="check-circle" class="w-5 h-5"></i>
        <span class="font-medium"><?= $success ?></span>
    </div>
<?php endif; ?>
<?php if(isset($error)): ?>
    <div class="mb-6 p-4 bg-red-50 text-red-700 border border-red-200 rounded-xl flex items-center gap-3 shadow-sm">
        <i data-lucide="alert-circle" class="w-5 h-5"></i>
        <span class="font-medium"><?= $error ?></span>
    </div>
<?php endif; ?>

<!-- Search and Tabs -->
<div class="mb-6 flex flex-col md:flex-row md:items-center justify-between gap-4">
    <div class="flex gap-2">
        <a href="vendors.php?tab=all<?= $searchQuery ? '&search='.urlencode($searchQuery) : '' ?>" class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors <?= $activeTab === 'all' ? 'bg-slate-800 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200' ?>">All (<?= $totalCount ?>)</a>
        <a href="vendors.php?tab=active<?= $searchQuery ? '&search='.urlencode($searchQuery) : '' ?>" class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors <?= $activeTab === 'active' ? 'bg-slate-800 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200' ?>">Active (<?= $counts['APPROVED'] ?>)</a>
        <a href="vendors.php?tab=pending<?= $searchQuery ? '&search='.urlencode($searchQuery) : '' ?>" class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors <?= $activeTab === 'pending' ? 'bg-slate-800 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200' ?>">Pending (<?= $counts['PENDING'] ?>)</a>
        <a href="vendors.php?tab=blocked<?= $searchQuery ? '&search='.urlencode($searchQuery) : '' ?>" class="px-4 py-2 rounded-lg text-sm font-semibold transition-colors <?= $activeTab === 'blocked' ? 'bg-slate-800 text-white shadow-sm' : 'bg-white text-slate-600 hover:bg-slate-50 border border-slate-200' ?>">Blocked (<?= $counts['REJECTED'] ?>)</a>
    </div>
    
    <form method="GET" class="relative max-w-sm w-full">
        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
            <i data-lucide="search" class="w-4 h-4 text-slate-400"></i>
        </div>
        <input type="text" name="search" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Search vendors..." class="pl-10 w-full px-4 py-2 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none shadow-sm placeholder:text-slate-400 bg-white">
        <?php if($activeTab !== 'all'): ?>
            <input type="hidden" name="tab" value="<?= $activeTab ?>">
        <?php endif; ?>
    </form>
</div>

<!-- Table -->
<div class="bg-white rounded-2xl shadow-sm border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-200 text-xs uppercase tracking-wider text-slate-500 font-bold">
                    <th class="p-5">Company & Contact</th>
                    <th class="p-5">Category / Details</th>
                    <th class="p-5">Status</th>
                    <th class="p-5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-sm">
                <?php if (count($vendors) === 0): ?>
                    <tr><td colspan="4" class="p-8 text-center text-slate-500">No vendors found.</td></tr>
                <?php endif; ?>
                <?php foreach ($vendors as $v): ?>
                <tr class="hover:bg-slate-50/50 transition-colors">
                    <td class="p-5">
                        <div class="flex items-center gap-4">
                            <?php if (!empty($v['profile_photo'])): ?>
                                <img src="<?= htmlspecialchars($v['profile_photo']) ?>" class="w-12 h-12 rounded-full object-cover border border-slate-200 shadow-sm">
                            <?php else: ?>
                                <div class="w-12 h-12 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center font-bold text-lg border border-indigo-100 shadow-sm">
                                    <?= strtoupper(substr($v['company_name'], 0, 1)) ?>
                                </div>
                            <?php endif; ?>
                            <div>
                                <p class="font-bold text-slate-900 text-base"><?= htmlspecialchars($v['company_name']) ?></p>
                                <p class="text-xs text-slate-500 font-medium mt-1"><?= htmlspecialchars($v['contact_person'] ?? 'N/A') ?> • <?= htmlspecialchars($v['email']) ?></p>
                                <p class="text-xs text-slate-400 mt-0.5"><i data-lucide="phone" class="w-3 h-3 inline-block mr-1"></i><?= htmlspecialchars($v['phone'] ?: 'No phone provided') ?></p>
                            </div>
                        </div>
                    </td>
                    <td class="p-5">
                        <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-semibold mb-2">
                            <i data-lucide="tag" class="w-3 h-3"></i> <?= htmlspecialchars($v['category'] ?: 'Uncategorized') ?>
                        </span>
                        <div class="text-xs text-slate-500">
                            <span class="font-semibold text-slate-600">GST:</span> <?= htmlspecialchars($v['gst_details'] ?: 'Not provided') ?>
                        </div>
                    </td>
                    <td class="p-5">
                        <?php 
                            $statusColors = [
                                'APPROVED' => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
                                'PENDING' => 'bg-amber-100 text-amber-700 border border-amber-200',
                                'REJECTED' => 'bg-red-100 text-red-700 border border-red-200'
                            ];
                            $color = $statusColors[$v['status']] ?? 'bg-slate-100 text-slate-700';
                        ?>
                        <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $color ?>">
                            <?= $v['status'] ?>
                        </span>
                    </td>
                    <td class="p-5 text-right">
                        <form method="POST" class="flex justify-end gap-2">
                            <input type="hidden" name="vendor_id" value="<?= $v['id'] ?>">
                            <input type="hidden" name="action" value="UPDATE_STATUS">
                            <select name="status" onchange="this.form.submit()" class="text-sm font-semibold border border-slate-300 rounded-lg py-2 px-3 focus:ring-2 focus:ring-indigo-500 outline-none cursor-pointer bg-white text-slate-700 shadow-sm transition-all hover:border-indigo-400">
                                <option value="PENDING" <?= $v['status'] === 'PENDING' ? 'selected' : '' ?>>Pending</option>
                                <option value="APPROVED" <?= $v['status'] === 'APPROVED' ? 'selected' : '' ?>>Approve</option>
                                <option value="REJECTED" <?= $v['status'] === 'REJECTED' ? 'selected' : '' ?>>Reject</option>
                            </select>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Vendor Modal -->
<div id="add-vendor-modal" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden border border-slate-200 transform transition-all">
        <div class="flex justify-between items-center p-6 border-b border-slate-100 bg-slate-50/50">
            <h3 class="font-bold text-lg text-slate-800 flex items-center gap-2"><i data-lucide="building" class="w-5 h-5 text-indigo-600"></i> Add New Vendor</h3>
            <button type="button" onclick="document.getElementById('add-vendor-modal').classList.add('hidden')" class="text-slate-400 hover:text-slate-600 transition-colors bg-white hover:bg-slate-100 rounded-lg p-1">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>
        <form method="POST" class="p-6 space-y-4 max-h-[70vh] overflow-y-auto">
            <input type="hidden" name="action" value="ADD_VENDOR">
            
            <div class="space-y-4">
                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Company Details</h4>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Company Name *</label>
                    <input type="text" name="company_name" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300" placeholder="e.g. Acme Corp">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Category</label>
                    <input type="text" name="category" class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300" placeholder="e.g. IT Hardware">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">GST Details</label>
                    <input type="text" name="gst_details" class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300" placeholder="GSTIN Number">
                </div>
            </div>

            <div class="space-y-4 pt-4 border-t border-slate-100 mt-4">
                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Contact Details (Creates Login)</h4>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Contact Person Name *</label>
                    <input type="text" name="contact_person" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Email Address *</label>
                    <input type="email" name="email" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300">
                </div>
                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Phone Number</label>
                    <input type="text" name="phone" required class="w-full px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition-shadow text-sm placeholder:text-slate-300">
                </div>
            </div>
            
            <div class="pt-4 flex justify-end gap-3 mt-4">
                <button type="button" onclick="document.getElementById('add-vendor-modal').classList.add('hidden')" class="px-4 py-2 border border-slate-300 text-slate-700 rounded-lg text-sm font-semibold hover:bg-slate-50 transition-colors">Cancel</button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 text-white rounded-lg text-sm font-semibold hover:bg-indigo-700 shadow-sm transition-colors flex items-center gap-2">
                    <i data-lucide="save" class="w-4 h-4"></i> Save Vendor
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.querySelector('input[name="search"]');
    var tbody = document.querySelector('tbody');
    var activeTab = '<?= htmlspecialchars($activeTab) ?>';
    
    if (searchInput && tbody) {
        var debounceTimeout = null;
        
        function performAjaxSearch(query) {
            var url = 'vendors.php?ajax=1&tab=' + encodeURIComponent(activeTab) + '&search=' + encodeURIComponent(query);
            
            fetch(url)
                .then(function(response) {
                    return response.text();
                })
                .then(function(html) {
                    tbody.innerHTML = html;
                    if (typeof lucide !== 'undefined') {
                        lucide.createIcons();
                    }
                })
                .catch(function(error) {
                    console.error('Error fetching search results:', error);
                });
        }
        
        searchInput.addEventListener('input', function() {
            clearTimeout(debounceTimeout);
            var query = searchInput.value.trim();
            
            debounceTimeout = setTimeout(function() {
                performAjaxSearch(query);
            }, 250); // 250ms debounce
        });
        
        // Prevent form submit from reloading page and trigger search instantly
        var form = searchInput.closest('form');
        if (form) {
            form.addEventListener('submit', function(e) {
                e.preventDefault();
                clearTimeout(debounceTimeout);
                performAjaxSearch(searchInput.value.trim());
            });
        }
    }
});
</script>

<?php require_once 'footer.php'; ?>
