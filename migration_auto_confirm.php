<?php
/**
 * Database Migration: Add Auto Confirm Columns
 * Script untuk menambahkan kolom-kolom yang diperlukan untuk auto-konfirmasi
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Koneksi database
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    
    echo "=== DATABASE MIGRATION - ADD AUTO CONFIRM COLUMNS ===\n";
    echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";
    
    // 1. Tambah kolom auto_confirmed dan auto_confirmed_at ke tabel transaksi_items
    echo "1. Menambahkan kolom auto_confirmed ke tabel transaksi_items...\n";
    
    $checkAutoConfirmed = $conn->query("SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed'");
    if ($checkAutoConfirmed->num_rows == 0) {
        $addAutoConfirmed = "ALTER TABLE transaksi_items 
                            ADD COLUMN auto_confirmed TINYINT(1) DEFAULT 0 COMMENT 'Apakah dikonfirmasi otomatis oleh sistem'";
        
        if ($conn->query($addAutoConfirmed)) {
            echo "✓ Kolom auto_confirmed berhasil ditambahkan\n";
        } else {
            throw new Exception("Gagal menambahkan kolom auto_confirmed: " . $conn->error);
        }
    } else {
        echo "✓ Kolom auto_confirmed sudah ada\n";
    }
    
    echo "2. Menambahkan kolom auto_confirmed_at ke tabel transaksi_items...\n";
    
    $checkAutoConfirmedAt = $conn->query("SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed_at'");
    if ($checkAutoConfirmedAt->num_rows == 0) {
        $addAutoConfirmedAt = "ALTER TABLE transaksi_items 
                              ADD COLUMN auto_confirmed_at TIMESTAMP NULL DEFAULT NULL COMMENT 'Waktu auto konfirmasi'";
        
        if ($conn->query($addAutoConfirmedAt)) {
            echo "✓ Kolom auto_confirmed_at berhasil ditambahkan\n";
        } else {
            throw new Exception("Gagal menambahkan kolom auto_confirmed_at: " . $conn->error);
        }
    } else {
        echo "✓ Kolom auto_confirmed_at sudah ada\n";
    }
    
    // 2. Pastikan tabel notifications_admin ada
    echo "3. Memastikan tabel notifications_admin tersedia...\n";
    
    $createNotificationTable = "
        CREATE TABLE IF NOT EXISTS `notifications_admin` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `id_transaksi` VARCHAR(255) NULL,
            `id_pesanan` INT NULL,
            `id_user` INT NULL,
            `type` VARCHAR(50) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `message` TEXT NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `is_read` BOOLEAN DEFAULT FALSE,
            INDEX(`type`),
            INDEX(`created_at`),
            INDEX(`id_transaksi`),
            INDEX(`id_pesanan`),
            INDEX(`id_user`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Notifikasi untuk admin sistem';
    ";
    
    if ($conn->query($createNotificationTable)) {
        echo "✓ Tabel notifications_admin siap\n";
    } else {
        throw new Exception("Gagal membuat tabel notifications_admin: " . $conn->error);
    }
    
    // 3. Tambah index untuk optimasi query
    echo "4. Menambahkan index untuk optimasi...\n";
    
    $addIndexes = [
        "CREATE INDEX IF NOT EXISTS idx_status_item ON transaksi_items(status_item)",
        "CREATE INDEX IF NOT EXISTS idx_auto_confirmed ON transaksi_items(auto_confirmed)",
        "CREATE INDEX IF NOT EXISTS idx_pesanan_status_updated ON pesanan(status, updated_at)"
    ];
    
    foreach ($addIndexes as $indexQuery) {
        if ($conn->query($indexQuery)) {
            echo "✓ Index berhasil ditambahkan\n";
        } else {
            echo "⚠ Index mungkin sudah ada: " . $conn->error . "\n";
        }
    }
    
    echo "\n=== MIGRATION SELESAI ===\n";
    echo "Database siap untuk fitur auto-konfirmasi!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>