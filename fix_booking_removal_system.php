<?php
// File: fix_booking_removal_system.php
// Tool untuk memperbaiki dan mengetes sistem penghapusan booking dates

session_start();
require_once 'koneksi.php';
require_once 'remove_booking_dates_helper.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
    $action = $_GET['action'];
    
    switch ($action) {
        case 'check_database':
            checkDatabaseStructure($conn);
            break;
            
        case 'list_pending':
            listPendingBookings($conn);
            break;
            
        case 'test_removal':
            if (isset($_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id'])) {
                testBookingRemoval($conn, $_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id']);
            } else {
                echo json_encode(['error' => 'Missing parameters: transaction_id, product_id, provider_id']);
            }
            break;
            
        case 'force_remove':
            if (isset($_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id'])) {
                forceRemoveBooking($conn, $_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id']);
            } else {
                echo json_encode(['error' => 'Missing parameters: transaction_id, product_id, provider_id']);
            }
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action']);
    }
} else {
    showDebugInterface();
}

function checkDatabaseStructure($conn) {
    $result = [
        'database_status' => 'OK',
        'tables' => [],
        'issues' => []
    ];
    
    // Check table structures
    $tables = ['unavailable_dates', 'riwayat_pesanan', 'transaksi_items', 'form_katalog'];
    
    foreach ($tables as $table) {
        $query = "SHOW COLUMNS FROM $table";
        $tableResult = $conn->query($query);
        
        if ($tableResult) {
            $columns = [];
            while ($row = $tableResult->fetch_assoc()) {
                $columns[] = $row['Field'];
            }
            $result['tables'][$table] = $columns;
        } else {
            $result['issues'][] = "Table $table not found: " . $conn->error;
        }
    }
    
    // Check for booking dates that should be removed
    $checkQuery = "
        SELECT 
            ud.id as unavailable_id,
            ud.product_id,
            ud.date,
            rp.id_transaksi,
            rp.id_penyedia,
            ti.status_item
        FROM unavailable_dates ud
        INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
            AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
        INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
            AND rp.id_produk = ti.id_produk
        INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
            AND fc.id_user = rp.id_penyedia
        WHERE ti.status_item = 'costume_returned'
        ORDER BY rp.id_transaksi, ud.product_id, ud.date
    ";
    
    $checkResult = $conn->query($checkQuery);
    if ($checkResult) {
        $outdatedBookings = [];
        while ($row = $checkResult->fetch_assoc()) {
            $outdatedBookings[] = $row;
        }
        $result['outdated_bookings'] = $outdatedBookings;
        $result['outdated_count'] = count($outdatedBookings);
    }
    
    echo json_encode($result);
}

function listPendingBookings($conn) {
    $query = "
        SELECT DISTINCT
            rp.id_transaksi,
            rp.id_produk,
            rp.id_penyedia,
            rp.tanggal_mulai,
            rp.tanggal_selesai,
            fc.judul_post as costume_name,
            ti.status_item,
            COUNT(ud.id) as booking_dates_count
        FROM riwayat_pesanan rp
        INNER JOIN form_katalog fc ON rp.id_produk = fc.id
        INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
            AND rp.id_produk = ti.id_produk
        LEFT JOIN unavailable_dates ud ON rp.id_produk = ud.product_id 
            AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
        WHERE ti.status_item IN ('costume_returned', 'completed')
        GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
        HAVING booking_dates_count > 0
        ORDER BY rp.created_at DESC
    ";
    
    $result = $conn->query($query);
    $bookings = [];
    
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $bookings[] = $row;
        }
    }
    
    echo json_encode([
        'pending_bookings' => $bookings,
        'count' => count($bookings)
    ]);
}

function testBookingRemoval($conn, $transactionId, $productId, $providerId) {
    $result = removeBookingDatesIfBothConfirmed($conn, $transactionId, $productId, $providerId);
    echo json_encode($result);
}

function forceRemoveBooking($conn, $transactionId, $productId, $providerId) {
    try {
        // Get date range from riwayat_pesanan
        $dateQuery = "SELECT tanggal_mulai, tanggal_selesai 
                     FROM riwayat_pesanan 
                     WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?
                     ORDER BY created_at DESC LIMIT 1";
        $stmtDate = $conn->prepare($dateQuery);
        $stmtDate->bind_param("sii", $transactionId, $productId, $providerId);
        $stmtDate->execute();
        $dateResult = $stmtDate->get_result();
        $dateData = $dateResult->fetch_assoc();
        
        if (!$dateData) {
            echo json_encode(['success' => false, 'error' => 'No date data found']);
            return;
        }
        
        $startDate = $dateData['tanggal_mulai'];
        $endDate = $dateData['tanggal_selesai'];
        
        // Force delete booking dates
        $deleteQuery = "DELETE FROM unavailable_dates 
                       WHERE product_id = ? AND date BETWEEN ? AND ?";
        $stmtDelete = $conn->prepare($deleteQuery);
        $stmtDelete->bind_param("iss", $productId, $startDate, $endDate);
        
        if ($stmtDelete->execute()) {
            $deletedCount = $stmtDelete->affected_rows;
            
            // Update status to completed
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = 'completed'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmtUpdate = $conn->prepare($updateQuery);
            $stmtUpdate->bind_param("sii", $transactionId, $productId, $providerId);
            $stmtUpdate->execute();
            
            echo json_encode([
                'success' => true,
                'deleted_rows' => $deletedCount,
                'date_range' => "$startDate to $endDate",
                'status_updated' => true
            ]);
        } else {
            echo json_encode(['success' => false, 'error' => $stmtDelete->error]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
}

function showDebugInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Fix Booking Removal System</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            .section { margin-bottom: 30px; padding: 15px; border: 1px solid #ddd; }
            .button { background: #007cba; color: white; padding: 10px 15px; border: none; cursor: pointer; margin: 5px; }
            .button:hover { background: #005a87; }
            .result { background: #f9f9f9; padding: 10px; margin: 10px 0; border-left: 4px solid #007cba; }
            .error { border-left-color: #dc3545; background: #f8d7da; }
            .success { border-left-color: #28a745; background: #d4edda; }
        </style>
    </head>
    <body>
        <h1>Fix Booking Removal System</h1>
        
        <div class="section">
            <h3>1. Check Database Structure</h3>
            <button class="button" onclick="checkDatabase()">Check Database</button>
            <div id="db-result" class="result" style="display:none;"></div>
        </div>
        
        <div class="section">
            <h3>2. List Pending Bookings</h3>
            <button class="button" onclick="listPending()">List Pending</button>
            <div id="pending-result" class="result" style="display:none;"></div>
        </div>
        
        <div class="section">
            <h3>3. Test Specific Booking Removal</h3>
            <input type="text" id="transaction_id" placeholder="Transaction ID">
            <input type="text" id="product_id" placeholder="Product ID">
            <input type="text" id="provider_id" placeholder="Provider ID">
            <button class="button" onclick="testRemoval()">Test Removal</button>
            <button class="button" onclick="forceRemoval()" style="background: #dc3545;">Force Remove</button>
            <div id="test-result" class="result" style="display:none;"></div>
        </div>

        <script>
            function checkDatabase() {
                fetch('?action=check_database')
                    .then(response => response.json())
                    .then(data => {
                        document.getElementById('db-result').style.display = 'block';
                        document.getElementById('db-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    });
            }
            
            function listPending() {
                fetch('?action=list_pending')
                    .then(response => response.json())
                    .then(data => {
                        document.getElementById('pending-result').style.display = 'block';
                        document.getElementById('pending-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    });
            }
            
            function testRemoval() {
                const transactionId = document.getElementById('transaction_id').value;
                const productId = document.getElementById('product_id').value;
                const providerId = document.getElementById('provider_id').value;
                
                if (!transactionId || !productId || !providerId) {
                    alert('Please fill all fields');
                    return;
                }
                
                fetch(`?action=test_removal&transaction_id=${transactionId}&product_id=${productId}&provider_id=${providerId}`)
                    .then(response => response.json())
                    .then(data => {
                        document.getElementById('test-result').style.display = 'block';
                        document.getElementById('test-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    });
            }
            
            function forceRemoval() {
                const transactionId = document.getElementById('transaction_id').value;
                const productId = document.getElementById('product_id').value;
                const providerId = document.getElementById('provider_id').value;
                
                if (!transactionId || !productId || !providerId) {
                    alert('Please fill all fields');
                    return;
                }
                
                if (!confirm('Are you sure you want to force remove booking dates?')) {
                    return;
                }
                
                fetch(`?action=force_remove&transaction_id=${transactionId}&product_id=${productId}&provider_id=${providerId}`)
                    .then(response => response.json())
                    .then(data => {
                        document.getElementById('test-result').style.display = 'block';
                        document.getElementById('test-result').className = data.success ? 'result success' : 'result error';
                        document.getElementById('test-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
                    });
            }
        </script>
    </body>
    </html>
    <?php
}
?>