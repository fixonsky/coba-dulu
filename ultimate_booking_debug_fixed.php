<?php
// File: ultimate_booking_debug_fixed.php
// Script debug ultimate yang diperbaiki untuk mengatasi masalah booking dates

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
            case 'check_all_status':
                checkAllTransactionStatuses($conn);
                break;
            case 'debug_specific':
                debugSpecificTransaction($conn);
                break;
            case 'force_remove_all':
                forceRemoveAllCompleted($conn);
                break;
            case 'test_removal':
                testActualRemoval($conn);
                break;
            case 'fix_system':
                fixEntireSystem($conn);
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

function checkAllTransactionStatuses($conn) {
    try {
        $result = ['transaction_statuses' => [], 'booking_dates' => [], 'riwayat_pesanan' => []];
        
        // 1. Cek semua status transaksi_items
        $statusQuery = "SELECT status_item, COUNT(*) as count FROM transaksi_items GROUP BY status_item";
        $statusResult = $conn->query($statusQuery);
        
        while ($row = $statusResult->fetch_assoc()) {
            $result['transaction_statuses'][$row['status_item']] = $row['count'];
        }
        
        // 2. Cek total booking dates
        $bookingQuery = "SELECT COUNT(*) as total FROM unavailable_dates";
        $bookingResult = $conn->query($bookingQuery);
        $result['booking_dates']['total'] = $bookingResult->fetch_assoc()['total'];
        
        // 3. Cek total riwayat pesanan
        $riwayatQuery = "SELECT COUNT(*) as total FROM riwayat_pesanan";
        $riwayatResult = $conn->query($riwayatQuery);
        $result['riwayat_pesanan']['total'] = $riwayatResult->fetch_assoc()['total'];
        
        // 4. Cek transaksi yang perlu dicek
        $needCheckQuery = "
            SELECT DISTINCT 
                t.id_transaksi,
                ti.id_produk,
                ti.status_item,
                fc.id_user as provider_id,
                fc.judul_post,
                dt.nama_toko,
                CASE WHEN rp.id_riwayat IS NOT NULL THEN 'YES' ELSE 'NO' END as provider_confirmed
            FROM transaksi t
            INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
            INNER JOIN data_toko dt ON fc.id_user = dt.id_user
            LEFT JOIN riwayat_pesanan rp ON t.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item IN ('costume_returned', 'costume_received', 'completed')
            ORDER BY t.tanggal_transaksi DESC
            LIMIT 10
        ";
        
        $needCheckResult = $conn->query($needCheckQuery);
        $result['transactions_to_check'] = [];
        
        while ($row = $needCheckResult->fetch_assoc()) {
            $result['transactions_to_check'][] = $row;
        }
        
        echo json_encode($result, JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function debugSpecificTransaction($conn) {
    try {
        // Cari transaksi dengan status costume_returned
        $findQuery = "
            SELECT DISTINCT 
                t.id_transaksi,
                ti.id_produk,
                ti.status_item,
                fc.id_user as provider_id,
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
                'transaction_found' => true,
                'transaction_id' => $row['id_transaksi'],
                'product_id' => $row['id_produk'],
                'provider_id' => $row['provider_id'],
                'product_name' => $row['judul_post'],
                'provider_name' => $row['nama_toko'],
                'renter_status' => $row['status_item']
            ];
            
            // 1. Cek provider confirmation di riwayat_pesanan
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
                $debug['provider_confirmed_at'] = $providerData['created_at'];
                
                // 2. Cek booking dates yang masih ada dalam range tersebut
                $bookingQuery = "SELECT COUNT(*) as count FROM unavailable_dates 
                               WHERE product_id = ? AND date BETWEEN ? AND ?";
                $stmt2 = $conn->prepare($bookingQuery);
                $stmt2->bind_param("iss", $row['id_produk'], $providerData['tanggal_mulai'], $providerData['tanggal_selesai']);
                $stmt2->execute();
                $bookingResult = $stmt2->get_result();
                $bookingCount = $bookingResult->fetch_assoc()['count'];
                
                $debug['existing_booking_dates'] = $bookingCount;
                $debug['both_confirmed'] = true;
                $debug['should_remove_booking'] = $bookingCount > 0;
                
            } else {
                $debug['provider_confirmed'] = false;
                $debug['both_confirmed'] = false;
            }
            
            echo json_encode($debug, JSON_PRETTY_PRINT);
        } else {
            echo json_encode(['error' => 'No transactions with costume_returned status found']);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function forceRemoveAllCompleted($conn) {
    try {
        // Query yang benar untuk menghapus booking dates
        $removeQuery = "
            DELETE ud FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item = 'costume_returned'
        ";
        
        if ($conn->query($removeQuery)) {
            $deletedBooking = $conn->affected_rows;
            
            // Update status ke completed
            $updateQuery = "
                UPDATE transaksi_items ti
                INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi 
                    AND ti.id_produk = rp.id_produk AND fc.id_user = rp.id_penyedia
                SET ti.status_item = 'completed'
                WHERE ti.status_item = 'costume_returned'
            ";
            
            $conn->query($updateQuery);
            $updatedStatus = $conn->affected_rows;
            
            echo json_encode([
                'success' => true,
                'deleted_booking_dates' => $deletedBooking,
                'updated_status' => $updatedStatus,
                'message' => "Force removed $deletedBooking booking dates and updated $updatedStatus statuses"
            ]);
        } else {
            echo json_encode(['error' => 'Failed to remove booking dates: ' . $conn->error]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function testActualRemoval($conn) {
    try {
        // Buat fungsi removal yang benar-benar berfungsi
        function workingRemovalFunction($conn, $transactionId, $productId, $providerId) {
            error_log("WORKING_REMOVAL: Testing $transactionId, $productId, $providerId");
            
            // 1. Cek provider confirmation
            $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                             WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
            $stmt1 = $conn->prepare($providerQuery);
            $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt1->execute();
            $providerResult = $stmt1->get_result();
            
            if ($providerResult->num_rows == 0) {
                return ['success' => false, 'reason' => 'provider_not_confirmed'];
            }
            
            $providerData = $providerResult->fetch_assoc();
            $startDate = $providerData['tanggal_mulai'];
            $endDate = $providerData['tanggal_selesai'];
            
            // 2. Cek renter confirmation
            $renterQuery = "SELECT status_item FROM transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?
                           AND ti.status_item = 'costume_returned'";
            $stmt2 = $conn->prepare($renterQuery);
            $stmt2->bind_param("sii", $transactionId, $productId, $providerId);
            $stmt2->execute();
            $renterResult = $stmt2->get_result();
            
            if ($renterResult->num_rows == 0) {
                return ['success' => false, 'reason' => 'renter_not_confirmed'];
            }
            
            // 3. Hapus booking dates
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt3 = $conn->prepare($deleteQuery);
            $stmt3->bind_param("iss", $productId, $startDate, $endDate);
            
            if ($stmt3->execute()) {
                $deletedCount = $stmt3->affected_rows;
                
                // Update status
                $updateQuery = "UPDATE transaksi_items ti
                               INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                               SET ti.status_item = 'completed'
                               WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
                $stmt4 = $conn->prepare($updateQuery);
                $stmt4->bind_param("sii", $transactionId, $productId, $providerId);
                $stmt4->execute();
                
                return [
                    'success' => true,
                    'deleted_count' => $deletedCount,
                    'date_range' => "$startDate to $endDate"
                ];
            } else {
                return ['success' => false, 'reason' => 'delete_failed', 'error' => $stmt3->error];
            }
        }
        
        // Test dengan transaksi yang ada
        $testQuery = "
            SELECT DISTINCT 
                t.id_transaksi,
                ti.id_produk,
                fc.id_user as provider_id
            FROM transaksi t
            INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
            INNER JOIN riwayat_pesanan rp ON t.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item = 'costume_returned'
            LIMIT 1
        ";
        
        $result = $conn->query($testQuery);
        
        if ($result && $result->num_rows > 0) {
            $row = $result->fetch_assoc();
            $testResult = workingRemovalFunction(
                $conn,
                $row['id_transaksi'],
                $row['id_produk'],
                $row['provider_id']
            );
            
            echo json_encode($testResult, JSON_PRETTY_PRINT);
        } else {
            echo json_encode(['error' => 'No suitable test data found']);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function fixEntireSystem($conn) {
    try {
        // 1. Buat fungsi removal yang fixed
        $fixedRemoverContent = '<?php
// File: working_booking_remover.php
// Fungsi removal yang benar-benar bekerja

function workingBookingRemover($conn, $transactionId, $productId, $providerId) {
    error_log("WORKING_REMOVER: Processing $transactionId, $productId, $providerId");
    
    try {
        // 1. Cek provider confirmation
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt1 = $conn->prepare($providerQuery);
        $stmt1->bind_param("sii", $transactionId, $productId, $providerId);
        $stmt1->execute();
        $providerResult = $stmt1->get_result();
        
        if ($providerResult->num_rows == 0) {
            return [\'booking_dates_removed\' => false, \'reason\' => \'provider_not_confirmed\'];
        }
        
        $providerData = $providerResult->fetch_assoc();
        $startDate = $providerData[\'tanggal_mulai\'];
        $endDate = $providerData[\'tanggal_selesai\'];
        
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
            return [\'booking_dates_removed\' => false, \'reason\' => \'renter_not_confirmed\'];
        }
        
        // 3. Hapus booking dates
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmt3 = $conn->prepare($deleteQuery);
        $stmt3->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmt3->execute()) {
            $deletedCount = $stmt3->affected_rows;
            error_log("WORKING_REMOVER: Deleted $deletedCount booking dates");
            
            // Update status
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
                \'date_range\' => "$startDate to $endDate"
            ];
        } else {
            return [\'booking_dates_removed\' => false, \'reason\' => \'delete_failed\', \'error\' => $stmt3->error];
        }
        
    } catch (Exception $e) {
        error_log("WORKING_REMOVER: Exception - " . $e->getMessage());
        return [\'booking_dates_removed\' => false, \'reason\' => \'exception\', \'error\' => $e->getMessage()];
    }
}
?>';
        
        file_put_contents('working_booking_remover.php', $fixedRemoverContent);
        
        // 2. Update integration files
        $files_updated = 0;
        
        // Update update_costume_returned_fixed.php
        $file1 = 'indexuser/update_costume_returned_fixed.php';
        if (file_exists($file1)) {
            $content1 = file_get_contents($file1);
            $content1 = str_replace(
                "require_once '../improved_booking_remover.php';",
                "require_once '../working_booking_remover.php';",
                $content1
            );
            $content1 = str_replace(
                'removeBookingDatesFixed(',
                'workingBookingRemover(',
                $content1
            );
            file_put_contents($file1, $content1);
            $files_updated++;
        }
        
        // Update proses_pesanan.php
        $file2 = 'bibong/proses_pesanan.php';
        if (file_exists($file2)) {
            $content2 = file_get_contents($file2);
            $content2 = str_replace(
                "require_once '../improved_booking_remover.php';",
                "require_once '../working_booking_remover.php';",
                $content2
            );
            $content2 = str_replace(
                'removeBookingDatesFixed(',
                'workingBookingRemover(',
                $content2
            );
            file_put_contents($file2, $content2);
            $files_updated++;
        }
        
        // 3. Run immediate cleanup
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
        $cleanupCount = $conn->affected_rows;
        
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
        $updateCount = $conn->affected_rows;
        
        echo json_encode([
            'success' => true,
            'files_updated' => $files_updated,
            'immediate_cleanup' => $cleanupCount,
            'status_updated' => $updateCount,
            'message' => 'System fixed and cleaned up successfully'
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function showDebugInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Ultimate Booking Debug - Fixed</title>
        <style>
            body { font-family: Arial; margin: 20px; background: #f5f5f5; }
            .container { max-width: 1000px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
            .btn { padding: 12px 20px; margin: 10px; background: #2196f3; color: white; border: none; border-radius: 4px; cursor: pointer; }
            .btn:hover { background: #1976d2; }
            .btn-danger { background: #f44336; }
            .btn-success { background: #4caf50; }
            .result { padding: 15px; margin: 15px 0; border-radius: 4px; }
            .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
            .error { background: #ffebee; border-left: 4px solid #f44336; }
            .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
            pre { background: #f5f5f5; padding: 10px; overflow-x: auto; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🔧 Ultimate Booking Debug - Fixed Version</h1>
            <p>Script untuk mengatasi masalah booking dates yang tidak terhapus otomatis.</p>
            
            <div>
                <button class="btn" onclick="checkAllStatus()">Check All Status</button>
                <button class="btn" onclick="debugSpecific()">Debug Specific Transaction</button>
                <button class="btn btn-danger" onclick="forceRemoveAll()">Force Remove All</button>
                <button class="btn" onclick="testRemoval()">Test Removal Function</button>
                <button class="btn btn-success" onclick="fixSystem()">Fix Entire System</button>
            </div>
            
            <div id="result"></div>
        </div>
        
        <script>
        function checkAllStatus() {
            fetch('?action=check_all_status')
                .then(response => response.json())
                .then(data => showResult(data, 'info'));
        }
        
        function debugSpecific() {
            fetch('?action=debug_specific')
                .then(response => response.json())
                .then(data => showResult(data, 'info'));
        }
        
        function forceRemoveAll() {
            if (confirm('Force remove all completed booking dates?')) {
                fetch('?action=force_remove_all')
                    .then(response => response.json())
                    .then(data => showResult(data, data.success ? 'success' : 'error'));
            }
        }
        
        function testRemoval() {
            fetch('?action=test_removal')
                .then(response => response.json())
                .then(data => showResult(data, data.success ? 'success' : 'error'));
        }
        
        function fixSystem() {
            if (confirm('This will fix the entire booking removal system. Continue?')) {
                fetch('?action=fix_system')
                    .then(response => response.json())
                    .then(data => showResult(data, data.success ? 'success' : 'error'));
            }
        }
        
        function showResult(data, className) {
            document.getElementById('result').innerHTML = 
                '<div class="result ' + className + '"><pre>' + 
                JSON.stringify(data, null, 2) + '</pre></div>';
        }
        </script>
    </body>
    </html>
    <?php
}
?>