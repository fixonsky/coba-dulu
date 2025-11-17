<?php
// File: debug_auto_removal_system.php
// Debug tool untuk menganalisis mengapa auto-removal tidak bekerja

session_start();
require_once 'koneksi.php';
require_once 'remove_booking_dates_helper.php';

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Debug Auto Removal System</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .result { background: #f0f0f0; padding: 10px; margin: 10px 0; border-radius: 5px; }
        .error { background: #ffebee; border-left: 4px solid #f44336; }
        .success { background: #e8f5e8; border-left: 4px solid #4caf50; }
        .warning { background: #fff3e0; border-left: 4px solid #ff9800; }
        .info { background: #e3f2fd; border-left: 4px solid #2196f3; }
        pre { white-space: pre-wrap; word-wrap: break-word; }
    </style>
</head>
<body>
    <h1>Debug Auto Removal System</h1>

<?php
if (isset($_GET['test_transaction'])) {
    $transactionId = $_GET['test_transaction'];
    
    echo "<h2>Testing Transaction: $transactionId</h2>";
    
    // 1. Ambil data transaksi dan item-itemnya
    echo "<div class='result info'><h3>1. Transaction Data</h3>";
    $transactionQuery = "SELECT t.*, ti.*, fc.judul_post, fc.id_user as provider_id, 
                               dt.nama_toko as provider_name
                        FROM transaksi t
                        INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
                        INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                        INNER JOIN data_toko dt ON fc.id_user = dt.id_user
                        WHERE t.id_transaksi = ?
                        ORDER BY ti.id_produk";
    
    $stmt = $conn->prepare($transactionQuery);
    $stmt->bind_param("s", $transactionId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $items = [];
    while ($row = $result->fetch_assoc()) {
        $items[] = $row;
        echo "<p><strong>Item:</strong> {$row['judul_post']} (ID: {$row['id_produk']})<br>";
        echo "<strong>Provider:</strong> {$row['provider_name']} (ID: {$row['provider_id']})<br>";
        echo "<strong>Status:</strong> {$row['status_item']}<br>";
        echo "<strong>Renter:</strong> User ID {$row['id_user']}</p>";
    }
    echo "</div>";
    
    // 2. Cek riwayat pesanan (provider confirmation)
    echo "<div class='result info'><h3>2. Provider Confirmations (Riwayat Pesanan)</h3>";
    foreach ($items as $item) {
        $historyQuery = "SELECT * FROM riwayat_pesanan 
                        WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?
                        ORDER BY created_at DESC";
        $histStmt = $conn->prepare($historyQuery);
        $histStmt->bind_param("sii", $transactionId, $item['id_produk'], $item['provider_id']);
        $histStmt->execute();
        $histResult = $histStmt->get_result();
        
        echo "<p><strong>Product {$item['id_produk']}:</strong> ";
        if ($histResult->num_rows > 0) {
            $hist = $histResult->fetch_assoc();
            echo "✅ CONFIRMED - Moved to history on {$hist['created_at']}<br>";
            echo "&nbsp;&nbsp;Dates: {$hist['tanggal_mulai']} to {$hist['tanggal_selesai']}";
        } else {
            echo "❌ NOT CONFIRMED - No history record found";
        }
        echo "</p>";
    }
    echo "</div>";
    
    // 3. Cek status renter confirmation 
    echo "<div class='result info'><h3>3. Renter Confirmations (Status Item)</h3>";
    foreach ($items as $item) {
        echo "<p><strong>Product {$item['id_produk']}:</strong> ";
        if ($item['status_item'] == 'costume_returned') {
            echo "✅ CONFIRMED - Status: costume_returned";
        } else {
            echo "❌ NOT CONFIRMED - Status: {$item['status_item']}";
        }
        echo "</p>";
    }
    echo "</div>";
    
    // 4. Cek booking dates yang masih ada
    echo "<div class='result info'><h3>4. Current Booking Dates</h3>";
    foreach ($items as $item) {
        $bookingQuery = "SELECT * FROM unavailable_dates 
                        WHERE product_id = ? 
                        ORDER BY date";
        $bookStmt = $conn->prepare($bookingQuery);
        $bookStmt->bind_param("i", $item['id_produk']);
        $bookStmt->execute();
        $bookResult = $bookStmt->get_result();
        
        echo "<p><strong>Product {$item['id_produk']}:</strong><br>";
        if ($bookResult->num_rows > 0) {
            while ($book = $bookResult->fetch_assoc()) {
                echo "&nbsp;&nbsp;- {$book['date']} (booked by: {$book['booked_by']})<br>";
            }
        } else {
            echo "&nbsp;&nbsp;No booking dates found";
        }
        echo "</p>";
    }
    echo "</div>";
    
    // 5. Test helper function secara manual
    echo "<div class='result warning'><h3>5. Manual Helper Function Test</h3>";
    foreach ($items as $item) {
        echo "<p><strong>Testing Product {$item['id_produk']}:</strong><br>";
        
        try {
            $result = removeBookingDatesIfBothConfirmed(
                $conn,
                $transactionId,
                $item['id_produk'],
                $item['provider_id']
            );
            
            echo "&nbsp;&nbsp;Result: " . json_encode($result, JSON_PRETTY_PRINT) . "<br>";
            
        } catch (Exception $e) {
            echo "&nbsp;&nbsp;<span style='color: red;'>Error: " . $e->getMessage() . "</span><br>";
        }
        echo "</p>";
    }
    echo "</div>";
    
} else {
    // Form untuk input transaction ID
    echo "<form method='GET'>";
    echo "<label>Transaction ID to test:</label><br>";
    echo "<input type='text' name='test_transaction' placeholder='Enter transaction ID'>";
    echo "<input type='submit' value='Test'>";
    echo "</form>";
    
    // Tampilkan recent transactions
    echo "<h3>Recent Transactions:</h3>";
    $recentQuery = "SELECT DISTINCT t.id_transaksi, t.tanggal_transaksi, t.id_user,
                           COUNT(ti.id) as item_count,
                           GROUP_CONCAT(DISTINCT ti.status_item) as statuses
                    FROM transaksi t
                    INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
                    GROUP BY t.id_transaksi
                    ORDER BY t.tanggal_transaksi DESC
                    LIMIT 10";
    
    $result = $conn->query($recentQuery);
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr><th>Transaction ID</th><th>Date</th><th>User ID</th><th>Items</th><th>Statuses</th><th>Action</th></tr>";
    
    while ($row = $result->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['tanggal_transaksi']}</td>";
        echo "<td>{$row['id_user']}</td>";
        echo "<td>{$row['item_count']}</td>";
        echo "<td>{$row['statuses']}</td>";
        echo "<td><a href='?test_transaction={$row['id_transaksi']}'>Test</a></td>";
        echo "</tr>";
    }
    echo "</table>";
}
?>

</body>
</html>