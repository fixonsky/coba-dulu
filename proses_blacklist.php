<?php

session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database connection
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

header('Content-Type: application/json');

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8");

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method.');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if ($input === null) {
        // Fallback untuk form data biasa
        $input = $_POST;
    }

    // Validasi input - menggunakan $_POST langsung
    if (empty($_POST['username_penyewa']) || empty($_POST['reason'])) {
        throw new Exception('Username penyewa dan alasan blacklist harus diisi.');
    }

    $usernamePenyewa = trim($_POST['username_penyewa']);
    $reason = trim($_POST['reason']);
    $idLaporan = $_POST['id_laporan'] ?? null;

    // STRATEGI SEDERHANA: Cari di user_profiles saja
    $findUserQuery = "SELECT user_id, username FROM user_profiles WHERE username = ?";
    $stmt = $conn->prepare($findUserQuery);
    $stmt->bind_param("s", $usernamePenyewa);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        $stmt->close();
        
        // FALLBACK: Cari berdasarkan nama di akun_toko (tanpa username)
        $findUserQuery2 = "SELECT id as user_id, nama FROM akun_toko WHERE nama = ? OR email = ?";
        $stmt = $conn->prepare($findUserQuery2);
        $stmt->bind_param("ss", $usernamePenyewa, $usernamePenyewa);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            throw new Exception("User dengan identifier '$usernamePenyewa' tidak ditemukan. Data yang dicari: '$usernamePenyewa'");
        }
    }

    $userData = $result->fetch_assoc();
    $userId = $userData['user_id'];
    $stmt->close();

    $conn->begin_transaction();

    try {
        // Pastikan enum 'Blacklist' ada di akun_toko
        $addEnumQuery = "ALTER TABLE akun_toko MODIFY COLUMN status ENUM('Menunggu Konfirmasi Admin', 'Diverifikasi', 'Blacklist') DEFAULT 'Menunggu Konfirmasi Admin'";
        $conn->query($addEnumQuery);

        // Update status akun menjadi 'Blacklist'
        $updateStatusQuery = "UPDATE akun_toko SET status = 'Blacklist' WHERE id = ?";
        $stmt = $conn->prepare($updateStatusQuery);
        $stmt->bind_param("i", $userId);
        
        if (!$stmt->execute()) {
            throw new Exception("Gagal mengupdate status akun: " . $stmt->error);
        }
        
        if ($stmt->affected_rows === 0) {
            throw new Exception("User dengan ID '$userId' tidak ditemukan di tabel akun_toko atau status sudah Blacklist.");
        }
        
        $stmt->close();

        // Buat tabel blacklist_log jika belum ada
        $createLogTable = "CREATE TABLE IF NOT EXISTS blacklist_log (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            username VARCHAR(100) NOT NULL,
            reason TEXT NOT NULL,
            id_laporan VARCHAR(50),
            blacklisted_by VARCHAR(100) DEFAULT 'admin',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_id (user_id),
            INDEX idx_username (username)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($createLogTable);

        // Insert log blacklist
        $insertLogQuery = "INSERT INTO blacklist_log (user_id, username, reason, id_laporan) VALUES (?, ?, ?, ?)";
        $stmt = $conn->prepare($insertLogQuery);
        $stmt->bind_param("isss", $userId, $usernamePenyewa, $reason, $idLaporan);
        
        if (!$stmt->execute()) {
            throw new Exception("Gagal mencatat log blacklist: " . $stmt->error);
        }
        
        $stmt->close();

        // Update status laporan jika ada id_laporan
        if ($idLaporan) {
            $updateLaporanQuery = "UPDATE laporan SET status_laporan = 'Resolved - Blacklisted' WHERE id_laporan = ?";
            $stmt = $conn->prepare($updateLaporanQuery);
            $stmt->bind_param("s", $idLaporan);
            $stmt->execute();
            $stmt->close();
        }

        $conn->commit();

        echo json_encode([
            'success' => true,
            'message' => "User '$usernamePenyewa' berhasil di-blacklist.",
            'data' => [
                'user_id' => $userId,
                'username' => $usernamePenyewa,
                'reason' => $reason,
                'id_laporan' => $idLaporan
            ]
        ]);

    } catch (Exception $e) {
        $conn->rollback();
        throw $e;
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Terjadi kesalahan: ' . $e->getMessage(),
        'debug' => [
            'username_received' => $_POST['username_penyewa'] ?? 'null',
            'reason_received' => $_POST['reason'] ?? 'null',
            'id_laporan_received' => $_POST['id_laporan'] ?? 'null'
        ]
    ]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>