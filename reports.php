<?php
require_once 'config.php';
require_once 'header.php';

requireRole(['ADMIN', 'OFFICER']);

// Current month/year for display
$currentMonth = date('F Y');

// 1. Total Spend (Sum of approved Purchase Orders)
$stmt = $pdo->query("SELECT COALESCE(SUM(total), 0) FROM purchase_orders WHERE status IN ('ISSUED', 'COMPLETED')");
$totalSpend = $stmt->fetchColumn();

// 2. Active Vendors
$stmt = $pdo->query("SELECT COUNT(*) FROM vendor_profiles WHERE status = 'APPROVED'");
$activeVendors = $stmt->fetchColumn();

// 3. PO Fulfillment % (completed vs total)
$stmt = $pdo->query("SELECT COUNT(*) FROM purchase_orders");
$totalPOs = $stmt->fetchColumn();
$stmt = $pdo->query("SELECT COUNT(*) FROM purchase_orders WHERE status = 'COMPLETED'");
$completedPOs = $stmt->fetchColumn();
// Also count POs that have invoices (those are effectively fulfilled)
$stmt = $pdo->query("SELECT COUNT(DISTINCT po_id) FROM invoices");
$invoicedPOs = $stmt->fetchColumn();
$fulfilledPOs = max($completedPOs, $invoicedPOs);
$poFulfillment = $totalPOs > 0 ? round(($fulfilledPOs / $totalPOs) * 100) : 0;

// 4. Overdue Invoices (PENDING invoices older than 30 days)
$stmt = $pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'PENDING' AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)");
$overdueInvoices = $stmt->fetchColumn();

// 5. Spend by Category (Real categories from database with approved Purchase Orders)
$stmt = $pdo->query("
    SELECT COALESCE(NULLIF(TRIM(r.category), ''), 'General') as category, SUM(p.total) as total_spend
    FROM purchase_orders p
    JOIN quotations q ON p.quotation_id = q.id
    JOIN rfqs r ON q.rfq_id = r.id
    WHERE p.status IN ('ISSUED', 'COMPLETED')
    GROUP BY category
    ORDER BY total_spend DESC
");
$categorySpend = $stmt->fetchAll();

// 6. Top Vendors by Spend (from approved POs)
$stmt = $pdo->query("
    SELECT vp.company_name, SUM(p.total) as total_spend, COUNT(DISTINCT p.id) as po_count
    FROM purchase_orders p
    JOIN quotations q ON p.quotation_id = q.id
    JOIN vendor_profiles vp ON q.vendor_id = vp.id
    WHERE p.status IN ('ISSUED', 'COMPLETED')
    GROUP BY vp.id
    ORDER BY total_spend DESC
    LIMIT 5
");
$topVendors = $stmt->fetchAll();

// 7. Monthly Trend (last 6 months, from approved POs)
$stmt = $pdo->query("
    SELECT DATE_FORMAT(created_at, '%b') as month_label, SUM(total) as spend
    FROM purchase_orders 
    WHERE status IN ('ISSUED', 'COMPLETED')
    GROUP BY DATE_FORMAT(created_at, '%Y-%m'), month_label
    ORDER BY MIN(created_at) ASC 
    LIMIT 6
");
$trends = $stmt->fetchAll();
$trendLabels = json_encode(array_column($trends, 'month_label'));
$trendData = json_encode(array_column($trends, 'spend'));

// 6b. Category Approvals & Procurement Performance (Real categories from database)
$stmt = $pdo->query("
    SELECT 
        COALESCE(NULLIF(TRIM(r.category), ''), 'General') as cat_name,
        COUNT(DISTINCT r.id) as total_rfqs,
        COUNT(DISTINCT q.id) as total_quotes,
        SUM(CASE WHEN q.status = 'APPROVED' THEN 1 ELSE 0 END) as approved_quotes,
        SUM(CASE WHEN q.status = 'PENDING' THEN 1 ELSE 0 END) as pending_quotes,
        SUM(CASE WHEN q.status = 'REJECTED' THEN 1 ELSE 0 END) as rejected_quotes,
        COALESCE(SUM(CASE WHEN q.status = 'APPROVED' THEN (CASE WHEN q.grand_total > 0 THEN q.grand_total ELSE q.price END) ELSE 0 END), 0) as approved_value
    FROM rfqs r
    LEFT JOIN quotations q ON r.id = q.rfq_id
    GROUP BY cat_name
    ORDER BY total_rfqs DESC, approved_value DESC
");
$categoryStats = $stmt->fetchAll();

// Color bars for categories
$catColors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];

// Format spend to Lakhs
function formatLakhs($amount) {
    if ($amount >= 100000) {
        return number_format($amount / 100000, 1) . ' L';
    } elseif ($amount >= 1000) {
        return number_format($amount / 1000, 1) . ' K';
    }
    return number_format($amount, 0);
}

// 6c. Manage Vendor Quotes and Comparisons
$stmt = $pdo->query("
    SELECT 
        q.id as quote_id,
        q.rfq_id,
        r.title as rfq_title,
        vp.company_name as vendor_name,
        q.price as total_amount,
        q.status as quote_status
    FROM quotations q
    JOIN rfqs r ON q.rfq_id = r.id
    JOIN vendor_profiles vp ON q.vendor_id = vp.id
    WHERE q.status != 'DRAFT'
    ORDER BY q.created_at DESC
");
$vendorQuotes = $stmt->fetchAll();
?>

<style>
    @media print {
        body * { visibility: hidden; }
        #report-content, #report-content * { visibility: visible; }
        #report-content { position: absolute; left: 0; top: 0; width: 100%; margin: 0; padding: 1rem; }
        .hide-on-print { display: none !important; }
        #sidebar, header, nav { display: none !important; }
    }
</style>

<div class="max-w-6xl mx-auto pb-12" id="report-content">
    
    <!-- Header -->
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-8 gap-4">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-800 tracking-tight">Reports & Analytics</h1>
            <p class="text-slate-500 font-semibold mt-1">Procurement insights &dash; <?= $currentMonth ?></p>
        </div>
        <div class="flex gap-3 hide-on-print" id="report-buttons">
            <span class="bg-white border border-slate-100 shadow-sm text-slate-700 px-4 py-2.5 rounded-xl text-sm font-semibold flex items-center gap-2">
                <i data-lucide="calendar" class="w-4 h-4 text-indigo-500"></i> <?= date('F Y') ?>
            </span>
            <button onclick="generateReportPDF()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-xl text-sm font-bold shadow-sm shadow-indigo-600/10 hover:shadow-indigo-600/20 transition-all flex items-center gap-2">
                <i data-lucide="download" class="w-4 h-4"></i> Export PDF
            </button>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-6 mb-10">
        <!-- Total Spend -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 hover:shadow-md transition-all duration-300 flex items-center gap-5 relative overflow-hidden group">
            <div class="absolute -right-4 -bottom-4 text-emerald-500/5 group-hover:scale-110 transition-transform duration-500">
                <i data-lucide="indian-rupee" class="w-24 h-24"></i>
            </div>
            <div class="p-3.5 bg-emerald-50 text-emerald-600 rounded-2xl shrink-0">
                <i data-lucide="indian-rupee" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Spend</p>
                <h3 class="text-2xl font-black text-slate-800 mt-1">₹<?= formatLakhs($totalSpend) ?></h3>
            </div>
        </div>

        <!-- Active Vendors -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 hover:shadow-md transition-all duration-300 flex items-center gap-5 relative overflow-hidden group">
            <div class="absolute -right-4 -bottom-4 text-blue-500/5 group-hover:scale-110 transition-transform duration-500">
                <i data-lucide="users" class="w-24 h-24"></i>
            </div>
            <div class="p-3.5 bg-blue-50 text-blue-600 rounded-2xl shrink-0">
                <i data-lucide="users" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Active Vendors</p>
                <h3 class="text-2xl font-black text-slate-800 mt-1"><?= $activeVendors ?></h3>
            </div>
        </div>

        <!-- PO Fulfillment -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 hover:shadow-md transition-all duration-300 flex items-center gap-5 relative overflow-hidden group">
            <div class="absolute -right-4 -bottom-4 text-amber-500/5 group-hover:scale-110 transition-transform duration-500">
                <i data-lucide="clipboard-check" class="w-24 h-24"></i>
            </div>
            <div class="p-3.5 bg-amber-50 text-amber-600 rounded-2xl shrink-0">
                <i data-lucide="clipboard-check" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">PO Fulfillment</p>
                <h3 class="text-2xl font-black text-slate-800 mt-1"><?= $poFulfillment ?>%</h3>
            </div>
        </div>

        <!-- Overdue Invoices -->
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 hover:shadow-md transition-all duration-300 flex items-center gap-5 relative overflow-hidden group">
            <div class="absolute -right-4 -bottom-4 text-rose-500/5 group-hover:scale-110 transition-transform duration-500">
                <i data-lucide="alert-triangle" class="w-24 h-24"></i>
            </div>
            <div class="p-3.5 bg-rose-50 text-rose-600 rounded-2xl shrink-0">
                <i data-lucide="alert-triangle" class="w-6 h-6"></i>
            </div>
            <div>
                <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Overdue Invoices</p>
                <h3 class="text-2xl font-black text-slate-800 mt-1"><?= $overdueInvoices ?></h3>
            </div>
        </div>
    </div>

    <!-- Category Approvals & Procurement Performance Section -->
    <div class="mb-10">
        <h3 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
            <i data-lucide="shield-check" class="w-4 h-4"></i> Category Approvals & Procurement Performance
        </h3>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden hover:shadow-md transition-all duration-300">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/50 border-b border-slate-100 text-xs font-bold text-slate-500 uppercase tracking-wider">
                        <th class="p-4">Category</th>
                        <th class="p-4 text-center w-36">RFQs Published</th>
                        <th class="p-4 text-center w-36">Quotes Received</th>
                        <th class="p-4 text-center w-52">Approvals Status</th>
                        <th class="p-4 text-right w-44">Approved Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50 text-sm font-semibold text-slate-700">
                    <?php if (count($categoryStats) === 0): ?>
                    <tr>
                        <td colspan="5" class="p-6 text-center font-normal italic text-slate-400">No category statistics available yet.</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($categoryStats as $stat): ?>
                        <tr class="hover:bg-slate-50/30 transition-colors">
                            <td class="p-4 text-slate-800 font-bold flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-indigo-500"></span>
                                <?= htmlspecialchars($stat['cat_name'] ?: 'General') ?>
                            </td>
                            <td class="p-4 text-center text-slate-600 font-medium"><?= $stat['total_rfqs'] ?></td>
                            <td class="p-4 text-center text-slate-600 font-medium"><?= $stat['total_quotes'] ?></td>
                            <td class="p-4 text-center">
                                <div class="flex items-center justify-center gap-1.5">
                                    <span class="bg-emerald-50 text-emerald-700 px-2 py-0.5 rounded text-[11px] font-bold" title="Approved Quotations">
                                        <?= $stat['approved_quotes'] ?> Approved
                                    </span>
                                    <span class="bg-amber-50 text-amber-700 px-2 py-0.5 rounded text-[11px] font-bold" title="Pending Approvals">
                                        <?= $stat['pending_quotes'] ?> Pending
                                    </span>
                                    <span class="bg-rose-50 text-rose-700 px-2 py-0.5 rounded text-[11px] font-bold" title="Rejected Quotations">
                                        <?= $stat['rejected_quotes'] ?> Rejected
                                    </span>
                                </div>
                            </td>
                            <td class="p-4 text-right text-indigo-600 font-bold">
                                ₹<?= number_format($stat['approved_value'], 2) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Bottom Section: Two columns -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-8">
        
        <!-- Left: Spend by Category -->
        <div class="flex flex-col">
            <h3 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
                <i data-lucide="pie-chart" class="w-4 h-4"></i> Spend by Category
            </h3>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden flex-1 hover:shadow-md transition-all duration-300">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/50 border-b border-slate-100 text-xs font-bold text-slate-500 uppercase tracking-wider">
                            <th class="p-4">Category</th>
                            <th class="p-4 text-right">Spend</th>
                            <th class="p-4 text-right">Share</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50 text-sm font-semibold text-slate-700">
                        <?php if (count($categorySpend) === 0): ?>
                        <tr>
                            <td colspan="3" class="p-6 text-center font-normal italic text-slate-400">No spending data yet.</td>
                        </tr>
                        <?php else: ?>
                            <?php 
                            $maxSpend = ($categorySpend[0]['total_spend'] > 0) ? (float)$categorySpend[0]['total_spend'] : 1.0;
                            foreach ($categorySpend as $idx => $cat): 
                                $percentage = ($cat['total_spend'] / $maxSpend) * 100;
                                $barWidth = ($cat['total_spend'] > 0) ? max(5, $percentage) : 0;
                                $color = $catColors[$idx % count($catColors)];
                            ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="p-4 text-slate-800 font-bold"><?= htmlspecialchars($cat['category'] ?: 'General') ?></td>
                                <td class="p-4 text-right text-slate-700">₹<?= formatLakhs($cat['total_spend']) ?></td>
                                <td class="p-4 text-right">
                                    <div class="flex items-center justify-end gap-3">
                                        <span class="text-xs text-slate-500 font-medium"><?= round($barWidth) ?>%</span>
                                        <div class="bg-slate-100 rounded-full h-2 w-20 overflow-hidden hidden sm:block">
                                            <div class="h-full rounded-full" style="background:<?= $color ?>;width:<?= $barWidth ?>%;"></div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Right Column -->
        <div class="flex flex-col">
            <!-- Top Vendors by Spend -->
            <h3 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
                <i data-lucide="crown" class="w-4 h-4"></i> Top Vendors by Spend
            </h3>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden mb-8 hover:shadow-md transition-all duration-300">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/50 border-b border-slate-100 text-xs font-bold text-slate-500 uppercase tracking-wider">
                            <th class="p-4">Vendor</th>
                            <th class="p-4 text-right">Spend</th>
                            <th class="p-4 text-right">POs</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-50 text-sm font-semibold text-slate-700">
                        <?php if (count($topVendors) === 0): ?>
                        <tr>
                            <td colspan="3" class="p-6 text-center font-normal italic text-slate-400">No vendor data yet.</td>
                        </tr>
                        <?php else: ?>
                            <?php foreach ($topVendors as $v): ?>
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="p-4 text-slate-800 font-bold"><?= htmlspecialchars($v['company_name']) ?></td>
                                <td class="p-4 text-right text-slate-700">₹<?= number_format($v['total_spend'], 0) ?></td>
                                <td class="p-4 text-right text-slate-500 font-normal"><?= $v['po_count'] ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Monthly Trend -->
            <h3 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
                <i data-lucide="bar-chart-3" class="w-4 h-4"></i> Monthly Trend
            </h3>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-6 hover:shadow-md transition-all duration-300 flex-1 flex flex-col justify-center min-h-[200px]">
                <div class="w-full relative flex-1" style="height: 180px;">
                    <canvas id="trendChart"></canvas>
                </div>
            </div>
        </div>

    </div>

    <!-- Manage Vendor Quotes & Comparisons Section -->
    <div class="mt-10">
        <h3 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
            <i data-lucide="scale" class="w-4 h-4"></i> Manage Vendor Quotes & Comparisons
        </h3>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden hover:shadow-md transition-all duration-300">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50/50 border-b border-slate-100 text-xs font-bold text-slate-500 uppercase tracking-wider">
                        <th class="p-4">RFQ</th>
                        <th class="p-4">Vendor</th>
                        <th class="p-4 text-right">Total Amount</th>
                        <th class="p-4 text-center">Status</th>
                        <th class="p-4 text-right hide-on-print">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-50 text-sm font-semibold text-slate-700">
                    <?php if (count($vendorQuotes) === 0): ?>
                    <tr>
                        <td colspan="5" class="p-6 text-center font-normal italic text-slate-400">No vendor quotations found.</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($vendorQuotes as $q): ?>
                        <tr class="hover:bg-slate-50/30 transition-colors">
                            <td class="p-4 text-slate-800 font-bold"><?= htmlspecialchars($q['rfq_title']) ?></td>
                            <td class="p-4 text-slate-600 font-medium"><?= htmlspecialchars($q['vendor_name']) ?></td>
                            <td class="p-4 text-right text-slate-900 font-bold">₹<?= number_format($q['total_amount'], 2) ?></td>
                            <td class="p-4 text-center">
                                <?php
                                    $status = $q['quote_status'];
                                    $color = ($status === 'APPROVED') ? 'bg-emerald-50 text-emerald-700' : (($status === 'PENDING') ? 'bg-amber-50 text-amber-700' : 'bg-rose-50 text-rose-700');
                                ?>
                                <span class="px-2.5 py-1 rounded text-[11px] font-bold uppercase tracking-wider <?= $color ?>">
                                    <?= $status ?>
                                </span>
                            </td>
                            <td class="p-4 text-right hide-on-print font-medium text-slate-500 space-x-2">
                                <a href="quotations.php?rfq_id=<?= $q['rfq_id'] ?>" class="text-indigo-600 hover:text-indigo-800 transition-colors">Compare All</a>
                                <span class="text-slate-300">|</span>
                                <a href="quotations.php?action=view&quote_id=<?= $q['quote_id'] ?>" class="text-slate-600 hover:text-slate-900 transition-colors">View Details</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize Lucide Icons
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }

        // Monthly Trend Bar Chart
        const ctxTrend = document.getElementById('trendChart').getContext('2d');
        const labels = <?= $trendLabels ?: '["Jan", "Feb", "Mar", "Apr", "May"]' ?>;
        const data = <?= $trendData ?: '[0, 0, 0, 0, 0]' ?>;
        
        // Custom background gradients for the chart
        const gradient = ctxTrend.createLinearGradient(0, 0, 0, 200);
        gradient.addColorStop(0, 'rgba(79, 70, 229, 0.85)'); // indigo-600
        gradient.addColorStop(1, 'rgba(129, 140, 248, 0.15)'); // indigo-400
        
        new Chart(ctxTrend, {
            type: 'bar',
            data: {
                labels: labels,
                datasets: [{
                    label: 'Spend (₹)',
                    data: data,
                    backgroundColor: gradient,
                    borderColor: '#4f46e5',
                    borderWidth: 1.5,
                    borderRadius: 6,
                    barPercentage: 0.5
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
                    y: { 
                        beginAtZero: true,
                        grid: { color: '#f1f5f9' },
                        ticks: {
                            font: { family: "'Inter', sans-serif", weight: '500', size: 11 },
                            color: '#64748b',
                            callback: function(value) {
                                if (value >= 100000) return '₹' + (value/100000).toFixed(1) + 'L';
                                if (value >= 1000) return '₹' + (value/1000).toFixed(0) + 'K';
                                return '₹' + value;
                            }
                        }
                    },
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { family: "'Inter', sans-serif", weight: '600', size: 12 },
                            color: '#475569'
                        }
                    }
                }
            }
        });
    });
</script>

<script>
    function generateReportPDF() {
        var btns = document.getElementById('report-buttons');
        if (btns) {
            btns.style.display = 'none';
        }
        
        // Wait for rendering frame to apply visual updates before pdf capture
        setTimeout(function() {
            var element = document.getElementById('report-content');
            var opt = {
                margin: [10, 10, 10, 10],
                filename: 'VendorBridge_Report_<?= date('M_Y') ?>.pdf',
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { 
                    scale: 2, 
                    useCORS: true, 
                    logging: false,
                    ignoreElements: function(el) {
                        return el.id === 'report-buttons';
                    }
                },
                jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
            };
            
            html2pdf().from(element).set(opt).save().then(function() {
                if (btns) {
                    btns.style.display = 'flex';
                }
            }).catch(function(err) {
                console.error("PDF generation failed:", err);
                if (btns) {
                    btns.style.display = 'flex';
                }
            });
        }, 150);
    }
</script>

<?php require_once 'footer.php'; ?>
