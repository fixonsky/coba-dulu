<?php
/**
 * Migration untuk menambahkan kolom auto-konfirmasi customer
 * File: migration_auto_confirm_customer.php
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    echo "=== MIGRATION AUTO CONFIRM CUSTOMER ===\n";
    echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";

    // 1. Tambahkan kolom auto_confirmed_customer di tabel transaksi_items jika belum ada
    $checkAutoConfirmedCustomer = $conn->query("SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed_customer'");
    if ($checkAutoConfirmedCustomer->num_rows == 0) {
        $alterQuery = "ALTER TABLE `transaksi_items` 
                      ADD COLUMN `auto_confirmed_customer` TINYINT(1) DEFAULT 0 COMMENT 'Flag auto-konfirmasi oleh sistem untuk customer'";
        if ($conn->query($alterQuery)) {
            echo "✓ Kolom 'auto_confirmed_customer' berhasil ditambahkan ke tabel transaksi_items\n";
        } else {
            echo "✗ Error menambahkan kolom 'auto_confirmed_customer': " . $conn->error . "\n";
        }
    } else {
        echo "✓ Kolom 'auto_confirmed_customer' sudah ada di tabel transaksi_items\n";
    }

    // 2. Tambahkan kolom auto_confirmed_customer_at di tabel transaksi_items jika belum ada
    $checkAutoConfirmedCustomerAt = $conn->query("SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed_customer_at'");
    if ($checkAutoConfirmedCustomerAt->num_rows == 0) {
        $alterQuery = "ALTER TABLE `transaksi_items` 
                      ADD COLUMN `auto_confirmed_customer_at` TIMESTAMP NULL DEFAULT NULL COMMENT 'Waktu auto-konfirmasi customer oleh sistem'";
        if ($conn->query($alterQuery)) {
            echo "✓ Kolom 'auto_confirmed_customer_at' berhasil ditambahkan ke tabel transaksi_items\n";
        } else {
            echo "✗ Error menambahkan kolom 'auto_confirmed_customer_at': " . $conn->error . "\n";
        }
    } else {
        echo "✓ Kolom 'auto_confirmed_customer_at' sudah ada di tabel transaksi_items\n";
    }

    // 3. Pastikan tabel notifications_admin ada
    $createNotificationsTable = "CREATE TABLE IF NOT EXISTS `notifications_admin` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_transaksi` varchar(255) DEFAULT NULL,
        `id_pesanan` int(11) DEFAULT NULL,
        `id_user` int(11) DEFAULT NULL,
        `type` varchar(50) NOT NULL,
        `title` varchar(255) NOT NULL,
        `message` text NOT NULL,
        `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
        `is_read` tinyint(1) DEFAULT '0',
        PRIMARY KEY (`id`),
        KEY `type` (`type`),
        KEY `created_at` (`created_at`),
        KEY `id_transaksi` (`id_transaksi`),
        KEY `id_pesanan` (`id_pesanan`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    if ($conn->query($createNotificationsTable)) {
        echo "✓ Tabel 'notifications_admin' dipastikan tersedia\n";
    } else {
        echo "✗ Error memastikan tabel 'notifications_admin': " . $conn->error . "\n";
    }

    // 4. Buat index untuk optimasi query
    $indexes = [
        "CREATE INDEX IF NOT EXISTS idx_auto_confirmed_customer ON transaksi_items (auto_confirmed_customer)",
        "CREATE INDEX IF NOT EXISTS idx_auto_confirmed_customer_at ON transaksi_items (auto_confirmed_customer_at)"
    ];

    foreach ($indexes as $indexQuery) {
        if ($conn->query($indexQuery)) {
            echo "✓ Index berhasil dibuat\n";
        } else {
            // Ignore error jika index sudah ada
            if (strpos($conn->error, 'Duplicate key name') === false) {
                echo "✗ Error membuat index: " . $conn->error . "\n";
            }
        }
    }

    echo "\n=== MIGRATION SELESAI ===\n";
    echo "Database siap untuk sistem auto-konfirmasi customer!\n\n";

} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
    exit(1);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>