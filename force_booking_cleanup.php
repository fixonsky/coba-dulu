<?php
// File: force_booking_cleanup.php
// Tool untuk membersihkan booking dates yang sudah selesai

require_once 'koneksi.php';

// Connect to database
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
    
    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action'])) {
        // Set JSON header only for API responses
        header('Content-Type: application/json');
        
        $action = $_GET['action'];
        
        switch ($action) {
            case 'cleanup_all':
                cleanupAllCompletedBookings($conn);
                break;
                
            case 'list_issues':
                listBookingIssues($conn);
                break;
                
            case 'force_remove':
                if (isset($_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id'])) {
                    forceRemoveSpecific($conn, $_GET['transaction_id'], $_GET['product_id'], $_GET['provider_id']);
                } else {
                    echo json_encode(['error' => 'Missing parameters']);
                }
                break;
                
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
    } else {
        // Show HTML interface - no JSON header
        showInterface();
    }
    
} catch (Exception $e) {
    if (isset($_GET['action'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
    } else {
        echo "Error: " . $e->getMessage();
    }
}

function cleanupAllCompletedBookings($conn) {
    try {
        // Find and remove booking dates for transactions where both parties confirmed
        $cleanupQuery = "
            DELETE ud FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item IN ('costume_returned', 'completed')
        ";
        
        $result = $conn->query($cleanupQuery);
        
        if ($result) {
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
                'updated_status_items' => $updatedCount,
                'message' => "Successfully cleaned up $deletedCount booking dates and updated $updatedCount status items"
            ]);
        } else {
            echo json_encode(['error' => 'Failed to cleanup: ' . $conn->error]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function listBookingIssues($conn) {
    try {
        // Find booking dates that should be removed
        $issuesQuery = "
            SELECT 
                ud.id as unavailable_id,
                ud.product_id,
                ud.date,
                rp.id_transaksi,
                rp.id_penyedia,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                fc.judul_post as costume_name,
                ti.status_item,
                'Should be removed' as issue
            FROM unavailable_dates ud
            INNER JOIN riwayat_pesanan rp ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item IN ('costume_returned', 'completed')
            ORDER BY rp.id_transaksi, ud.product_id, ud.date
        ";
        
        $result = $conn->query($issuesQuery);
        $issues = [];
        
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $issues[] = $row;
            }
        }
        
        echo json_encode([
            'issues' => $issues,
            'count' => count($issues)
        ]);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function forceRemoveSpecific($conn, $transactionId, $productId, $providerId) {
    try {
        // Get date range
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
            echo json_encode(['error' => 'No date data found']);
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
            
            // Update status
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
            echo json_encode(['error' => $stmtDelete->error]);
        }
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function showInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Force Booking Cleanup</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; }
            .button { background: #007cba; color: white; padding: 10px 15px; border: none; cursor: pointer; margin: 5px; }
            .button:hover { background: #005a87; }
            .button.danger { background: #dc3545; }
            .button.danger:hover { background: #c82333; }
            .result { background: #f9f9f9; padding: 10px; margin: 10px 0; border-left: 4px solid #007cba; white-space: pre-wrap; }
            .error { border-left-color: #dc3545; background: #f8d7da; }
            .success { border-left-color: #28a745; background: #d4edda; }
        </style>
    </head>
    <body>
        <h1>🧹 Force Booking Cleanup Tool</h1>
        <p>Tool untuk membersihkan booking dates yang masih tersisa meskipun sudah dikonfirmasi kedua pihak.</p>
        
        <div class="section">
            <h3>1. List Booking Issues</h3>
            <p>Cek booking dates yang seharusnya sudah dihapus</p>
            <button class="button" onclick="listIssues()">List Issues</button>
            <div id="issues-result" class="result" style="display:none;"></div>
        </div>
        
        <div class="section">
            <h3>2. Cleanup All Completed Bookings</h3>
            <p style="color: #dc3545;"><strong>PERHATIAN:</strong> Ini akan menghapus SEMUA booking dates untuk transaksi yang sudah selesai!</p>
            <button class="button danger" onclick="cleanupAll()">Cleanup All</button>
            <div id="cleanup-result" class="result" style="display:none;"></div>
        </div>
        
        <div class="section">
            <h3>3. Force Remove Specific Booking</h3>
            <input type="text" id="transaction_id" placeholder="Transaction ID" style="margin: 5px; padding: 8px;">
            <input type="text" id="product_id" placeholder="Product ID" style="margin: 5px; padding: 8px;">
            <input type="text" id="provider_id" placeholder="Provider ID" style="margin: 5px; padding: 8px;">
            <br>
            <button class="button danger" onclick="forceRemove()">Force Remove</button>
            <div id="force-result" class="result" style="display:none;"></div>
        </div>

        <script>
            function listIssues() {
                fetch('?action=list_issues')
                    .then(response => response.json())
                    .then(data => {
                        const div = document.getElementById('issues-result');
                        div.style.display = 'block';
                        div.className = 'result';
                        div.innerHTML = JSON.stringify(data, null, 2);
                    })
                    .catch(error => {
                        const div = document.getElementById('issues-result');
                        div.style.display = 'block';
                        div.className = 'result error';
                        div.innerHTML = 'Error: ' + error.message;
                    });
            }
            
            function cleanupAll() {
                if (!confirm('Are you sure you want to cleanup ALL completed bookings? This action cannot be undone!')) {
                    return;
                }
                
                fetch('?action=cleanup_all')
                    .then(response => response.json())
                    .then(data => {
                        const div = document.getElementById('cleanup-result');
                        div.style.display = 'block';
                        div.className = data.success ? 'result success' : 'result error';
                        div.innerHTML = JSON.stringify(data, null, 2);
                    })
                    .catch(error => {
                        const div = document.getElementById('cleanup-result');
                        div.style.display = 'block';
                        div.className = 'result error';
                        div.innerHTML = 'Error: ' + error.message;
                    });
            }
            
            function forceRemove() {
                const transactionId = document.getElementById('transaction_id').value;
                const productId = document.getElementById('product_id').value;
                const providerId = document.getElementById('provider_id').value;
                
                if (!transactionId || !productId || !providerId) {
                    alert('Please fill all fields');
                    return;
                }
                
                if (!confirm('Are you sure you want to force remove booking dates for this specific transaction?')) {
                    return;
                }
                
                fetch(`?action=force_remove&transaction_id=${transactionId}&product_id=${productId}&provider_id=${providerId}`)
                    .then(response => response.json())
                    .then(data => {
                        const div = document.getElementById('force-result');
                        div.style.display = 'block';
                        div.className = data.success ? 'result success' : 'result error';
                        div.innerHTML = JSON.stringify(data, null, 2);
                    })
                    .catch(error => {
                        const div = document.getElementById('force-result');
                        div.style.display = 'block';
                        div.className = 'result error';
                        div.innerHTML = 'Error: ' + error.message;
                    });
            }
        </script>
    </body>
    </html>
    <?php
}
?>