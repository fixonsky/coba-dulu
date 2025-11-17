<?php
// File: get_rejection_reason.php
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
    
    if (empty($id_transaksi)) {
        throw new Exception('ID transaksi tidak boleh kosong');
    }
    
    // Cek apakah tabel rejection_reasons ada
    $checkTable = $conn->query("SHOW TABLES LIKE 'rejection_reasons'");
    if ($checkTable->num_rows == 0) {
        throw new Exception('Tabel rejection_reasons tidak ditemukan');
    }
    
    // Ambil semua alasan penolakan untuk transaksi ini
    $query = "SELECT provider_name, product_name, reason, created_at 
              FROM rejection_reasons 
              WHERE id_transaksi = ? 
              ORDER BY created_at DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $id_transaksi);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $reasons = [];
    while ($row = $result->fetch_assoc()) {
        $reasons[] = [
            'provider_name' => $row['provider_name'],
            'product_name' => $row['product_name'],
            'reason' => $row['reason'],
            'created_at' => date('d/m/Y H:i', strtotime($row['created_at']))
        ];
    }
    
    if (empty($reasons)) {
        throw new Exception('Tidak ada alasan penolakan ditemukan untuk transaksi ini');
    }
    
    echo json_encode([
        'success' => true,
        'reasons' => $reasons,
        'count' => count($reasons)
    ]);
    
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