<?php
/**
 * Bootstrap aplikasi: sesi aman, zona waktu, koneksi database, dan helper.
 */
define('ROOT_PATH', dirname(__DIR__));
define('CONFIG_FILE', ROOT_PATH . '/config/config.php');

if (!file_exists(CONFIG_FILE)) {
    $currentScript = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ($currentScript !== 'install.php') {
        header('Location: /install.php');
        exit;
    }
    return;
}

$appConfig = require CONFIG_FILE;
date_default_timezone_set($appConfig['app']['timezone'] ?? 'Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    if (!ob_get_level()) {
        ob_start();
    }
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && str_contains(strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']), 'https'));

    session_set_cookie_params([
        'lifetime' => 86400 * 7,
        'path'     => '/',
        'secure'   => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once ROOT_PATH . '/src/db.php';
require_once ROOT_PATH . '/src/helpers.php';
require_once ROOT_PATH . '/src/midtrans.php';
require_once ROOT_PATH . '/src/qrin.php';
require_once ROOT_PATH . '/src/notifications.php';

$pdo = get_pdo($appConfig['db']);
ensure_schema_migrations($pdo);
