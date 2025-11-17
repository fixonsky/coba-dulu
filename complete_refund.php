<?php


// File: complete_refund.php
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
    
    $input = json_decode(file_get_contents('php://input'), true);
    $refund_id = isset($input['refund_id']) ? (int)$input['refund_id'] : 0;
    
    if (empty($refund_id)) {
        throw new Exception('ID refund tidak valid');
    }
    
    $conn->begin_transaction();
    
    try {
        // Ambil data refund untuk mendapatkan id_transaksi dan id_user penyewa
        $getRefundDataQuery = "SELECT r.id_transaksi, t.id_user, t.nama_lengkap 
                               FROM refunds r 
                               LEFT JOIN transaksi t ON r.id_transaksi = t.id_transaksi 
                               WHERE r.id = ?";
        $stmtGetRefund = $conn->prepare($getRefundDataQuery);
        $stmtGetRefund->bind_param("i", $refund_id);
        $stmtGetRefund->execute();
        $refundData = $stmtGetRefund->get_result()->fetch_assoc();
        
        if (!$refundData) {
            throw new Exception('Data refund tidak ditemukan');
        }
        
        // Update status refund menjadi completed
        $updateRefundQuery = "UPDATE refunds SET status_refund = 'completed' WHERE id = ?";
        $stmt = $conn->prepare($updateRefundQuery);
        $stmt->bind_param("i", $refund_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal menyelesaikan refund: ' . $stmt->error);
        }
        
        if ($stmt->affected_rows === 0) {
            throw new Exception('Data refund tidak ditemukan');
        }
        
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
        if ($refundData['id_user']) {
            $notificationTitle = 'Pesanan Telah Direfund';
            $notificationMessage = 'Pesanan Anda dengan ID Transaksi ' . $refundData['id_transaksi'] . ' telah ditolak dan sudah direfund';
            
            $insertNotificationQuery = "INSERT INTO notifications_penyewa 
                                       (id_user, id_transaksi, type, title, message, is_read) 
                                       VALUES (?, ?, 'refund_completed', ?, ?, 0)";
            $stmtNotification = $conn->prepare($insertNotificationQuery);
            $stmtNotification->bind_param("isss", 
                $refundData['id_user'], 
                $refundData['id_transaksi'], 
                $notificationTitle, 
                $notificationMessage
            );
            
            if (!$stmtNotification->execute()) {
                error_log("Gagal menambahkan notifikasi refund completed: " . $stmtNotification->error);
                // Jangan throw exception karena refund sudah berhasil, hanya log error notifikasi
            }
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Refund berhasil diselesaikan'
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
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