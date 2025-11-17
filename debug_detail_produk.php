<?php

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

$conn = new mysqli($host, $user, $password, $database);

echo "<h2>Debug Detail Produk</h2>";

// 1. Cek ID transaksi yang ada di berbagai tabel
echo "<h3>1. ID Transaksi yang tersedia:</h3>";

echo "<h4>Dari tabel transaksi_items:</h4>";
$result1 = $conn->query("SELECT DISTINCT id_transaksi, COUNT(*) as item_count FROM transaksi_items GROUP BY id_transaksi LIMIT 5");
if ($result1 && $result1->num_rows > 0) {
    echo "<table border='1'><tr><th>ID Transaksi</th><th>Jumlah Item</th><th>Test Link</th></tr>";
    while ($row = $result1->fetch_assoc()) {
        $id = $row['id_transaksi'];
        echo "<tr>";
        echo "<td>{$id}</td>";
        echo "<td>{$row['item_count']}</td>";
        echo "<td><a href='get_detail_produk.php?id_transaksi={$id}' target='_blank'>Test API</a></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data di transaksi_items</p>";
}

echo "<h4>Dari tabel peminjaman:</h4>";
$result2 = $conn->query("SELECT DISTINCT id_transaksi, COUNT(*) as item_count FROM peminjaman GROUP BY id_transaksi LIMIT 5");
if ($result2 && $result2->num_rows > 0) {
    echo "<table border='1'><tr><th>ID Transaksi</th><th>Jumlah Item</th><th>Test Link</th></tr>";
    while ($row = $result2->fetch_assoc()) {
        $id = $row['id_transaksi'];
        echo "<tr>";
        echo "<td>{$id}</td>";
        echo "<td>{$row['item_count']}</td>";
        echo "<td><a href='get_detail_produk.php?id_transaksi={$id}' target='_blank'>Test API</a></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data di peminjaman</p>";
}

echo "<h4>Dari tabel pesanan:</h4>";
$result3 = $conn->query("SELECT DISTINCT id_transaksi, COUNT(*) as item_count FROM pesanan GROUP BY id_transaksi LIMIT 5");
if ($result3 && $result3->num_rows > 0) {
    echo "<table border='1'><tr><th>ID Transaksi</th><th>Jumlah Item</th><th>Test Link</th></tr>";
    while ($row = $result3->fetch_assoc()) {
        $id = $row['id_transaksi'];
        echo "<tr>";
        echo "<td>{$id}</td>";
        echo "<td>{$row['item_count']}</td>";
        echo "<td><a href='get_detail_produk.php?id_transaksi={$id}' target='_blank'>Test API</a></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data di pesanan</p>";
}

// 2. Sample data dari transaksi_items
echo "<h3>2. Sample Data transaksi_items:</h3>";
$sampleResult = $conn->query("SELECT ti.*, fc.judul_post, fc.foto_kostum FROM transaksi_items ti LEFT JOIN form_katalog fc ON ti.id_produk = fc.id LIMIT 3");
if ($sampleResult && $sampleResult->num_rows > 0) {
    echo "<table border='1'>";
    $firstRow = $sampleResult->fetch_assoc();
    echo "<tr>";
    foreach (array_keys($firstRow) as $column) {
        echo "<th>{$column}</th>";
    }
    echo "</tr>";
    
    $sampleResult->data_seek(0);
    while ($row = $sampleResult->fetch_assoc()) {
        echo "<tr>";
        foreach ($row as $value) {
            echo "<td>" . htmlspecialchars($value) . "</td>";
        }
        echo "</tr>";
    }
    echo "</table>";
}

$conn->close();

echo "<p><a href='peminjaman.php'>Kembali ke Peminjaman</a></p>";
?>