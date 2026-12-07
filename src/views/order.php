<?php
$orderCode = trim((string)($routeParams['code'] ?? ''));
$token     = trim((string)($_GET['token'] ?? ''));

$stmt = $pdo->prepare("SELECT * FROM orders WHERE order_code = ? LIMIT 1");
$stmt->execute([$orderCode]);
$order = $stmt->fetch();

if (!$order || !hash_equals((string)$order['access_token'], $token)) {
    http_response_code(404);
    require ROOT_PATH . '/src/views/404.php';
    return;
}

// Handle manual payment proof upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_proof') {
    verify_csrf();
    $upload = handle_file_upload(
        $_FILES['payment_proof'] ?? [],
        ROOT_PATH . '/storage/uploads/proofs',
        ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        5242880 // 5MB
    );
    if ($upload['ok']) {
        $pdo->prepare("UPDATE orders SET payment_proof = ? WHERE id = ?")->execute([$upload['stored_name'], (int)$order['id']]);
        set_flash('success', 'Bukti transfer berhasil diunggah! Admin akan segera memverifikasi pesanan Anda.');
    } else {
        set_flash('error', $upload['error']);
    }
    redirect_to('/order/' . $order['order_code'] . '?token=' . $order['access_token']);
}

$itemsStmt = $pdo->prepare(
    "SELECT oi.*, p.delivery_type, p.delivery_file, p.delivery_file_name, p.delivery_link, p.delivery_note, p.thumbnail_url, p.slug
     FROM order_items oi
     LEFT JOIN products p ON p.id = oi.product_id
     WHERE oi.order_id = ?"
);
$itemsStmt->execute([(int)$order['id']]);
$items = $itemsStmt->fetchAll();

$isPaid = $order['payment_status'] === 'paid';
$waNumber = normalize_whatsapp(setting($pdo, 'whatsapp_number', '6281234567890'));
$siteName = setting($pdo, 'site_name', 'Pojok Digital');
$qrisImg  = setting($pdo, 'manual_qris_image', '');
$bankInfo = setting($pdo, 'manual_bank_info', '');

$midtransClientKey = trim(setting($pdo, 'midtrans_client_key'));
$midtransIsProd    = setting($pdo, 'midtrans_is_production', '0') === '1';
$snapJsUrl         = $midtransIsProd
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js';

$pageTitle = 'Pesanan ' . $order['order_code'];
require ROOT_PATH . '/src/views/layouts/header.php';
?>

<div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-6">
    <!-- Status Header -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-sm">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-100 pb-5">
            <div>
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Kode Pesanan</span>
                <h1 class="text-2xl font-extrabold text-slate-900 mt-0.5"><?= e($order['order_code']) ?></h1>
                <p class="text-xs text-slate-500 mt-1">Pembeli: <strong><?= e($order['customer_name']) ?></strong> (<?= e($order['customer_email']) ?>)</p>
            </div>
            <div>
                <?php if ($isPaid): ?>
                    <span class="inline-flex items-center gap-2 bg-emerald-100 text-emerald-800 text-sm font-extrabold px-4 py-2 rounded-xl">
                        ✅ LUNAS — Akses Produk Aktif
                    </span>
                <?php elseif (in_array($order['payment_status'], ['failed', 'expired'], true)): ?>
                    <span class="inline-flex items-center gap-2 bg-rose-100 text-rose-800 text-sm font-extrabold px-4 py-2 rounded-xl">
                        ✕ <?= $order['payment_status'] === 'expired' ? 'Kedaluwarsa' : 'Pembayaran Gagal' ?>
                    </span>
                <?php else: ?>
                    <span class="inline-flex items-center gap-2 bg-amber-100 text-amber-800 text-sm font-extrabold px-4 py-2 rounded-xl">
                        ⏳ Menunggu Pembayaran
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-4 text-sm">
            <div>
                <span class="text-slate-500">Total Pembayaran:</span>
                <span class="text-xl font-extrabold text-indigo-600 ml-2"><?= format_rupiah($order['total_amount']) ?></span>
            </div>
            <button type="button" onclick="navigator.clipboard.writeText(window.location.href); showToast('Link pesanan disalin!')"
                    class="text-xs font-semibold bg-slate-100 hover:bg-slate-200 text-slate-700 px-3.5 py-2 rounded-lg transition">
                🔗 Salin Link Akses Halaman Ini
            </button>
        </div>
    </div>

    <?php if ($isPaid): ?>
        <!-- INSTANT ACCESS PORTAL -->
        <div class="bg-gradient-to-br from-emerald-50 to-teal-50 border border-emerald-200 rounded-2xl p-6 sm:p-8 space-y-5">
            <div>
                <h2 class="text-xl font-extrabold text-emerald-950">🎉 Terima Kasih! Produk Digital Anda Siap Diakses</h2>
                <p class="text-sm text-emerald-800 mt-1">Simpan halaman ini atau gunakan menu <strong>Cek Pesanan</strong> kapan saja untuk mendownload ulang.</p>
            </div>

            <div class="space-y-4">
                <?php foreach ($items as $item): ?>
                    <div class="bg-white rounded-xl border border-emerald-200/80 p-5 shadow-sm space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <h3 class="font-bold text-slate-900 text-base"><?= e($item['product_title']) ?></h3>
                                <span class="text-xs text-slate-500">Harga: <?= format_rupiah($item['price']) ?></span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <?php if (!empty($item['delivery_file'])): ?>
                                    <a href="/download.php?order=<?= urlencode($order['order_code']) ?>&token=<?= urlencode($order['access_token']) ?>&product=<?= (int)$item['product_id'] ?>"
                                       class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold px-4 py-2.5 rounded-xl transition shadow-sm">
                                        ⬇️ Download File <?= $item['delivery_file_name'] ? '(' . e($item['delivery_file_name']) . ')' : '' ?>
                                    </a>
                                <?php endif; ?>

                                <?php if (!empty($item['delivery_link'])): ?>
                                    <a href="<?= e($item['delivery_link']) ?>" target="_blank" rel="noopener"
                                       class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-bold px-4 py-2.5 rounded-xl transition shadow-sm">
                                        🔗 Buka Link Produk ↗
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($item['delivery_note'])): ?>
                            <div class="bg-slate-50 border border-slate-100 rounded-lg p-3 text-xs sm:text-sm text-slate-700 whitespace-pre-line">
                                <strong class="block text-slate-900 mb-1">📌 Panduan Akses:</strong>
                                <?= e($item['delivery_note']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php else: ?>
        <!-- PAYMENT INSTRUCTIONS -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">
            <?php if ($order['payment_method'] === 'qrin'): ?>
                <?php $qrinNominal = (int)($order['qrin_amount'] ?: $order['total_amount']); ?>
                <div class="md:col-span-2 bg-white rounded-2xl border-2 border-teal-200 p-6 sm:p-8 shadow-sm">
                    <?php if (!empty($order['qrin_qris_data'])): ?>
                        <div class="max-w-md mx-auto text-center space-y-4">
                            <span class="inline-block text-xs font-extrabold uppercase tracking-wider bg-teal-100 text-teal-800 px-3 py-1 rounded-full">QRIS Pembayaran Otomatis</span>
                            <h2 class="text-xl font-extrabold text-slate-900">Scan QRIS untuk Membayar</h2>
                            <p class="text-sm text-slate-600">
                                Nominal Bayar: <strong class="text-lg text-teal-700"><?= format_rupiah($qrinNominal) ?></strong>
                            </p>

                            <div class="inline-block bg-white p-4 rounded-2xl border-2 border-slate-200 shadow-sm">
                                <div id="qrin-qrcode-box" class="flex items-center justify-center"></div>
                            </div>

                            <p class="text-xs text-slate-500">
                                Mendukung <strong>GoPay, OVO, DANA, ShopeePay, LinkAja, BCA Mobile, Livin' Mandiri, BRImo, BNI Mobile</strong>, dan semua aplikasi berlogo QRIS.
                            </p>

                            <div class="flex flex-wrap items-center justify-center gap-2.5 pt-1">
                                <button type="button" id="download-qris-btn"
                                        class="bg-slate-900 hover:bg-slate-800 text-white text-xs sm:text-sm font-bold px-4 py-2.5 rounded-xl transition">
                                    ⬇️ Simpan Gambar QRIS
                                </button>
                                <button type="button" onclick="window.location.reload()"
                                        class="bg-teal-50 hover:bg-teal-100 text-teal-800 text-xs sm:text-sm font-bold px-4 py-2.5 rounded-xl transition">
                                    🔄 Cek Status Sekarang
                                </button>
                            </div>

                            <?php if (!empty($order['qrin_validity'])): ?>
                                <p class="text-[11px] text-slate-400">Batas waktu bayar: <?= e($order['qrin_validity']) ?></p>
                            <?php endif; ?>
                            <p class="text-xs text-emerald-700 font-semibold animate-pulse">● Menunggu konfirmasi otomatis (halaman ini akan terbuka otomatis setelah dibayar)...</p>
                        </div>
                    <?php elseif (!empty($order['qrin_va_number'])): ?>
                        <div class="max-w-lg mx-auto text-center space-y-4">
                            <span class="inline-block text-xs font-extrabold uppercase tracking-wider bg-teal-100 text-teal-800 px-3 py-1 rounded-full">
                                <?= e($order['qrin_va_bank'] ?: 'Virtual Account') ?>
                            </span>
                            <h2 class="text-xl font-extrabold text-slate-900">Transfer ke Nomor Virtual Account</h2>
                            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-5 space-y-3">
                                <div>
                                    <span class="text-xs font-bold text-slate-500 uppercase block">Nomor Virtual Account</span>
                                    <div class="text-2xl sm:text-3xl font-extrabold tracking-wider text-slate-900 mt-1 select-all">
                                        <?= e($order['qrin_va_number']) ?>
                                    </div>
                                </div>
                                <button type="button" onclick="navigator.clipboard.writeText('<?= e($order['qrin_va_number']) ?>'); showToast('Nomor VA berhasil disalin!')"
                                        class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-xl transition">
                                    📋 Salin Nomor VA
                                </button>
                                <div class="pt-3 border-t border-slate-200 flex items-center justify-between text-sm">
                                    <span class="text-slate-500">Total Transfer:</span>
                                    <strong class="text-lg text-teal-700"><?= format_rupiah($qrinNominal) ?></strong>
                                </div>
                            </div>
                            <?php if (!empty($order['qrin_validity'])): ?>
                                <p class="text-[11px] text-slate-400">Batas waktu bayar: <?= e($order['qrin_validity']) ?></p>
                            <?php endif; ?>
                            <div class="pt-1">
                                <button type="button" onclick="window.location.reload()"
                                        class="bg-teal-50 hover:bg-teal-100 text-teal-800 text-sm font-bold px-5 py-2.5 rounded-xl transition">
                                    🔄 Cek Status Pembayaran
                                </button>
                            </div>
                            <p class="text-xs text-emerald-700 font-semibold animate-pulse">● Menunggu pembayaran otomatis (halaman akan refresh sendiri setelah lunas)...</p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php elseif ($order['payment_method'] === 'midtrans' && !empty($order['midtrans_snap_token'])): ?>
                <div class="md:col-span-2 bg-white rounded-2xl border-2 border-indigo-200 p-6 sm:p-8 text-center space-y-4 shadow-sm">
                    <h2 class="text-xl font-extrabold text-slate-900">Selesaikan Pembayaran Otomatis</h2>
                    <p class="text-sm text-slate-600 max-w-lg mx-auto">
                        Klik tombol di bawah untuk memilih metode pembayaran <strong>QRIS, GoPay, OVO, atau Virtual Account Bank</strong>. Setelah dibayar, refresh halaman ini untuk langsung membuka file produk.
                    </p>
                    <div class="flex flex-wrap justify-center gap-3 pt-2">
                        <button type="button" id="pay-midtrans-btn"
                                class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-7 py-3.5 rounded-xl shadow-lg shadow-indigo-600/20 transition text-base">
                            💳 Bayar Sekarang (<?= format_rupiah($order['total_amount']) ?>)
                        </button>
                        <button type="button" onclick="window.location.reload()"
                                class="bg-slate-100 hover:bg-slate-200 text-slate-800 font-semibold px-5 py-3.5 rounded-xl transition text-sm">
                            🔄 Cek Status Pembayaran
                        </button>
                    </div>
                </div>
            <?php else: ?>
                <!-- Manual Payment Info -->
                <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                    <h2 class="text-lg font-extrabold text-slate-900">1. Lakukan Pembayaran</h2>
                    <p class="text-sm text-slate-600">Transfer tepat sebesar <strong class="text-indigo-600"><?= format_rupiah($order['total_amount']) ?></strong> ke salah satu tujuan berikut:</p>

                    <?php if ($qrisImg !== ''): ?>
                        <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-center">
                            <p class="text-xs font-bold text-slate-700 mb-2">Scan QRIS Toko (Dukung Semua E-Wallet & M-Banking)</p>
                            <img src="/storage/uploads/qris/<?= e($qrisImg) ?>" alt="QRIS Pembayaran" class="max-w-[230px] mx-auto rounded-lg border border-slate-200">
                        </div>
                    <?php endif; ?>

                    <?php if ($bankInfo !== ''): ?>
                        <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-sm text-slate-800 whitespace-pre-line font-medium">
                            <?= e($bankInfo) ?>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Upload Proof & WhatsApp Confirm -->
                <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
                    <h2 class="text-lg font-extrabold text-slate-900">2. Konfirmasi Pembayaran</h2>

                    <?php if (!empty($order['payment_proof'])): ?>
                        <div class="bg-emerald-50 border border-emerald-200 rounded-xl p-4 text-sm text-emerald-800">
                            ✓ Bukti transfer sudah terupload. Sedang menunggu pengecekan Admin.
                        </div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data" class="space-y-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="upload_proof">
                        <label class="block text-xs font-bold text-slate-600">Upload Screenshot / Bukti Transfer (Opsional):</label>
                        <input type="file" name="payment_proof" accept=".jpg,.jpeg,.png,.webp,.pdf" required
                               class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-semibold">
                        <button type="submit" class="w-full bg-slate-900 hover:bg-slate-800 text-white font-bold py-2.5 px-4 rounded-xl text-sm transition">
                            📤 Upload Bukti Pembayaran
                        </button>
                    </form>

                    <div class="border-t border-slate-100 pt-4">
                        <p class="text-xs text-slate-500 mb-2">Ingin diproses lebih cepat? Konfirmasi langsung via WhatsApp Admin:</p>
                        <?php
                        $waText = "Halo Admin {$siteName}, saya sudah transfer untuk pesanan *{$order['order_code']}* sebesar *" . format_rupiah($order['total_amount']) . "* atas nama *{$order['customer_name']}*. Mohon diaktifkan akses produknya ya.";
                        ?>
                        <a href="https://wa.me/<?= e($waNumber) ?>?text=<?= urlencode($waText) ?>" target="_blank" rel="noopener"
                           class="block w-full text-center bg-emerald-600 hover:bg-emerald-700 text-white font-bold py-3 px-4 rounded-xl text-sm transition shadow-sm">
                            💬 Konfirmasi Lunas via WhatsApp
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Order Items Preview -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6">
            <h3 class="text-sm font-bold text-slate-700 mb-3">Item dalam Pesanan Ini:</h3>
            <ul class="divide-y divide-slate-100 text-sm">
                <?php foreach ($items as $item): ?>
                    <li class="py-2.5 flex justify-between">
                        <span class="font-medium text-slate-900"><?= e($item['product_title']) ?></span>
                        <span class="font-bold text-slate-700"><?= format_rupiah($item['price']) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>
</div>

<?php if (!empty($_GET['clear_cart'])): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.Cart) window.Cart.clear();
});
</script>
<?php endif; ?>

<?php if (!$isPaid && $order['payment_method'] === 'qrin'): ?>
    <?php if (!empty($order['qrin_qris_data'])): ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const box = document.getElementById('qrin-qrcode-box');
        if (box && typeof QRCode !== 'undefined') {
            new QRCode(box, {
                text: <?= json_encode($order['qrin_qris_data']) ?>,
                width: 240,
                height: 240,
                colorDark: '#0f172a',
                colorLight: '#ffffff',
                correctLevel: QRCode.CorrectLevel.M
            });
        }
        const dlBtn = document.getElementById('download-qris-btn');
        if (dlBtn) {
            dlBtn.addEventListener('click', function () {
                const canvas = box ? box.querySelector('canvas') : null;
                const img = box ? box.querySelector('img') : null;
                const dataUrl = canvas ? canvas.toDataURL('image/png') : (img ? img.src : '');
                if (!dataUrl) return;
                const a = document.createElement('a');
                a.href = dataUrl;
                a.download = 'QRIS-<?= e($order['order_code']) ?>.png';
                a.click();
            });
        }
    });
    </script>
    <?php endif; ?>

    <?php if ($order['payment_status'] === 'pending'): ?>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        const statusUrl = '/api/order-status?order=<?= urlencode($order['order_code']) ?>&token=<?= urlencode($order['access_token']) ?>';
        const timer = setInterval(async function () {
            try {
                const res = await fetch(statusUrl);
                const data = await res.json();
                if (data && data.status && data.status !== 'pending') {
                    clearInterval(timer);
                    window.location.reload();
                }
            } catch (e) {}
        }, 5000);
    });
    </script>
    <?php endif; ?>
<?php endif; ?>

<?php if (!$isPaid && $order['payment_method'] === 'midtrans' && !empty($order['midtrans_snap_token']) && $midtransClientKey !== ''): ?>
<script src="<?= e($snapJsUrl) ?>" data-client-key="<?= e($midtransClientKey) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const snapToken = <?= json_encode($order['midtrans_snap_token']) ?>;
    function triggerSnap() {
        if (typeof window.snap === 'undefined') return;
        window.snap.pay(snapToken, {
            onSuccess: function () { window.location.reload(); },
            onPending: function () { window.location.reload(); },
            onError: function () { alert('Pembayaran gagal atau dibatalkan.'); }
        });
    }
    const btn = document.getElementById('pay-midtrans-btn');
    if (btn) btn.addEventListener('click', triggerSnap);
    <?php if (!empty($_GET['pay'])): ?>
    setTimeout(triggerSnap, 400);
    <?php endif; ?>
});
</script>
<?php endif; ?>

<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
