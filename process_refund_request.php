<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Koneksi database gagal']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Metode request tidak valid']);
    exit();
}

try {
    $id_transaksi = $_POST['id_transaksi'] ?? '';
    $action = $_POST['action'] ?? ''; // 'approve' or 'reject'
    
    if (empty($id_transaksi) || empty($action)) {
        throw new Exception('Data tidak lengkap');
    }
    
    $conn->begin_transaction();
    
    if ($action === 'approve') {
        // Get refund requests for this transaction (PERBAIKAN: gunakan struktur yang benar)
        $getRequestsQuery = "SELECT 
                                rr.*, 
                                fc.judul_post as nama_produk, 
                                ti.harga_satuan, 
                                ti.quantity,
                                t.nama_lengkap as nama_penyewa
                            FROM refund_requests rr
                            INNER JOIN transaksi_items ti ON rr.id_item = ti.id_item
                            INNER JOIN form_katalog fc ON rr.id_produk = fc.id
                            INNER JOIN transaksi t ON rr.id_transaksi = t.id_transaksi
                            WHERE rr.id_transaksi = ? AND rr.status_request = 'pending'";
        
        $stmtGet = $conn->prepare($getRequestsQuery);
        $stmtGet->bind_param("s", $id_transaksi);
        $stmtGet->execute();
        $requestsResult = $stmtGet->get_result();
        
        if ($requestsResult->num_rows === 0) {
            throw new Exception('Tidak ada request refund yang pending untuk transaksi ini');
        }
        
        // Process each refund request
        while ($request = $requestsResult->fetch_assoc()) {
            // Create refund record (PERBAIKAN: sesuaikan dengan struktur tabel refunds yang ada)
            $insertRefundQuery = "INSERT INTO refunds (
                id_transaksi, 
                id_pesanan, 
                id_produk, 
                id_penyedia, 
                bukti_refund_path, 
                catatan_refund, 
                status_refund, 
                tanggal_refund
            ) VALUES (?, NULL, ?, ?, '', ?, 'processed', NOW())";
            
            $catatan_refund = "Refund disetujui admin untuk kostum: " . $request['nama_produk'] . 
                             " (Qty: " . $request['quantity'] . 
                             ", Harga: Rp " . number_format($request['harga_satuan'], 0, ',', '.') . 
                             ", Total: Rp " . number_format($request['refund_amount'], 0, ',', '.') . ")";
            
            $stmtRefund = $conn->prepare($insertRefundQuery);
            $stmtRefund->bind_param("siss", 
                $request['id_transaksi'], 
                $request['id_produk'], 
                $request['id_penyedia'], 
                $catatan_refund
            );
            
            if (!$stmtRefund->execute()) {
                throw new Exception('Gagal membuat record refund: ' . $stmtRefund->error);
            }
            
            // Update item status to refund_processed
            $updateItemQuery = "UPDATE transaksi_items SET status_item = 'refund_processed' WHERE id_item = ?";
            $stmtUpdateItem = $conn->prepare($updateItemQuery);
            $stmtUpdateItem->bind_param("i", $request['id_item']);
            
            if (!$stmtUpdateItem->execute()) {
                throw new Exception('Gagal update status item: ' . $stmtUpdateItem->error);
            }
            
            // Update refund request status to approved
            $updateRequestQuery = "UPDATE refund_requests 
                                  SET status_request = 'approved', 
                                      processed_at = NOW(),
                                      admin_notes = 'Request refund disetujui dan telah diproses ke tabel refunds'
                                  WHERE id = ?";
            $stmtUpdateRequest = $conn->prepare($updateRequestQuery);
            $stmtUpdateRequest->bind_param("i", $request['id']);
            
            if (!$stmtUpdateRequest->execute()) {
                throw new Exception('Gagal update status request: ' . $stmtUpdateRequest->error);
            }
        }
        
        // Create notification for customer (PERBAIKAN: gunakan id_user yang benar)
        $getCustomerQuery = "SELECT id_user, nama_lengkap FROM transaksi WHERE id_transaksi = ?";
        $stmtCustomer = $conn->prepare($getCustomerQuery);
        $stmtCustomer->bind_param("s", $id_transaksi);
        $stmtCustomer->execute();
        $customerData = $stmtCustomer->get_result()->fetch_assoc();
        
        if ($customerData) {
            // Create notification table if not exists
            $createNotificationTable = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_user` int(11) NOT NULL,
                `title` varchar(255) NOT NULL,
                `message` text NOT NULL,
                `type` varchar(50) NOT NULL DEFAULT 'info',
                `is_read` tinyint(1) NOT NULL DEFAULT 0,
                `id_transaksi` varchar(6) DEFAULT NULL,
                `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `id_user` (`id_user`),
                CONSTRAINT `fk_notifications_penyewa_user` 
                FOREIGN KEY (`id_user`) REFERENCES `akun_toko` (`id`) 
                ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci";
            
            $conn->query($createNotificationTable);
            
            // Insert notification
            $insertNotifQuery = "INSERT INTO notifications_penyewa (id_user, title, message, type, id_transaksi) 
                                VALUES (?, 'Request Refund Disetujui', ?, 'success', ?)";
            
            $notifMessage = "Request refund Anda untuk transaksi {$id_transaksi} telah disetujui oleh admin. Refund senilai Rp " . 
                           number_format($request['refund_amount'], 0, ',', '.') . " akan diproses segera.";
            
            $stmtNotif = $conn->prepare($insertNotifQuery);
            $stmtNotif->bind_param("iss", $customerData['id_user'], $notifMessage, $id_transaksi);
            $stmtNotif->execute();
        }
        
        $message = 'Request refund berhasil disetujui dan akan diproses';
        
    } elseif ($action === 'reject') {
        // Update all pending refund requests to rejected
        $updateRequestQuery = "UPDATE refund_requests 
                              SET status_request = 'rejected', 
                                  processed_at = NOW(),
                                  admin_notes = 'Request refund ditolak oleh admin'
                              WHERE id_transaksi = ? AND status_request = 'pending'";
        $stmtUpdateRequest = $conn->prepare($updateRequestQuery);
        $stmtUpdateRequest->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdateRequest->execute()) {
            throw new Exception('Gagal menolak request refund: ' . $stmtUpdateRequest->error);
        }
        
        // Update item status back to pending
        $updateItemQuery = "UPDATE transaksi_items ti 
                           INNER JOIN refund_requests rr ON ti.id_item = rr.id_item 
                           SET ti.status_item = 'pending' 
                           WHERE rr.id_transaksi = ? AND rr.status_request = 'rejected'";
        $stmtUpdateItem = $conn->prepare($updateItemQuery);
        $stmtUpdateItem->bind_param("s", $id_transaksi);
        $stmtUpdateItem->execute();
        
        // Create notification for customer
        $getCustomerQuery = "SELECT id_user, nama_lengkap FROM transaksi WHERE id_transaksi = ?";
        $stmtCustomer = $conn->prepare($getCustomerQuery);
        $stmtCustomer->bind_param("s", $id_transaksi);
        $stmtCustomer->execute();
        $customerData = $stmtCustomer->get_result()->fetch_assoc();
        
        if ($customerData) {
            $insertNotifQuery = "INSERT INTO notifications_penyewa (id_user, title, message, type, id_transaksi) 
                                VALUES (?, 'Request Refund Ditolak', ?, 'warning', ?)";
            
            $notifMessage = "Request refund Anda untuk transaksi {$id_transaksi} telah ditolak oleh admin. Transaksi akan dilanjutkan untuk proses validasi. Silakan hubungi admin untuk informasi lebih lanjut.";
            
            $stmtNotif = $conn->prepare($insertNotifQuery);
            $stmtNotif->bind_param("iss", $customerData['id_user'], $notifMessage, $id_transaksi);
            $stmtNotif->execute();
        }
        
        $message = 'Request refund berhasil ditolak. Transaksi dapat dilanjutkan untuk validasi.';
    }
    
    $conn->commit();
    echo json_encode(['success' => true, 'message' => $message]);
    
} catch (Exception $e) {
    if ($conn && $conn->ping()) {
        $conn->rollback();
    }
    error_log("Error in process_refund_request.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    if (isset($conn) && $conn->ping()) {
        $conn->close();
    }
}
?>