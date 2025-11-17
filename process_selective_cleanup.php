<?php
// File: process_selective_cleanup.php
// Process cleanup untuk item spesifik

require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] == 'single') {
    try {
        $transaksi = $_POST['transaksi'];
        $produk = (int)$_POST['produk'];
        $tanggalMulai = $_POST['tanggal_mulai'];
        $tanggalSelesai = $_POST['tanggal_selesai'];
        $namaKostum = $_POST['nama_kostum'];
        
        echo "=== SINGLE ITEM CLEANUP ===\n";
        echo "Kostum: {$namaKostum}\n";
        echo "Transaksi: {$transaksi}\n";
        echo "Produk: {$produk}\n";
        echo "Range: {$tanggalMulai} to {$tanggalSelesai}\n\n";
        
        $conn->begin_transaction();
        
        // Cek booking dates yang akan dihapus
        $checkQuery = "SELECT COUNT(*) as total FROM unavailable_dates 
                      WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmtCheck = $conn->prepare($checkQuery);
        $stmtCheck->bind_param("iss", $produk, $tanggalMulai, $tanggalSelesai);
        $stmtCheck->execute();
        $checkResult = $stmtCheck->get_result();
        $bookingCount = $checkResult->fetch_assoc()['total'];
        
        echo "📅 Found {$bookingCount} booking dates to delete\n";
        
        if ($bookingCount > 0) {
            // Hapus booking dates
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmtDelete = $conn->prepare($deleteQuery);
            $stmtDelete->bind_param("iss", $produk, $tanggalMulai, $tanggalSelesai);
            
            if ($stmtDelete->execute()) {
                $deletedRows = $stmtDelete->affected_rows;
                echo "✅ Deleted {$deletedRows} booking dates\n";
                
                // Update status ke completed
                $updateQuery = "UPDATE transaksi_items 
                              SET status_item = 'completed' 
                              WHERE id_transaksi = ? AND id_produk = ?";
                $stmtUpdate = $conn->prepare($updateQuery);
                $stmtUpdate->bind_param("si", $transaksi, $produk);
                
                if ($stmtUpdate->execute()) {
                    echo "✅ Updated status to 'completed'\n";
                } else {
                    echo "⚠️ Failed to update status: " . $stmtUpdate->error . "\n";
                }
                
                $conn->commit();
                echo "\n🎉 CLEANUP BERHASIL!\n";
                echo "✅ Booking dates untuk '{$namaKostum}' telah dihapus\n";
                
            } else {
                echo "❌ Failed to delete booking dates: " . $stmtDelete->error . "\n";
                $conn->rollback();
            }
        } else {
            echo "ℹ️ No booking dates found to delete\n";
            $conn->commit();
        }
        
    } catch (Exception $e) {
        if (isset($conn)) $conn->rollback();
        echo "❌ ERROR: " . $e->getMessage() . "\n";
    }
} else {
    echo "❌ Invalid request\n";
}
?>