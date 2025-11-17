<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\validasi_pembayaran.php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

try {
    // Koneksi database
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";
    $conn = new mysqli($host, $user, $password, $database);

    if ($conn->connect_error) {
        throw new Exception('Koneksi database gagal: ' . $conn->connect_error);
    }

    $conn->set_charset("utf8");

    // Pastikan request method POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Method tidak diizinkan');
    }

    // Ambil ID transaksi
    $id_transaksi = isset($_POST['id_transaksi']) ? trim($_POST['id_transaksi']) : '';

    if (empty($id_transaksi) || !preg_match('/^[A-Z]{3}[0-9]{3}$/', $id_transaksi)) {
        throw new Exception('ID transaksi tidak valid. Format harus 3 huruf + 3 angka (contoh: ABC123)');
    }

    // Mulai transaction database
    $conn->begin_transaction();

    try {

        // 2. Buat tabel notifikasi penyewa jika belum ada
        $createNotifTable = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL,
            `id_transaksi` int(11) DEFAULT NULL,
            `id_pesanan` int(11) DEFAULT NULL,
            `type` varchar(50) NOT NULL,
            `title` varchar(255) NOT NULL,
            `message` text NOT NULL,
            `icon` varchar(100) DEFAULT 'zmdi-notifications',
            `class` varchar(50) DEFAULT 'info',
            `is_read` tinyint(1) DEFAULT 0,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `id_user` (`id_user`),
            KEY `id_transaksi` (`id_transaksi`),
            KEY `id_pesanan` (`id_pesanan`),
            KEY `is_read` (`is_read`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($createNotifTable);

        // 2. Ambil data transaksi dan items untuk dipindahkan ke pesanan
        $queryData = "SELECT 
                        t.id_transaksi,
                        t.id_user,
                        COALESCE(up.username, CONCAT('User_', t.id_user)) as username_penyewa, -- Ambil username
                        t.nomor_hp,
                        t.tanggal_transaksi,
                        ti.id_produk,
                        ti.quantity,
                        ti.size,
                        ti.tanggal_peminjaman,
                        fk.judul_post as nama_kostum,
                        fk.id_user as id_penyedia
                      FROM transaksi t
                      INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
                      INNER JOIN form_katalog fk ON ti.id_produk = fk.id
                      LEFT JOIN user_profiles up ON t.id_user = up.user_id
                      WHERE t.id_transaksi = ?";
        
        $stmt = $conn->prepare($queryData);
        $stmt->bind_param("s", $id_transaksi);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            throw new Exception('Data transaksi tidak ditemukan');
        }

        $updateStatus = "UPDATE transaksi SET status_validasi = 'approved' WHERE id_transaksi = ?";
        $stmtUpdate = $conn->prepare($updateStatus);
     
        $stmtUpdate->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdate->execute()) {
            throw new Exception('Gagal update status transaksi: ' . $stmtUpdate->error);
        }

        $updateItemStatus = "UPDATE transaksi_items SET status_item = 'approved by admin' WHERE id_transaksi = ?";
        $stmtUpdateItem = $conn->prepare($updateItemStatus);
        $stmtUpdateItem->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdateItem->execute()) {
            throw new Exception('Gagal update status items: ' . $stmtUpdateItem->error);
        }

        $insertedCount = 0;
        $kostumNames = []; // Array untuk menyimpan nama kostum
        $penyewaUserId = null; // ID user penyewa
        
        // 3. Loop setiap item dan masukkan ke tabel pesanan
        while ($row = $result->fetch_assoc()) {
            // Simpan ID user penyewa untuk notifikasi
            if ($penyewaUserId === null) {
                $penyewaUserId = $row['id_user'];
            }
            
            // Simpan nama kostum untuk notifikasi
            $kostumNames[] = $row['nama_kostum'];

            // Proses tanggal peminjaman untuk mendapatkan tanggal mulai dan selesai
            $tanggalMulai = null;
            $tanggalSelesai = null;
            $jumlahHari = 0;

            if (!empty($row['tanggal_peminjaman'])) {
                $tanggalArray = array_filter(explode(',', $row['tanggal_peminjaman']), function($date) {
                    return !empty(trim($date));
                });
                
                if (!empty($tanggalArray)) {
                    // Urutkan tanggal
                    sort($tanggalArray);
                    $tanggalMulai = trim($tanggalArray[0]);
                    $tanggalSelesai = trim($tanggalArray[count($tanggalArray) - 1]);
                    $jumlahHari = count($tanggalArray);
                }
            }

            // Set default jika tanggal kosong
            if (empty($tanggalMulai)) {
                $tanggalMulai = date('Y-m-d');
                $tanggalSelesai = date('Y-m-d', strtotime('+1 day'));
                $jumlahHari = 1;
            }

            $idTransaksi = $row['id_transaksi'];
            $idUser = $row['id_user'];
            $idProduk = $row['id_produk'];
            $idPenyedia = $row['id_penyedia'];
            $namaPenyewa = $row['username_penyewa'];
            $nomorHp = $row['nomor_hp'];
            $namaKostum = $row['nama_kostum'];
            $size = $row['size'] ?: '';
            $quantity = $row['quantity'];
            $tanggalPinjam = null;

            // Debug: Log data tanggal_transaksi yang diterima
            error_log("DEBUG tanggal_transaksi received: " . var_export($row['tanggal_transaksi'], true));

            // PERBAIKAN: Gunakan tanggal_transaksi dari database
            if (!empty($row['tanggal_transaksi']) && $row['tanggal_transaksi'] !== '0000-00-00 00:00:00') {
                $timestamp = strtotime($row['tanggal_transaksi']);
                error_log("DEBUG strtotime result: " . var_export($timestamp, true));
                
                if ($timestamp !== false && $timestamp > 0) {
                    $tanggalPinjam = date('Y-m-d', $timestamp);
                    error_log("DEBUG tanggal_pinjam set from transaction date: " . $tanggalPinjam);
                } else {
                    $tanggalPinjam = date('Y-m-d');
                    error_log("DEBUG strtotime failed, using current date: " . $tanggalPinjam);
                }
            } else {
                $tanggalPinjam = date('Y-m-d');
                error_log("DEBUG tanggal_transaksi empty or invalid, using current date: " . $tanggalPinjam);
            }

            // Final check: Pastikan tanggal_pinjam tidak kosong dan valid
            if (empty($tanggalPinjam) || $tanggalPinjam === '1970-01-01' || $tanggalPinjam === '0000-00-00') {
                $tanggalPinjam = date('Y-m-d');
                error_log("DEBUG final fallback to current date: " . $tanggalPinjam);
            }
            
            // PERBAIKAN: Pastikan format tanggal yang konsisten
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalPinjam)) {
                $tanggalPinjam = date('Y-m-d');
                error_log("DEBUG invalid date format detected, using current date: " . $tanggalPinjam);
            }
            
            $statusPesanan = 'approved';

            // Insert ke tabel pesanan
            $insertPesanan = "INSERT INTO pesanan (
                                id_transaksi,
                                id_user,
                                id_produk,
                                id_penyedia,
                                nama_penyewa,
                                nomor_hp,
                                nama_kostum,
                                size,
                                quantity,
                                tanggal_pinjam,
                                jumlah_hari,
                                tanggal_mulai,
                                tanggal_selesai,
                                status
                              ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            
            $stmtInsert = $conn->prepare($insertPesanan);

            error_log("DEBUG INSERT DATA:");
            error_log("  idTransaksi: " . var_export($idTransaksi, true));
            error_log("  idUser: " . var_export($idUser, true));
            error_log("  idProduk: " . var_export($idProduk, true));
            error_log("  idPenyedia: " . var_export($idPenyedia, true));
            error_log("  tanggalSelesai: " . var_export($tanggalSelesai, true));
            error_log("  statusPesanan: " . var_export($statusPesanan, true));
            
            // PERBAIKAN: Validasi final semua variabel sebelum binding
            if (empty($tanggalPinjam)) {
                $tanggalPinjam = date('Y-m-d');
                error_log("DEBUG: tanggal_pinjam was empty, set to current date: " . $tanggalPinjam);
            }
            
            if (empty($tanggalMulai)) {
                $tanggalMulai = $tanggalPinjam;
                error_log("DEBUG: tanggal_mulai was empty, set to tanggal_pinjam: " . $tanggalMulai);
            }
            
            if (empty($tanggalSelesai)) {
                $tanggalSelesai = date('Y-m-d', strtotime($tanggalMulai . ' +' . $jumlahHari . ' days'));
                error_log("DEBUG: tanggal_selesai was empty, calculated: " . $tanggalSelesai);
            }
            error_log("  namaPenyewa: " . var_export($namaPenyewa, true));
            error_log("  nomorHp: " . var_export($nomorHp, true));
            error_log("  namaKostum: " . var_export($namaKostum, true));
            error_log("  size: " . var_export($size, true));
            error_log("  quantity: " . var_export($quantity, true));
            error_log("  tanggalPinjam: " . var_export($tanggalPinjam, true));
            error_log("  jumlahHari: " . var_export($jumlahHari, true));
            error_log("  tanggalMulai: " . var_export($tanggalMulai, true));
            error_log("  tanggalSelesai: " . var_export($tanggalSelesai, true));
            error_log("  statusPesanan: " . var_export($statusPesanan, true));
                        
            // PERBAIKAN: Gunakan variabel yang sudah disiapkan
            $stmtInsert->bind_param(
                "siiisisssissss", // PERBAIKAN: Format yang tepat untuk 14 parameter
                $idTransaksi,     // s = string (id_transaksi)     - 1
                $idUser,          // i = integer (id_user)         - 2  
                $idProduk,        // i = integer (id_produk)       - 3
                $idPenyedia,      // i = integer (id_penyedia)     - 4
                $namaPenyewa,     // s = string (nama_penyewa)     - 5
                $nomorHp,         // s = string (nomor_hp)         - 6
                $namaKostum,      // s = string (nama_kostum)      - 7
                $size,            // s = string (size)             - 8
                $quantity,        // i = integer (quantity)        - 9
                $tanggalPinjam,   // s = string (tanggal_pinjam)   - 10
                $jumlahHari,      // i = integer (jumlah_hari)     - 11
                $tanggalMulai,    // s = string (tanggal_mulai)    - 12
                $tanggalSelesai,  // s = string (tanggal_selesai)  - 13
                $statusPesanan    // s = string (status)           - 14
            );

            if (!$stmtInsert->execute()) {
                throw new Exception('Gagal insert pesanan: ' . $stmtInsert->error);
            }

            $insertedCount++;
        }

        // Commit transaction
        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "Transaksi berhasil divalidasi! Status: approved. {$insertedCount} pesanan dikirim ke penyedia",
            'data' => [
                'id_transaksi' => $id_transaksi,
                'status_validasi' => 'approved', // TAMBAHKAN INI
                'items_processed' => $insertedCount
            ]
        ]);

    } catch (Exception $e) {
        // Rollback jika ada error
        $conn->rollback();
        throw $e;
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'debug' => [
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'id_transaksi' => isset($id_transaksi) ? $id_transaksi : 'tidak ada'
        ]
    ]);
}

if (isset($conn)) {
    $conn->close();
}
?>