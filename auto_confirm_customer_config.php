<?php
/**
 * Konfigurasi untuk Auto Confirm Customer
 * File: auto_confirm_customer_config.php
 */

return [
    'auto_confirm_days' => 2, // Jumlah hari sebelum auto-konfirmasi
    'log_file' => __DIR__ . '/auto_confirm_customer.log',
    'database' => [
        'host' => 'localhost',
        'user' => 'root',
        'password' => 'password123',
        'database' => 'daftar_akun'
    ]
];
?>