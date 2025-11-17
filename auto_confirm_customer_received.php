<?php
/**
 * Auto Confirm Customer Received
 * Script untuk auto-konfirmasi penerimaan kostum oleh customer setelah 2 hari
 * File: auto_confirm_customer_received.php
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Log file
$logFile = __DIR__ . '/auto_confirm_customer.log';

function logMessage($message) {
    global $logFile;
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] $message\n";
    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    echo $logEntry;
}

try {
    logMessage("=== AUTO CONFIRM CUSTOMER RECEIVED START ===");
    
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";

    $conn = new mysqli($host, $user, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }

    // Query untuk mencari pesanan yang perlu auto-konfirmasi
    // Status 'pesanan_diterima_penyewa' + sudah lewat 2 hari + belum dikonfirmasi customer
    $query = "SELECT 
                p.id_pesanan,
                p.id_transaksi,
                p.id_produk,
                p.nama_kostum,
                p.id_penyedia,
                p.updated_at as provider_confirmed_at,
                ti.id_item,
                ti.status_item,
                t.id_user as customer_id,
                ak.nama as customer_name,
                DATEDIFF(NOW(), p.updated_at) as days_passed
              FROM pesanan p
              INNER JOIN transaksi_items ti ON p.id_transaksi = ti.id_transaksi 
                                              AND p.id_produk = ti.id_produk
              INNER JOIN transaksi t ON p.id_transaksi = t.id_transaksi
              LEFT JOIN akun_toko ak ON t.id_user = ak.id
              WHERE p.status = 'pesanan_diterima_penyewa'
                AND (ti.status_item IS NULL OR ti.status_item != 'costume_received')
                AND DATEDIFF(NOW(), p.updated_at) >= 2
                AND (ti.auto_confirmed_customer IS NULL OR ti.auto_confirmed_customer = 0)
              ORDER BY p.updated_at ASC";

    logMessage("Executing query untuk mencari pesanan yang perlu auto-konfirmasi...");
    
    $result = $conn->query($query);
    if (!$result) {
        throw new Exception("Query error: " . $conn->error);
    }

    $processedCount = 0;
    $totalFound = $result->num_rows;
    
    logMessage("Ditemukan $totalFound pesanan yang perlu auto-konfirmasi");

    if ($totalFound > 0) {
        $conn->begin_transaction();
        
        try {
            while ($row = $result->fetch_assoc()) {
                logMessage("Processing pesanan ID: {$row['id_pesanan']}, Transaksi: {$row['id_transaksi']}, Produk: {$row['id_produk']}");
                logMessage("Customer: {$row['customer_name']}, Hari berlalu: {$row['days_passed']}");

                // Update status transaksi_items menjadi 'costume_received'
                $updateQuery = "UPDATE transaksi_items 
                               SET status_item = 'costume_received',
                                   auto_confirmed_customer = 1,
                                   auto_confirmed_customer_at = NOW()
                               WHERE id_transaksi = ? AND id_produk = ?";
                
                $stmt = $conn->prepare($updateQuery);
                $stmt->bind_param("si", $row['id_transaksi'], $row['id_produk']);
                
                if (!$stmt->execute()) {
                    throw new Exception("Failed to update transaksi_items: " . $stmt->error);
                }

                // Buat notifikasi untuk admin
                $notificationTitle = 'Auto-Konfirmasi Penerimaan Kostum oleh Customer';
                $notificationMessage = "Sistem secara otomatis mengkonfirmasi penerimaan kostum '{$row['nama_kostum']}' oleh customer '{$row['customer_name']}' karena sudah lewat 2 hari sejak penyedia konfirmasi. Transaksi: {$row['id_transaksi']}";
                
                $insertNotification = $conn->prepare("
                    INSERT INTO notifications_admin (id_transaksi, id_pesanan, id_user, type, title, message)
                    VALUES (?, ?, ?, 'auto_confirmed_customer_received', ?, ?)
                ");
                
                $insertNotification->bind_param(
                    "siiss", 
                    $row['id_transaksi'], 
                    $row['id_pesanan'],
                    $row['customer_id'],
                    $notificationTitle, 
                    $notificationMessage
                );
                
                if (!$insertNotification->execute()) {
                    logMessage("Warning: Failed to create notification: " . $insertNotification->error);
                }

                $processedCount++;
                logMessage("✓ Berhasil auto-konfirmasi untuk pesanan {$row['id_pesanan']}");
            }
            
            $conn->commit();
            logMessage("✓ Transaction committed successfully");
            
        } catch (Exception $e) {
            $conn->rollback();
            throw $e;
        }
    }

    logMessage("=== AUTO CONFIRM CUSTOMER RECEIVED COMPLETED ===");
    logMessage("Total processed: $processedCount dari $totalFound pesanan");

} catch (Exception $e) {
    logMessage("✗ ERROR: " . $e->getMessage());
    if (isset($conn)) {
        $conn->rollback();
    }
    exit(1);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>