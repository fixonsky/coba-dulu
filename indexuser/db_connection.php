<?php
function getDBConnection() {
    // Sesuaikan dengan konfigurasi database Anda
    $host = 'localhost';
    $user = 'root';       // Username database (default XAMPP: root)
    $pass = 'password123';           // Password database (default XAMPP kosong)
    $db = 'daftar_akun'; // Nama database Anda
    
    // Membuat koneksi
    $conn = new mysqli($host, $user, $pass, $db);
    
    // Cek koneksi
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }
    
    // Set charset untuk menghindari masalah encoding
    $conn->set_charset("utf8");
    
    return $conn;
}

function addAdminNotification($conn, $type, $title, $message, $id_transaksi = null, $id_pesanan = null, $id_user = null, $id_produk = null) {
    // Create notifications_admin table if it doesn't exist
    $createNotificationTable = "CREATE TABLE IF NOT EXISTS `notifications_admin` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `type` varchar(100) NOT NULL,
        `title` varchar(255) NOT NULL,
        `message` text NOT NULL,
        `id_transaksi` varchar(10) DEFAULT NULL,
        `id_pesanan` int(11) DEFAULT NULL,
        `id_user` int(11) DEFAULT NULL,
        `id_produk` int(11) DEFAULT NULL,
        `is_read` tinyint(1) DEFAULT 0,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $conn->query($createNotificationTable);

    $stmt = $conn->prepare("INSERT INTO notifications_admin (type, title, message, id_transaksi, id_pesanan, id_user, id_produk) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        error_log("Prepare failed: " . $conn->error);
        return false;
    }
    $stmt->bind_param("sssisis", $type, $title, $message, $id_transaksi, $id_pesanan, $id_user, $id_produk);
    $success = $stmt->execute();
    if (!$success) {
        error_log("Execute failed: " . $stmt->error);
    }
    $stmt->close();
    return $success;
}
?>


