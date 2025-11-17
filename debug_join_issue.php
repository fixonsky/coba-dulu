<?php
// File: debug_join_issue.php
// Debugging masalah JOIN antara riwayat_pesanan dan transaksi_items

require_once 'koneksi.php';

echo "<h1>🔍 JOIN ISSUE DEBUGGING</h1>";
echo "<style>
    table { border-collapse: collapse; width: 100%; margin: 10px 0; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background-color: #f2f2f2; }
    .highlight-red { background-color: #ffeeee; }
    .highlight-green { background-color: #eeffee; }
    .highlight-yellow { background-color: #ffffee; }
    .section { margin: 20px 0; padding: 10px; border: 1px solid #ccc; }
</style>";

// 1. CEK DATA RIWAYAT PESANAN DETAIL
echo "<div class='section'>";
echo "<h2>1. 📊 DETAIL RIWAYAT PESANAN</h2>";
$query1 = "SELECT id_riwayat, id_transaksi, id_produk, id_penyedia, nama_kostum, 
           tanggal_mulai, tanggal_selesai, tanggal_pengembalian
           FROM riwayat_pesanan 
           ORDER BY id_riwayat DESC";
$result1 = $conn->query($query1);

if ($result1 && $result1->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>ID Riwayat</th><th>ID Transaksi</th><th>ID Produk</th><th>ID Penyedia</th><th>Kostum</th><th>Tanggal Mulai</th><th>Tanggal Selesai</th><th>Tanggal Return</th></tr>";
    while ($row = $result1->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_riwayat']}</td>";
        echo "<td><strong>{$row['id_transaksi']}</strong></td>";
        echo "<td><strong>{$row['id_produk']}</strong></td>";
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
echo "</div>";

// 2. CEK DATA TRANSAKSI ITEMS DETAIL
echo "<div class='section'>";
echo "<h2>2. 📋 DETAIL TRANSAKSI ITEMS</h2>";
$query2 = "SELECT ti.id_item, ti.id_transaksi, ti.id_produk, ti.status_item, 
           fc.judul_post, fc.id_user as penyedia_id
           FROM transaksi_items ti 
           INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
           WHERE ti.status_item IN ('costume_received', 'costume_returned', 'completed')
           ORDER BY ti.id_transaksi DESC";
$result2 = $conn->query($query2);

if ($result2 && $result2->num_rows > 0) {
    echo "<table>";
    echo "<tr><th>ID Item</th><th>ID Transaksi</th><th>ID Produk</th><th>Status</th><th>Kostum</th><th>Penyedia ID</th></tr>";
    while ($row = $result2->fetch_assoc()) {
        $statusColor = '';
        if ($row['status_item'] == 'costume_returned') $statusColor = 'highlight-yellow';
        if ($row['status_item'] == 'completed') $statusColor = 'highlight-green';
        
        echo "<tr class='{$statusColor}'>";
        echo "<td>{$row['id_item']}</td>";
        echo "<td><strong>{$row['id_transaksi']}</strong></td>";
        echo "<td><strong>{$row['id_produk']}</strong></td>";
        echo "<td><strong>{$row['status_item']}</strong></td>";
        echo "<td>{$row['judul_post']}</td>";
        echo "<td>{$row['penyedia_id']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>Tidak ada data transaksi items</p>";
}
echo "</div>";

// 3. CEK TIPE DATA DAN FORMAT
echo "<div class='section'>";
echo "<h2>3. 🔍 CEK TIPE DATA DAN FORMAT</h2>";

// Cek struktur tabel riwayat_pesanan
echo "<h3>Struktur riwayat_pesanan:</h3>";
$descRiwayat = $conn->query("DESCRIBE riwayat_pesanan");
echo "<table>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
while ($row = $descRiwayat->fetch_assoc()) {
    echo "<tr>";
    echo "<td>{$row['Field']}</td>";
    echo "<td>{$row['Type']}</td>";
    echo "<td>{$row['Null']}</td>";
    echo "<td>{$row['Key']}</td>";
    echo "<td>{$row['Default']}</td>";
    echo "<td>{$row['Extra']}</td>";
    echo "</tr>";
}
echo "</table>";

// Cek struktur tabel transaksi_items
echo "<h3>Struktur transaksi_items:</h3>";
$descTransaksi = $conn->query("DESCRIBE transaksi_items");
echo "<table>";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
while ($row = $descTransaksi->fetch_assoc()) {
    echo "<tr>";
    echo "<td>{$row['Field']}</td>";
    echo "<td>{$row['Type']}</td>";
    echo "<td>{$row['Null']}</td>";
    echo "<td>{$row['Key']}</td>";
    echo "<td>{$row['Default']}</td>";
    echo "<td>{$row['Extra']}</td>";
    echo "</tr>";
}
echo "</table>";
echo "</div>";

// 4. MANUAL MATCH CHECK
echo "<div class='section'>";
echo "<h2>4. 🎯 MANUAL MATCH CHECK</h2>";
echo "<p>Cek apakah ada kombinasi id_transaksi + id_produk yang sama di kedua tabel:</p>";

// Ambil sample dari riwayat_pesanan
$sampleRiwayat = $conn->query("SELECT id_transaksi, id_produk FROM riwayat_pesanan LIMIT 3");
echo "<h3>Sample riwayat_pesanan:</h3>";
if ($sampleRiwayat && $sampleRiwayat->num_rows > 0) {
    while ($row = $sampleRiwayat->fetch_assoc()) {
        $idTransaksi = $row['id_transaksi'];
        $idProduk = $row['id_produk'];
        
        echo "<p><strong>Checking:</strong> Transaksi = '{$idTransaksi}', Produk = '{$idProduk}'</p>";
        
        // Cek apakah ada di transaksi_items
        $checkTransaksiItems = $conn->query("SELECT status_item FROM transaksi_items WHERE id_transaksi = '{$idTransaksi}' AND id_produk = '{$idProduk}'");
        
        if ($checkTransaksiItems && $checkTransaksiItems->num_rows > 0) {
            $statusRow = $checkTransaksiItems->fetch_assoc();
            echo "<p class='highlight-green'>✅ FOUND in transaksi_items dengan status: {$statusRow['status_item']}</p>";
        } else {
            echo "<p class='highlight-red'>❌ NOT FOUND in transaksi_items</p>";
            
            // Cek apakah id_transaksi ada tapi id_produk beda
            $checkTransaksiOnly = $conn->query("SELECT id_produk, status_item FROM transaksi_items WHERE id_transaksi = '{$idTransaksi}'");
            if ($checkTransaksiOnly && $checkTransaksiOnly->num_rows > 0) {
                echo "<p class='highlight-yellow'>⚠️ Transaksi '{$idTransaksi}' ada di transaksi_items tapi dengan produk yang berbeda:</p>";
                echo "<ul>";
                while ($prodRow = $checkTransaksiOnly->fetch_assoc()) {
                    echo "<li>Produk: {$prodRow['id_produk']}, Status: {$prodRow['status_item']}</li>";
                }
                echo "</ul>";
            } else {
                echo "<p class='highlight-red'>❌ Transaksi '{$idTransaksi}' sama sekali tidak ada di transaksi_items</p>";
            }
        }
        echo "<hr>";
    }
}
echo "</div>";

// 5. SOLUSI MANUAL
echo "<div class='section'>";
echo "<h2>5. 🔧 SOLUSI MANUAL</h2>";
echo "<p>Berdasarkan analisis di atas, mari coba solusi manual untuk membersihkan booking dates:</p>";

echo "<button onclick='manualCleanupAll()'>🧹 Manual Cleanup ALL Booking Dates</button>";
echo "<button onclick='manualCleanupSpecific()'>🎯 Manual Cleanup Specific Product</button>";
echo "<div id='manual-result'></div>";

echo "<script>
function manualCleanupAll() {
    if (confirm('Yakin ingin menghapus SEMUA booking dates yang ada? Ini akan menghapus semua tanggal booking aktif.')) {
        fetch('manual_cleanup_all.php', {
            method: 'POST'
        })
        .then(response => response.text())
        .then(data => {
            document.getElementById('manual-result').innerHTML = '<h4>Manual Cleanup All Result:</h4><div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px; white-space: pre-wrap;\">' + data + '</div>';
        })
        .catch(error => {
            document.getElementById('manual-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
        });
    }
}

function manualCleanupSpecific() {
    const productId = prompt('Masukkan Product ID yang ingin dibersihkan booking dates-nya:');
    if (productId) {
        fetch('manual_cleanup_specific.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'product_id=' + productId
        })
        .then(response => response.text())
        .then(data => {
            document.getElementById('manual-result').innerHTML = '<h4>Manual Cleanup Specific Result:</h4><div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px; white-space: pre-wrap;\">' + data + '</div>';
        })
        .catch(error => {
            document.getElementById('manual-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
        });
    }
}
</script>";
echo "</div>";
?>