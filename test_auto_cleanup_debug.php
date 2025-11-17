<?php
// File: test_auto_cleanup_debug.php
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "<h2>DEBUG AUTO CLEANUP SYSTEM</h2>";

// Input manual untuk testing
$test_transaction_id = "T00041"; // Ganti dengan ID transaksi yang Anda test
$test_product_id = 15; // Ganti dengan ID produk yang Anda test

echo "<h3>Test Data:</h3>";
echo "Transaction ID: $test_transaction_id<br>";
echo "Product ID: $test_product_id<br><br>";

echo "<h3>1. Cek data di riwayat_pesanan:</h3>";
$query1 = "SELECT * FROM riwayat_pesanan WHERE id_transaksi = '$test_transaction_id' AND id_produk = $test_product_id";
$result1 = $conn->query($query1);
if ($result1->num_rows > 0) {
    while ($row = $result1->fetch_assoc()) {
        echo "✅ Found in riwayat_pesanan: " . json_encode($row) . "<br>";
    }
} else {
    echo "❌ NOT found in riwayat_pesanan<br>";
}

echo "<h3>2. Cek status di transaksi_items:</h3>";
$query2 = "SELECT id_transaksi, id_produk, status_item FROM transaksi_items WHERE id_transaksi = '$test_transaction_id' AND id_produk = $test_product_id";
$result2 = $conn->query($query2);
if ($result2->num_rows > 0) {
    while ($row = $result2->fetch_assoc()) {
        echo "Status: " . $row['status_item'] . " ";
        if ($row['status_item'] === 'costume_returned') {
            echo "✅ Status OK untuk cleanup<br>";
        } else {
            echo "❌ Status belum 'costume_returned'<br>";
        }
    }
} else {
    echo "❌ NOT found in transaksi_items<br>";
}

echo "<h3>3. Cek booking dates di unavailable_dates:</h3>";
$query3 = "SELECT * FROM unavailable_dates WHERE product_id = $test_product_id";
$result3 = $conn->query($query3);
if ($result3->num_rows > 0) {
    echo "Found " . $result3->num_rows . " booking dates:<br>";
    while ($row = $result3->fetch_assoc()) {
        echo "Date: " . $row['date'] . " - Booked by: " . $row['booked_by'] . "<br>";
    }
} else {
    echo "❌ NO booking dates found<br>";
}

echo "<h3>4. Cek full join query:</h3>";
$query4 = "
SELECT 
    rp.id_transaksi,
    rp.id_produk,
    rp.tanggal_mulai,
    rp.tanggal_selesai,
    rp.tanggal_pengembalian,
    ti.status_item,
    COUNT(ud.id) as booking_count
FROM riwayat_pesanan rp
INNER JOIN transaksi_items ti ON (
    ti.id_transaksi = rp.id_transaksi 
    AND ti.id_produk = rp.id_produk
)
INNER JOIN unavailable_dates ud ON (
    ud.product_id = rp.id_produk 
    AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
)
WHERE rp.id_transaksi = '$test_transaction_id'
AND rp.id_produk = $test_product_id
AND rp.tanggal_pengembalian IS NOT NULL 
AND ti.status_item = 'costume_returned'
GROUP BY rp.id_transaksi, rp.id_produk";

echo "Query: <pre>$query4</pre>";

$result4 = $conn->query($query4);
if ($result4->num_rows > 0) {
    while ($row = $result4->fetch_assoc()) {
        echo "✅ ELIGIBLE FOR CLEANUP: " . json_encode($row) . "<br>";
        
        // Test manual cleanup
        echo "<h3>5. MANUAL CLEANUP TEST:</h3>";
        $deleteQuery = "DELETE FROM unavailable_dates WHERE product_id = ? AND date BETWEEN ? AND ?";
        $deleteStmt = $conn->prepare($deleteQuery);
        $deleteStmt->bind_param("iss", $row['id_produk'], $row['tanggal_mulai'], $row['tanggal_selesai']);
        
        if ($deleteStmt->execute()) {
            $deletedCount = $deleteStmt->affected_rows;
            echo "✅ SUCCESSFULLY DELETED $deletedCount booking dates!<br>";
            
            // Update status
            $updateQuery = "UPDATE transaksi_items SET status_item = 'completed' WHERE id_transaksi = ? AND id_produk = ?";
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("si", $row['id_transaksi'], $row['id_produk']);
            if ($updateStmt->execute()) {
                echo "✅ Status updated to 'completed'<br>";
            }
        } else {
            echo "❌ Failed to delete: " . $deleteStmt->error . "<br>";
        }
    }
} else {
    echo "❌ NOT ELIGIBLE for cleanup<br>";
}

$conn->close();
?>