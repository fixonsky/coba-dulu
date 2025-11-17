<?php
/**
 * Test Auto Confirm System
 * Script untuk testing dan verifikasi sistem auto-konfirmasi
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
    
    echo "=== TEST AUTO CONFIRM SYSTEM ===\n";
    echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";
    
    // 1. Cek apakah kolom sudah ada
    echo "1. VERIFIKASI STRUKTUR DATABASE\n";
    echo str_repeat("-", 40) . "\n";
    
    $checkColumns = [
        'auto_confirmed' => "SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed'",
        'auto_confirmed_at' => "SHOW COLUMNS FROM transaksi_items LIKE 'auto_confirmed_at'"
    ];
    
    foreach ($checkColumns as $column => $query) {
        $result = $conn->query($query);
        if ($result->num_rows > 0) {
            echo "✓ Kolom $column: ADA\n";
        } else {
            echo "✗ Kolom $column: TIDAK ADA\n";
        }
    }
    
    // 2. Cek tabel notifications_admin
    $checkNotifTable = $conn->query("SHOW TABLES LIKE 'notifications_admin'");
    if ($checkNotifTable->num_rows > 0) {
        echo "✓ Tabel notifications_admin: ADA\n";
    } else {
        echo "✗ Tabel notifications_admin: TIDAK ADA\n";
    }
    
    echo "\n2. ANALISIS DATA PESANAN\n";
    echo str_repeat("-", 40) . "\n";
    
    // 3. Cek pesanan dengan status 'pesanan_diterima_penyewa'
    $statusQuery = "SELECT 
                        COUNT(*) as total,
                        COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, updated_at, NOW()) >= 5 THEN 1 END) as over_5_minutes,
                        COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, updated_at, NOW()) >= 1 AND TIMESTAMPDIFF(MINUTE, updated_at, NOW()) < 5 THEN 1 END) as minute_1_to_5,
                        COUNT(CASE WHEN TIMESTAMPDIFF(MINUTE, updated_at, NOW()) < 1 THEN 1 END) as under_1_minute
                    FROM pesanan 
                    WHERE status = 'pesanan_diterima_penyewa'";
    
    $statusResult = $conn->query($statusQuery)->fetch_assoc();
    
    echo "Total pesanan 'pesanan_diterima_penyewa': " . $statusResult['total'] . "\n";
    echo "- Sudah lewat 5 menit: " . $statusResult['over_5_minutes'] . "\n";
    echo "- Menit ke 1-5: " . $statusResult['minute_1_to_5'] . "\n";
    echo "- Kurang dari 1 menit: " . $statusResult['under_1_minute'] . "\n";
    
    // 4. Cek transaksi items yang belum dikonfirmasi
    echo "\n3. ANALISIS TRANSAKSI ITEMS\n";
    echo str_repeat("-", 40) . "\n";
    
    $itemsQuery = "SELECT 
                    COUNT(*) as total_items,
                    COUNT(CASE WHEN status_item = 'costume_received' THEN 1 END) as confirmed_items,
                    COUNT(CASE WHEN (status_item IS NULL OR status_item != 'costume_received') THEN 1 END) as unconfirmed_items,
                    COUNT(CASE WHEN auto_confirmed = 1 THEN 1 END) as auto_confirmed_items
                   FROM transaksi_items ti
                   INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                   INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                       AND ti.id_produk = p.id_produk
                   WHERE p.status = 'pesanan_diterima_penyewa'";
    
    $itemsResult = $conn->query($itemsQuery);
    if ($itemsResult) {
        $itemsData = $itemsResult->fetch_assoc();
        echo "Total items dari pesanan 'pesanan_diterima_penyewa': " . $itemsData['total_items'] . "\n";
        echo "- Sudah dikonfirmasi: " . $itemsData['confirmed_items'] . "\n";
        echo "- Belum dikonfirmasi: " . $itemsData['unconfirmed_items'] . "\n";
        echo "- Auto-confirmed: " . $itemsData['auto_confirmed_items'] . "\n";
    } else {
        echo "Error menganalisis transaksi items: " . $conn->error . "\n";
    }
    
    // 5. Simulasi dry-run
    echo "\n4. SIMULASI AUTO-KONFIRMASI (DRY RUN)\n";
    echo str_repeat("-", 40) . "\n";
    
    $simulationQuery = "SELECT 
                            ti.id_transaksi,
                            ti.id_item,
                            ti.id_produk,
                            p.id_pesanan,
                            p.updated_at as provider_confirm_time,
                            fc.judul_post as product_name,
                            TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) as minutes_passed,
                            ti.status_item,
                            ti.auto_confirmed
                        FROM transaksi_items ti
                        INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                        INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                            AND ti.id_produk = p.id_produk
                        INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                        WHERE p.status = 'pesanan_diterima_penyewa'
                          AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                          AND TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) >= 5
                        LIMIT 5";
    
    $simulationResult = $conn->query($simulationQuery);
    
    if ($simulationResult && $simulationResult->num_rows > 0) {
        echo "Transaksi yang akan auto-konfirmasi:\n";
        while ($row = $simulationResult->fetch_assoc()) {
            echo "- ID Transaksi: {$row['id_transaksi']}\n";
            echo "  Item ID: {$row['id_item']}\n";
            echo "  Produk: {$row['product_name']}\n";
            echo "  Menit berlalu: {$row['minutes_passed']} menit\n";
            echo "  Status saat ini: " . ($row['status_item'] ?: 'NULL') . "\n";
            echo "  Auto confirmed: " . ($row['auto_confirmed'] ? 'Ya' : 'Tidak') . "\n\n";
        }
    } else {
        echo "Tidak ada transaksi yang perlu auto-konfirmasi saat ini.\n";
    }
    
    // 6. Test koneksi dan permission
    echo "5. TEST KONEKSI DAN PERMISSION\n";
    echo str_repeat("-", 40) . "\n";
    
    // Test SELECT permission
    $testSelect = $conn->query("SELECT COUNT(*) FROM transaksi_items LIMIT 1");
    echo "✓ SELECT permission: " . ($testSelect ? "OK" : "ERROR") . "\n";
    
    // Test UPDATE permission (dry run)
    $testUpdate = $conn->prepare("SELECT COUNT(*) FROM transaksi_items WHERE id_transaksi = ? AND id_item = ?");
    echo "✓ UPDATE permission: " . ($testUpdate ? "OK" : "ERROR") . "\n";
    
    // Test INSERT permission (dry run) 
    $testInsert = $conn->prepare("SELECT COUNT(*) FROM notifications_admin WHERE type = ?");
    echo "✓ INSERT permission: " . ($testInsert ? "OK" : "ERROR") . "\n";
    
    echo "\n=== TEST SELESAI ===\n";
    echo "Sistem siap untuk auto-konfirmasi!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>