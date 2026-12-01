# Pojok Digital Store

Aplikasi toko online **produk digital siap jual** berbasis **PHP 8.3 + MySQL**, dirancang khusus untuk kebutuhan homelab / VPS dengan **aaPanel + Nginx + Cloudflare Tunnel**.

Cocok untuk menjual:
- Tool & Prompt AI (Notion, link, panduan PDF)
- Template Canva & Template PowerPoint
- E-Book, Panduan, & Worksheet
- Link Video / Rekaman Kelas
- Paket Bundle / All-Access VIP Pass

---

## Fitur Utama
- **Etalase Katalog Modern:** Filter kategori, pencarian instan, pengurutan (Rekomendasi, Terlaris, Termurah, Terbaru), harga coret & badge promo.
- **Keranjang Belanja & Checkout Cepat:** Tanpa ongkir & tanpa kolom alamat rumah (cukup Nama, Email, No. WhatsApp).
- **Kupon Diskon:** Mendukung diskon persen (`%`) maupun nominal (`Rp`), minimal belanja, dan batas pemakaian.
- **Dual Payment Mode:**
  - **Manual:** QRIS statis + transfer bank + upload bukti bayar + tombol konfirmasi WhatsApp.
  - **Otomatis (Midtrans Snap API):** QRIS, GoPay, OVO, Virtual Account Bank + Webhook otomatis membuka akses download.
- **Portal Akses & Download Terproteksi:** File digital di `storage/protected/` hanya bisa diunduh lewat `download.php` jika status pesanan sudah **Lunas**.
- **Admin Panel (`/admin`):** Kelola produk, kategori, pesanan (1-klik Tandai Lunas + kirim link WA), kupon, dan pengaturan pembayaran.

---

## Panduan Deploy di aaPanel (PHP 8.3 + MySQL + Nginx)

### 1. Bersihkan Folder Website & Clone dari GitHub
Buka menu **Terminal** di aaPanel, lalu jalankan:
```bash
cd /www/wwwroot/pojokdigital.store
rm -rf * .htaccess .user.ini
git clone https://github.com/ariefpemalang/pojokdigital.store.git .
chown -R www:www /www/wwwroot/pojokdigital.store
chmod -R 755 /www/wwwroot/pojokdigital.store/storage /www/wwwroot/pojokdigital.store/config
```

### 2. Pastikan Pengaturan Nginx di aaPanel
Di aaPanel > **Website > `pojokdigital.store`**:
1. **PHP version:** Pilih `PHP-83` (atau minimal PHP 8.1).
2. **URL rewrite:** Pastikan rule berikut aktif (template `wordpress` bawaan aaPanel sudah mencakup baris `try_files` ini, dan tambahkan blok proteksi `storage/protected` di bawahnya):
   ```nginx
   location ^~ /storage/protected/ {
       deny all;
       return 403;
   }

   location / {
       try_files $uri $uri/ /index.php?$args;
   }
   ```
   *(Jangan lupa klik **Save**).*

### 3. Jalankan Web Installer
1. Buka browser dan akses: `https://pojokdigital.store`
2. Anda akan otomatis diarahkan ke halaman `/install.php`.
3. Isi detail **Database MySQL** dari menu **Databases** di aaPanel dan buat akun **Admin Toko**.
4. Klik **Pasang Sekarang** — selesai!

### 4. Masuk ke Admin Panel
- Buka: `https://pojokdigital.store/admin`
- Atur nomor WhatsApp toko, rekening bank / upload gambar QRIS statis, atau masukkan API Key **Midtrans** di menu **Pengaturan & Bayar**.
- Untuk Midtrans, tempel **Payment Notification URL** (`https://pojokdigital.store/webhook/midtrans`) di Dashboard Midtrans > *Settings > Configuration*.
