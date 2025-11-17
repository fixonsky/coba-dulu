<?php
session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['transaction_id']) || !isset($_POST['provider_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

require_once 'db_connection.php';

try {
    $conn = getDBConnection();
    
    $transaction_id = $_POST['transaction_id'];
    $provider_id = $_POST['provider_id'];
    $user_id = $_SESSION['id_user'];
    
    // Update status hanya untuk transaksi_items dari penyedia tertentu
    $updateQuery = "UPDATE transaksi_items ti 
                    INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                    SET ti.status_item = 'costume_received'
                    WHERE ti.id_transaksi = ? 
                    AND fc.id_user = ? 
                    AND EXISTS (SELECT 1 FROM transaksi t WHERE t.id_transaksi = ? AND t.id_user = ?)
                    AND ti.status_item = 'approved'";
    
    $updateStmt = $conn->prepare($updateQuery);
    $updateStmt->bind_param("siii", $transaction_id, $provider_id, $transaction_id, $user_id);
    
    if ($updateStmt->execute() && $updateStmt->affected_rows > 0) {
        echo json_encode(['success' => true, 'message' => 'Status updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'No items updated or invalid status']);
    }
    
} catch (Exception $e) {
    error_log("Error in update_costume_received_by_provider.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'System error: ' . $e->getMessage()]);
}
?>