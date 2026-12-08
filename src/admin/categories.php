<?php
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'save') {
        $id    = (int)($_POST['id'] ?? 0);
        $name  = trim((string)($_POST['name'] ?? ''));
        $icon  = trim((string)($_POST['icon'] ?? '📦'));
        $order = (int)($_POST['sort_order'] ?? 0);
        $slug  = slugify($name);

        if ($name !== '') {
            if ($id > 0) {
                $pdo->prepare("UPDATE categories SET name = ?, slug = ?, icon = ?, sort_order = ? WHERE id = ?")
                    ->execute([$name, $slug, $icon, $order, $id]);
                set_flash('success', 'Kategori diperbarui.');
            } else {
                $pdo->prepare("INSERT INTO categories (name, slug, icon, sort_order) VALUES (?, ?, ?, ?)")
                    ->execute([$name, $slug, $icon, $order]);
                set_flash('success', 'Kategori baru ditambahkan.');
            }
        }
        redirect_to('/admin/categories');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM categories WHERE id = ?")->execute([$id]);
        set_flash('success', 'Kategori dihapus.');
        redirect_to('/admin/categories');
    }
}

$adminTitle = 'Kelola Kategori Produk';
require ROOT_PATH . '/src/admin/layout_top.php';

$categories = $pdo->query("SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS total_products FROM categories c ORDER BY c.sort_order ASC, c.id ASC")->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6">
        <h2 class="font-bold text-slate-900 mb-4">Tambah Kategori Baru</h2>
        <form method="POST" action="/admin/categories" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Kategori *</label>
                <input type="text" name="name" required placeholder="Misal: Preset Lightroom"
                       class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Ikon (Emoji)</label>
                    <input type="text" name="icon" value="📦"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Urutan</label>
                    <input type="number" name="sort_order" value="10"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl text-sm transition">
                + Simpan Kategori
            </button>
        </form>
    </div>

    <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Kategori</th>
                    <th class="px-5 py-3">Urutan</th>
                    <th class="px-5 py-3">Jumlah Produk</th>
                    <th class="px-5 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php foreach ($categories as $c): ?>
                    <tr>
                        <td class="px-5 py-3.5 font-bold text-slate-900">
                            <?= e($c['icon'] . ' ' . $c['name']) ?>
                            <span class="block text-xs font-normal text-slate-400">Slug: <?= e($c['slug']) ?></span>
                        </td>
                        <td class="px-5 py-3.5 text-slate-600"><?= (int)$c['sort_order'] ?></td>
                        <td class="px-5 py-3.5 text-slate-600"><?= (int)$c['total_products'] ?> produk</td>
                        <td class="px-5 py-3.5 text-right">
                            <form method="POST" action="/admin/categories" class="inline" onsubmit="return confirm('Hapus kategori ini? Produk di dalamnya tidak akan terhapus.')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <button type="submit" class="text-rose-600 hover:underline text-xs font-semibold">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
