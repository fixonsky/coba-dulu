<?php
// File: debug_booking_data.php
// File debugging lengkap untuk melihat semua data

require_once 'koneksi.php';

echo "<h1>🔍 COMPLETE BOOKING DEBUG ANALYSIS</h1>";
echo "<style>
    table { border-collapse: collapse; width: 100%; margin: 10px 0; }
    th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
    th { background-color: #f2f2f2; }
    .highlight-red { background-color: #ffeeee; }
    .highlight-green { background-color: #eeffee; }
    .highlight-yellow { background-color: #ffffee; }
    .section { margin: 20px 0; padding: 10px; border: 1px solid #ccc; }
</style>";

// 1. CEK SEMUA DATA RIWAYAT PESANAN
echo "<div class='section'>";
echo "<h2>1. 📊 SEMUA DATA RIWAYAT PESANAN (Provider sudah konfirmasi dikembalikan)</h2>";
$query1 = "SELECT id_riwayat, id_transaksi, id_produk, id_penyedia, nama_kostum, tanggal_mulai, tanggal_selesai, 
           DATE(tanggal_pengembalian) as tgl_kembali, TIME(tanggal_pengembalian) as jam_kembali 
           FROM riwayat_pesanan 
           ORDER BY tanggal_pengembalian DESC";
$result1 = $conn->query($query1);

if ($result1 && $result1->num_rows > 0) {
    echo "<p><strong>Total: {$result1->num_rows} records</strong></p>";
    echo "<table>";
    echo "<tr><th>ID</th><th>Transaksi</th><th>Produk ID</th><th>Penyedia</th><th>Kostum</th><th>Tanggal Mulai</th><th>Tanggal Selesai</th><th>Tgl Return</th><th>Jam Return</th></tr>";
    while ($row = $result1->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_riwayat']}</td>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['id_penyedia']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['tanggal_mulai']}</td>";
        echo "<td>{$row['tanggal_selesai']}</td>";
        echo "<td>{$row['tgl_kembali']}</td>";
        echo "<td>{$row['jam_kembali']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p class='highlight-red'>❌ TIDAK ADA DATA RIWAYAT PESANAN!</p>";
}
echo "</div>";

// 2. CEK SEMUA STATUS TRANSAKSI ITEMS  
echo "<div class='section'>";
echo "<h2>2. 📋 SEMUA STATUS TRANSAKSI ITEMS (Penyewa konfirmasi)</h2>";
$query2 = "SELECT ti.id_transaksi, ti.id_produk, ti.status_item, fc.judul_post, fc.id_user as penyedia_id,
           t.nama_lengkap as nama_penyewa
           FROM transaksi_items ti 
           INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
           INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
           WHERE ti.status_item IN ('costume_received', 'costume_returned', 'completed')
           ORDER BY ti.id_transaksi DESC";
$result2 = $conn->query($query2);

if ($result2 && $result2->num_rows > 0) {
    echo "<p><strong>Total: {$result2->num_rows} records</strong></p>";
    echo "<table>";
    echo "<tr><th>Transaksi</th><th>Produk ID</th><th>Status</th><th>Kostum</th><th>Penyedia ID</th><th>Penyewa</th></tr>";
    while ($row = $result2->fetch_assoc()) {
        $statusColor = '';
        if ($row['status_item'] == 'costume_returned') $statusColor = 'highlight-yellow';
        if ($row['status_item'] == 'completed') $statusColor = 'highlight-green';
        
        echo "<tr class='{$statusColor}'>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td><strong>{$row['status_item']}</strong></td>";
        echo "<td>{$row['judul_post']}</td>";
        echo "<td>{$row['penyedia_id']}</td>";
        echo "<td>{$row['nama_penyewa']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p class='highlight-red'>❌ TIDAK ADA TRANSAKSI ITEMS DENGAN STATUS RETURN!</p>";
}
echo "</div>";

// 3. CEK SEMUA UNAVAILABLE DATES
echo "<div class='section'>";
echo "<h2>3. 🗓️ SEMUA UNAVAILABLE DATES (Yang masih aktif di database)</h2>";
$query3 = "SELECT ud.id, ud.product_id, ud.date, ud.booked_by, fc.judul_post, fc.id_user as penyedia_id
           FROM unavailable_dates ud 
           INNER JOIN form_katalog fc ON ud.product_id = fc.id 
           ORDER BY ud.product_id, ud.date DESC";
$result3 = $conn->query($query3);

if ($result3 && $result3->num_rows > 0) {
    echo "<p><strong>Total: {$result3->num_rows} tanggal booking masih aktif</strong></p>";
    echo "<table>";
    echo "<tr><th>ID</th><th>Produk ID</th><th>Tanggal</th><th>Booker</th><th>Kostum</th><th>Penyedia ID</th></tr>";
    while ($row = $result3->fetch_assoc()) {
        echo "<tr class='highlight-red'>";
        echo "<td>{$row['id']}</td>";
        echo "<td>{$row['product_id']}</td>";
        echo "<td>{$row['date']}</td>";
        echo "<td>{$row['booked_by']}</td>";
        echo "<td>{$row['judul_post']}</td>";
        echo "<td>{$row['penyedia_id']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p class='highlight-green'>✅ TIDAK ADA BOOKING DATES AKTIF</p>";
}
echo "</div>";

// 4. CROSS CHECK - GABUNGAN DATA YANG HARUS DIBERSIHKAN
echo "<div class='section'>";
echo "<h2>4. 🎯 CROSS CHECK: Data yang SEHARUSNYA dibersihkan</h2>";
$query4 = "SELECT 
    rp.id_transaksi,
    rp.id_produk,
    rp.id_penyedia,
    rp.nama_kostum,
    rp.tanggal_mulai,
    rp.tanggal_selesai,
    DATE(rp.tanggal_pengembalian) as provider_return_date,
    ti.status_item as renter_status,
    COUNT(ud.id) as booking_count,
    GROUP_CONCAT(ud.date ORDER BY ud.date) as booking_dates
FROM riwayat_pesanan rp
LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
LEFT JOIN form_katalog fc ON (fc.id = rp.id_produk AND fc.id_user = rp.id_penyedia)
LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
GROUP BY rp.id_transaksi, rp.id_produk, rp.id_penyedia
ORDER BY rp.tanggal_pengembalian DESC";

$result4 = $conn->query($query4);

if ($result4 && $result4->num_rows > 0) {
    echo "<p><strong>Total: {$result4->num_rows} pesanan yang sudah selesai</strong></p>";
    echo "<table>";
    echo "<tr><th>Transaksi</th><th>Produk</th><th>Kostum</th><th>Range Booking</th><th>Provider Return</th><th>Renter Status</th><th>Booking Count</th><th>🚨 NEED CLEANUP</th><th>Booking Dates</th></tr>";
    
    $foundProblems = false;
    while ($row = $result4->fetch_assoc()) {
        $needsCleanup = false;
        $status = "✅ CLEAN";
        $rowColor = "highlight-green";
        
        if ($row['booking_count'] > 0) {
            if ($row['renter_status'] == 'costume_returned') {
                $needsCleanup = true;
                $status = "🚨 YES - BOTH CONFIRMED";
                $rowColor = "highlight-red";
                $foundProblems = true;
            } else {
                $status = "⏳ WAITING RENTER (" . $row['renter_status'] . ")";
                $rowColor = "highlight-yellow";
            }
        }
        
        echo "<tr class='{$rowColor}'>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['tanggal_mulai']} to {$row['tanggal_selesai']}</td>";
        echo "<td>{$row['provider_return_date']}</td>";
        echo "<td><strong>{$row['renter_status']}</strong></td>";
        echo "<td><strong>{$row['booking_count']}</strong></td>";
        echo "<td><strong>{$status}</strong></td>";
        echo "<td style='font-size: 11px;'>{$row['booking_dates']}</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    if ($foundProblems) {
        echo "<p class='highlight-red'><strong>🚨 MASALAH DITEMUKAN! Ada booking yang perlu dibersihkan tapi tidak terdeteksi oleh script cleanup.</strong></p>";
    } else {
        echo "<p class='highlight-green'><strong>✅ Tidak ada masalah. Semua data sudah bersih atau masih menunggu konfirmasi.</strong></p>";
    }
} else {
    echo "<p>Tidak ada data untuk di-cross check</p>";
}
echo "</div>";

// 5. TEST CLEANUP QUERY LANGSUNG
echo "<div class='section'>";
echo "<h2>5. 🔧 TEST CLEANUP QUERY</h2>";
echo "<button onclick='testDirectCleanup()'>🧹 Test Direct Cleanup</button>";
echo "<button onclick='testAPICleanup()'>🔗 Test API Cleanup</button>";
echo "<div id='cleanup-result'></div>";
echo "</div>";

echo "<script>
function testDirectCleanup() {
    fetch('debug_manual_cleanup.php', {
        method: 'POST'
    })
    .then(response => response.text())
    .then(data => {
        document.getElementById('cleanup-result').innerHTML = '<h4>Direct Cleanup Result:</h4><div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px; white-space: pre-wrap;\">' + data + '</div>';
    })
    .catch(error => {
        document.getElementById('cleanup-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
    });
}

function testAPICleanup() {
    fetch('booking_cleanup_api.php', {
        method: 'POST'
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('cleanup-result').innerHTML = '<h4>API Cleanup Result:</h4><div style=\"background: #f0f0f0; padding: 10px; border-radius: 5px;\"><pre>' + JSON.stringify(data, null, 2) + '</pre></div>';
        if (data.success && data.cleaned_count > 0) {
            setTimeout(() => { location.reload(); }, 3000);
        }
    })
    .catch(error => {
        document.getElementById('cleanup-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
    });
}
</script>";
?>