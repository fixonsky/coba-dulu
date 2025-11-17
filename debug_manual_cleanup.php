<?php
// File: debug_manual_cleanup.php (FIXED VERSION)
// Manual cleanup untuk debug masalah

require_once 'koneksi.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        echo "=== DIRECT MANUAL CLEANUP TEST ===\n";
        echo "Time: " . date('Y-m-d H:i:s') . "\n\n";
        
        // LANGKAH 1: Cari semua data yang provider sudah return tapi renter juga sudah return
        echo "🔍 STEP 1: Mencari data yang kedua pihak sudah konfirmasi...\n";
        
        $findQuery = "SELECT 
            rp.id_transaksi,
            rp.id_produk,
            rp.id_penyedia,
            rp.nama_kostum,
            rp.tanggal_mulai,
            rp.tanggal_selesai,
            ti.status_item,
            COUNT(ud.id) as booking_count
        FROM riwayat_pesanan rp
        INNER JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
        INNER JOIN form_katalog fc ON (fc.id = rp.id_produk AND fc.id_user = rp.id_penyedia)
        LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
        WHERE ti.status_item = 'costume_returned'
        GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
        HAVING booking_count > 0
        ORDER BY rp.tanggal_pengembalian DESC";
        
        $result = $conn->query($findQuery);
        
        if (!$result) {
            echo "❌ Query error: " . $conn->error . "\n";
            exit;
        }
        
        if ($result->num_rows == 0) {
            echo "❌ Tidak ada data yang memenuhi kriteria untuk dibersihkan\n";
            echo "   - Provider sudah konfirmasi (ada di riwayat_pesanan)\n";
            echo "   - Penyewa sudah konfirmasi (status_item = 'costume_returned')\n";
            echo "   - Masih ada booking dates aktif\n\n";
            
            // Debug lebih detail
            echo "🔍 DEBUG: Mari cek masing-masing kondisi...\n\n";
            
            // Cek riwayat pesanan
            $checkRiwayat = $conn->query("SELECT COUNT(*) as total FROM riwayat_pesanan");
            $riwayatCount = $checkRiwayat->fetch_assoc()['total'];
            echo "📊 Total riwayat_pesanan: {$riwayatCount}\n";
            
            // Cek status costume_returned
            $checkReturned = $conn->query("SELECT COUNT(*) as total FROM transaksi_items WHERE status_item = 'costume_returned'");
            $returnedCount = $checkReturned->fetch_assoc()['total'];
            echo "📊 Total costume_returned: {$returnedCount}\n";
            
            // Cek unavailable dates
            $checkUnavailable = $conn->query("SELECT COUNT(*) as total FROM unavailable_dates");
            $unavailableCount = $checkUnavailable->fetch_assoc()['total'];
            echo "📊 Total unavailable_dates: {$unavailableCount}\n";
            
            if ($riwayatCount > 0 && $returnedCount > 0 && $unavailableCount > 0) {
                echo "\n🤔 Semua data ada, tapi tidak match. Mari cek JOIN...\n";
                
                // Test join step by step
                $testJoin1 = $conn->query("
                    SELECT DISTINCT rp.id_transaksi, rp.id_produk, ti.status_item
                    FROM riwayat_pesanan rp
                    INNER JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
                    WHERE ti.status_item = 'costume_returned'
                ");
                echo "🔗 JOIN riwayat + transaksi_items: " . $testJoin1->num_rows . " matches\n";
                
                if ($testJoin1->num_rows > 0) {
                    while ($row = $testJoin1->fetch_assoc()) {
                        echo "   → Transaksi: {$row['id_transaksi']}, Produk: {$row['id_produk']}, Status: {$row['status_item']}\n";
                        
                        // Cek unavailable dates untuk produk ini
                        $checkDates = $conn->query("SELECT COUNT(*) as total FROM unavailable_dates WHERE product_id = {$row['id_produk']}");
                        $dateCount = $checkDates->fetch_assoc()['total'];
                        echo "     📅 Unavailable dates untuk produk {$row['id_produk']}: {$dateCount}\n";
                    }
                }
            }
            
            exit;
        }
        
        echo "✅ Found {$result->num_rows} data yang perlu dibersihkan\n\n";
        
        $conn->begin_transaction();
        $cleanedCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            echo "🎯 Processing: {$row['nama_kostum']} (Product: {$row['id_produk']})\n";
            echo "   Transaksi: {$row['id_transaksi']}\n";
            echo "   Date range: {$row['tanggal_mulai']} to {$row['tanggal_selesai']}\n";
            echo "   Booking count: {$row['booking_count']}\n";
            echo "   Status: {$row['status_item']}\n";
            
            // Hapus booking dates
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmtDelete = $conn->prepare($deleteQuery);
            $stmtDelete->bind_param("iss", $row['id_produk'], $row['tanggal_mulai'], $row['tanggal_selesai']);
            
            if ($stmtDelete->execute()) {
                $deletedRows = $stmtDelete->affected_rows;
                echo "   ✅ Deleted {$deletedRows} booking dates\n";
                
                // Update status ke completed
                $updateQuery = "UPDATE transaksi_items ti
                               INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                               SET ti.status_item = 'completed'
                               WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                $stmtUpdate = $conn->prepare($updateQuery);
                $stmtUpdate->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $row['id_penyedia']);
                
                if ($stmtUpdate->execute()) {
                    echo "   ✅ Updated status to 'completed'\n";
                } else {
                    echo "   ⚠️ Failed to update status: " . $stmtUpdate->error . "\n";
                }
                
                $cleanedCount++;
            } else {
                echo "   ❌ Failed to delete booking dates: " . $stmtDelete->error . "\n";
            }
            
            echo "\n";
        }
        
        $conn->commit();
        echo "🎉 CLEANUP BERHASIL!\n";
        echo "📊 Total dibersihkan: {$cleanedCount} bookings\n";
        echo "✅ Silakan refresh halaman product-detail.php dan shopping-cart.php\n";
        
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