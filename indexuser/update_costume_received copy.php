<?php
while (ob_get_level()) {
    ob_end_clean();
}
ob_start();

ini_set('display_errors', 0);
error_reporting(0);

session_name('penyewa_session');
session_start();
header('Content-Type: application/json'); // Pastikan header JSON selalu dikirim

require_once 'db_connection.php';

$response = ['success' => false, 'message' => 'Terjadi kesalahan sistem yang tidak diketahui.']; // Respons default

if (!isset($_SESSION['id_user'])) {
    $response['message'] = 'Pengguna belum login.';
    ob_end_clean(); // Bersihkan buffer sebelum output JSON
    echo json_encode($response);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['transaction_id'])) {
    $response['message'] = 'Permintaan tidak valid.';
    ob_end_clean(); // Bersihkan buffer sebelum output JSON
    echo json_encode($response);
    exit();
}

try {
    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception("Koneksi database gagal.");
    }

    $transaction_id = $_POST['transaction_id'];
    $user_id = $_SESSION['id_user'];
    $provider_id = $_POST['provider_id']; // Ini mungkin tidak digunakan langsung di sini tapi tetap diambil
    $item_id = $_POST['item_id']; // Ini adalah id_produk

    // Update status transaksi
    $updateQuery = "UPDATE transaksi_items 
                   SET status_item = 'costume_received'
                   WHERE id_transaksi = ? AND id_item = ?";
    $updateStmt = $conn->prepare($updateQuery);
    if (!$updateStmt) {
        throw new Exception("Gagal menyiapkan pernyataan update: " . $conn->error);
    }
    $updateStmt->bind_param("si", $transaction_id, $item_id);
    
    if (!$updateStmt->execute()) {
        throw new Exception("Gagal mengupdate status transaksi: " . $updateStmt->error);
    }

    // Ambil nama produk dan nama penyewa untuk notifikasi
    // PERBAIKAN: Menambahkan JOIN ke tabel 'transaksi' untuk mendapatkan id_user
    $productQuery = "SELECT 
                        fc.judul_post,
                        ak.nama AS nama_penyewa
                    FROM transaksi_items ti
                    JOIN form_katalog fc ON fc.id = ti.id_produk
                    JOIN transaksi t ON ti.id_transaksi = t.id_transaksi -- Menambahkan join ke tabel transaksi utama
                    JOIN akun_toko ak ON t.id_user = ak.id           -- Mengambil id_user dari tabel transaksi
                    WHERE ti.id_transaksi = ? AND ti.id_item = ?";
    $productStmt = $conn->prepare($productQuery);
    if (!$productStmt) {
        throw new Exception("Gagal menyiapkan pernyataan kueri produk: " . $conn->error);
    }
    $productStmt->bind_param("si", $transaction_id, $item_id);
    $productStmt->execute();
    $productResult = $productStmt->get_result()->fetch_assoc();
    $productName = $productResult['judul_post'] ?? 'kostum';
    $customerName = $productResult['nama_penyewa'] ?? 'Penyewa Tidak Dikenal';

    // Masukkan notifikasi ke tabel notifications_admin
    $createNotificationTable = "
        CREATE TABLE IF NOT EXISTS `notifications_admin` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `id_transaksi` VARCHAR(255) NULL,
            `id_pesanan` INT NULL,
            `id_user` INT NULL,
            `type` VARCHAR(50) NOT NULL,
            `title` VARCHAR(255) NOT NULL,
            `message` TEXT NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `is_read` BOOLEAN DEFAULT FALSE,
            INDEX(`type`),
            INDEX(`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ";
    $conn->query($createNotificationTable);

    $title = 'Penyewa Mengkonfirmasi Penerimaan Kostum';
    $message = "Penyewa '{$customerName}' telah mengkonfirmasi penerimaan kostum '{$productName}' pada transaksi {$transaction_id}.";
    $notificationType = 'customer_confirmed_received';

    $checkExisting = $conn->prepare("
        SELECT id FROM notifications_admin 
        WHERE id_transaksi = ? AND id_pesanan = ? AND type = ? AND id_user = ?
    ");
    $checkExisting->bind_param("siis", $transaction_id, $item_id, $notificationType, $user_id);
    $checkExisting->execute();
    $existingResult = $checkExisting->get_result();
    
    // Hanya insert jika belum ada notifikasi serupa
    if ($existingResult->num_rows == 0) {
        $insertNotification = $conn->prepare("
            INSERT INTO notifications_admin (id_transaksi, id_pesanan, id_user, type, title, message)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        if (!$insertNotification) {
            throw new Exception("Gagal menyiapkan notifikasi: " . $conn->error);
        } else {
            $insertNotification->bind_param(
                "siisss", 
                $transaction_id, 
                $item_id,
                $user_id, 
                $notificationType, 
                $title, 
                $message
            );
            
            if (!$insertNotification->execute()) {
                throw new Exception("Gagal menyimpan notifikasi: " . $insertNotification->error);
            }
        }
    }

    $response = [
        'success' => true,
        'message' => 'Konfirmasi penerimaan kostum berhasil.',
        'productName' => $productName,
        'trigger_admin_refresh' => true 
    ];

} catch (Exception $e) {
    error_log("Error di update_costume_received.php: " . $e->getMessage());
    $response['message'] = $e->getMessage();
} finally {
    ob_end_clean();
    echo json_encode($response);
    if ($conn) {
        $conn->close();
    }
}
?>