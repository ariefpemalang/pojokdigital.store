<?php
require_admin();
$siteName = setting($pdo, 'site_name', 'Pojok Digital');
$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/admin';
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending'")->fetchColumn();

$navItems = [
    ['/admin', '📊', 'Dashboard'],
    ['/admin/orders', '🧾', 'Pesanan' . ($pendingCount > 0 ? " ($pendingCount)" : '')],
    ['/admin/products', '📦', 'Produk Digital'],
    ['/admin/categories', '🏷️', 'Kategori'],
    ['/admin/coupons', '🎟️', 'Kupon Diskon'],
    ['/admin/settings', '⚙️', 'Pengaturan & Bayar'],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($adminTitle ?? 'Admin Panel') ?> — <?= e($siteName) ?></title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <style>body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }</style>
</head>
<body class="bg-slate-100 text-slate-900 min-h-screen flex flex-col lg:flex-row">

<!-- Sidebar -->
<aside class="w-full lg:w-64 bg-slate-900 text-slate-200 flex-shrink-0 flex flex-col">
    <div class="px-5 py-4 border-b border-slate-800 flex items-center justify-between">
        <a href="/admin" class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-lg bg-indigo-500 text-white font-extrabold flex items-center justify-center">P</div>
            <div>
                <span class="font-bold text-white text-sm block leading-none"><?= e($siteName) ?></span>
                <span class="text-[11px] text-slate-400">Admin Panel</span>
            </div>
        </a>
        <a href="/" target="_blank" class="text-xs bg-slate-800 hover:bg-slate-700 text-slate-200 px-2.5 py-1.5 rounded-lg">Toko ↗</a>
    </div>

    <nav class="p-3 flex lg:flex-col gap-1 overflow-x-auto flex-1">
        <?php foreach ($navItems as [$url, $icon, $label]):
            $active = ($url === '/admin' && $currentPath === '/admin') || ($url !== '/admin' && str_starts_with($currentPath, $url));
        ?>
            <a href="<?= e($url) ?>"
               class="flex-shrink-0 flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition <?= $active ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' ?>">
                <span><?= $icon ?></span>
                <span><?= e($label) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="p-4 border-t border-slate-800 hidden lg:flex items-center justify-between text-xs">
        <span class="text-slate-400">Halo, <strong class="text-white"><?= e($_SESSION['admin_username'] ?? 'Admin') ?></strong></span>
        <a href="/admin/logout" class="text-rose-400 hover:text-rose-300 font-semibold">Keluar</a>
    </div>
</aside>

<!-- Main Content -->
<div class="flex-1 flex flex-col min-w-0">
    <header class="bg-white border-b border-slate-200 px-5 sm:px-8 py-4 flex items-center justify-between">
        <h1 class="text-lg sm:text-xl font-extrabold text-slate-900"><?= e($adminTitle ?? 'Dashboard') ?></h1>
        <div class="flex items-center gap-3">
            <a href="/" target="_blank" class="text-xs sm:text-sm font-semibold text-indigo-600 hover:underline">Lihat Etalase Toko ↗</a>
            <a href="/admin/logout" class="lg:hidden text-xs font-semibold text-rose-600">Keluar</a>
        </div>
    </header>

    <div class="p-5 sm:p-8 flex-1 space-y-6">
        <?php if ($flash = get_flash()): ?>
            <div class="p-4 rounded-xl border text-sm font-medium <?= $flash['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>
