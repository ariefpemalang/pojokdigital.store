<?php
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? 'save_settings';

    if ($action === 'save_settings') {
        $keys = [
            'site_name', 'site_tagline', 'hero_badge', 'hero_title', 'hero_subtitle',
            'whatsapp_number', 'footer_text', 'payment_mode', 'manual_bank_info',
            'qrin_token', 'qrin_validity_minutes',
            'midtrans_is_production', 'midtrans_merchant_id', 'midtrans_client_key', 'midtrans_server_key',
            'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_user', 'smtp_pass', 'smtp_from_email', 'smtp_from_name',
            'wa_provider', 'wa_custom_url', 'wa_api_token'
        ];

        $checkboxKeys = [
            'smtp_enabled', 'wa_enabled',
            'wa_notify_buyer_pending', 'wa_notify_admin_pending',
            'wa_notify_buyer_paid', 'wa_notify_admin_paid'
        ];

        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($keys as $k) {
            $val = trim((string)($_POST[$k] ?? ''));
            $stmt->execute([$k, $val]);
        }
        foreach ($checkboxKeys as $ck) {
            $stmt->execute([$ck, isset($_POST[$ck]) ? '1' : '0']);
        }

        // Upload static QRIS image if provided
        if (!empty($_FILES['qris_file']['name'])) {
            $up = handle_file_upload(
                $_FILES['qris_file'],
                ROOT_PATH . '/storage/uploads/qris',
                ['jpg', 'jpeg', 'png', 'webp'],
                5242880
            );
            if ($up['ok']) {
                $stmt->execute(['manual_qris_image', $up['stored_name']]);
            } else {
                set_flash('error', 'QRIS gagal diupload: ' . $up['error']);
                redirect_to('/admin/settings');
            }
        }

        if (!empty($_POST['remove_qris'])) {
            $stmt->execute(['manual_qris_image', '']);
        }

        // Reset cache metode QRIN agar sinkron ulang dengan token terbaru
        $stmt->execute(['qrin_methods_cached_at', '0']);

        set_flash('success', 'Pengaturan toko & pembayaran berhasil disimpan!');
        redirect_to('/admin/settings');
    }

    if ($action === 'sync_qrin') {
        $res = qrin_get_payment_methods($pdo, true);
        if ($res['ok']) {
            $count = count($res['methods']);
            set_flash('success', "Berhasil terhubung ke QRIN! Ditemukan {$count} metode pembayaran aktif.");
        } else {
            set_flash('error', 'Gagal sinkronisasi QRIN: ' . ($res['error'] ?? 'Periksa Token QRIN Anda.'));
        }
        redirect_to('/admin/settings');
    }

    if ($action === 'test_smtp') {
        $testEmail = trim((string)($_POST['test_email'] ?? ''));
        $siteName  = setting($pdo, 'site_name', 'Pojok Digital');
        $res = smtp_send_mail(
            $pdo,
            $testEmail,
            'Admin',
            "Tes Email SMTP — {$siteName}",
            "<p>Halo! Jika Anda menerima email ini, berarti konfigurasi <strong>SMTP Email Otomatis</strong> di <strong>{$siteName}</strong> sudah berjalan sempurna.</p>"
        );
        if ($res['ok']) {
            set_flash('success', "Email tes berhasil dikirim ke {$testEmail}! Cek Kotak Masuk / Spam.");
        } else {
            set_flash('error', 'Gagal kirim email tes: ' . $res['error']);
        }
        redirect_to('/admin/settings');
    }

    if ($action === 'test_wa') {
        $adminWa = setting($pdo, 'whatsapp_number');
        $siteName = setting($pdo, 'site_name', 'Pojok Digital');
        $res = whatsapp_send_message(
            $pdo,
            $adminWa,
            "✅ *Tes Notifikasi WA Berhasil!*\nWebsite *{$siteName}* sudah terhubung ke WhatsApp Gateway."
        );
        if ($res['ok']) {
            set_flash('success', "Pesan WhatsApp tes berhasil dikirim ke {$adminWa}!");
        } else {
            set_flash('error', 'Gagal kirim WA tes: ' . $res['error']);
        }
        redirect_to('/admin/settings');
    }

    if ($action === 'change_password') {
        $newPass = (string)($_POST['new_password'] ?? '');
        if (strlen($newPass) < 6) {
            set_flash('error', 'Password baru minimal 6 karakter.');
            redirect_to('/admin/settings');
        }
        $hash = password_hash($newPass, PASSWORD_DEFAULT);
        $pdo->prepare("UPDATE admins SET password_hash = ? WHERE id = ?")->execute([$hash, (int)$_SESSION['admin_id']]);
        set_flash('success', 'Password admin berhasil diperbarui.');
        redirect_to('/admin/settings');
    }
}

$adminTitle = 'Pengaturan Toko & Pembayaran';
require ROOT_PATH . '/src/admin/layout_top.php';

$webhookUrl     = base_url('/webhook/midtrans');
$qrinWebhookUrl = base_url('/webhook/qrin');
$qrisImg        = setting($pdo, 'manual_qris_image');
$qrinToken      = setting($pdo, 'qrin_token');
$qrinMethods    = [];
if ($qrinToken !== '') {
    $cachedM = json_decode(setting($pdo, 'qrin_methods_cache'), true);
    if (is_array($cachedM)) {
        $qrinMethods = $cachedM;
    }
}
?>

<div class="max-w-4xl space-y-6">
    <form method="POST" action="/admin/settings" enctype="multipart/form-data" class="space-y-6">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_settings">

        <!-- Storefront Identity -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <h2 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">🏪 Identitas Toko & Tampilan Depan</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Toko</label>
                    <input type="text" name="site_name" value="<?= e(setting($pdo, 'site_name')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nomor WhatsApp Admin (cth: 62812...)</label>
                    <input type="text" name="whatsapp_number" value="<?= e(setting($pdo, 'whatsapp_number')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tagline Toko</label>
                    <input type="text" name="site_tagline" value="<?= e(setting($pdo, 'site_tagline')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Badge Atas Hero</label>
                    <input type="text" name="hero_badge" value="<?= e(setting($pdo, 'hero_badge')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Judul Utama Hero</label>
                    <input type="text" name="hero_title" value="<?= e(setting($pdo, 'hero_title')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Subjudul Hero</label>
                    <textarea name="hero_subtitle" rows="2" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500"><?= e(setting($pdo, 'hero_subtitle')) ?></textarea>
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Teks Footer</label>
                    <input type="text" name="footer_text" value="<?= e(setting($pdo, 'footer_text')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
                </div>
            </div>
        </div>

        <!-- Payment Settings -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-5">
            <h2 class="text-base font-extrabold text-slate-900 border-b border-slate-100 pb-3">💳 Pengaturan Pembayaran</h2>

            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1.5">Mode Pembayaran Aktif di Checkout</label>
                <select name="payment_mode" class="w-full sm:w-96 px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl bg-white outline-none focus:border-indigo-500">
                    <?php $pm = setting($pdo, 'payment_mode', 'manual'); ?>
                    <option value="qrin" <?= $pm === 'qrin' ? 'selected' : '' ?>>⚡ QRIN Otomatis Saja (QRIS & Virtual Account)</option>
                    <option value="qrin_manual" <?= $pm === 'qrin_manual' ? 'selected' : '' ?>>⚡ QRIN Otomatis + Manual Cadangan (Disarankan)</option>
                    <option value="manual" <?= $pm === 'manual' ? 'selected' : '' ?>>🏦 Manual Saja (Transfer Bank & QRIS Toko)</option>
                    <option value="midtrans" <?= $pm === 'midtrans' ? 'selected' : '' ?>>Midtrans Otomatis Saja</option>
                    <option value="both" <?= $pm === 'both' ? 'selected' : '' ?>>Midtrans + Manual</option>
                    <option value="all" <?= $pm === 'all' ? 'selected' : '' ?>>Semua (QRIN + Midtrans + Manual)</option>
                </select>
            </div>

            <!-- QRIN Payment Gateway -->
            <div class="bg-teal-50/60 border border-teal-200 rounded-xl p-5 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-teal-950">🟢 QRIN Payment Gateway (qrin.web.id — QRIS & Virtual Account Otomatis)</h3>
                    <?php if ($qrinToken !== ''): ?>
                        <span class="text-xs font-bold text-teal-700 bg-teal-100 px-2.5 py-1 rounded-lg">Token Terpasang</span>
                    <?php endif; ?>
                </div>
                <div class="bg-white border border-teal-200 rounded-xl p-3 text-xs">
                    <span class="font-bold text-slate-700 block mb-1">URL Callback QRIN (Tempel di Dashboard QRIN &gt; Setting Merchant &gt; Kredensial API):</span>
                    <code class="text-teal-700 font-mono select-all"><?= e($qrinWebhookUrl) ?></code>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-bold text-slate-600 mb-1">Token QRIN (`token_qrin`)</label>
                        <input type="password" name="qrin_token" value="<?= e($qrinToken) ?>"
                               placeholder="Tempel token_qrin dari Setting Merchant > Kredensial API"
                               class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Masa Berlaku (Menit)</label>
                        <input type="number" name="qrin_validity_minutes" min="10" max="1440" value="<?= e(setting($pdo, 'qrin_validity_minutes', '180')) ?>"
                               class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none focus:border-teal-500">
                    </div>
                </div>
                <?php if (!empty($qrinMethods)): ?>
                    <div class="bg-white border border-teal-100 rounded-xl p-3">
                        <p class="text-xs font-bold text-slate-600 mb-2">Channel Aktif di Akun QRIN Anda (<?= count($qrinMethods) ?>):</p>
                        <div class="flex flex-wrap gap-2">
                            <?php foreach ($qrinMethods as $m): ?>
                                <span class="inline-flex items-center gap-1.5 text-xs font-semibold bg-teal-50 border border-teal-200 text-teal-900 px-2.5 py-1 rounded-lg">
                                    <?php if (!empty($m['logo_url'])): ?>
                                        <img src="<?= e($m['logo_url']) ?>" alt="" class="h-3.5 w-auto">
                                    <?php endif; ?>
                                    <?= e($m['payment_name'] ?? $m['payment_method']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Manual Bank & QRIS -->
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-4">
                <h3 class="text-sm font-bold text-slate-900">🏦 Rekening Bank & QRIS Statis (Untuk Pembayaran Manual)</h3>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Daftar Rekening / E-Wallet</label>
                    <textarea name="manual_bank_info" rows="3" class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none"><?= e(setting($pdo, 'manual_bank_info')) ?></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Upload Gambar QRIS Statis (Opsional)</label>
                    <input type="file" name="qris_file" accept=".jpg,.jpeg,.png,.webp"
                           class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-indigo-50 file:text-indigo-700 file:font-semibold">
                    <?php if ($qrisImg !== ''): ?>
                        <div class="mt-3 flex items-center gap-4">
                            <img src="/storage/uploads/qris/<?= e($qrisImg) ?>" alt="QRIS" class="w-24 rounded-lg border border-slate-200">
                            <label class="text-xs text-rose-600 font-semibold cursor-pointer">
                                <input type="checkbox" name="remove_qris" value="1"> Hapus gambar QRIS
                            </label>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Midtrans -->
            <div class="bg-indigo-50/50 border border-indigo-100 rounded-xl p-5 space-y-4">
                <h3 class="text-sm font-bold text-indigo-950">⚡ Midtrans Snap API (Otomatis QRIS, GoPay, OVO, Virtual Account)</h3>
                <div class="bg-white border border-indigo-200 rounded-xl p-3 text-xs">
                    <span class="font-bold text-slate-700 block mb-1">Payment Notification URL (Tempel di Dashboard Midtrans &gt; Settings &gt; Configuration):</span>
                    <code class="text-indigo-700 font-mono select-all"><?= e($webhookUrl) ?></code>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Mode Environment</label>
                        <select name="midtrans_is_production" class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none">
                            <?php $prodFlag = setting($pdo, 'midtrans_is_production', '0'); ?>
                            <option value="0" <?= $prodFlag === '0' ? 'selected' : '' ?>>Sandbox (Uji Coba)</option>
                            <option value="1" <?= $prodFlag === '1' ? 'selected' : '' ?>>Production (Live Terima Uang)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Merchant ID</label>
                        <input type="text" name="midtrans_merchant_id" value="<?= e(setting($pdo, 'midtrans_merchant_id')) ?>"
                               placeholder="G123456789" class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Client Key</label>
                        <input type="text" name="midtrans_client_key" value="<?= e(setting($pdo, 'midtrans_client_key')) ?>"
                               placeholder="Mid-client-..." class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Server Key</label>
                        <input type="password" name="midtrans_server_key" value="<?= e(setting($pdo, 'midtrans_server_key')) ?>"
                               placeholder="Mid-server-..." class="w-full px-3.5 py-2.5 text-sm bg-white border border-slate-300 rounded-xl outline-none">
                    </div>
                </div>
            </div>
        </div>

        <!-- Email Otomatis (SMTP) -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">📧 Email Otomatis ke Pembeli (SMTP)</h2>
                    <p class="text-xs text-slate-500">Kirim struk & tombol akses download otomatis ke email pembeli saat pesanan lunas.</p>
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-bold text-indigo-700 cursor-pointer">
                    <input type="checkbox" name="smtp_enabled" value="1" <?= setting($pdo, 'smtp_enabled', '0') === '1' ? 'checked' : '' ?> class="accent-indigo-600 w-4 h-4">
                    Aktifkan
                </label>
            </div>

            <div class="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-900">
                💡 <strong>Tips Pakai Gmail Gratis:</strong> Host <code>smtp.gmail.com</code>, Port <code>465</code>, Enkripsi <code>SSL</code>, Username isi alamat Gmail Anda, dan Password isi <strong>App Password 16 digit</strong> (bukan password login Gmail biasa — buat di Akun Google &gt; Keamanan &gt; Sandi Aplikasi).
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">SMTP Host</label>
                    <input type="text" name="smtp_host" value="<?= e(setting($pdo, 'smtp_host', 'smtp.gmail.com')) ?>"
                           placeholder="smtp.gmail.com" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Port</label>
                    <input type="number" name="smtp_port" value="<?= e(setting($pdo, 'smtp_port', '465')) ?>"
                           placeholder="465" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Enkripsi</label>
                    <?php $enc = setting($pdo, 'smtp_encryption', 'ssl'); ?>
                    <select name="smtp_encryption" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl bg-white outline-none">
                        <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL (Port 465)</option>
                        <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>TLS / STARTTLS (Port 587)</option>
                        <option value="none" <?= $enc === 'none' ? 'selected' : '' ?>>Tanpa Enkripsi (Port 25)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Username SMTP (Email)</label>
                    <input type="text" name="smtp_user" autocomplete="off" value="<?= e(setting($pdo, 'smtp_user')) ?>"
                           placeholder="emailanda@gmail.com" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Password SMTP / App Password</label>
                    <input type="password" name="smtp_pass" autocomplete="new-password" value="<?= e(setting($pdo, 'smtp_pass')) ?>"
                           placeholder="16 digit App Password atau password email" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Nama Pengirim</label>
                    <input type="text" name="smtp_from_name" value="<?= e(setting($pdo, 'smtp_from_name', 'Pojok Digital')) ?>"
                           class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Email Pengirim (Opsional, default sama dengan Username)</label>
                    <input type="email" name="smtp_from_email" value="<?= e(setting($pdo, 'smtp_from_email')) ?>"
                           placeholder="noreply@pojokdigital.store" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
            </div>
        </div>

        <!-- Notifikasi WhatsApp Otomatis -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-slate-900">💬 Notifikasi WhatsApp Otomatis</h2>
                    <p class="text-xs text-slate-500">Kirim pesan WA otomatis ke pembeli & admin saat order masuk maupun lunas (mendukung Fonnte & Custom API).</p>
                </div>
                <label class="inline-flex items-center gap-2 text-sm font-bold text-emerald-700 cursor-pointer">
                    <input type="checkbox" name="wa_enabled" value="1" <?= setting($pdo, 'wa_enabled', '0') === '1' ? 'checked' : '' ?> class="accent-emerald-600 w-4 h-4">
                    Aktifkan
                </label>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Provider WA Gateway</label>
                    <?php $wp = setting($pdo, 'wa_provider', 'fonnte'); ?>
                    <select name="wa_provider" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl bg-white outline-none">
                        <option value="fonnte" <?= $wp === 'fonnte' ? 'selected' : '' ?>>Fonnte (api.fonnte.com)</option>
                        <option value="custom" <?= $wp === 'custom' ? 'selected' : '' ?>>Custom Webhook / WA Gateway Sendiri</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">API Token Fonnte / Authorization</label>
                    <input type="password" name="wa_api_token" value="<?= e(setting($pdo, 'wa_api_token')) ?>"
                           placeholder="Tempel Token Device dari dashboard Fonnte" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="block text-xs font-bold text-slate-600 mb-1">URL Endpoint Custom (Hanya diisi jika pilih Custom Webhook)</label>
                    <input type="url" name="wa_custom_url" value="<?= e(setting($pdo, 'wa_custom_url')) ?>"
                           placeholder="https://wa-gateway-anda.com/send-message" class="w-full px-3.5 py-2.5 text-sm border border-slate-300 rounded-xl outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 text-xs font-semibold text-slate-700">
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="wa_notify_buyer_pending" value="1" <?= setting($pdo, 'wa_notify_buyer_pending', '1') === '1' ? 'checked' : '' ?> class="accent-emerald-600">
                    Kirim link pembayaran ke WA Pembeli saat checkout
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="wa_notify_admin_pending" value="1" <?= setting($pdo, 'wa_notify_admin_pending', '1') === '1' ? 'checked' : '' ?> class="accent-emerald-600">
                    Kirim notif ke WA Admin saat ada order baru
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="wa_notify_buyer_paid" value="1" <?= setting($pdo, 'wa_notify_buyer_paid', '1') === '1' ? 'checked' : '' ?> class="accent-emerald-600">
                    Kirim link akses/download ke WA Pembeli saat Lunas
                </label>
                <label class="flex items-center gap-2 cursor-pointer">
                    <input type="checkbox" name="wa_notify_admin_paid" value="1" <?= setting($pdo, 'wa_notify_admin_paid', '1') === '1' ? 'checked' : '' ?> class="accent-emerald-600">
                    Kirim notif cuan masuk ke WA Admin saat Lunas
                </label>
            </div>
        </div>

        <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold px-6 py-3 rounded-xl shadow-sm transition">
            💾 Simpan Semua Pengaturan
        </button>
    </form>

    <!-- Test Email SMTP & WhatsApp -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <form method="POST" action="/admin/settings" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_smtp">
            <h3 class="text-sm font-bold text-slate-900">✉️ Uji Coba Kirim Email (SMTP)</h3>
            <p class="text-xs text-slate-500">Simpan pengaturan SMTP di atas terlebih dahulu, lalu kirim email tes:</p>
            <div class="flex gap-2">
                <input type="email" name="test_email" required placeholder="emailtujuan@gmail.com"
                       class="flex-1 px-3 py-2 text-xs border border-slate-300 rounded-xl outline-none">
                <button type="submit" class="bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold px-4 py-2 rounded-xl transition">Kirim Tes</button>
            </div>
        </form>

        <form method="POST" action="/admin/settings" class="bg-white rounded-2xl border border-slate-200 p-5 space-y-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_wa">
            <h3 class="text-sm font-bold text-slate-900">📲 Uji Coba Kirim WhatsApp</h3>
            <p class="text-xs text-slate-500">Kirim pesan tes ke Nomor WhatsApp Admin (<strong><?= e(setting($pdo, 'whatsapp_number')) ?></strong>):</p>
            <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2.5 rounded-xl transition">
                Kirim WA Tes ke Nomor Admin Sekarang
            </button>
        </form>
    </div>

    <?php if ($qrinToken !== ''): ?>
        <form method="POST" action="/admin/settings" class="bg-teal-50 border border-teal-200 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="sync_qrin">
            <div>
                <h3 class="text-sm font-bold text-teal-950">Sinkronisasi Metode Pembayaran QRIN</h3>
                <p class="text-xs text-teal-800">Klik tombol di samping setelah menyimpan Token QRIN untuk menarik daftar QRIS & Virtual Account aktif dari akun Anda.</p>
            </div>
            <button type="submit" class="flex-shrink-0 bg-teal-600 hover:bg-teal-700 text-white font-bold px-4 py-2.5 rounded-xl text-xs sm:text-sm transition shadow-sm">
                🔄 Tes & Sinkronkan Channel QRIN
            </button>
        </form>
    <?php endif; ?>

    <!-- Change Admin Password -->
    <form method="POST" action="/admin/settings" class="bg-white rounded-2xl border border-slate-200 p-6 space-y-4">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="change_password">
        <h2 class="text-base font-extrabold text-slate-900">🔐 Ganti Password Admin</h2>
        <div class="flex flex-col sm:flex-row gap-3">
            <input type="password" name="new_password" required minlength="6" placeholder="Password baru (minimal 6 karakter)"
                   class="flex-1 px-4 py-2.5 text-sm border border-slate-300 rounded-xl outline-none focus:border-indigo-500">
            <button type="submit" class="bg-slate-900 hover:bg-slate-800 text-white font-bold px-5 py-2.5 rounded-xl text-sm transition">
                Perbarui Password
            </button>
        </div>
    </form>
</div>

<?php require ROOT_PATH . '/src/admin/layout_bottom.php'; ?>
