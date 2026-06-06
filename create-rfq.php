<?php
require_once 'config.php';
require_once 'header.php';

requireRole(['ADMIN', 'OFFICER']);

// Fetch all registered vendors for assignment
$stmtVendors = $pdo->query("SELECT id, company_name, status FROM vendor_profiles");
$allVendors = $stmtVendors->fetchAll();

$edit_id = $_GET['edit_id'] ?? null;
$rfq = null;
$assigned = [];
$items = [['name'=>'', 'qty'=>'', 'unit'=>'']];

if ($edit_id) {
    $stmt = $pdo->prepare("SELECT * FROM rfqs WHERE id = ?");
    $stmt->execute([$edit_id]);
    $rfq = $stmt->fetch();
    if ($rfq) {
        $decoded = json_decode($rfq['line_items'], true);
        if ($decoded && count($decoded) > 0) {
            $items = $decoded;
        }
        $stmtV = $pdo->prepare("SELECT vendor_id FROM rfq_vendors WHERE rfq_id = ?");
        $stmtV->execute([$edit_id]);
        $assigned = $stmtV->fetchAll(PDO::FETCH_COLUMN);
    }
}
?>
<!-- Injecting Custom Font and Styles just for this RFQ form content -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Comic+Neue:ital,wght@0,300;0,400;0,700;1,400&display=swap');
    
    .rfq-wireframe-container {
        font-family: 'Comic Neue', 'Comic Sans MS', cursive, sans-serif; 
        color: #0f172a;
    }
    
    .wf-border {
        border: 3px solid #0f172a;
        border-radius: 12px;
        background: white;
    }
    
    .wf-input {
        border: 2px solid #0f172a;
        border-radius: 8px;
        padding: 0.5rem 1rem;
        outline: none;
        width: 100%;
        font-weight: bold;
    }
    .wf-input:focus {
        background-color: #f8fafc;
    }
    
    .wf-btn {
        border: 2px solid #0f172a;
        border-radius: 8px;
        padding: 0.5rem 1rem;
        background: white;
        cursor: pointer;
        display: inline-block;
        font-weight: bold;
        transition: all 0.2s;
    }
    .wf-btn:hover {
        background-color: #f1f5f9;
        transform: translateY(-1px);
        box-shadow: 2px 2px 0px 0px rgba(15,23,42,1);
    }
</style>

<div class="rfq-wireframe-container max-w-5xl mx-auto pb-12">
    
    <div class="mb-10 flex justify-between items-start">
        <div>
            <h1 class="text-4xl font-bold mb-2"><?= $edit_id ? "Edit RFQ's" : "Create RFQ's" ?></h1>
            <p class="text-xl font-bold"><?= $edit_id ? "modify request for quotation" : "new request for quotation" ?></p>
        </div>
        <a href="rfqs.php" class="wf-btn text-sm">Back</a>
    </div>
    
    <!-- Stepper -->
    <div class="flex items-center justify-center mb-12 relative w-full max-w-2xl mx-auto">
        <div class="absolute inset-0 flex items-center justify-center z-0 px-4">
            <div class="w-full border-b-[3px] border-slate-900"></div>
        </div>
        <div class="flex justify-between w-full relative z-10">
            <div class="w-12 h-12 rounded-full bg-[#bae6fd] border-[3px] border-slate-900 flex items-center justify-center font-bold text-xl">1</div>
            <div class="w-12 h-12 rounded-full bg-white border-[3px] border-slate-900 flex items-center justify-center font-bold text-xl">2</div>
            <div class="w-12 h-12 rounded-full bg-white border-[3px] border-slate-900 flex items-center justify-center font-bold text-xl">3</div>
        </div>
    </div>
    
    <form action="process_rfq.php" method="POST" enctype="multipart/form-data" id="rfqForm">
        <?php if ($edit_id): ?>
        <input type="hidden" name="edit_id" value="<?= $edit_id ?>">
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16 mb-8">
            
            <!-- Left Side -->
            <div class="space-y-6">
                <div>
                    <label class="block mb-2 font-bold text-base">RFQ's title*</label>
                    <input type="text" name="title" required class="wf-input" placeholder="e.g. Office Furniture procurement Q2" value="<?= htmlspecialchars($rfq['title'] ?? '') ?>">
                </div>
                
                <div>
                    <label class="block mb-2 font-bold text-base">Category</label>
                    <input type="text" name="category" class="wf-input" placeholder="e.g. Furniture" value="<?= htmlspecialchars($rfq['category'] ?? '') ?>">
                </div>
                
                <div>
                    <label class="block mb-2 font-bold text-base">Deadline*</label>
                    <input type="datetime-local" name="deadline" required class="wf-input" value="<?= $rfq ? date('Y-m-d\TH:i', strtotime($rfq['deadline'])) : '' ?>">
                </div>
                
                <div>
                    <label class="block mb-2 font-bold text-base">Description</label>
                    <textarea name="description" rows="4" class="wf-input" placeholder="Brief details about the requirement"><?= htmlspecialchars($rfq['description'] ?? '') ?></textarea>
                </div>
            </div>
            
            <!-- Right Side -->
            <div class="space-y-8">
                
                <!-- Line Items (Dynamic) -->
                <div>
                    <label class="block mb-2 font-bold text-base">Line items</label>
                    <div class="wf-border overflow-hidden mb-3">
                        <table class="w-full text-left text-sm font-bold">
                            <thead>
                                <tr class="border-b-[3px] border-slate-900 bg-slate-50">
                                    <th class="py-3 px-4">Item Name</th>
                                    <th class="py-3 px-4 w-24">Qty</th>
                                    <th class="py-3 px-4 w-24">Unit</th>
                                    <th class="py-3 px-4 w-12 text-center"></th>
                                </tr>
                            </thead>
                            <tbody id="line-items-body">
                                <?php foreach ($items as $idx => $item): ?>
                                <tr class="line-item-row">
                                    <td class="p-2 border-b border-slate-200">
                                        <input type="text" name="items[<?= $idx ?>][name]" required class="w-full bg-transparent outline-none p-1 placeholder:text-slate-300" placeholder="e.g. Ergonomic chair" value="<?= htmlspecialchars($item['name']) ?>">
                                    </td>
                                    <td class="p-2 border-b border-slate-200 border-l border-slate-200">
                                        <input type="number" name="items[<?= $idx ?>][qty]" min="1" required class="w-full bg-transparent outline-none p-1 text-center" placeholder="1" value="<?= htmlspecialchars($item['qty']) ?>">
                                    </td>
                                    <td class="p-2 border-b border-slate-200 border-l border-slate-200">
                                        <input type="text" name="items[<?= $idx ?>][unit]" required class="w-full bg-transparent outline-none p-1 text-center uppercase" placeholder="NOS" value="<?= htmlspecialchars($item['unit']) ?>">
                                    </td>
                                    <td class="p-2 border-b border-slate-200 border-l border-slate-200 text-center">
                                        <button type="button" class="text-red-500 hover:text-red-700 remove-item <?= count($items) === 1 ? 'hidden' : '' ?>"><i data-lucide="x" class="w-4 h-4 mx-auto"></i></button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" id="add-item-btn" class="wf-btn text-sm">+ add line item</button>
                </div>
                
                <!-- Assign Vendors (Dynamic) -->
                <div>
                    <label class="block mb-2 font-bold text-base uppercase tracking-wide">ASSIGN VENDORS</label>
                    <div class="wf-border p-3 mb-3 bg-slate-50 min-h-[100px] max-h-[200px] overflow-y-auto">
                        <?php if(empty($allVendors)): ?>
                            <p class="text-sm font-bold text-slate-400 p-2 text-center">No vendors registered yet.</p>
                        <?php else: ?>
                            <?php foreach($allVendors as $v): ?>
                            <label class="flex justify-between items-center text-sm font-bold p-2 hover:bg-white rounded cursor-pointer border border-transparent hover:border-slate-900 transition-colors">
                                <span class="flex items-center gap-3">
                                    <input type="checkbox" name="assigned_vendors[]" value="<?= $v['id'] ?>" <?= in_array($v['id'], $assigned) ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-900 text-slate-900 focus:ring-slate-900">
                                    <span class="flex items-center gap-2">
                                        <?= htmlspecialchars($v['company_name']) ?>
                                        <?php if ($v['status'] !== 'APPROVED'): ?>
                                            <span class="text-[9px] font-extrabold px-1.5 py-0.5 rounded <?= $v['status'] === 'PENDING' ? 'bg-amber-100 text-amber-700 border border-amber-200' : 'bg-rose-100 text-rose-700 border border-rose-200' ?>">
                                                <?= $v['status'] ?>
                                            </span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                            </label>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
            </div>
        </div>
        
        <!-- Divider -->
        <div class="w-full border-b-[3px] border-slate-900 mb-10 mt-6 relative"></div>
        
        <!-- Bottom section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 lg:gap-16">
            <div class="space-y-4 pt-2">
                <button type="submit" name="status" value="OPEN" class="wf-btn block w-full lg:w-64 text-center text-base bg-[#bae6fd]"><?= $edit_id ? 'Update & Send to Vendors' : 'Save & Send to Vendors' ?></button>
                <button type="submit" name="status" value="DRAFT" class="wf-btn block w-full lg:w-64 text-center text-base">Save as Draft</button>
            </div>
            
            <div>
                <label class="block mb-2 font-bold text-base">Attachments</label>
                <div class="wf-border p-10 text-center text-base font-bold relative group hover:bg-slate-50 transition-colors cursor-pointer">
                    <input type="file" name="attachment" class="absolute inset-0 w-full h-full opacity-0 cursor-pointer z-10">
                    <div class="flex flex-col items-center justify-center gap-2">
                        <i data-lucide="upload-cloud" class="w-8 h-8 group-hover:-translate-y-1 transition-transform"></i>
                        <span id="file-name">Drag & drop files or click to upload</span>
                        <?php if ($edit_id && $rfq['attachment']): ?>
                            <span class="text-xs text-indigo-600 block mt-2">Current: <?= basename($rfq['attachment']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        let itemIndex = <?= count($items) ?>;
        const tbody = document.getElementById('line-items-body');
        const addBtn = document.getElementById('add-item-btn');
        const fileInput = document.querySelector('input[type="file"]');
        const fileNameDisplay = document.getElementById('file-name');

        // Dynamic Line Items
        addBtn.addEventListener('click', () => {
            const tr = document.createElement('tr');
            tr.className = 'line-item-row';
            tr.innerHTML = `
                <td class="p-2 border-b border-slate-200">
                    <input type="text" name="items[${itemIndex}][name]" required class="w-full bg-transparent outline-none p-1" placeholder="Item description">
                </td>
                <td class="p-2 border-b border-slate-200 border-l border-slate-200">
                    <input type="number" name="items[${itemIndex}][qty]" min="1" required class="w-full bg-transparent outline-none p-1 text-center" placeholder="1">
                </td>
                <td class="p-2 border-b border-slate-200 border-l border-slate-200">
                    <input type="text" name="items[${itemIndex}][unit]" required class="w-full bg-transparent outline-none p-1 text-center uppercase" placeholder="NOS">
                </td>
                <td class="p-2 border-b border-slate-200 border-l border-slate-200 text-center">
                    <button type="button" class="text-red-500 hover:text-red-700 remove-item"><i data-lucide="x" class="w-4 h-4 mx-auto"></i></button>
                </td>
            `;
            tbody.appendChild(tr);
            lucide.createIcons();
            updateRemoveButtons();
            itemIndex++;
        });

        tbody.addEventListener('click', (e) => {
            if (e.target.closest('.remove-item')) {
                e.target.closest('tr').remove();
                updateRemoveButtons();
            }
        });

        function updateRemoveButtons() {
            const rows = tbody.querySelectorAll('tr');
            const btns = tbody.querySelectorAll('.remove-item');
            if (rows.length === 1) {
                btns[0].classList.add('hidden');
            } else {
                btns.forEach(btn => btn.classList.remove('hidden'));
            }
        }
        
        // File input display
        fileInput.addEventListener('change', function() {
            if (this.files && this.files.length > 0) {
                fileNameDisplay.textContent = this.files[0].name;
            } else {
                fileNameDisplay.textContent = "Drag & drop files or click to upload";
            }
        });
    });
</script>

<?php require_once 'footer.php'; ?>
