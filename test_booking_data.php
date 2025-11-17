<?php
// File: test_booking_data.php
// File untuk debugging - melihat data booking yang ada

require_once 'koneksi.php';

echo "<h2>Debugging Booking Data</h2>";

// 1. Cek data riwayat_pesanan
echo "<h3>1. Data Riwayat Pesanan</h3>";
$query1 = "SELECT id_riwayat, id_transaksi, id_produk, id_penyedia, nama_kostum, tanggal_mulai, tanggal_selesai, tanggal_pengembalian FROM riwayat_pesanan ORDER BY tanggal_pengembalian DESC LIMIT 10";
$result1 = $conn->query($query1);
if ($result1 && $result1->num_rows > 0) {
    echo "<table border='1'><tr><th>ID</th><th>Transaksi</th><th>Produk ID</th><th>Penyedia ID</th><th>Kostum</th><th>Mulai</th><th>Selesai</th><th>Pengembalian</th></tr>";
    while ($row = $result1->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_riwayat']}</td>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['id_penyedia']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['tanggal_mulai']}</td>";
        echo "<td>{$row['tanggal_selesai']}</td>";
        echo "<td>{$row['tanggal_pengembalian']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data riwayat pesanan</p>";
}

// 2. Cek status transaksi_items
echo "<h3>2. Status Transaksi Items</h3>";
$query2 = "SELECT ti.id_transaksi, ti.id_produk, ti.status_item, fc.judul_post, fc.id_user as penyedia_id 
           FROM transaksi_items ti 
           INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
           WHERE ti.status_item IN ('costume_received', 'costume_returned', 'completed') 
           ORDER BY ti.id_transaksi DESC LIMIT 10";
$result2 = $conn->query($query2);
if ($result2 && $result2->num_rows > 0) {
    echo "<table border='1'><tr><th>Transaksi</th><th>Produk ID</th><th>Status</th><th>Kostum</th><th>Penyedia ID</th></tr>";
    while ($row = $result2->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td><strong>{$row['status_item']}</strong></td>";
        echo "<td>{$row['judul_post']}</td>";
        echo "<td>{$row['penyedia_id']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data transaksi items dengan status tersebut</p>";
}

// 3. Cek unavailable_dates
echo "<h3>3. Unavailable Dates (Booking yang masih aktif)</h3>";
$query3 = "SELECT ud.product_id, ud.date, ud.booked_by, fc.judul_post 
           FROM unavailable_dates ud 
           INNER JOIN form_katalog fc ON ud.product_id = fc.id 
           ORDER BY ud.product_id, ud.date LIMIT 20";
$result3 = $conn->query($query3);
if ($result3 && $result3->num_rows > 0) {
    echo "<table border='1'><tr><th>Produk ID</th><th>Tanggal</th><th>Booker</th><th>Kostum</th></tr>";
    while ($row = $result3->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['product_id']}</td>";
        echo "<td>{$row['date']}</td>";
        echo "<td>{$row['booked_by']}</td>";
        echo "<td>{$row['judul_post']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada booking dates aktif</p>";
}

// 4. Query untuk melihat data yang siap dibersihkan
echo "<h3>4. Data Yang Siap Dibersihkan</h3>";
$query4 = "SELECT DISTINCT 
                rp.id_transaksi,
                rp.id_produk,
                rp.id_penyedia,
                rp.tanggal_mulai,
                rp.tanggal_selesai,
                rp.nama_kostum,
                ti.status_item,
                COUNT(ud.id) as booking_count
            FROM riwayat_pesanan rp
            INNER JOIN transaksi_items ti ON (
                ti.id_transaksi = rp.id_transaksi 
                AND ti.id_produk = rp.id_produk
            )
            INNER JOIN form_katalog fc ON (
                fc.id = rp.id_produk 
                AND fc.id_user = rp.id_penyedia
            )
            LEFT JOIN unavailable_dates ud ON (
                ud.product_id = rp.id_produk 
                AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
            )
            WHERE ti.status_item = 'costume_returned'
            GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
            ORDER BY rp.tanggal_pengembalian DESC";

$result4 = $conn->query($query4);
if ($result4 && $result4->num_rows > 0) {
    echo "<table border='1'><tr><th>Transaksi</th><th>Produk</th><th>Kostum</th><th>Range Tanggal</th><th>Status Item</th><th>Booking Count</th><th>Action</th></tr>";
    while ($row = $result4->fetch_assoc()) {
        $canClean = $row['booking_count'] > 0 ? 'YES' : 'NO';
        $rowColor = $canClean === 'YES' ? 'background-color: #ffeeee;' : '';
        echo "<tr style='{$rowColor}'>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['tanggal_mulai']} to {$row['tanggal_selesai']}</td>";
        echo "<td><strong>{$row['status_item']}</strong></td>";
        echo "<td>{$row['booking_count']}</td>";
        echo "<td><strong>{$canClean}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data yang siap dibersihkan</p>";
}

echo "<hr>";
echo "<h3>Actions</h3>";
echo "<button onclick='testCleanup()'>Test Cleanup Process</button>";
echo "<div id='cleanup-result'></div>";

echo "<script>
function testCleanup() {
    fetch('booking_cleanup_api.php', {
        method: 'POST'
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('cleanup-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
    })
    .catch(error => {
        document.getElementById('cleanup-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
    });
}
</script>";
?>