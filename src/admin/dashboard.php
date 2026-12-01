<?php
$adminTitle = 'Dashboard Ringkasan';
require ROOT_PATH . '/src/admin/layout_top.php';

$totalRevenue = (int)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'paid'")->fetchColumn();
$monthRevenue = (int)$pdo->query("SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'paid' AND MONTH(paid_at) = MONTH(CURDATE()) AND YEAR(paid_at) = YEAR(CURDATE())")->fetchColumn();
$paidOrders   = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'paid'")->fetchColumn();
$pendingOrders = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE payment_status = 'pending'")->fetchColumn();
$totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

$recentOrders = $pdo->query("SELECT * FROM orders ORDER BY id DESC LIMIT 8")->fetchAll();
?>

<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <span class="text-xs font-bold text-slate-400 uppercase">Total Omset Lunas</span>
        <p class="text-2xl font-extrabold text-emerald-600 mt-1"><?= format_rupiah($totalRevenue) ?></p>
        <p class="text-xs text-slate-500 mt-1">Bulan ini: <?= format_rupiah($monthRevenue) ?></p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <span class="text-xs font-bold text-slate-400 uppercase">Pesanan Lunas</span>
        <p class="text-2xl font-extrabold text-slate-900 mt-1"><?= $paidOrders ?></p>
        <p class="text-xs text-slate-500 mt-1">Transaksi berhasil</p>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <span class="text-xs font-bold text-slate-400 uppercase">Menunggu Konfirmasi</span>
        <p class="text-2xl font-extrabold text-amber-600 mt-1"><?= $pendingOrders ?></p>
        <a href="/admin/orders?status=pending" class="text-xs text-indigo-600 font-semibold hover:underline mt-1 inline-block">Cek pesanan pending →</a>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-5">
        <span class="text-xs font-bold text-slate-400 uppercase">Total Produk Digital</span>
        <p class="text-2xl font-extrabold text-indigo-600 mt-1"><?= $totalProducts ?></p>
        <a href="/admin/products" class="text-xs text-indigo-600 font-semibold hover:underline mt-1 inline-block">Kelola produk →</a>
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
        <h2 class="font-bold text-slate-900">Pesanan Terbaru</h2>
        <a href="/admin/orders" class="text-xs font-bold text-indigo-600 hover:underline">Lihat Semua →</a>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-5 py-3">Kode Order</th>
                    <th class="px-5 py-3">Pembeli</th>
                    <th class="px-5 py-3">Total</th>
                    <th class="px-5 py-3">Metode</th>
                    <th class="px-5 py-3">Status</th>
                    <th class="px-5 py-3">Tanggal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                <?php if (empty($recentOrders)): ?>
                    <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Belum ada pesanan masuk.</td></tr>
                <?php else: foreach ($recentOrders as $ord): ?>
                    <tr class="hover:bg-slate-50">
                        <td class="px-5 py-3.5 font-bold text-indigo-600">
                            <a href="/admin/orders?q=<?= urlencode($ord['order_code']) ?>" class="hover:underline"><?= e($ord['order_code']) ?></a>
                        </td>
                        <td class="px-5 py-3.5">
                            <div class="font-semibold text-slate-900"><?= e($ord['customer_name']) ?></div>
                            <div class="text-xs text-slate-400"><?= e($ord['customer_email']) ?></div>
                        </td>
                        <td class="px-5 py-3.5 font-bold"><?= format_rupiah($ord['total_amount']) ?></td>
                        <td class="px-5 py-3.5 uppercase text-xs font-semibold text-slate-600"><?= e($ord['payment_method']) ?></td>
                        <td class="px-5 py-3.5">
                            <?php if ($ord['payment_status'] === 'paid'): ?>
                                <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 text-xs font-bold">Lunas</span>
                            <?php else: ?>
                                <span class="px-2.5 py-1 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold">Pending</span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-slate-500"><?= date('d M Y H:i', strtotime($ord['created_at'])) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
