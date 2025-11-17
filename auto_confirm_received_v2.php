<?php
/**
 * Auto Confirm Costume Received (Config Version)
 * Script untuk otomatis konfirmasi penerimaan kostum menggunakan konfigurasi
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Load konfigurasi
require_once __DIR__ . '/auto_confirm_config.php';

try {
    $conn = getDatabaseConnection();
    
    $timeDesc = getTimeDescription();
    echo "=== AUTO CONFIRM COSTUME RECEIVED - " . date('Y-m-d H:i:s') . " ===\n";
    echo "Konfigurasi: Auto-konfirmasi setelah $timeDesc\n\n";
    
    logMessage("Memulai proses auto-konfirmasi (durasi: $timeDesc)");
    
    // Cari transaksi yang perlu auto-konfirmasi menggunakan konfigurasi
    $timeCondition = getTimeCondition();
    $timeSelect = getTimeSelectField();
    $timeField = getTimeFieldName();
    
    $query = "SELECT 
                ti.id_transaksi,
                ti.id_item,
                ti.id_produk,
                p.id_pesanan,
                p.updated_at as provider_confirm_time,
                t.id_user as customer_id,
                fc.judul_post as product_name,
                $timeSelect
              FROM transaksi_items ti
              INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
              INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                  AND ti.id_produk = p.id_produk
              INNER JOIN form_katalog fc ON ti.id_produk = fc.id
              WHERE p.status = 'pesanan_diterima_penyewa'
                AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                AND $timeCondition";
    
    $result = $conn->query($query);
    
    if ($result->num_rows == 0) {
        echo "Tidak ada transaksi yang perlu auto-konfirmasi.\n";
        logMessage("Tidak ada transaksi yang perlu auto-konfirmasi");
        exit;
    }
    
    echo "Ditemukan " . $result->num_rows . " transaksi yang perlu auto-konfirmasi:\n";
    logMessage("Ditemukan " . $result->num_rows . " transaksi untuk auto-konfirmasi");
    
    $conn->begin_transaction();
    
    $success_count = 0;
    $error_count = 0;
    
    while ($row = $result->fetch_assoc()) {
        try {
            echo "\nMemproses transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . "\n";
            echo "Produk: " . $row['product_name'] . "\n";
            echo "Waktu berlalu: " . $row[$timeField] . " " . str_replace('_passed', '', $timeField) . "\n";
            
            logMessage("Memproses transaksi {$row['id_transaksi']} - Item {$row['id_item']}");
            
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
            
            // Buat notifikasi untuk admin jika diaktifkan
            if (ENABLE_ADMIN_NOTIFICATION) {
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
                $message = "Sistem telah otomatis mengkonfirmasi penerimaan kostum '{$row['product_name']}' pada transaksi {$row['id_transaksi']} karena sudah lewat $timeDesc sejak penyedia konfirmasi.";
                $notificationType = NOTIFICATION_TYPE;
                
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
            }
            
            echo "✓ Berhasil auto-konfirmasi transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . "\n";
            logMessage("Berhasil auto-konfirmasi transaksi {$row['id_transaksi']} - Item {$row['id_item']}");
            $success_count++;
            
        } catch (Exception $e) {
            echo "✗ Error pada transaksi " . $row['id_transaksi'] . " - Item " . $row['id_item'] . ": " . $e->getMessage() . "\n";
            logMessage("Error pada transaksi {$row['id_transaksi']} - Item {$row['id_item']}: " . $e->getMessage());
            $error_count++;
        }
    }
    
    if ($error_count == 0) {
        $conn->commit();
        echo "\n=== PROSES SELESAI ===\n";
        echo "Berhasil: $success_count transaksi\n";
        echo "Gagal: $error_count transaksi\n";
        logMessage("Proses selesai - Berhasil: $success_count, Gagal: $error_count");
    } else {
        $conn->rollback();
        echo "\n=== PROSES DIBATALKAN ===\n";
        echo "Ada $error_count error, semua perubahan dibatalkan.\n";
        logMessage("Proses dibatalkan karena ada $error_count error");
    }
    
} catch (Exception $e) {
    if (isset($conn)) {
        $conn->rollback();
    }
    echo "Error sistem: " . $e->getMessage() . "\n";
    logMessage("Error sistem: " . $e->getMessage());
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>