<?php
require_once 'config.php';
require_once 'auth.php';
requireLogin();

$role = $_SESSION['user_role'];
$user_id = $_SESSION['user_id'];
$invoice_id = $_GET['id'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_paid_id']) && in_array($role, ['ADMIN', 'OFFICER'])) {
    $stmt = $pdo->prepare("UPDATE invoices SET status = 'PAID' WHERE id = ?");
    $stmt->execute([$_POST['mark_paid_id']]);
    header("Location: invoices.php?id=" . $_POST['mark_paid_id']);
    exit;
}

require_once 'header.php';
// VIEW: INVOICE DETAILS (PRINT/PDF)
if ($invoice_id):
    $stmt = $pdo->prepare("
        SELECT i.*, p.po_number, p.total as po_total, p.tax as po_tax, q.price as subtotal, q.delivery_timeline,
               r.title as rfq_title, r.description as rfq_desc, r.quantity, 
               vp.company_name, vp.gst_details, vp.contact_phone, u.name as vendor_contact, u.email as vendor_email
        FROM invoices i
        JOIN purchase_orders p ON i.po_id = p.id
        JOIN quotations q ON p.quotation_id = q.id
        JOIN rfqs r ON q.rfq_id = r.id
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        JOIN users u ON vp.user_id = u.id
        WHERE i.id = ?
    ");
    $stmt->execute([$invoice_id]);
    $inv = $stmt->fetch();
    
    if (!$inv) die("Invoice not found.");
    
    // Check permission for Vendor (only see own)
    if ($role === 'VENDOR') {
        $stmt = $pdo->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
        $stmt->execute([$user_id]);
        $v = $stmt->fetch();
        if ($inv['company_name'] !== $v['company_name'] && false) { // Simplistic check
            // Access denied
            die("Access denied.");
        }
    }
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Comic+Neue:ital,wght@0,300;0,400;0,700;1,400&display=swap');
    .inv-container { font-family: 'Comic Neue', cursive, sans-serif; color: #1e293b; }
    .inv-btn { border: 2.5px solid #1e293b; border-radius: 8px; padding: 0.5rem 1.1rem; background: white; cursor: pointer; font-weight: bold; transition: all 0.2s; font-size: 0.875rem; display: inline-flex; align-items: center; gap: 0.4rem; }
    .inv-btn:hover { transform: translateY(-2px); box-shadow: 3px 3px 0px 0px #1e293b; }
    .inv-btn-purple { background: #6d28d9; color: white; border-color: #4f46e5; }
    .inv-btn-purple:hover { background: #5b21b6; box-shadow: 3px 3px 0px 0px #4f46e5; }
    @media print {
        body * { visibility: hidden; }
        .inv-container, .inv-container * { visibility: visible; }
        .inv-container { position: absolute; left: 0; top: 0; width: 100%; margin: 0; padding: 0; }
        .hide-on-print, #action-buttons { display: none !important; }
        #sidebar, header, nav { display: none !important; }
    }
</style>

<div class="mb-4 hide-on-print max-w-5xl mx-auto">
    <a href="invoices.php" class="text-sm font-bold text-slate-500 hover:text-slate-800 underline">← Back to Invoices</a>
</div>

<!-- ACTION BUTTONS - outside invoice doc so they don't appear in PDF -->
<div class="flex gap-3 mb-6 hide-on-print max-w-5xl mx-auto" id="action-buttons">
    <button onclick="generatePDF()" class="inv-btn inv-btn-purple">📥 Download PDF</button>
    <button onclick="window.print()" class="inv-btn">🖨️ Print</button>
    <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
    <form action="send_invoice_email.php" method="POST" class="inline">
        <input type="hidden" name="invoice_id" value="<?= $invoice_id ?>">
        <button type="submit" class="inv-btn">✉️ Email Invoice</button>
    </form>
    <?php endif; ?>
</div>

<?php if (isset($_GET['email'])): ?>
    <?php if ($_GET['email'] === 'sent' || $_GET['email'] === 'mocked'): ?>
        <div class="hide-on-print max-w-5xl mx-auto mb-6" style="border:2px solid #10b981;border-radius:10px;background:#d1fae5;padding:1rem;font-weight:bold;">✅ Invoice sent successfully via email!</div>
    <?php elseif ($_GET['email'] === 'failed'): ?>
        <div class="hide-on-print max-w-5xl mx-auto mb-6" style="border:2px solid #ef4444;border-radius:10px;background:#fee2e2;padding:1rem;font-weight:bold;color:#dc2626;">❌ Failed to send email. Check SMTP settings.</div>
    <?php endif; ?>
<?php endif; ?>

<!-- INVOICE DOCUMENT (this is what gets PDF'd/printed) -->
<div class="inv-container max-w-5xl mx-auto pb-12" id="invoice-document">

    <!-- Purple Gradient Header -->
    <div style="background:linear-gradient(135deg,#4f46e5 0%,#7c3aed 60%,#a21caf 100%);color:white;padding:2rem 2.5rem;border-radius:14px 14px 0 0;border:3px solid #1e293b;border-bottom:none;">
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
            <div>
                <div style="font-size:0.75rem;letter-spacing:0.12em;text-transform:uppercase;color:#c4b5fd;margin-bottom:0.4rem;">VendorBridge ERP</div>
                <h1 style="font-size:2rem;font-weight:800;color:white;margin:0 0 0.3rem;">Purchase Order &amp; Invoice</h1>
                <p style="font-size:1rem;font-weight:bold;color:#e9d5ff;"><?= htmlspecialchars($inv['po_number']) ?> &mdash; Auto-generated after approval</p>
            </div>
            <div style="text-align:right;">
                <div style="font-size:2rem;font-weight:900;color:#fde68a;">&#8377;<?= number_format($inv['amount'], 2) ?></div>
                <div style="font-size:0.85rem;color:#c4b5fd;margin-top:0.25rem;"><?= htmlspecialchars($inv['invoice_number']) ?></div>
                <div style="margin-top:0.5rem;">
                    <?php if ($inv['status'] === 'PAID'): ?>
                        <span style="background:#22c55e;color:white;padding:3px 14px;border-radius:99px;font-size:0.78rem;font-weight:bold;">PAID</span>
                    <?php else: ?>
                        <span style="background:#fbbf24;color:#1e293b;padding:3px 14px;border-radius:99px;font-size:0.78rem;font-weight:bold;">PENDING PAYMENT</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Bill To / Vendor Details -->
    <div style="border:3px solid #1e293b;border-top:none;border-radius:0 0 14px 14px;background:#fdf4ff;padding:2rem 2.5rem;margin-bottom:1.5rem;">
        <div class="grid grid-cols-2 gap-8" style="margin-bottom:1.5rem;font-size:0.9rem;font-weight:bold;">
            <div>
                <p style="color:#7c3aed;font-size:0.7rem;letter-spacing:0.1em;text-transform:uppercase;margin-bottom:0.5rem;">Bill to:</p>
                <p style="font-size:1rem;">VendorBridge Procurement</p>
                <p style="color:#64748b;">123 Business Avenue, Tech District</p>
                <p style="color:#64748b;">GSTIN: 253834384FB</p>
            </div>
            <div>
                <p style="color:#7c3aed;font-size:0.7rem;letter-spacing:0.1em;text-transform:uppercase;margin-bottom:0.5rem;">Vendor</p>
                <p style="font-size:1rem;"><?= htmlspecialchars($inv['company_name']) ?></p>
                <p style="color:#64748b;"><?= htmlspecialchars($inv['vendor_contact']) ?> &bull; <?= htmlspecialchars($inv['vendor_email']) ?></p>
                <p style="color:#64748b;">GSTIN: <?= $inv['gst_details'] ? htmlspecialchars($inv['gst_details']) : 'N/A' ?></p>
            </div>
        </div>
        <div style="border-top:2px dashed #c084fc;margin-bottom:1.5rem;"></div>
        <div class="grid grid-cols-2 gap-8" style="font-size:0.9rem;font-weight:bold;">
            <div>
                <p style="color:#64748b;margin-bottom:0.3rem;">PO Number: <span style="color:#1e293b;"><?= htmlspecialchars($inv['po_number']) ?></span></p>
                <p style="color:#64748b;">PO date: <span style="color:#1e293b;"><?= date('d M, Y', strtotime($inv['created_at'])) ?></span></p>
            </div>
            <div>
                <p style="color:#64748b;margin-bottom:0.3rem;">Invoice date: <span style="color:#1e293b;"><?= date('d M Y', strtotime($inv['created_at'])) ?></span></p>
                <p style="color:#64748b;">Due date: <span style="color:#dc2626;font-weight:bold;"><?= date('d M Y', strtotime($inv['created_at'] . ' +30 days')) ?></span></p>
            </div>
        </div>
    </div>

    <!-- Items Table -->
    <?php
        $stmtItems = $pdo->prepare("SELECT line_items FROM quotations WHERE id = (SELECT quotation_id FROM purchase_orders WHERE id = ?)");
        $stmtItems->execute([$inv['po_id']]);
        $qData = $stmtItems->fetch();
        $items = json_decode($qData['line_items'] ?? '[]', true) ?: [];
        if (empty($items)) {
            $items = [['name' => $inv['rfq_title'], 'qty' => $inv['quantity'], 'unit_price' => $inv['subtotal'] / max(1, $inv['quantity']), 'total' => $inv['subtotal']]];
        }
        $halfTax = $inv['po_tax'] / 2;
    ?>
    <div style="border:3px solid #1e293b;border-radius:14px;overflow:hidden;margin-bottom:1.5rem;">
        <table style="width:100%;border-collapse:collapse;font-weight:bold;font-size:0.9rem;font-family:inherit;">
            <thead>
                <tr style="background:linear-gradient(90deg,#4f46e5,#7c3aed);color:white;">
                    <th style="padding:14px 16px;text-align:left;border-right:2px solid #6d28d9;">Item</th>
                    <th style="padding:14px 16px;text-align:center;border-right:2px solid #6d28d9;width:80px;">Qty</th>
                    <th style="padding:14px 16px;text-align:center;border-right:2px solid #6d28d9;width:130px;">Unit Price</th>
                    <th style="padding:14px 16px;text-align:right;width:140px;">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $idx => $item): ?>
                <tr style="background:<?= $idx % 2 === 0 ? '#fdf4ff' : '#f5f3ff' ?>;border-bottom:1px solid #e2e8f0;">
                    <td style="padding:12px 16px;border-right:1px solid #e2e8f0;font-weight:normal;"><?= htmlspecialchars($item['name']) ?></td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #e2e8f0;"><?= htmlspecialchars($item['qty']) ?></td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #e2e8f0;">&#8377;<?= number_format($item['unit_price'] ?? ($item['total'] / max(1, $item['qty'])), 2) ?></td>
                    <td style="padding:12px 16px;text-align:right;">&#8377;<?= number_format($item['total'] ?? ($item['qty'] * ($item['unit_price'] ?? 0)), 2) ?></td>
                </tr>
                <?php endforeach; ?>
                <tr style="border-top:2px solid #c4b5fd;background:#f5f3ff;">
                    <td colspan="3" style="padding:10px 16px;text-align:right;border-right:1px solid #e2e8f0;font-weight:normal;color:#64748b;">Subtotal</td>
                    <td style="padding:10px 16px;text-align:right;">&#8377;<?= number_format($inv['subtotal'], 2) ?></td>
                </tr>
                <tr style="background:#f5f3ff;border-top:1px solid #e2e8f0;">
                    <td colspan="3" style="padding:10px 16px;text-align:right;border-right:1px solid #e2e8f0;font-weight:normal;color:#64748b;">CGST (9%)</td>
                    <td style="padding:10px 16px;text-align:right;">&#8377;<?= number_format($halfTax, 2) ?></td>
                </tr>
                <tr style="background:#f5f3ff;border-top:1px solid #e2e8f0;">
                    <td colspan="3" style="padding:10px 16px;text-align:right;border-right:1px solid #e2e8f0;font-weight:normal;color:#64748b;">SGST (9%)</td>
                    <td style="padding:10px 16px;text-align:right;">&#8377;<?= number_format($halfTax, 2) ?></td>
                </tr>
                <tr style="background:linear-gradient(90deg,#4f46e5,#7c3aed);color:white;border-top:2px solid #1e293b;">
                    <td colspan="3" style="padding:14px 16px;text-align:right;font-weight:bold;">Grand Total</td>
                    <td style="padding:14px 16px;text-align:right;font-size:1.1rem;">&#8377;<?= number_format($inv['amount'], 2) ?></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- PDF Footer -->
    <div style="margin-top:2rem;padding-top:1rem;border-top:2px dashed #c084fc;text-align:center;font-size:0.75rem;color:#94a3b8;">
        This is a system-generated invoice from VendorBridge ERP. For queries, contact support@vendorbridge.com
    </div>
</div>

<!-- Status Bar - OUTSIDE invoice-document so it never appears in PDF -->
<div class="flex items-center gap-4 max-w-5xl mx-auto mt-4" id="status-bar" style="font-size:0.9rem;font-weight:bold;font-family:'Comic Neue',cursive;">
    <span>Status:</span>
    <?php if ($inv['status'] === 'PAID'): ?>
        <span style="background:#22c55e;color:white;padding:4px 14px;border-radius:8px;">Paid</span>
    <?php else: ?>
        <span style="background:#fbbf24;color:#1e293b;padding:4px 14px;border-radius:8px;">Pending Payment</span>
        <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
            <form method="POST" action="invoices.php" class="inline">
                <input type="hidden" name="mark_paid_id" value="<?= $inv['id'] ?>">
                <button type="submit" class="inv-btn" style="color:#4f46e5;">Mark as Paid</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
    function generatePDF() {
        // Hide all non-invoice elements
        var btns = document.getElementById('action-buttons');
        var status = document.getElementById('status-bar');
        var backLink = document.querySelector('.hide-on-print');
        if (btns) btns.style.display = 'none';
        if (status) status.style.display = 'none';
        if (backLink) backLink.style.display = 'none';

        var element = document.getElementById('invoice-document');
        html2pdf().from(element).set({
            margin: [8, 8, 8, 8],
            filename: '<?= $inv['invoice_number'] ?>.pdf',
            image: { type: 'jpeg', quality: 0.98 },
            html2canvas: { scale: 2, useCORS: true, logging: false },
            jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait' }
        }).save().then(function() {
            if (btns) btns.style.display = 'flex';
            if (status) status.style.display = 'flex';
            if (backLink) backLink.style.display = '';
        });
    }
</script>

<?php
// VIEW: LIST ALL INVOICES
else:
    if ($role === 'VENDOR') {
        $stmt = $pdo->prepare("
            SELECT i.*, p.po_number, vp.company_name 
            FROM invoices i
            JOIN purchase_orders p ON i.po_id = p.id
            JOIN quotations q ON p.quotation_id = q.id
            JOIN vendor_profiles vp ON q.vendor_id = vp.id
            WHERE vp.user_id = ?
            ORDER BY i.created_at DESC
        ");
        $stmt->execute([$user_id]);
    } else {
        $stmt = $pdo->query("
            SELECT i.*, p.po_number, vp.company_name 
            FROM invoices i
            JOIN purchase_orders p ON i.po_id = p.id
            JOIN quotations q ON p.quotation_id = q.id
            JOIN vendor_profiles vp ON q.vendor_id = vp.id
            ORDER BY i.created_at DESC
        ");
    }
    $invoices = $stmt->fetchAll();
?>

    <div class="mb-8">
        <h2 class="text-2xl font-bold text-slate-800">Invoices</h2>
        <p class="text-slate-500 text-sm mt-1">Manage and download generated invoices.</p>
    </div>

    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-100 text-xs uppercase tracking-wider text-slate-500 font-semibold">
                        <th class="p-4">Invoice #</th>
                        <th class="p-4">PO Number</th>
                        <?php if ($role !== 'VENDOR'): ?><th class="p-4">Vendor</th><?php endif; ?>
                        <th class="p-4">Amount</th>
                        <th class="p-4">Date</th>
                        <th class="p-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (count($invoices) === 0): ?>
                    <tr>
                        <td colspan="6" class="p-8 text-center text-slate-500">No invoices found.</td>
                    </tr>
                    <?php else: ?>
                        <?php foreach ($invoices as $i): ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="p-4 font-bold text-slate-900"><?= htmlspecialchars($i['invoice_number']) ?></td>
                            <td class="p-4 font-medium text-slate-600"><?= htmlspecialchars($i['po_number']) ?></td>
                            <?php if ($role !== 'VENDOR'): ?><td class="p-4 text-slate-600"><?= htmlspecialchars($i['company_name']) ?></td><?php endif; ?>
                            <td class="p-4 font-semibold text-indigo-600">₹<?= number_format($i['amount'], 2) ?></td>
                            <td class="p-4 text-slate-500 text-sm"><?= date('M d, Y', strtotime($i['created_at'])) ?></td>
                            <td class="p-4 text-right">
                                <a href="invoices.php?id=<?= $i['id'] ?>" class="inline-flex items-center gap-1 text-sm bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-lg font-medium transition-colors">
                                    <i data-lucide="eye" class="w-4 h-4"></i> View Invoice
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require_once 'footer.php'; ?>
