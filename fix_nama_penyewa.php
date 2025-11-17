<?php

// Script untuk memperbaiki nama penyewa yang bernilai 0

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    echo "<h2>Memperbaiki Data Nama Penyewa</h2>";
    
    // 1. Cek data pesanan dengan nama_penyewa = '0'
    echo "<h3>1. Data pesanan dengan nama_penyewa = '0':</h3>";
    $checkQuery = "SELECT p.*, t.nama_lengkap, t.id_user 
                   FROM pesanan p 
                   JOIN transaksi t ON p.id_transaksi = t.id_transaksi 
                   WHERE p.nama_penyewa = '0' OR p.nama_penyewa = '' OR p.nama_penyewa IS NULL";
    $result = $conn->query($checkQuery);
    
    if ($result && $result->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>ID Pesanan</th><th>ID Transaksi</th><th>Nama Penyewa Saat Ini</th><th>Nama Lengkap di Transaksi</th><th>ID User</th></tr>";
        
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_pesanan'] . "</td>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_penyewa']) . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_lengkap']) . "</td>";
            echo "<td>" . $row['id_user'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
        
        // 2. Perbaiki data pesanan
        echo "<h3>2. Memperbaiki data pesanan...</h3>";
        $updateQuery = "UPDATE pesanan p 
                        JOIN transaksi t ON p.id_transaksi = t.id_transaksi 
                        SET p.nama_penyewa = t.nama_lengkap 
                        WHERE (p.nama_penyewa = '0' OR p.nama_penyewa = '' OR p.nama_penyewa IS NULL)
                        AND t.nama_lengkap IS NOT NULL AND t.nama_lengkap != ''";
        
        if ($conn->query($updateQuery)) {
            $affectedRows = $conn->affected_rows;
            echo "<p style='color: green;'>✓ Berhasil memperbaiki {$affectedRows} data pesanan</p>";
        } else {
            echo "<p style='color: red;'>✗ Error: " . $conn->error . "</p>";
        }
        
        // 3. Perbaiki data peminjaman juga jika ada
        echo "<h3>3. Memperbaiki data peminjaman...</h3>";
        $updatePeminjamanQuery = "UPDATE peminjaman pm 
                                  JOIN pesanan p ON pm.id_pesanan = p.id_pesanan 
                                  JOIN transaksi t ON p.id_transaksi = t.id_transaksi 
                                  SET pm.nama_penyewa = t.nama_lengkap 
                                  WHERE (pm.nama_penyewa = '0' OR pm.nama_penyewa = '' OR pm.nama_penyewa IS NULL)
                                  AND t.nama_lengkap IS NOT NULL AND t.nama_lengkap != ''";
        
        if ($conn->query($updatePeminjamanQuery)) {
            $affectedRowsPeminjaman = $conn->affected_rows;
            echo "<p style='color: green;'>✓ Berhasil memperbaiki {$affectedRowsPeminjaman} data peminjaman</p>";
        } else {
            echo "<p style='color: red;'>✗ Error peminjaman: " . $conn->error . "</p>";
        }
        
    } else {
        echo "<p style='color: green;'>✓ Tidak ada data pesanan dengan nama_penyewa = '0'</p>";
    }
    
    // 4. Cek hasil perbaikan
    echo "<h3>4. Hasil setelah perbaikan:</h3>";
    $checkRiwayatTable = $conn->query("SHOW TABLES LIKE 'riwayat_pesanan'");
    if ($checkRiwayatTable->num_rows > 0) {
        $updateRiwayatQuery = "UPDATE riwayat_pesanan rp 
                            JOIN transaksi t ON rp.id_transaksi = t.id_transaksi 
                            SET rp.nama_penyewa = t.nama_lengkap 
                            WHERE (rp.nama_penyewa = '0' OR rp.nama_penyewa = '' OR rp.nama_penyewa IS NULL)
                            AND t.nama_lengkap IS NOT NULL AND t.nama_lengkap != ''";
        
        if ($conn->query($updateRiwayatQuery)) {
            $affectedRowsRiwayat = $conn->affected_rows;
            echo "<p style='color: green;'>✓ Berhasil memperbaiki {$affectedRowsRiwayat} data riwayat_pesanan</p>";
        } else {
            echo "<p style='color: red;'>✗ Error riwayat_pesanan: " . $conn->error . "</p>";
        }
    } else {
        echo "<p style='color: orange;'>⚠ Tabel riwayat_pesanan belum ada</p>";
    }

    $checkAfterQuery = "SELECT COUNT(*) as total_ok FROM pesanan WHERE nama_penyewa != '0' AND nama_penyewa != '' AND nama_penyewa IS NOT NULL";
    $resultAfter = $conn->query($checkAfterQuery);
    $totalOk = $resultAfter->fetch_assoc()['total_ok'];
    
    $checkBadQuery = "SELECT COUNT(*) as total_bad FROM pesanan WHERE nama_penyewa = '0' OR nama_penyewa = '' OR nama_penyewa IS NULL";
    $resultBad = $conn->query($checkBadQuery);
    $totalBad = $resultBad->fetch_assoc()['total_bad'];
    
    echo "<p><strong>Data pesanan dengan nama valid:</strong> {$totalOk}</p>";
    echo "<p><strong>Data pesanan dengan nama tidak valid:</strong> {$totalBad}</p>";
    
    // 5. Tampilkan sample data yang sudah diperbaiki
    echo "<h3>5. Sample data yang sudah diperbaiki:</h3>";
    $sampleQuery = "SELECT id_pesanan, id_transaksi, nama_penyewa, nama_kostum FROM pesanan WHERE nama_penyewa != '0' LIMIT 5";
    $sampleResult = $conn->query($sampleQuery);
    
    if ($sampleResult && $sampleResult->num_rows > 0) {
        echo "<table border='1' style='border-collapse: collapse;'>";
        echo "<tr><th>ID Pesanan</th><th>ID Transaksi</th><th>Nama Penyewa</th><th>Nama Kostum</th></tr>";
        
        while ($row = $sampleResult->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id_pesanan'] . "</td>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_penyewa']) . "</td>";
            echo "<td>" . htmlspecialchars($row['nama_kostum']) . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    
    echo "<p><a href='bibong/pesanan.php' target='_blank'>Cek Halaman Pesanan</a></p>";
    echo "<p><a href='peminjaman.php' target='_blank'>Cek Halaman Peminjaman</a></p>";
    
    $conn->close();
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?>