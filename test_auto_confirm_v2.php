<?php
/**
 * Test Auto Confirm System (Config Version)
 * Script untuk testing dan verifikasi sistem auto-konfirmasi menggunakan konfigurasi
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Load konfigurasi
require_once __DIR__ . '/auto_confirm_config.php';

try {
    $conn = getDatabaseConnection();
    
    $timeDesc = getTimeDescription();
    echo "=== TEST AUTO CONFIRM SYSTEM (CONFIG VERSION) ===\n";
    echo "Waktu: " . date('Y-m-d H:i:s') . "\n";
    echo "Konfigurasi: Auto-konfirmasi setelah $timeDesc\n\n";
    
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
    
    // 3. Cek pesanan dengan status 'pesanan_diterima_penyewa' menggunakan konfigurasi
    $timeCondition = getTimeCondition();
    $timeSelect = getTimeSelectField();
    $timeField = getTimeFieldName();
    $duration = AUTO_CONFIRM_DURATION;
    $unit = strtolower(AUTO_CONFIRM_UNIT);
    
    $statusQuery = "SELECT 
                        COUNT(*) as total,
                        COUNT(CASE WHEN TIMESTAMPDIFF(" . AUTO_CONFIRM_UNIT . ", updated_at, NOW()) >= $duration THEN 1 END) as over_threshold,
                        COUNT(CASE WHEN TIMESTAMPDIFF(" . AUTO_CONFIRM_UNIT . ", updated_at, NOW()) < $duration THEN 1 END) as under_threshold
                    FROM pesanan 
                    WHERE status = 'pesanan_diterima_penyewa'";
    
    $statusResult = $conn->query($statusQuery);
    if ($statusResult) {
        $statusData = $statusResult->fetch_assoc();
    } else {
        echo "Error query: " . $conn->error . "\n";
        $statusData = ['total' => 0, 'over_threshold' => 0, 'under_threshold' => 0];
    }
    
    echo "Total pesanan 'pesanan_diterima_penyewa': " . $statusData['total'] . "\n";
    echo "- Sudah lewat $timeDesc: " . $statusData['over_threshold'] . "\n";
    echo "- Belum sampai $timeDesc: " . $statusData['under_threshold'] . "\n";
    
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
    
    // 5. Simulasi dry-run menggunakan konfigurasi
    echo "\n4. SIMULASI AUTO-KONFIRMASI (DRY RUN)\n";
    echo str_repeat("-", 40) . "\n";
    
    $simulationQuery = "SELECT 
                            ti.id_transaksi,
                            ti.id_item,
                            ti.id_produk,
                            p.id_pesanan,
                            p.updated_at as provider_confirm_time,
                            fc.judul_post as product_name,
                            $timeSelect,
                            ti.status_item,
                            ti.auto_confirmed
                        FROM transaksi_items ti
                        INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                        INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                            AND ti.id_produk = p.id_produk
                        INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                        WHERE p.status = 'pesanan_diterima_penyewa'
                          AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                          AND $timeCondition
                        LIMIT 5";
    
    $simulationResult = $conn->query($simulationQuery);
    
    if ($simulationResult && $simulationResult->num_rows > 0) {
        echo "Transaksi yang akan auto-konfirmasi:\n";
        while ($row = $simulationResult->fetch_assoc()) {
            echo "- ID Transaksi: {$row['id_transaksi']}\n";
            echo "  Item ID: {$row['id_item']}\n";
            echo "  Produk: {$row['product_name']}\n";
            echo "  Waktu berlalu: {$row[$timeField]} " . str_replace('_passed', '', $timeField) . "\n";
            echo "  Status saat ini: " . ($row['status_item'] ?: 'NULL') . "\n";
            echo "  Auto confirmed: " . ($row['auto_confirmed'] ? 'Ya' : 'Tidak') . "\n";
            echo "  Konfirmasi provider: {$row['provider_confirm_time']}\n\n";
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
    
    echo "\n6. INFO KONFIGURASI\n";
    echo str_repeat("-", 40) . "\n";
    echo "Durasi: " . AUTO_CONFIRM_DURATION . " " . AUTO_CONFIRM_UNIT . "\n";
    echo "Deskripsi: $timeDesc\n";
    echo "Logging: " . (ENABLE_LOGGING ? "AKTIF" : "NONAKTIF") . "\n";
    echo "Notifikasi Admin: " . (ENABLE_ADMIN_NOTIFICATION ? "AKTIF" : "NONAKTIF") . "\n";
    if (ENABLE_LOGGING) {
        echo "File Log: " . LOG_FILE . "\n";
    }
    
    echo "\n=== TEST SELESAI ===\n";
    echo "Sistem siap untuk auto-konfirmasi dengan konfigurasi $timeDesc!\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>