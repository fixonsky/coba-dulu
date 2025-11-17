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
    
    $transaction_id = $_GET['transaction_id'] ?? '';
    $item_id = $_GET['item_id'] ?? '';
    
    if (empty($transaction_id) || empty($item_id)) {
        throw new Exception('Parameter tidak lengkap');
    }
    
    $query = "SELECT 
                rr.*,
                fc.judul_post as nama_produk,
                dt.name as nama_penyedia,
                ti.quantity,
                ti.harga_satuan
              FROM refund_requests rr
              INNER JOIN form_katalog fc ON rr.id_produk = fc.id
              INNER JOIN data_toko dt ON rr.id_penyedia = dt.id_user
              INNER JOIN transaksi_items ti ON rr.id_item = ti.id_item
              WHERE rr.id_transaksi = ? 
              AND rr.id_item = ? 
              AND rr.id_user = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("sii", $transaction_id, $item_id, $_SESSION['id_user']);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception('Data refund request tidak ditemukan');
    }
    
    $data = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'data' => $data
    ]);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>