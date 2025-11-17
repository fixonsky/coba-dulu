<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\check_blacklist_status.php

session_name('penyewa_session');

// Cek apakah session aktif
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

// Cek apakah user login
if (!isset($_SESSION['id_user']) || !isset($_SESSION['id_level']) || $_SESSION['id_level'] != '4') {
    echo json_encode(['success' => true, 'blacklisted' => false, 'message' => 'Not logged in']);
    exit();
}

try {
    // Koneksi database
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";
    $conn = new mysqli($host, $user, $password, $database);

    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    $conn->set_charset("utf8");
    $user_id = $_SESSION['id_user'];

    // Cek status akun di tabel akun_toko
    $checkStatusQuery = "SELECT status FROM akun_toko WHERE id = ?";
    $stmt = $conn->prepare($checkStatusQuery);
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $status = $user_data['status'];

        if ($status === 'Blacklist') {
            // User di-blacklist, hapus session
            session_destroy();
            
            echo json_encode([
                'success' => true, 
                'blacklisted' => true, 
                'message' => 'Akun Anda telah diblokir oleh admin. Anda akan dialihkan ke halaman utama.'
            ]);
        } else {
            echo json_encode([
                'success' => true, 
                'blacklisted' => false, 
                'message' => 'Account is active'
            ]);
        }
    } else {
        echo json_encode([
            'success' => false, 
            'blacklisted' => false, 
            'message' => 'User not found'
        ]);
    }

    $stmt->close();
    $conn->close();

} catch (Exception $e) {
    echo json_encode([
        'success' => false, 
        'blacklisted' => false, 
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?>