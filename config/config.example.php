<?php
/**
 * Salin file ini menjadi config/config.php atau jalankan install.php lewat browser.
 */
return [
    'db' => [
        'host'    => 'localhost',
        'port'    => '3306',
        'name'    => 'pojokdigital',
        'user'    => 'pojokdigital',
        'pass'    => 'password_database_anda',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'secret_key' => 'ganti-dengan-string-acak-minimal-32-karakter',
        'timezone'   => 'Asia/Jakarta',
    ],
];
