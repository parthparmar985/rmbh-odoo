<?php
require_once 'config.php';
require_once 'auth.php';

$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'DELETE_RFQ' && in_array($role, ['ADMIN', 'OFFICER'])) {
    $stmt = $pdo->prepare("DELETE FROM rfqs WHERE id = ?");
    $stmt->execute([$_POST['rfq_id']]);
    header("Location: rfqs.php?msg=deleted");
    exit;
}

require_once 'header.php';
// Fetch All Approved Vendors for assignment dropdown
$stmtVendors = $pdo->query("SELECT id, company_name FROM vendor_profiles WHERE status = 'APPROVED'");
$approvedVendors = $stmtVendors->fetchAll();

// Fetch RFQs based on role
if ($role === 'VENDOR') {
    $stmt = $pdo->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $vendor = $stmt->fetch();
    $vendor_id = $vendor ? $vendor['id'] : 0;

    // See OPEN RFQs that are either broadcasted (no specific assignments) OR assigned directly to this vendor
    // AND RFQs where vendor has already quoted
    $stmt = $pdo->prepare("
        SELECT r.*, u.name as officer_name 
        FROM rfqs r 
        LEFT JOIN users u ON r.created_by = u.id 
        WHERE (r.status = 'OPEN' AND (
                EXISTS (SELECT 1 FROM rfq_vendors rv WHERE rv.rfq_id = r.id AND rv.vendor_id = ?)
                OR NOT EXISTS (SELECT 1 FROM rfq_vendors rv WHERE rv.rfq_id = r.id)
              ))
           OR r.id IN (
               SELECT rfq_id FROM quotations q WHERE q.vendor_id = ?
           )
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$vendor_id, $vendor_id]);
    $rfqs = $stmt->fetchAll();
} else {
    // Admins and Officers see all
    $stmt = $pdo->query("
        SELECT r.*, u.name as officer_name,
               (SELECT COUNT(*) FROM rfq_vendors WHERE rfq_id = r.id) as assigned_count
        FROM rfqs r 
        LEFT JOIN users u ON r.created_by = u.id 
        ORDER BY r.created_at DESC
    ");
    $rfqs = $stmt->fetchAll();
}
?>

<div class="mb-8 flex justify-between items-end">
    <div>
        <h2 class="text-2xl font-bold text-slate-800">Request for Quotations (RFQs)</h2>
        <p class="text-slate-500 text-sm mt-1">Manage procurement requests and open bids.</p>
    </div>
    <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
    <a href="create-rfq.php" class="bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg font-medium shadow-sm transition-colors flex items-center gap-2">
        <i data-lucide="plus" class="w-4 h-4"></i> Create RFQ
    </a>
    <?php endif; ?>
</div>

<!-- RFQ List -->
<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
    <?php if (count($rfqs) === 0): ?>
        <div class="col-span-full p-12 flex flex-col items-center justify-center bg-white rounded-2xl border border-slate-100 text-center shadow-sm">
            <div class="w-16 h-16 bg-indigo-50 text-indigo-600 rounded-full flex items-center justify-center mb-4">
                <i data-lucide="file-plus" class="w-8 h-8"></i>
            </div>
            <h3 class="text-xl font-bold text-slate-800 mb-2">No RFQs Found</h3>
            <p class="text-slate-500 mb-6 max-w-md">There are currently no active Requests for Quotation in the system. Get started by creating your first RFQ to invite vendors to bid.</p>
            <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
            <a href="create-rfq.php" class="bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-3 rounded-xl font-medium shadow-md shadow-indigo-600/20 transition-all hover:-translate-y-0.5 flex items-center gap-2 inline-flex">
                <i data-lucide="plus-circle" class="w-5 h-5"></i> Create Your First RFQ
            </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ($rfqs as $r): ?>
        <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 flex flex-col hover:shadow-md transition-shadow relative">
            <div class="flex justify-between items-start mb-4">
                <h3 class="font-bold text-lg text-slate-800 line-clamp-1 pr-4" title="<?= htmlspecialchars($r['title']) ?>">
                    <?= htmlspecialchars($r['title']) ?>
                </h3>
                <?php 
                    $statusColors = [
                        'OPEN' => 'bg-green-100 text-green-800',
                        'CLOSED' => 'bg-slate-100 text-slate-800',
                        'AWARDED' => 'bg-blue-100 text-blue-800'
                    ];
                    $color = $statusColors[$r['status']] ?? 'bg-slate-100 text-slate-800';
                ?>
                <span class="shrink-0 px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $color ?>">
                    <?= $r['status'] ?>
                </span>
            </div>
            <p class="text-slate-600 text-sm mb-4 line-clamp-3 flex-1">
                <?= nl2br(htmlspecialchars($r['description'])) ?>
            </p>
            <div class="space-y-2 text-sm border-t border-slate-100 pt-4 mt-auto">
                <div class="flex justify-between">
                    <span class="text-slate-500">Quantity</span>
                    <span class="font-medium text-slate-800"><?= $r['quantity'] ?> Units</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Deadline</span>
                    <span class="font-medium text-red-600"><?= date('M d, Y H:i', strtotime($r['deadline'])) ?></span>
                </div>
                <?php if ($role !== 'VENDOR'): ?>
                <div class="flex justify-between">
                    <span class="text-slate-500">Assignment</span>
                    <span class="font-medium text-slate-800"><?= $r['assigned_count'] == 0 ? 'Broadcast (All)' : $r['assigned_count'] . ' Vendors' ?></span>
                </div>
                <?php endif; ?>
                <?php if ($r['attachment']): ?>
                <div class="flex justify-between items-center mt-2 p-2 bg-indigo-50 rounded-lg border border-indigo-100">
                    <span class="text-indigo-700 flex items-center gap-1 text-xs font-semibold"><i data-lucide="paperclip" class="w-3 h-3"></i> Attached Spec</span>
                    <a href="<?= htmlspecialchars($r['attachment']) ?>" target="_blank" class="text-xs bg-white border border-indigo-200 px-2 py-1 rounded text-indigo-600 hover:bg-indigo-50">View</a>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="mt-6 pt-4 border-t border-slate-100 flex gap-2">
                <?php if ($role === 'VENDOR' && $r['status'] === 'OPEN'): ?>
                    <a href="quotations.php?rfq_id=<?= $r['id'] ?>&action=submit" class="flex-1 text-center bg-slate-900 text-white py-2 rounded-lg text-sm font-medium hover:bg-slate-800 transition-colors shadow-sm">Submit Quote</a>
                <?php elseif (in_array($role, ['ADMIN', 'OFFICER'])): ?>
                    <a href="quotations.php?rfq_id=<?= $r['id'] ?>" class="flex-1 text-center bg-indigo-50 text-indigo-700 py-2 rounded-lg text-sm font-medium hover:bg-indigo-100 transition-colors">Quotes</a>
                    <a href="create-rfq.php?edit_id=<?= $r['id'] ?>" class="flex-1 text-center bg-slate-100 text-slate-700 py-2 rounded-lg text-sm font-medium hover:bg-slate-200 transition-colors">Edit</a>
                    <form method="POST" action="rfqs.php" class="flex-1" onsubmit="return confirm('Delete this RFQ?');">
                        <input type="hidden" name="action" value="DELETE_RFQ">
                        <input type="hidden" name="rfq_id" value="<?= $r['id'] ?>">
                        <button type="submit" class="w-full text-center bg-red-50 text-red-600 py-2 rounded-lg text-sm font-medium hover:bg-red-100 transition-colors">Delete</button>
                    </form>
                <?php else: ?>
                    <button disabled class="flex-1 text-center bg-slate-100 text-slate-400 py-2 rounded-lg text-sm font-medium cursor-not-allowed">Closed</button>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>



<?php require_once 'footer.php'; ?>
