<?php

// File: proses_refund_admin.php
header('Content-Type: application/json');

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8");
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Method tidak diizinkan');
    }
    
    $refund_id = isset($_POST['refund_id']) ? (int)$_POST['refund_id'] : 0;
    $id_transaksi = isset($_POST['id_transaksi']) ? trim($_POST['id_transaksi']) : '';
    $catatan_refund = isset($_POST['catatan_refund']) ? trim($_POST['catatan_refund']) : '';
    
    if (empty($refund_id) || empty($id_transaksi)) {
        throw new Exception('Data refund tidak lengkap');
    }
    
    // Validasi file upload
    if (!isset($_FILES['bukti_refund']) || $_FILES['bukti_refund']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File bukti refund harus diupload');
    }
    
    $file = $_FILES['bukti_refund'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Tipe file tidak diizinkan. Hanya gambar (JPG, PNG, GIF) dan PDF yang diperbolehkan');
    }
    
    if ($file['size'] > $maxSize) {
        throw new Exception('Ukuran file terlalu besar. Maksimal 5MB');
    }
    
    $conn->begin_transaction();
    
    try {
        // 1. Upload file
        $uploadDir = 'uploads/refunds/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = $id_transaksi . '_refund_admin_' . time() . '.' . $fileExtension;
        $uploadPath = $uploadDir . $fileName;
        
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new Exception('Gagal mengupload file');
        }
        
        // 2. Update data refund dengan bukti dan catatan
        $updateRefundQuery = "UPDATE refunds 
                             SET bukti_refund_path = ?, 
                                 catatan_refund = CONCAT(COALESCE(catatan_refund, ''), '\n\nCatatan Admin: ', ?),
                                 status_refund = 'processed'
                             WHERE id = ? AND id_transaksi = ?";
        $stmt = $conn->prepare($updateRefundQuery);
        $stmt->bind_param("ssis", $uploadPath, $catatan_refund, $refund_id, $id_transaksi);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal update data refund: ' . $stmt->error);
        }
        
        // 3. Update status transaksi menjadi 'refunded'
        $updateTransaksiQuery = "UPDATE transaksi SET status_validasi = 'refunded' WHERE id_transaksi = ?";
        $stmtUpdate = $conn->prepare($updateTransaksiQuery);
        $stmtUpdate->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdate->execute()) {
            throw new Exception('Gagal update status transaksi: ' . $stmtUpdate->error);
        }
        
        // 4. Kirim notifikasi ke penyewa bahwa refund sudah diproses
        $createNotificationTable = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL,
            `id_transaksi` varchar(10) DEFAULT NULL,
            `type` varchar(50) NOT NULL,
            `title` varchar(255) NOT NULL,
            `message` text NOT NULL,
            `is_read` tinyint(1) DEFAULT 0,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `id_user` (`id_user`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($createNotificationTable);
        
        // Ambil data transaksi untuk notifikasi
        $getTransaksiQuery = "SELECT id_user, nama_lengkap FROM transaksi WHERE id_transaksi = ?";
        $stmtTransaksi = $conn->prepare($getTransaksiQuery);
        $stmtTransaksi->bind_param("s", $id_transaksi);
        $stmtTransaksi->execute();
        $transaksiResult = $stmtTransaksi->get_result();
        $transaksiData = $transaksiResult->fetch_assoc();
        
        if ($transaksiData) {
            $insertNotifQuery = "INSERT INTO notifications_penyewa 
                               (id_user, id_transaksi, type, title, message) 
                               VALUES (?, ?, 'refund_processed', 'Refund Telah Diproses', ?)";
            
            $notifMessage = "Refund untuk transaksi {$id_transaksi} telah diproses oleh admin. Silakan cek bukti refund di halaman transaksi Anda.";
            
            $stmtNotif = $conn->prepare($insertNotifQuery);
            $stmtNotif->bind_param("iss", $transaksiData['id_user'], $id_transaksi, $notifMessage);
            $stmtNotif->execute();
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Refund berhasil diproses',
            'data' => [
                'refund_id' => $refund_id,
                'id_transaksi' => $id_transaksi,
                'file_path' => $uploadPath
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        
        // Hapus file jika sudah terupload
        if (isset($uploadPath) && file_exists($uploadPath)) {
            unlink($uploadPath);
        }
        
        throw $e;
    }
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

if (isset($conn)) {
    $conn->close();
}
?>