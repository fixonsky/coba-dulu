<?php
// File: cleanup_completed_bookings.php (FIXED VERSION dengan Debug)
require_once 'koneksi.php';

function cleanupCompletedBookings() {
    global $conn;
    
    try {
        error_log("🚀 Starting booking cleanup process...");
        
        // Query yang lebih sederhana dan tepat
        $findCompletedQuery = "SELECT DISTINCT 
                rp.id_transaksi,
                rp.id_produk,
                rp.id_penyedia,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                rp.nama_kostum,
                ti.status_item
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON (
                ti.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk
            )
            INNER JOIN form_katalog fc ON (
                fc.id = rp.id_produk 
                AND fc.id_user = rp.id_penyedia
            )
            WHERE ti.status_item = 'costume_returned'
            ORDER BY rp.tanggal_pengembalian DESC";
        
        error_log("🔍 Executing query to find completed bookings...");
        $result = $conn->query($findCompletedQuery);
        
        if (!$result) {
            error_log("❌ Query error: " . $conn->error);
            return ['error' => 'Query failed: ' . $conn->error];
        }
        
        error_log("📊 Found {$result->num_rows} completed bookings");
        
        if ($result->num_rows == 0) {
            error_log("✅ No completed bookings found that need cleanup.");
            return ['cleaned' => 0, 'details' => [], 'message' => 'No bookings to clean'];
        }
        
        $cleanedCount = 0;
        $details = [];
        
        $conn->begin_transaction();
        
        try {
            while ($row = $result->fetch_assoc()) {
                error_log("🎯 Processing: {$row['nama_kostum']} (Product ID: {$row['id_produk']}) - Range: {$row['tanggal_mulai']} to {$row['tanggal_selesai']}");
                
                // Cek dulu apakah ada booking dates yang perlu dihapus
                $checkQuery = "SELECT COUNT(*) as total FROM unavailable_dates 
                              WHERE product_id = ? AND date BETWEEN ? AND ?";
                $stmtCheck = $conn->prepare($checkQuery);
                $stmtCheck->bind_param("iss", $row['id_produk'], $row['tanggal_mulai'], $row['tanggal_selesai']);
                $stmtCheck->execute();
                $checkResult = $stmtCheck->get_result()->fetch_assoc();
                
                $totalDates = $checkResult['total'];
                error_log("📅 Found {$totalDates} booking dates to clean for product {$row['id_produk']}");
                
                if ($totalDates > 0) {
                    // Hapus booking dates
                    $deleteQuery = "DELETE FROM unavailable_dates 
                                   WHERE product_id = ? AND date BETWEEN ? AND ?";
                    $stmtDelete = $conn->prepare($deleteQuery);
                    $stmtDelete->bind_param("iss", $row['id_produk'], $row['tanggal_mulai'], $row['tanggal_selesai']);
                    
                    if ($stmtDelete->execute()) {
                        $deletedRows = $stmtDelete->affected_rows;
                        error_log("✅ Successfully deleted {$deletedRows} booking dates for {$row['nama_kostum']}");
                        
                        // Update status ke completed
                        $updateQuery = "UPDATE transaksi_items ti
                                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                                       SET ti.status_item = 'completed'
                                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                        $stmtUpdate = $conn->prepare($updateQuery);
                        $stmtUpdate->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $row['id_penyedia']);
                        $stmtUpdate->execute();
                        
                        $cleanedCount++;
                        $details[] = [
                            'costume_name' => $row['nama_kostum'],
                            'product_id' => $row['id_produk'],
                            'transaction_id' => $row['id_transaksi'],
                            'date_range' => $row['tanggal_mulai'] . ' to ' . $row['tanggal_selesai'],
                            'deleted_dates' => $deletedRows
                        ];
                    } else {
                        error_log("❌ Failed to delete booking dates for {$row['nama_kostum']}: " . $stmtDelete->error);
                    }
                } else {
                    error_log("ℹ️ No booking dates found for {$row['nama_kostum']} - already clean");
                }
            }
            
            $conn->commit();
            error_log("🎉 Cleanup completed successfully. Cleaned {$cleanedCount} bookings.");
            
            return [
                'cleaned' => $cleanedCount, 
                'details' => $details,
                'success' => true,
                'message' => "Successfully cleaned {$cleanedCount} completed bookings"
            ];
            
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
        
    } catch (Exception $e) {
        error_log("❌ Error during cleanup: " . $e->getMessage());
        return ['error' => $e->getMessage(), 'success' => false];
    }
}

// Jika script dijalankan langsung dari command line
if (php_sapi_name() === 'cli') {
    echo "=== Booking Cleanup Script ===\n";
    echo "Time: " . date('Y-m-d H:i:s') . "\n\n";
    
    $result = cleanupCompletedBookings();
    
    echo "\n=== Summary ===\n";
    if (isset($result['success']) && $result['success']) {
        echo "Cleaned bookings: " . ($result['cleaned'] ?? 0) . "\n";
        if (!empty($result['details'])) {
            echo "\nDetails:\n";
            foreach ($result['details'] as $detail) {
                echo "- {$detail['costume_name']} (ID: {$detail['product_id']}): {$detail['deleted_dates']} dates removed\n";
            }
        }
    } else {
        echo "Error: " . ($result['error'] ?? 'Unknown error') . "\n";
        exit(1);
    }
    
    exit(0);
}
?>