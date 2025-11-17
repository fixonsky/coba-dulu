<?php

session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'Pengguna belum login.']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Metode request tidak valid.']);
    exit();
}

require_once 'db_connection.php';

try {
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception("Koneksi database gagal.");
    }

    $transaction_id = $_POST['transaction_id'];
    $item_id = $_POST['item_id']; // id_produk
    $user_id = $_SESSION['id_user'];

    // Pastikan tabel customer_return_confirmations ada
    $createTable = "CREATE TABLE IF NOT EXISTS `customer_return_confirmations` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_transaksi` varchar(10) NOT NULL,
        `id_item` int(11) NOT NULL,
        `id_user` int(11) NOT NULL,
        `confirmed_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `unique_customer_return` (`id_transaksi`, `id_item`, `id_user`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    $conn->query($createTable);

    // Cek apakah sudah pernah konfirmasi
    $checkQuery = "SELECT id FROM customer_return_confirmations 
                   WHERE id_transaksi = ? AND id_item = ? AND id_user = ?";
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("sii", $transaction_id, $item_id, $user_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Anda sudah mengkonfirmasi penerimaan kostum ini.']);
        exit();
    }

    // Insert konfirmasi
    $insertQuery = "INSERT INTO customer_return_confirmations (id_transaksi, id_item, id_user) 
                    VALUES (?, ?, ?)";
    $insertStmt = $conn->prepare($insertQuery);
    $insertStmt->bind_param("sii", $transaction_id, $item_id, $user_id);
    
    if ($insertStmt->execute()) {
        // Kirim notifikasi ke penyedia
        $getProviderQuery = "SELECT fc.id_user as provider_id, fc.judul_post as costume_name
                            FROM transaksi_items ti 
                            JOIN form_katalog fc ON ti.id_produk = fc.id 
                            WHERE ti.id_transaksi = ? AND ti.id_item = ?";
        $providerStmt = $conn->prepare($getProviderQuery);
        $providerStmt->bind_param("si", $transaction_id, $item_id);
        $providerStmt->execute();
        $providerResult = $providerStmt->get_result()->fetch_assoc();

        if ($providerResult) {
            // Buat tabel notifikasi penyedia jika belum ada
            $createNotifTable = "CREATE TABLE IF NOT EXISTS `notifications_penyedia` (
                `id` int(11) NOT NULL AUTO_INCREMENT,
                `id_user` int(11) NOT NULL,
                `id_transaksi` varchar(10) DEFAULT NULL,
                `id_pesanan` int(11) DEFAULT NULL,
                `type` varchar(50) NOT NULL,
                `title` varchar(255) NOT NULL,
                `message` text NOT NULL,
                `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
                `is_read` tinyint(1) DEFAULT 0,
                PRIMARY KEY (`id`),
                KEY `id_user` (`id_user`),
                KEY `created_at` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
            $conn->query($createNotifTable);

            // Insert notifikasi
            $notifQuery = "INSERT INTO notifications_penyedia (id_user, id_transaksi, id_pesanan, type, title, message) 
                          VALUES (?, ?, ?, 'customer_confirmed_pickup', 'Penyewa Konfirmasi Penerimaan', 
                          'Penyewa telah mengkonfirmasi bahwa pesanan telah diambil untuk kostum: " . $providerResult['costume_name'] . "')";
            $notifStmt = $conn->prepare($notifQuery);
            $notifStmt->bind_param("isi", $providerResult['provider_id'], $transaction_id, $item_id);
            $notifStmt->execute();
        }

        echo json_encode([
            'success' => true, 
            'message' => 'Konfirmasi berhasil! Penyedia sekarang dapat mengkonfirmasi pengembalian kostum.'
        ]);
    } else {
        throw new Exception("Gagal menyimpan konfirmasi.");
    }

} catch (Exception $e) {
    error_log("Error in confirm_costume_received.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    if ($conn) {
        $conn->close();
    }
}
?>