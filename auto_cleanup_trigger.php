<?php
// File: auto_cleanup_trigger.php
// Trigger otomatis untuk cleanup booking dates

require_once 'integrated_auto_cleanup.php';

// Fungsi untuk menjalankan cleanup otomatis pada semua transaksi yang eligible
function runScheduledCleanup() {
    global $conn;
    
    try {
        error_log("Running scheduled cleanup check...");
        
        // Cari semua transaksi yang eligible untuk cleanup
        $eligibleQuery = "
            SELECT DISTINCT rp.id_transaksi
            FROM riwayat_pesanan rp
            LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
            LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk 
                                               AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
            WHERE rp.tanggal_pengembalian IS NOT NULL 
            AND ti.status_item = 'costume_returned'
            AND ud.id IS NOT NULL";
        
        $result = $conn->query($eligibleQuery);
        $cleanupCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            $cleanupResult = integratedAutoCleanup($row['id_transaksi'], null, 'scheduled_cleanup');
            if ($cleanupResult['success'] && $cleanupResult['total_cleaned'] > 0) {
                $cleanupCount += $cleanupResult['total_cleaned'];
            }
        }
        
        error_log("Scheduled cleanup completed: $cleanupCount booking dates removed");
        return $cleanupCount;
        
    } catch (Exception $e) {
        error_log("Error in scheduled cleanup: " . $e->getMessage());
        return 0;
    }
}

// Jika dipanggil langsung via HTTP
if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    
    $cleanedCount = runScheduledCleanup();
    
    echo json_encode([
        'success' => true,
        'message' => "Scheduled cleanup completed",
        'cleaned_dates' => $cleanedCount,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}
?>