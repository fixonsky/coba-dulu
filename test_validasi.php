<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\test_validasi.php

// Test sederhana untuk validasi
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    echo "<h3>Test Koneksi Database</h3>";
    echo "✅ Koneksi berhasil<br><br>";
    
    // Test query transaksi
    echo "<h3>Test Query Transaksi</h3>";
    $result = $conn->query("SELECT id_transaksi, nama_lengkap, status_validasi FROM transaksi LIMIT 5");
    
    if ($result && $result->num_rows > 0) {
        echo "<table border='1'>";
        echo "<tr><th>ID Transaksi</th><th>Nama</th><th>Status</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . $row['nama_lengkap'] . "</td>";
            echo "<td>" . $row['status_validasi'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ Tidak ada data transaksi";
    }
    
    echo "<br><br>";
    
    // Test query transaksi_items
    echo "<h3>Test Query Transaksi Items</h3>";
    $result = $conn->query("SELECT id_transaksi, id_produk, quantity FROM transaksi_items LIMIT 5");
    
    if ($result && $result->num_rows > 0) {
        echo "<table border='1'>";
        echo "<tr><th>ID Transaksi</th><th>ID Produk</th><th>Quantity</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . $row['id_produk'] . "</td>";
            echo "<td>" . $row['quantity'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ Tidak ada data transaksi items";
    }
    
    $conn->close();
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>