<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\debug_validasi.php
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    $id_transaksi = isset($_GET['id']) ? (int)$_GET['id'] : 0;
    
    if ($id_transaksi > 0) {
        echo "<h2>Debug Data untuk Transaksi ID: {$id_transaksi}</h2>";
        
        // 1. Cek status transaksi
        echo "<h3>1. Status Transaksi:</h3>";
        $stmt = $conn->prepare("SELECT * FROM transaksi WHERE id_transaksi = ?");
        $stmt->bind_param("i", $id_transaksi);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            echo "<table border='1'>";
            foreach ($row as $key => $value) {
                echo "<tr><td><strong>{$key}</strong></td><td>{$value}</td></tr>";
            }
            echo "</table>";
            echo "<p><strong>Status Validasi:</strong> <span style='color: " . 
                 ($row['status_validasi'] === 'approved' ? 'green' : 'red') . 
                 ";'>{$row['status_validasi']}</span></p>";
        } else {
            echo "<p style='color: red;'>❌ Transaksi tidak ditemukan!</p>";
        }
        
        // 2. Cek transaksi_items
        echo "<h3>2. Items Transaksi:</h3>";
        $stmt = $conn->prepare("SELECT * FROM transaksi_items WHERE id_transaksi = ?");
        $stmt->bind_param("i", $id_transaksi);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo "<table border='1'>";
            echo "<tr><th>ID Item</th><th>ID Produk</th><th>Quantity</th><th>Harga Satuan</th><th>Tanggal Peminjaman</th></tr>";
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>{$row['id_item']}</td>";
                echo "<td>{$row['id_produk']}</td>";
                echo "<td>{$row['quantity']}</td>";
                echo "<td>{$row['harga_satuan']}</td>";
                echo "<td>{$row['tanggal_peminjaman']}</td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p style='color: red;'>❌ Tidak ada items untuk transaksi ini!</p>";
        }
        
        // 3. Cek produk untuk setiap item
        echo "<h3>3. Detail Produk:</h3>";
        $stmt = $conn->prepare("SELECT ti.*, fc.* FROM transaksi_items ti LEFT JOIN form_katalog fc ON ti.id_produk = fc.id WHERE ti.id_transaksi = ?");
        $stmt->bind_param("i", $id_transaksi);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                echo "<h4>Produk ID: {$row['id_produk']}</h4>";
                echo "<table border='1'>";
                echo "<tr><th>Field</th><th>Value</th></tr>";
                foreach ($row as $key => $value) {
                    if (strpos($key, 'id_user') !== false || $key === 'judul_post' || $key === 'size' || $key === 'jumlah_hari') {
                        echo "<tr><td><strong>{$key}</strong></td><td>" . 
                             ($value ? $value : '<span style="color: red;">NULL/EMPTY</span>') . 
                             "</td></tr>";
                    }
                }
                echo "</table>";
            }
        } else {
            echo "<p style='color: red;'>❌ Tidak ada produk yang ditemukan!</p>";
        }
        
        // 4. Cek apakah sudah ada di pesanan
        echo "<h3>4. Status di Tabel Pesanan:</h3>";
        $stmt = $conn->prepare("SELECT * FROM pesanan WHERE id_transaksi = ?");
        $stmt->bind_param("i", $id_transaksi);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo "<p style='color: green;'>✅ Ditemukan {$result->num_rows} pesanan untuk transaksi ini:</p>";
            echo "<table border='1'>";
            echo "<tr><th>ID Pesanan</th><th>ID User</th><th>ID Penyedia</th><th>Nama Kostum</th><th>Status</th></tr>";
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>{$row['id_pesanan']}</td>";
                echo "<td>{$row['id_user']}</td>";
                echo "<td>{$row['id_penyedia']}</td>";
                echo "<td>{$row['nama_kostum']}</td>";
                echo "<td>{$row['status']}</td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p style='color: red;'>❌ Tidak ada data di tabel pesanan untuk transaksi ini!</p>";
        }
        
        // 5. Test Manual Insert
        echo "<h3>5. Test Manual Validation:</h3>";
        echo "<form method='POST'>";
        echo "<input type='hidden' name='test_id' value='{$id_transaksi}'>";
        echo "<button type='submit' name='test_validation' style='background: orange; color: white; padding: 10px;'>Test Manual Validation</button>";
        echo "</form>";
        
    } else {
        echo "<h2>Pilih ID Transaksi untuk Debug</h2>";
        
        // Tampilkan daftar transaksi yang belum divalidasi
        echo "<h3>Transaksi yang belum divalidasi:</h3>";
        $result = $conn->query("SELECT id_transaksi, nama_lengkap, status_validasi FROM transaksi WHERE status_validasi != 'approved' ORDER BY id_transaksi DESC LIMIT 10");
        
        if ($result && $result->num_rows > 0) {
            echo "<table border='1'>";
            echo "<tr><th>ID</th><th>Nama</th><th>Status</th><th>Action</th></tr>";
            while ($row = $result->fetch_assoc()) {
                echo "<tr>";
                echo "<td>{$row['id_transaksi']}</td>";
                echo "<td>{$row['nama_lengkap']}</td>";
                echo "<td>{$row['status_validasi']}</td>";
                echo "<td><a href='?id={$row['id_transaksi']}' style='background: blue; color: white; padding: 5px; text-decoration: none;'>Debug</a></td>";
                echo "</tr>";
            }
            echo "</table>";
        } else {
            echo "<p>Tidak ada transaksi yang perlu divalidasi.</p>";
        }
    }
    
    // Handle test validation
    if (isset($_POST['test_validation']) && isset($_POST['test_id'])) {
        $test_id = (int)$_POST['test_id'];
        echo "<h3>🔧 Running Manual Test Validation untuk ID: {$test_id}</h3>";
        
        // Simulasi proses validasi_pembayaran.php
        try {
            $conn->begin_transaction();
            
            // Update status transaksi
            $stmt = $conn->prepare("UPDATE transaksi SET status_validasi = 'approved' WHERE id_transaksi = ?");
            $stmt->bind_param("i", $test_id);
            $stmt->execute();
            echo "<p>✅ Status transaksi updated</p>";
            
            // Ambil data transaksi
            $stmt = $conn->prepare("SELECT * FROM transaksi WHERE id_transaksi = ?");
            $stmt->bind_param("i", $test_id);
            $stmt->execute();
            $transaksiData = $stmt->get_result()->fetch_assoc();
            
            // Ambil items
            $stmt = $conn->prepare("SELECT * FROM transaksi_items WHERE id_transaksi = ?");
            $stmt->bind_param("i", $test_id);
            $stmt->execute();
            $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            
            echo "<p>✅ Data transaksi dan items retrieved: " . count($items) . " items</p>";
            
            $successCount = 0;
            foreach ($items as $item) {
                // Ambil data produk
                $stmt = $conn->prepare("SELECT * FROM form_katalog WHERE id = ?");
                $stmt->bind_param("i", $item['id_produk']);
                $stmt->execute();
                $produk = $stmt->get_result()->fetch_assoc();
                
                if (!$produk) {
                    echo "<p>❌ Produk ID {$item['id_produk']} tidak ditemukan</p>";
                    continue;
                }
                
                $idPenyedia = (int)$produk['id_user'];
                if ($idPenyedia <= 0) {
                    echo "<p>❌ ID Penyedia tidak valid untuk produk {$item['id_produk']}</p>";
                    continue;
                }
                
                // Insert ke pesanan
                $insertQuery = "INSERT INTO pesanan (
                    id_transaksi, id_user, id_produk, id_penyedia, nama_penyewa, nomor_hp, 
                    nama_kostum, size, quantity, tanggal_pinjam, jumlah_hari,
                    tanggal_mulai, tanggal_selesai, status, created_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'approved', NOW())";
                
                $stmt = $conn->prepare($insertQuery);
                $stmt->bind_param("iiiissssissss", 
                    $transaksiData['id_transaksi'],
                    $transaksiData['id_user'],
                    $item['id_produk'],
                    $idPenyedia,
                    $transaksiData['nama_lengkap'],
                    $transaksiData['nomor_hp'],
                    $produk['judul_post'],
                    $produk['size'] ?: '',
                    $item['quantity'],
                    date('Y-m-d'),
                    $produk['jumlah_hari'] ?: 3,
                    date('Y-m-d', strtotime('+1 day')),
                    date('Y-m-d', strtotime('+4 days'))
                );
                
                if ($stmt->execute()) {
                    $successCount++;
                    echo "<p>✅ Item {$item['id_produk']} berhasil diinsert ke pesanan</p>";
                } else {
                    echo "<p>❌ Gagal insert item {$item['id_produk']}: " . $stmt->error . "</p>";
                }
            }
            
            $conn->commit();
            echo "<p style='background: green; color: white; padding: 10px;'>🎉 Test validation selesai! {$successCount} items berhasil diinsert.</p>";
            echo "<p><a href='?id={$test_id}' style='background: blue; color: white; padding: 10px; text-decoration: none;'>Refresh untuk melihat hasil</a></p>";
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<p style='background: red; color: white; padding: 10px;'>❌ Error: " . $e->getMessage() . "</p>";
        }
    }
    
    $conn->close();
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>