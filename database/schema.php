<?php
/**
 * Skema database MySQL & data awal Pojok Digital Store.
 */
function run_database_migrations(PDO $pdo, bool $seedDemo = true): void
{
    $queries = [
        "CREATE TABLE IF NOT EXISTS `settings` (
            `setting_key` VARCHAR(100) NOT NULL,
            `setting_value` TEXT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`setting_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `admins` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `username` VARCHAR(80) NOT NULL UNIQUE,
            `email` VARCHAR(150) NOT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `categories` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `name` VARCHAR(100) NOT NULL,
            `slug` VARCHAR(120) NOT NULL UNIQUE,
            `icon` VARCHAR(30) DEFAULT '📦',
            `description` VARCHAR(255) NULL,
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `products` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `category_id` INT UNSIGNED NULL,
            `title` VARCHAR(200) NOT NULL,
            `slug` VARCHAR(220) NOT NULL UNIQUE,
            `short_desc` VARCHAR(320) NULL,
            `description` MEDIUMTEXT NULL,
            `price` INT UNSIGNED NOT NULL DEFAULT 0,
            `original_price` INT UNSIGNED NULL DEFAULT NULL,
            `thumbnail_url` VARCHAR(500) NULL,
            `preview_url` VARCHAR(500) NULL,
            `badge_text` VARCHAR(50) NULL,
            `delivery_type` ENUM('file', 'link', 'both') NOT NULL DEFAULT 'link',
            `delivery_file` VARCHAR(255) NULL,
            `delivery_file_name` VARCHAR(255) NULL,
            `delivery_link` VARCHAR(700) NULL,
            `delivery_note` TEXT NULL,
            `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `sales_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_category` (`category_id`),
            KEY `idx_active_featured` (`is_active`, `is_featured`),
            CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `coupons` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(50) NOT NULL UNIQUE,
            `discount_type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
            `discount_value` INT UNSIGNED NOT NULL DEFAULT 0,
            `min_purchase` INT UNSIGNED NOT NULL DEFAULT 0,
            `max_uses` INT UNSIGNED NULL DEFAULT NULL,
            `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `is_active` TINYINT(1) NOT NULL DEFAULT 1,
            `expires_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `orders` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `order_code` VARCHAR(40) NOT NULL UNIQUE,
            `access_token` VARCHAR(64) NOT NULL,
            `customer_name` VARCHAR(120) NOT NULL,
            `customer_email` VARCHAR(150) NOT NULL,
            `customer_whatsapp` VARCHAR(30) NOT NULL,
            `subtotal` INT UNSIGNED NOT NULL DEFAULT 0,
            `discount_amount` INT UNSIGNED NOT NULL DEFAULT 0,
            `coupon_code` VARCHAR(50) NULL,
            `total_amount` INT UNSIGNED NOT NULL DEFAULT 0,
            `payment_method` VARCHAR(30) NOT NULL DEFAULT 'manual',
            `payment_status` ENUM('pending', 'paid', 'failed', 'expired') NOT NULL DEFAULT 'pending',
            `payment_proof` VARCHAR(255) NULL,
            `midtrans_snap_token` VARCHAR(255) NULL,
            `midtrans_transaction_id` VARCHAR(120) NULL,
            `qrin_channel` VARCHAR(30) NULL,
            `qrin_reference` VARCHAR(100) NULL,
            `qrin_va_bank` VARCHAR(100) NULL,
            `qrin_va_number` VARCHAR(100) NULL,
            `qrin_qris_data` TEXT NULL,
            `qrin_amount` INT UNSIGNED NULL,
            `qrin_validity` VARCHAR(60) NULL,
            `email_sent_at` DATETIME NULL DEFAULT NULL,
            `wa_paid_sent_at` DATETIME NULL DEFAULT NULL,
            `notes` TEXT NULL,
            `paid_at` DATETIME NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_order_lookup` (`order_code`, `customer_email`),
            KEY `idx_status` (`payment_status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;",

        "CREATE TABLE IF NOT EXISTS `order_items` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `order_id` INT UNSIGNED NOT NULL,
            `product_id` INT UNSIGNED NULL,
            `product_title` VARCHAR(200) NOT NULL,
            `price` INT UNSIGNED NOT NULL DEFAULT 0,
            `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
            PRIMARY KEY (`id`),
            KEY `idx_order_id` (`order_id`),
            CONSTRAINT `fk_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE,
            CONSTRAINT `fk_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;"
    ];

    foreach ($queries as $sql) {
        $pdo->exec($sql);
    }

    // Default settings
    $defaultSettings = [
        'site_name'               => 'Pojok Digital',
        'site_tagline'            => 'Aset Digital Siap Pakai untuk Kreator & Pebisnis',
        'hero_badge'              => '⚡ Akses Instan 24 Jam • Sekali Bayar Akses Selamanya',
        'hero_title'              => 'Kerja Lebih Cepat dengan Aset Digital Siap Pakai',
        'hero_subtitle'           => 'Temukan ribuan Template Canva, PowerPoint, Tool & Prompt AI, E-book, Worksheet, dan Link Video pilihan. Pilih produknya, bayar via QRIS/VA, dan langsung download otomatis.',
        'whatsapp_number'         => '6281234567890',
        'payment_mode'            => 'manual', // manual | midtrans | both
        'manual_bank_info'        => "Bank BCA: 1234567890 a.n. Admin Pojok Digital\nBank Mandiri: 0987654321 a.n. Admin Pojok Digital\nDANA / GoPay / OVO: 081234567890",
        'manual_qris_image'       => '',
        'midtrans_is_production'  => '0',
        'midtrans_merchant_id'    => '',
        'midtrans_client_key'     => '',
        'midtrans_server_key'     => '',
        'qrin_token'              => '',
        'qrin_validity_minutes'   => '180',
        'smtp_enabled'            => '0',
        'smtp_host'               => 'smtp.gmail.com',
        'smtp_port'               => '465',
        'smtp_encryption'         => 'ssl',
        'smtp_user'               => '',
        'smtp_pass'               => '',
        'smtp_from_email'         => '',
        'smtp_from_name'          => 'Pojok Digital',
        'wa_enabled'              => '0',
        'wa_provider'             => 'fonnte',
        'wa_custom_url'           => '',
        'wa_api_token'            => '',
        'wa_notify_buyer_pending' => '1',
        'wa_notify_admin_pending' => '1',
        'wa_notify_buyer_paid'    => '1',
        'wa_notify_admin_paid'    => '1',
        'schema_version'          => '3',
        'footer_text'             => '© ' . date('Y') . ' Pojok Digital Store. Semua aset digital berkualitas dalam satu tempat.',
    ];

    $stmt = $pdo->prepare("INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`) VALUES (:k, :v)");
    foreach ($defaultSettings as $key => $val) {
        $stmt->execute([':k' => $key, ':v' => $val]);
    }

    if (!$seedDemo) {
        return;
    }

    // Seed categories only if empty
    $catCount = (int)$pdo->query("SELECT COUNT(*) FROM `categories`")->fetchColumn();
    if ($catCount === 0) {
        $categories = [
            ['Tool & Prompt AI', 'tool-prompt-ai', '🤖', 'Kumpulan prompt ChatGPT/Midjourney, sistem otomasi, dan AI toolkit siap pakai', 1],
            ['Template Canva', 'template-canva', '🎨', 'Template feed Instagram, Reels, poster promosi, dan branding bisnis siap edit', 2],
            ['Template PowerPoint', 'template-powerpoint', '📊', 'Slide presentasi profesional, pitch deck, dan infografis animasi', 3],
            ['E-Book & Panduan', 'ebook-panduan', '📘', 'Panduan praktis digital marketing, cuan online, dan produktivitas', 4],
            ['Worksheet & Planner', 'worksheet-planner', '📝', 'Template Notion, Excel/Google Sheet keuangan, dan tracker harian', 5],
            ['Link Video & Kursus', 'link-video-kursus', '🎬', 'Akses video tutorial step-by-step dan rekaman kelas eksklusif', 6],
            ['Paket Bundle & VIP', 'paket-bundle-vip', '💎', 'Paket hemat borongan & akses semua produk sekaligus', 7],
        ];

        $catStmt = $pdo->prepare("INSERT INTO `categories` (`name`, `slug`, `icon`, `description`, `sort_order`) VALUES (?, ?, ?, ?, ?)");
        foreach ($categories as $c) {
            $catStmt->execute($c);
        }
    }

    // Seed demo products only if empty
    $prodCount = (int)$pdo->query("SELECT COUNT(*) FROM `products`")->fetchColumn();
    if ($prodCount === 0) {
        $catMap = [];
        foreach ($pdo->query("SELECT id, slug FROM `categories`") as $row) {
            $catMap[$row['slug']] = (int)$row['id'];
        }

        $demoProducts = [
            [
                $catMap['paket-bundle-vip'] ?? null,
                'ALL-ACCESS VIP PASS: Semua 500+ Aset Digital & Tool AI',
                'all-access-vip-pass-semua-aset-digital',
                'Akses penuh ke seluruh Template Canva, PowerPoint, Prompt AI, E-book, Worksheet, dan update produk baru selamanya!',
                "Dapatkan akses seumur hidup ke SELURUH koleksi produk di Pojok Digital Store hanya dengan sekali bayar.\n\nYang Anda dapatkan:\n- 250+ Template Canva Bisnis & Konten Kreator\n- 100+ Slide PowerPoint Pitch Deck & Presentasi Modern\n- 1.000+ Prompt ChatGPT & AI Workflow Bisnis\n- Semua E-Book Panduan & Worksheet Keuangan\n- Akses Video Tutorial & Update Produk Baru Gratis!\n\nCatatan: Ini produk demo bawaan installer. Anda dapat mengedit atau menggantinya di Dashboard Admin.",
                199000,
                750000,
                'https://images.unsplash.com/photo-1618005182384-a83a8bd57fbe?auto=format&fit=crop&w=900&q=80',
                '',
                'Best Deal -73%',
                'link',
                null,
                null,
                'https://drive.google.com/',
                'Silakan klik link di atas untuk mengakses folder VIP All-Access Google Drive Anda.',
                1,
                1,
                42
            ],
            [
                $catMap['tool-prompt-ai'] ?? null,
                '1.000+ Prompt ChatGPT & AI Toolkit untuk Konten & Jualan',
                '1000-prompt-chatgpt-ai-toolkit-konten-jualan',
                'Kumpulan prompt siap copy-paste untuk riset produk, bikin copywriting iklan, skrip TikTok, hingga ide konten harian.',
                "Berhenti bingung menatap layar kosong! Gunakan 1.000+ Prompt AI terstruktur yang sudah diuji untuk pasar Indonesia.\n\nCocok untuk:\n- Konten Kreator & Affiliate TikTok/Shopee\n- Pemilik UMKM & Online Shop\n- Copywriter & Social Media Specialist\n\nFormat akses: Workspace Notion rapi + PDF Panduan Penggunaan.",
                49000,
                149000,
                'https://images.unsplash.com/photo-1677442136019-21780ecad995?auto=format&fit=crop&w=900&q=80',
                '',
                'Terlaris',
                'link',
                null,
                null,
                'https://notion.so/',
                'Buka link Notion di atas lalu klik Duplicate di pojok kanan atas untuk menyimpan ke akun Anda.',
                1,
                1,
                87
            ],
            [
                $catMap['template-canva'] ?? null,
                '300+ Template Canva Feed IG, Story & Carousel Estetik',
                '300-template-canva-feed-ig-story-carousel',
                'Tinggal ganti teks dan foto produk Anda! Mendukung akun Canva Gratis maupun Pro.',
                "Desain feed Instagram dan konten promosi jadi profesional dalam hitungan menit tanpa perlu jago desain grafis.\n\nIsi Paket:\n- 150 Template Carousel Edukasi & Jualan\n- 100 Template Single Post Promo & Testimoni\n- 50 Template Story Interaktif\n\nFormat: File PDF berisi link template Canva (tinggal klik Use Template).",
                39000,
                120000,
                'https://images.unsplash.com/photo-1626785774573-4b799315345d?auto=format&fit=crop&w=900&q=80',
                '',
                'Siap Edit',
                'link',
                null,
                null,
                'https://www.canva.com/',
                'Klik link di atas untuk langsung menyalin template ke dashboard Canva Anda.',
                1,
                1,
                64
            ],
            [
                $catMap['template-powerpoint'] ?? null,
                'Mega Deck: 120+ Slide PowerPoint Pitch & Presentasi Modern',
                'mega-deck-120-slide-powerpoint-modern',
                'Slide presentasi bisnis, skripsi, laporan kantor, dan company profile lengkap dengan animasi & ikon vektor.',
                "Buat audiens dan klien terkesan dengan slide presentasi yang bersih, rapi, dan modern.\n\nFitur:\n- 120+ Variasi Layout Slide Unik (16:9 HD)\n- Infografis, Tabel Harga, Timeline, dan Mockup Perangkat\n- 100% Editable langsung di Microsoft PowerPoint\n\nFormat: File .PPTX siap edit.",
                45000,
                150000,
                'https://images.unsplash.com/photo-1551288049-bebda4e38f71?auto=format&fit=crop&w=900&q=80',
                '',
                'Pro Slide',
                'link',
                null,
                null,
                'https://drive.google.com/',
                'Unduh file .PPTX melalui tautan Google Drive di atas.',
                0,
                1,
                31
            ],
            [
                $catMap['ebook-panduan'] ?? null,
                'E-Book: Cetak Omset Pertama dari Produk Digital (Step-by-Step)',
                'ebook-cetak-omset-pertama-produk-digital',
                'Panduan lengkap riset ide, pengemasan produk, hingga strategi promosi organik tanpa modal iklan besar.',
                "Buku panduan praktis berbahasa Indonesia yang membedah strategi membangun mesin uang dari produk digital.\n\nDaftar Isi:\n1. Cara Menemukan Niche yang Pasti Laku\n2. Teknik Pricing & Bundling agar Margin Maksimal\n3. Funnel Organik TikTok, Reels & Threads\n4. Otomasi Pengiriman Produk Tanpa Ribet",
                29000,
                99000,
                'https://images.unsplash.com/photo-1544716278-ca5e3f4abd8c?auto=format&fit=crop&w=900&q=80',
                '',
                'Baru',
                'link',
                null,
                null,
                'https://drive.google.com/',
                'Download file E-Book PDF melalui tautan di atas.',
                0,
                1,
                29
            ],
            [
                $catMap['worksheet-planner'] ?? null,
                'Smart Finance & Content Planner Worksheet (Sheet + Notion)',
                'smart-finance-content-planner-worksheet',
                'Catat arus kas bisnis produk digital, target omset bulanan, dan kalender konten harian secara otomatis.',
                "Jangan sampai omset besar tapi uangnya tidak terlacak! Worksheet ini dirancang khusus untuk kreator & pebisnis online.\n\nTermasuk:\n- Dashboard Arus Kas & Profit Otomatis (Google Sheet & Excel)\n- Content Calendar Tracker (Ide -> Script -> Publish)\n- Target Omset & Expense Calculator",
                35000,
                95000,
                'https://images.unsplash.com/photo-1484480974693-6ca0a78fb36b?auto=format&fit=crop&w=900&q=80',
                '',
                'Populer',
                'link',
                null,
                null,
                'https://docs.google.com/spreadsheets/',
                'Pilih menu File > Make a Copy di Google Sheets agar bisa langsung Anda edit.',
                0,
                1,
                19
            ],
        ];

        $prodStmt = $pdo->prepare(
            "INSERT INTO `products` (
                `category_id`, `title`, `slug`, `short_desc`, `description`,
                `price`, `original_price`, `thumbnail_url`, `preview_url`, `badge_text`,
                `delivery_type`, `delivery_file`, `delivery_file_name`, `delivery_link`, `delivery_note`,
                `is_featured`, `is_active`, `sales_count`
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );
        foreach ($demoProducts as $p) {
            $prodStmt->execute($p);
        }

        // Seed 1 sample coupon
        $pdo->prepare("INSERT IGNORE INTO `coupons` (`code`, `discount_type`, `discount_value`, `min_purchase`, `is_active`) VALUES (?, ?, ?, ?, ?)")
            ->execute(['HEMAT20', 'percent', 20, 30000, 1]);
    }
}
