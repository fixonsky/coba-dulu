<?php
// File: integrated_auto_cleanup.php
// Sistem cleanup otomatis yang terintegrasi

require_once 'koneksi.php';

function integratedAutoCleanup($idTransaksi, $idProduk = null, $triggerPoint = 'unknown') {
    global $conn;
    
    try {
        error_log("Integrated auto cleanup triggered from: $triggerPoint for transaction: $idTransaksi");
        
        // Cek apakah ada items yang sudah siap untuk cleanup
        $eligibleQuery = "
            SELECT 
                rp.id_transaksi,
                rp.id_produk,
                rp.nama_kostum,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                rp.tanggal_pengembalian as provider_confirmed,
                ti.status_item as renter_status,
                COUNT(ud.id) as booking_count
            FROM riwayat_pesanan rp
            LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
            LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk 
                                               AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
            WHERE rp.id_transaksi = ?";
        
        $params = [$idTransaksi];
        $paramTypes = "s";
        
        if ($idProduk !== null) {
            $eligibleQuery .= " AND rp.id_produk = ?";
            $params[] = $idProduk;
            $paramTypes .= "i";
        }
        
        $eligibleQuery .= " GROUP BY rp.id_transaksi, rp.id_produk";
        
        $stmt = $conn->prepare($eligibleQuery);
        $stmt->bind_param($paramTypes, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $cleanupResults = [];
        $totalCleaned = 0;
        
        while ($row = $result->fetch_assoc()) {
            // Cek apakah kedua pihak sudah konfirmasi
            $providerConfirmed = !empty($row['provider_confirmed']);
            $renterConfirmed = ($row['renter_status'] === 'costume_returned');
            $hasBookingDates = ($row['booking_count'] > 0);
            
            error_log("Checking item: Transaction {$row['id_transaksi']}, Product {$row['id_produk']} - Provider: " . 
                     ($providerConfirmed ? 'YES' : 'NO') . ", Renter: " . 
                     ($renterConfirmed ? 'YES' : 'NO') . ", Booking dates: {$row['booking_count']}");
            
            // Jika kedua pihak sudah konfirmasi dan ada booking dates
            if ($providerConfirmed && $renterConfirmed && $hasBookingDates) {
                
                error_log("Both parties confirmed for product {$row['id_produk']}, proceeding with cleanup");
                
                // Hapus booking dates
                $deleteQuery = "DELETE FROM unavailable_dates 
                               WHERE product_id = ? 
                               AND date BETWEEN ? AND ?";
                
                $deleteStmt = $conn->prepare($deleteQuery);
                $deleteStmt->bind_param("iss", 
                    $row['id_produk'], 
                    $row['tanggal_mulai'], 
                    $row['tanggal_selesai']
                );
                
                if ($deleteStmt->execute()) {
                    $deletedCount = $deleteStmt->affected_rows;
                    $totalCleaned += $deletedCount;
                    
                    // Update status ke completed
                    $updateQuery = "UPDATE transaksi_items 
                                   SET status_item = 'completed' 
                                   WHERE id_transaksi = ? AND id_produk = ?";
                    $updateStmt = $conn->prepare($updateQuery);
                    $updateStmt->bind_param("si", $row['id_transaksi'], $row['id_produk']);
                    $updateStmt->execute();
                    
                    $cleanupResults[] = [
                        'transaksi' => $row['id_transaksi'],
                        'produk' => $row['id_produk'],
                        'nama_kostum' => $row['nama_kostum'],
                        'deleted_dates' => $deletedCount,
                        'date_range' => $row['tanggal_mulai'] . ' to ' . $row['tanggal_selesai']
                    ];
                    
                    error_log("SUCCESS: Cleaned $deletedCount booking dates for {$row['nama_kostum']}");
                } else {
                    error_log("ERROR: Failed to delete booking dates: " . $deleteStmt->error);
                }
            } else {
                error_log("Not ready for cleanup - Provider: " . ($providerConfirmed ? 'YES' : 'NO') . 
                         ", Renter: " . ($renterConfirmed ? 'YES' : 'NO') . 
                         ", Booking dates: {$row['booking_count']}");
            }
        }
        
        return [
            'success' => true,
            'total_cleaned' => $totalCleaned,
            'cleaned_items' => $cleanupResults,
            'trigger_point' => $triggerPoint
        ];
        
    } catch (Exception $e) {
        error_log("Error in integrated auto cleanup: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'trigger_point' => $triggerPoint
        ];
    }
}

// Function untuk dipanggil dari update_costume_returned_fixed.php
function cleanupAfterRenterConfirmation($idTransaksi, $providerId, $userId) {
    return integratedAutoCleanup($idTransaksi, null, 'renter_confirmation');
}

// Function untuk dipanggil dari proses_pesanan.php
function cleanupAfterProviderConfirmation($idTransaksi, $idProduk = null) {
    return integratedAutoCleanup($idTransaksi, $idProduk, 'provider_confirmation');
}
?>