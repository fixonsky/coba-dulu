<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";
    $conn = new mysqli($host, $user, $password, $database);

    if ($conn->connect_error) {
        die("Koneksi gagal: " . $conn->connect_error);
    }

    $id_transaksi = isset($_POST['id_transaksi']) ? $_POST['id_transaksi'] : '';
    $alasan = isset($_POST['alasan']) ? trim($_POST['alasan']) : '';

    echo "<!-- Debug: ID Transaksi = $id_transaksi, Alasan = $alasan -->";

    if (!empty($id_transaksi) && !empty($alasan)) {
        try {
            $conn->begin_transaction();

            // Ambil data transaksi terlebih dahulu
            $getTransaksiQuery = "SELECT id_user, nama_lengkap, total_harga FROM transaksi WHERE id_transaksi = ?";
            $stmt = $conn->prepare($getTransaksiQuery);
            
            if (!$stmt) {
                throw new Exception("Prepare statement gagal untuk get transaksi: " . $conn->error);
            }
            
            $stmt->bind_param("s", $id_transaksi);
            
            if (!$stmt->execute()) {
                throw new Exception("Execute statement gagal untuk get transaksi: " . $stmt->error);
            }
            
            $result = $stmt->get_result();
            $transaksi = $result->fetch_assoc();

            if (!$transaksi) {
                throw new Exception("Transaksi dengan ID $id_transaksi tidak ditemukan");
            }

            echo "<!-- Debug: Transaksi found - User ID: " . $transaksi['id_user'] . " -->";

            // Update status transaksi menjadi rejected dan simpan alasan
            $updateQuery = "UPDATE transaksi SET status_validasi = 'rejected' WHERE id_transaksi = ?";
            $stmt2 = $conn->prepare($updateQuery);
            
            if (!$stmt2) {
                throw new Exception("Prepare statement gagal untuk update transaksi: " . $conn->error);
            }
            
            $stmt2->bind_param("s", $id_transaksi);
            
            if (!$stmt2->execute()) {
                throw new Exception("Execute statement gagal untuk update transaksi: " . $stmt2->error);
            }

            echo "<!-- Debug: Transaksi updated successfully -->";

            if (!empty($transaksi['id_user'])) {
                echo "<!-- Debug: Creating notification for user ID: " . $transaksi['id_user'] . " -->";
                
                // Buat tabel notifikasi penyewa jika belum ada
                $createTableQuery = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `id_user` int(11) NOT NULL,
                    `id_transaksi` varchar(50) DEFAULT NULL,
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
                    KEY `is_read` (`is_read`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
                
                if (!$conn->query($createTableQuery)) {
                    echo "<!-- Debug: Create table error: " . $conn->error . " -->";
                    // Tidak throw exception untuk create table, karena mungkin sudah ada
                }

                // Insert notifikasi penolakan untuk penyewa
                $insertNotifQuery = "INSERT INTO notifications_penyewa 
                                   (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                                   VALUES (?, ?, 'transaction_rejected', 'Transaksi Ditolak', ?, 'zmdi-close-circle', 'danger', 0)";
                
                $notifMessage = "Transaksi Anda dengan ID {$id_transaksi} telah ditolak oleh admin. Alasan: {$alasan}. Total transaksi: Rp " . number_format($transaksi['total_harga'], 0, ',', '.');
                
                $stmt3 = $conn->prepare($insertNotifQuery);
                
                if (!$stmt3) {
                    throw new Exception("Prepare statement gagal untuk insert notifikasi: " . $conn->error);
                }
                
                $stmt3->bind_param("iss", $transaksi['id_user'], $id_transaksi, $notifMessage);
                
                if (!$stmt3->execute()) {
                    throw new Exception("Execute statement gagal untuk insert notifikasi: " . $stmt3->error);
                }

                echo "<!-- Debug: Notification created successfully -->";
            } else {
                echo "<!-- Debug: No user ID found, skipping notification -->";
            }

            $conn->commit();
            echo "<!-- Debug: Transaction committed successfully -->";
            
            // Redirect dengan pesan sukses
            header("Location: transaksi.php?message=" . urlencode("Transaksi ID $id_transaksi berhasil ditolak dan notifikasi telah dikirim ke penyewa"));
            exit;
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<!-- Debug: Exception caught: " . $e->getMessage() . " -->";
            header("Location: transaksi.php?error=" . urlencode("Gagal menolak transaksi: " . $e->getMessage()));
            exit;
        }
    } else {
        echo "<!-- Debug: Data tidak lengkap - ID: '$id_transaksi', Alasan: '$alasan' -->";
        header("Location: transaksi.php?error=" . urlencode("Data tidak lengkap. ID Transaksi dan alasan harus diisi."));
        exit;
    }

    $conn->close();
} else {
    header("Location: transaksi.php");
    exit;
}
?>