<?php
session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User tidak terautentikasi']);
    exit();
}

require_once 'db_connection.php';

try {
    $conn = getDBConnection();
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Metode request tidak valid');
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!isset($input['transaction_id']) || !isset($input['item_id'])) {
        throw new Exception('Data tidak lengkap');
    }
    
    $transaction_id = trim($input['transaction_id']);
    $item_id = intval($input['item_id']);
    $user_id = $_SESSION['id_user'];
    
    if (empty($transaction_id) || empty($item_id)) {
        throw new Exception('ID transaksi atau item tidak valid');
    }
    
    $conn->begin_transaction();
    
    // Verify transaction dan get data yang diperlukan
    $verifyQuery = "SELECT 
                        ti.id_item, 
                        ti.status_item, 
                        ti.id_produk, 
                        ti.quantity, 
                        ti.harga_satuan,
                        t.status_validasi, 
                        fc.judul_post as nama_produk,
                        fc.id_user as id_penyedia
                    FROM transaksi_items ti
                    INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                    INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                    WHERE ti.id_transaksi = ? 
                    AND ti.id_item = ? 
                    AND t.id_user = ? 
                    AND ti.status_item = 'pending'
                    AND t.status_validasi = 'pending'";
    
    $stmt = $conn->prepare($verifyQuery);
    if (!$stmt) {
        throw new Exception('Error preparing verify query: ' . $conn->error);
    }
    
    $stmt->bind_param("sii", $transaction_id, $item_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('Transaksi tidak ditemukan atau tidak dapat di-refund. Refund hanya bisa dilakukan untuk kostum yang masih menunggu validasi admin.');
    }
    
    $row = $result->fetch_assoc();
    $nama_produk = $row['nama_produk'];
    $id_penyedia = $row['id_penyedia'];
    $refund_amount = $row['quantity'] * $row['harga_satuan'];
    $stmt->close();
    
    // Check if refund request already exists
    $checkExistingQuery = "SELECT id FROM refund_requests WHERE id_transaksi = ? AND id_item = ?";
    $checkStmt = $conn->prepare($checkExistingQuery);
    $checkStmt->bind_param("si", $transaction_id, $item_id);
    $checkStmt->execute();
    
    if ($checkStmt->get_result()->num_rows > 0) {
        throw new Exception('Request refund untuk item ini sudah pernah dibuat sebelumnya.');
    }
    $checkStmt->close();
    
    // INSERT KE TABEL refund_requests - SISTEM BARU (MASUK KE /transaksi.php ADMIN)
    $insertRefundQuery = "INSERT INTO refund_requests (
        id_transaksi, 
        id_item, 
        id_user, 
        id_produk, 
        id_penyedia,
        alasan_refund, 
        refund_amount,
        status_request
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')";

    $refundStmt = $conn->prepare($insertRefundQuery);
    if (!$refundStmt) {
        throw new Exception('Error preparing refund request: ' . $conn->error);
    }

    $alasan_refund = "Penyewa meminta refund untuk kostum: " . $nama_produk . " (Quantity: " . $row['quantity'] . ", Harga Satuan: Rp " . number_format($row['harga_satuan'], 0, ',', '.') . ")";

    // PERBAIKAN: 7 parameter sesuai dengan 7 placeholder (?)
    $refundStmt->bind_param("siiissd", 
        $transaction_id,     // s - varchar
        $item_id,           // i - int  
        $user_id,           // i - int
        $row['id_produk'],  // i - int
        $id_penyedia,       // i - int (BUKAN s)
        $alasan_refund,     // s - text
        $refund_amount      // d - decimal
    );

    if (!$refundStmt->execute()) {
        throw new Exception('Gagal membuat request refund: ' . $refundStmt->error);
    }
    $refundStmt->close();
    
    // Update status_item to 'refund_requested' agar tampil di interface penyewa
    $updateStatusQuery = "UPDATE transaksi_items SET status_item = 'refund_requested' WHERE id_item = ?";
    $updateStmt = $conn->prepare($updateStatusQuery);
    if (!$updateStmt) {
        throw new Exception('Error preparing update query: ' . $conn->error);
    }
    
    $updateStmt->bind_param("i", $item_id);
    if (!$updateStmt->execute()) {
        throw new Exception('Gagal mengupdate status item: ' . $updateStmt->error);
    }
    $updateStmt->close();
    
    $conn->commit();
    
    echo json_encode([
        'success' => true, 
        'message' => "Request refund berhasil dikirim ke admin untuk kostum: {$nama_produk}. Total refund: Rp " . number_format($refund_amount, 0, ',', '.') . ". Silakan tunggu konfirmasi admin di halaman transaksi admin."
    ]);

} catch (Exception $e) {
    if ($conn && $conn->ping()) {
        $conn->rollback();
    }
    error_log("Error in request_refund.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    if (isset($conn) && $conn->ping()) {
        $conn->close();
    }
}
?>