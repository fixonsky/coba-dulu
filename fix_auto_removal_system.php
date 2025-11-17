<?php
// File: fix_auto_removal_system.php
// Script untuk memperbaiki dan menguji sistem auto-removal

session_start();
require_once 'koneksi.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Fix Auto Removal System</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .result { background: #f0f0f0; padding: 15px; margin: 15px 0; border-radius: 5px; }
        .error { background: #ffebee; border-left: 4px solid #f44336; }
        .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
        .warning { background: #fff3e0; border-left: 4px solid #ff9800; }
        .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
        pre { white-space: pre-wrap; word-wrap: break-word; font-size: 12px; }
        .btn { display: inline-block; padding: 10px 15px; margin: 5px; background: #2196f3; color: white; text-decoration: none; border-radius: 4px; }
        .btn:hover { background: #1976d2; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
    </style>
</head>
<body>
    <h1>Fix Auto Removal System</h1>
    
    <div style="margin-bottom: 20px;">
        <a href="?action=create_files" class="btn">Create Simple Remover</a>
        <a href="?action=update_integration" class="btn">Update Integration</a>
        <a href="?action=test_system" class="btn">Test System</a>
        <a href="?action=check_status" class="btn">Check Status</a>
        <a href="?action=run_cleanup" class="btn">Run Manual Cleanup</a>
    </div>

<?php
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'create_files':
        echo "<div class='result info'><h2>Creating Simple Remover Files</h2>";
        
        // Create simple_booking_remover.php
        $simpleRemoverContent = '<?php
// File: simple_booking_remover.php
// Versi sederhana dari booking remover yang lebih reliable

function removeBookingDatesSimple($conn, $transactionId, $productId, $providerId) {
    try {
        error_log("SIMPLE_REMOVER: Checking transaction $transactionId, product $productId, provider $providerId");
        
        // 1. Cek apakah provider sudah konfirmasi (ada di riwayat_pesanan)
        $providerCheck = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerCheck);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows == 0) {
            error_log("SIMPLE_REMOVER: Provider not confirmed yet");
            return [\'booking_dates_removed\' => false, \'reason\' => \'provider_not_confirmed\'];
        }
        
        $providerData = $providerResult->fetch_assoc();
        $startDate = $providerData[\'tanggal_mulai\'];
        $endDate = $providerData[\'tanggal_selesai\'];
        
        // 2. Cek apakah renter sudah konfirmasi (status = costume_returned)
        $renterCheck = "SELECT ti.status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = \'costume_returned\'";
        $stmt2 = $conn->prepare($renterCheck);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows == 0) {
            error_log("SIMPLE_REMOVER: Renter not confirmed yet");
            return [\'booking_dates_removed\' => false, \'reason\' => \'renter_not_confirmed\'];
        }
        
        // 3. Kedua pihak sudah konfirmasi, hapus booking dates
        error_log("SIMPLE_REMOVER: Both confirmed, removing dates $startDate to $endDate for product $productId");
        
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            error_log("SIMPLE_REMOVER: Successfully deleted $deletedCount booking dates");
            
            // 4. Update status ke completed
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = \'completed\'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmt4 = $conn->prepare($updateQuery);
            $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt4->execute();
            
            return [
                \'booking_dates_removed\' => true,
                \'deleted_rows\' => $deletedCount,
                \'date_range\' => "$startDate to $endDate",
                \'status_updated\' => \'completed\'
            ];
        } else {
            error_log("SIMPLE_REMOVER: Failed to delete booking dates: " . $stmt3->error);
            return [\'booking_dates_removed\' => false, \'reason\' => \'delete_failed\', \'error\' => $stmt3->error];
        }
        
    } catch (Exception $e) {
        error_log("SIMPLE_REMOVER: Exception - " . $e->getMessage());
        return [\'booking_dates_removed\' => false, \'reason\' => \'exception\', \'error\' => $e->getMessage()];
    }
}

function autoCleanupBookingDates($conn) {
    try {
        error_log("AUTO_CLEANUP: Starting automatic cleanup");
        
        $findQuery = "
            SELECT DISTINCT ud.product_id, rp.id_transaksi, rp.id_penyedia,
                   rp.tanggal_mulai, rp.tanggal_selesai,
                   COUNT(ud.id) as booking_count
            FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            AND ti.status_item = \'costume_returned\'
            GROUP BY ud.product_id, rp.id_transaksi, rp.id_penyedia
        ";
        
        $result = $conn->query($findQuery);
        $cleanupCount = 0;
        
        while ($row = $result->fetch_assoc()) {
            $cleanupResult = removeBookingDatesSimple(
                $conn,
                $row[\'id_transaksi\'],
                $row[\'product_id\'],
                $row[\'id_penyedia\']
            );
            
            if ($cleanupResult[\'booking_dates_removed\']) {
                $cleanupCount += $cleanupResult[\'deleted_rows\'];
                error_log("AUTO_CLEANUP: Cleaned up {$cleanupResult[\'deleted_rows\']} dates for product {$row[\'product_id\']}");
            }
        }
        
        return [
            \'success\' => true,
            \'total_cleaned\' => $cleanupCount
        ];
        
    } catch (Exception $e) {
        error_log("AUTO_CLEANUP: Exception - " . $e->getMessage());
        return [\'success\' => false, \'error\' => $e->getMessage()];
    }
}
?>';
        
        if (file_put_contents('simple_booking_remover.php', $simpleRemoverContent)) {
            echo "<p>✅ Created simple_booking_remover.php</p>";
        } else {
            echo "<p>❌ Failed to create simple_booking_remover.php</p>";
        }
        
        echo "</div>";
        break;
        
    case 'update_integration':
        echo "<div class='result warning'><h2>Updating Integration Files</h2>";
        
        // Update update_costume_returned_fixed.php
        $file1 = 'indexuser/update_costume_returned_fixed.php';
        if (file_exists($file1)) {
            $content1 = file_get_contents($file1);
            
            // Add simple remover include
            if (strpos($content1, 'simple_booking_remover.php') === false) {
                $content1 = str_replace(
                    "require_once '../remove_booking_dates_helper.php';",
                    "require_once '../remove_booking_dates_helper.php';\nrequire_once '../simple_booking_remover.php';",
                    $content1
                );
            }
            
            // Replace function call
            $content1 = str_replace(
                'removeBookingDatesIfBothConfirmed(',
                'removeBookingDatesSimple(',
                $content1
            );
            
            if (file_put_contents($file1, $content1)) {
                echo "<p>✅ Updated $file1</p>";
            } else {
                echo "<p>❌ Failed to update $file1</p>";
            }
        } else {
            echo "<p>❌ File $file1 not found</p>";
        }
        
        // Update proses_pesanan.php
        $file2 = 'bibong/proses_pesanan.php';
        if (file_exists($file2)) {
            $content2 = file_get_contents($file2);
            
            // Add simple remover include
            if (strpos($content2, 'simple_booking_remover.php') === false) {
                $content2 = str_replace(
                    "require_once '../remove_booking_dates_helper.php';",
                    "require_once '../remove_booking_dates_helper.php';\nrequire_once '../simple_booking_remover.php';",
                    $content2
                );
            }
            
            // Replace function call
            $content2 = str_replace(
                'removeBookingDatesIfBothConfirmed(',
                'removeBookingDatesSimple(',
                $content2
            );
            
            if (file_put_contents($file2, $content2)) {
                echo "<p>✅ Updated $file2</p>";
            } else {
                echo "<p>❌ Failed to update $file2</p>";
            }
        } else {
            echo "<p>❌ File $file2 not found</p>";
        }
        
        echo "</div>";
        break;
        
    case 'test_system':
        echo "<div class='result info'><h2>Testing Auto Removal System</h2>";
        
        // Include the simple remover
        if (file_exists('simple_booking_remover.php')) {
            require_once 'simple_booking_remover.php';
            
            // Find test transactions
            $testQuery = "
                SELECT DISTINCT rp.id_transaksi, rp.id_produk, rp.id_penyedia,
                       fc.judul_post, ti.status_item
                FROM riwayat_pesanan rp
                INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                    AND rp.id_produk = ti.id_produk
                INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                    AND fc.id_user = rp.id_penyedia
                WHERE ti.status_item = 'costume_returned'
                ORDER BY rp.created_at DESC
                LIMIT 3
            ";
            
            $result = $conn->query($testQuery);
            
            if ($result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<h3>Testing: {$row['judul_post']}</h3>";
                    echo "<p>Transaction: {$row['id_transaksi']}, Product: {$row['id_produk']}, Provider: {$row['id_penyedia']}</p>";
                    echo "<p>Status: {$row['status_item']}</p>";
                    
                    $testResult = removeBookingDatesSimple(
                        $conn,
                        $row['id_transaksi'],
                        $row['id_produk'],
                        $row['id_penyedia']
                    );
                    
                    echo "<pre>" . json_encode($testResult, JSON_PRETTY_PRINT) . "</pre>";
                    echo "<hr>";
                }
            } else {
                echo "<p>No test transactions found.</p>";
            }
        } else {
            echo "<p>❌ simple_booking_remover.php not found. Please create it first.</p>";
        }
        
        echo "</div>";
        break;
        
    case 'check_status':
        echo "<div class='result info'><h2>System Status</h2>";
        
        // Check pending removals
        $pendingQuery = "
            SELECT COUNT(*) as pending_count
            FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            AND ti.status_item = 'costume_returned'
        ";
        
        $result = $conn->query($pendingQuery);
        $pending = $result->fetch_assoc();
        
        echo "<p><strong>Booking dates pending removal:</strong> {$pending['pending_count']}</p>";
        
        // Show recent transactions
        $recentQuery = "
            SELECT t.id_transaksi, t.tanggal_transaksi,
                   COUNT(ti.id) as total_items,
                   SUM(CASE WHEN ti.status_item = 'costume_returned' THEN 1 ELSE 0 END) as returned_items,
                   SUM(CASE WHEN ti.status_item = 'completed' THEN 1 ELSE 0 END) as completed_items
            FROM transaksi t
            INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
            GROUP BY t.id_transaksi
            ORDER BY t.tanggal_transaksi DESC
            LIMIT 10
        ";
        
        $result = $conn->query($recentQuery);
        
        echo "<h3>Recent Transactions</h3>";
        echo "<table>";
        echo "<tr><th>Transaction ID</th><th>Date</th><th>Total Items</th><th>Returned</th><th>Completed</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['id_transaksi']}</td>";
            echo "<td>{$row['tanggal_transaksi']}</td>";
            echo "<td>{$row['total_items']}</td>";
            echo "<td>{$row['returned_items']}</td>";
            echo "<td>{$row['completed_items']}</td>";
            echo "</tr>";
        }
        
        echo "</table>";
        echo "</div>";
        break;
        
    case 'run_cleanup':
        echo "<div class='result success'><h2>Running Manual Cleanup</h2>";
        
        if (file_exists('simple_booking_remover.php')) {
            require_once 'simple_booking_remover.php';
            
            $cleanupResult = autoCleanupBookingDates($conn);
            echo "<pre>" . json_encode($cleanupResult, JSON_PRETTY_PRINT) . "</pre>";
        } else {
            echo "<p>❌ simple_booking_remover.php not found.</p>";
        }
        
        echo "</div>";
        break;
        
    default:
        echo "<div class='result info'>";
        echo "<h2>Auto Removal System Fix</h2>";
        echo "<p>This tool will help fix the auto-removal system for booking dates.</p>";
        echo "<p>Steps:</p>";
        echo "<ol>";
        echo "<li>Create Simple Remover - Creates a simplified version of the booking remover</li>";
        echo "<li>Update Integration - Updates the integration files to use the new remover</li>";
        echo "<li>Test System - Tests the updated system</li>";
        echo "<li>Check Status - Shows current system status</li>";
        echo "<li>Run Manual Cleanup - Runs cleanup for any missed removals</li>";
        echo "</ol>";
        echo "</div>";
        break;
}
?>

</body>
</html>