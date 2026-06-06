<?php
require_once 'config.php';
require_once 'auth.php';

$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];

// Handle Invoice Generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'GENERATE_INVOICE' && in_array($role, ['ADMIN', 'OFFICER'])) {
    $po_id = $_POST['po_id'];
    $amount = $_POST['amount'];
    
    // Check if invoice already exists
    $stmt = $pdo->prepare("SELECT id FROM invoices WHERE po_id = ?");
    $stmt->execute([$po_id]);
    if (!$stmt->fetch()) {
        $invoice_number = 'INV-' . date('Ymd') . '-' . rand(1000, 9999);
        $stmt = $pdo->prepare("INSERT INTO invoices (invoice_number, po_id, amount) VALUES (?, ?, ?)");
        $stmt->execute([$invoice_number, $po_id, $amount]);
    }
    header("Location: invoices.php");
    exit;
}

require_once 'header.php';

if ($role === 'VENDOR') {
    $stmt = $pdo->prepare("
        SELECT p.*, r.title as rfq_title, vp.company_name 
        FROM purchase_orders p
        JOIN quotations q ON p.quotation_id = q.id
        JOIN rfqs r ON q.rfq_id = r.id
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        WHERE vp.user_id = ?
        ORDER BY p.created_at DESC
    ");
    $stmt->execute([$user_id]);
} else {
    $stmt = $pdo->query("
        SELECT p.*, r.title as rfq_title, vp.company_name 
        FROM purchase_orders p
        JOIN quotations q ON p.quotation_id = q.id
        JOIN rfqs r ON q.rfq_id = r.id
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        ORDER BY p.created_at DESC
    ");
}
$pos = $stmt->fetchAll();

// Get existing invoices to disable button
$stmt = $pdo->query("SELECT po_id FROM invoices");
$invoiced_pos = $stmt->fetchAll(PDO::FETCH_COLUMN);
?>

<div class="mb-8">
    <h2 class="text-2xl font-bold text-slate-800">Purchase Orders</h2>
    <p class="text-slate-500 text-sm mt-1">Official orders generated from approved quotations.</p>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-semibold">
                    <th class="p-4">PO Number</th>
                    <th class="p-4">RFQ / Item</th>
                    <?php if ($role !== 'VENDOR'): ?><th class="p-4">Vendor</th><?php endif; ?>
                    <th class="p-4">Total Amount</th>
                    <th class="p-4">Date</th>
                    <th class="p-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (count($pos) === 0): ?>
                <tr>
                    <td colspan="6" class="p-8 text-center text-slate-500">No purchase orders found.</td>
                </tr>
                <?php else: ?>
                    <?php foreach ($pos as $p): ?>
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="p-4 font-bold text-slate-900"><?= htmlspecialchars($p['po_number']) ?></td>
                        <td class="p-4 font-medium text-slate-800 line-clamp-1 max-w-xs"><?= htmlspecialchars($p['rfq_title']) ?></td>
                        <?php if ($role !== 'VENDOR'): ?><td class="p-4 text-slate-600"><?= htmlspecialchars($p['company_name']) ?></td><?php endif; ?>
                        <td class="p-4 font-semibold text-green-600">₹<?= number_format($p['total'], 2) ?> <span class="text-xs text-slate-400 font-normal">(inc. tax)</span></td>
                        <td class="p-4 text-slate-500 text-sm"><?= date('M d, Y', strtotime($p['created_at'])) ?></td>
                        <td class="p-4 text-right">
                            <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
                                <?php if (in_array($p['id'], $invoiced_pos)): ?>
                                    <span class="text-xs bg-slate-100 text-slate-400 px-3 py-1.5 rounded-lg font-medium">Invoiced</span>
                                <?php else: ?>
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="po_id" value="<?= $p['id'] ?>">
                                        <input type="hidden" name="amount" value="<?= $p['total'] ?>">
                                        <button type="submit" name="action" value="GENERATE_INVOICE" class="text-xs bg-indigo-50 text-indigo-700 hover:bg-indigo-100 px-3 py-1.5 rounded-lg font-medium transition-colors">Generate Invoice</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-slate-400 text-sm">Active</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once 'footer.php'; ?>
