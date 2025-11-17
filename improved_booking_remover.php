<?php
// File: improved_booking_remover.php
// Fixed version of booking remover

function removeBookingDatesFixed($conn, $transactionId, $productId, $providerId) {
    error_log("REMOVAL_FIXED: Starting removal for $transactionId, $productId, $providerId");
    
    try {
        // 1. Cek provider confirmation
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerQuery);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows == 0) {
            error_log("REMOVAL_FIXED: Provider not confirmed");
            return ["booking_dates_removed" => false, "reason" => "provider_not_confirmed"];
        }
        
        $providerData = $providerResult->fetch_assoc();
        $startDate = $providerData["tanggal_mulai"];
        $endDate = $providerData["tanggal_selesai"];
        
        // 2. Cek renter confirmation
        $renterQuery = "SELECT status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = 'costume_returned'";
        $stmt2 = $conn->prepare($renterQuery);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows == 0) {
            error_log("REMOVAL_FIXED: Renter not confirmed");
            return ["booking_dates_removed" => false, "reason" => "renter_not_confirmed"];
        }
        
        // 3. Both confirmed, remove booking dates
        error_log("REMOVAL_FIXED: Both confirmed, removing dates $startDate to $endDate");
        
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            error_log("REMOVAL_FIXED: Deleted $deletedCount booking dates");
            
            // Update status
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = 'completed'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmt4 = $conn->prepare($updateQuery);
            $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt4->execute();
            
            return [
                "booking_dates_removed" => true,
                "deleted_rows" => $deletedCount,
                "date_range" => "$startDate to $endDate"
            ];
        } else {
            error_log("REMOVAL_FIXED: Delete failed: " . $stmt3->error);
            return ["booking_dates_removed" => false, "reason" => "delete_failed", "error" => $stmt3->error];
        }
        
    } catch (Exception $e) {
        error_log("REMOVAL_FIXED: Exception: " . $e->getMessage());
        return ["booking_dates_removed" => false, "reason" => "exception", "error" => $e->getMessage()];
    }
}
?>