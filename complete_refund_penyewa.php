<?php

header('Content-Type: application/json');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $conn->connect_error]);
    exit();
}

try {
    // Handle form submission with file upload
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['refund_proof'])) {
        $refund_id = $_POST['refund_id'] ?? null;
        $id_transaksi = $_POST['id_transaksi'] ?? null;
        $catatan_refund = $_POST['catatan_refund'] ?? '';
        
        if (!$refund_id) {
            throw new Exception('ID refund tidak valid');
        }
        
        // Validate and upload file
        $file = $_FILES['refund_proof'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('Error uploading file: ' . $file['error']);
        }
        
        // Create upload directory if not exists
        $uploadDir = 'uploads/refunds_penyewa/';
        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                throw new Exception('Gagal membuat direktori upload');
            }
        }
        
        // Generate unique filename
        $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = 'refund_penyewa_' . $refund_id . '_' . time() . '.' . $fileExtension;
        $uploadPath = $uploadDir . $fileName;
        
        // Move uploaded file
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new Exception('Gagal mengunggah file. Periksa izin direktori upload');
        }
        
        // Start transaction
        $conn->begin_transaction();
        
        // Update refund status to processed with uploaded proof
        $updateRefundQuery = "UPDATE refunds_penyewa SET 
                              bukti_refund_path = ?, 
                              catatan_refund = ?, 
                              status_refund = 'processed' 
                              WHERE id = ?";
        $stmt = $conn->prepare($updateRefundQuery);
        $stmt->bind_param("ssi", $uploadPath, $catatan_refund, $refund_id);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal memproses refund: ' . $stmt->error);
        }
        
        if ($stmt->affected_rows === 0) {
            throw new Exception('Data refund tidak ditemukan');
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true, 
            'message' => 'Refund penyewa berhasil diproses!'
        ]);
        
    } else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Handle JSON requests (mark as complete)
        $input = json_decode(file_get_contents('php://input'), true);
        $refund_id = $input['refund_id'] ?? null;
        $action = $input['action'] ?? null;
        
        if (!$refund_id) {
            throw new Exception('ID refund tidak valid');
        }
        
        if ($action === 'mark_complete') {
            // Start transaction
            $conn->begin_transaction();
            
            // Get refund data first
            $getRefundQuery = "SELECT id_transaksi, id_pesanan, id_produk, id_penyewa 
                              FROM refunds_penyewa WHERE id = ?";
            $getStmt = $conn->prepare($getRefundQuery);
            $getStmt->bind_param("i", $refund_id);
            $getStmt->execute();
            $refundData = $getStmt->get_result()->fetch_assoc();
            
            if (!$refundData) {
                throw new Exception('Data refund tidak ditemukan');
            }
            
            // Update refund status to completed
            $updateRefundQuery = "UPDATE refunds_penyewa SET status_refund = 'completed' WHERE id = ?";
            $stmt = $conn->prepare($updateRefundQuery);
            $stmt->bind_param("i", $refund_id);
            
            if (!$stmt->execute()) {
                throw new Exception('Gagal menyelesaikan refund: ' . $stmt->error);
            }
            
            if ($stmt->affected_rows === 0) {
                throw new Exception('Data refund tidak ditemukan');
            }
            
            // **PERBAIKAN UTAMA: Update status item di transaksi_items**
            $updateItemQuery = "UPDATE transaksi_items 
                               SET status_item = 'refund_completed' 
                               WHERE id_transaksi = ? 
                               AND id_produk = ?";
            $updateStmt = $conn->prepare($updateItemQuery);
            $updateStmt->bind_param("si", $refundData['id_transaksi'], $refundData['id_produk']);
            
            if (!$updateStmt->execute()) {
                throw new Exception('Gagal update status item: ' . $updateStmt->error);
            }
            
            $conn->commit();
            
            echo json_encode([
                'success' => true, 
                'message' => 'Refund penyewa berhasil diselesaikan!'
            ]);
        } else {
            throw new Exception('Action tidak valid');
        }
    } else {
        throw new Exception('Method tidak didukung');
    }
    
} catch (Exception $e) {
    if (isset($conn) && $conn->ping()) {
        $conn->rollback();
    }
    http_response_code(400);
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