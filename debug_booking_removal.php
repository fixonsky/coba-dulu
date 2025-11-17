<?php
// File: debug_booking_removal.php - untuk testing penghapusan booking dates

header('Content-Type: text/html; charset=UTF-8');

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
    
    echo "<h2>🔍 Debug Booking Removal System</h2>";
    echo "<hr>";
    
    // 1. Cek struktur tabel unavailable_dates
    echo "<h3>1. Struktur Tabel unavailable_dates</h3>";
    $result = $conn->query("DESCRIBE unavailable_dates");
    if ($result) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            foreach ($row as $value) {
                echo "<td>$value</td>";
            }
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p style='color: red;'>❌ Tabel unavailable_dates tidak ditemukan!</p>";
    }
    
    // 2. Cek total booking dates
    echo "<h3>2. Total Booking Dates</h3>";
    $result = $conn->query("SELECT COUNT(*) as total FROM unavailable_dates");
    $total = $result->fetch_assoc()['total'];
    echo "<p>📊 Total booking dates: <strong>$total</strong></p>";
    
    // 3. Cek booking dates yang ada
    echo "<h3>3. Sample Booking Dates</h3>";
    $result = $conn->query("SELECT product_id, date, booked_by FROM unavailable_dates ORDER BY date DESC LIMIT 10");
    if ($result->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Product ID</th><th>Date</th><th>Booked By</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['product_id']}</td>";
            echo "<td>{$row['date']}</td>";
            echo "<td>{$row['booked_by']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<p>✅ Tidak ada booking dates</p>";
    }
    
    // 4. Cek riwayat pesanan
    echo "<h3>4. Riwayat Pesanan</h3>";
    $result = $conn->query("SELECT COUNT(*) as total FROM riwayat_pesanan");
    if ($result) {
        $total = $result->fetch_assoc()['total'];
        echo "<p>📋 Total riwayat pesanan: <strong>$total</strong></p>";
    }
    
    // 5. Cek status transaksi_items
    echo "<h3>5. Status Transaksi Items</h3>";
    $result = $conn->query("SELECT status_item, COUNT(*) as count FROM transaksi_items GROUP BY status_item");
    if ($result && $result->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>Status</th><th>Count</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['status_item']}</td>";
            echo "<td>{$row['count']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    // 6. Simulasi pengecekan konfirmasi
    echo "<h3>6. Simulasi Pengecekan Konfirmasi</h3>";
    echo "<form method='POST'>";
    echo "<p>Transaction ID: <input type='text' name='transaction_id' placeholder='ABC123' /></p>";
    echo "<p>Product ID: <input type='number' name='product_id' placeholder='1' /></p>";
    echo "<p>Provider ID: <input type='number' name='provider_id' placeholder='1' /></p>";
    echo "<p><button type='submit' name='test'>Test Pengecekan</button></p>";
    echo "</form>";
    
    if (isset($_POST['test'])) {
        $transaction_id = $_POST['transaction_id'];
        $product_id = $_POST['product_id'];
        $provider_id = $_POST['provider_id'];
        
        echo "<h4>Hasil Pengecekan:</h4>";
        
        // Test helper function
        require_once 'remove_booking_dates_helper.php';
        $result = removeBookingDatesIfBothConfirmed($conn, $transaction_id, $product_id, $provider_id);
        
        echo "<pre>";
        print_r($result);
        echo "</pre>";
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>