<?php
require_once 'config.php';
require_once 'header.php';

$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];
$roleName = explode(' ', htmlspecialchars($_SESSION['user_name']))[0];

// Determine Vendor ID if Vendor
$vendor_id = null;
if ($role === 'VENDOR') {
    $stmt = $pdo->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $vendor = $stmt->fetch();
    $vendor_id = $vendor ? $vendor['id'] : null;
}

// ---------------------------------------------------------
// 1. DATA COUNTS (Top 4 Cards)
// ---------------------------------------------------------
$activeRFQsCount = 0;
$pendingApprovalsCount = 0;
$poAmountThisMonth = 0;
$pendingInvoicesCount = 0;

$firstDayOfMonth = date('Y-m-01 00:00:00');

if ($role === 'VENDOR') {
    if ($vendor_id) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM rfqs r WHERE r.status = 'OPEN' AND (EXISTS (SELECT 1 FROM rfq_vendors rv WHERE rv.rfq_id = r.id AND rv.vendor_id = ?) OR NOT EXISTS (SELECT 1 FROM rfq_vendors rv WHERE rv.rfq_id = r.id))");
        $stmt->execute([$vendor_id]);
        $activeRFQsCount = $stmt->fetchColumn();
    } else {
        $activeRFQsCount = 0;
    }
    
    if ($vendor_id) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM quotations WHERE vendor_id = ? AND status = 'PENDING'");
        $stmt->execute([$vendor_id]);
        $pendingApprovalsCount = $stmt->fetchColumn();
        
        $stmt = $pdo->prepare("SELECT SUM(p.total) FROM purchase_orders p JOIN quotations q ON p.quotation_id = q.id WHERE q.vendor_id = ? AND p.created_at >= ?");
        $stmt->execute([$vendor_id, $firstDayOfMonth]);
        $poAmountThisMonth = $stmt->fetchColumn() ?: 0;
        
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM invoices i JOIN purchase_orders p ON i.po_id = p.id JOIN quotations q ON p.quotation_id = q.id WHERE q.vendor_id = ? AND i.status = 'PENDING'");
        $stmt->execute([$vendor_id]);
        $pendingInvoicesCount = $stmt->fetchColumn();
    }
} else {
    $stmt = $pdo->query("SELECT COUNT(*) FROM rfqs WHERE status = 'OPEN'");
    $activeRFQsCount = $stmt->fetchColumn();
    
    $stmt = $pdo->query("
        SELECT COUNT(*) FROM approvals a
        JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
        WHERE a.status = 'PENDING' AND q.status = 'PENDING'
    ");
    $pendingApprovalsCount = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT SUM(total) FROM purchase_orders WHERE created_at >= ?");
    $stmt->execute([$firstDayOfMonth]);
    $poAmountThisMonth = $stmt->fetchColumn() ?: 0;
    
    $stmt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'PENDING'");
    $pendingInvoicesCount = $stmt->fetchColumn();
}

$formattedPoAmount = '₹' . number_format($poAmountThisMonth > 1000 ? $poAmountThisMonth/1000 : $poAmountThisMonth, 1) . ($poAmountThisMonth > 1000 ? 'k' : '');

// ---------------------------------------------------------
// 2. RECENT PURCHASE ORDERS
// ---------------------------------------------------------
$recentPOs = [];
if ($role === 'VENDOR' && $vendor_id) {
    $stmt = $pdo->prepare("
        SELECT p.po_number, p.total as amount, p.status, 'You' as vendor 
        FROM purchase_orders p JOIN quotations q ON p.quotation_id = q.id 
        WHERE q.vendor_id = ? ORDER BY p.created_at DESC LIMIT 5
    ");
    $stmt->execute([$vendor_id]);
    $recentPOs = $stmt->fetchAll();
} else {
    $stmt = $pdo->query("
        SELECT p.po_number, p.total as amount, p.status, v.company_name as vendor 
        FROM purchase_orders p JOIN quotations q ON p.quotation_id = q.id 
        JOIN vendor_profiles v ON q.vendor_id = v.id 
        ORDER BY p.created_at DESC LIMIT 5
    ");
    $recentPOs = $stmt->fetchAll();
}

// ---------------------------------------------------------
// 2b. PENDING APPROVALS LIST (For Admin/Approver dashboard)
// ---------------------------------------------------------
$pendingApprovalsList = [];
if (in_array($role, ['ADMIN', 'APPROVER'])) {
    $stmt = $pdo->query("
        SELECT a.id, q.price, vp.company_name, r.title as rfq_title, a.created_at
        FROM approvals a
        JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        JOIN rfqs r ON q.rfq_id = r.id
        WHERE a.status = 'PENDING' AND q.status = 'PENDING'
        ORDER BY a.created_at DESC LIMIT 5
    ");
    $pendingApprovalsList = $stmt->fetchAll();
}

// ---------------------------------------------------------
// 3. SPENDING TRENDS (Last 6 Months)
// ---------------------------------------------------------
$chartLabels = [];
$chartData = [];

for ($i = 5; $i >= 0; $i--) {
    $monthStart = date('Y-m-01 00:00:00', strtotime("-$i months"));
    $monthEnd = date('Y-m-t 23:59:59', strtotime("-$i months"));
    $chartLabels[] = date('M', strtotime($monthStart));
    
    if ($role === 'VENDOR' && $vendor_id) {
        $stmt = $pdo->prepare("SELECT SUM(p.total) FROM purchase_orders p JOIN quotations q ON p.quotation_id = q.id WHERE q.vendor_id = ? AND p.created_at BETWEEN ? AND ?");
        $stmt->execute([$vendor_id, $monthStart, $monthEnd]);
    } else {
        $stmt = $pdo->prepare("SELECT SUM(total) FROM purchase_orders WHERE created_at BETWEEN ? AND ?");
        $stmt->execute([$monthStart, $monthEnd]);
    }
    $chartData[] = $stmt->fetchColumn() ?: 0;
}
?>

<div class="px-2">
    <!-- Header -->
    <div class="mb-8">
        <h2 class="text-3xl font-bold text-slate-800 tracking-tight">Dashboard</h2>
        <p class="text-slate-500 font-medium mt-1">Welcome back, <?= $roleName ?> - Today's Overview</p>
    </div>

    <!-- 4 Top Cards exactly matching wireframe layout -->
    <div class="grid grid-cols-2 md:grid-cols-4 gap-6 mb-10">
        <!-- Card 1 -->
        <a href="rfqs.php" class="bg-green-400 rounded-2xl border border-slate-100 shadow-sm p-8 text-center flex flex-col justify-center items-center h-40 hover:shadow-md transition-all hover:-translate-y-1 duration-200 block">
            <h3 class="text-4xl font-bold text-slate-800 mb-2"><?= $activeRFQsCount ?></h3>
            <p class="text-slate-500 font-medium text-sm">Active RFQ's</p>
        </a>
        
        <!-- Card 2 -->
        <a href="<?= $role === 'VENDOR' ? 'quotations.php' : 'approvals.php' ?>" class="bg-yellow-400 rounded-2xl border border-slate-100 shadow-sm p-8 text-center flex flex-col justify-center items-center h-40 hover:shadow-md transition-all hover:-translate-y-1 duration-200 block">
            <h3 class="text-4xl font-bold text-slate-800 mb-2"><?= $pendingApprovalsCount ?></h3>
            <p class="text-slate-500 font-medium text-sm"><?= $role === 'VENDOR' ? 'Pending Quotes' : 'Pending Approvals' ?></p>
        </a>
        
        <!-- Card 3 -->
        <a href="po.php" class="bg-lime-400 rounded-2xl border border-slate-100 shadow-sm p-8 text-center flex flex-col justify-center items-center h-40 hover:shadow-md transition-all hover:-translate-y-1 duration-200 block">
            <h3 class="text-4xl font-bold text-slate-800 mb-2"><?= $formattedPoAmount ?></h3>
            <p class="text-slate-500 font-medium text-sm">PO's this month</p>
        </a>
        
        <!-- Card 4 -->
        <a href="invoices.php" class="bg-blue-400 rounded-2xl border border-slate-100 shadow-sm p-8 text-center flex flex-col justify-center items-center h-40 hover:shadow-md transition-all hover:-translate-y-1 duration-200 block">
            <h3 class="text-4xl font-bold text-slate-800 mb-2"><?= $pendingInvoicesCount ?></h3>
            <p class="text-slate-500 font-medium text-sm">Pending Invoices</p>
        </a>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mb-10">
        
        <!-- Recent POs Table -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden flex flex-col h-[320px]">
            <div class="p-6 pb-2 border-b border-slate-50">
                <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-2">Recent Purchase Orders</p>
            </div>
            <div class="px-6 flex-1 overflow-auto pb-4">
                <table class="w-full text-left">
                    <thead>
                        <tr class="border-b border-slate-100 text-xs font-semibold text-slate-500">
                            <th class="py-3">PO#</th>
                            <th class="py-3">Vendor</th>
                            <th class="py-3">Amount</th>
                            <th class="py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50 text-sm">
                        <?php if (empty($recentPOs)): ?>
                        <tr>
                            <td colspan="4" class="py-4 text-slate-500 text-center">No recent POs found.</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach($recentPOs as $po): ?>
                            <tr class="hover:bg-slate-50/50">
                                <td class="py-4 font-semibold text-slate-800"><?= htmlspecialchars($po['po_number']) ?></td>
                                <td class="py-4 text-slate-600"><?= htmlspecialchars($po['vendor']) ?></td>
                                <td class="py-4 font-semibold text-slate-800">₹<?= number_format($po['amount']) ?></td>
                                <td class="py-4">
                                    <?php
                                        $lbl = $po['status'];
                                        $clr = ($lbl === 'APPROVED' || $lbl === 'ISSUED' || $lbl === 'COMPLETED') ? 'bg-emerald-100 text-emerald-700' : ($lbl === 'PENDING' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-700');
                                    ?>
                                    <span class="px-2.5 py-1 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $clr ?>"><?= $lbl ?></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Spending Trends Chart -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm flex flex-col items-center justify-center p-6 h-[320px]">
            <div class="w-full border-b border-slate-50 pb-2 mb-4">
                <p class="text-xs font-bold text-slate-500 uppercase tracking-widest text-left">Spending Trends last 6 months</p>
            </div>
            <div class="w-full flex-1 relative flex justify-center items-center">
                <canvas id="spendingChart"></canvas>
            </div>
        </div>
        
    </div>

    <?php if (!empty($pendingApprovalsList)): ?>
    <!-- Awaiting Your Approval Table Card -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden flex flex-col mb-10">
        <div class="p-6 pb-2 border-b border-slate-50 flex justify-between items-center">
            <div>
                <p class="text-xs font-bold text-slate-500 uppercase tracking-widest mb-1">Awaiting Your Approval</p>
                <p class="text-slate-500 text-xs font-medium">Quotations requiring L2 approval</p>
            </div>
            <a href="approvals.php" class="text-xs font-bold text-indigo-600 hover:text-indigo-700">View All Approvals &rarr;</a>
        </div>
        <div class="px-6 pb-6 overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-slate-100 text-xs font-semibold text-slate-500">
                        <th class="py-3">RFQ Title</th>
                        <th class="py-3">Vendor</th>
                        <th class="py-3">Price</th>
                        <th class="py-3">Date</th>
                        <th class="py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50 text-sm">
                    <?php foreach($pendingApprovalsList as $appr): ?>
                    <tr class="hover:bg-slate-50/50">
                        <td class="py-4 font-semibold text-slate-800"><?= htmlspecialchars($appr['rfq_title']) ?></td>
                        <td class="py-4 text-slate-600"><?= htmlspecialchars($appr['company_name']) ?></td>
                        <td class="py-4 font-semibold text-slate-800">₹<?= number_format($appr['price']) ?></td>
                        <td class="py-4 text-slate-500 text-xs"><?= date('M d, Y', strtotime($appr['created_at'])) ?></td>
                        <td class="py-4 text-right">
                            <a href="approvals.php" class="text-xs bg-indigo-50 text-indigo-700 hover:bg-indigo-100 px-3.5 py-1.5 rounded-lg font-bold transition-colors">Review</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <hr class="border-slate-200 mb-8 mt-2">

    <!-- Bottom Quick Actions -->
    <div class="flex flex-wrap gap-4 pb-8">
        <?php if ($role !== 'VENDOR'): ?>
        <a href="create-rfq.php" class="bg-indigo-600 border border-indigo-600 rounded-xl px-6 py-2.5 text-sm font-semibold text-white hover:bg-indigo-700 transition-colors shadow-sm shadow-indigo-600/20">
            + New RFQ
        </a>
        <a href="vendors.php" class="bg-white border border-slate-200 rounded-xl px-6 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 transition-colors shadow-sm">
            Add Vendor
        </a>
        <?php endif; ?>
        <a href="invoices.php" class="bg-white border border-slate-200 rounded-xl px-6 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50 hover:border-slate-300 transition-colors shadow-sm">
            View Invoices
        </a>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const ctx = document.getElementById('spendingChart').getContext('2d');
        const labels = <?= json_encode($chartLabels) ?>;
        const data = <?= json_encode($chartData) ?>;

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Spending',
                    data: data,
                    borderColor: '#4f46e5', // Indigo-600
                    backgroundColor: 'rgba(79, 70, 229, 0.1)',
                    borderWidth: 2,
                    pointBackgroundColor: '#4f46e5',
                    pointBorderColor: '#ffffff',
                    pointBorderWidth: 2,
                    pointRadius: 4,
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return '₹' + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { family: 'Inter, sans-serif', size: 12 } }
                    },
                    y: {
                        border: { display: false },
                        grid: { color: '#f1f5f9', drawBorder: false },
                        ticks: { display: false }
                    }
                }
            }
        });
    });
</script>

<?php require_once 'footer.php'; ?>
