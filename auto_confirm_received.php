<?php
/**
 * Auto Confirm Costume Received
 * Script untuk otomatis konfirmasi penerimaan kostum setelah 2 hari
 * dari konfirmasi penyedia bahwa pesanan telah diterima penyewa
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Koneksi database
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    
    echo "=== AUTO CONFIRM COSTUME RECEIVED - " . date('Y-m-d H:i:s') . " ===\n";
    
    // Cari transaksi yang perlu auto-konfirmasi
    // Status 'pesanan_diterima_penyewa' + sudah lewat 5 menit + belum dikonfirmasi penyewa
    $query = "SELECT 
                ti.id_transaksi,
                ti.id_item,
                ti.id_produk,
                p.id_pesanan,
                p.updated_at as provider_confirm_time,
                t.id_user as customer_id,
                fc.judul_post as product_name,
                TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) as minutes_passed
              FROM transaksi_items ti
              INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
              INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                  AND ti.id_produk = p.id_produk
              INNER JOIN form_katalog fc ON ti.id_produk = fc.id
              WHERE p.status = 'pesanan_diterima_penyewa'
                AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                AND TIMESTAMPDIFF(MINUTE, p.updated_at, NOW()) >= 5;";
    
    $result = $conn->query($query);
    
    if ($result->num_rows == 0) {
        echo "Tidak ada transaksi yang perlu auto-konfirmasi.\n";
        exit;
    }
    
    echo "Ditemukan " . $result->num_rows . " transaksi yang perlu auto-konfirmasi:\n";
    
    $conn->begin_transaction();
    
    $success_count = 0;
    $error_count = 0;
    
    while ($row = $result->fetch_assoc()) {
        try {
            echo "\nMemproses transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . "\n";
            echo "Produk: " . $row['product_name'] . "\n";
            echo "Menit yang telah berlalu: " . $row['minutes_passed'] . " menit\n";
            
            // Update status transaksi_items menjadi 'costume_received'
            $updateQuery = "UPDATE transaksi_items 
                           SET status_item = 'costume_received',
                               auto_confirmed = 1,
                               auto_confirmed_at = NOW()
                           WHERE id_transaksi = ? AND id_item = ?";
            
            $updateStmt = $conn->prepare($updateQuery);
            $updateStmt->bind_param("si", $row['id_transaksi'], $row['id_item']);
            
            if (!$updateStmt->execute()) {
                throw new Exception("Gagal update status: " . $updateStmt->error);
            }
            
            // Buat notifikasi untuk admin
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
            
            // Insert notifikasi admin
            $title = 'Auto-Konfirmasi Penerimaan Kostum';
            $message = "Sistem telah otomatis mengkonfirmasi penerimaan kostum '{$row['product_name']}' pada transaksi {$row['id_transaksi']} karena sudah lewat 5 menit sejak penyedia konfirmasi.";
            $notificationType = 'auto_confirmed_received';
            
            $insertNotification = $conn->prepare("
                INSERT INTO notifications_admin (id_transaksi, id_pesanan, id_user, type, title, message)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $insertNotification->bind_param(
                "siisss", 
                $row['id_transaksi'], 
                $row['id_pesanan'],
                $row['customer_id'], 
                $notificationType, 
                $title, 
                $message
            );
            
            $insertNotification->execute();
            
            echo "✓ Berhasil auto-konfirmasi transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . "\n";
            $success_count++;
            
        } catch (Exception $e) {
            echo "✗ Error pada transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . ": " . $e->getMessage() . "\n";
            $error_count++;
        }
    }
    
    if ($error_count == 0) {
        $conn->commit();
        echo "\n=== PROSES SELESAI ===\n";
        echo "Berhasil: $success_count transaksi\n";
        echo "Gagal: $error_count transaksi\n";
    } else {
        $conn->rollback();
        echo "\n=== PROSES DIBATALKAN ===\n";
        echo "Ada $error_count error, semua perubahan dibatalkan.\n";
    }
    
} catch (Exception $e) {
    if (isset($conn)) {
        $conn->rollback();
    }
    echo "Error sistem: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>