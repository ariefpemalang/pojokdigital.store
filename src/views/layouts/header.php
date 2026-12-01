<?php
$siteName    = setting($pdo, 'site_name', 'Pojok Digital');
$siteTagline = setting($pdo, 'site_tagline', 'Aset Digital Siap Pakai');
$waNumber    = normalize_whatsapp(setting($pdo, 'whatsapp_number', '6281234567890'));
$pageTitle   = isset($pageTitle) ? ($pageTitle . ' — ' . $siteName) : ($siteName . ' — ' . $siteTagline);
$metaDesc    = $metaDesc ?? $siteTagline;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($metaDesc) ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/assets/css/custom.css">
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen flex flex-col">

<!-- Navbar -->
<header class="sticky top-0 z-40 bg-white/90 backdrop-blur-md border-b border-slate-200/80">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
        <a href="/" class="flex items-center gap-2.5 flex-shrink-0 group">
            <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-indigo-600 to-violet-600 text-white flex items-center justify-center font-extrabold text-lg shadow-sm group-hover:scale-105 transition-transform">
                P
            </div>
            <div>
                <span class="font-extrabold text-lg tracking-tight text-slate-900 block leading-none"><?= e($siteName) ?></span>
                <span class="text-[11px] text-slate-500 font-medium hidden sm:block mt-0.5">Toko Aset Digital Instan</span>
            </div>
        </a>

        <!-- Search Desktop -->
        <form action="/" method="GET" class="hidden md:flex flex-1 max-w-md relative">
            <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>"
                   placeholder="Cari template Canva, PPT, AI tool, e-book..."
                   class="w-full pl-10 pr-4 py-2 text-sm bg-slate-100 border border-transparent focus:bg-white focus:border-indigo-500 rounded-xl outline-none transition">
            <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
        </form>

        <nav class="flex items-center gap-2 sm:gap-3">
            <a href="/#katalog" class="hidden lg:inline-flex text-sm font-semibold text-slate-600 hover:text-indigo-600 px-3 py-2 rounded-lg transition">
                Katalog
            </a>
            <a href="/cek-pesanan" class="text-sm font-semibold text-slate-600 hover:text-indigo-600 px-2.5 py-2 rounded-lg transition">
                Cek Pesanan
            </a>
            <button type="button" onclick="openCartDrawer()" class="relative inline-flex items-center gap-2 bg-slate-900 hover:bg-indigo-600 text-white text-sm font-semibold px-3.5 py-2 rounded-xl transition shadow-sm">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
                <span class="hidden sm:inline">Keranjang</span>
                <span data-cart-count class="hidden bg-amber-400 text-slate-950 text-[11px] font-extrabold px-1.5 py-0.5 rounded-full leading-none">0</span>
            </button>
        </nav>
    </div>
</header>

<!-- Slide-over Cart Drawer -->
<div id="cart-drawer" class="hidden fixed inset-0 z-50">
    <div onclick="closeCartDrawer()" class="fixed inset-0 bg-slate-900/50 backdrop-blur-sm"></div>
    <div class="fixed inset-y-0 right-0 w-full max-w-md bg-white shadow-2xl flex flex-col drawer-animate">
        <div class="px-5 py-4 border-b border-slate-200 flex items-center justify-between">
            <h3 class="text-lg font-bold text-slate-900 flex items-center gap-2">
                Keranjang Belanja
            </h3>
            <button type="button" onclick="closeCartDrawer()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div id="cart-items-container" class="flex-1 overflow-y-auto p-5 space-y-3"></div>
        <div class="p-5 border-t border-slate-200 bg-slate-50 space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium text-slate-600">Subtotal</span>
                <span id="cart-subtotal" class="text-lg font-extrabold text-slate-900">Rp 0</span>
            </div>
            <a id="cart-checkout-btn" href="/checkout" class="block w-full text-center bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-4 rounded-xl shadow-sm transition">
                Lanjut ke Pembayaran →
            </a>
            <p class="text-[11px] text-center text-slate-500">⚡ Link download & akses langsung aktif setelah pembayaran.</p>
        </div>
    </div>
</div>

<?php if ($flash = get_flash()): ?>
    <div class="max-w-7xl mx-auto w-full px-4 sm:px-6 lg:px-8 mt-4">
        <div class="p-4 rounded-xl border text-sm font-medium <?= $flash['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>">
            <?= e($flash['message']) ?>
        </div>
    </div>
<?php endif; ?>

<main class="flex-1">
