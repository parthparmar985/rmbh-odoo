<?php
require_once 'config.php';
require_once 'header.php';

requireRole(['ADMIN', 'OFFICER']);

$filter = $_GET['filter'] ?? 'all';
$validFilters = ['all', 'rfq', 'approvals', 'invoices', 'vendors'];
if (!in_array($filter, $validFilters)) {
    $filter = 'all';
}

$queries = [];
if ($filter === 'all' || $filter === 'rfq') {
    $queries[] = "
        SELECT 'RFQ' as type, 
               'RFQ published' as action, 
               CONCAT(r.title, ' sent to ', COALESCE((SELECT COUNT(*) FROM rfq_vendors WHERE rfq_id = r.id), 0), ' vendors') as details, 
               r.created_at, 
               'file-text' as icon 
        FROM rfqs r
    ";
}
if ($filter === 'all' || $filter === 'vendors') {
    $queries[] = "
        SELECT 'Vendors' as type, 
               'Vendor added' as action, 
               CONCAT(vp.company_name, ' registered and pending verifications') as details, 
               vp.created_at, 
               'user-plus' as icon 
        FROM vendor_profiles vp
    ";
}
if ($filter === 'all' || $filter === 'approvals') {
    $queries[] = "
        SELECT 'Approvals' as type, 
               'Quotation selected' as action, 
               CONCAT(vp.company_name, ' selected for ', r.title) as details, 
               q.created_at, 
               'check' as icon 
        FROM quotations q 
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        JOIN rfqs r ON q.rfq_id = r.id
        WHERE q.status = 'APPROVED'
    ";
    $queries[] = "
        SELECT 'Approvals' as type, 
               'Approval pending' as action, 
               CONCAT(COALESCE(p.po_number, 'PO'), ' awaiting L2 approval by ', u.name) as details, 
               a.created_at, 
               'clock' as icon 
        FROM approvals a
        JOIN users u ON a.approver_id = u.id
        JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
        LEFT JOIN purchase_orders p ON p.quotation_id = q.id
        WHERE a.status = 'PENDING'
    ";
}
if ($filter === 'all' || $filter === 'invoices') {
    $queries[] = "
        SELECT 'Invoices' as type, 
               'Invoice Generated' as action, 
               CONCAT('Invoice ', i.invoice_number, ' generated for total ₹', FORMAT(i.amount, 2)) as details, 
               i.created_at, 
               'file-spreadsheet' as icon 
        FROM invoices i
    ";
    $queries[] = "
        SELECT 'Invoices' as type, 
               'Purchase Order Generated' as action, 
               CONCAT('Purchase Order ', p.po_number, ' created') as details, 
               p.created_at, 
               'shopping-cart' as icon 
        FROM purchase_orders p
    ";
}

$sql = implode(" UNION ALL ", $queries) . " ORDER BY created_at DESC LIMIT 50";
$stmt = $pdo->query($sql);
$logs = $stmt->fetchAll();
?>

<!-- Injecting custom fonts and styles to match the Activity & Logs mockup design -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Comic+Neue:ital,wght@0,300;0,400;0,700;1,400&display=swap');
    
    .wf-container {
        font-family: 'Comic Neue', 'Comic Sans MS', cursive, sans-serif; 
        color: #0f172a;
    }
    
    .wf-border {
        border: 3px solid #0f172a;
        border-radius: 12px;
        background: white;
    }
    
    .wf-btn {
        border: 2px solid #0f172a;
        border-radius: 8px;
        padding: 0.5rem 1.5rem;
        background: white;
        cursor: pointer;
        display: inline-block;
        font-weight: bold;
        transition: all 0.2s;
        text-align: center;
        color: #0f172a;
        text-decoration: none;
    }
    .wf-btn:hover {
        background-color: #f1f5f9;
        transform: translateY(-1px);
        box-shadow: 2px 2px 0px 0px rgba(15,23,42,1);
    }
    .wf-btn-active {
        background-color: #bae6fd; /* Light Blue selection background */
        box-shadow: 2px 2px 0px 0px rgba(15,23,42,1);
    }
</style>

<div class="wf-container max-w-5xl mx-auto pb-12">
    <!-- Header -->
    <div class="mb-8">
        <h1 class="text-4xl font-bold mb-2">Activity & Logs</h1>
        <p class="text-xl font-bold text-slate-600">Procurement audit trail</p>
    </div>
    
    <!-- Filters Tab Row -->
    <div class="flex flex-wrap gap-3 mb-10">
        <a href="logs.php?filter=all" class="wf-btn text-sm <?= $filter === 'all' ? 'wf-btn-active' : '' ?>">All</a>
        <a href="logs.php?filter=rfq" class="wf-btn text-sm <?= $filter === 'rfq' ? 'wf-btn-active' : '' ?>">RFQ</a>
        <a href="logs.php?filter=approvals" class="wf-btn text-sm <?= $filter === 'approvals' ? 'wf-btn-active' : '' ?>">Approvals</a>
        <a href="logs.php?filter=invoices" class="wf-btn text-sm <?= $filter === 'invoices' ? 'wf-btn-active' : '' ?>">Invoices</a>
        <a href="logs.php?filter=vendors" class="wf-btn text-sm <?= $filter === 'vendors' ? 'wf-btn-active' : '' ?>">Vendors</a>
    </div>

    <!-- Logs Container (divided list matching wireframe mockup style) -->
    <div class="space-y-6">
        <?php if (count($logs) === 0): ?>
            <div class="wf-border p-12 text-center font-bold text-slate-400">
                No activity logs found for this filter.
            </div>
        <?php else: ?>
            <?php foreach ($logs as $log): 
                // Color mapping to match the mockup designs
                $colorMap = [
                    'RFQ published' => 'border-slate-900 bg-slate-50 text-slate-700',
                    'Vendor added' => 'border-rose-900 bg-rose-50 text-rose-600',
                    'Quotation selected' => 'border-emerald-900 bg-emerald-50 text-emerald-600',
                    'Approval pending' => 'border-blue-900 bg-blue-50 text-blue-600',
                    'Invoice Generated' => 'border-indigo-900 bg-indigo-50 text-indigo-600',
                    'Purchase Order Generated' => 'border-orange-900 bg-orange-50 text-orange-600',
                ];
                $colorStyle = $colorMap[$log['action']] ?? 'border-slate-900 bg-slate-50 text-slate-700';
            ?>
            <div class="flex items-center gap-6 py-5 border-b-2 border-slate-200">
                <!-- Icon Circle (thick borders matching mockup wireframe) -->
                <div class="w-12 h-12 rounded-full border-3 flex items-center justify-center shrink-0 shadow-[2px_2px_0px_0px_rgba(15,23,42,1)] <?= $colorStyle ?>">
                    <i data-lucide="<?= $log['icon'] ?>" class="w-5 h-5"></i>
                </div>
                
                <div>
                    <h3 class="text-base font-bold text-slate-900 leading-snug">
                        <?= htmlspecialchars($log['action']) ?> &mdash; <span class="font-normal text-slate-700"><?= htmlspecialchars($log['details']) ?></span>
                    </h3>
                    <p class="text-xs font-bold text-slate-400 mt-1.5 uppercase tracking-wide">
                        <?= date('d M Y, h:i A', strtotime($log['created_at'])) ?>
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php require_once 'footer.php'; ?>
