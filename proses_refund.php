<?php

// File: proses_refund.php - PERBAIKAN ERROR HANDLING
ini_set('display_errors', 0);  // Jangan tampilkan error di output
error_reporting(E_ALL);

// Set JSON header di awal untuk memastikan output yang benar
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

// Fungsi untuk mengirim response JSON dan exit
function sendJsonResponse($success, $message, $data = null) {
    $response = [
        'success' => $success,
        'message' => $message
    ];
    if ($data !== null) {
        $response['data'] = $data;
    }
    
    echo json_encode($response);
    exit;
}

// Fungsi error handler khusus
function handleError($errno, $errstr, $errfile, $errline) {
    sendJsonResponse(false, "PHP Error: $errstr in $errfile on line $errline");
}

// Set error handler
set_error_handler('handleError');

// Exception handler
set_exception_handler(function($exception) {
    sendJsonResponse(false, 'Exception: ' . $exception->getMessage());
});

try {
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";

    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        sendJsonResponse(false, "Database connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8");

    $checkColumnQuery = "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS 
                        WHERE TABLE_NAME = 'transaksi' 
                        AND COLUMN_NAME = 'status_validasi' 
                        AND TABLE_SCHEMA = ?";
    $stmtCheck = $conn->prepare($checkColumnQuery);
    $stmtCheck->bind_param("s", $database);
    $stmtCheck->execute();
    $result = $stmtCheck->get_result();
    $columnInfo = $result->fetch_assoc();

    if ($columnInfo && strpos($columnInfo['COLUMN_TYPE'], "'refunded'") === false) {
        // Jika 'refunded' tidak ada di enum, tambahkan
        $alterTableQuery = "ALTER TABLE transaksi 
                        MODIFY status_validasi ENUM('pending','approved','rejected','costume_received','provider_rejected','refunded') DEFAULT 'pending'";
        
        if (!$conn->query($alterTableQuery)) {
            throw new Exception('Gagal mengupdate struktur tabel transaksi: ' . $conn->error);
        }
    }
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        sendJsonResponse(false, 'Method tidak diizinkan');
    }
    
    $id_transaksi = isset($_POST['id_transaksi']) ? trim($_POST['id_transaksi']) : '';
    $catatan_refund = isset($_POST['catatan_refund']) ? trim($_POST['catatan_refund']) : '';
    
    if (empty($id_transaksi)) {
        sendJsonResponse(false, 'ID transaksi tidak boleh kosong');
    }
    
    // Validasi file upload
    if (!isset($_FILES['bukti_refund']) || $_FILES['bukti_refund']['error'] !== UPLOAD_ERR_OK) {
        sendJsonResponse(false, 'File bukti refund harus diupload');
    }
    
    $file = $_FILES['bukti_refund'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        sendJsonResponse(false, 'Tipe file tidak diizinkan. Hanya gambar (JPG, PNG, GIF) dan PDF yang diperbolehkan');
    }
    
    if ($file['size'] > $maxSize) {
        sendJsonResponse(false, 'Ukuran file terlalu besar. Maksimal 5MB');
    }
    
    $conn->begin_transaction();
    
    try {
        // 1. Buat tabel refunds jika belum ada
        $createRefundAdminTable = "CREATE TABLE IF NOT EXISTS `refunds_admin` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_transaksi` varchar(10) NOT NULL,
            `bukti_refund_path` varchar(255) NOT NULL,
            `catatan_refund` text,
            `tanggal_refund` timestamp DEFAULT CURRENT_TIMESTAMP,
            `status_refund` enum('processed','completed') DEFAULT 'processed',
            `processed_by` int(11) DEFAULT 1,
            PRIMARY KEY (`id`),
            UNIQUE KEY `unique_admin_refund` (`id_transaksi`),
            KEY `id_transaksi` (`id_transaksi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        if (!$conn->query($createRefundAdminTable)) {
            throw new Exception('Gagal membuat tabel refunds_admin: ' . $conn->error);
        }
        
        // 2. Upload file
        $uploadDir = 'uploads/admin_refunds/'; // Ubah dari 'uploads/refunds/' ke folder khusus admin
        if (!is_dir($uploadDir)) {
            if (!mkdir($uploadDir, 0777, true)) {
                throw new Exception('Gagal membuat direktori upload');
            }
        }
        
        $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = $id_transaksi . '_admin_refund_' . time() . '.' . $fileExtension; // Ubah prefix
        $uploadPath = $uploadDir . $fileName;
        
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new Exception('Gagal mengupload file');
        }
        
        // 3. Simpan data refund
        $insertRefundQuery = "INSERT INTO refunds_admin (id_transaksi, bukti_refund_path, catatan_refund, status_refund) 
                    VALUES (?, ?, ?, 'completed')
                    ON DUPLICATE KEY UPDATE 
                    bukti_refund_path = VALUES(bukti_refund_path),
                    catatan_refund = VALUES(catatan_refund),
                    status_refund = 'completed',
                    tanggal_refund = NOW()";

        $stmt = $conn->prepare($insertRefundQuery); // TAMBAHKAN BARIS INI
        if (!$stmt) {
            throw new Exception('Prepare statement failed: ' . $conn->error);
        }

        $stmt->bind_param("sss", $id_transaksi, $uploadPath, $catatan_refund);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal menyimpan data refund: ' . $stmt->error);
        }
        
        // 4. Update status transaksi menjadi 'refunded'
        $updateTransaksiQuery = "UPDATE transaksi SET status_validasi = 'refunded' WHERE id_transaksi = ?";
        $stmtUpdate = $conn->prepare($updateTransaksiQuery);
        if (!$stmtUpdate) {
            throw new Exception('Prepare update statement failed: ' . $conn->error);
        }
        
        $stmtUpdate->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdate->execute()) {
            throw new Exception('Gagal update status transaksi: ' . $stmtUpdate->error);
        }
        
        $updateRefundRequestQuery = "UPDATE refund_requests SET status_request = 'processed', processed_by = 1, processed_at = NOW() WHERE id_transaksi = ? AND status_request = 'pending'";
        $stmtUpdateRequest = $conn->prepare($updateRefundRequestQuery);
        if ($stmtUpdateRequest) {
            $stmtUpdateRequest->bind_param("s", $id_transaksi);
            $stmtUpdateRequest->execute();
        }

        $conn->commit();
        
        sendJsonResponse(true, 'Refund berhasil diproses', [
            'id_transaksi' => $id_transaksi,
            'file_path' => $uploadPath,
            'catatan' => $catatan_refund
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        
        // Hapus file jika sudah terupload
        if (isset($uploadPath) && file_exists($uploadPath)) {
            unlink($uploadPath);
        }
        
        sendJsonResponse(false, $e->getMessage());
    }
    
} catch (Exception $e) {
    sendJsonResponse(false, $e->getMessage());
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>