<?php
$pageTitle = 'Halaman Tidak Ditemukan';
require ROOT_PATH . '/src/views/layouts/header.php';
?>
<div class="max-w-xl mx-auto px-4 py-20 text-center">
    <div class="text-6xl font-extrabold text-indigo-600 mb-3">404</div>
    <h1 class="text-2xl font-bold text-slate-900">Halaman atau Produk Tidak Ditemukan</h1>
    <p class="text-slate-500 text-sm mt-2">Link yang Anda buka mungkin salah atau produk sudah tidak tersedia.</p>
    <a href="/" class="inline-block mt-6 bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-6 py-3 rounded-xl transition">
        ← Kembali ke Katalog Toko
    </a>
</div>
<?php require ROOT_PATH . '/src/views/layouts/footer.php'; ?>
