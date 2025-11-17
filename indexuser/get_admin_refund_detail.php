<?php

session_name('penyewa_session');
session_start();

// Check if user is logged in
if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User tidak login']);
    exit;
}

require_once 'db_connection.php';

$conn = getDBConnection();
$user_id = $_SESSION['id_user'];

if (!isset($_GET['id_transaksi']) || !isset($_GET['refund_id'])) {
    echo json_encode(['success' => false, 'message' => 'Parameter tidak lengkap']);
    exit;
}

$id_transaksi = $_GET['id_transaksi'];
$refund_id = $_GET['refund_id'];

try {
    // Query untuk mengambil detail refund admin dengan verifikasi user
    $query = "SELECT 
        r.id,
        r.id_transaksi,
        r.bukti_refund_path,
        r.catatan_refund,
        r.tanggal_refund,
        r.status_refund,
        fc.judul_post as nama_kostum
    FROM refunds_admin r
    INNER JOIN transaksi t ON r.id_transaksi = t.id_transaksi
    LEFT JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
    LEFT JOIN form_katalog fc ON ti.id_produk = fc.id
    WHERE r.id = ? 
      AND r.id_transaksi = ? 
      AND t.id_user = ?
      AND r.status_refund = 'processed'";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("isi", $refund_id, $id_transaksi, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        // Format tanggal
        $row['tanggal_refund'] = date('d/m/Y H:i', strtotime($row['tanggal_refund']));
        
        // Perbaiki path relatif untuk akses dari folder indexuser
        if (!empty($row['bukti_refund_path'])) {
            // Jika path sudah lengkap (dimulai dengan uploads/), tambahkan ../
            if (strpos($row['bukti_refund_path'], 'uploads/') === 0) {
                $row['bukti_refund_path'] = '../' . $row['bukti_refund_path'];
            }
            // Jika path relatif tanpa uploads/, tambahkan ../uploads/
            elseif (!strpos($row['bukti_refund_path'], '../')) {
                $row['bukti_refund_path'] = '../uploads/' . basename($row['bukti_refund_path']);
            }
        }
        
        echo json_encode([
            'success' => true,
            'refund' => $row
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Data refund tidak ditemukan']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan: ' . $e->getMessage()]);
}

$conn->close();
?>