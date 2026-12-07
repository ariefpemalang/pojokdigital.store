<?php
/**
 * Fungsi bantuan umum, keamanan, format harga, dan upload file.
 */
function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function format_rupiah(int|float $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function slugify(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    return trim((string)$text, '-') ?: 'item-' . time();
}

function base_url(string $path = ''): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && str_contains(strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']), 'https'))
        || (isset($_SERVER['HTTP_CF_VISITOR']) && str_contains($_SERVER['HTTP_CF_VISITOR'], 'https'));

    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $cleanPath = '/' . ltrim($path, '/');

    return $path === '' ? "$scheme://$host" : "$scheme://$host$cleanPath";
}

function redirect_to(string $path): never
{
    $target = str_starts_with($path, 'http') ? $path : base_url($path);
    header('Location: ' . $target);
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf_token'])) {
        $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    $submitted = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!$submitted || !hash_equals(csrf_token(), (string)$submitted)) {
        http_response_code(403);
        exit('Permintaan tidak valid (CSRF token tidak cocok). Silakan refresh halaman.');
    }
}

function set_flash(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

function get_all_settings(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    foreach ($pdo->query("SELECT setting_key, setting_value FROM settings") as $row) {
        $cache[$row['setting_key']] = $row['setting_value'];
    }
    return $cache;
}

function setting(PDO $pdo, string $key, string $default = ''): string
{
    $all = get_all_settings($pdo);
    return (string)($all[$key] ?? $default);
}

function normalize_whatsapp(string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    if (str_starts_with($digits, '8')) {
        return '62' . $digits;
    }
    return $digits;
}

function handle_file_upload(array $file, string $targetDir, array $allowedExts, int $maxBytes = 52428800): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'empty' => true, 'error' => 'Tidak ada file dipilih.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'empty' => false, 'error' => 'Upload gagal (kode error: ' . $file['error'] . ').'];
    }
    if ($file['size'] > $maxBytes) {
        $maxMb = round($maxBytes / 1048576, 1);
        return ['ok' => false, 'empty' => false, 'error' => "Ukuran file maksimal {$maxMb} MB."];
    }

    $originalName = basename((string)$file['name']);
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'empty' => false, 'error' => 'Format file tidak diizinkan (.' . e($ext) . ').'];
    }

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destination = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['ok' => false, 'empty' => false, 'error' => 'Gagal menyimpan file ke server. Periksa izin folder storage/.'];
    }

    return [
        'ok'            => true,
        'stored_name'   => $storedName,
        'original_name' => $originalName,
    ];
}

function mark_order_paid(PDO $pdo, int $orderId, ?string $transactionId = null): void
{
    $stmt = $pdo->prepare("SELECT id, payment_status, coupon_code FROM orders WHERE id = ?");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order || $order['payment_status'] === 'paid') {
        return;
    }

    $pdo->beginTransaction();
    try {
        $upd = $pdo->prepare("UPDATE orders SET payment_status = 'paid', paid_at = NOW(), midtrans_transaction_id = COALESCE(?, midtrans_transaction_id) WHERE id = ?");
        $upd->execute([$transactionId, $orderId]);

        // Increment sales count per product
        $items = $pdo->prepare("SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL");
        $items->execute([$orderId]);
        $prodUpd = $pdo->prepare("UPDATE products SET sales_count = sales_count + ? WHERE id = ?");
        foreach ($items as $item) {
            $prodUpd->execute([(int)$item['quantity'], (int)$item['product_id']]);
        }

        // Increment coupon used count
        if (!empty($order['coupon_code'])) {
            $pdo->prepare("UPDATE coupons SET used_count = used_count + 1 WHERE code = ?")->execute([$order['coupon_code']]);
        }

        $pdo->commit();

        try {
            if (function_exists('notify_order_paid')) {
                notify_order_paid($pdo, $orderId);
            }
        } catch (Throwable $notifyErr) {
            // Jangan gagalkan status lunas jika SMTP/WA sedang bermasalah
        }
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function is_admin_logged_in(): bool
{
    return !empty($_SESSION['admin_id']);
}

function require_admin(): void
{
    if (!is_admin_logged_in()) {
        redirect_to('/admin/login');
    }
}

function ensure_schema_migrations(PDO $pdo): void
{
    $ver = (int)setting($pdo, 'schema_version', '1');
    if ($ver >= 3) {
        return;
    }

    try {
        if ($ver < 2) {
            $pdo->exec("ALTER TABLE `orders` MODIFY COLUMN `payment_method` VARCHAR(30) NOT NULL DEFAULT 'manual'");
        }

        $cols = [];
        foreach ($pdo->query("SHOW COLUMNS FROM `orders`") as $row) {
            $cols[$row['Field']] = true;
        }

        $addCols = [
            'qrin_channel'    => "ADD COLUMN `qrin_channel` VARCHAR(30) NULL AFTER `midtrans_transaction_id`",
            'qrin_reference'  => "ADD COLUMN `qrin_reference` VARCHAR(100) NULL AFTER `qrin_channel`",
            'qrin_va_bank'    => "ADD COLUMN `qrin_va_bank` VARCHAR(100) NULL AFTER `qrin_reference`",
            'qrin_va_number'  => "ADD COLUMN `qrin_va_number` VARCHAR(100) NULL AFTER `qrin_va_bank`",
            'qrin_qris_data'  => "ADD COLUMN `qrin_qris_data` TEXT NULL AFTER `qrin_va_number`",
            'qrin_amount'     => "ADD COLUMN `qrin_amount` INT UNSIGNED NULL AFTER `qrin_qris_data`",
            'qrin_validity'   => "ADD COLUMN `qrin_validity` VARCHAR(60) NULL AFTER `qrin_amount`",
            'email_sent_at'   => "ADD COLUMN `email_sent_at` DATETIME NULL DEFAULT NULL AFTER `qrin_validity`",
            'wa_paid_sent_at' => "ADD COLUMN `wa_paid_sent_at` DATETIME NULL DEFAULT NULL AFTER `email_sent_at`",
        ];

        foreach ($addCols as $col => $sqlPart) {
            if (!isset($cols[$col])) {
                $pdo->exec("ALTER TABLE `orders` $sqlPart");
            }
        }

        $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->execute(['schema_version', '3']);
    } catch (Throwable $e) {
        // Ignore non-fatal migration race
    }
}
