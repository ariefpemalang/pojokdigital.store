</main>

<!-- Footer -->
<footer class="bg-white border-t border-slate-200 mt-16">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-8 items-start">
            <div>
                <div class="flex items-center gap-2 mb-3">
                    <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center font-extrabold">P</div>
                    <span class="font-extrabold text-lg text-slate-900"><?= e($siteName) ?></span>
                </div>
                <p class="text-sm text-slate-500 leading-relaxed max-w-sm">
                    <?= e(setting($pdo, 'site_tagline', 'Aset digital siap pakai untuk kreator, pebisnis, dan profesional.')) ?>
                </p>
            </div>
            <div>
                <h4 class="text-sm font-bold text-slate-900 mb-3">Menu Cepat</h4>
                <ul class="space-y-2 text-sm text-slate-600">
                    <li><a href="/#katalog" class="hover:text-indigo-600">Katalog Produk Digital</a></li>
                    <li><a href="/cek-pesanan" class="hover:text-indigo-600">Cek Pesanan & Download</a></li>
                    <li><a href="/checkout" class="hover:text-indigo-600">Halaman Checkout</a></li>
                    <li><a href="/admin" class="hover:text-indigo-600 text-slate-400">Login Admin</a></li>
                </ul>
            </div>
            <div>
                <h4 class="text-sm font-bold text-slate-900 mb-3">Butuh Bantuan?</h4>
                <p class="text-sm text-slate-500 mb-3">Ada kendala akses file atau mau konsultasi paket bundle?</p>
                <a href="https://wa.me/<?= e($waNumber) ?>?text=Halo%20Admin%20<?= urlencode($siteName) ?>%2C%20saya%20mau%20tanya%20tentang%20produk%20digital"
                   target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold px-4 py-2.5 rounded-xl transition">
                    <span>💬</span> Chat WhatsApp Admin
                </a>
            </div>
        </div>
        <div class="border-t border-slate-100 mt-8 pt-6 text-center text-xs text-slate-400">
            <?= e(setting($pdo, 'footer_text', '© ' . date('Y') . ' ' . $siteName)) ?>
        </div>
    </div>
</footer>

<script src="/assets/js/app.js"></script>
</body>
</html>
