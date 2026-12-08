<?php
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action  = $_POST['action'] ?? '';
    $orderId = (int)($_POST['order_id'] ?? 0);

    if ($action === 'mark_paid' && $orderId > 0) {
        mark_order_paid($pdo, $orderId, 'MANUAL-ADMIN');
        set_flash('success', 'Pesanan berhasil ditandai LUNAS! Pembeli sekarang bisa langsung mengakses produk.');
    } elseif ($action === 'delete_order' && $orderId > 0) {
        $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
        set_flash('success', 'Data pesanan dihapus.');
    }
    redirect_to('/admin/orders');
}

$adminTitle = 'Kelola Pesanan & Pembayaran';
require ROOT_PATH . '/src/admin/layout_top.php';

$statusFilter = trim((string)($_GET['status'] ?? ''));
$qFilter      = trim((string)($_GET['q'] ?? ''));

$sql = "SELECT * FROM orders WHERE 1=1";
$params = [];

if (in_array($statusFilter, ['pending', 'paid'], true)) {
    $sql .= " AND payment_status = ?";
    $params[] = $statusFilter;
}
if ($qFilter !== '') {
    $sql .= " AND (order_code LIKE ? OR customer_name LIKE ? OR customer_email LIKE ? OR customer_whatsapp LIKE ?)";
    $like = '%' . $qFilter . '%';
    array_push($params, $like, $like, $like, $like);
}

$sql .= " ORDER BY id DESC LIMIT 100";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$orders = $stmt->fetchAll();

// Preload items per order
$orderItemsMap = [];
if (!empty($orders)) {
    $ids = implode(',', array_map(fn($o) => (int)$o['id'], $orders));
    foreach ($pdo->query("SELECT * FROM order_items WHERE order_id IN ($ids)") as $it) {
        $orderItemsMap[$it['order_id']][] = $it;
    }
}
?>

<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
    <div class="flex items-center gap-2">
        <a href="/admin/orders" class="px-3.5 py-2 rounded-xl text-xs font-bold <?= $statusFilter === '' ? 'bg-slate-900 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Semua</a>
        <a href="/admin/orders?status=pending" class="px-3.5 py-2 rounded-xl text-xs font-bold <?= $statusFilter === 'pending' ? 'bg-amber-500 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Menunggu Konfirmasi</a>
        <a href="/admin/orders?status=paid" class="px-3.5 py-2 rounded-xl text-xs font-bold <?= $statusFilter === 'paid' ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-600' ?>">Lunas</a>
    </div>

    <form method="GET" action="/admin/orders" class="flex gap-2">
        <input type="text" name="q" value="<?= e($qFilter) ?>" placeholder="Cari kode, nama, email, WA..."
               class="px-3.5 py-2 text-sm bg-white border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
        <button type="submit" class="bg-indigo-600 text-white text-xs font-bold px-4 py-2 rounded-xl">Cari</button>
    </form>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Pesanan & Produk</th>
                    <th class="px-5 py-3">Pembeli</th>
                    <th class="px-5 py-3">Total & Bukti</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($orders)): ?>
                    <tr><td colspan="5" class="px-5 py-10 text-center text-slate-400">Tidak ada pesanan ditemukan.</td></tr>
                <?php else: foreach ($orders as $ord):
                    $items = $orderItemsMap[$ord['id']] ?? [];
                    $orderAccessUrl = base_url('/order/' . $ord['order_code'] . '?token=' . $ord['access_token']);
                    $waLinkMsg = "Halo Kak {$ord['customer_name']}, pembayaran untuk pesanan *{$ord['order_code']}* sudah kami konfirmasi LUNAS! Silakan akses/download produk Anda di link ini:\n{$orderAccessUrl}";
                ?>
                    <tr class="hover:bg-slate-50 align-top">
                        <td class="px-5 py-4">
                            <div class="font-extrabold text-indigo-600"><?= e($ord['order_code']) ?></div>
                            <div class="text-xs text-slate-400 mb-1.5">
                                <?= date('d M Y H:i', strtotime($ord['created_at'])) ?> •
                                <?= strtoupper(e($ord['payment_method'])) ?><?= !empty($ord['qrin_channel']) ? ' (' . strtoupper(e($ord['qrin_channel'])) . ')' : '' ?>
                            </div>
                            <ul class="text-xs text-slate-700 space-y-0.5 list-disc list-inside">
                                <?php foreach ($items as $it): ?>
                                    <li><?= e($it['product_title']) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </td>
                        <td class="px-5 py-4">
                            <div class="font-bold text-slate-900"><?= e($ord['customer_name']) ?></div>
                            <div class="text-xs text-slate-500"><?= e($ord['customer_email']) ?></div>
                            <div class="text-xs text-emerald-700 font-semibold mt-0.5">WA: <?= e($ord['customer_whatsapp']) ?></div>
                        </td>
                        <td class="px-5 py-4">
                            <div class="font-extrabold text-slate-900"><?= format_rupiah($ord['total_amount']) ?></div>
                            <?php if (!empty($ord['coupon_code'])): ?>
                                <div class="text-[11px] text-emerald-600">Kupon: <?= e($ord['coupon_code']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($ord['payment_proof'])): ?>
                                <a href="/storage/uploads/proofs/<?= e($ord['payment_proof']) ?>" target="_blank"
                                   class="inline-block mt-1.5 text-xs font-bold text-indigo-600 bg-indigo-50 px-2.5 py-1 rounded-lg hover:bg-indigo-100">
                                    🖼️ Lihat Bukti Bayar ↗
                                </a>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-4">
                            <?php if ($ord['payment_status'] === 'paid'): ?>
                                <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold">✅ Lunas</span>
                            <?php elseif (in_array($ord['payment_status'], ['failed', 'expired'], true)): ?>
                                <span class="px-2.5 py-1 rounded-lg bg-rose-100 text-rose-800 text-xs font-bold">✕ <?= e(ucfirst($ord['payment_status'])) ?></span>
                            <?php else: ?>
                                <span class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold">⏳ Pending</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-4 text-right space-y-2">
                            <?php if ($ord['payment_status'] !== 'paid'): ?>
                                <form method="POST" action="/admin/orders" onsubmit="return confirm('Tandai pesanan ini LUNAS dan buka akses download pembeli?')">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_paid">
                                    <input type="hidden" name="order_id" value="<?= (int)$ord['id'] ?>">
                                    <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-3 py-2 rounded-lg transition">
                                        ✓ Tandai Lunas
                                    </button>
                                </form>
                            <?php else: ?>
                                <a href="https://wa.me/<?= e(normalize_whatsapp($ord['customer_whatsapp'])) ?>?text=<?= urlencode($waLinkMsg) ?>" target="_blank"
                                   class="inline-block bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold px-3 py-1.5 rounded-lg">
                                    💬 Kirim Link WA
                                </a>
                            <?php endif; ?>
                            <div>
                                <a href="<?= e($orderAccessUrl) ?>" target="_blank" class="text-xs text-slate-500 hover:text-indigo-600 underline">Buka Portal Pembeli</a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
