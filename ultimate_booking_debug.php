<?php
// File: ultimate_booking_debug.php
// Script debug ultimate untuk mengatasi masalah booking dates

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
            case 'debug_specific':
                debugSpecificTransaction($conn);
                break;
            case 'force_remove_all':
                forceRemoveAllCompleted($conn);
                break;
            case 'test_new_function':
                testNewFunction($conn);
                break;
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
    } else {
        showDebugInterface();
    }
    
} catch (Exception $e) {
    if (isset($_GET['action'])) {
        echo json_encode(['error' => $e->getMessage()]);
    } else {
        echo "Error: " . $e->getMessage();
    }
}

function debugSpecificTransaction($conn) {
    // Find transaction with costume_returned status
    $findQuery = "
        SELECT DISTINCT 
            t.id_transaksi,
            ti.id_produk,
            fc.id_user as provider_id,
            ti.status_item,
            fc.judul_post,
            dt.nama_toko
        FROM transaksi t
        INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
        INNER JOIN form_katalog fc ON ti.id_produk = fc.id
        INNER JOIN data_toko dt ON fc.id_user = dt.id_user
        WHERE ti.status_item = 'costume_returned'
        ORDER BY t.tanggal_transaksi DESC
        LIMIT 1
    ";
    
    $result = $conn->query($findQuery);
    
    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        
        $debug = [
            'transaction_id' => $row['id_transaksi'],
            'product_id' => $row['id_produk'],
            'provider_id' => $row['provider_id'],
            'status' => $row['status_item'],
            'product_name' => $row['judul_post'],
            'provider_name' => $row['nama_toko']
        ];
        
        // 1. Check provider confirmation
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai, created_at FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerQuery);
        $stmt1->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $row['provider_id']);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows > 0) {
            $providerData = $providerResult->fetch_assoc();
            $debug['provider_confirmed'] = true;
            $debug['date_range'] = $providerData['tanggal_mulai'] . ' to ' . $providerData['tanggal_selesai'];
            $debug['provider_date'] = $providerData['created_at'];
            
            // 2. Check current booking dates
            $bookingQuery = "SELECT COUNT(*) as count, GROUP_CONCAT(date) as dates FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt2 = $conn->prepare($bookingQuery);
            $stmt2->bind_param("iss", $row['id_produk'], $providerData['tanggal_mulai'], $providerData['tanggal_selesai']);
            $stmt2->execute();
            $bookingResult = $stmt2->get_result();
            $bookingData = $bookingResult->fetch_assoc();
            
            $debug['booking_dates_count'] = $bookingData['count'];
            $debug['booking_dates'] = $bookingData['dates'];
            
            // 3. Test actual removal
            $debug['removal_test'] = testRemovalForTransaction($conn, $row['id_transaksi'], $row['id_produk'], $row['provider_id']);
            
        } else {
            $debug['provider_confirmed'] = false;
            $debug['error'] = 'Provider not confirmed in riwayat_pesanan';
        }
        
        echo json_encode($debug, JSON_PRETTY_PRINT);
    } else {
        echo json_encode(['error' => 'No transactions with costume_returned status found']);
    }
}

function testRemovalForTransaction($conn, $transactionId, $productId, $providerId) {
    try {
        // Test the actual removal function step by step
        $result = ['steps' => []];
        
        // Step 1: Provider check
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerQuery);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows > 0) {
            $result['steps'][] = 'Provider confirmed ✓';
            $providerData = $providerResult->fetch_assoc();
            $startDate = $providerData['tanggal_mulai'];
            $endDate = $providerData['tanggal_selesai'];
        } else {
            $result['steps'][] = 'Provider NOT confirmed ✗';
            return $result;
        }
        
        // Step 2: Renter check
        $renterQuery = "SELECT status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = 'costume_returned'";
        $stmt2 = $conn->prepare($renterQuery);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows > 0) {
            $result['steps'][] = 'Renter confirmed ✓';
        } else {
            $result['steps'][] = 'Renter NOT confirmed ✗';
            return $result;
        }
        
        // Step 3: Check existing booking dates
        $checkQuery = "SELECT COUNT(*) as count FROM unavailable_dates 
                      WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($checkQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        $stmt3->execute();
        $checkResult = $stmt3->get_result();
        $existingCount = $checkResult->fetch_assoc()['count'];
        
        $result['steps'][] = "Found $existingCount booking dates to remove";
        
        if ($existingCount > 0) {
            // Step 4: Attempt deletion
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt4 = $conn->prepare($deleteQuery);
            $stmt4->bind_param("iss", $productId, $startDate, $endDate);
            
            if ($stmt4->execute()) {
                $deletedCount = $stmt4->affected_rows;
                $result['steps'][] = "Successfully deleted $deletedCount booking dates ✓";
                $result['success'] = true;
                $result['deleted_count'] = $deletedCount;
            } else {
                $result['steps'][] = "Delete failed: " . $stmt4->error . " ✗";
                $result['success'] = false;
            }
        } else {
            $result['steps'][] = "No booking dates to remove";
            $result['success'] = true;
            $result['deleted_count'] = 0;
        }
        
        return $result;
        
    } catch (Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

function forceRemoveAllCompleted($conn) {
    try {
        // Direct removal of all completed bookings
        $directQuery = "
            DELETE ud FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item = 'costume_returned'
        ";
        
        if ($conn->query($directQuery)) {
            $deletedCount = $conn->affected_rows;
            
            // Update status to completed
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
                'deleted_booking_dates' => $deletedCount,
                'updated_status' => $updatedCount,
                'message' => "Force removed $deletedCount booking dates and updated $updatedCount statuses"
            ]);
        } else {
            echo json_encode(['error' => 'Direct removal failed: ' . $conn->error]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function testNewFunction($conn) {
    // Create and test a completely new, simplified function
    $newFunctionCode = '
    function ultimateBookingRemover($conn, $transactionId, $productId, $providerId) {
        // Get date range from riwayat_pesanan
        $dateQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                     WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt = $conn->prepare($dateQuery);
        $stmt->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt->execute();
        $dateResult = $stmt->get_result();
        
        if ($dateResult->num_rows == 0) {
            return ["success" => false, "reason" => "No date range found"];
        }
        
        $dateData = $dateResult->fetch_assoc();
        $startDate = $dateData["tanggal_mulai"];
        $endDate = $dateData["tanggal_selesai"];
        
        // Check if renter confirmed
        $renterQuery = "SELECT COUNT(*) as count FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                       AND ti.status_item = \"costume_returned\"";
        $stmt2 = $conn->prepare($renterQuery);
        $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        $renterCount = $renterResult->fetch_assoc()["count"];
        
        if ($renterCount == 0) {
            return ["success" => false, "reason" => "Renter not confirmed"];
        }
        
        // Remove booking dates
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            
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
            return ["success" => false, "reason" => "Delete failed", "error" => $stmt3->error];
        }
    }
    ';
    
    eval($newFunctionCode);
    
    // Test the new function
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
        $testResult = ultimateBookingRemover($conn, $row['id_transaksi'], $row['id_produk'], $row['id_penyedia']);
        
        // Create the new function file
        $newFileContent = '<?php' . $newFunctionCode . '?>';
        file_put_contents('ultimate_booking_remover.php', $newFileContent);
        
        echo json_encode([
            'test_result' => $testResult,
            'file_created' => 'ultimate_booking_remover.php',
            'tested_transaction' => $row['id_transaksi']
        ]);
    } else {
        echo json_encode(['error' => 'No test data found']);
    }
}

function showDebugInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Ultimate Booking Debug</title>
        <style>
            body { font-family: Arial; margin: 20px; background: #f5f5f5; }
            .container { max-width: 1000px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
            .btn { padding: 12px 20px; margin: 10px; background: #2196f3; color: white; border: none; border-radius: 4px; cursor: pointer; }
            .btn:hover { background: #1976d2; }
            .btn-danger { background: #f44336; }
            .btn-danger:hover { background: #d32f2f; }
            .btn-success { background: #4caf50; }
            .btn-success:hover { background: #388e3c; }
            .result { padding: 15px; margin: 15px 0; border-radius: 4px; }
            .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
            .error { background: #ffebee; border-left: 4px solid #f44336; }
            .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
            pre { background: #f5f5f5; padding: 10px; overflow-x: auto; white-space: pre-wrap; }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🔧 Ultimate Booking Debug</h1>
            <p>Tool untuk mengatasi masalah booking dates yang tidak terhapus otomatis.</p>
            
            <div>
                <button class="btn" onclick="debugSpecific()">Debug Specific Transaction</button>
                <button class="btn btn-danger" onclick="forceRemoveAll()">Force Remove All Completed</button>
                <button class="btn btn-success" onclick="testNewFunction()">Test New Function</button>
            </div>
            
            <div id="result"></div>
        </div>
        
        <script>
        function debugSpecific() {
            fetch('?action=debug_specific')
                .then(response => response.json())
                .then(data => {
                    document.getElementById('result').innerHTML = 
                        '<div class="result info"><h3>Debug Result</h3><pre>' + 
                        JSON.stringify(data, null, 2) + '</pre></div>';
                });
        }
        
        function forceRemoveAll() {
            if (confirm('This will force remove all completed booking dates. Continue?')) {
                fetch('?action=force_remove_all')
                    .then(response => response.json())
                    .then(data => {
                        let className = data.success ? 'success' : 'error';
                        document.getElementById('result').innerHTML = 
                            '<div class="result ' + className + '"><h3>Force Remove Result</h3><pre>' + 
                            JSON.stringify(data, null, 2) + '</pre></div>';
                    });
            }
        }
        
        function testNewFunction() {
            fetch('?action=test_new_function')
                .then(response => response.json())
                .then(data => {
                    let className = data.test_result && data.test_result.success ? 'success' : 'info';
                    document.getElementById('result').innerHTML = 
                        '<div class="result ' + className + '"><h3>New Function Test</h3><pre>' + 
                        JSON.stringify(data, null, 2) + '</pre></div>';
                });
        }
        </script>
    </body>
    </html>
    <?php
}
?>