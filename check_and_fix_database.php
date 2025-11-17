<?php
// File: check_and_fix_database.php
// Script untuk memeriksa dan memperbaiki struktur database

require_once 'koneksi.php';

echo "<h1>🔧 DATABASE STRUCTURE CHECK & FIX</h1>";
echo "<style>
    .section { margin: 20px 0; padding: 15px; border: 1px solid #ddd; border-radius: 5px; }
    .success { background-color: #d4edda; border-color: #c3e6cb; color: #155724; }
    .warning { background-color: #fff3cd; border-color: #ffeaa7; color: #856404; }
    .error { background-color: #f8d7da; border-color: #f5c6cb; color: #721c24; }
    .info { background-color: #d1ecf1; border-color: #bee5eb; color: #0c5460; }
    pre { background: #f8f9fa; padding: 10px; border-radius: 3px; overflow-x: auto; }
</style>";

echo "<div class='section info'>";
echo "<h2>🗄️ MEMERIKSA STRUKTUR DATABASE</h2>";

// 1. Cek kolom status_item di transaksi_items
echo "<h3>1. Memeriksa kolom status_item di tabel transaksi_items</h3>";
$checkColumn = $conn->query("DESCRIBE transaksi_items");
$hasStatusItem = false;

echo "<pre>";
echo "Kolom yang ada di tabel transaksi_items:\n";
while ($row = $checkColumn->fetch_assoc()) {
    echo "- {$row['Field']} ({$row['Type']})\n";
    if ($row['Field'] == 'status_item') {
        $hasStatusItem = true;
    }
}
echo "</pre>";

if (!$hasStatusItem) {
    echo "<div class='warning'>";
    echo "<h4>⚠️ KOLOM status_item TIDAK DITEMUKAN</h4>";
    echo "<p>Menambahkan kolom status_item ke tabel transaksi_items...</p>";
    
    $addColumn = "ALTER TABLE transaksi_items ADD COLUMN status_item VARCHAR(50) DEFAULT 'pending' AFTER tanggal_peminjaman";
    
    if ($conn->query($addColumn)) {
        echo "<p class='success'>✅ Kolom status_item berhasil ditambahkan!</p>";
        $hasStatusItem = true;
    } else {
        echo "<p class='error'>❌ Gagal menambahkan kolom: " . $conn->error . "</p>";
    }
    echo "</div>";
} else {
    echo "<div class='success'>";
    echo "<h4>✅ KOLOM status_item SUDAH ADA</h4>";
    echo "</div>";
}

echo "</div>";

// 2. Cek data yang ada
echo "<div class='section info'>";
echo "<h2>📊 MEMERIKSA DATA YANG ADA</h2>";

// Cek riwayat_pesanan
$riwayatCount = $conn->query("SELECT COUNT(*) as total FROM riwayat_pesanan")->fetch_assoc()['total'];
echo "<p>📋 Total riwayat_pesanan: <strong>{$riwayatCount}</strong></p>";

// Cek transaksi_items
$itemsCount = $conn->query("SELECT COUNT(*) as total FROM transaksi_items")->fetch_assoc()['total'];
echo "<p>🛒 Total transaksi_items: <strong>{$itemsCount}</strong></p>";

if ($hasStatusItem) {
    // Cek status_item yang ada
    $statusQuery = "SELECT status_item, COUNT(*) as count FROM transaksi_items WHERE status_item IS NOT NULL GROUP BY status_item";
    $statusResult = $conn->query($statusQuery);
    
    echo "<p>📈 Status item yang ada:</p>";
    echo "<pre>";
    if ($statusResult && $statusResult->num_rows > 0) {
        while ($row = $statusResult->fetch_assoc()) {
            echo "- {$row['status_item']}: {$row['count']} items\n";
        }
    } else {
        echo "- Belum ada status item yang diset\n";
    }
    echo "</pre>";
}

// Cek unavailable_dates
$unavailableCount = $conn->query("SELECT COUNT(*) as total FROM unavailable_dates")->fetch_assoc()['total'];
echo "<p>📅 Total unavailable_dates: <strong>{$unavailableCount}</strong></p>";

echo "</div>";

// 3. Test JOIN query
echo "<div class='section info'>";
echo "<h2>🔍 TEST JOIN QUERY</h2>";

if ($hasStatusItem) {
    $testQuery = "SELECT 
        rp.id_transaksi,
        rp.id_produk,
        rp.nama_kostum,
        rp.tanggal_mulai,
        rp.tanggal_selesai,
        rp.tanggal_pengembalian,
        ti.status_item,
        COUNT(ud.id) as booking_count
    FROM riwayat_pesanan rp
    LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
    LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk 
                                       AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
    GROUP BY rp.id_transaksi, rp.id_produk
    LIMIT 5";
    
    $testResult = $conn->query($testQuery);
    
    echo "<p>Sample JOIN results (first 5 rows):</p>";
    echo "<pre>";
    if ($testResult && $testResult->num_rows > 0) {
        while ($row = $testResult->fetch_assoc()) {
            echo "Transaksi: {$row['id_transaksi']}, Produk: {$row['id_produk']}, Status: " . ($row['status_item'] ?? 'NULL') . ", Booking Count: {$row['booking_count']}\n";
        }
    } else {
        echo "Tidak ada data yang ditemukan dalam JOIN\n";
    }
    echo "</pre>";
    
    // Cek apakah ada data yang bisa di-cleanup
    $eligibleQuery2 = "SELECT 
        COUNT(DISTINCT CONCAT(rp.id_transaksi, '-', rp.id_produk)) as eligible
    FROM riwayat_pesanan rp
    LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
    LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk 
                                       AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
    WHERE ti.status_item = 'costume_returned'
    AND ud.id IS NOT NULL";
    
    $eligibleResult = $conn->query($eligibleQuery2);
    if ($eligibleResult) {
        $eligibleCount = $eligibleResult->fetch_assoc()['eligible'];
        echo "<p>🎯 Items eligible for cleanup: <strong>{$eligibleCount}</strong></p>";
        
        if ($eligibleCount == 0) {
            echo "<div class='warning'>";
            echo "<h4>⚠️ TIDAK ADA ITEM YANG ELIGIBLE</h4>";
            echo "<p>Kemungkinan penyebab:</p>";
            echo "<ul>";
            echo "<li>Belum ada item dengan status 'costume_returned'</li>";
            echo "<li>ID transaksi atau produk tidak match antara tabel</li>";
            echo "<li>Tidak ada booking dates yang perlu dibersihkan</li>";
            echo "</ul>";
            echo "</div>";
        }
    }
} else {
    echo "<p class='error'>❌ Tidak bisa melakukan test JOIN karena kolom status_item tidak ada</p>";
}

echo "</div>";

// 4. Solusi Manual
echo "<div class='section info'>";
echo "<h2>🛠️ SOLUSI MANUAL CLEANUP</h2>";
echo "<p>Jika sistem otomatis tidak bekerja, Anda bisa melakukan cleanup manual dengan langkah berikut:</p>";

echo "<h3>1. Set Status Items ke Completed</h3>";
echo "<p>Untuk items yang sudah selesai transaksinya:</p>";
echo "<pre>";
echo "UPDATE transaksi_items \n";
echo "SET status_item = 'completed' \n";
echo "WHERE id_transaksi IN (\n";
echo "    SELECT id_transaksi FROM riwayat_pesanan \n";
echo "    WHERE tanggal_pengembalian IS NOT NULL\n";
echo ");";
echo "</pre>";

echo "<h3>2. Cleanup Booking Dates untuk Transaksi Selesai</h3>";
echo "<p>Hapus booking dates untuk transaksi yang sudah selesai:</p>";
echo "<pre>";
echo "DELETE ud FROM unavailable_dates ud\n";
echo "INNER JOIN riwayat_pesanan rp ON (\n";
echo "    ud.product_id = rp.id_produk \n";
echo "    AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai\n";
echo ")\n";
echo "WHERE rp.tanggal_pengembalian IS NOT NULL;";
echo "</pre>";

echo "<p><a href='manual_cleanup_safe.php' style='background: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>🔧 Jalankan Manual Cleanup</a></p>";

echo "</div>";

$conn->close();
?>