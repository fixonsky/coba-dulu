<?php
// File: auto_cleanup_booking_dates.php
// Cleanup otomatis booking dates saat kedua pihak konfirmasi - IMPROVED VERSION

function autoCleanupBookingDates($conn, $idTransaksi, $idProduk = null) {
    try {
        // Log untuk debugging
        error_log("AUTO_CLEANUP: Called for transaction: $idTransaksi, product: " . ($idProduk ?? 'all'));
        
        // Query untuk mencari items yang eligible untuk cleanup dengan kondisi yang lebih ketat
        $cleanupQuery = "
            SELECT DISTINCT
                rp.id_transaksi,
                rp.id_produk,
                rp.nama_kostum,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                rp.tanggal_pengembalian,
                ti.status_item,
                COUNT(DISTINCT ud.id) as booking_count
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON (
                ti.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk
            )
            INNER JOIN unavailable_dates ud ON (
                ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            )
            WHERE rp.id_transaksi = ?";
        
        $params = [$idTransaksi];
        $paramTypes = "s";
        
        // Jika ada produk spesifik, tambahkan filter
        if ($idProduk !== null) {
            $cleanupQuery .= " AND rp.id_produk = ?";
            $params[] = $idProduk;
            $paramTypes .= "i";
        }
        
        $cleanupQuery .= " 
            AND rp.tanggal_pengembalian IS NOT NULL 
            AND ti.status_item = 'costume_returned'
            GROUP BY rp.id_transaksi, rp.id_produk
            HAVING booking_count > 0";
        
        error_log("AUTO_CLEANUP: Executing cleanup query with params: " . implode(', ', $params));
        
        $stmt = $conn->prepare($cleanupQuery);
        if (!$stmt) {
            throw new Exception("Failed to prepare cleanup query: " . $conn->error);
        }
        
        $stmt->bind_param($paramTypes, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $cleanedItems = [];
        $totalDeleted = 0;
        
        while ($row = $result->fetch_assoc()) {
            error_log("AUTO_CLEANUP: Processing item - Product: {$row['id_produk']}, Booking count: {$row['booking_count']}");
            
            // Gunakan transaction terpisah untuk menghindari deadlock
            $deleteConn = new mysqli("localhost", "root", "password123", "daftar_akun");
            if ($deleteConn->connect_error) {
                error_log("AUTO_CLEANUP: Failed to create delete connection");
                continue;
            }
            
            $deleteConn->begin_transaction();
            
            try {
                // Hapus booking dates untuk item ini
                $deleteQuery = "DELETE FROM unavailable_dates 
                               WHERE product_id = ? 
                               AND date BETWEEN ? AND ?";
                
                $deleteStmt = $deleteConn->prepare($deleteQuery);
                $deleteStmt->bind_param("iss", 
                    $row['id_produk'], 
                    $row['tanggal_mulai'], 
                    $row['tanggal_selesai']
                );
                
                if ($deleteStmt->execute()) {
                    $deletedCount = $deleteStmt->affected_rows;
                    $totalDeleted += $deletedCount;
                    
                    // Update status item ke completed
                    $updateStatusQuery = "UPDATE transaksi_items 
                                         SET status_item = 'completed' 
                                         WHERE id_transaksi = ? AND id_produk = ?";
                    $updateStmt = $deleteConn->prepare($updateStatusQuery);
                    $updateStmt->bind_param("si", $row['id_transaksi'], $row['id_produk']);
                    $updateStmt->execute();
                    
                    $cleanedItems[] = [
                        'transaksi' => $row['id_transaksi'],
                        'produk' => $row['id_produk'],
                        'nama_kostum' => $row['nama_kostum'],
                        'deleted_dates' => $deletedCount,
                        'date_range' => $row['tanggal_mulai'] . ' to ' . $row['tanggal_selesai'],
                        'status' => 'completed'
                    ];
                    
                    error_log("AUTO_CLEANUP: Successfully deleted $deletedCount booking dates for product {$row['id_produk']} ({$row['nama_kostum']})");
                    
                    $deleteConn->commit();
                } else {
                    throw new Exception("Failed to delete booking dates: " . $deleteStmt->error);
                }
                
            } catch (Exception $deleteError) {
                $deleteConn->rollback();
                error_log("AUTO_CLEANUP: Error deleting booking dates for product {$row['id_produk']}: " . $deleteError->getMessage());
            } finally {
                $deleteConn->close();
            }
        }
        
        $message = $totalDeleted > 0 
            ? "Auto cleanup completed: $totalDeleted booking dates removed" 
            : "No booking dates were eligible for removal";
            
        error_log("AUTO_CLEANUP: Final result - Total deleted: $totalDeleted");
        
        return [
            'success' => true,
            'total_deleted' => $totalDeleted,
            'items_cleaned' => $cleanedItems,
            'message' => $message
        ];
        
    } catch (Exception $e) {
        error_log("AUTO_CLEANUP: Error in auto cleanup: " . $e->getMessage());
        return [
            'success' => false,
            'total_deleted' => 0,
            'items_cleaned' => [],
            'message' => 'Auto cleanup error: ' . $e->getMessage()
        ];
    }
}

// Function untuk cek dan jalankan cleanup jika diperlukan - IMPROVED VERSION
function checkAndRunAutoCleanup($conn, $idTransaksi, $idProduk = null) {
    try {
        error_log("AUTO_CLEANUP: === DEBUGGING START ===");
        error_log("AUTO_CLEANUP: Checking eligibility for transaction: $idTransaksi, product: " . ($idProduk ?? 'all'));
        
        // DEBUGGING: Cek apakah data ada di riwayat_pesanan
        $debugRiwayatQuery = "SELECT * FROM riwayat_pesanan WHERE id_transaksi = ?";
        if ($idProduk !== null) {
            $debugRiwayatQuery .= " AND id_produk = ?";
        }
        $debugStmt = $conn->prepare($debugRiwayatQuery);
        if ($idProduk !== null) {
            $debugStmt->bind_param("si", $idTransaksi, $idProduk);
        } else {
            $debugStmt->bind_param("s", $idTransaksi);
        }
        $debugStmt->execute();
        $debugResult = $debugStmt->get_result();
        error_log("AUTO_CLEANUP: Found " . $debugResult->num_rows . " records in riwayat_pesanan");
        while ($row = $debugResult->fetch_assoc()) {
            error_log("AUTO_CLEANUP: Riwayat data: " . json_encode($row));
        }
        
        // DEBUGGING: Cek status transaksi_items
        $debugStatusQuery = "SELECT id_transaksi, id_produk, status_item FROM transaksi_items WHERE id_transaksi = ?";
        if ($idProduk !== null) {
            $debugStatusQuery .= " AND id_produk = ?";
        }
        $debugStatusStmt = $conn->prepare($debugStatusQuery);
        if ($idProduk !== null) {
            $debugStatusStmt->bind_param("si", $idTransaksi, $idProduk);
        } else {
            $debugStatusStmt->bind_param("s", $idTransaksi);
        }
        $debugStatusStmt->execute();
        $debugStatusResult = $debugStatusStmt->get_result();
        error_log("AUTO_CLEANUP: Found " . $debugStatusResult->num_rows . " records in transaksi_items");
        while ($row = $debugStatusResult->fetch_assoc()) {
            error_log("AUTO_CLEANUP: Status data: " . json_encode($row));
        }
        
        // DEBUGGING: Cek unavailable_dates
        if ($idProduk !== null) {
            $debugUnavailableQuery = "SELECT * FROM unavailable_dates WHERE product_id = ?";
            $debugUnavailableStmt = $conn->prepare($debugUnavailableQuery);
            $debugUnavailableStmt->bind_param("i", $idProduk);
            $debugUnavailableStmt->execute();
            $debugUnavailableResult = $debugUnavailableStmt->get_result();
            error_log("AUTO_CLEANUP: Found " . $debugUnavailableResult->num_rows . " booking dates for product $idProduk");
            while ($row = $debugUnavailableResult->fetch_assoc()) {
                error_log("AUTO_CLEANUP: Booking date: " . json_encode($row));
            }
        }
        
        // Cek apakah ada items yang memenuhi syarat untuk di-cleanup
        $checkQuery = "
            SELECT COUNT(DISTINCT rp.id_produk) as eligible_count,
                   rp.id_transaksi, rp.id_produk, rp.tanggal_pengembalian, ti.status_item
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON (
                ti.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk
            )
            INNER JOIN unavailable_dates ud ON (
                ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            )
            WHERE rp.id_transaksi = ?
            AND rp.tanggal_pengembalian IS NOT NULL 
            AND ti.status_item = 'costume_returned'";
        
        $params = [$idTransaksi];
        $paramTypes = "s";
        
        if ($idProduk !== null) {
            $checkQuery .= " AND rp.id_produk = ?";
            $params[] = $idProduk;
            $paramTypes .= "i";
        }
        
        $checkQuery .= " GROUP BY rp.id_transaksi, rp.id_produk";
        
        error_log("AUTO_CLEANUP: Executing check query: $checkQuery");
        error_log("AUTO_CLEANUP: With params: " . json_encode($params));
        
        $stmt = $conn->prepare($checkQuery);
        if (!$stmt) {
            throw new Exception("Failed to prepare check query: " . $conn->error);
        }
        
        $stmt->bind_param($paramTypes, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $data = $result->fetch_assoc();
            $eligibleCount = $data['eligible_count'];
            error_log("AUTO_CLEANUP: Eligible data: " . json_encode($data));
        } else {
            $eligibleCount = 0;
            error_log("AUTO_CLEANUP: No eligible records found");
        }
        
        error_log("AUTO_CLEANUP: Found $eligibleCount eligible items for cleanup");
        error_log("AUTO_CLEANUP: === DEBUGGING END ===");
        
        if ($eligibleCount > 0) {
            return autoCleanupBookingDates($conn, $idTransaksi, $idProduk);
        } else {
            return [
                'success' => true,
                'total_deleted' => 0,
                'items_cleaned' => [],
                'message' => 'No items eligible for cleanup - waiting for both parties confirmation'
            ];
        }
        
    } catch (Exception $e) {
        error_log("AUTO_CLEANUP: Error in eligibility check: " . $e->getMessage());
        return [
            'success' => false,
            'total_deleted' => 0,
            'items_cleaned' => [],
            'message' => 'Eligibility check error: ' . $e->getMessage()
        ];
    }
}
?>