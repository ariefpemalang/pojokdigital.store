<?php
$pageTitle = setting($pdo, 'site_name', 'Pojok Digital') . ' — ' . setting($pdo, 'site_tagline', 'Toko Produk Digital');
require ROOT_PATH . '/src/views/layouts/header.php';

$categories = $pdo->query("SELECT * FROM categories ORDER BY sort_order ASC, id ASC")->fetchAll();

$activeCat = trim((string)($_GET['kategori'] ?? ''));
$searchQ   = trim((string)($_GET['q'] ?? ''));
$sortBy    = trim((string)($_GET['urutkan'] ?? 'featured'));

$sql = "SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.is_active = 1";
$params = [];

if ($activeCat !== '') {
    $sql .= " AND c.slug = ?";
    $params[] = $activeCat;
}
if ($searchQ !== '') {
    $sql .= " AND (p.title LIKE ? OR p.short_desc LIKE ? OR c.name LIKE ?)";
    $like = '%' . $searchQ . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

$sql .= match ($sortBy) {
    'terlaris' => " ORDER BY p.sales_count DESC, p.id DESC",
    'termurah' => " ORDER BY p.price ASC, p.id DESC",
    'terbaru'  => " ORDER BY p.id DESC",
    default    => " ORDER BY p.is_featured DESC, p.sales_count DESC, p.id DESC",
};

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$products = $stmt->fetchAll();

// Find featured bundle / VIP product for highlight banner
$vipProduct = $pdo->query(
    "SELECT p.*, c.name AS category_name
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.is_featured = 1
     ORDER BY p.price DESC LIMIT 1"
)->fetch();
?>

<!-- Hero Section -->
<section class="relative overflow-hidden bg-gradient-to-b from-indigo-950 via-slate-900 to-slate-900 text-white">
    <div class="absolute inset-0 opacity-20 bg-[radial-gradient(#6366f1_1px,transparent_1px)] [background-size:20px_20px]"></div>
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14 sm:py-20 relative z-10">
        <div class="max-w-3xl mx-auto text-center">
            <span class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-full text-xs font-bold bg-indigo-500/20 text-indigo-200 border border-indigo-400/30 mb-5">
                <?= e(setting($pdo, 'hero_badge', '⚡ Akses Instan 24 Jam • Sekali Bayar Akses Selamanya')) ?>
            </span>
            <h1 class="text-3xl sm:text-5xl font-extrabold tracking-tight leading-tight">
                <?= e(setting($pdo, 'hero_title', 'Kerja Lebih Cepat dengan Aset Digital Siap Pakai')) ?>
            </h1>
            <p class="mt-4 text-base sm:text-lg text-slate-300 leading-relaxed">
                <?= e(setting($pdo, 'hero_subtitle')) ?>
            </p>

            <!-- Mobile search -->
            <form action="/" method="GET" class="mt-7 md:hidden relative max-w-md mx-auto">
                <input type="text" name="q" value="<?= e($searchQ) ?>"
                       placeholder="Cari template, AI tool, e-book..."
                       class="w-full pl-10 pr-4 py-3 text-sm text-slate-900 bg-white rounded-xl outline-none shadow-lg">
                <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </form>

            <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                <a href="#katalog" class="bg-indigo-500 hover:bg-indigo-400 text-white font-bold px-6 py-3 rounded-xl shadow-lg shadow-indigo-500/25 transition">
                    Jelajahi Katalog Produk ↓
                </a>
                <?php if ($vipProduct): ?>
                    <a href="/product/<?= e($vipProduct['slug']) ?>" class="bg-white/10 hover:bg-white/20 border border-white/20 text-white font-semibold px-6 py-3 rounded-xl transition">
                        💎 Lihat Paket Hemat / VIP
                    </a>
                <?php endif; ?>
            </div>

            <div class="mt-9 grid grid-cols-3 gap-3 max-w-xl mx-auto text-xs sm:text-sm text-slate-300 border-t border-white/10 pt-6">
                <div><span class="block font-bold text-white text-base">⚡ Instan</span>Akses langsung setelah lunas</div>
                <div><span class="block font-bold text-white text-base">💳 QRIS / VA</span>Pembayaran lokal mudah</div>
                <div><span class="block font-bold text-white text-base">♾️ Selamanya</span>Tanpa biaya bulanan</div>
            </div>
        </div>
    </div>
</section>

<!-- Catalog Section -->
<section id="katalog" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12">
    <!-- Filter & Sort Bar -->
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 mb-7">
        <div class="flex items-center gap-2 overflow-x-auto no-scrollbar pb-1">
            <a href="/#katalog"
               class="flex-shrink-0 px-4 py-2 rounded-xl text-sm font-semibold border transition <?= $activeCat === '' ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300' ?>">
                ✨ Semua Produk
            </a>
            <?php foreach ($categories as $cat): ?>
                <a href="/?kategori=<?= urlencode($cat['slug']) ?>#katalog"
                   class="flex-shrink-0 px-4 py-2 rounded-xl text-sm font-semibold border transition <?= $activeCat === $cat['slug'] ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-white text-slate-700 border-slate-200 hover:border-indigo-300' ?>">
                    <?= e($cat['icon']) ?> <?= e($cat['name']) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="/#katalog" class="flex items-center gap-2 flex-shrink-0">
            <?php if ($activeCat !== ''): ?>
                <input type="hidden" name="kategori" value="<?= e($activeCat) ?>">
            <?php endif; ?>
            <?php if ($searchQ !== ''): ?>
                <input type="hidden" name="q" value="<?= e($searchQ) ?>">
            <?php endif; ?>
            <label class="text-xs font-semibold text-slate-500">Urutkan:</label>
            <select name="urutkan" onchange="this.form.submit()" class="bg-white border border-slate-200 rounded-xl px-3 py-2 text-sm font-medium text-slate-700 outline-none focus:border-indigo-500">
                <option value="featured" <?= $sortBy === 'featured' ? 'selected' : '' ?>>Rekomendasi</option>
                <option value="terlaris" <?= $sortBy === 'terlaris' ? 'selected' : '' ?>>Paling Laris</option>
                <option value="termurah" <?= $sortBy === 'termurah' ? 'selected' : '' ?>>Harga Termurah</option>
                <option value="terbaru" <?= $sortBy === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
            </select>
        </form>
    </div>

    <?php if ($searchQ !== ''): ?>
        <div class="mb-6 flex items-center justify-between bg-indigo-50 border border-indigo-100 rounded-xl px-4 py-3 text-sm">
            <span>Menampilkan hasil pencarian untuk: <strong class="text-indigo-700">"<?= e($searchQ) ?>"</strong> (<?= count($products) ?> produk)</span>
            <a href="/#katalog" class="text-indigo-600 font-semibold hover:underline">Reset</a>
        </div>
    <?php endif; ?>

    <!-- Products Grid -->
    <?php if (empty($products)): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center">
            <div class="text-4xl mb-3">🔍</div>
            <h3 class="text-lg font-bold text-slate-900">Produk belum ditemukan</h3>
            <p class="text-sm text-slate-500 mt-1">Coba kata kunci lain atau lihat semua kategori produk kami.</p>
            <a href="/#katalog" class="inline-block mt-4 bg-indigo-600 text-white text-sm font-semibold px-5 py-2.5 rounded-xl">Lihat Semua Produk</a>
        </div>
    <?php else: ?>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            <?php foreach ($products as $prod):
                $thumb = $prod['thumbnail_url'] ?: 'https://images.unsplash.com/photo-1557804506-669a67965ba0?auto=format&fit=crop&w=800&q=80';
                $prodJson = htmlspecialchars(json_encode([
                    'id'             => (int)$prod['id'],
                    'title'          => $prod['title'],
                    'slug'           => $prod['slug'],
                    'price'          => (int)$prod['price'],
                    'original_price' => $prod['original_price'] ? (int)$prod['original_price'] : null,
                    'thumbnail'      => $thumb,
                    'category'       => $prod['category_name'] ?? 'Produk Digital',
                ]), ENT_QUOTES, 'UTF-8');
                $discountPct = ($prod['original_price'] && $prod['original_price'] > $prod['price'])
                    ? round((($prod['original_price'] - $prod['price']) / $prod['original_price']) * 100)
                    : 0;
            ?>
            <article class="group bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col hover:shadow-xl hover:border-indigo-200 transition-all duration-200">
                <a href="/product/<?= e($prod['slug']) ?>" class="relative block aspect-[16/10] bg-slate-100 overflow-hidden">
                    <img src="<?= e($thumb) ?>" alt="<?= e($prod['title']) ?>" loading="lazy"
                         class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                    <?php if (!empty($prod['badge_text'])): ?>
                        <span class="absolute top-3 left-3 bg-amber-400 text-slate-950 text-[11px] font-extrabold px-2.5 py-1 rounded-lg shadow-sm">
                            <?= e($prod['badge_text']) ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($discountPct > 0): ?>
                        <span class="absolute top-3 right-3 bg-rose-600 text-white text-[11px] font-bold px-2 py-1 rounded-lg shadow-sm">
                            -<?= $discountPct ?>%
                        </span>
                    <?php endif; ?>
                </a>

                <div class="p-5 flex-1 flex flex-col">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-md">
                            <?= e(($prod['category_icon'] ?? '📦') . ' ' . ($prod['category_name'] ?? 'Digital')) ?>
                        </span>
                        <?php if ((int)$prod['sales_count'] > 0): ?>
                            <span class="text-xs text-slate-400 font-medium">🔥 <?= (int)$prod['sales_count'] ?> terjual</span>
                        <?php endif; ?>
                    </div>

                    <a href="/product/<?= e($prod['slug']) ?>" class="block">
                        <h3 class="text-base font-bold text-slate-900 group-hover:text-indigo-600 transition line-clamp-2 leading-snug">
                            <?= e($prod['title']) ?>
                        </h3>
                    </a>
                    <p class="mt-2 text-sm text-slate-500 line-clamp-2 flex-1">
                        <?= e($prod['short_desc']) ?>
                    </p>

                    <div class="mt-4 pt-4 border-t border-slate-100">
                        <div class="flex items-baseline gap-2 mb-3">
                            <span class="text-xl font-extrabold text-slate-900"><?= format_rupiah($prod['price']) ?></span>
                            <?php if ($prod['original_price'] && $prod['original_price'] > $prod['price']): ?>
                                <span class="text-xs text-slate-400 line-through"><?= format_rupiah($prod['original_price']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="grid grid-cols-5 gap-2">
                            <button type="button" onclick='Cart.buyNow(<?= $prodJson ?>)'
                                    class="col-span-3 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold py-2.5 px-3 rounded-xl transition shadow-sm">
                                Beli Sekarang
                            </button>
                            <button type="button" onclick='Cart.add(<?= $prodJson ?>)'
                                    title="Tambah ke Keranjang"
                                    class="col-span-2 bg-slate-100 hover:bg-slate-200 text-slate-800 text-sm font-semibold py-2.5 px-2 rounded-xl transition">
                                + Keranjang
                            </button>
                        </div>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
