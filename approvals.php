<?php
require_once 'config.php';
require_once 'auth.php';

requireRole(['ADMIN', 'APPROVER']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['approval_id'])) {
    $action = $_POST['action'];
    $approval_id = $_POST['approval_id'];
    $remarks = $_POST['remarks'] ?? '';
    
    if (in_array($action, ['APPROVE', 'REJECT'])) {
        try {
            $pdo->beginTransaction();
            
            $status = $action === 'APPROVE' ? 'APPROVED' : 'REJECTED';
            
            // Update Approval record
            $stmt = $pdo->prepare("UPDATE approvals SET status = ?, remarks = ? WHERE id = ?");
            $stmt->execute([$status, $remarks, $approval_id]);
            
            // Fetch target info
            $stmt = $pdo->prepare("SELECT target_type, target_id FROM approvals WHERE id = ?");
            $stmt->execute([$approval_id]);
            $approval = $stmt->fetch();
            
            if ($approval && $approval['target_type'] === 'QUOTATION') {
                $quote_id = $approval['target_id'];
                
                // Update Quotation Status
                $stmt = $pdo->prepare("UPDATE quotations SET status = ? WHERE id = ?");
                $stmt->execute([$status, $quote_id]);
                
                // Close the RFQ since a quote was approved
                if ($status === 'APPROVED') {
                    $stmt = $pdo->prepare("SELECT rfq_id, price, subtotal, grand_total FROM quotations WHERE id = ?");
                    $stmt->execute([$quote_id]);
                    $quote = $stmt->fetch();
                    
                    $stmt = $pdo->prepare("UPDATE rfqs SET status = 'AWARDED' WHERE id = ?");
                    $stmt->execute([$quote['rfq_id']]);
                    
                    // Auto-Generate Purchase Order
                    $po_number = 'PO-' . date('Ymd') . '-' . rand(1000, 9999);
                    
                    if ($quote['grand_total'] > 0) {
                        $total = $quote['grand_total'];
                        $tax = $quote['grand_total'] - $quote['subtotal'];
                    } else {
                        $tax = $quote['price'] * 0.18; // 18% fallback GST
                        $total = $quote['price'] + $tax;
                    }
                    
                    $stmt = $pdo->prepare("INSERT IGNORE INTO purchase_orders (po_number, quotation_id, total, tax) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$po_number, $quote_id, $total, $tax]);

                    // Reject other pending L2 approvals for quotations under this same RFQ to prevent duplicate records
                    $stmt = $pdo->prepare("
                        UPDATE approvals a
                        JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
                        SET a.status = 'REJECTED', a.remarks = 'System: Another quotation was approved.'
                        WHERE q.rfq_id = ? AND a.id != ? AND a.status = 'PENDING'
                    ");
                    $stmt->execute([$quote['rfq_id'], $approval_id]);

                    // Reject other quotations for the same RFQ
                    $stmt = $pdo->prepare("
                        UPDATE quotations 
                        SET status = 'REJECTED' 
                        WHERE rfq_id = ? AND id != ? AND status = 'PENDING'
                    ");
                    $stmt->execute([$quote['rfq_id'], $quote_id]);
                }
            }
            
            $pdo->commit();
            header("Location: approvals.php?success=1");
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Approval failed: " . $e->getMessage();
        }
    }
}

require_once 'header.php';

// Fetch pending approvals
$stmt = $pdo->query("
    SELECT a.*, q.price, q.delivery_timeline, vp.company_name, r.title as rfq_title, 
           creator.name as rfq_creator_name, r.created_at as rfq_created_at,
           (SELECT COUNT(*) FROM purchase_orders WHERE quotation_id = a.target_id) as po_exists
    FROM approvals a
    JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
    JOIN vendor_profiles vp ON q.vendor_id = vp.id
    JOIN rfqs r ON q.rfq_id = r.id
    LEFT JOIN users creator ON r.created_by = creator.id
    WHERE a.status = 'PENDING' AND q.status = 'PENDING'
    ORDER BY a.created_at DESC
");
$approvals = $stmt->fetchAll();
?>

<div class="mb-8">
    <h2 class="text-3xl font-extrabold text-slate-800 tracking-tight">Approvals Workflow</h2>
    <p class="text-slate-500 font-semibold mt-1">Review and approve vendor quotations for active RFQs.</p>
</div>

<?php if (isset($error)): ?>
<div class="bg-rose-50 text-rose-700 p-4 rounded-xl mb-6 text-sm font-bold border border-rose-100 flex items-center gap-2">
    <i data-lucide="alert-circle" class="w-5 h-5 shrink-0"></i> <?= htmlspecialchars($error) ?>
</div>
<?php endif; ?>
<?php if (isset($_GET['success'])): ?>
<div class="bg-emerald-50 text-emerald-700 p-4 rounded-xl mb-6 text-sm font-bold border border-emerald-100 flex items-center gap-2">
    <i data-lucide="check-circle" class="w-5 h-5 shrink-0"></i> Approval processed successfully. Purchase Order generated automatically.
</div>
<?php endif; ?>

<div class="space-y-8 max-w-5xl mx-auto">
    <?php if (count($approvals) === 0): ?>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm p-12 text-center text-slate-500">
            <div class="w-16 h-16 bg-slate-50 border border-slate-100 rounded-full flex items-center justify-center mx-auto mb-4 text-slate-400">
                <i data-lucide="check" class="w-6 h-6"></i>
            </div>
            <p class="text-lg font-bold text-slate-700">No pending approvals</p>
            <p class="text-slate-400 text-sm mt-1">All procurement workflows are currently up to date.</p>
        </div>
    <?php else: ?>
        <?php foreach ($approvals as $a): ?>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-hidden p-6 lg:p-8 hover:shadow-md transition-all duration-300">
            
            <div class="border-b border-slate-100 pb-4 mb-6 flex flex-wrap justify-between items-start gap-4">
                <div>
                    <span class="inline-block text-[10px] font-extrabold bg-amber-50 text-amber-700 px-3 py-1 rounded-full uppercase tracking-wider">Awaiting L2 Approval</span>
                    <h3 class="text-xl font-extrabold text-slate-800 mt-2"><?= htmlspecialchars($a['rfq_title']) ?></h3>
                    <p class="text-slate-500 text-xs font-semibold mt-1 flex items-center gap-1">
                        <i data-lucide="user" class="w-3.5 h-3.5 text-slate-400"></i> Created by <?= htmlspecialchars($a['rfq_creator_name'] ?? 'Procurement Officer') ?>
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-xs text-slate-400 font-bold uppercase tracking-wider">Requested Total</p>
                    <p class="text-2xl font-black text-slate-800 mt-0.5">₹<?= number_format($a['price'], 0) ?></p>
                </div>
            </div>

            <!-- Stepper -->
            <div class="flex items-center justify-between mb-8 relative w-full px-2">
                <div class="absolute top-1/2 left-0 right-0 h-[2px] bg-slate-100 -z-10 -translate-y-1/2"></div>
                
                <div class="flex flex-col items-center bg-white px-2 z-10">
                    <div class="w-8 h-8 rounded-full bg-emerald-50 border border-emerald-500 text-emerald-600 flex items-center justify-center font-bold text-xs shadow-sm shadow-emerald-100">
                        <i data-lucide="check" class="w-4 h-4"></i>
                    </div>
                    <span class="text-[10px] font-bold text-slate-400 mt-1 uppercase tracking-wider">Submitted</span>
                </div>
                <div class="flex flex-col items-center bg-white px-2 z-10">
                    <div class="w-8 h-8 rounded-full bg-emerald-50 border border-emerald-500 text-emerald-600 flex items-center justify-center font-bold text-xs shadow-sm shadow-emerald-100">
                        <i data-lucide="check" class="w-4 h-4"></i>
                    </div>
                    <span class="text-[10px] font-bold text-slate-400 mt-1 uppercase tracking-wider">L1 Review</span>
                </div>
                <div class="flex flex-col items-center bg-white px-2 z-10">
                    <div class="w-8 h-8 rounded-full bg-indigo-50 border-2 border-indigo-600 text-indigo-600 flex items-center justify-center font-black text-xs shadow-sm shadow-indigo-100">
                        3
                    </div>
                    <span class="text-[10px] font-extrabold text-indigo-600 mt-1 uppercase tracking-wider">L2 Approval</span>
                </div>
                <div class="flex flex-col items-center bg-white px-2 z-10">
                    <div class="w-8 h-8 rounded-full bg-slate-50 border border-slate-200 text-slate-400 flex items-center justify-center font-bold text-xs">
                        4
                    </div>
                    <span class="text-[10px] font-bold text-slate-400 mt-1 uppercase tracking-wider">Generate PO</span>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-2 gap-8 mt-6">
                <!-- Left Column: Timeline & Remarks -->
                <div>
                    <h4 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
                        <i data-lucide="git-branch" class="w-4 h-4 text-indigo-500"></i> Approval Chain
                    </h4>
                    
                    <div class="space-y-4 mb-6">
                        <div class="flex items-start gap-4">
                            <div class="w-7 h-7 rounded-full border border-emerald-500 bg-emerald-50 flex items-center justify-center text-emerald-600 shrink-0 mt-0.5">
                                <i data-lucide="check" class="w-4 h-4"></i>
                            </div>
                            <div>
                                <p class="font-bold text-sm text-slate-800"><?= htmlspecialchars($a['rfq_creator_name'] ?? 'System') ?> <span class="font-semibold text-slate-400">(Procurement)</span></p>
                                <p class="text-[11px] text-slate-400 font-medium mt-0.5">Submitted on <?= date('M d, Y \a\t h:i A', strtotime($a['rfq_created_at'])) ?></p>
                            </div>
                        </div>
                        <div class="pl-3.5 border-l-2 border-dashed border-slate-200 h-4 my-1"></div>
                        <div class="flex items-start gap-4">
                            <div class="w-7 h-7 rounded-full border border-indigo-600 bg-indigo-50 flex items-center justify-center text-indigo-600 shrink-0 mt-0.5 shadow-sm shadow-indigo-100">
                                <i data-lucide="clock" class="w-3.5 h-3.5"></i>
                            </div>
                            <div>
                                <p class="font-bold text-sm text-slate-800"><?= htmlspecialchars($_SESSION['user_name'] ?? 'Approver') ?> <span class="font-semibold text-slate-400">(Finance/Admin)</span></p>
                                <p class="text-[11px] text-indigo-500 font-bold mt-0.5">Awaiting decision &bull; Assigned <?= date('M d, Y', strtotime($a['created_at'])) ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="border-t border-slate-100 pt-5">
                        <h4 class="font-bold text-xs uppercase tracking-wider mb-3 text-slate-400 flex items-center gap-1.5">
                            <i data-lucide="message-square" class="w-4 h-4 text-indigo-500"></i> Approval Remarks
                        </h4>
                        <form method="POST" action="approvals.php" id="approveForm-<?= $a['id'] ?>">
                            <input type="hidden" name="approval_id" value="<?= $a['id'] ?>">
                            <textarea name="remarks" class="w-full min-h-[100px] p-3 text-sm text-slate-700 bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none transition-all resize-none placeholder-slate-400" placeholder="Add comments, conditions, or reason for action...."></textarea>
                        </form>
                    </div>
                </div>

                <!-- Right Column: Quotation Summary -->
                <div class="flex flex-col justify-between">
                    <div>
                        <h4 class="font-bold text-xs uppercase tracking-wider mb-4 text-slate-400 flex items-center gap-1.5">
                            <i data-lucide="receipt" class="w-4 h-4 text-indigo-500"></i> Quotation Summary
                        </h4>
                        
                        <div class="bg-slate-50/50 border border-slate-100 rounded-2xl p-5 mb-6 text-sm font-semibold text-slate-700 space-y-3">
                            <div class="flex justify-between items-center py-1 border-b border-slate-100/50">
                                <span class="text-slate-400 font-semibold">Vendor Company</span>
                                <span class="text-slate-800 font-bold"><?= htmlspecialchars($a['company_name']) ?></span>
                            </div>
                            <div class="flex justify-between items-center py-1 border-b border-slate-100/50">
                                <span class="text-slate-400 font-semibold">Quoted price</span>
                                <span class="text-slate-800 font-bold">₹<?= number_format($a['price'], 2) ?></span>
                            </div>
                            <div class="flex justify-between items-center py-1 border-b border-slate-100/50">
                                <span class="text-slate-400 font-semibold">Delivery Timeline</span>
                                <span class="text-slate-800 font-bold"><?= htmlspecialchars($a['delivery_timeline']) ?></span>
                            </div>
                            <div class="flex justify-between items-center py-1">
                                <span class="text-slate-400 font-semibold">Vendor Rating</span>
                                <span class="text-emerald-600 font-bold flex items-center gap-1">
                                    <i data-lucide="star" class="w-3.5 h-3.5 fill-current"></i> 4.5 / 5
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex gap-4">
                        <?php if ($a['po_exists'] > 0): ?>
                            <button type="button" disabled class="flex-1 py-2.5 px-4 rounded-xl text-sm font-bold bg-emerald-100 text-emerald-800 border border-emerald-200 flex items-center justify-center gap-1.5 cursor-not-allowed">
                                <i data-lucide="check-circle-2" class="w-4 h-4"></i> Already Approved
                            </button>
                        <?php else: ?>
                            <button type="submit" form="approveForm-<?= $a['id'] ?>" name="action" value="APPROVE" class="flex-1 py-2.5 px-4 rounded-xl text-sm font-bold bg-indigo-600 hover:bg-indigo-700 text-white shadow-sm shadow-indigo-600/10 hover:shadow-indigo-600/20 transition-all text-center flex items-center justify-center gap-1.5 cursor-pointer">
                                <i data-lucide="check" class="w-4 h-4"></i> Approve
                            </button>
                            <button type="submit" form="approveForm-<?= $a['id'] ?>" name="action" value="REJECT" class="flex-1 py-2.5 px-4 rounded-xl text-sm font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-all text-center flex items-center justify-center gap-1.5 cursor-pointer">
                                <i data-lucide="x" class="w-4 h-4"></i> Reject
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
        </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Approval History / Timeline -->
<?php
// Fetch Approval History
$stmtHistory = $pdo->query("
    SELECT a.*, q.price, vp.company_name, r.title as rfq_title, u.name as approver_name
    FROM approvals a
    JOIN quotations q ON a.target_id = q.id AND a.target_type = 'QUOTATION'
    JOIN vendor_profiles vp ON q.vendor_id = vp.id
    JOIN rfqs r ON q.rfq_id = r.id
    JOIN users u ON a.approver_id = u.id
    WHERE a.status != 'PENDING'
    ORDER BY a.created_at DESC
    LIMIT 10
");
$history = $stmtHistory->fetchAll();
?>

<div class="mt-16 mb-8">
    <h2 class="text-2xl font-bold text-slate-800 tracking-tight flex items-center gap-2">
        <i data-lucide="history" class="w-6 h-6 text-slate-400"></i> Approval History & Timeline
    </h2>
    <p class="text-slate-500 text-sm mt-1">Review state transitions and audit logs of finalized decisions.</p>
</div>

<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden mb-12">
    <div class="p-6">
        <?php if (count($history) === 0): ?>
            <p class="text-slate-400 italic text-sm text-center py-4">No historical approvals found.</p>
        <?php else: ?>
            <div class="relative border-l border-slate-100 ml-4 space-y-8 my-2">
                <?php foreach ($history as $h): ?>
                <div class="relative ml-8">
                    <?php if ($h['status'] === 'APPROVED'): ?>
                        <span class="absolute flex items-center justify-center w-8 h-8 rounded-full -left-12 top-0 ring-4 ring-white bg-emerald-50 text-emerald-600 border border-emerald-200">
                            <i data-lucide="check" class="w-4 h-4"></i>
                        </span>
                    <?php else: ?>
                        <span class="absolute flex items-center justify-center w-8 h-8 rounded-full -left-12 top-0 ring-4 ring-white bg-rose-50 text-rose-600 border border-rose-200">
                            <i data-lucide="x" class="w-4 h-4"></i>
                        </span>
                    <?php endif; ?>
                    
                    <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-2">
                        <h3 class="flex flex-wrap items-center text-base font-bold text-slate-850">
                            <?= htmlspecialchars($h['rfq_title']) ?> &bull; <?= htmlspecialchars($h['company_name']) ?>
                            <span class="ml-3 text-[10px] font-extrabold px-2.5 py-0.5 rounded-full uppercase tracking-wider <?= $h['status'] === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' ?>">
                                <?= $h['status'] ?>
                            </span>
                        </h3>
                        <time class="block text-xs font-semibold text-slate-400">
                            <?= date('M d, Y \a\t h:i A', strtotime($h['created_at'])) ?>
                        </time>
                    </div>
                    <p class="text-xs font-bold text-slate-400 mt-1 uppercase tracking-wider">Reviewed by: <span class="text-slate-600 font-bold"><?= htmlspecialchars($h['approver_name']) ?></span></p>
                    <div class="bg-slate-50 p-4 rounded-xl border border-slate-100/50 text-sm text-slate-600 mt-3 font-semibold">
                        <span class="text-xs text-slate-400 font-extrabold uppercase tracking-wide block mb-1">Remarks</span>
                        <?= htmlspecialchars($h['remarks'] ?: 'No remarks provided.') ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        if (typeof lucide !== 'undefined') {
            lucide.createIcons();
        }
    });
</script>

<?php require_once 'footer.php'; ?>
