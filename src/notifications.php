<?php
/**
 * Layanan notifikasi otomatis: Email SMTP (tanpa library eksternal) & WhatsApp (Fonnte / Custom API).
 */

function smtp_read_response($fp): array
{
    $data = '';
    $code = 0;
    while ($line = fgets($fp, 515)) {
        $data .= $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            $code = (int)substr($line, 0, 3);
            break;
        }
    }
    return ['code' => $code, 'raw' => trim($data)];
}

function smtp_send_cmd($fp, string $cmd, array $expectedCodes, ?string $label = null): array
{
    fwrite($fp, $cmd . "\r\n");
    $res = smtp_read_response($fp);
    if (!in_array($res['code'], $expectedCodes, true)) {
        $cmdName = $label ?? $cmd;
        return ['ok' => false, 'error' => "SMTP error saat '$cmdName': " . ($res['raw'] ?: 'Tidak ada respon')];
    }
    return ['ok' => true, 'res' => $res];
}

function smtp_send_mail(PDO $pdo, string $toEmail, string $toName, string $subject, string $htmlBody): array
{
    $host       = trim(setting($pdo, 'smtp_host'));
    $port       = (int)setting($pdo, 'smtp_port', '465');
    $encryption = strtolower(trim(setting($pdo, 'smtp_encryption', 'ssl')));
    $user       = trim(setting($pdo, 'smtp_user'));
    $pass       = trim((string)setting($pdo, 'smtp_pass'));
    if (stripos($host, 'gmail.com') !== false) {
        $pass = preg_replace('/\s+/', '', $pass);
    }
    $fromEmail  = trim(setting($pdo, 'smtp_from_email')) ?: $user;
    $fromName   = trim(setting($pdo, 'smtp_from_name')) ?: setting($pdo, 'site_name', 'Pojok Digital');

    if ($host === '' || $user === '' || $pass === '' || $fromEmail === '') {
        return ['ok' => false, 'error' => 'Konfigurasi SMTP belum lengkap.'];
    }

    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Alamat email tujuan tidak valid.'];
    }

    $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'allow_self_signed' => true,
        ],
    ]);

    $fp = @stream_socket_client($remote, $errno, $errstr, 8, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return ['ok' => false, 'error' => "Gagal terhubung ke SMTP ($host:$port): $errstr"];
    }
    stream_set_timeout($fp, 8);

    try {
        $greeting = smtp_read_response($fp);
        if ($greeting['code'] !== 220) {
            return ['ok' => false, 'error' => 'SMTP tidak siap: ' . $greeting['raw']];
        }

        $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $r = smtp_send_cmd($fp, "EHLO $ehloHost", [250]);
        if (!$r['ok']) return $r;

        if ($encryption === 'tls') {
            $r = smtp_send_cmd($fp, 'STARTTLS', [220]);
            if (!$r['ok']) return $r;
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return ['ok' => false, 'error' => 'Gagal mengaktifkan enkripsi STARTTLS.'];
            }
            $r = smtp_send_cmd($fp, "EHLO $ehloHost", [250]);
            if (!$r['ok']) return $r;
        }

        $r = smtp_send_cmd($fp, 'AUTH LOGIN', [334]);
        if (!$r['ok']) return $r;
        $r = smtp_send_cmd($fp, base64_encode($user), [334], 'AUTH USERNAME');
        if (!$r['ok']) return $r;
        $r = smtp_send_cmd($fp, base64_encode($pass), [235], 'AUTH PASSWORD');
        if (!$r['ok']) return $r;

        $r = smtp_send_cmd($fp, "MAIL FROM:<$fromEmail>", [250]);
        if (!$r['ok']) return $r;
        $r = smtp_send_cmd($fp, "RCPT TO:<$toEmail>", [250, 251]);
        if (!$r['ok']) return $r;
        $r = smtp_send_cmd($fp, 'DATA', [354]);
        if (!$r['ok']) return $r;

        $encodedFromName = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
        $encodedToName   = $toName !== '' ? '=?UTF-8?B?' . base64_encode($toName) . '?=' : '';
        $encodedSubject  = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $toHeader        = $encodedToName !== '' ? "$encodedToName <$toEmail>" : "<$toEmail>";

        $headers = [
            "Date: " . date('r'),
            "From: $encodedFromName <$fromEmail>",
            "To: $toHeader",
            "Subject: $encodedSubject",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];

        $bodyEncoded = chunk_split(base64_encode($htmlBody));
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $bodyEncoded . "\r\n.";

        $r = smtp_send_cmd($fp, $message, [250], 'DATA BODY');
        if (!$r['ok']) return $r;

        @fwrite($fp, "QUIT\r\n");
        return ['ok' => true];
    } finally {
        @fclose($fp);
    }
}

function whatsapp_send_message(PDO $pdo, string $targetPhone, string $message): array
{
    $token = trim(setting($pdo, 'wa_api_token'));
    if ($token === '') {
        return ['ok' => false, 'error' => 'Token API WhatsApp belum diisi.'];
    }

    $provider = setting($pdo, 'wa_provider', 'fonnte');
    $phone    = normalize_whatsapp($targetPhone);
    if (strlen($phone) < 9) {
        return ['ok' => false, 'error' => 'Nomor WhatsApp tidak valid.'];
    }

    if ($provider === 'custom') {
        $endpoint = trim(setting($pdo, 'wa_custom_url'));
        if ($endpoint === '') {
            return ['ok' => false, 'error' => 'URL Custom WA Gateway belum diisi.'];
        }
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Authorization: ' . $token,
            ],
            CURLOPT_POSTFIELDS     => json_encode([
                'target'  => $phone,
                'phone'   => $phone,
                'message' => $message,
            ]),
            CURLOPT_TIMEOUT        => 6,
        ]);
    } else {
        // Fonnte API (https://api.fonnte.com/send)
        $ch = curl_init('https://api.fonnte.com/send');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: ' . $token,
            ],
            CURLOPT_POSTFIELDS     => [
                'target'      => $phone,
                'message'     => $message,
                'countryCode' => '62',
            ],
            CURLOPT_TIMEOUT        => 6,
        ]);
    }

    $resp = curl_exec($ch);
    $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($resp === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi WA Gateway: ' . $err];
    }

    $json = json_decode((string)$resp, true);
    if ($provider === 'fonnte' && is_array($json) && isset($json['status']) && $json['status'] === false) {
        return ['ok' => false, 'error' => (string)($json['reason'] ?? 'Fonnte menolak permintaan.')];
    }

    if ($http >= 200 && $http < 300) {
        return ['ok' => true, 'response' => $resp];
    }

    return ['ok' => false, 'error' => "WA Gateway HTTP $http: " . mb_substr((string)$resp, 0, 150)];
}

function build_paid_order_email_html(PDO $pdo, array $order, array $items): string
{
    $siteName  = e(setting($pdo, 'site_name', 'Pojok Digital'));
    $waAdmin   = normalize_whatsapp(setting($pdo, 'whatsapp_number', '6281234567890'));
    $accessUrl = base_url('/order/' . urlencode($order['order_code']) . '?token=' . urlencode($order['access_token']));

    $rowsHtml = '';
    foreach ($items as $it) {
        $rowsHtml .= '<tr>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;">' . e($it['product_title']) . '</td>'
            . '<td style="padding:10px 0;border-bottom:1px solid #e2e8f0;color:#0f172a;font-size:14px;font-weight:700;text-align:right;white-space:nowrap;">' . e(format_rupiah($it['price'])) . '</td>'
            . '</tr>';
    }

    return '<!DOCTYPE html><html><body style="margin:0;padding:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;">'
        . '<div style="max-width:600px;margin:24px auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e2e8f0;">'
        . '<div style="background:#4f46e5;padding:24px 28px;color:#ffffff;">'
        . '<div style="font-size:12px;font-weight:700;opacity:0.85;text-transform:uppercase;">Pembayaran Diterima • Lunas</div>'
        . '<h1 style="margin:6px 0 0;font-size:22px;font-weight:800;">' . $siteName . '</h1>'
        . '</div>'
        . '<div style="padding:28px;">'
        . '<p style="margin:0 0 14px;color:#0f172a;font-size:15px;">Halo <strong>' . e($order['customer_name']) . '</strong>,</p>'
        . '<p style="margin:0 0 20px;color:#475569;font-size:14px;line-height:1.6;">Terima kasih! Pembayaran untuk pesanan <strong>' . e($order['order_code']) . '</strong> sudah kami terima. Semua produk digital Anda sekarang sudah siap diakses dan diunduh.</p>'
        . '<div style="text-align:center;margin:24px 0;">'
        . '<a href="' . e($accessUrl) . '" style="display:inline-block;background:#10b981;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:14px 26px;border-radius:10px;">🔓 Buka &amp; Download Produk Saya</a>'
        . '</div>'
        . '<table style="width:100%;border-collapse:collapse;margin-top:16px;">'
        . '<thead><tr><th style="text-align:left;font-size:12px;color:#64748b;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Produk</th><th style="text-align:right;font-size:12px;color:#64748b;padding-bottom:8px;border-bottom:2px solid #e2e8f0;">Harga</th></tr></thead>'
        . '<tbody>' . $rowsHtml . '</tbody>'
        . '<tfoot><tr><td style="padding-top:12px;font-weight:700;color:#0f172a;">Total Dibayar</td><td style="padding-top:12px;font-weight:800;color:#4f46e5;text-align:right;font-size:16px;">' . e(format_rupiah($order['total_amount'])) . '</td></tr></tfoot>'
        . '</table>'
        . '<p style="margin:24px 0 0;font-size:12px;color:#64748b;line-height:1.6;">Simpan email ini sebagai arsip. Jika tombol tidak berfungsi, salin link berikut ke browser:<br><a href="' . e($accessUrl) . '" style="color:#4f46e5;word-break:break-all;">' . e($accessUrl) . '</a></p>'
        . '<p style="margin:16px 0 0;font-size:12px;color:#64748b;">Butuh bantuan? Hubungi WhatsApp Admin: <a href="https://wa.me/' . e($waAdmin) . '" style="color:#10b981;">Chat Admin</a></p>'
        . '</div></div></body></html>';
}

function notify_order_created(PDO $pdo, int $orderId): void
{
    if (setting($pdo, 'wa_enabled', '0') !== '1') {
        return;
    }

    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order || $order['payment_status'] !== 'pending') {
        return;
    }

    $siteName  = setting($pdo, 'site_name', 'Pojok Digital');
    $accessUrl = base_url('/order/' . urlencode($order['order_code']) . '?token=' . urlencode($order['access_token']));

    if (setting($pdo, 'wa_notify_buyer_pending', '1') === '1') {
        $msgBuyer = "Halo Kak *{$order['customer_name']}*,\n\n"
            . "Pesanan Anda di *{$siteName}* berhasil dibuat:\n"
            . "• Kode Order: *{$order['order_code']}*\n"
            . "• Total Bayar: *" . format_rupiah($order['total_amount']) . "*\n\n"
            . "Silakan selesaikan pembayaran melalui link berikut (link download otomatis terbuka di halaman ini setelah lunas):\n{$accessUrl}";
        @whatsapp_send_message($pdo, $order['customer_whatsapp'], $msgBuyer);
    }

    if (setting($pdo, 'wa_notify_admin_pending', '1') === '1') {
        $adminWa = setting($pdo, 'whatsapp_number');
        if ($adminWa !== '') {
            $msgAdmin = "🛒 *Order Baru Masuk ({$siteName})*\n"
                . "Kode: *{$order['order_code']}*\n"
                . "Pembeli: {$order['customer_name']} ({$order['customer_whatsapp']})\n"
                . "Total: *" . format_rupiah($order['total_amount']) . "*\n"
                . "Metode: " . strtoupper((string)$order['payment_method']);
            @whatsapp_send_message($pdo, $adminWa, $msgAdmin);
        }
    }
}

function notify_order_paid(PDO $pdo, int $orderId): void
{
    $stmt = $pdo->prepare("SELECT * FROM orders WHERE id = ? LIMIT 1");
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();
    if (!$order || $order['payment_status'] !== 'paid') {
        return;
    }

    $itemsStmt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $itemsStmt->execute([$orderId]);
    $items = $itemsStmt->fetchAll();

    $siteName  = setting($pdo, 'site_name', 'Pojok Digital');
    $accessUrl = base_url('/order/' . urlencode($order['order_code']) . '?token=' . urlencode($order['access_token']));

    // 1. Kirim Email Otomatis (SMTP)
    if (setting($pdo, 'smtp_enabled', '0') === '1' && empty($order['email_sent_at'])) {
        $subject = "✅ Akses Produk Digital Anda Siap — {$order['order_code']} ({$siteName})";
        $html    = build_paid_order_email_html($pdo, $order, $items);
        $mailRes = @smtp_send_mail($pdo, $order['customer_email'], $order['customer_name'], $subject, $html);
        if (!empty($mailRes['ok'])) {
            $pdo->prepare("UPDATE orders SET email_sent_at = NOW() WHERE id = ?")->execute([$orderId]);
        }
    }

    // 2. Kirim WhatsApp Otomatis
    if (setting($pdo, 'wa_enabled', '0') === '1' && empty($order['wa_paid_sent_at'])) {
        $sentToBuyer = false;
        if (setting($pdo, 'wa_notify_buyer_paid', '1') === '1') {
            $prodList = implode("\n", array_map(fn($it) => "• " . $it['product_title'], $items));
            $msgBuyer = "Halo Kak *{$order['customer_name']}*! 🎉\n\n"
                . "Pembayaran Anda untuk pesanan *{$order['order_code']}* di *{$siteName}* sudah *LUNAS*.\n\n"
                . "Produk yang dibeli:\n{$prodList}\n\n"
                . "Silakan akses & download file produk Anda di link ini:\n{$accessUrl}\n\n"
                . "Terima kasih sudah berbelanja!";
            $res = @whatsapp_send_message($pdo, $order['customer_whatsapp'], $msgBuyer);
            $sentToBuyer = !empty($res['ok']);
        }

        if (setting($pdo, 'wa_notify_admin_paid', '1') === '1') {
            $adminWa = setting($pdo, 'whatsapp_number');
            if ($adminWa !== '') {
                $msgAdmin = "💰 *CUAN MASUK! Order Lunas ({$siteName})*\n"
                    . "Kode: *{$order['order_code']}*\n"
                    . "Pembeli: {$order['customer_name']}\n"
                    . "Nominal: *" . format_rupiah($order['total_amount']) . "*\n"
                    . "Metode: " . strtoupper((string)$order['payment_method']);
                @whatsapp_send_message($pdo, $adminWa, $msgAdmin);
            }
        }

        if ($sentToBuyer || setting($pdo, 'wa_notify_buyer_paid', '1') !== '1') {
            $pdo->prepare("UPDATE orders SET wa_paid_sent_at = NOW() WHERE id = ?")->execute([$orderId]);
        }
    }
}
