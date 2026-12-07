<?php
require_once __DIR__ . '/src/bootstrap.php';

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = '/' . trim($path, '/');
$routeParams = [];

// API: Check coupon
if ($path === '/api/check-coupon') {
    header('Content-Type: application/json');
    $code     = strtoupper(trim((string)($_GET['code'] ?? '')));
    $subtotal = max(0, (int)($_GET['subtotal'] ?? 0));

    $stmt = $pdo->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon) {
        echo json_encode(['valid' => false, 'message' => 'Kode kupon tidak ditemukan atau tidak aktif.']);
        exit;
    }
    if (!empty($coupon['expires_at']) && strtotime($coupon['expires_at']) <= time()) {
        echo json_encode(['valid' => false, 'message' => 'Masa berlaku kupon sudah habis.']);
        exit;
    }
    if (!empty($coupon['max_uses']) && (int)$coupon['used_count'] >= (int)$coupon['max_uses']) {
        echo json_encode(['valid' => false, 'message' => 'Kuota pemakaian kupon sudah habis.']);
        exit;
    }
    if ($subtotal < (int)$coupon['min_purchase']) {
        echo json_encode(['valid' => false, 'message' => 'Minimal belanja untuk kupon ini ' . format_rupiah($coupon['min_purchase']) . '.']);
        exit;
    }

    $discount = $coupon['discount_type'] === 'percent'
        ? (int)floor($subtotal * ((int)$coupon['discount_value'] / 100))
        : (int)$coupon['discount_value'];
    $discount = min($discount, $subtotal);

    echo json_encode([
        'valid'    => true,
        'code'     => $coupon['code'],
        'discount' => $discount,
        'total'    => max(0, $subtotal - $discount),
        'message'  => 'Kupon ' . $coupon['code'] . ' diterapkan! Hemat ' . format_rupiah($discount) . '.',
    ]);
    exit;
}

// Webhook: Midtrans Payment Notification
if ($path === '/webhook/midtrans') {
    header('Content-Type: application/json');
    $raw = file_get_contents('php://input');
    $notif = json_decode((string)$raw, true);

    if (!is_array($notif) || !midtrans_verify_signature($pdo, $notif)) {
        http_response_code(403);
        echo json_encode(['status' => 'invalid signature']);
        exit;
    }

    $orderCode   = (string)($notif['order_id'] ?? '');
    $trxStatus   = (string)($notif['transaction_status'] ?? '');
    $fraudStatus = (string)($notif['fraud_status'] ?? 'accept');
    $trxId       = (string)($notif['transaction_id'] ?? '');

    $stmt = $pdo->prepare("SELECT id FROM orders WHERE order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
    $order = $stmt->fetch();

    if (!$order) {
        http_response_code(404);
        echo json_encode(['status' => 'order not found']);
        exit;
    }

    if ($trxStatus === 'settlement' || ($trxStatus === 'capture' && $fraudStatus === 'accept')) {
        mark_order_paid($pdo, (int)$order['id'], $trxId);
    } elseif (in_array($trxStatus, ['deny', 'cancel', 'expire'], true)) {
        $newStatus = $trxStatus === 'expire' ? 'expired' : 'failed';
        $pdo->prepare("UPDATE orders SET payment_status = ? WHERE id = ? AND payment_status = 'pending'")
            ->execute([$newStatus, (int)$order['id']]);
    }

    echo json_encode(['status' => 'ok']);
    exit;
}

// API: Cek Status Order untuk Auto-Refresh Halaman Bayar
if ($path === '/api/order-status') {
    header('Content-Type: application/json');
    $orderCode = trim((string)($_GET['order'] ?? ''));
    $token     = trim((string)($_GET['token'] ?? ''));

    $stmt = $pdo->prepare("SELECT access_token, payment_status FROM orders WHERE order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
    $ord = $stmt->fetch();

    if (!$ord || !hash_equals((string)$ord['access_token'], $token)) {
        http_response_code(403);
        echo json_encode(['status' => 'forbidden']);
        exit;
    }

    echo json_encode(['status' => $ord['payment_status']]);
    exit;
}

// Webhook: QRIN Payment Notification (https://qrin.web.id)
if ($path === '/webhook/qrin') {
    header('Content-Type: application/json');
    $raw = (string)file_get_contents('php://input');
    $sig = (string)($_SERVER['HTTP_X_CALLBACK_SIGNATURE'] ?? '');

    if (!qrin_verify_signature($pdo, $raw, $sig)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid signature']);
        exit;
    }

    $notif = json_decode($raw, true);
    if (!is_array($notif)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
        exit;
    }

    $orderCode = (string)($notif['no_ref_merchant'] ?? '');
    $qrinStatus = strtolower((string)($notif['status'] ?? ''));
    $qrinRef    = (string)($notif['no_referensi'] ?? ($notif['id'] ?? ''));

    $stmt = $pdo->prepare("SELECT id FROM orders WHERE order_code = ? LIMIT 1");
    $stmt->execute([$orderCode]);
    $order = $stmt->fetch();

    if (!$order) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Order not found']);
        exit;
    }

    if ($qrinRef !== '') {
        $pdo->prepare("UPDATE orders SET qrin_reference = ? WHERE id = ?")->execute([$qrinRef, (int)$order['id']]);
    }

    if ($qrinStatus === 'success') {
        mark_order_paid($pdo, (int)$order['id'], $qrinRef);
    } elseif (in_array($qrinStatus, ['failed', 'expired'], true)) {
        $pdo->prepare("UPDATE orders SET payment_status = ? WHERE id = ? AND payment_status = 'pending'")
            ->execute([$qrinStatus, (int)$order['id']]);
    }

    echo json_encode(['success' => true, 'message' => 'OK']);
    exit;
}

// Admin routes
if ($path === '/admin/login') {
    require ROOT_PATH . '/src/admin/login.php';
    exit;
}
if ($path === '/admin/logout') {
    session_destroy();
    redirect_to('/admin/login');
}
if ($path === '/admin') {
    require ROOT_PATH . '/src/admin/dashboard.php';
    exit;
}
if ($path === '/admin/products') {
    require ROOT_PATH . '/src/admin/products.php';
    exit;
}
if ($path === '/admin/categories') {
    require ROOT_PATH . '/src/admin/categories.php';
    exit;
}
if ($path === '/admin/orders') {
    require ROOT_PATH . '/src/admin/orders.php';
    exit;
}
if ($path === '/admin/coupons') {
    require ROOT_PATH . '/src/admin/coupons.php';
    exit;
}
if ($path === '/admin/settings') {
    require ROOT_PATH . '/src/admin/settings.php';
    exit;
}

// Storefront routes
if ($path === '/') {
    require ROOT_PATH . '/src/views/home.php';
    exit;
}
if ($path === '/checkout') {
    require ROOT_PATH . '/src/views/checkout.php';
    exit;
}
if ($path === '/cek-pesanan') {
    require ROOT_PATH . '/src/views/track.php';
    exit;
}
if (preg_match('#^/product/([a-zA-Z0-9_-]+)$#', $path, $m)) {
    $routeParams['slug'] = $m[1];
    require ROOT_PATH . '/src/views/product.php';
    exit;
}
if (preg_match('#^/order/([a-zA-Z0-9_-]+)$#', $path, $m)) {
    $routeParams['code'] = $m[1];
    require ROOT_PATH . '/src/views/order.php';
    exit;
}

http_response_code(404);
require ROOT_PATH . '/src/views/404.php';
