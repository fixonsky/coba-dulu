<?php
// File: test_cleanup_fixed.php
// Test script untuk menguji perbaikan auto cleanup

require_once 'complete_auto_cleanup_system.php';

// Test dengan transaction XBS141
$testTransactionId = 'XBS141';

echo "<h1>🔧 TEST CLEANUP SYSTEM - FIXED VERSION</h1>";
echo "<h2>Testing Transaction: {$testTransactionId}</h2>";

echo "<hr>";
echo "<h3>SEBELUM CLEANUP:</h3>";

// Cek data sebelum cleanup
echo "<h4>1. Data di riwayat_pesanan:</h4>";
$riwayatQuery = "SELECT * FROM riwayat_pesanan WHERE id_transaksi = ?";
$stmt = $conn->prepare($riwayatQuery);
$stmt->bind_param("s", $testTransactionId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID Transaksi</th><th>ID Produk</th><th>Nama Kostum</th><th>Tanggal Mulai</th><th>Tanggal Selesai</th><th>Tanggal Pengembalian</th></tr>";
    while ($row = $result->fetch_assoc()) {
        $returnStatus = !empty($row['tanggal_pengembalian']) ? '✅ CONFIRMED' : '❌ NOT CONFIRMED';
        echo "<tr>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['tanggal_mulai']}</td>";
        echo "<td>{$row['tanggal_selesai']}</td>";
        echo "<td>{$row['tanggal_pengembalian']} ({$returnStatus})</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>❌ Tidak ada data</p>";
}

echo "<h4>2. Status di transaksi_items:</h4>";
$itemsQuery = "SELECT * FROM transaksi_items WHERE id_transaksi = ?";
$stmt2 = $conn->prepare($itemsQuery);
$stmt2->bind_param("s", $testTransactionId);
$stmt2->execute();
$result2 = $stmt2->get_result();

if ($result2->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>ID Transaksi</th><th>ID Produk</th><th>Status Item</th></tr>";
    while ($row = $result2->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['id_transaksi']}</td>";
        echo "<td>{$row['id_produk']}</td>";
        echo "<td><strong>{$row['status_item']}</strong></td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>❌ Tidak ada data</p>";
}

echo "<h4>3. Booking dates di unavailable_dates:</h4>";
$bookingQuery = "
    SELECT ud.*, rp.nama_kostum 
    FROM unavailable_dates ud
    JOIN riwayat_pesanan rp ON (ud.product_id = rp.id_produk 
                               AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai
                               AND rp.id_transaksi = ?)
    ORDER BY ud.product_id, ud.date";
$stmt3 = $conn->prepare($bookingQuery);
$stmt3->bind_param("s", $testTransactionId);
$stmt3->execute();
$result3 = $stmt3->get_result();

if ($result3->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Product ID</th><th>Nama Kostum</th><th>Date</th></tr>";
    while ($row = $result3->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['product_id']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['date']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p>✅ Tidak ada booking dates (sudah bersih)</p>";
}

echo "<hr>";
echo "<h3>MENJALANKAN CLEANUP:</h3>";

// Jalankan cleanup
$cleanupResult = $autoCleanup->processAutoCleanup($testTransactionId, null, 'manual_test_fixed');

echo "<h4>Hasil Cleanup:</h4>";
echo "<pre>";
print_r($cleanupResult);
echo "</pre>";

echo "<hr>";
echo "<h3>SETELAH CLEANUP:</h3>";

// Cek booking dates setelah cleanup
echo "<h4>Booking dates setelah cleanup:</h4>";
$stmt3 = $conn->prepare($bookingQuery);
$stmt3->bind_param("s", $testTransactionId);
$stmt3->execute();
$result3 = $stmt3->get_result();

if ($result3->num_rows > 0) {
    echo "<table border='1' style='border-collapse: collapse;'>";
    echo "<tr style='background: #f0f0f0;'><th>Product ID</th><th>Nama Kostum</th><th>Date</th></tr>";
    while ($row = $result3->fetch_assoc()) {
        echo "<tr>";
        echo "<td>{$row['product_id']}</td>";
        echo "<td>{$row['nama_kostum']}</td>";
        echo "<td>{$row['date']}</td>";
        echo "</tr>";
    }
    echo "</table>";
} else {
    echo "<p style='color: green; font-weight: bold;'>✅ Tidak ada booking dates - CLEANUP BERHASIL!</p>";
}

echo "<hr>";
echo "<h3>RINGKASAN:</h3>";
if ($cleanupResult['success'] && $cleanupResult['total_cleaned'] > 0) {
    echo "<p style='color: green; font-weight: bold;'>✅ CLEANUP BERHASIL!</p>";
    echo "<p>Total booking dates yang dihapus: {$cleanupResult['total_cleaned']}</p>";
} else if ($cleanupResult['success'] && $cleanupResult['total_cleaned'] == 0) {
    echo "<p style='color: orange; font-weight: bold;'>⚠️ CLEANUP TIDAK MENEMUKAN ITEM YANG PERLU DIBERSIHKAN</p>";
    echo "<p>Kemungkinan: Item belum memenuhi kriteria atau sudah dibersihkan sebelumnya</p>";
} else {
    echo "<p style='color: red; font-weight: bold;'>❌ CLEANUP GAGAL</p>";
    echo "<p>Error: " . ($cleanupResult['error'] ?? 'Unknown error') . "</p>";
}
?>