<?php
/**
 * Test Auto Confirm Customer
 * File: test_auto_confirm_customer.php
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "=== TEST AUTO CONFIRM CUSTOMER SYSTEM ===\n";
echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";

try {
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";

    $conn = new mysqli($host, $user, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    // 1. Cek struktur database
    echo "1. CHECKING DATABASE STRUCTURE\n";
    echo str_repeat("-", 40) . "\n";
    
    $columns = ['auto_confirmed_customer', 'auto_confirmed_customer_at'];
    foreach ($columns as $column) {
        $checkQuery = "SHOW COLUMNS FROM transaksi_items LIKE '$column'";
        $result = $conn->query($checkQuery);
        if ($result->num_rows > 0) {
            echo "✓ Kolom '$column' ada di tabel transaksi_items\n";
        } else {
            echo "✗ Kolom '$column' TIDAK ada di tabel transaksi_items\n";
        }
    }

    // 2. Cek tabel notifications_admin
    $checkNotifications = $conn->query("SHOW TABLES LIKE 'notifications_admin'");
    if ($checkNotifications->num_rows > 0) {
        echo "✓ Tabel 'notifications_admin' tersedia\n";
    } else {
        echo "✗ Tabel 'notifications_admin' TIDAK tersedia\n";
    }

    // 3. Cek pesanan dengan status 'pesanan_diterima_penyewa'
    echo "\n2. CHECKING ELIGIBLE ORDERS\n";
    echo str_repeat("-", 40) . "\n";
    
    $eligibleQuery = "SELECT 
                        COUNT(*) as total,
                        COUNT(CASE WHEN DATEDIFF(NOW(), p.updated_at) >= 2 THEN 1 END) as ready_for_auto,
                        COUNT(CASE WHEN (ti.status_item IS NULL OR ti.status_item != 'costume_received') THEN 1 END) as not_confirmed_yet
                    FROM pesanan p
                    INNER JOIN transaksi_items ti ON p.id_transaksi = ti.id_transaksi 
                                                    AND p.id_produk = ti.id_produk
                    WHERE p.status = 'pesanan_diterima_penyewa'";
    
    $result = $conn->query($eligibleQuery);
    if ($result) {
        $data = $result->fetch_assoc();
        echo "Total pesanan 'pesanan_diterima_penyewa': " . $data['total'] . "\n";
        echo "Yang sudah >= 2 hari: " . $data['ready_for_auto'] . "\n";
        echo "Yang belum dikonfirmasi customer: " . $data['not_confirmed_yet'] . "\n";
    }

    // 4. Tampilkan detail pesanan yang akan diproses
    echo "\n3. ORDERS THAT WILL BE AUTO-CONFIRMED\n";
    echo str_repeat("-", 40) . "\n";
    
    $detailQuery = "SELECT 
                        p.id_pesanan,
                        p.id_transaksi,
                        p.nama_kostum,
                        p.updated_at,
                        DATEDIFF(NOW(), p.updated_at) as days_passed,
                        ti.status_item,
                        COALESCE(ti.auto_confirmed_customer, 0) as already_auto_confirmed
                    FROM pesanan p
                    INNER JOIN transaksi_items ti ON p.id_transaksi = ti.id_transaksi 
                                                    AND p.id_produk = ti.id_produk
                    WHERE p.status = 'pesanan_diterima_penyewa'
                      AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                      AND DATEDIFF(NOW(), p.updated_at) >= 2
                      AND (ti.auto_confirmed_customer IS NULL OR ti.auto_confirmed_customer = 0)
                    ORDER BY p.updated_at ASC";
    
    $result = $conn->query($detailQuery);
    if ($result && $result->num_rows > 0) {
        echo sprintf("%-12s %-15s %-20s %-12s %-12s\n", 
                    "ID Pesanan", "ID Transaksi", "Nama Kostum", "Hari Lewat", "Status Item");
        echo str_repeat("-", 80) . "\n";
        
        while ($row = $result->fetch_assoc()) {
            echo sprintf("%-12s %-15s %-20s %-12s %-12s\n",
                        $row['id_pesanan'],
                        $row['id_transaksi'],
                        substr($row['nama_kostum'], 0, 18),
                        $row['days_passed'],
                        $row['status_item'] ?? 'NULL');
        }
    } else {
        echo "Tidak ada pesanan yang perlu auto-konfirmasi saat ini.\n";
    }

    echo "\n=== TEST COMPLETED ===\n";

} catch (Exception $e) {
    echo "✗ ERROR: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>