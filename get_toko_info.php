<?php
header('Content-Type: application/json');
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Koneksi database
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Koneksi database gagal: ' . $conn->connect_error]);
    exit;
}

if (!isset($_GET['id_peminjaman']) || empty($_GET['id_peminjaman'])) {
    echo json_encode([
        'success' => false, 
        'message' => 'ID peminjaman tidak ditemukan'
    ]);
    exit;
}

$idPeminjaman = $conn->real_escape_string($_GET['id_peminjaman']);

// Query untuk mengambil data toko berdasarkan id_penyedia dari peminjaman
$sql = "SELECT 
            p.id_penyedia,
            dt.username,
            dt.name,
            dt.bank_name,
            dt.account_number,
            dt.account_holder
        FROM peminjaman p
        INNER JOIN data_toko dt ON p.id_penyedia = dt.id_user
        WHERE p.id_peminjaman = ?";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Query prepare failed: ' . $conn->error]);
    exit;
}

$stmt->bind_param("s", $idPeminjaman);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'username' => $row['username'] ?: '-',
        'name' => $row['name'] ?: '-',
        'bank_name' => $row['bank_name'] ?: '-',
        'account_number' => $row['account_number'] ?: '-',
        'account_holder' => $row['account_holder'] ?: '-'
    ]);
} else {
    // Debug: cek data peminjaman
    $debugSql = "SELECT id_peminjaman, id_penyedia FROM peminjaman WHERE id_peminjaman = ?";
    $debugStmt = $conn->prepare($debugSql);
    $debugStmt->bind_param("s", $idPeminjaman);
    $debugStmt->execute();
    $debugResult = $debugStmt->get_result();
    
    if ($debugResult->num_rows > 0) {
        $debugRow = $debugResult->fetch_assoc();
        
        // Cek apakah data toko ada
        $tokoSql = "SELECT id_user, username, name FROM data_toko WHERE id_user = ?";
        $tokoStmt = $conn->prepare($tokoSql);
        $tokoStmt->bind_param("i", $debugRow['id_penyedia']);
        $tokoStmt->execute();
        $tokoResult = $tokoStmt->get_result();
        
        if ($tokoResult->num_rows > 0) {
            echo json_encode([
                'success' => false, 
                'message' => 'Data toko ditemukan tapi query JOIN gagal',
                'debug' => [
                    'id_peminjaman' => $debugRow['id_peminjaman'],
                    'id_penyedia' => $debugRow['id_penyedia'],
                    'toko_exists' => true
                ]
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => 'Data toko tidak ditemukan untuk penyedia ini',
                'debug' => [
                    'id_peminjaman' => $debugRow['id_peminjaman'],
                    'id_penyedia' => $debugRow['id_penyedia'],
                    'toko_exists' => false
                ]
            ]);
        }
        
        $tokoStmt->close();
    } else {
        echo json_encode([
            'success' => false, 
            'message' => 'ID peminjaman tidak ditemukan di database'
        ]);
    }
    
    $debugStmt->close();
}

$stmt->close();
$conn->close();
?>