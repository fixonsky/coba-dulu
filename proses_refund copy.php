<?php
// File: proses_refund.php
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
    
    $id_transaksi = isset($_POST['id_transaksi']) ? trim($_POST['id_transaksi']) : '';
    $catatan_refund = isset($_POST['catatan_refund']) ? trim($_POST['catatan_refund']) : '';
    
    if (empty($id_transaksi)) {
        throw new Exception('ID transaksi tidak boleh kosong');
    }
    
    // Validasi file upload
    if (!isset($_FILES['bukti_refund']) || $_FILES['bukti_refund']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File bukti refund harus diupload');
    }
    
    $file = $_FILES['bukti_refund'];
    $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'application/pdf'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Tipe file tidak diizinkan. Hanya gambar (JPG, PNG, GIF) dan PDF yang diperbolehkan');
    }
    
    if ($file['size'] > $maxSize) {
        throw new Exception('Ukuran file terlalu besar. Maksimal 5MB');
    }
    
    $conn->begin_transaction();
    
    try {
        // 1. Buat tabel refunds jika belum ada
        $createRefundTable = "CREATE TABLE IF NOT EXISTS `refunds` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_transaksi` varchar(10) NOT NULL,
            `bukti_refund_path` varchar(255) NOT NULL,
            `catatan_refund` text,
            `tanggal_refund` timestamp DEFAULT CURRENT_TIMESTAMP,
            `status_refund` enum('processed','completed') DEFAULT 'processed',
            PRIMARY KEY (`id`),
            KEY `id_transaksi` (`id_transaksi`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($createRefundTable);
        
        // 2. Upload file
        $uploadDir = 'uploads/refunds/';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0777, true);
        }
        
        $fileExtension = pathinfo($file['name'], PATHINFO_EXTENSION);
        $fileName = $id_transaksi . '_refund_' . time() . '.' . $fileExtension;
        $uploadPath = $uploadDir . $fileName;
        
        if (!move_uploaded_file($file['tmp_name'], $uploadPath)) {
            throw new Exception('Gagal mengupload file');
        }
        
        // 3. Simpan data refund
        $insertRefundQuery = "INSERT INTO refunds (id_transaksi, bukti_refund_path, catatan_refund) 
                             VALUES (?, ?, ?)";
        $stmt = $conn->prepare($insertRefundQuery);
        $stmt->bind_param("sss", $id_transaksi, $uploadPath, $catatan_refund);
        
        if (!$stmt->execute()) {
            throw new Exception('Gagal menyimpan data refund: ' . $stmt->error);
        }
        
        // 4. Update status transaksi menjadi 'refunded'
        $updateTransaksiQuery = "UPDATE transaksi SET status_validasi = 'refunded' WHERE id_transaksi = ?";
        $stmtUpdate = $conn->prepare($updateTransaksiQuery);
        $stmtUpdate->bind_param("s", $id_transaksi);
        
        if (!$stmtUpdate->execute()) {
            throw new Exception('Gagal update status transaksi: ' . $stmtUpdate->error);
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Refund berhasil diproses',
            'data' => [
                'id_transaksi' => $id_transaksi,
                'file_path' => $uploadPath,
                'catatan' => $catatan_refund
            ]
        ]);
        
    } catch (Exception $e) {
        $conn->rollback();
        
        // Hapus file jika sudah terupload
        if (isset($uploadPath) && file_exists($uploadPath)) {
            unlink($uploadPath);
        }
        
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