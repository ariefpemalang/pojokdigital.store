<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $code  = strtoupper(trim((string)($_POST['order_code'] ?? '')));
    $email = trim((string)($_POST['customer_email'] ?? ''));

    $stmt = $pdo->prepare("SELECT order_code, access_token FROM orders WHERE order_code = ? AND LOWER(customer_email) = LOWER(?) LIMIT 1");
    $stmt->execute([$code, $email]);
    $found = $stmt->fetch();

    if ($found) {
        redirect_to('/order/' . $found['order_code'] . '?token=' . $found['access_token']);
    }

    set_flash('error', 'Pesanan tidak ditemukan. Pastikan Kode Pesanan dan Email sesuai saat checkout.');
    redirect_to('/cek-pesanan');
}

$pageTitle = 'Cek Pesanan & Download Ulang';
require ROOT_PATH . '/src/views/layouts/header.php';
?>

<div class="max-w-lg mx-auto px-4 sm:px-6 py-12 sm:py-16">
    <div class="bg-white rounded-2xl border border-slate-200 p-6 sm:p-8 shadow-sm">
        <div class="text-center mb-6">
            <div class="w-12 h-12 rounded-2xl bg-indigo-50 text-indigo-600 flex items-center justify-center text-2xl mx-auto mb-3">🔎</div>
            <h1 class="text-2xl font-extrabold text-slate-900">Cek Pesanan & Akses Produk</h1>
            <p class="text-sm text-slate-500 mt-1">Masukkan Kode Pesanan dan Email yang Anda gunakan saat membeli.</p>
        </div>

        <form method="POST" action="/cek-pesanan" class="space-y-4">
            <?= csrf_field() ?>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Kode Pesanan</label>
                <input type="text" name="order_code" required placeholder="Contoh: PD-20261201-A1B2C3"
                       class="w-full px-4 py-2.5 text-sm uppercase border border-slate-300 rounded-xl focus:border-indigo-500 outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Email Pembeli</label>
                <input type="email" name="customer_email" required placeholder="nama@email.com"
                       class="w-full px-4 py-2.5 text-sm border border-slate-300 rounded-xl focus:border-indigo-500 outline-none">
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-bold py-3 px-4 rounded-xl transition shadow-sm">
                Buka Halaman Pesanan →
            </button>
        </form>
    </div>
</div>

<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
