<?php
// File: manual_cleanup_specific.php
// Manual cleanup booking dates untuk produk tertentu

require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_id'])) {
    try {
        $productId = (int)$_POST['product_id'];
        
        echo "=== MANUAL CLEANUP SPECIFIC PRODUCT ===\n";
        echo "Time: " . date('Y-m-d H:i:s') . "\n";
        echo "Product ID: {$productId}\n\n";
        
        // Cek info produk
        $productQuery = "SELECT judul_post, id_user FROM form_katalog WHERE id = ?";
        $stmt = $conn->prepare($productQuery);
        $stmt->bind_param("i", $productId);
        $stmt->execute();
        $productResult = $stmt->get_result();
        
        if ($productResult->num_rows == 0) {
            echo "❌ Produk dengan ID {$productId} tidak ditemukan\n";
            exit;
        }
        
        $productData = $productResult->fetch_assoc();
        echo "📦 Produk: {$productData['judul_post']}\n";
        echo "👤 Penyedia: {$productData['id_user']}\n\n";
        
        // Cek booking dates untuk produk ini
        $countQuery = "SELECT COUNT(*) as total FROM unavailable_dates WHERE product_id = ?";
        $stmtCount = $conn->prepare($countQuery);
        $stmtCount->bind_param("i", $productId);
        $stmtCount->execute();
        $countResult = $stmtCount->get_result();
        $totalDates = $countResult->fetch_assoc()['total'];
        
        echo "🔍 Total booking dates untuk produk ini: {$totalDates}\n\n";
        
        if ($totalDates == 0) {
            echo "✅ Produk ini tidak memiliki booking dates aktif\n";
            exit;
        }
        
        // Tampilkan detail booking dates
        echo "📋 Detail booking dates yang akan dihapus:\n";
        $detailQuery = "SELECT id, date, booked_by FROM unavailable_dates WHERE product_id = ? ORDER BY date";
        $stmtDetail = $conn->prepare($detailQuery);
        $stmtDetail->bind_param("i", $productId);
        $stmtDetail->execute();
        $detailResult = $stmtDetail->get_result();
        
        while ($row = $detailResult->fetch_assoc()) {
            echo "   - ID: {$row['id']}, Tanggal: {$row['date']}, Booker: {$row['booked_by']}\n";
        }
        
        echo "\n🗑️ Menghapus booking dates untuk produk {$productId}...\n";
        
        $conn->begin_transaction();
        
        // Hapus booking dates untuk produk ini
        $deleteQuery = "DELETE FROM unavailable_dates WHERE product_id = ?";
        $stmtDelete = $conn->prepare($deleteQuery);
        $stmtDelete->bind_param("i", $productId);
        
        if ($stmtDelete->execute()) {
            $deletedRows = $stmtDelete->affected_rows;
            echo "✅ Berhasil menghapus {$deletedRows} booking dates\n";
            
            // Update status transaksi_items untuk produk ini
            $updateQuery = "UPDATE transaksi_items ti 
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                           SET ti.status_item = 'completed' 
                           WHERE ti.id_produk = ? AND ti.status_item = 'costume_returned'";
            $stmtUpdate = $conn->prepare($updateQuery);
            $stmtUpdate->bind_param("i", $productId);
            
            if ($stmtUpdate->execute()) {
                $updatedRows = $stmtUpdate->affected_rows;
                echo "✅ Updated {$updatedRows} transaksi items status to 'completed'\n";
            }
            
            $conn->commit();
            echo "\n🎉 CLEANUP BERHASIL!\n";
            echo "✅ Booking dates untuk produk {$productId} telah dihapus\n";
            echo "✅ Silakan refresh halaman product-detail.php dan shopping-cart.php\n";
            
        } else {
            echo "❌ Gagal menghapus booking dates: " . $stmtDelete->error . "\n";
            $conn->rollback();
        }
        
    } catch (Exception $e) {
        if (isset($conn)) $conn->rollback();
        echo "❌ ERROR: " . $e->getMessage() . "\n";
    }
} else {
    echo "❌ Product ID required\n";
}
?>