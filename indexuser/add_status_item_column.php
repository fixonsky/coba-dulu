<?php
// File: indexuser/add_status_item_column.php
require_once 'db_connection.php';

echo "<h2>Menambahkan kolom status_item ke tabel transaksi_items</h2>";

try {
    $conn = getDBConnection();
    
    // Cek apakah kolom status_item sudah ada
    $checkColumnQuery = "SHOW COLUMNS FROM transaksi_items LIKE 'status_item'";
    $checkResult = $conn->query($checkColumnQuery);
    
    if ($checkResult->num_rows == 0) {
        echo "<p>Kolom status_item belum ada. Menambahkan kolom...</p>";
        
        // Menambahkan kolom status_item jika belum ada
        $addColumnQuery = "ALTER TABLE transaksi_items ADD COLUMN status_item VARCHAR(50) DEFAULT NULL AFTER tanggal_peminjaman";
        
        if ($conn->query($addColumnQuery) === TRUE) {
            echo "<p style='color: green;'>✓ Kolom status_item berhasil ditambahkan ke tabel transaksi_items.</p>";
            
            // Inisialisasi status_item berdasarkan status_validasi dari transaksi
            $initQuery = "UPDATE transaksi_items ti 
                         INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi 
                         SET ti.status_item = t.status_validasi 
                         WHERE ti.status_item IS NULL";
            
            if ($conn->query($initQuery) === TRUE) {
                $affected = $conn->affected_rows;
                echo "<p style='color: green;'>✓ Status item berhasil diinisialisasi berdasarkan status transaksi. ($affected rows affected)</p>";
            } else {
                echo "<p style='color: orange;'>⚠ Gagal menginisialisasi status item: " . $conn->error . "</p>";
            }
        } else {
            echo "<p style='color: red;'>✗ Error menambahkan kolom: " . $conn->error . "</p>";
        }
    } else {
        echo "<p style='color: blue;'>ℹ Kolom status_item sudah ada.</p>";
        
        // Cek apakah ada data yang perlu diinisialisasi
        $checkNullQuery = "SELECT COUNT(*) as null_count FROM transaksi_items WHERE status_item IS NULL";
        $nullResult = $conn->query($checkNullQuery);
        $nullCount = $nullResult->fetch_assoc()['null_count'];
        
        if ($nullCount > 0) {
            echo "<p>Menginisialisasi $nullCount item yang status_item-nya NULL...</p>";
            
            $initQuery = "UPDATE transaksi_items ti 
                         INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi 
                         SET ti.status_item = t.status_validasi 
                         WHERE ti.status_item IS NULL";
            
            if ($conn->query($initQuery) === TRUE) {
                echo "<p style='color: green;'>✓ Status item berhasil diinisialisasi untuk $nullCount items.</p>";
            }
        }
    }
    
    // Tampilkan struktur tabel setelah perubahan
    echo "<h3>Struktur tabel transaksi_items setelah perubahan:</h3>";
    $showColumns = $conn->query("SHOW COLUMNS FROM transaksi_items");
    echo "<table border='1' style='border-collapse: collapse; margin: 10px 0;'>";
    echo "<tr><th style='padding: 5px;'>Field</th><th style='padding: 5px;'>Type</th><th style='padding: 5px;'>Null</th><th style='padding: 5px;'>Key</th><th style='padding: 5px;'>Default</th></tr>";
    while ($column = $showColumns->fetch_assoc()) {
        echo "<tr>";
        echo "<td style='padding: 5px;'>" . $column['Field'] . "</td>";
        echo "<td style='padding: 5px;'>" . $column['Type'] . "</td>";
        echo "<td style='padding: 5px;'>" . $column['Null'] . "</td>";
        echo "<td style='padding: 5px;'>" . $column['Key'] . "</td>";
        echo "<td style='padding: 5px;'>" . $column['Default'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    $conn->close();
    echo "<p style='color: green;'><strong>Migration selesai!</strong></p>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . $e->getMessage() . "</p>";
}
?> 