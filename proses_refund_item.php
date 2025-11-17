<?php
// File: proses_refund_item.php
header('Content-Type: application/json');

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);

// Cek dan panggil file autoload
$autoloadPath = __DIR__ . '/vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    echo json_encode(['success' => false, 'message' => 'File autoload.php tidak ditemukan. Pastikan Anda telah menjalankan "composer install".']);
    exit();
}
require $autoloadPath;

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

$conn = null;

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8");
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Method tidak diizinkan.');
    }
    
    $refund_id = isset($_POST['refund_id']) ? (int)$_POST['refund_id'] : 0;
    $catatan_refund = isset($_POST['catatan_refund']) ? trim($_POST['catatan_refund']) : '';
    
    if ($refund_id <= 0) {
        throw new Exception('ID refund tidak valid.');
    }
    
    if (!isset($_FILES['bukti_refund']) || $_FILES['bukti_refund']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File bukti refund harus diupload.');
    }
    
    $file = $_FILES['bukti_refund'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf', 'image/jfif'];
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Tipe file tidak valid. Hanya diperbolehkan JPG, PNG, GIF, JFIF, atau PDF');
    }

    $conn->begin_transaction();
    
    $stmt = $conn->prepare("SELECT id_transaksi, id_pesanan FROM refunds WHERE id = ?");
    $stmt->bind_param("i", $refund_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $refundData = $result->fetch_assoc();
    $stmt->close();

    if (!$refundData) {
        throw new Exception("Data refund tidak ditemukan.");
    }

    $id_transaksi = $refundData['id_transaksi'];
    $id_pesanan = $refundData['id_pesanan'];
    
    $uploadDir = 'uploads/refunds/';
    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            throw new Exception("Gagal membuat direktori unggahan. Periksa izin server.");
        }
    }
    
    $fileExt = pathinfo($file['name'], PATHINFO_EXTENSION);
    $fileName = sprintf("%s_refund_item_%s_%s.%s", $id_transaksi, $id_pesanan, time(), $fileExt);
    $uploadPath = $uploadDir . $fileName;
    
    if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
        throw new Exception("Gagal mengunggah file. Periksa izin direktori 'uploads/refunds'.");
    }
    
    $updateRefundQuery = "UPDATE refunds SET bukti_refund_path = ?, catatan_refund = ?, status_refund = 'completed' WHERE id = ?";
    $stmtUpdateRefund = $conn->prepare($updateRefundQuery);
    $stmtUpdateRefund->bind_param("ssi", $uploadPath, $catatan_refund, $refund_id);
    if (!$stmtUpdateRefund->execute()) {
        throw new Exception('Gagal update status refund: ' . $stmtUpdateRefund->error);
    }
    $stmtUpdateRefund->close();
    
    $updateItemQuery = "UPDATE transaksi_items ti 
                    INNER JOIN refunds rf ON rf.id_transaksi = ti.id_transaksi AND rf.id_pesanan = ? AND rf.id_produk = ti.id_produk
                    SET ti.status_item = 'refund_processed' 
                    WHERE ti.id_transaksi = ? AND rf.id = ?";
    $stmtUpdateItem = $conn->prepare($updateItemQuery);
    $stmtUpdateItem->bind_param("isi", $id_pesanan, $id_transaksi, $refund_id);
    if (!$stmtUpdateItem->execute()) {
        throw new Exception('Gagal update status item transaksi: ' . $stmtUpdateItem->error);
    }
    $stmtUpdateItem->close();

    $getTransactionDataQuery = "SELECT t.id_user, t.nama_lengkap 
                            FROM transaksi t 
                            WHERE t.id_transaksi = ?";
    $stmtGetTransaction = $conn->prepare($getTransactionDataQuery);
    $stmtGetTransaction->bind_param("s", $id_transaksi);
    $stmtGetTransaction->execute();
    $transactionData = $stmtGetTransaction->get_result()->fetch_assoc();

    // Pastikan tabel notifications_penyewa ada
    $createNotificationsTable = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_user` int(11) NOT NULL,
        `title` varchar(255) NOT NULL,
        `message` text NOT NULL,
        `type` varchar(50) NOT NULL DEFAULT 'info',
        `is_read` tinyint(1) NOT NULL DEFAULT 0,
        `id_transaksi` varchar(10) DEFAULT NULL,
        `id_pesanan` int(11) DEFAULT NULL,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        `updated_at` timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `id_user` (`id_user`),
        KEY `is_read` (`is_read`),
        KEY `id_transaksi` (`id_transaksi`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

    $conn->query($createNotificationsTable);

    // Tambahkan notifikasi untuk penyewa
    if ($transactionData && $transactionData['id_user']) {
        $notificationTitle = 'Pesanan Telah Direfund';
        $notificationMessage = 'Pesanan Anda dengan ID Transaksi ' . $id_transaksi . ' telah ditolak dan sudah direfund';
        
        $insertNotificationQuery = "INSERT INTO notifications_penyewa 
                                (id_user, id_transaksi, type, title, message, is_read) 
                                VALUES (?, ?, 'refund_completed', ?, ?, 0)";
        $stmtNotification = $conn->prepare($insertNotificationQuery);
        $stmtNotification->bind_param("isss", 
            $transactionData['id_user'], 
            $id_transaksi, 
            $notificationTitle, 
            $notificationMessage
        );
        
        if (!$stmtNotification->execute()) {
            error_log("Gagal menambahkan notifikasi refund completed: " . $stmtNotification->error);
            // Jangan throw exception karena refund sudah berhasil, hanya log error notifikasi
        }
    }

    $conn->commit();
    
    echo json_encode(['success' => true, 'message' => 'Refund berhasil diproses untuk item spesifik.']);
    
} catch (Exception $e) {
    if ($conn && $conn->ping()) {
        $conn->rollback();
    }
    if (isset($uploadPath) && file_exists($uploadPath)) {
        unlink($uploadPath);
    }
    error_log("Error in proses_refund_item.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    
} finally {
    if ($conn && $conn->ping()) {
        $conn->close();
    }
}
exit();
?>