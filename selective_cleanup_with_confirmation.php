<?php
// File: selective_cleanup_with_confirmation.php
// Cleanup dengan konfirmasi manual untuk setiap item

require_once 'koneksi.php';

echo "<h1>🎯 SELECTIVE CLEANUP - HANYA YANG SUDAH DIKEMBALIKAN</h1>";
echo "<style>
    table { border-collapse: collapse; width: 100%; margin: 10px 0; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background-color: #f2f2f2; }
    .highlight-red { background-color: #ffeeee; }
    .highlight-green { background-color: #eeffee; }
    .highlight-yellow { background-color: #ffffee; }
    .btn { padding: 5px 10px; margin: 2px; cursor: pointer; border: none; border-radius: 3px; }
    .btn-danger { background-color: #dc3545; color: white; }
    .btn-success { background-color: #28a745; color: white; }
    .section { margin: 20px 0; padding: 10px; border: 1px solid #ccc; }
</style>";

// Query untuk mendapatkan data yang eligible untuk cleanup
$query = "SELECT 
    rp.id_transaksi,
    rp.id_produk,
    rp.id_penyedia,
    rp.nama_kostum,
    rp.tanggal_mulai,
    rp.tanggal_selesai,
    DATE(rp.tanggal_pengembalian) as provider_return_date,
    COALESCE(ti.status_item, 'NOT_FOUND') as renter_status,
    COUNT(ud.id) as booking_count,
    GROUP_CONCAT(ud.date ORDER BY ud.date) as booking_dates
FROM riwayat_pesanan rp
LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
ORDER BY rp.tanggal_pengembalian DESC";

$result = $conn->query($query);

echo "<div class='section'>";
echo "<h2>📋 ELIGIBLE ITEMS FOR CLEANUP</h2>";

if ($result && $result->num_rows > 0) {
    echo "<p><strong>Data yang bisa di-cleanup berdasarkan kondisi kedua pihak sudah konfirmasi return:</strong></p>";
    echo "<table>";
    echo "<tr><th>Transaksi</th><th>Produk</th><th>Kostum</th><th>Provider Return</th><th>Renter Status</th><th>Booking Count</th><th>Status</th><th>Action</th></tr>";
    
    $eligibleCount = 0;
    while ($row = $result->fetch_assoc()) {
        $isEligible = ($row['renter_status'] == 'costume_returned' && $row['booking_count'] > 0);
        $rowColor = $isEligible ? 'highlight-yellow' : 'highlight-green';
        $status = $isEligible ? '🚨 READY TO CLEAN' : '✅ OK / WAITING';
        
        if ($isEligible) $eligibleCount++;
        
        echo "<tr class='{$rowColor}'>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['provider_return_date']}</td>";
        echo "<td><strong>{$row['renter_status']}</strong></td>";
        echo "<td><strong>{$row['booking_count']}</strong></td>";
        echo "<td><strong>{$status}</strong></td>";
        echo "<td>";
        
        if ($isEligible) {
            echo "<button class='btn btn-danger' onclick='cleanupItem(\"{$row['id_transaksi']}\", {$row['id_produk']}, \"{$row['tanggal_mulai']}\", \"{$row['tanggal_selesai']}\", \"{$row['nama_kostum']}\")'>🧹 Cleanup</button>";
        } else {
            echo "<span style='color: #6c757d;'>N/A</span>";
        }
        
        echo "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    echo "<p><strong>📊 Summary:</strong></p>";
    echo "<ul>";
    echo "<li>Total items: {$result->num_rows}</li>";
    echo "<li>Ready to clean: {$eligibleCount}</li>";
    echo "<li>No action needed: " . ($result->num_rows - $eligibleCount) . "</li>";
    echo "</ul>";
    
    if ($eligibleCount > 0) {
        echo "<button class='btn btn-success' onclick='cleanupAll()'>🧹 Cleanup All Eligible Items</button>";
    }
    
} else {
    echo "<p class='highlight-green'>✅ Tidak ada data yang perlu dibersihkan</p>";
}

echo "</div>";

echo "<div id='result'></div>";

echo "<script>
function cleanupItem(transaksi, produk, tanggalMulai, tanggalSelesai, namaKostum) {
    if (confirm('Yakin ingin cleanup booking dates untuk: ' + namaKostum + '?\\nRange: ' + tanggalMulai + ' to ' + tanggalSelesai)) {
        fetch('process_selective_cleanup.php', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded'},
            body: 'action=single&transaksi=' + encodeURIComponent(transaksi) + '&produk=' + produk + '&tanggal_mulai=' + tanggalMulai + '&tanggal_selesai=' + tanggalSelesai + '&nama_kostum=' + encodeURIComponent(namaKostum)
        })
        .then(response => response.text())
        .then(data => {
            document.getElementById('result').innerHTML = '<div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px; margin: 10px 0;\"><h4>Cleanup Result:</h4><pre>' + data + '</pre></div>';
            setTimeout(() => { location.reload(); }, 2000);
        })
        .catch(error => {
            document.getElementById('result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
        });
    }
}

function cleanupAll() {
    if (confirm('Yakin ingin cleanup SEMUA items yang eligible?\\nHanya items yang kedua pihak sudah konfirmasi yang akan dibersihkan.')) {
        fetch('smart_cleanup_returned_only.php', {
            method: 'POST'
        })
        .then(response => response.text())
        .then(data => {
            document.getElementById('result').innerHTML = '<div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px; margin: 10px 0;\"><h4>Cleanup All Result:</h4><pre>' + data + '</pre></div>';
            setTimeout(() => { location.reload(); }, 3000);
        })
        .catch(error => {
            document.getElementById('result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
        });
    }
}
</script>";
?>