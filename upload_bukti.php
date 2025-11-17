<?php
header('Content-Type: application/json');

// Pastikan koneksi database ada di sini, jika tidak, salin dari peminjaman.php
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $conn->connect_error]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_bukti'])) {
    try {
        $id_peminjaman = $_POST['id_peminjaman'];
        $file = $_FILES['bukti_cair_file'];

        if ($file['error'] === UPLOAD_ERR_OK) {
            $file_name = uniqid() . '_' . basename($file['name']);
            $target_dir = "uploads/";
            $target_file = $target_dir . $file_name;

            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true);
            }

            if (move_uploaded_file($file['tmp_name'], $target_file)) {
                $stmt = $conn->prepare("UPDATE peminjaman SET status_peminjaman = 'cair', bukti_cair = ? WHERE id_peminjaman = ?");
                
                if (!$stmt) {
                    throw new Exception("Gagal menyiapkan statement: " . $conn->error);
                }
                
                $stmt->bind_param("ss", $file_name, $id_peminjaman);
                
                if ($stmt->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Bukti berhasil diunggah dan status diperbarui.']);
                } else {
                    throw new Exception("Gagal memperbarui database: " . $stmt->error);
                }
                $stmt->close();
            } else {
                throw new Exception('Gagal mengunggah file. Pastikan folder uploads ada dan memiliki izin tulis.');
            }
        } else {
            throw new Exception('Terjadi kesalahan saat unggah file: ' . $file['error']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Kesalahan server: ' . $e->getMessage()]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Permintaan tidak valid.']);
}

exit;
?>