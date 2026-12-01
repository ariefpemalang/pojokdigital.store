<?php
require_once __DIR__ . '/src/bootstrap.php';

$orderCode = trim((string)($_GET['order'] ?? ''));
$token     = trim((string)($_GET['token'] ?? ''));
$productId = (int)($_GET['product'] ?? 0);

if ($orderCode === '' || $token === '' || $productId <= 0) {
    http_response_code(400);
    exit('Parameter unduhan tidak lengkap.');
}

$stmt = $pdo->prepare(
    "SELECT o.id, o.access_token, o.payment_status, p.delivery_file, p.delivery_file_name
     FROM orders o
     INNER JOIN order_items oi ON oi.order_id = o.id
     INNER JOIN products p ON p.id = oi.product_id
     WHERE o.order_code = ? AND p.id = ?
     LIMIT 1"
);
$stmt->execute([$orderCode, $productId]);
$row = $stmt->fetch();

if (!$row || !hash_equals((string)$row['access_token'], $token)) {
    http_response_code(403);
    exit('Akses ditolak.');
}

if ($row['payment_status'] !== 'paid') {
    http_response_code(403);
    exit('Pesanan belum berstatus lunas.');
}

$storedFile = basename((string)$row['delivery_file']);
$filePath   = ROOT_PATH . '/storage/protected/' . $storedFile;

if ($storedFile === '' || !is_file($filePath)) {
    http_response_code(404);
    exit('File produk tidak ditemukan di server.');
}

$downloadName = $row['delivery_file_name'] ?: $storedFile;
$downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $downloadName);

if (ob_get_level()) {
    ob_end_clean();
}

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, must-revalidate');
header('Pragma: public');

readfile($filePath);
exit;
