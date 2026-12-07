<?php
/**
 * Integrasi QRIN Payment Gateway (https://qrin.web.id)
 * Mendukung QRIS Dinamis, Virtual Account, & Verifikasi Callback HMAC-SHA256.
 */

function qrin_http_post(string $url, array $payload): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_TIMEOUT        => 20,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'http_code' => 0, 'error' => 'Gagal menghubungi server QRIN: ' . $curlErr];
    }

    $data = json_decode($response, true);
    if (!is_array($data)) {
        return ['ok' => false, 'http_code' => $httpCode, 'error' => 'Respon tidak valid dari QRIN (HTTP ' . $httpCode . ').'];
    }

    if (empty($data['success'])) {
        return [
            'ok'        => false,
            'http_code' => $httpCode,
            'error'     => (string)($data['message'] ?? 'Permintaan ke QRIN gagal.'),
        ];
    }

    return ['ok' => true, 'http_code' => $httpCode, 'data' => $data['data'] ?? []];
}

function qrin_get_payment_methods(PDO $pdo, bool $forceRefresh = false): array
{
    $token = trim(setting($pdo, 'qrin_token'));
    if ($token === '') {
        return ['ok' => false, 'methods' => [], 'error' => 'Token QRIN belum diisi.'];
    }

    $cachedJson = setting($pdo, 'qrin_methods_cache');
    $cachedAt   = (int)setting($pdo, 'qrin_methods_cached_at', '0');

    if (!$forceRefresh && $cachedJson !== '' && (time() - $cachedAt) < 600) {
        $decoded = json_decode($cachedJson, true);
        if (is_array($decoded) && !empty($decoded)) {
            return ['ok' => true, 'methods' => $decoded];
        }
    }

    $res = qrin_http_post('https://qrin.web.id/api/get-payment-method', [
        'token_qrin' => $token,
    ]);

    if (!$res['ok']) {
        // Fallback ke cache lama jika ada
        if ($cachedJson !== '') {
            $decoded = json_decode($cachedJson, true);
            if (is_array($decoded)) {
                return ['ok' => true, 'methods' => $decoded, 'warning' => $res['error']];
            }
        }
        return ['ok' => false, 'methods' => [], 'error' => $res['error']];
    }

    $methods = is_array($res['data']) ? $res['data'] : [];
    $stmt = $pdo->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    $stmt->execute(['qrin_methods_cache', json_encode($methods)]);
    $stmt->execute(['qrin_methods_cached_at', (string)time()]);

    return ['ok' => true, 'methods' => $methods];
}

function qrin_format_phone(string $phone): ?string
{
    $digits = preg_replace('/[^0-9]/', '', $phone);
    if (str_starts_with($digits, '62')) {
        $digits = '0' . substr($digits, 2);
    }
    if (!str_starts_with($digits, '08') && !str_starts_with($digits, '62')) {
        return null;
    }
    $len = strlen($digits);
    return ($len >= 8 && $len <= 13) ? $digits : null;
}

function qrin_create_transaction(PDO $pdo, array $order, array $items, string $channel): array
{
    $token = trim(setting($pdo, 'qrin_token'));
    if ($token === '') {
        return ['ok' => false, 'error' => 'Token QRIN belum diisi di Pengaturan Admin.'];
    }

    $channel = strtolower(trim($channel));
    $amount  = (int)$order['total_amount'];

    if ($channel === 'qris' && $amount < 1000) {
        return ['ok' => false, 'error' => 'Minimal pembayaran QRIS di QRIN adalah Rp 1.000.'];
    }
    if ($channel !== 'qris' && $amount < 10000) {
        return ['ok' => false, 'error' => 'Minimal pembayaran Virtual Account di QRIN adalah Rp 10.000. Gunakan QRIS untuk nominal di bawah Rp 10.000.'];
    }

    // Jika ada diskon kupon, kirim ringkasan item agar total sesuai amount_value
    $productList = [];
    if ((int)($order['discount_amount'] ?? 0) > 0) {
        $names = array_map(fn($it) => (string)$it['product_title'], $items);
        $productList[] = [
            'name'  => mb_substr(implode(', ', $names), 0, 120),
            'price' => $amount,
        ];
    } else {
        foreach ($items as $it) {
            $productList[] = [
                'name'  => mb_substr((string)$it['product_title'], 0, 120),
                'price' => (int)$it['price'],
            ];
        }
    }

    $additionalInfo = [];
    $custName = trim((string)($order['customer_name'] ?? ''));
    if (mb_strlen($custName) >= 5 && mb_strlen($custName) <= 100) {
        $additionalInfo['customer_name'] = $custName;
    } elseif ($custName !== '') {
        $padded = mb_substr($custName . ' Pembeli', 0, 100);
        if (mb_strlen($padded) >= 5) {
            $additionalInfo['customer_name'] = $padded;
        }
    }

    $custEmail = trim((string)($order['customer_email'] ?? ''));
    if (filter_var($custEmail, FILTER_VALIDATE_EMAIL)) {
        $additionalInfo['customer_email'] = $custEmail;
    }

    $custPhone = qrin_format_phone((string)($order['customer_whatsapp'] ?? ''));
    if ($custPhone !== null) {
        $additionalInfo['customer_phone'] = $custPhone;
    }

    $validityMins = (int)setting($pdo, 'qrin_validity_minutes', '180');
    if ($validityMins < 10 || $validityMins > 1440) {
        $validityMins = 180;
    }

    $requestPayload = [
        'no_ref_merchant' => (string)$order['order_code'],
        'amount_value'    => $amount,
        'amount_currency' => 'IDR',
        'product_details' => json_encode($productList, JSON_UNESCAPED_UNICODE),
        'validity'        => (string)$validityMins,
    ];

    if (!empty($additionalInfo)) {
        $requestPayload['additional_info'] = $additionalInfo;
    }

    $res = qrin_http_post('https://qrin.web.id/api/create-transaksi', [
        'token_qrin'      => $token,
        'payment_method'  => $channel,
        'request_payload' => $requestPayload,
    ]);

    if (!$res['ok']) {
        return ['ok' => false, 'error' => $res['error']];
    }

    return ['ok' => true, 'data' => $res['data']];
}

function qrin_verify_signature(PDO $pdo, string $rawBody, string $signatureHeader): bool
{
    $token = trim(setting($pdo, 'qrin_token'));
    if ($token === '' || $signatureHeader === '') {
        return false;
    }
    $expected = hash_hmac('sha256', $rawBody, $token);
    return hash_equals($expected, $signatureHeader);
}
