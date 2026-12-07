<?php
$paymentMode   = setting($pdo, 'payment_mode', 'manual');
$midtransReady = trim(setting($pdo, 'midtrans_server_key')) !== '' && trim(setting($pdo, 'midtrans_client_key')) !== '';
$qrinReady     = trim(setting($pdo, 'qrin_token')) !== '';

$qrinEnabled     = in_array($paymentMode, ['qrin', 'qrin_manual', 'all'], true) && $qrinReady;
$midtransEnabled = in_array($paymentMode, ['midtrans', 'both', 'all'], true) && $midtransReady;
$manualEnabled   = in_array($paymentMode, ['manual', 'qrin_manual', 'both', 'all'], true) || (!$qrinEnabled && !$midtransEnabled);

$qrinChannels = [];
if ($qrinEnabled) {
    $qrinRes = qrin_get_payment_methods($pdo);
    $qrinChannels = !empty($qrinRes['methods']) ? $qrinRes['methods'] : [
        ['payment_method' => 'qris', 'payment_name' => 'QRIS (Semua E-Wallet & M-Banking)', 'logo_url' => ''],
    ];
}

// Handle Checkout POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $name     = trim((string)($_POST['customer_name'] ?? ''));
    $email    = trim((string)($_POST['customer_email'] ?? ''));
    $wa       = normalize_whatsapp(trim((string)($_POST['customer_whatsapp'] ?? '')));
    $couponIn = strtoupper(trim((string)($_POST['coupon_code'] ?? '')));
    $method   = trim((string)($_POST['payment_method'] ?? 'manual'));
    $rawIds   = json_decode((string)($_POST['product_ids'] ?? '[]'), true);

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($wa) < 9) {
        set_flash('error', 'Mohon isi Nama Lengkap, Email yang valid, dan Nomor WhatsApp aktif.');
        redirect_to('/checkout');
    }

    if (!is_array($rawIds) || empty($rawIds)) {
        set_flash('error', 'Keranjang Anda kosong. Silakan pilih produk terlebih dahulu.');
        redirect_to('/#katalog');
    }

    $productIds = array_values(array_unique(array_filter(array_map('intval', $rawIds), fn($v) => $v > 0)));
    if (empty($productIds)) {
        set_flash('error', 'Produk tidak valid.');
        redirect_to('/checkout');
    }

    // Fetch authoritative prices from DB
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare("SELECT id, title, price FROM products WHERE is_active = 1 AND id IN ($placeholders)");
    $stmt->execute($productIds);
    $dbProducts = $stmt->fetchAll();

    if (empty($dbProducts)) {
        set_flash('error', 'Produk tidak ditemukan atau sudah tidak tersedia.');
        redirect_to('/#katalog');
    }

    $subtotal = 0;
    foreach ($dbProducts as $p) {
        $subtotal += (int)$p['price'];
    }

    // Validate coupon if provided
    $discount = 0;
    $appliedCoupon = null;
    if ($couponIn !== '') {
        $cStmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1");
        $cStmt->execute([$couponIn]);
        $coupon = $cStmt->fetch();

        if ($coupon) {
            $notExpired = empty($coupon['expires_at']) || strtotime($coupon['expires_at']) > time();
            $underLimit = empty($coupon['max_uses']) || (int)$coupon['used_count'] < (int)$coupon['max_uses'];
            $meetsMin   = $subtotal >= (int)$coupon['min_purchase'];

            if ($notExpired && $underLimit && $meetsMin) {
                $appliedCoupon = $coupon['code'];
                if ($coupon['discount_type'] === 'percent') {
                    $discount = (int)floor($subtotal * ((int)$coupon['discount_value'] / 100));
                } else {
                    $discount = (int)$coupon['discount_value'];
                }
                $discount = min($discount, $subtotal);
            }
        }
    }

    $totalAmount = max(0, $subtotal - $discount);

    // Determine payment method
    $chosenMethod = 'manual';
    $qrinChannel  = null;

    if (str_starts_with($method, 'qrin:') && $qrinEnabled) {
        $chosenMethod = 'qrin';
        $qrinChannel  = preg_replace('/[^a-z0-9_]/', '', strtolower(substr($method, 5))) ?: 'qris';
    } elseif ($method === 'midtrans' && $midtransEnabled) {
        $chosenMethod = 'midtrans';
    }

    $orderCode   = 'PD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
    $accessToken = bin2hex(random_bytes(24));

    $pdo->beginTransaction();
    try {
        $insOrder = $pdo->prepare(
            "INSERT INTO orders (order_code, access_token, customer_name, customer_email, customer_whatsapp, subtotal, discount_amount, coupon_code, total_amount, payment_method, qrin_channel, payment_status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')"
        );
        $insOrder->execute([
            $orderCode,
            $accessToken,
            $name,
            $email,
            $wa,
            $subtotal,
            $discount,
            $appliedCoupon,
            $totalAmount,
            $chosenMethod,
            $qrinChannel,
        ]);
        $orderId = (int)$pdo->lastInsertId();

        $insItem = $pdo->prepare("INSERT INTO order_items (order_id, product_id, product_title, price, quantity) VALUES (?, ?, ?, ?, 1)");
        $orderItems = [];
        foreach ($dbProducts as $p) {
            $insItem->execute([$orderId, (int)$p['id'], $p['title'], (int)$p['price']]);
            $orderItems[] = [
                'product_id'    => (int)$p['id'],
                'product_title' => $p['title'],
                'price'         => (int)$p['price'],
                'quantity'      => 1,
            ];
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        set_flash('error', 'Terjadi kesalahan saat membuat pesanan. Silakan coba lagi.');
        redirect_to('/checkout');
    }

    // Free order (100% discount or price 0) -> instant paid!
    if ($totalAmount === 0) {
        mark_order_paid($pdo, $orderId, 'FREE-ORDER');
        redirect_to('/order/' . $orderCode . '?token=' . $accessToken . '&clear_cart=1');
    }

    // Create QRIN Transaction if chosen
    if ($chosenMethod === 'qrin') {
        $orderRow = [
            'order_code'        => $orderCode,
            'customer_name'     => $name,
            'customer_email'    => $email,
            'customer_whatsapp' => $wa,
            'discount_amount'   => $discount,
            'total_amount'      => $totalAmount,
        ];
        $qrinCreate = qrin_create_transaction($pdo, $orderRow, $orderItems, (string)$qrinChannel);
        if ($qrinCreate['ok']) {
            $qd = $qrinCreate['data'];
            $pdo->prepare(
                "UPDATE orders SET qrin_va_bank = ?, qrin_va_number = ?, qrin_qris_data = ?, qrin_amount = ?, qrin_validity = ? WHERE id = ?"
            )->execute([
                $qd['va_bank'] ?? null,
                $qd['va_number'] ?? null,
                $qd['qris_data'] ?? null,
                isset($qd['amount_value']) ? (int)$qd['amount_value'] : $totalAmount,
                $qd['validity'] ?? null,
                $orderId,
            ]);
            try { notify_order_created($pdo, $orderId); } catch (Throwable $e) {}
            redirect_to('/order/' . $orderCode . '?token=' . $accessToken . '&clear_cart=1');
        } else {
            // Hapus draft order gagal agar pembeli bisa pilih metode lain
            $pdo->prepare("DELETE FROM orders WHERE id = ?")->execute([$orderId]);
            set_flash('error', 'QRIN error: ' . $qrinCreate['error']);
            redirect_to('/checkout');
        }
    }

    // Create Midtrans Snap Token if chosen
    if ($chosenMethod === 'midtrans') {
        $orderRow = [
            'order_code'        => $orderCode,
            'access_token'      => $accessToken,
            'customer_name'     => $name,
            'customer_email'    => $email,
            'customer_whatsapp' => $wa,
            'discount_amount'   => $discount,
            'coupon_code'       => $appliedCoupon,
            'total_amount'      => $totalAmount,
        ];
        $snap = midtrans_create_snap_token($pdo, $orderRow, $orderItems);
        if ($snap['ok']) {
            $pdo->prepare("UPDATE orders SET midtrans_snap_token = ? WHERE id = ?")->execute([$snap['token'], $orderId]);
            try { notify_order_created($pdo, $orderId); } catch (Throwable $e) {}
            redirect_to('/order/' . $orderCode . '?token=' . $accessToken . '&clear_cart=1&pay=1');
        } else {
            set_flash('error', 'Midtrans error: ' . $snap['error'] . '. Pesanan dialihkan ke halaman pembayaran.');
        }
    }

    try { notify_order_created($pdo, $orderId); } catch (Throwable $e) {}
    redirect_to('/order/' . $orderCode . '?token=' . $accessToken . '&clear_cart=1');
}

$pageTitle = 'Checkout Pembayaran';
require ROOT_PATH . '/src/views/layouts/header.php';
?>

<div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12">
    <div class="mb-6">
        <a href="/#katalog" class="text-sm font-semibold text-indigo-600 hover:underline">← Tambah Produk Lain</a>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900 mt-2">Checkout Cepat (Tanpa Ongkir)</h1>
        <p class="text-sm text-slate-500 mt-1">Isi data singkat di bawah ini untuk menerima link download & akses produk Anda.</p>
    </div>

    <div id="checkout-empty" class="hidden bg-white rounded-2xl border border-slate-200 p-12 text-center">
        <div class="text-5xl mb-3">🛒</div>
        <h2 class="text-xl font-bold text-slate-900">Keranjang Anda masih kosong</h2>
        <p class="text-sm text-slate-500 mt-1">Pilih minimal 1 produk digital di katalog terlebih dahulu.</p>
        <a href="/#katalog" class="inline-block mt-5 bg-indigo-600 text-white font-bold px-6 py-3 rounded-xl">Lihat Katalog Produk</a>
    </div>

    <form id="checkout-form" method="POST" action="/checkout" class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
        <?= csrf_field() ?>
        <input type="hidden" name="product_ids" id="checkout-product-ids" value="[]">
        <input type="hidden" name="coupon_code" id="checkout-coupon-hidden" value="">

        <!-- Left Form -->
        <div class="lg:col-span-7 space-y-6">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3">1. Data Pembeli & Pengiriman Link</h2>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nama Lengkap *</label>
                    <input type="text" name="customer_name" required placeholder="Contoh: Budi Santoso"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none">
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Alamat Email Aktif *</label>
                    <input type="email" name="customer_email" required placeholder="nama@email.com"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none">
                    <p class="text-xs text-slate-400 mt-1">Digunakan untuk cek pesanan dan memulihkan link download jika hilang.</p>
                </div>

                <div>
                    <label class="block text-sm font-semibold text-slate-700 mb-1.5">Nomor WhatsApp *</label>
                    <input type="tel" name="customer_whatsapp" required placeholder="081234567890"
                           class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 focus:ring-2 focus:ring-indigo-100 outline-none">
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
                <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3">2. Metode Pembayaran</h2>

                <div class="space-y-2.5" id="payment-methods-list">
                    <?php if ($qrinEnabled): ?>
                        <?php foreach ($qrinChannels as $idx => $ch):
                            $chCode  = (string)($ch['payment_method'] ?? 'qris');
                            $chName  = (string)($ch['payment_name'] ?? strtoupper($chCode));
                            $chLogo  = (string)($ch['logo_url'] ?? '');
                            $minAmt  = ($chCode === 'qris') ? 1000 : 10000;
                            $checked = ($idx === 0) ? 'checked' : '';
                        ?>
                            <label class="qrin-method-option flex items-center justify-between gap-3 p-3.5 border-2 <?= $idx === 0 ? 'border-teal-300 bg-teal-50/40' : 'border-slate-200' ?> rounded-xl cursor-pointer hover:border-teal-400 transition"
                                   data-min="<?= $minAmt ?>">
                                <div class="flex items-center gap-3">
                                    <input type="radio" name="payment_method" value="qrin:<?= e($chCode) ?>" <?= $checked ?> class="accent-teal-600">
                                    <?php if ($chLogo !== ''): ?>
                                        <img src="<?= e($chLogo) ?>" alt="<?= e($chName) ?>" class="h-6 w-auto object-contain">
                                    <?php endif; ?>
                                    <div>
                                        <span class="font-bold text-slate-900 text-sm block"><?= e($chName) ?></span>
                                        <span class="text-[11px] text-teal-700 font-medium method-note">⚡ Verifikasi Otomatis 24 Jam (Instan)</span>
                                    </div>
                                </div>
                                <span class="text-[10px] font-extrabold uppercase bg-teal-100 text-teal-800 px-2 py-0.5 rounded-md flex-shrink-0">Otomatis</span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <?php if ($midtransEnabled): ?>
                        <label class="flex items-start gap-3 p-4 border-2 border-indigo-200 bg-indigo-50/40 rounded-xl cursor-pointer hover:border-indigo-400 transition">
                            <input type="radio" name="payment_method" value="midtrans" <?= !$qrinEnabled ? 'checked' : '' ?> class="mt-1 accent-indigo-600">
                            <div>
                                <span class="font-bold text-slate-900 text-sm block">⚡ Pembayaran Otomatis Midtrans (QRIS, GoPay, OVO, VA)</span>
                                <span class="text-xs text-slate-500">Verifikasi otomatis 24 jam — akses produk langsung terbuka setelah bayar.</span>
                            </div>
                        </label>
                    <?php endif; ?>

                    <?php if ($manualEnabled): ?>
                        <label class="flex items-start gap-3 p-4 border border-slate-200 rounded-xl cursor-pointer hover:border-indigo-400 transition">
                            <input type="radio" name="payment_method" value="manual" <?= (!$qrinEnabled && !$midtransEnabled) ? 'checked' : '' ?> class="mt-1 accent-indigo-600">
                            <div>
                                <span class="font-bold text-slate-900 text-sm block">🏦 Transfer Bank / QRIS Manual</span>
                                <span class="text-xs text-slate-500">Transfer ke rekening/QRIS toko lalu upload bukti transfer atau konfirmasi WhatsApp.</span>
                            </div>
                        </label>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Right Order Summary -->
        <div class="lg:col-span-5">
            <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5 lg:sticky lg:top-24">
                <h2 class="text-lg font-bold text-slate-900 border-b border-slate-100 pb-3">Ringkasan Pesanan</h2>

                <div id="checkout-items" class="space-y-3 max-h-72 overflow-y-auto pr-1"></div>

                <!-- Coupon Box -->
                <div class="pt-3 border-t border-slate-100">
                    <label class="block text-xs font-bold text-slate-600 mb-1.5">Punya Kode Kupon Diskon?</label>
                    <div class="flex gap-2">
                        <input type="text" id="coupon-input" placeholder="Masukkan kode (cth: HEMAT20)"
                               class="flex-1 px-3 py-2 text-sm uppercase border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                        <button type="button" id="apply-coupon-btn"
                                class="bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-4 py-2 rounded-xl transition">
                            Terapkan
                        </button>
                    </div>
                    <p id="coupon-feedback" class="text-xs mt-1.5 hidden"></p>
                </div>

                <div class="space-y-2 pt-3 border-t border-slate-100 text-sm">
                    <div class="flex justify-between text-slate-600">
                        <span>Subtotal</span>
                        <span id="summary-subtotal" class="font-semibold">Rp 0</span>
                    </div>
                    <div id="discount-row" class="hidden flex justify-between text-emerald-600 font-semibold">
                        <span>Diskon Kupon</span>
                        <span id="summary-discount">- Rp 0</span>
                    </div>
                    <div class="flex justify-between text-lg font-extrabold text-slate-900 pt-2 border-t border-slate-100">
                        <span>Total Bayar</span>
                        <span id="summary-total" class="text-indigo-600">Rp 0</span>
                    </div>
                </div>

                <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3.5 px-5 rounded-xl shadow-md shadow-indigo-600/20 transition text-base">
                    Buat Pesanan & Bayar →
                </button>
                <p class="text-[11px] text-center text-slate-400">🔒 Transaksi aman & file dijamin dapat diakses setelah pembayaran lunas.</p>
            </div>
        </div>
    </form>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const cart = window.Cart ? window.Cart.getAll() : [];
    const form = document.getElementById('checkout-form');
    const emptyBox = document.getElementById('checkout-empty');

    if (!cart.length) {
        form.classList.add('hidden');
        emptyBox.classList.remove('hidden');
        return;
    }

    const idsInput = document.getElementById('checkout-product-ids');
    const itemsBox = document.getElementById('checkout-items');
    const subEl = document.getElementById('summary-subtotal');
    const discRow = document.getElementById('discount-row');
    const discEl = document.getElementById('summary-discount');
    const totEl = document.getElementById('summary-total');

    let subtotal = 0;
    const ids = [];

    const esc = s => String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    const fmt = n => 'Rp ' + Number(n || 0).toLocaleString('id-ID');

    itemsBox.innerHTML = cart.map(item => {
        subtotal += Number(item.price);
        ids.push(item.id);
        return `
            <div class="flex items-start justify-between gap-3 text-sm bg-slate-50 p-3 rounded-xl">
                <div>
                    <p class="font-semibold text-slate-900 leading-snug">${esc(item.title)}</p>
                    <span class="text-xs text-slate-500">${esc(item.category)}</span>
                </div>
                <span class="font-bold text-slate-900 flex-shrink-0">${fmt(item.price)}</span>
            </div>
        `;
    }).join('');

    idsInput.value = JSON.stringify(ids);
    subEl.textContent = fmt(subtotal);
    totEl.textContent = fmt(subtotal);

    function refreshMethodLimits(currentTotal) {
        const opts = document.querySelectorAll('.qrin-method-option');
        opts.forEach(opt => {
            const min = Number(opt.dataset.min || 0);
            const radio = opt.querySelector('input[type="radio"]');
            const note = opt.querySelector('.method-note');
            if (!radio) return;

            if (currentTotal > 0 && currentTotal < min) {
                radio.disabled = true;
                opt.classList.add('opacity-50', 'pointer-events-none');
                if (note) note.textContent = 'Minimal transaksi ' + fmt(min);
                if (radio.checked) {
                    radio.checked = false;
                    const fallback = document.querySelector('input[name="payment_method"]:not(:disabled)');
                    if (fallback) fallback.checked = true;
                }
            } else {
                radio.disabled = false;
                opt.classList.remove('opacity-50', 'pointer-events-none');
                if (note) note.textContent = '⚡ Verifikasi Otomatis 24 Jam (Instan)';
            }
        });
    }

    refreshMethodLimits(subtotal);

    document.getElementById('apply-coupon-btn').addEventListener('click', async function () {
        const code = document.getElementById('coupon-input').value.trim().toUpperCase();
        const fb = document.getElementById('coupon-feedback');
        if (!code) return;

        fb.classList.remove('hidden', 'text-rose-600', 'text-emerald-600');
        fb.textContent = 'Memeriksa kupon...';

        try {
            const res = await fetch('/api/check-coupon?code=' + encodeURIComponent(code) + '&subtotal=' + subtotal);
            const data = await res.json();
            if (data.valid) {
                document.getElementById('checkout-coupon-hidden').value = data.code;
                discRow.classList.remove('hidden');
                discEl.textContent = '- ' + fmt(data.discount);
                totEl.textContent = fmt(data.total);
                refreshMethodLimits(data.total);
                fb.classList.add('text-emerald-600');
                fb.textContent = '✓ ' + data.message;
            } else {
                document.getElementById('checkout-coupon-hidden').value = '';
                discRow.classList.add('hidden');
                totEl.textContent = fmt(subtotal);
                refreshMethodLimits(subtotal);
                fb.classList.add('text-rose-600');
                fb.textContent = '✕ ' + (data.message || 'Kupon tidak berlaku.');
            }
        } catch (err) {
            fb.classList.add('text-rose-600');
            fb.textContent = 'Gagal memeriksa kupon.';
        }
    });
});
</script>

<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
