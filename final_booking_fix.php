<?php
// File: final_booking_fix.php
// Script final untuk memperbaiki sistem booking removal

error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8");
    
    if (isset($_GET['action'])) {
        header('Content-Type: application/json');
        
        switch ($_GET['action']) {
            case 'test_removal':
                testRemovalFunction($conn);
                break;
            case 'force_fix':
                forceFixSystem($conn);
                break;
            case 'check_status':
                checkSystemStatus($conn);
                break;
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
    } else {
        showInterface();
    }
    
} catch (Exception $e) {
    if (isset($_GET['action'])) {
        echo json_encode(['error' => $e->getMessage()]);
    } else {
        echo "Error: " . $e->getMessage();
    }
}

function testRemovalFunction($conn) {
    // Create improved removal function
    $improvedFunction = '
    function removeBookingDatesFixed($conn, $transactionId, $productId, $providerId) {
        error_log("REMOVAL_FIXED: Starting removal for $transactionId, $productId, $providerId");
        
        try {
            // 1. Cek provider confirmation
            $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                             WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
            $stmt1 = $conn->prepare($providerQuery);
            $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt1->execute();
            $providerResult = $stmt1->get_result();
            
            if ($providerResult->num_rows == 0) {
                error_log("REMOVAL_FIXED: Provider not confirmed");
                return ["success" => false, "reason" => "provider_not_confirmed"];
            }
            
            $providerData = $providerResult->fetch_assoc();
            $startDate = $providerData["tanggal_mulai"];
            $endDate = $providerData["tanggal_selesai"];
            
            // 2. Cek renter confirmation
            $renterQuery = "SELECT status_item FROM transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                           AND ti.status_item = \"costume_returned\"";
            $stmt2 = $conn->prepare($renterQuery);
            $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt2->execute();
            $renterResult = $stmt2->get_result();
            
            if ($renterResult->num_rows == 0) {
                error_log("REMOVAL_FIXED: Renter not confirmed");
                return ["success" => false, "reason" => "renter_not_confirmed"];
            }
            
            // 3. Both confirmed, remove booking dates
            error_log("REMOVAL_FIXED: Both confirmed, removing dates $startDate to $endDate");
            
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt3 = $conn->prepare($deleteQuery);
            $stmt3->bind_param("iss", $productId, $startDate, $endDate);
            
            if ($stmt3->execute()) {
                $deletedCount = $stmt3->affected_rows;
                error_log("REMOVAL_FIXED: Deleted $deletedCount booking dates");
                
                // Update status
                $updateQuery = "UPDATE transaksi_items ti
                               INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                               SET ti.status_item = \"completed\"
                               WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                $stmt4 = $conn->prepare($updateQuery);
                $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
                $stmt4->execute();
                
                return [
                    "success" => true,
                    "deleted_count" => $deletedCount,
                    "date_range" => "$startDate to $endDate"
                ];
            } else {
                error_log("REMOVAL_FIXED: Delete failed: " . $stmt3->error);
                return ["success" => false, "reason" => "delete_failed", "error" => $stmt3->error];
            }
            
        } catch (Exception $e) {
            error_log("REMOVAL_FIXED: Exception: " . $e->getMessage());
            return ["success" => false, "reason" => "exception", "error" => $e->getMessage()];
        }
    }
    ';
    
    // Test the function
    eval($improvedFunction);
    
    // Find test transaction
    $testQuery = "
        SELECT DISTINCT rp.id_transaksi, rp.id_produk, rp.id_penyedia
        FROM riwayat_pesanan rp
        INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
            AND rp.id_produk = ti.id_produk
        WHERE ti.status_item = 'costume_returned'
        ORDER BY rp.created_at DESC
        LIMIT 1
    ";
    
    $result = $conn->query($testQuery);
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $testResult = removeBookingDatesFixed($conn, $row['id_transaksi'], $row['id_produk'], $row['id_penyedia']);
        echo json_encode($testResult);
    } else {
        echo json_encode(['error' => 'No test transactions found']);
    }
}

function forceFixSystem($conn) {
    try {
        // 1. Update both integration files with fixed function
        $fixedRemoverContent = '<?php
// File: improved_booking_remover.php
// Fixed version of booking remover

function removeBookingDatesFixed($conn, $transactionId, $productId, $providerId) {
    error_log("REMOVAL_FIXED: Starting removal for $transactionId, $productId, $providerId");
    
    try {
        // 1. Cek provider confirmation
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerQuery);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows == 0) {
            error_log("REMOVAL_FIXED: Provider not confirmed");
            return ["booking_dates_removed" => false, "reason" => "provider_not_confirmed"];
        }
        
        $providerData = $providerResult->fetch_assoc();
        $startDate = $providerData["tanggal_mulai"];
        $endDate = $providerData["tanggal_selesai"];
        
        // 2. Cek renter confirmation
        $renterQuery = "SELECT status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = \'costume_returned\'";
        $stmt2 = $conn->prepare($renterQuery);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows == 0) {
            error_log("REMOVAL_FIXED: Renter not confirmed");
            return ["booking_dates_removed" => false, "reason" => "renter_not_confirmed"];
        }
        
        // 3. Both confirmed, remove booking dates
        error_log("REMOVAL_FIXED: Both confirmed, removing dates $startDate to $endDate");
        
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            error_log("REMOVAL_FIXED: Deleted $deletedCount booking dates");
            
            // Update status
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = \'completed\'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmt4 = $conn->prepare($updateQuery);
            $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt4->execute();
            
            return [
                "booking_dates_removed" => true,
                "deleted_rows" => $deletedCount,
                "date_range" => "$startDate to $endDate"
            ];
        } else {
            error_log("REMOVAL_FIXED: Delete failed: " . $stmt3->error);
            return ["booking_dates_removed" => false, "reason" => "delete_failed", "error" => $stmt3->error];
        }
        
    } catch (Exception $e) {
        error_log("REMOVAL_FIXED: Exception: " . $e->getMessage());
        return ["booking_dates_removed" => false, "reason" => "exception", "error" => $e->getMessage()];
    }
}
?>';
        
        // Create improved remover file
        file_put_contents('improved_booking_remover.php', $fixedRemoverContent);
        
        // 2. Update update_costume_returned_fixed.php
        $file1 = 'indexuser/update_costume_returned_fixed.php';
        $content1 = file_get_contents($file1);
        
        // Replace include
        $content1 = str_replace(
            "require_once '../simple_booking_remover.php';",
            "require_once '../improved_booking_remover.php';",
            $content1
        );
        
        // Replace function call
        $content1 = str_replace(
            'removeBookingDatesSimple(',
            'removeBookingDatesFixed(',
            $content1
        );
        
        file_put_contents($file1, $content1);
        
        // 3. Update proses_pesanan.php
        $file2 = 'bibong/proses_pesanan.php';
        $content2 = file_get_contents($file2);
        
        // Replace include
        $content2 = str_replace(
            "require_once '../simple_booking_remover.php';",
            "require_once '../improved_booking_remover.php';",
            $content2
        );
        
        // Replace function call
        $content2 = str_replace(
            'removeBookingDatesSimple(',
            'removeBookingDatesFixed(',
            $content2
        );
        
        file_put_contents($file2, $content2);
        
        // 4. Run immediate cleanup
        $cleanupQuery = "
            DELETE ud FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item = 'costume_returned'
        ";
        
        $conn->query($cleanupQuery);
        $deletedCount = $conn->affected_rows;
        
        // Update status
        $updateQuery = "
            UPDATE transaksi_items ti
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
            INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk AND fc.id_user = rp.id_penyedia
            SET ti.status_item = 'completed'
            WHERE ti.status_item = 'costume_returned'
        ";
        
        $conn->query($updateQuery);
        $updatedCount = $conn->affected_rows;
        
        echo json_encode([
            'success' => true,
            'files_updated' => 2,
            'immediate_cleanup' => $deletedCount,
            'status_updated' => $updatedCount
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function checkSystemStatus($conn) {
    // Check current status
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
    
    $statusQuery = "SELECT status_item, COUNT(*) as count FROM transaksi_items GROUP BY status_item";
    $statusResult = $conn->query($statusQuery);
    $statuses = [];
    while ($row = $statusResult->fetch_assoc()) {
        $statuses[$row['status_item']] = $row['count'];
    }
    
    echo json_encode([
        'pending_removals' => $pending['pending_count'],
        'status_counts' => $statuses
    ]);
}

function showInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Final Booking Fix</title>
        <style>
            body { font-family: Arial; margin: 20px; background: #f5f5f5; }
            .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
            .btn { padding: 12px 20px; margin: 10px; background: #2196f3; color: white; border: none; border-radius: 4px; cursor: pointer; }
            .btn:hover { background: #1976d2; }
            .btn-danger { background: #f44336; }
            .btn-danger:hover { background: #d32f2f; }
            .result { padding: 15px; margin: 15px 0; border-radius: 4px; }
            .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
            .error { background: #ffebee; border-left: 4px solid #f44336; }
            .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
            pre { background: #f5f5f5; padding: 10px; overflow-x: auto; }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🔧 Final Booking Fix</h1>
            <p>Tool untuk memperbaiki sistem auto-removal booking dates secara definitif.</p>
            
            <div>
                <button class="btn" onclick="testRemoval()">Test Removal Function</button>
                <button class="btn btn-danger" onclick="forceFixSystem()">Force Fix System</button>
                <button class="btn" onclick="checkStatus()">Check Status</button>
            </div>
            
            <div id="result"></div>
        </div>
        
        <script>
        function testRemoval() {
            fetch('?action=test_removal')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('result').innerHTML = 
                        '<div class="result info"><h3>Test Result</h3><pre>' + 
                        JSON.stringify(data, null, 2) + '</pre></div>';
                });
        }
        
        function forceFixSystem() {
            if (confirm('This will update integration files and run immediate cleanup. Continue?')) {
                fetch('?action=force_fix')
                    .then(response => response.json())
                    .then(data => {
                        let className = data.success ? 'success' : 'error';
                        document.getElementById('result').innerHTML = 
                            '<div class="result ' + className + '"><h3>Fix Result</h3><pre>' + 
                            JSON.stringify(data, null, 2) + '</pre></div>';
                    });
            }
        }
        
        function checkStatus() {
            fetch('?action=check_status')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('result').innerHTML = 
                        '<div class="result info"><h3>System Status</h3><pre>' + 
                        JSON.stringify(data, null, 2) + '</pre></div>';
                });
        }
        </script>
    </body>
    </html>
    <?php
}
?>