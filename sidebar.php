<?php
// sidebar.php
$currentPage = basename($_SERVER['PHP_SELF']);
$role = $_SESSION['user_role'] ?? '';
?>
<style>
    /* Hide scrollbar for Chrome, Safari and Opera */
    .no-scrollbar::-webkit-scrollbar {
        display: none;
    }
    /* Hide scrollbar for IE, Edge and Firefox */
    .no-scrollbar {
        -ms-overflow-style: none;  /* IE and Edge */
        scrollbar-width: none;  /* Firefox */
    }
</style>
<aside id="sidebar" class="absolute z-20 flex h-screen w-64 flex-col overflow-y-hidden bg-slate-900 text-slate-300 transition-transform duration-300 lg:static lg:translate-x-0 -translate-x-full">
    <div class="flex h-16 items-center justify-center border-b border-slate-800">
        <div class="flex items-center gap-2 text-white font-bold text-xl tracking-tight">
            <i data-lucide="boxes" class="text-indigo-400"></i>
            VendorBridge
        </div>
    </div>

    <div class="flex flex-col overflow-y-auto no-scrollbar duration-300 ease-linear flex-1 py-4 px-3 space-y-2.5">
        
        <a href="dashboard.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'dashboard.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="layout-dashboard" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'dashboard.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Dashboard
        </a>

        <?php if ($role === 'ADMIN'): ?>
        <a href="users.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'users.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="users-cog" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'users.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Manage Users
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
        <a href="vendors.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'vendors.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="building-2" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'vendors.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Vendors
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER', 'VENDOR', 'APPROVER'])): ?>
        <a href="rfqs.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'rfqs.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="file-text" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'rfqs.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> RFQs
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER', 'VENDOR', 'APPROVER'])): ?>
        <a href="quotations.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'quotations.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="receipt" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'quotations.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Quotations
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'APPROVER'])): ?>
        <a href="approvals.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'approvals.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="check-square" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'approvals.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Approvals
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER', 'VENDOR'])): ?>
        <a href="po.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'po.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="shopping-cart" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'po.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Purchase Orders
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER', 'VENDOR'])): ?>
        <a href="invoices.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'invoices.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="file-spreadsheet" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'invoices.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Invoices
        </a>
        <?php endif; ?>

        <?php if (in_array($role, ['ADMIN', 'OFFICER'])): ?>
        <a href="reports.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'reports.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="bar-chart-2" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'reports.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Reports & Analytics
        </a>
        <a href="logs.php" class="group flex items-center gap-3 rounded-lg px-3 py-3 font-medium transition-all <?= $currentPage == 'logs.php' ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/10' : 'hover:bg-slate-800 hover:text-white text-slate-400' ?>">
            <i data-lucide="activity" class="h-5 w-5 shrink-0 transition-colors <?= $currentPage == 'logs.php' ? 'text-white' : 'text-slate-400 group-hover:text-white' ?>"></i> Activity Logs
        </a>
        <?php endif; ?>

    </div>

    <div class="p-4 border-t border-slate-800">
        <a href="logout.php" class="flex items-center gap-3 rounded-lg px-3 py-2.5 font-medium text-red-400 hover:bg-slate-800 hover:text-red-300">
            <i data-lucide="log-out" class="h-5 w-5"></i> Logout
        </a>
    </div>
</aside>

<!-- Mobile Overlay -->
<div id="mobile-overlay" class="fixed inset-0 bg-slate-900/50 z-10 hidden lg:hidden"></div>

<script>
    // Initialize Lucide Icons
    if (typeof lucide !== 'undefined') {
        lucide.createIcons();
    }

    // Mobile Sidebar Toggle
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('mobile-overlay');
    const menuBtn = document.getElementById('mobile-menu-btn');

    if(menuBtn) {
        menuBtn.addEventListener('click', () => {
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        });
    }

    if(overlay) {
        overlay.addEventListener('click', () => {
            sidebar.classList.add('-translate-x-full');
            overlay.classList.add('hidden');
        });
    }
</script>
