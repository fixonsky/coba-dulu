<?php
// File: manual_cleanup_safe.php
// Manual cleanup yang aman untuk booking dates yang sudah selesai

require_once 'koneksi.php';

echo "<h1>🛠️ MANUAL CLEANUP - SAFE MODE</h1>";
echo "<style>
    .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
    .success { background-color: #d4edda; border-color: #c3e6cb; color: #155724; }
    .warning { background-color: #fff3cd; border-color: #ffeaa7; color: #856404; }
    .error { background-color: #f8d7da; border-color: #f5c6cb; color: #721c24; }
    .info { background-color: #d1ecf1; border-color: #bee5eb; color: #0c5460; }
    pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
    .btn { padding: 10px 20px; margin: 5px; cursor: pointer; border: none; border-radius: 3px; text-decoration: none; display: inline-block; }
    .btn-success { background-color: #28a745; color: white; }
    .btn-danger { background-color: #dc3545; color: white; }
    .btn-warning { background-color: #ffc107; color: black; }
</style>";

if (isset($_POST['action'])) {
    $action = $_POST['action'];
    
    echo "<div class='section info'>";
    echo "<h2>🔄 PROCESSING: " . strtoupper($action) . "</h2>";
    
    try {
        if ($action == 'update_status') {
            // Update status transaksi_items untuk yang sudah selesai
            echo "<p>🔄 Mengupdate status items untuk transaksi yang sudah selesai...</p>";
            
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi
                           SET ti.status_item = 'completed'
                           WHERE rp.tanggal_pengembalian IS NOT NULL 
                           AND (ti.status_item IS NULL OR ti.status_item = 'pending' OR ti.status_item = 'costume_returned')";
            
            $result = $conn->query($updateQuery);
            if ($result) {
                $affected = $conn->affected_rows;
                echo "<div class='success'>";
                echo "<p>✅ Berhasil update {$affected} items ke status 'completed'</p>";
                echo "</div>";
            } else {
                echo "<div class='error'>";
                echo "<p>❌ Error: " . $conn->error . "</p>";
                echo "</div>";
            }
            
        } elseif ($action == 'cleanup_dates') {
            // Cleanup booking dates untuk transaksi yang sudah selesai
            echo "<p>🔄 Menghapus booking dates untuk transaksi yang sudah selesai...</p>";
            
            // Cek dulu berapa yang akan dihapus
            $checkQuery = "SELECT COUNT(*) as total FROM unavailable_dates ud
                          INNER JOIN riwayat_pesanan rp ON (
                              ud.product_id = rp.id_produk 
                              AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                          )
                          WHERE rp.tanggal_pengembalian IS NOT NULL";
            
            $checkResult = $conn->query($checkQuery);
            $toDelete = $checkResult->fetch_assoc()['total'];
            
            echo "<p>📊 Akan menghapus {$toDelete} booking dates...</p>";
            
            if ($toDelete > 0) {
                $deleteQuery = "DELETE ud FROM unavailable_dates ud
                               INNER JOIN riwayat_pesanan rp ON (
                                   ud.product_id = rp.id_produk 
                                   AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                               )
                               WHERE rp.tanggal_pengembalian IS NOT NULL";
                
                $result = $conn->query($deleteQuery);
                if ($result) {
                    $deleted = $conn->affected_rows;
                    echo "<div class='success'>";
                    echo "<p>✅ Berhasil menghapus {$deleted} booking dates</p>";
                    echo "</div>";
                } else {
                    echo "<div class='error'>";
                    echo "<p>❌ Error: " . $conn->error . "</p>";
                    echo "</div>";
                }
            } else {
                echo "<div class='warning'>";
                echo "<p>⚠️ Tidak ada booking dates yang perlu dihapus</p>";
                echo "</div>";
            }
            
        } elseif ($action == 'full_cleanup') {
            // Full cleanup: update status + cleanup dates
            echo "<p>🔄 Melakukan full cleanup...</p>";
            
            // Step 1: Update status
            echo "<h4>Step 1: Update Status Items</h4>";
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi
                           SET ti.status_item = 'completed'
                           WHERE rp.tanggal_pengembalian IS NOT NULL 
                           AND (ti.status_item IS NULL OR ti.status_item = 'pending' OR ti.status_item = 'costume_returned')";
            
            $result1 = $conn->query($updateQuery);
            if ($result1) {
                $affected1 = $conn->affected_rows;
                echo "<p>✅ Updated {$affected1} items to 'completed'</p>";
            } else {
                echo "<p>❌ Error updating status: " . $conn->error . "</p>";
            }
            
            // Step 2: Cleanup dates
            echo "<h4>Step 2: Cleanup Booking Dates</h4>";
            $checkQuery = "SELECT COUNT(*) as total FROM unavailable_dates ud
                          INNER JOIN riwayat_pesanan rp ON (
                              ud.product_id = rp.id_produk 
                              AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                          )
                          WHERE rp.tanggal_pengembalian IS NOT NULL";
            
            $checkResult = $conn->query($checkQuery);
            $toDelete = $checkResult->fetch_assoc()['total'];
            
            if ($toDelete > 0) {
                $deleteQuery = "DELETE ud FROM unavailable_dates ud
                               INNER JOIN riwayat_pesanan rp ON (
                                   ud.product_id = rp.id_produk 
                                   AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                               )
                               WHERE rp.tanggal_pengembalian IS NOT NULL";
                
                $result2 = $conn->query($deleteQuery);
                if ($result2) {
                    $deleted = $conn->affected_rows;
                    echo "<p>✅ Deleted {$deleted} booking dates</p>";
                } else {
                    echo "<p>❌ Error deleting dates: " . $conn->error . "</p>";
                }
            } else {
                echo "<p>⚠️ No booking dates to delete</p>";
            }
            
            echo "<div class='success'>";
            echo "<h4>🎉 CLEANUP COMPLETED!</h4>";
            echo "<p>Transaksi yang sudah selesai telah dibersihkan dari kalender</p>";
            echo "</div>";
        }
        
    } catch (Exception $e) {
        echo "<div class='error'>";
        echo "<p>❌ Error: " . $e->getMessage() . "</p>";
        echo "</div>";
    }
    
    echo "</div>";
}

// Tampilkan status saat ini
echo "<div class='section info'>";
echo "<h2>📊 STATUS SAAT INI</h2>";

// Cek riwayat_pesanan yang sudah selesai
$completedQuery = "SELECT COUNT(*) as total FROM riwayat_pesanan WHERE tanggal_pengembalian IS NOT NULL";
$completedResult = $conn->query($completedQuery);
$completedCount = $completedResult->fetch_assoc()['total'];

echo "<p>📋 Transaksi yang sudah selesai: <strong>{$completedCount}</strong></p>";

// Cek booking dates yang mungkin perlu dibersihkan
$needCleanupQuery = "SELECT COUNT(*) as total FROM unavailable_dates ud
                    INNER JOIN riwayat_pesanan rp ON (
                        ud.product_id = rp.id_produk 
                        AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                    )
                    WHERE rp.tanggal_pengembalian IS NOT NULL";

$needCleanupResult = $conn->query($needCleanupQuery);
$needCleanupCount = $needCleanupResult->fetch_assoc()['total'];

echo "<p>📅 Booking dates yang perlu dibersihkan: <strong>{$needCleanupCount}</strong></p>";

if ($needCleanupCount > 0) {
    echo "<div class='warning'>";
    echo "<p>⚠️ Ada {$needCleanupCount} booking dates yang bisa dibersihkan untuk transaksi yang sudah selesai</p>";
    echo "</div>";
} else {
    echo "<div class='success'>";
    echo "<p>✅ Tidak ada booking dates yang perlu dibersihkan</p>";
    echo "</div>";
}

echo "</div>";

// Form untuk melakukan cleanup
echo "<div class='section info'>";
echo "<h2>🛠️ MANUAL CLEANUP OPTIONS</h2>";

echo "<form method='POST' style='margin: 10px 0;'>";
echo "<input type='hidden' name='action' value='update_status'>";
echo "<button type='submit' class='btn btn-warning' onclick='return confirm(\"Yakin ingin update status items?\")'>📝 Update Status Items</button>";
echo "</form>";

echo "<form method='POST' style='margin: 10px 0;'>";
echo "<input type='hidden' name='action' value='cleanup_dates'>";
echo "<button type='submit' class='btn btn-danger' onclick='return confirm(\"Yakin ingin cleanup booking dates?\")'>🗑️ Cleanup Booking Dates</button>";
echo "</form>";

echo "<form method='POST' style='margin: 10px 0;'>";
echo "<input type='hidden' name='action' value='full_cleanup'>";
echo "<button type='submit' class='btn btn-success' onclick='return confirm(\"Yakin ingin melakukan FULL CLEANUP?\")'>🧹 Full Cleanup</button>";
echo "</form>";

echo "<p><a href='check_and_fix_database.php' class='btn btn-warning'>🔍 Kembali ke Check Database</a></p>";

echo "</div>";

$conn->close();
?>