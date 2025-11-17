<?php
// File: remove_booking_dates_helper_fixed.php
// Helper function untuk menghapus tanggal booking ketika kostum sudah dikembalikan - VERSI FIXED

function removeBookingDatesIfBothConfirmed($conn, $transactionId, $productId, $providerId) {
    try {
        error_log("HELPER_FIXED: Starting booking removal check for transaction: $transactionId, product: $productId, provider: $providerId");
        
        // Tambahkan slight delay untuk memastikan data sudah tersimpan
        usleep(100000); // 100ms delay
        
        // 1. Cek apakah provider sudah konfirmasi return (kostum sudah dipindah ke riwayat)
        $checkProviderQuery = "SELECT id_riwayat, tanggal_mulai, tanggal_selesai, created_at 
                              FROM riwayat_pesanan 
                              WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?
                              ORDER BY created_at DESC LIMIT 1";
        $stmtProvider = $conn->prepare($checkProviderQuery);
        if (!$stmtProvider) {
            throw new Exception("Failed to prepare provider query: " . $conn->error);
        }
        
        $stmtProvider->bind_param("sii", $transactionId, $productId, $providerId);
        $stmtProvider->execute();
        $providerResult = $stmtProvider->get_result();
        $providerData = $providerResult->fetch_assoc();
        $providerConfirmed = !empty($providerData);
        
        error_log("HELPER_FIXED: Provider confirmation check - Found: " . ($providerConfirmed ? 'YES' : 'NO'));
        if ($providerData) {
            error_log("HELPER_FIXED: Provider data - ID: {$providerData['id_riwayat']}, Dates: {$providerData['tanggal_mulai']} to {$providerData['tanggal_selesai']}");
        }
        
        // 2. Cek apakah penyewa sudah konfirmasi return (status_item = 'costume_returned')
        $checkRenterQuery = "SELECT ti.id, ti.status_item, ti.id_transaksi, ti.id_produk, fc.id_user
                            FROM transaksi_items ti
                            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                            WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ? 
                            AND ti.status_item = 'costume_returned'
                            LIMIT 1";
        $stmtRenter = $conn->prepare($checkRenterQuery);
        if (!$stmtRenter) {
            throw new Exception("Failed to prepare renter query: " . $conn->error);
        }
        
        $stmtRenter->bind_param("sii", $transactionId, $productId, $providerId);
        $stmtRenter->execute();
        $renterResult = $stmtRenter->get_result();
        $renterData = $renterResult->fetch_assoc();
        $renterConfirmed = !empty($renterData);
        
        error_log("HELPER_FIXED: Renter confirmation check - Found: " . ($renterConfirmed ? 'YES' : 'NO'));
        if ($renterData) {
            error_log("HELPER_FIXED: Renter data - ID: {$renterData['id']}, Status: {$renterData['status_item']}");
        }
        
        // 3. Jika kedua pihak sudah konfirmasi, hapus booking dates
        if ($providerConfirmed && $renterConfirmed) {
            error_log("HELPER_FIXED: Both parties confirmed, proceeding with booking removal");
            
            $startDate = $providerData['tanggal_mulai'];
            $endDate = $providerData['tanggal_selesai'];
            
            error_log("HELPER_FIXED: Target date range: $startDate to $endDate for product $productId");
            
            // 4. Cek berapa booking dates yang ada dalam range ini
            $checkExistingQuery = "SELECT id, date FROM unavailable_dates 
                                  WHERE product_id = ? AND date BETWEEN ? AND ?
                                  ORDER BY date";
            $stmtCheck = $conn->prepare($checkExistingQuery);
            if (!$stmtCheck) {
                throw new Exception("Failed to prepare check query: " . $conn->error);
            }
            
            $stmtCheck->bind_param("iss", $productId, $startDate, $endDate);
            $stmtCheck->execute();
            $existingResult = $stmtCheck->get_result();
            $existingDates = [];
            while ($row = $existingResult->fetch_assoc()) {
                $existingDates[] = $row;
            }
            $existingCount = count($existingDates);
            
            error_log("HELPER_FIXED: Found $existingCount existing booking dates to remove");
            foreach ($existingDates as $dateRow) {
                error_log("HELPER_FIXED: - ID {$dateRow['id']}: {$dateRow['date']}");
            }
            
            if ($existingCount > 0) {
                // 5. Hapus semua tanggal booking dalam range
                $deleteQuery = "DELETE FROM unavailable_dates 
                               WHERE product_id = ? AND date BETWEEN ? AND ?";
                $stmtDelete = $conn->prepare($deleteQuery);
                if (!$stmtDelete) {
                    throw new Exception("Failed to prepare delete query: " . $conn->error);
                }
                
                $stmtDelete->bind_param("iss", $productId, $startDate, $endDate);
                
                if ($stmtDelete->execute()) {
                    $deletedCount = $stmtDelete->affected_rows;
                    error_log("HELPER_FIXED: Successfully deleted $deletedCount booking dates for product $productId");
                    
                    // 6. Update status_item menjadi 'completed' untuk menandai selesai
                    $updateCompleteQuery = "UPDATE transaksi_items ti
                                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                                           SET ti.status_item = 'completed'
                                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                    $stmtComplete = $conn->prepare($updateCompleteQuery);
                    if ($stmtComplete) {
                        $stmtComplete->bind_param("sii", $transactionId, $productId, $providerId);
                        if ($stmtComplete->execute()) {
                            error_log("HELPER_FIXED: Updated status to completed for transaction $transactionId");
                        } else {
                            error_log("HELPER_FIXED: Failed to update status: " . $stmtComplete->error);
                        }
                    }
                    
                    // 7. Verifikasi penghapusan
                    $verifyQuery = "SELECT COUNT(*) as remaining FROM unavailable_dates 
                                   WHERE product_id = ? AND date BETWEEN ? AND ?";
                    $stmtVerify = $conn->prepare($verifyQuery);
                    $stmtVerify->bind_param("iss", $productId, $startDate, $endDate);
                    $stmtVerify->execute();
                    $verifyResult = $stmtVerify->get_result()->fetch_assoc();
                    $remainingCount = $verifyResult['remaining'];
                    
                    error_log("HELPER_FIXED: Verification - Remaining dates in range: $remainingCount");
                    
                    return [
                        'booking_dates_removed' => true,
                        'deleted_rows' => $deletedCount,
                        'date_range' => "$startDate to $endDate",
                        'status_updated' => 'completed',
                        'product_id' => $productId,
                        'verification' => ['remaining_dates' => $remainingCount],
                        'original_count' => $existingCount,
                        'provider_confirmed_at' => $providerData['created_at'],
                        'renter_confirmed_id' => $renterData['id']
                    ];
                } else {
                    $error = $stmtDelete->error;
                    error_log("HELPER_FIXED: Failed to delete booking dates: $error");
                    return ['booking_dates_removed' => false, 'error' => "Delete failed: $error"];
                }
            } else {
                error_log("HELPER_FIXED: No booking dates found to remove for this date range");
                return [
                    'booking_dates_removed' => false, 
                    'reason' => 'No booking dates found for this date range',
                    'date_range' => "$startDate to $endDate",
                    'product_id' => $productId
                ];
            }
        } else {
            $reason = [];
            if (!$providerConfirmed) $reason[] = 'Provider not confirmed';
            if (!$renterConfirmed) $reason[] = 'Renter not confirmed';
            
            error_log("HELPER_FIXED: Both parties not confirmed yet - " . implode(', ', $reason));
            return [
                'booking_dates_removed' => false, 
                'reason' => 'Both parties not confirmed yet: ' . implode(', ', $reason),
                'provider_confirmed' => $providerConfirmed,
                'renter_confirmed' => $renterConfirmed,
                'details' => [
                    'provider_data' => $providerData,
                    'renter_data' => $renterData
                ]
            ];
        }
        
    } catch (Exception $e) {
        error_log("HELPER_FIXED: Exception - " . $e->getMessage());
        error_log("HELPER_FIXED: Stack trace - " . $e->getTraceAsString());
        return ['booking_dates_removed' => false, 'error' => $e->getMessage()];
    }
}

// Function untuk testing manual
function testBookingRemoval($conn, $transactionId, $productId, $providerId) {
    echo "<h3>🧪 Testing Booking Removal</h3>";
    echo "<p><strong>Parameters:</strong> Transaction=$transactionId, Product=$productId, Provider=$providerId</p>";
    
    $result = removeBookingDatesIfBothConfirmed($conn, $transactionId, $productId, $providerId);
    
    echo "<h4>Result:</h4>";
    echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT) . "</pre>";
    
    return $result;
}
?>