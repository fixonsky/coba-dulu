<?php

session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'Session tidak valid']);
    exit();
}

require_once 'db_connection.php';
$conn = getDBConnection();

$transaction_id = $_GET['transaction_id'] ?? '';
$refund_id = $_GET['refund_id'] ?? '';
$user_id = $_SESSION['id_user'];

try {
    if (empty($transaction_id) || empty($refund_id)) {
        throw new Exception('Parameter tidak lengkap');
    }

    $query = "SELECT 
        rp.id,
        rp.id_transaksi,
        rp.id_produk,
        rp.bukti_refund_path,
        rp.catatan_refund,
        rp.tanggal_refund,
        rp.status_refund,
        fc.judul_post as nama_produk,
        dt.name as nama_penyedia
    FROM refunds_penyewa rp
    LEFT JOIN form_katalog fc ON rp.id_produk = fc.id
    LEFT JOIN data_toko dt ON rp.id_penyedia = dt.id_user
    WHERE rp.id = ? 
    AND rp.id_transaksi = ? 
    AND rp.id_penyewa = ?";

    $stmt = $conn->prepare($query);
    $stmt->bind_param("isi", $refund_id, $transaction_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Data refund tidak ditemukan');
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