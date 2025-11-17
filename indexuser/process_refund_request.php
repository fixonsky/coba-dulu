<?php

session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['id_user'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db_connection.php';

$conn = getDBConnection();
$user_id = $_SESSION['id_user'];

if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    
    error_log("Received input: " . print_r($input, true));

    $transactionId = $input['transactionId'];
    $itemId = $input['itemId'];

    error_log("Transaction ID: $transactionId, Item ID: $itemId, User ID: $user_id");

    try {
        // Get transaction and item details
        $stmt = $conn->prepare("
            SELECT 
                ti.id_produk,
                ti.harga_satuan,
                t.total_harga,
                p.id_pesanan,
                fc.id_user as id_penyedia
            FROM transaksi_items ti
            INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
            LEFT JOIN pesanan p ON t.id_transaksi = p.id_transaksi AND ti.id_produk = p.id_produk
            LEFT JOIN form_katalog fc ON ti.id_produk = fc.id
            WHERE ti.id_transaksi = ? AND ti.id_item = ? AND t.id_user = ?
        ");
        
        $stmt->bind_param("sii", $transactionId, $itemId, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception('Data transaksi tidak ditemukan');
        }
        
        $data = $result->fetch_assoc();
        
        // Check if refund already exists in refunds_penyewa table
        $checkStmt = $conn->prepare("
            SELECT id FROM refunds_penyewa 
            WHERE id_transaksi = ? AND id_pesanan = ? AND id_produk = ? AND id_penyewa = ?
        ");
        $checkStmt->bind_param("siii", $transactionId, $data['id_pesanan'], $data['id_produk'], $user_id);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        
        if ($checkResult->num_rows > 0) {
            throw new Exception('Permintaan refund untuk item ini sudah ada');
        }
        
        // Insert refund request into refunds_penyewa table
        $insertStmt = $conn->prepare("
            INSERT INTO refunds_penyewa (
                id_transaksi, 
                id_pesanan, 
                id_produk, 
                id_penyedia, 
                id_penyewa,
                catatan_refund, 
                status_refund
            ) VALUES (?, ?, ?, ?, ?, 'Permintaan refund dari penyewa', 'requested')
        ");
        
        $insertStmt->bind_param("siiii", 
            $transactionId, 
            $data['id_pesanan'], 
            $data['id_produk'], 
            $data['id_penyedia'],
            $user_id
        );
        
        if ($insertStmt->execute()) {
            // Update item status to 'refund_requested'
            $updateStmt = $conn->prepare("
                UPDATE transaksi_items 
                SET status_item = 'refund_requested' 
                WHERE id_transaksi = ? AND id_item = ?
            ");
            $updateStmt->bind_param("si", $transactionId, $itemId);
            $updateSuccess = $updateStmt->execute();
            
            if ($updateSuccess) {
                echo json_encode(['success' => true, 'message' => 'Permintaan refund berhasil diajukan']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Refund berhasil disimpan, tetapi gagal update status item: ' . $conn->error]);
            }
        } else {
            throw new Exception('Gagal menyimpan permintaan refund: ' . $insertStmt->error);
        }
        
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}

$conn->close();
?>