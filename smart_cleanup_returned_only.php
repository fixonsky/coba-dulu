<?php
// File: smart_cleanup_returned_only.php
// Cleanup hanya booking dates yang benar-benar sudah dikembalikan kedua pihak

require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        echo "=== SMART CLEANUP - HANYA YANG SUDAH DIKEMBALIKAN ===\n";
        echo "Time: " . date('Y-m-d H:i:s') . "\n\n";
        
        echo "🔍 STEP 1: Mencari data yang sudah dikembalikan kedua pihak...\n\n";
        
        // STEP 1: Cari semua data di riwayat_pesanan (provider sudah konfirmasi)
        $riwayatQuery = "SELECT id_transaksi, id_produk, id_penyedia, nama_kostum, 
                        tanggal_mulai, tanggal_selesai, tanggal_pengembalian
                        FROM riwayat_pesanan 
                        ORDER BY tanggal_pengembalian DESC";
        
        $riwayatResult = $conn->query($riwayatQuery);
        
        if (!$riwayatResult || $riwayatResult->num_rows == 0) {
            echo "❌ Tidak ada data di riwayat_pesanan (provider belum ada yang konfirmasi return)\n";
            exit;
        }
        
        echo "📊 Found {$riwayatResult->num_rows} pesanan yang provider sudah konfirmasi dikembalikan\n\n";
        
        $cleanedCount = 0;
        $skippedCount = 0;
        $conn->begin_transaction();
        
        while ($riwayat = $riwayatResult->fetch_assoc()) {
            echo "🎯 Checking: {$riwayat['nama_kostum']} (Transaksi: {$riwayat['id_transaksi']}, Produk: {$riwayat['id_produk']})\n";
            
            // STEP 2: Cek apakah penyewa juga sudah konfirmasi (status_item = 'costume_returned')
            $checkRenterQuery = "SELECT status_item FROM transaksi_items 
                               WHERE id_transaksi = ? AND id_produk = ?";
            $stmtRenter = $conn->prepare($checkRenterQuery);
            $stmtRenter->bind_param("si", $riwayat['id_transaksi'], $riwayat['id_produk']);
            $stmtRenter->execute();
            $renterResult = $stmtRenter->get_result();
            
            if ($renterResult->num_rows == 0) {
                echo "   ⚠️ SKIP: Tidak ditemukan di transaksi_items (kemungkinan id_transaksi format berbeda)\n";
                $skippedCount++;
                
                // Debug: coba cari dengan LIKE atau loose matching
                $debugQuery = "SELECT id_transaksi, status_item FROM transaksi_items 
                             WHERE id_produk = ? 
                             ORDER BY id_transaksi DESC LIMIT 3";
                $stmtDebug = $conn->prepare($debugQuery);
                $stmtDebug->bind_param("i", $riwayat['id_produk']);
                $stmtDebug->execute();
                $debugResult = $stmtDebug->get_result();
                
                if ($debugResult->num_rows > 0) {
                    echo "   🔍 DEBUG: Produk {$riwayat['id_produk']} ada di transaksi_items dengan transaksi:\n";
                    while ($debugRow = $debugResult->fetch_assoc()) {
                        echo "      → {$debugRow['id_transaksi']} (status: {$debugRow['status_item']})\n";
                    }
                }
                echo "\n";
                continue;
            }
            
            $renterData = $renterResult->fetch_assoc();
            $renterStatus = $renterData['status_item'];
            
            echo "   👤 Provider: ✅ CONFIRMED (di riwayat)\n";
            echo "   👤 Renter: {$renterStatus}\n";
            
            if ($renterStatus == 'costume_returned') {
                echo "   ✅ KEDUA PIHAK SUDAH KONFIRMASI!\n";
                
                // STEP 3: Cek apakah masih ada booking dates aktif
                $checkBookingQuery = "SELECT COUNT(*) as total FROM unavailable_dates 
                                    WHERE product_id = ? AND date BETWEEN ? AND ?";
                $stmtBooking = $conn->prepare($checkBookingQuery);
                $stmtBooking->bind_param("iss", $riwayat['id_produk'], $riwayat['tanggal_mulai'], $riwayat['tanggal_selesai']);
                $stmtBooking->execute();
                $bookingResult = $stmtBooking->get_result();
                $bookingCount = $bookingResult->fetch_assoc()['total'];
                
                echo "   📅 Booking dates dalam range: {$bookingCount}\n";
                
                if ($bookingCount > 0) {
                    // STEP 4: Hapus booking dates
                    $deleteQuery = "DELETE FROM unavailable_dates 
                                  WHERE product_id = ? AND date BETWEEN ? AND ?";
                    $stmtDelete = $conn->prepare($deleteQuery);
                    $stmtDelete->bind_param("iss", $riwayat['id_produk'], $riwayat['tanggal_mulai'], $riwayat['tanggal_selesai']);
                    
                    if ($stmtDelete->execute()) {
                        $deletedRows = $stmtDelete->affected_rows;
                        echo "   🗑️ DELETED: {$deletedRows} booking dates\n";
                        
                        // STEP 5: Update status ke completed
                        $updateQuery = "UPDATE transaksi_items 
                                      SET status_item = 'completed' 
                                      WHERE id_transaksi = ? AND id_produk = ?";
                        $stmtUpdate = $conn->prepare($updateQuery);
                        $stmtUpdate->bind_param("si", $riwayat['id_transaksi'], $riwayat['id_produk']);
                        $stmtUpdate->execute();
                        
                        echo "   ✅ Status updated to 'completed'\n";
                        $cleanedCount++;
                        
                    } else {
                        echo "   ❌ Failed to delete booking dates: " . $stmtDelete->error . "\n";
                    }
                } else {
                    echo "   ℹ️ No booking dates to clean (already clean)\n";
                }
                
            } else {
                echo "   ⏳ SKIP: Menunggu konfirmasi penyewa (status: {$renterStatus})\n";
                $skippedCount++;
            }
            
            echo "\n";
        }
        
        $conn->commit();
        
        echo "🎉 CLEANUP SELESAI!\n";
        echo "✅ Berhasil dibersihkan: {$cleanedCount} bookings\n";
        echo "⏳ Dilewati (belum lengkap): {$skippedCount} bookings\n";
        
        if ($cleanedCount > 0) {
            echo "\n✅ Silakan refresh halaman product-detail.php dan shopping-cart.php\n";
            echo "✅ Hanya tanggal booking yang sudah dikembalikan kedua pihak yang dihapus\n";
        } else {
            echo "\n💡 Tidak ada booking yang perlu dibersihkan saat ini\n";
            echo "   Pastikan kedua pihak (provider & renter) sudah konfirmasi pengembalian\n";
        }
        
    } catch (Exception $e) {
        if (isset($conn)) $conn->rollback();
        echo "❌ ERROR: " . $e->getMessage() . "\n";
        echo "📍 File: " . $e->getFile() . "\n";
        echo "📍 Line: " . $e->getLine() . "\n";
    }
} else {
    echo "❌ This script should be called via POST\n";
}
?>