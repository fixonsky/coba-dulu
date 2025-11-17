<?php
// File: manual_cleanup_all.php
// Manual cleanup semua booking dates

require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        echo "=== MANUAL CLEANUP ALL BOOKING DATES ===\n";
        echo "Time: " . date('Y-m-d H:i:s') . "\n\n";
        
        // Cek total booking dates yang akan dihapus
        $countQuery = "SELECT COUNT(*) as total FROM unavailable_dates";
        $countResult = $conn->query($countQuery);
        $totalDates = $countResult->fetch_assoc()['total'];
        
        echo "🔍 Total booking dates yang akan dihapus: {$totalDates}\n\n";
        
        if ($totalDates == 0) {
            echo "✅ Tidak ada booking dates yang perlu dihapus\n";
            exit;
        }
        
        // Tampilkan detail booking dates yang akan dihapus
        echo "📋 Detail booking dates:\n";
        $detailQuery = "SELECT ud.id, ud.product_id, ud.date, ud.booked_by, fc.judul_post 
                       FROM unavailable_dates ud 
                       LEFT JOIN form_katalog fc ON ud.product_id = fc.id 
                       ORDER BY ud.product_id, ud.date";
        $detailResult = $conn->query($detailQuery);
        
        while ($row = $detailResult->fetch_assoc()) {
            echo "   - ID: {$row['id']}, Produk: {$row['product_id']} ({$row['judul_post']}), Tanggal: {$row['date']}, Booker: {$row['booked_by']}\n";
        }
        
        echo "\n🗑️ Menghapus semua booking dates...\n";
        
        $conn->begin_transaction();
        
        // Hapus semua unavailable dates
        $deleteQuery = "DELETE FROM unavailable_dates";
        $result = $conn->query($deleteQuery);
        
        if ($result) {
            $deletedRows = $conn->affected_rows;
            echo "✅ Berhasil menghapus {$deletedRows} booking dates\n";
            
            // Update semua status transaksi_items yang masih costume_returned menjadi completed
            $updateQuery = "UPDATE transaksi_items SET status_item = 'completed' WHERE status_item = 'costume_returned'";
            $updateResult = $conn->query($updateQuery);
            
            if ($updateResult) {
                $updatedRows = $conn->affected_rows;
                echo "✅ Updated {$updatedRows} transaksi items status to 'completed'\n";
            }
            
            $conn->commit();
            echo "\n🎉 CLEANUP BERHASIL!\n";
            echo "✅ Semua booking dates telah dihapus\n";
            echo "✅ Silakan refresh halaman product-detail.php dan shopping-cart.php\n";
            echo "✅ Sekarang semua tanggal seharusnya available untuk booking baru\n";
            
        } else {
            echo "❌ Gagal menghapus booking dates: " . $conn->error . "\n";
            $conn->rollback();
        }
        
    } catch (Exception $e) {
        if (isset($conn)) $conn->rollback();
        echo "❌ ERROR: " . $e->getMessage() . "\n";
    }
} else {
    echo "❌ This script should be called via POST\n";
}
?>