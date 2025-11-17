<?php
// File: complete_debug_analysis.php
// Script debug lengkap untuk menganalisis masalah booking system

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
            case 'full_analysis':
                fullSystemAnalysis($conn);
                break;
            case 'check_recent_transactions':
                checkRecentTransactions($conn);
                break;
            case 'check_all_statuses':
                checkAllPossibleStatuses($conn);
                break;
            case 'find_problematic':
                findProblematicTransactions($conn);
                break;
            case 'manual_fix':
                manualFixBookingDates($conn);
                break;
            default:
                echo json_encode(['error' => 'Invalid action']);
        }
    } else {
        showAnalysisInterface();
    }
    
} catch (Exception $e) {
    if (isset($_GET['action'])) {
        echo json_encode(['error' => $e->getMessage()]);
    } else {
        echo "Error: " . $e->getMessage();
    }
}

function fullSystemAnalysis($conn) {
    try {
        $analysis = [];
        
        // 1. Cek semua tabel yang relevan
        echo json_encode(['message' => 'Starting full system analysis...']);
        
        // Check transaksi table
        $transaksiQuery = "SELECT COUNT(*) as total, MAX(tanggal_transaksi) as latest FROM transaksi";
        $transaksiResult = $conn->query($transaksiQuery);
        $transaksiData = $transaksiResult->fetch_assoc();
        $analysis['transaksi'] = $transaksiData;
        
        // Check transaksi_items table dan statusnya
        $itemsQuery = "SELECT status_item, COUNT(*) as count FROM transaksi_items GROUP BY status_item ORDER BY count DESC";
        $itemsResult = $conn->query($itemsQuery);
        $analysis['transaksi_items_status'] = [];
        while ($row = $itemsResult->fetch_assoc()) {
            $analysis['transaksi_items_status'][] = $row;
        }
        
        // Check riwayat_pesanan table
        $riwayatQuery = "SELECT COUNT(*) as total, MAX(created_at) as latest FROM riwayat_pesanan";
        $riwayatResult = $conn->query($riwayatQuery);
        $riwayatData = $riwayatResult->fetch_assoc();
        $analysis['riwayat_pesanan'] = $riwayatData;
        
        // Check unavailable_dates table
        $bookingQuery = "SELECT COUNT(*) as total, MIN(date) as earliest, MAX(date) as latest FROM unavailable_dates";
        $bookingResult = $conn->query($bookingQuery);
        $bookingData = $bookingResult->fetch_assoc();
        $analysis['unavailable_dates'] = $bookingData;
        
        // Check pesanan table
        $pesananQuery = "SELECT status, COUNT(*) as count FROM pesanan GROUP BY status";
        $pesananResult = $conn->query($pesananQuery);
        $analysis['pesanan_status'] = [];
        while ($row = $pesananResult->fetch_assoc()) {
            $analysis['pesanan_status'][] = $row;
        }
        
        // Recent transactions with all details
        $recentQuery = "
            SELECT 
                t.id_transaksi,
                t.tanggal_transaksi,
                t.id_user as renter_id,
                ti.id_produk,
                ti.status_item,
                fc.judul_post,
                fc.id_user as provider_id,
                dt.nama_toko,
                p.status as pesanan_status,
                CASE WHEN rp.id_riwayat IS NOT NULL THEN 'YES' ELSE 'NO' END as in_riwayat
            FROM transaksi t
            INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
            INNER JOIN data_toko dt ON fc.id_user = dt.id_user
            LEFT JOIN pesanan p ON t.id_transaksi = p.id_transaksi AND p.id_produk = fc.id
            LEFT JOIN riwayat_pesanan rp ON t.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk 
                AND fc.id_user = rp.id_penyedia
            ORDER BY t.tanggal_transaksi DESC
            LIMIT 5
        ";
        
        $recentResult = $conn->query($recentQuery);
        $analysis['recent_transactions'] = [];
        while ($row = $recentResult->fetch_assoc()) {
            $analysis['recent_transactions'][] = $row;
        }
        
        echo json_encode($analysis, JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function checkRecentTransactions($conn) {
    try {
        // Cek 10 transaksi terbaru dengan detail lengkap
        $query = "
            SELECT 
                t.id_transaksi,
                t.tanggal_transaksi,
                t.id_user as renter_id,
                ti.id_produk,
                ti.status_item,
                fc.judul_post,
                fc.id_user as provider_id,
                dt.nama_toko,
                dt.username as provider_username
            FROM transaksi t
            INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id
            INNER JOIN data_toko dt ON fc.id_user = dt.id_user
            ORDER BY t.tanggal_transaksi DESC
            LIMIT 10
        ";
        
        $result = $conn->query($query);
        $transactions = [];
        
        while ($row = $result->fetch_assoc()) {
            // Untuk setiap transaksi, cek juga di riwayat_pesanan
            $riwayatQuery = "SELECT COUNT(*) as count, tanggal_mulai, tanggal_selesai 
                           FROM riwayat_pesanan 
                           WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
            $stmt = $conn->prepare($riwayatQuery);
            $stmt->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $row['provider_id']);
            $stmt->execute();
            $riwayatResult = $stmt->get_result();
            $riwayatData = $riwayatResult->fetch_assoc();
            
            $row['provider_confirmed'] = $riwayatData['count'] > 0;
            if ($riwayatData['count'] > 0) {
                $row['booking_dates'] = $riwayatData['tanggal_mulai'] . ' to ' . $riwayatData['tanggal_selesai'];
            }
            
            $transactions[] = $row;
        }
        
        echo json_encode(['recent_transactions' => $transactions], JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function checkAllPossibleStatuses($conn) {
    try {
        $statuses = [];
        
        // Cek semua status yang mungkin di transaksi_items
        $statusQuery = "SELECT DISTINCT status_item FROM transaksi_items ORDER BY status_item";
        $statusResult = $conn->query($statusQuery);
        $statuses['all_possible_statuses'] = [];
        while ($row = $statusResult->fetch_assoc()) {
            $statuses['all_possible_statuses'][] = $row['status_item'];
        }
        
        // Cek untuk setiap status berapa banyak yang ada
        foreach ($statuses['all_possible_statuses'] as $status) {
            if ($status) {
                $countQuery = "SELECT COUNT(*) as count FROM transaksi_items WHERE status_item = ?";
                $stmt = $conn->prepare($countQuery);
                $stmt->bind_param("s", $status);
                $stmt->execute();
                $countResult = $stmt->get_result();
                $count = $countResult->fetch_assoc()['count'];
                $statuses['status_counts'][$status] = $count;
                
                // Jika ada costume_returned, ambil sample
                if ($status == 'costume_returned') {
                    $sampleQuery = "
                        SELECT t.id_transaksi, ti.id_produk, fc.id_user as provider_id, fc.judul_post
                        FROM transaksi t
                        INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
                        INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                        WHERE ti.status_item = 'costume_returned'
                        LIMIT 3
                    ";
                    $sampleResult = $conn->query($sampleQuery);
                    $statuses['costume_returned_samples'] = [];
                    while ($sample = $sampleResult->fetch_assoc()) {
                        $statuses['costume_returned_samples'][] = $sample;
                    }
                }
            }
        }
        
        echo json_encode($statuses, JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function findProblematicTransactions($conn) {
    try {
        // Cari transaksi yang seharusnya sudah selesai tapi booking dates masih ada
        $problematicQuery = "
            SELECT DISTINCT
                rp.id_transaksi,
                rp.id_produk,
                rp.id_penyedia,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                ti.status_item,
                fc.judul_post,
                dt.nama_toko,
                COUNT(ud.id) as booking_dates_count
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            INNER JOIN data_toko dt ON fc.id_user = dt.id_user
            LEFT JOIN unavailable_dates ud ON ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            WHERE ti.status_item IN ('costume_returned', 'completed')
            GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
            HAVING booking_dates_count > 0
            ORDER BY rp.created_at DESC
        ";
        
        $result = $conn->query($problematicQuery);
        $problematic = [];
        
        while ($row = $result->fetch_assoc()) {
            $problematic[] = $row;
        }
        
        echo json_encode(['problematic_transactions' => $problematic], JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function manualFixBookingDates($conn) {
    try {
        // Step 1: Cari semua yang perlu diperbaiki
        $needFixQuery = "
            SELECT DISTINCT
                rp.id_transaksi,
                rp.id_produk,
                rp.id_penyedia,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                ti.status_item
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi 
                AND rp.id_produk = ti.id_produk
            INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                AND fc.id_user = rp.id_penyedia
            WHERE ti.status_item = 'costume_returned'
        ";
        
        $needFixResult = $conn->query($needFixQuery);
        $fixed = [];
        $totalDeleted = 0;
        $totalUpdated = 0;
        
        while ($row = $needFixResult->fetch_assoc()) {
            // Delete booking dates for this transaction
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt1 = $conn->prepare($deleteQuery);
            $stmt1->bind_param("iss", $row['id_produk'], $row['tanggal_mulai'], $row['tanggal_selesai']);
            $stmt1->execute();
            $deletedCount = $stmt1->affected_rows;
            
            // Update status to completed
            $updateQuery = "UPDATE transaksi_items ti
                           INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                           SET ti.status_item = 'completed'
                           WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
            $stmt2 = $conn->prepare($updateQuery);
            $stmt2->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $row['id_penyedia']);
            $stmt2->execute();
            $updatedCount = $stmt2->affected_rows;
            
            $fixed[] = [
                'transaction_id' => $row['id_transaksi'],
                'product_id' => $row['id_produk'],
                'deleted_dates' => $deletedCount,
                'status_updated' => $updatedCount > 0
            ];
            
            $totalDeleted += $deletedCount;
            $totalUpdated += $updatedCount;
        }
        
        echo json_encode([
            'success' => true,
            'total_transactions_fixed' => count($fixed),
            'total_booking_dates_deleted' => $totalDeleted,
            'total_status_updated' => $totalUpdated,
            'details' => $fixed
        ], JSON_PRETTY_PRINT);
        
    } catch (Exception $e) {
        echo json_encode(['error' => $e->getMessage()]);
    }
}

function showAnalysisInterface() {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Complete Debug Analysis</title>
        <style>
            body { font-family: Arial; margin: 20px; background: #f5f5f5; }
            .container { max-width: 1200px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
            .btn { padding: 12px 20px; margin: 10px; background: #2196f3; color: white; border: none; border-radius: 4px; cursor: pointer; display: inline-block; }
            .btn:hover { background: #1976d2; }
            .btn-danger { background: #f44336; }
            .btn-success { background: #4caf50; }
            .btn-warning { background: #ff9800; }
            .result { padding: 15px; margin: 15px 0; border-radius: 4px; }
            .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
            .error { background: #ffebee; border-left: 4px solid #f44336; }
            .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
            .warning { background: #fff3e0; border-left: 4px solid #ff9800; }
            pre { background: #f5f5f5; padding: 10px; overflow-x: auto; font-size: 11px; max-height: 400px; overflow-y: auto; }
            .btn-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; margin: 20px 0; }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>🔍 Complete Debug Analysis</h1>
            <p>Analisis lengkap sistem booking untuk menemukan dan memperbaiki masalah.</p>
            
            <div class="btn-grid">
                <button class="btn" onclick="runAnalysis('full_analysis')">Full System Analysis</button>
                <button class="btn" onclick="runAnalysis('check_recent_transactions')">Check Recent Transactions</button>
                <button class="btn" onclick="runAnalysis('check_all_statuses')">Check All Statuses</button>
                <button class="btn btn-warning" onclick="runAnalysis('find_problematic')">Find Problematic</button>
                <button class="btn btn-danger" onclick="runAnalysis('manual_fix')">Manual Fix All</button>
            </div>
            
            <div id="result"></div>
        </div>
        
        <script>
        function runAnalysis(action) {
            document.getElementById('result').innerHTML = 
                '<div class="result info">Running ' + action + '...</div>';
                
            fetch('?action=' + action)
                .then(response => response.json())
                .then(data => {
                    let className = 'info';
                    if (data.error) className = 'error';
                    if (data.success) className = 'success';
                    if (data.problematic_transactions && data.problematic_transactions.length > 0) className = 'warning';
                    
                    document.getElementById('result').innerHTML = 
                        '<div class="result ' + className + '"><h3>Result: ' + action + '</h3><pre>' + 
                        JSON.stringify(data, null, 2) + '</pre></div>';
                })
                .catch(error => {
                    document.getElementById('result').innerHTML = 
                        '<div class="result error"><h3>Error</h3><pre>' + error + '</pre></div>';
                });
        }
        </script>
    </body>
    </html>
    <?php
}
?>