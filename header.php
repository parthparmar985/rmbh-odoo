<?php
// header.php
require_once 'auth.php';
requireLogin();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VendorBridge ERP</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Lucide Icons -->
    <script src="https://unpkg.com/lucide@latest"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
</head>
<body class="bg-slate-50 text-slate-800">
    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar Inclusion -->
        <?php include 'sidebar.php'; ?>

        <!-- Main Content Wrapper -->
        <div class="relative flex flex-col flex-1 overflow-y-auto overflow-x-hidden">
            <!-- Topbar -->
            <header class="sticky top-0 z-30 flex h-16 w-full items-center justify-between bg-white/80 px-6 backdrop-blur-md border-b border-slate-200">
                <div class="flex items-center gap-4">
                    <button id="mobile-menu-btn" class="lg:hidden text-slate-500 hover:text-indigo-600 transition-colors">
                        <i data-lucide="menu"></i>
                    </button>
                    <!-- Small mobile logo -->
                    <h1 class="text-xl font-bold text-slate-800 lg:hidden">VendorBridge</h1>
                </div>
                <div class="flex items-center gap-5">
                    <div class="text-right hidden sm:block">
                        <p class="text-sm font-semibold text-slate-900"><?= htmlspecialchars($_SESSION['user_name']) ?></p>
                        <p class="text-[11px] font-bold text-slate-500 uppercase tracking-wider"><?= htmlspecialchars($_SESSION['user_role']) ?></p>
                    </div>
                    <?php if (!empty($_SESSION['profile_photo'])): ?>
                        <img src="<?= htmlspecialchars($_SESSION['profile_photo']) ?>" alt="Profile Photo" class="h-10 w-10 rounded-full object-cover shadow-sm border border-slate-200">
                    <?php else: ?>
                        <div class="h-10 w-10 rounded-full bg-gradient-to-tr from-indigo-600 to-blue-500 text-white flex items-center justify-center font-bold shadow-md shadow-indigo-200">
                            <?= strtoupper(substr($_SESSION['user_name'], 0, 1)) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </header>
            
            <!-- Page Content Starts Here -->
            <main class="w-full max-w-7xl mx-auto p-6 lg:p-8">
