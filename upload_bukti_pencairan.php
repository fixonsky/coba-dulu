<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\upload_bukti_pencairan.php
header('Content-Type: application/json');

// Database connection
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    exit();
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Method tidak diizinkan');
    }

    $id_peminjaman = $_POST['id_peminjaman'] ?? '';
    $keterangan = $_POST['keterangan'] ?? '';

    if (empty($id_peminjaman)) {
        throw new Exception('ID peminjaman tidak valid');
    }

    if (!isset($_FILES['bukti_file']) || $_FILES['bukti_file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File bukti harus diupload');
    }

    $file = $_FILES['bukti_file'];
    
    // Validate file
    $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
    if (!in_array($file['type'], $allowedTypes)) {
        throw new Exception('Format file tidak didukung. Gunakan JPG, PNG, atau PDF');
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        throw new Exception('Ukuran file terlalu besar. Maksimal 5MB');
    }

    // Create upload directory
    $uploadDir = 'uploads/bukti_pencairan/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0777, true);
    }

    // Generate unique filename
    $fileExtension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $fileName = 'bukti_pencairan_' . $id_peminjaman . '_' . time() . '.' . $fileExtension;
    $filePath = $uploadDir . $fileName;

    // Upload file
    if (!move_uploaded_file($file['tmp_name'], $filePath)) {
        throw new Exception('Gagal mengupload file');
    }

    // Update database
    $stmt = $conn->prepare("UPDATE peminjaman SET bukti_pencairan_dana = ?, keterangan_bukti = ? WHERE id_peminjaman = ?");
    $stmt->bind_param("sss", $filePath, $keterangan, $id_peminjaman);

    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Bukti berhasil diupload']);
    } else {
        throw new Exception('Gagal menyimpan data ke database');
    }

} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>