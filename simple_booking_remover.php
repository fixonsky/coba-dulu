<?php
// File: simple_booking_remover.php
// Versi sederhana dari booking remover yang lebih reliable

function removeBookingDatesSimple($conn, $transactionId, $productId, $providerId) {
    try {
        error_log("SIMPLE_REMOVER: Checking transaction $transactionId, product $productId, provider $providerId");
        
        // 1. Cek apakah provider sudah konfirmasi (ada di riwayat_pesanan)
        $providerCheck = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerCheck);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows == 0) {
            error_log("SIMPLE_REMOVER: Provider not confirmed yet");
            return ['booking_dates_removed' => false, 'reason' => 'provider_not_confirmed'];
        }
        
        $providerData = $providerResult->fetch_assoc();
        $startDate = $providerData['tanggal_mulai'];
        $endDate = $providerData['tanggal_selesai'];
        
        // 2. Cek apakah renter sudah konfirmasi (status = costume_returned)
        $renterCheck = "SELECT ti.status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = 'costume_returned'";
        $stmt2 = $conn->prepare($renterCheck);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows == 0) {
            error_log("SIMPLE_REMOVER: Renter not confirmed yet");
            return ['booking_dates_removed' => false, 'reason' => 'renter_not_confirmed'];
        }
        
        // 3. Kedua pihak sudah konfirmasi, hapus booking dates
        error_log("SIMPLE_REMOVER: Both confirmed, removing dates $startDate to $endDate for product $productId");
        
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            error_log("SIMPLE_REMOVER: Successfully deleted $deletedCount booking dates");
            
            // 4. Update status ke completed
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = 'completed'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmt4 = $conn->prepare($updateQuery);
            $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt4->execute();
            
            return [
                'booking_dates_removed' => true,
                'deleted_rows' => $deletedCount,
                'date_range' => "$startDate to $endDate",
                'status_updated' => 'completed'
            ];
        } else {
            error_log("SIMPLE_REMOVER: Failed to delete booking dates: " . $stmt3->error);
            return ['booking_dates_removed' => false, 'reason' => 'delete_failed', 'error' => $stmt3->error];
        }
        
    } catch (Exception $e) {
        error_log("SIMPLE_REMOVER: Exception - " . $e->getMessage());
        return ['booking_dates_removed' => false, 'reason' => 'exception', 'error' => $e->getMessage()];
    }
}

function autoCleanupBookingDates($conn) {
    try {
        error_log("AUTO_CLEANUP: Starting automatic cleanup");
        
        $findQuery = "
            SELECT DISTINCT ud.product_id, rp.id_transaksi, rp.id_penyedia,
                   rp.tanggal_mulai, rp.tanggal_selesai,
                   COUNT(ud.id) as booking_count
            FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            AND ti.status_item = 'costume_returned'
            GROUP BY ud.product_id, rp.id_transaksi, rp.id_penyedia
        ";
        
        $result = $conn->query($findQuery);
        $cleanupCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            $cleanupResult = removeBookingDatesSimple(
                $conn,
                $row['id_transaksi'],
                $row['product_id'],
                $row['id_penyedia']
            );
            
            if ($cleanupResult['booking_dates_removed']) {
                $cleanupCount += $cleanupResult['deleted_rows'];
                error_log("AUTO_CLEANUP: Cleaned up {$cleanupResult['deleted_rows']} dates for product {$row['product_id']}");
            }
        }
        
        return [
            'success' => true,
            'total_cleaned' => $cleanupCount
        ];
        
    } catch (Exception $e) {
        error_log("AUTO_CLEANUP: Exception - " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
?>