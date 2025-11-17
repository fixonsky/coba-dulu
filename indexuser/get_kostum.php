<?php
session_start();
if (session_status() !== PHP_SESSION_ACTIVE) {
    die("Session failed to start.");
}

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if (isset($_GET['id'])) {
    $kostumId = $_GET['id'];
    $query = "SELECT id, judul_post, kategori, series, karakter, ukuran, gender, harga_sewa, 
                     SUBSTRING_INDEX(foto_kostum, ',', 1) AS foto_kostum 
              FROM form_katalog 
              WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $kostumId);
    $stmt->execute();
    $result = $stmt->get_result();
    $kostum = $result->fetch_assoc();

    if ($kostum) {
        // Pisahkan foto jika multiple (dipisah dengan koma)
        $foto_kostum = explode(',', $kostum['foto_kostum']);
        $kostum['foto_kostum_array'] = $foto_kostum;
        echo json_encode($kostum);
    } else {
        echo json_encode(['error' => 'Kostum tidak ditemukan']);
    }
} else {
    echo json_encode(['error' => 'ID tidak valid']);
}
?>