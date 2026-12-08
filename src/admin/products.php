<?php
require_admin();

// Handle Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $row = $pdo->prepare("SELECT delivery_file FROM products WHERE id = ?");
    $row->execute([$id]);
    $prod = $row->fetch();

    if ($prod && !empty($prod['delivery_file'])) {
        $f = ROOT_PATH . '/storage/protected/' . basename($prod['delivery_file']);
        if (is_file($f)) @unlink($f);
    }

    $pdo->prepare("DELETE FROM products WHERE id = ?")->execute([$id]);
    set_flash('success', 'Produk berhasil dihapus.');
    redirect_to('/admin/products');
}

// Handle Save (Add / Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    verify_csrf();

    $id            = (int)($_POST['id'] ?? 0);
    $title         = trim((string)($_POST['title'] ?? ''));
    $slugInput     = trim((string)($_POST['slug'] ?? ''));
    $slug          = slugify($slugInput !== '' ? $slugInput : $title);
    $categoryId    = !empty($_POST['category_id']) ? (int)$_POST['category_id'] : null;
    $price         = max(0, (int)($_POST['price'] ?? 0));
    $originalPrice = !empty($_POST['original_price']) ? max(0, (int)$_POST['original_price']) : null;
    $badgeText     = trim((string)($_POST['badge_text'] ?? ''));
    $shortDesc     = trim((string)($_POST['short_desc'] ?? ''));
    $description   = trim((string)($_POST['description'] ?? ''));
    $thumbUrl      = trim((string)($_POST['thumbnail_url'] ?? ''));
    $previewUrl    = trim((string)($_POST['preview_url'] ?? ''));
    $deliveryLink  = trim((string)($_POST['delivery_link'] ?? ''));
    $deliveryNote  = trim((string)($_POST['delivery_note'] ?? ''));
    $isFeatured    = isset($_POST['is_featured']) ? 1 : 0;
    $isActive      = isset($_POST['is_active']) ? 1 : 0;

    if ($title === '') {
        set_flash('error', 'Judul produk wajib diisi.');
        redirect_to('/admin/products');
    }

    // Ensure unique slug
    $chk = $pdo->prepare("SELECT id FROM products WHERE slug = ? AND id != ? LIMIT 1");
    $chk->execute([$slug, $id]);
    if ($chk->fetch()) {
        $slug .= '-' . substr(bin2hex(random_bytes(2)), 0, 4);
    }

    // Thumbnail upload overrides URL if provided
    if (!empty($_FILES['thumbnail_file']['name'])) {
        $upThumb = handle_file_upload(
            $_FILES['thumbnail_file'],
            ROOT_PATH . '/storage/uploads/thumbs',
            ['jpg', 'jpeg', 'png', 'webp', 'gif'],
            5242880
        );
        if ($upThumb['ok']) {
            $thumbUrl = '/storage/uploads/thumbs/' . $upThumb['stored_name'];
        } else {
            set_flash('error', 'Thumbnail gagal diupload: ' . $upThumb['error']);
            redirect_to('/admin/products' . ($id ? '?edit=' . $id : ''));
        }
    }

    // Existing file info
    $deliveryFile = null;
    $deliveryFileName = null;
    if ($id > 0) {
        $old = $pdo->prepare("SELECT delivery_file, delivery_file_name FROM products WHERE id = ?");
        $old->execute([$id]);
        $oldRow = $old->fetch();
        if ($oldRow) {
            $deliveryFile = $oldRow['delivery_file'];
            $deliveryFileName = $oldRow['delivery_file_name'];
        }
    }

    if (!empty($_POST['remove_file']) && $deliveryFile) {
        $oldPath = ROOT_PATH . '/storage/protected/' . basename($deliveryFile);
        if (is_file($oldPath)) @unlink($oldPath);
        $deliveryFile = null;
        $deliveryFileName = null;
    }

    if (!empty($_FILES['delivery_file_upload']['name'])) {
        $upFile = handle_file_upload(
            $_FILES['delivery_file_upload'],
            ROOT_PATH . '/storage/protected',
            ['pdf', 'zip', 'rar', 'pptx', 'ppt', 'xlsx', 'xls', 'docx', 'doc', 'csv', 'txt', 'json', 'mp4', 'png', 'jpg'],
            104857600 // 100MB
        );
        if ($upFile['ok']) {
            if ($deliveryFile) {
                $oldPath = ROOT_PATH . '/storage/protected/' . basename($deliveryFile);
                if (is_file($oldPath)) @unlink($oldPath);
            }
            $deliveryFile = $upFile['stored_name'];
            $deliveryFileName = $upFile['original_name'];
        } else {
            set_flash('error', 'File produk gagal diupload: ' . $upFile['error']);
            redirect_to('/admin/products' . ($id ? '?edit=' . $id : ''));
        }
    }

    $deliveryType = ($deliveryFile && $deliveryLink) ? 'both' : ($deliveryFile ? 'file' : 'link');

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE products SET
                category_id = ?, title = ?, slug = ?, short_desc = ?, description = ?,
                price = ?, original_price = ?, thumbnail_url = ?, preview_url = ?, badge_text = ?,
                delivery_type = ?, delivery_file = ?, delivery_file_name = ?, delivery_link = ?, delivery_note = ?,
                is_featured = ?, is_active = ?
             WHERE id = ?"
        );
        $stmt->execute([
            $categoryId, $title, $slug, $shortDesc, $description,
            $price, $originalPrice, $thumbUrl, $previewUrl, $badgeText,
            $deliveryType, $deliveryFile, $deliveryFileName, $deliveryLink, $deliveryNote,
            $isFeatured, $isActive, $id
        ]);
        set_flash('success', 'Produk berhasil diperbarui.');
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO products (
                category_id, title, slug, short_desc, description,
                price, original_price, thumbnail_url, preview_url, badge_text,
                delivery_type, delivery_file, delivery_file_name, delivery_link, delivery_note,
                is_featured, is_active
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([
            $categoryId, $title, $slug, $shortDesc, $description,
            $price, $originalPrice, $thumbUrl, $previewUrl, $badgeText,
            $deliveryType, $deliveryFile, $deliveryFileName, $deliveryLink, $deliveryNote,
            $isFeatured, $isActive
        ]);
        set_flash('success', 'Produk baru berhasil ditambahkan!');
    }

    redirect_to('/admin/products');
}

$adminTitle = 'Kelola Produk Digital';
require ROOT_PATH . '/src/admin/layout_top.php';

$categories = $pdo->query("SELECT * FROM categories ORDER BY sort_order ASC, id ASC")->fetchAll();
$products   = $pdo->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id ORDER BY p.id DESC")->fetchAll();

$editing = null;
$showForm = isset($_GET['new']) || isset($_GET['edit']);
if (isset($_GET['edit'])) {
    $st = $pdo->prepare("SELECT * FROM products WHERE id = ?");
    $st->execute([(int)$_GET['edit']]);
    $editing = $st->fetch() ?: null;
}
?>

<?php if ($showForm): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 max-w-4xl">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-6">
            <h2 class="text-lg font-extrabold text-slate-900"><?= $editing ? 'Edit Produk' : 'Tambah Produk Digital Baru' ?></h2>
            <a href="/admin/products" class="text-sm font-semibold text-slate-500 hover:text-slate-800">← Kembali ke Daftar</a>
        </div>

        <form method="POST" action="/admin/products" enctype="multipart/form-data" class="space-y-5">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Judul Produk *</label>
                    <input type="text" name="title" required value="<?= e($editing['title'] ?? '') ?>"
                           placeholder="Contoh: 300+ Template Canva Feed IG Bisnis"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Kategori</label>
                    <select name="category_id" class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl bg-white outline-none focus:border-indigo-500">
                        <option value="">-- Tanpa Kategori --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>" <?= ((int)($editing['category_id'] ?? 0) === (int)$cat['id']) ? 'selected' : '' ?>>
                                <?= e($cat['icon'] . ' ' . $cat['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Badge Promo (Opsional)</label>
                    <input type="text" name="badge_text" value="<?= e($editing['badge_text'] ?? '') ?>"
                           placeholder="Contoh: Terlaris, Baru, Hemat 70%"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Harga Jual (Rp) *</label>
                    <input type="number" name="price" required min="0" value="<?= e((string)($editing['price'] ?? '49000')) ?>"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Harga Coret / Normal (Opsional)</label>
                    <input type="number" name="original_price" min="0" value="<?= e((string)($editing['original_price'] ?? '')) ?>"
                           placeholder="Contoh: 150000"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Deskripsi Singkat (Tampil di Kartu Katalog)</label>
                    <input type="text" name="short_desc" maxlength="300" value="<?= e($editing['short_desc'] ?? '') ?>"
                           placeholder="Ringkasan 1-2 kalimat manfaat produk..."
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Deskripsi Lengkap</label>
                    <textarea name="description" rows="5" placeholder="Jelaskan isi paket, format file, dan keunggulannya..."
                              class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500"><?= e($editing['description'] ?? '') ?></textarea>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Upload Gambar Thumbnail</label>
                    <input type="file" name="thumbnail_file" accept=".jpg,.jpeg,.png,.webp,.gif"
                           class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-semibold">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Atau URL Gambar Thumbnail</label>
                    <input type="text" name="thumbnail_url" value="<?= e($editing['thumbnail_url'] ?? '') ?>"
                           placeholder="https://..."
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-sm font-semibold text-slate-700 mb-1">Link Preview / Demo Publik (Opsional)</label>
                    <input type="url" name="preview_url" value="<?= e($editing['preview_url'] ?? '') ?>"
                           placeholder="Link YouTube demo atau halaman contoh"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
            </div>

            <!-- Pengiriman Produk Digital -->
            <div class="bg-indigo-50/60 border border-indigo-100 rounded-2xl p-5 space-y-4">
                <h3 class="font-bold text-indigo-950 text-sm">📦 Pengiriman Produk (Hanya Terbuka Setelah Pembeli Lunas)</h3>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Link Akses Eksternal (Canva Template / Google Drive / Video / Notion AI)</label>
                    <input type="url" name="delivery_link" value="<?= e($editing['delivery_link'] ?? '') ?>"
                           placeholder="https://drive.google.com/... atau https://canva.com/..."
                           class="w-full px-4 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Upload File Langsung (PDF, PPTX, ZIP, XLSX — Maks 100 MB)</label>
                    <input type="file" name="delivery_file_upload"
                           class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-white file:text-indigo-700 file:font-semibold">
                    <?php if (!empty($editing['delivery_file'])): ?>
                        <div class="mt-2 flex items-center gap-3 text-xs text-emerald-700 bg-emerald-50 px-3 py-2 rounded-lg">
                            <span>File saat ini: <strong><?= e($editing['delivery_file_name'] ?: $editing['delivery_file']) ?></strong></span>
                            <label class="inline-flex items-center gap-1 text-rose-600 font-semibold cursor-pointer">
                                <input type="checkbox" name="remove_file" value="1"> Hapus file ini
                            </label>
                        </div>
                    <?php endif; ?>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Catatan / Panduan Penggunaan untuk Pembeli</label>
                    <textarea name="delivery_note" rows="3" placeholder="Contoh: Klik link di atas lalu pilih File > Make a Copy..."
                              class="w-full px-4 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none focus:border-indigo-500"><?= e($editing['delivery_note'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Slug URL (Otomatis jika dikosongkan)</label>
                    <input type="text" name="slug" value="<?= e($editing['slug'] ?? '') ?>"
                           class="w-full px-3 py-2 text-xs border border-slate-300 rounded-xl outline-none">
                </div>
                <div class="flex items-center gap-6 pt-4">
                    <label class="inline-flex items-center gap-2 text-sm font-semibold cursor-pointer">
                        <input type="checkbox" name="is_active" value="1" <?= (!isset($editing) || $editing['is_active']) ? 'checked' : '' ?> class="accent-indigo-600">
                        Aktif di Toko
                    </label>
                    <label class="inline-flex items-center gap-2 text-sm font-semibold cursor-pointer">
                        <input type="checkbox" name="is_featured" value="1" <?= !empty($editing['is_featured']) ? 'checked' : '' ?> class="accent-indigo-600">
                        Produk Unggulan
                    </label>
                </div>
            </div>

            <div class="pt-3 flex items-center gap-3">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-6 py-3 rounded-xl transition shadow-sm">
                    💾 Simpan Produk
                </button>
                <a href="/admin/products" class="px-5 py-3 text-sm font-semibold text-slate-600 hover:text-slate-900">Batal</a>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="flex items-center justify-between">
        <p class="text-sm text-slate-500">Total <?= count($products) ?> produk terdaftar di katalog.</p>
        <a href="/admin/products?new=1" class="bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold px-4 py-2.5 rounded-xl transition shadow-sm">
            + Tambah Produk Baru
        </a>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Produk</th>
                        <th class="px-5 py-3">Kategori</th>
                        <th class="px-5 py-3">Harga</th>
                        <th class="px-5 py-3">Terjual</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($products)): ?>
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Belum ada produk.</td></tr>
                    <?php else: foreach ($products as $p): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-900"><?= e($p['title']) ?></div>
                                <div class="text-xs text-slate-400">/product/<?= e($p['slug']) ?></div>
                            </td>
                            <td class="px-5 py-3.5 text-xs font-semibold text-slate-600"><?= e($p['category_name'] ?? '-') ?></td>
                            <td class="px-5 py-3.5 font-bold text-slate-900"><?= format_rupiah($p['price']) ?></td>
                            <td class="px-5 py-3.5 text-slate-600"><?= (int)$p['sales_count'] ?></td>
                            <td class="px-5 py-3.5">
                                <?php if ($p['is_active']): ?>
                                    <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold">Aktif</span>
                                <?php else: ?>
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-200 text-slate-600 text-xs font-bold">Draft</span>
                                <?php endif; ?>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap space-x-2">
                                <a href="/admin/products?edit=<?= (int)$p['id'] ?>" class="text-indigo-600 hover:underline font-semibold text-xs">Edit</a>
                                <form method="POST" action="/admin/products" class="inline" onsubmit="return confirm('Yakin hapus produk ini?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="text-rose-600 hover:underline font-semibold text-xs">Hapus</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
