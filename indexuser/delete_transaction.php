<?php
session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['transaction_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8");

    $transaction_id = $_POST['transaction_id'];
    $user_id = $_SESSION['id_user'];
    
    // Start transaction
    $conn->begin_transaction();
    
    try {
        // Verify transaction belongs to current user
        $checkQuery = "SELECT id_transaksi, status_validasi, payment_proof_path FROM transaksi 
                       WHERE id_transaksi = ? AND id_user = ?";
        $checkStmt = $conn->prepare($checkQuery);
        $checkStmt->bind_param("si", $transaction_id, $user_id);
        $checkStmt->execute();
        $result = $checkStmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception('Transaksi tidak ditemukan atau tidak dapat dihapus');
        }
        
        $row = $result->fetch_assoc();
        $payment_proof_path = $row['payment_proof_path'];
        
        // Delete related records first (to maintain referential integrity)
        
        // 1. Delete from pesanan table if exists
        $deletePesananQuery = "DELETE FROM pesanan WHERE id_transaksi = ?";
        $deletePesananStmt = $conn->prepare($deletePesananQuery);
        $deletePesananStmt->bind_param("s", $transaction_id);
        $deletePesananStmt->execute();
        
        // 2. Delete from transaksi_items table if exists
        $deleteItemsQuery = "DELETE FROM transaksi_items WHERE id_transaksi = ?";
        $deleteItemsStmt = $conn->prepare($deleteItemsQuery);
        $deleteItemsStmt->bind_param("s", $transaction_id);
        $deleteItemsStmt->execute();
        
        // 3. Delete from transaksi table
        $deleteTransaksiQuery = "DELETE FROM transaksi WHERE id_transaksi = ? AND id_user = ?";
        $deleteTransaksiStmt = $conn->prepare($deleteTransaksiQuery);
        $deleteTransaksiStmt->bind_param("si", $transaction_id, $user_id);
        $deleteTransaksiStmt->execute();
        
        if ($deleteTransaksiStmt->affected_rows === 0) {
            throw new Exception('Gagal menghapus transaksi');
        }
        
        // Delete payment proof file if exists
        if (!empty($payment_proof_path) && file_exists($payment_proof_path)) {
            if (!unlink($payment_proof_path)) {
                // Log error but don't fail the transaction
                error_log("Failed to delete payment proof file: " . $payment_proof_path);
            }
        }
        
        // Commit transaction
        $conn->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Transaksi berhasil dihapus',
            'deleted_id' => $transaction_id
        ]);
        
    } catch (Exception $e) {
        // Rollback transaction
        $conn->rollback();
        throw $e;
    }
    
    $conn->close();
    
} catch (Exception $e) {
    error_log("Error in delete_transaction.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>