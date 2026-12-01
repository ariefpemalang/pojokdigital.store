<?php
$slug = $routeParams['slug'] ?? '';
$stmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.slug AS category_slug, c.icon AS category_icon
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.slug = ? AND p.is_active = 1 LIMIT 1"
);
$stmt->execute([$slug]);
$prod = $stmt->fetch();

if (!$prod) {
    http_response_code(404);
    require ROOT_PATH . '/src/views/404.php';
    return;
}

$pageTitle = $prod['title'];
$metaDesc  = $prod['short_desc'] ?: $prod['title'];
require ROOT_PATH . '/src/views/layouts/header.php';

$thumb = $prod['thumbnail_url'] ?: 'https://images.unsplash.com/photo-1557804506-669a67965ba0?auto=format&fit=crop&w=900&q=80';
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

$relatedStmt = $pdo->prepare(
    "SELECT p.*, c.name AS category_name, c.icon AS category_icon
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     WHERE p.is_active = 1 AND p.id != ?
     ORDER BY (p.category_id = ?) DESC, p.sales_count DESC LIMIT 3"
);
$relatedStmt->execute([(int)$prod['id'], (int)$prod['category_id']]);
$related = $relatedStmt->fetchAll();
?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
    <!-- Breadcrumb -->
    <nav class="text-xs sm:text-sm text-slate-500 mb-6 flex items-center gap-2 flex-wrap">
        <a href="/" class="hover:text-indigo-600">Beranda</a>
        <span>/</span>
        <?php if (!empty($prod['category_slug'])): ?>
            <a href="/?kategori=<?= e($prod['category_slug']) ?>#katalog" class="hover:text-indigo-600"><?= e($prod['category_name']) ?></a>
            <span>/</span>
        <?php endif; ?>
        <span class="text-slate-800 font-medium truncate"><?= e($prod['title']) ?></span>
    </nav>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <!-- Left: Media & Description -->
        <div class="lg:col-span-7 space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
                <img src="<?= e($thumb) ?>" alt="<?= e($prod['title']) ?>" class="w-full aspect-[16/10] object-cover">
            </div>

            <?php if (!empty($prod['preview_url'])): ?>
                <div class="bg-indigo-50 border border-indigo-100 rounded-xl p-4 flex items-center justify-between gap-4">
                    <div>
                        <p class="text-sm font-bold text-indigo-950">Lihat Preview / Demo Produk</p>
                        <p class="text-xs text-indigo-700">Intip kualitas materi sebelum membeli.</p>
                    </div>
                    <a href="<?= e($prod['preview_url']) ?>" target="_blank" rel="noopener"
                       class="flex-shrink-0 bg-white hover:bg-indigo-600 hover:text-white text-indigo-700 border border-indigo-200 text-xs sm:text-sm font-bold px-4 py-2 rounded-xl transition">
                        Buka Preview ↗
                    </a>
                </div>
            <?php endif; ?>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8">
                <h2 class="text-lg font-extrabold text-slate-900 mb-4">Deskripsi & Detail Produk</h2>
                <div class="text-slate-700 text-sm sm:text-base leading-relaxed whitespace-pre-line">
                    <?= e($prod['description'] ?: $prod['short_desc']) ?>
                </div>
            </div>
        </div>

        <!-- Right: Purchase Box -->
        <div class="lg:col-span-5 lg:sticky lg:top-24">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-7 shadow-sm space-y-5">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-indigo-600 bg-indigo-50 px-3 py-1 rounded-lg">
                        <?= e(($prod['category_icon'] ?? '📦') . ' ' . ($prod['category_name'] ?? 'Produk Digital')) ?>
                    </span>
                    <?php if (!empty($prod['badge_text'])): ?>
                        <span class="text-xs font-extrabold bg-amber-400 text-slate-950 px-2.5 py-1 rounded-lg">
                            <?= e($prod['badge_text']) ?>
                        </span>
                    <?php endif; ?>
                </div>

                <h1 class="text-2xl font-extrabold text-slate-900 leading-snug">
                    <?= e($prod['title']) ?>
                </h1>

                <?php if (!empty($prod['short_desc'])): ?>
                    <p class="text-sm text-slate-600 leading-relaxed"><?= e($prod['short_desc']) ?></p>
                <?php endif; ?>

                <div class="bg-slate-50 rounded-xl p-4 border border-slate-100">
                    <div class="flex items-baseline gap-3">
                        <span class="text-3xl font-extrabold text-slate-900"><?= format_rupiah($prod['price']) ?></span>
                        <?php if ($prod['original_price'] && $prod['original_price'] > $prod['price']): ?>
                            <span class="text-sm text-slate-400 line-through"><?= format_rupiah($prod['original_price']) ?></span>
                            <span class="text-xs font-bold bg-rose-100 text-rose-700 px-2 py-0.5 rounded-md">Hemat <?= $discountPct ?>%</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">Sekali bayar • Akses produk selamanya</p>
                </div>

                <div class="space-y-2.5">
                    <button type="button" onclick='Cart.buyNow(<?= $prodJson ?>)'
                            class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3.5 px-5 rounded-xl shadow-md shadow-indigo-600/20 transition text-base">
                        ⚡ Beli Sekarang
                    </button>
                    <button type="button" onclick='Cart.add(<?= $prodJson ?>)'
                            class="w-full bg-slate-100 hover:bg-slate-200 text-slate-800 font-bold py-3 px-5 rounded-xl transition text-sm">
                        + Tambah ke Keranjang (Beli Sekalian)
                    </button>
                </div>

                <ul class="space-y-2.5 pt-4 border-t border-slate-100 text-xs sm:text-sm text-slate-600">
                    <li class="flex items-center gap-2.5"><span class="text-emerald-600">✓</span> Pengiriman digital otomatis 24 jam</li>
                    <li class="flex items-center gap-2.5"><span class="text-emerald-600">✓</span> Tanpa ongkir — langsung dapat link/file</li>
                    <li class="flex items-center gap-2.5"><span class="text-emerald-600">✓</span> Dukungan pembayaran QRIS, E-Wallet & Bank</li>
                    <?php if ((int)$prod['sales_count'] > 0): ?>
                        <li class="flex items-center gap-2.5"><span class="text-amber-500">🔥</span> Sudah dimiliki oleh <strong><?= (int)$prod['sales_count'] ?>+ pembeli</strong></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>

    <?php if (!empty($related)): ?>
        <section class="mt-14 pt-10 border-t border-slate-200">
            <h2 class="text-xl font-extrabold text-slate-900 mb-6">Produk Lainnya yang Mungkin Anda Suka</h2>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <?php foreach ($related as $rel):
                    $rThumb = $rel['thumbnail_url'] ?: 'https://images.unsplash.com/photo-1557804506-669a67965ba0?auto=format&fit=crop&w=800&q=80';
                ?>
                <a href="/product/<?= e($rel['slug']) ?>" class="bg-white rounded-2xl border border-slate-200 overflow-hidden hover:shadow-lg transition block">
                    <img src="<?= e($rThumb) ?>" alt="<?= e($rel['title']) ?>" class="w-full aspect-[16/10] object-cover">
                    <div class="p-4">
                        <span class="text-[11px] font-bold text-indigo-600"><?= e(($rel['category_icon'] ?? '📦') . ' ' . ($rel['category_name'] ?? 'Digital')) ?></span>
                        <h3 class="text-sm font-bold text-slate-900 line-clamp-2 mt-1"><?= e($rel['title']) ?></h3>
                        <p class="text-base font-extrabold text-slate-900 mt-2"><?= format_rupiah($rel['price']) ?></p>
                    </div>
                </a>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>

<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
