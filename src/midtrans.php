<?php
/**
 * Integrasi Midtrans Snap API & verifikasi Webhook tanpa library eksternal.
 */
function midtrans_create_snap_token(PDO $pdo, array $order, array $items): array
{
    $serverKey = trim(setting($pdo, 'midtrans_server_key'));
    if ($serverKey === '') {
        return ['ok' => false, 'error' => 'Server Key Midtrans belum diisi di Pengaturan Admin.'];
    }

    $isProd = setting($pdo, 'midtrans_is_production', '0') === '1';
    $endpoint = $isProd
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    $itemDetails = [];
    foreach ($items as $item) {
        $itemDetails[] = [
            'id'       => 'PROD-' . ($item['product_id'] ?? $item['id']),
            'price'    => (int)$item['price'],
            'quantity' => (int)$item['quantity'],
            'name'     => mb_substr((string)$item['product_title'], 0, 50),
        ];
    }

    if ((int)$order['discount_amount'] > 0) {
        $itemDetails[] = [
            'id'       => 'DISCOUNT',
            'price'    => -(int)$order['discount_amount'],
            'quantity' => 1,
            'name'     => 'Diskon Kupon ' . ($order['coupon_code'] ?: ''),
        ];
    }

    $orderUrl = base_url('/order/' . urlencode($order['order_code']) . '?token=' . urlencode($order['access_token']));

    $payload = [
        'transaction_details' => [
            'order_id'     => $order['order_code'],
            'gross_amount' => (int)$order['total_amount'],
        ],
        'item_details' => $itemDetails,
        'customer_details' => [
            'first_name' => $order['customer_name'],
            'email'      => $order['customer_email'],
            'phone'      => $order['customer_whatsapp'],
        ],
        'callbacks' => [
            'finish' => $orderUrl,
        ],
    ];

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($serverKey . ':'),
        ],
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_TIMEOUT    => 20,
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr  = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        return ['ok' => false, 'error' => 'Gagal menghubungi Midtrans: ' . $curlErr];
    }

    $data = json_decode($response, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($data['token'])) {
        return ['ok' => true, 'token' => $data['token'], 'redirect_url' => $data['redirect_url'] ?? ''];
    }

    $errMsg = is_array($data['error_messages'] ?? null)
        ? implode(', ', $data['error_messages'])
        : ($data['status_message'] ?? 'Respon tidak valid dari Midtrans.');

    return ['ok' => false, 'error' => $errMsg];
}

function midtrans_verify_signature(PDO $pdo, array $notif): bool
{
    $serverKey   = trim(setting($pdo, 'midtrans_server_key'));
    $orderId     = (string)($notif['order_id'] ?? '');
    $statusCode  = (string)($notif['status_code'] ?? '');
    $grossAmount = (string)($notif['gross_amount'] ?? '');
    $signature   = (string)($notif['signature_key'] ?? '');

    if ($serverKey === '' || $signature === '') {
        return false;
    }

    $expected = hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
    return hash_equals($expected, $signature);
}
