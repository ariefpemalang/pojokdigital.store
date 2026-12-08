<?php
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $code  = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['code'] ?? '')));
        $type  = ($_POST['discount_type'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
        $value = max(1, (int)($_POST['discount_value'] ?? 0));
        $min   = max(0, (int)($_POST['min_purchase'] ?? 0));
        $maxU  = !empty($_POST['max_uses']) ? max(1, (int)$_POST['max_uses']) : null;

        if ($code === '') {
            set_flash('error', 'Kode kupon tidak boleh kosong.');
            redirect_to('/admin/coupons');
        }

        try {
            $pdo->prepare("INSERT INTO coupons (code, discount_type, discount_value, min_purchase, max_uses, is_active) VALUES (?, ?, ?, ?, ?, 1)")
                ->execute([$code, $type, $value, $min, $maxU]);
            set_flash('success', "Kupon $code berhasil dibuat.");
        } catch (Throwable $e) {
            set_flash('error', 'Kode kupon sudah ada.');
        }
        redirect_to('/admin/coupons');
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE coupons SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
        redirect_to('/admin/coupons');
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("DELETE FROM coupons WHERE id = ?")->execute([$id]);
        set_flash('success', 'Kupon dihapus.');
        redirect_to('/admin/coupons');
    }
}

$adminTitle = 'Kelola Kupon Diskon';
require ROOT_PATH . '/src/admin/layout_top.php';

$coupons = $pdo->query("SELECT * FROM coupons ORDER BY id DESC")->fetchAll();
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6">
        <h2 class="font-bold text-slate-900 mb-4">Buat Kupon Baru</h2>
        <form method="POST" action="/admin/coupons" class="space-y-4">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Kode Kupon *</label>
                <input type="text" name="code" required placeholder="Contoh: CUAN50"
                       class="w-full px-3.5 py-2.5 text-sm uppercase border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tipe Diskon</label>
                    <select name="discount_type" class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl bg-white outline-none">
                        <option value="percent">Persen (%)</option>
                        <option value="fixed">Nominal (Rp)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nilai Diskon *</label>
                    <input type="number" name="discount_value" required min="1" value="20"
                           class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Min. Belanja (Rp)</label>
                    <input type="number" name="min_purchase" min="0" value="0"
                           class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Batas Pakai</label>
                    <input type="number" name="max_uses" min="1" placeholder="Tak terbatas"
                           class="w-full px-3 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-2.5 rounded-xl text-sm transition">
                + Simpan Kupon
            </button>
        </form>
    </div>

    <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Kode</th>
                    <th class="px-5 py-3">Diskon</th>
                    <th class="px-5 py-3">Min. Belanja</th>
                    <th class="px-5 py-3">Dipakai</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($coupons)): ?>
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Belum ada kupon.</td></tr>
                <?php else: foreach ($coupons as $cp): ?>
                    <tr>
                        <td class="px-5 py-3.5 font-extrabold text-indigo-600"><?= e($cp['code']) ?></td>
                        <td class="px-5 py-3.5 font-bold">
                            <?= $cp['discount_type'] === 'percent' ? (int)$cp['discount_value'] . '%' : format_rupiah($cp['discount_value']) ?>
                        </td>
                        <td class="px-5 py-3.5 text-slate-600"><?= format_rupiah($cp['min_purchase']) ?></td>
                        <td class="px-5 py-3.5 text-slate-600">
                            <?= (int)$cp['used_count'] ?><?= $cp['max_uses'] ? ' / ' . (int)$cp['max_uses'] : '' ?>
                        </td>
                        <td class="px-5 py-3.5">
                            <form method="POST" action="/admin/coupons" class="inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="id" value="<?= (int)$cp['id'] ?>">
                                <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-bold <?= $cp['is_active'] ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                                    <?= $cp['is_active'] ? 'Aktif' : 'Nonaktif' ?>
                                </button>
                            </form>
                        </td>
                        <td class="px-5 py-3.5 text-right">
                            <form method="POST" action="/admin/coupons" class="inline" onsubmit="return confirm('Hapus kupon ini?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$cp['id'] ?>">
                                <button type="submit" class="text-rose-600 hover:underline text-xs font-semibold">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
