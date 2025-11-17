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