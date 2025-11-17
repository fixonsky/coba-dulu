<?php
// File: remove_booking_dates_helper.php
// Helper function untuk menghapus tanggal booking ketika kostum sudah dikembalikan - IMPROVED ROBUST VERSION

function removeBookingDatesIfBothConfirmed($conn, $transactionId, $productId, $providerId) {
    try {
        error_log("HELPER_ROBUST: Starting booking removal check for transaction: $transactionId, product: $productId, provider: $providerId");
        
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
        
        error_log("HELPER_ROBUST: Provider confirmation check - Found: " . ($providerConfirmed ? 'YES' : 'NO'));
        if ($providerData) {
            error_log("HELPER_ROBUST: Provider data - Dates: {$providerData['tanggal_mulai']} to {$providerData['tanggal_selesai']}");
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
        
        error_log("HELPER_ROBUST: Renter confirmation check - Found: " . ($renterConfirmed ? 'YES' : 'NO'));
        if ($renterData) {
            error_log("HELPER_ROBUST: Renter data - Status: {$renterData['status_item']}");
        }
        
        // 3. Jika kedua pihak sudah konfirmasi, hapus booking dates
        if ($providerConfirmed && $renterConfirmed) {
            error_log("HELPER_ROBUST: Both parties confirmed, proceeding with booking removal");
            
            $startDate = $providerData['tanggal_mulai'];
            $endDate = $providerData['tanggal_selesai'];
            
            error_log("HELPER_ROBUST: Target date range: $startDate to $endDate for product $productId");
            
            // Gunakan separate transaction untuk booking removal
            $bookingConn = new mysqli("localhost", "root", "password123", "daftar_akun");
            if ($bookingConn->connect_error) {
                throw new Exception("Failed to create booking connection: " . $bookingConn->connect_error);
            }
            
            $bookingConn->begin_transaction();
            
            try {
                // 4. Cek dan hapus booking dates dengan lock
                $checkExistingQuery = "SELECT id, date FROM unavailable_dates 
                                      WHERE product_id = ? AND date BETWEEN ? AND ?
                                      ORDER BY date FOR UPDATE";
                $stmtCheck = $bookingConn->prepare($checkExistingQuery);
                if (!$stmtCheck) {
                    throw new Exception("Failed to prepare check query: " . $bookingConn->error);
                }
                
                $stmtCheck->bind_param("iss", $productId, $startDate, $endDate);
                $stmtCheck->execute();
                $existingResult = $stmtCheck->get_result();
                $existingDates = [];
                while ($row = $existingResult->fetch_assoc()) {
                    $existingDates[] = $row;
                }
                $existingCount = count($existingDates);
                
                error_log("HELPER_ROBUST: Found $existingCount existing booking dates to remove");
                
                if ($existingCount > 0) {
                    // 5. Hapus semua tanggal booking dalam range
                    $deleteQuery = "DELETE FROM unavailable_dates 
                                   WHERE product_id = ? AND date BETWEEN ? AND ?";
                    $stmtDelete = $bookingConn->prepare($deleteQuery);
                    if (!$stmtDelete) {
                        throw new Exception("Failed to prepare delete query: " . $bookingConn->error);
                    }
                    
                    $stmtDelete->bind_param("iss", $productId, $startDate, $endDate);
                    
                    if ($stmtDelete->execute()) {
                        $deletedCount = $stmtDelete->affected_rows;
                        error_log("HELPER_ROBUST: Successfully deleted $deletedCount booking dates for product $productId");
                        
                        // Commit booking changes
                        $bookingConn->commit();
                        $bookingConn->close();
                        
                        // 6. Update status_item menjadi 'completed'
                        $updateCompleteQuery = "UPDATE transaksi_items ti
                                               INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                                               SET ti.status_item = 'completed'
                                               WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                        $stmtComplete = $conn->prepare($updateCompleteQuery);
                        if ($stmtComplete) {
                            $stmtComplete->bind_param("sii", $transactionId, $productId, $providerId);
                            if ($stmtComplete->execute()) {
                                error_log("HELPER_ROBUST: Updated status to completed for transaction $transactionId");
                            } else {
                                error_log("HELPER_ROBUST: Failed to update status: " . $stmtComplete->error);
                            }
                        }
                        
                        // 7. Verifikasi penghapusan setelah commit
                        $verifyQuery = "SELECT COUNT(*) as remaining FROM unavailable_dates 
                                       WHERE product_id = ? AND date BETWEEN ? AND ?";
                        $stmtVerify = $conn->prepare($verifyQuery);
                        $stmtVerify->bind_param("iss", $productId, $startDate, $endDate);
                        $stmtVerify->execute();
                        $verifyResult = $stmtVerify->get_result()->fetch_assoc();
                        $remainingCount = $verifyResult['remaining'];
                        
                        error_log("HELPER_ROBUST: Verification - Remaining dates in range: $remainingCount");
                        
                        return [
                            'booking_dates_removed' => true,
                            'deleted_rows' => $deletedCount,
                            'date_range' => "$startDate to $endDate",
                            'status_updated' => 'completed',
                            'product_id' => $productId,
                            'verification' => ['remaining_dates' => $remainingCount],
                            'original_count' => $existingCount,
                            'transaction_used' => 'separate'
                        ];
                    } else {
                        $error = $stmtDelete->error;
                        $bookingConn->rollback();
                        $bookingConn->close();
                        error_log("HELPER_ROBUST: Failed to delete booking dates: $error");
                        return ['booking_dates_removed' => false, 'error' => "Delete failed: $error"];
                    }
                } else {
                    $bookingConn->rollback();
                    $bookingConn->close();
                    error_log("HELPER_ROBUST: No booking dates found to remove for this date range");
                    return [
                        'booking_dates_removed' => false, 
                        'reason' => 'No booking dates found for this date range',
                        'date_range' => "$startDate to $endDate",
                        'product_id' => $productId
                    ];
                }
                
            } catch (Exception $e) {
                $bookingConn->rollback();
                $bookingConn->close();
                throw $e;
            }
            
        } else {
            $reason = [];
            if (!$providerConfirmed) $reason[] = 'Provider not confirmed';
            if (!$renterConfirmed) $reason[] = 'Renter not confirmed';
            
            error_log("HELPER_ROBUST: Both parties not confirmed yet - " . implode(', ', $reason));
            return [
                'booking_dates_removed' => false, 
                'reason' => 'Both parties not confirmed yet: ' . implode(', ', $reason),
                'provider_confirmed' => $providerConfirmed,
                'renter_confirmed' => $renterConfirmed,
                'transaction_id' => $transactionId,
                'product_id' => $productId,
                'provider_id' => $providerId
            ];
        }
        
    } catch (Exception $e) {
        error_log("HELPER_ROBUST: Exception - " . $e->getMessage());
        return ['booking_dates_removed' => false, 'error' => $e->getMessage()];
    }
}

// Function untuk force remove booking dates langsung
function forceRemoveBookingDates($conn, $transactionId, $productId, $providerId) {
    try {
        error_log("FORCE_REMOVE_DIRECT: Starting force removal for transaction: $transactionId, product: $productId, provider: $providerId");
        
        // 1. Ambil tanggal dari riwayat_pesanan
        $getDateQuery = "SELECT tanggal_mulai, tanggal_selesai 
                        FROM riwayat_pesanan 
                        WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?
                        ORDER BY created_at DESC LIMIT 1";
        $stmtDate = $conn->prepare($getDateQuery);
        $stmtDate->bind_param("sii", $transactionId, $productId, $providerId);
        $stmtDate->execute();
        $dateResult = $stmtDate->get_result();
        $dateData = $dateResult->fetch_assoc();
        
        if (!$dateData) {
            return ['success' => false, 'error' => 'No date data found in riwayat_pesanan'];
        }
        
        $startDate = $dateData['tanggal_mulai'];
        $endDate = $dateData['tanggal_selesai'];
        
        error_log("FORCE_REMOVE_DIRECT: Date range: $startDate to $endDate");
        
        // 2. Hapus booking dates langsung
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmtDelete = $conn->prepare($deleteQuery);
        $stmtDelete->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmtDelete->execute()) {
            $deletedCount = $stmtDelete->affected_rows;
            error_log("FORCE_REMOVE_DIRECT: Successfully deleted $deletedCount booking dates");
            
            // 3. Update status to completed
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = 'completed'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmtUpdate = $conn->prepare($updateQuery);
            $stmtUpdate->bind_param("sii", $transactionId, $productId, $providerId);
            $stmtUpdate->execute();
            
            return [
                'success' => true,
                'deleted_rows' => $deletedCount,
                'date_range' => "$startDate to $endDate",
                'product_id' => $productId,
                'status_updated' => true
            ];
        } else {
            error_log("FORCE_REMOVE_DIRECT: Failed to delete: " . $stmtDelete->error);
            return ['success' => false, 'error' => $stmtDelete->error];
        }
        
    } catch (Exception $e) {
        error_log("FORCE_REMOVE_DIRECT: Exception - " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

// Function untuk cleanup semua booking dates yang sudah selesai
function cleanupCompletedBookings($conn) {
    try {
        error_log("CLEANUP_COMPLETED: Starting cleanup of completed bookings");
        
        // Query untuk mencari booking dates yang kedua pihak sudah konfirmasi
        $cleanupQuery = "
            DELETE ud FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item IN ('costume_returned', 'completed')
        ";
        
        $result = $conn->query($cleanupQuery);
        
        if ($result) {
            $deletedCount = $conn->affected_rows;
            error_log("CLEANUP_COMPLETED: Successfully deleted $deletedCount booking dates");
            
            // Update status ke completed untuk semua yang costume_returned
            $updateStatusQuery = "
                UPDATE transaksi_items ti
                INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi 
                    AND ti.id_produk = rp.id_produk AND fc.id_user = rp.id_penyedia
                SET ti.status_item = 'completed'
                WHERE ti.status_item = 'costume_returned'
            ";
            
            $conn->query($updateStatusQuery);
            $updatedCount = $conn->affected_rows;
            
            return [
                'success' => true,
                'deleted_booking_dates' => $deletedCount,
                'updated_status' => $updatedCount
            ];
        } else {
            error_log("CLEANUP_COMPLETED: Failed to cleanup: " . $conn->error);
            return ['success' => false, 'error' => $conn->error];
        }
        
    } catch (Exception $e) {
        error_log("CLEANUP_COMPLETED: Exception - " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
?>