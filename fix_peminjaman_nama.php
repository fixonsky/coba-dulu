<?php

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    echo "<h2>Memperbaiki Nama Penyewa di Tabel Peminjaman</h2>";
    
    // 1. Cek data peminjaman dengan nama_penyewa = '0'
    echo "<h3>1. Data peminjaman dengan nama_penyewa = '0':</h3>";
    $checkQuery = "SELECT pm.*, ps.nama_penyewa as pesanan_nama, t.nama_lengkap as transaksi_nama
                   FROM peminjaman pm
                   LEFT JOIN pesanan ps ON pm.id_pesanan = ps.id_pesanan 
                   LEFT JOIN transaksi t ON pm.id_transaksi = t.id_transaksi 
                   WHERE pm.nama_penyewa = '0' OR pm.nama_penyewa = '' OR pm.nama_penyewa IS NULL";
    $result = $conn->query($checkQuery);
    
    if ($result && $result->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>ID Peminjaman</th><th>ID Transaksi</th><th>Nama Saat Ini</th><th>Nama di Pesanan</th><th>Nama di Transaksi</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_peminjaman'] . "</td>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_penyewa']) . "</td>";
            echo "<td>" . htmlspecialchars($row['pesanan_nama']) . "</td>";
            echo "<td>" . htmlspecialchars($row['transaksi_nama']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // 2. Perbaiki dari tabel pesanan terlebih dahulu
        echo "<h3>2. Memperbaiki dari tabel pesanan...</h3>";
        $updateFromPesanan = "UPDATE peminjaman pm 
                              JOIN pesanan ps ON pm.id_pesanan = ps.id_pesanan 
                              SET pm.nama_penyewa = ps.nama_penyewa 
                              WHERE (pm.nama_penyewa = '0' OR pm.nama_penyewa = '' OR pm.nama_penyewa IS NULL)
                              AND ps.nama_penyewa IS NOT NULL 
                              AND ps.nama_penyewa != '' 
                              AND ps.nama_penyewa != '0'";
        
        if ($conn->query($updateFromPesanan)) {
            $affectedRows1 = $conn->affected_rows;
            echo "<p style='color: green;'>✓ Berhasil memperbaiki {$affectedRows1} data dari tabel pesanan</p>";
        } else {
            echo "<p style='color: red;'>✗ Error update dari pesanan: " . $conn->error . "</p>";
        }
        
        // 3. Perbaiki dari tabel transaksi untuk yang masih belum terisi
        echo "<h3>3. Memperbaiki dari tabel transaksi...</h3>";
        $updateFromTransaksi = "UPDATE peminjaman pm 
                                JOIN transaksi t ON pm.id_transaksi = t.id_transaksi 
                                SET pm.nama_penyewa = t.nama_lengkap 
                                WHERE (pm.nama_penyewa = '0' OR pm.nama_penyewa = '' OR pm.nama_penyewa IS NULL)
                                AND t.nama_lengkap IS NOT NULL 
                                AND t.nama_lengkap != '' 
                                AND t.nama_lengkap != '0'";
        
        if ($conn->query($updateFromTransaksi)) {
            $affectedRows2 = $conn->affected_rows;
            echo "<p style='color: green;'>✓ Berhasil memperbaiki {$affectedRows2} data dari tabel transaksi</p>";
        } else {
            echo "<p style='color: red;'>✗ Error update dari transaksi: " . $conn->error . "</p>";
        }
        
    } else {
        echo "<p style='color: green;'>✓ Tidak ada data peminjaman dengan nama_penyewa = '0'</p>";
    }
    
    // 4. Cek hasil perbaikan
    echo "<h3>4. Hasil setelah perbaikan:</h3>";
    $checkAfterQuery = "SELECT COUNT(*) as total_ok FROM peminjaman WHERE nama_penyewa != '0' AND nama_penyewa != '' AND nama_penyewa IS NOT NULL";
    $resultAfter = $conn->query($checkAfterQuery);
    $totalOk = $resultAfter->fetch_assoc()['total_ok'];
    
    $checkBadQuery = "SELECT COUNT(*) as total_bad FROM peminjaman WHERE nama_penyewa = '0' OR nama_penyewa = '' OR nama_penyewa IS NULL";
    $resultBad = $conn->query($checkBadQuery);
    $totalBad = $resultBad->fetch_assoc()['total_bad'];
    
    echo "<p><strong>Data peminjaman dengan nama valid:</strong> {$totalOk}</p>";
    echo "<p><strong>Data peminjaman dengan nama tidak valid:</strong> {$totalBad}</p>";
    
    // 5. Tampilkan sample data yang sudah diperbaiki
    echo "<h3>5. Sample data yang sudah diperbaiki:</h3>";
    $sampleQuery = "SELECT id_peminjaman, id_transaksi, nama_penyewa, nama_kostum FROM peminjaman LIMIT 5";
    $sampleResult = $conn->query($sampleQuery);
    
    if ($sampleResult && $sampleResult->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>ID Peminjaman</th><th>ID Transaksi</th><th>Nama Penyewa</th><th>Nama Kostum</th></tr>";
        
        while ($row = $sampleResult->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_peminjaman'] . "</td>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_penyewa']) . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_kostum']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    echo "<p><a href='peminjaman.php' target='_blank'>Cek Halaman Peminjaman</a></p>";
    
    $conn->close();
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>