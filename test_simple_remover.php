<?php
// File: test_simple_remover.php
// Script untuk menguji dan debug sistem simple remover

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: text/html; charset=utf-8');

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
    
    echo "<h1>🔧 Test Simple Remover System</h1>";
    echo "<style>
        body { font-family: Arial; margin: 20px; }
        .success { background: #e8f5e8; padding: 10px; border-left: 4px solid #4caf50; margin: 10px 0; }
        .error { background: #ffebee; padding: 10px; border-left: 4px solid #f44336; margin: 10px 0; }
        .info { background: #e3f2fd; padding: 10px; border-left: 4px solid #2196f3; margin: 10px 0; }
        .warning { background: #fff3e0; padding: 10px; border-left: 4px solid #ff9800; margin: 10px 0; }
        pre { background: #f5f5f5; padding: 10px; overflow-x: auto; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
    </style>";
    
    // 1. Test koneksi dan file requirements
    echo "<div class='info'><h2>1. System Check</h2>";
    echo "<p>✅ Database connection: OK</p>";
    
    if (file_exists('simple_booking_remover.php')) {
        echo "<p>✅ simple_booking_remover.php: Found</p>";
        require_once 'simple_booking_remover.php';
        
        if (function_exists('removeBookingDatesSimple')) {
            echo "<p>✅ removeBookingDatesSimple function: Available</p>";
        } else {
            echo "<p>❌ removeBookingDatesSimple function: NOT FOUND</p>";
        }
    } else {
        echo "<p>❌ simple_booking_remover.php: NOT FOUND</p>";
    }
    echo "</div>";
    
    // 2. Tampilkan transaksi yang perlu dites
    echo "<div class='info'><h2>2. Transactions to Test</h2>";
    $testQuery = "
        SELECT DISTINCT 
            rp.id_transaksi, 
            rp.id_produk, 
            rp.id_penyedia,
            rp.tanggal_mulai,
            rp.tanggal_selesai,
            fc.judul_post as product_name,
            dt.nama_toko as provider_name,
            ti.status_item,
            COUNT(ud.id) as booking_count
        FROM riwayat_pesanan rp
        INNER JOIN form_katalog fc ON rp.id_produk = fc.id
        INNER JOIN data_toko dt ON fc.id_user = rp.id_penyedia
        INNER JOIN transaksi_items ti ON rp.id_transaksi = ti.id_transaksi AND rp.id_produk = ti.id_produk
        LEFT JOIN unavailable_dates ud ON ud.product_id = rp.id_produk 
            AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
        WHERE ti.status_item = 'costume_returned'
        GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
        ORDER BY rp.created_at DESC
        LIMIT 5
    ";
    
    $result = $conn->query($testQuery);
    
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>Transaction</th><th>Product</th><th>Provider</th><th>Status</th><th>Date Range</th><th>Booking Count</th><th>Action</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['id_transaksi']}</td>";
            echo "<td>{$row['product_name']}</td>";
            echo "<td>{$row['provider_name']}</td>";
            echo "<td>{$row['status_item']}</td>";
            echo "<td>{$row['tanggal_mulai']} to {$row['tanggal_selesai']}</td>";
            echo "<td>{$row['booking_count']}</td>";
            echo "<td><a href='?test={$row['id_transaksi']}&product={$row['id_produk']}&provider={$row['id_penyedia']}'>Test</a></td>";
            echo "</tr>";
        }
        
        echo "</table>";
    } else {
        echo "<p>No transactions found for testing.</p>";
    }
    echo "</div>";
    
    // 3. Jika ada parameter test, jalankan test
    if (isset($_GET['test']) && isset($_GET['product']) && isset($_GET['provider'])) {
        $testTransactionId = $_GET['test'];
        $testProductId = $_GET['product'];
        $testProviderId = $_GET['provider'];
        
        echo "<div class='warning'><h2>3. Testing Transaction: {$testTransactionId}</h2>";
        
        // Test 1: Cek provider confirmation
        echo "<h3>3.1 Provider Confirmation Check</h3>";
        $providerQuery = "SELECT tanggal_mulai, tanggal_selesai, created_at FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt = $conn->prepare($providerQuery);
        $stmt->bind_param("sii", $testTransactionId, $testProductId, $testProviderId);
        $stmt->execute();
        $providerResult = $stmt->get_result();
        
        if ($providerResult->num_rows > 0) {
            $providerData = $providerResult->fetch_assoc();
            echo "<p>✅ Provider confirmed: {$providerData['created_at']}</p>";
            echo "<p>📅 Date range: {$providerData['tanggal_mulai']} to {$providerData['tanggal_selesai']}</p>";
        } else {
            echo "<p>❌ Provider not confirmed</p>";
        }
        
        // Test 2: Cek renter confirmation
        echo "<h3>3.2 Renter Confirmation Check</h3>";
        $renterQuery = "SELECT ti.status_item FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ?";
        $stmt2 = $conn->prepare($renterQuery);
        $stmt2->bind_param("sii", $testTransactionId, $testProductId, $testProviderId);
        $stmt2->execute();
        $renterResult = $stmt2->get_result();
        
        if ($renterResult->num_rows > 0) {
            $renterData = $renterResult->fetch_assoc();
            echo "<p>Status: {$renterData['status_item']}</p>";
            if ($renterData['status_item'] == 'costume_returned') {
                echo "<p>✅ Renter confirmed</p>";
            } else {
                echo "<p>❌ Renter not confirmed yet</p>";
            }
        } else {
            echo "<p>❌ Renter data not found</p>";
        }
        
        // Test 3: Cek booking dates yang masih ada
        echo "<h3>3.3 Current Booking Dates</h3>";
        if (isset($providerData)) {
            $bookingQuery = "SELECT * FROM unavailable_dates 
                           WHERE product_id = ? AND date BETWEEN ? AND ?
                           ORDER BY date";
            $stmt3 = $conn->prepare($bookingQuery);
            $stmt3->bind_param("iss", $testProductId, $providerData['tanggal_mulai'], $providerData['tanggal_selesai']);
            $stmt3->execute();
            $bookingResult = $stmt3->get_result();
            
            echo "<p>Booking dates found: {$bookingResult->num_rows}</p>";
            
            if ($bookingResult->num_rows > 0) {
                echo "<table>";
                echo "<tr><th>Date</th><th>Booked By</th></tr>";
                while ($booking = $bookingResult->fetch_assoc()) {
                    echo "<tr><td>{$booking['date']}</td><td>{$booking['booked_by']}</td></tr>";
                }
                echo "</table>";
            }
        }
        
        // Test 4: Jalankan helper function
        echo "<h3>3.4 Running Helper Function</h3>";
        if (function_exists('removeBookingDatesSimple')) {
            try {
                $result = removeBookingDatesSimple($conn, $testTransactionId, $testProductId, $testProviderId);
                echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT) . "</pre>";
                
                if ($result['booking_dates_removed']) {
                    echo "<div class='success'>✅ Booking dates successfully removed!</div>";
                } else {
                    echo "<div class='error'>❌ Booking dates not removed. Reason: {$result['reason']}</div>";
                }
            } catch (Exception $e) {
                echo "<div class='error'>❌ Exception: {$e->getMessage()}</div>";
            }
        } else {
            echo "<div class='error'>❌ Helper function not available</div>";
        }
        
        echo "</div>";
    }
    
    // 4. Manual cleanup option
    echo "<div class='info'><h2>4. Manual Cleanup</h2>";
    echo "<p><a href='?cleanup=all' onclick='return confirm(\"Are you sure?\")'>🧹 Run Manual Cleanup for All Completed Bookings</a></p>";
    echo "</div>";
    
    if (isset($_GET['cleanup']) && $_GET['cleanup'] == 'all') {
        echo "<div class='warning'><h2>5. Manual Cleanup Results</h2>";
        
        // Direct cleanup query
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
        
        if ($conn->query($cleanupQuery)) {
            $deletedCount = $conn->affected_rows;
            echo "<div class='success'>✅ Successfully deleted {$deletedCount} booking dates</div>";
            
            // Update status to completed
            $updateQuery = "
                UPDATE transaksi_items ti
                INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                INNER JOIN riwayat_pesanan rp ON ti.id_transaksi = rp.id_transaksi 
                    AND ti.id_produk = rp.id_produk AND fc.id_user = rp.id_penyedia
                SET ti.status_item = 'completed'
                WHERE ti.status_item = 'costume_returned'
            ";
            
            if ($conn->query($updateQuery)) {
                $updatedCount = $conn->affected_rows;
                echo "<div class='success'>✅ Updated {$updatedCount} items to completed status</div>";
            }
            
        } else {
            echo "<div class='error'>❌ Cleanup failed: {$conn->error}</div>";
        }
        
        echo "</div>";
    }
    
} catch (Exception $e) {
    echo "<div class='error'>❌ Error: {$e->getMessage()}</div>";
}
?>