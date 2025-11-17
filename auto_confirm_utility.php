<?php
/**
 * Utility: Reset Auto Confirm System
 * Script utilitas untuk reset atau cleanup sistem auto-konfirmasi
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Koneksi database
$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

if (!isset($argv[1])) {
    echo "=== AUTO CONFIRM UTILITY ===\n";
    echo "Usage: php auto_confirm_utility.php [command]\n\n";
    echo "Available commands:\n";
    echo "  reset-flags     - Reset semua flag auto_confirmed menjadi 0\n";
    echo "  clear-notif     - Hapus notifikasi auto-confirm dari admin\n";
    echo "  show-stats      - Tampilkan statistik auto-confirm\n";
    echo "  force-confirm   - Paksa konfirmasi semua yang eligible (USE WITH CAUTION!)\n";
    echo "  rollback-today  - Rollback auto-confirm yang dilakukan hari ini\n";
    exit;
}

$command = $argv[1];

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    
    echo "=== AUTO CONFIRM UTILITY - " . strtoupper($command) . " ===\n";
    echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";
    
    switch ($command) {
        case 'reset-flags':
            echo "Mereset semua flag auto_confirmed...\n";
            
            $resetQuery = "UPDATE transaksi_items 
                          SET auto_confirmed = 0, auto_confirmed_at = NULL 
                          WHERE auto_confirmed = 1";
            
            $result = $conn->query($resetQuery);
            
            if ($result) {
                echo "✓ Berhasil reset " . $conn->affected_rows . " record\n";
            } else {
                throw new Exception("Gagal reset flags: " . $conn->error);
            }
            break;
            
        case 'clear-notif':
            echo "Menghapus notifikasi auto-confirm dari admin...\n";
            
            $clearQuery = "DELETE FROM notifications_admin 
                          WHERE type = 'auto_confirmed_received'";
            
            $result = $conn->query($clearQuery);
            
            if ($result) {
                echo "✓ Berhasil hapus " . $conn->affected_rows . " notifikasi\n";
            } else {
                throw new Exception("Gagal hapus notifikasi: " . $conn->error);
            }
            break;
            
        case 'show-stats':
            echo "STATISTIK AUTO-CONFIRM\n";
            echo str_repeat("-", 30) . "\n";
            
            // Total auto-confirmed
            $statsQuery = "SELECT 
                              COUNT(*) as total_auto_confirmed,
                              COUNT(CASE WHEN DATE(auto_confirmed_at) = CURDATE() THEN 1 END) as today_count,
                              COUNT(CASE WHEN auto_confirmed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as week_count
                          FROM transaksi_items 
                          WHERE auto_confirmed = 1";
            
            $statsResult = $conn->query($statsQuery)->fetch_assoc();
            
            echo "Total auto-confirmed: " . $statsResult['total_auto_confirmed'] . "\n";
            echo "Hari ini: " . $statsResult['today_count'] . "\n";
            echo "7 hari terakhir: " . $statsResult['week_count'] . "\n\n";
            
            // Detail per hari
            $dailyQuery = "SELECT 
                              DATE(auto_confirmed_at) as date,
                              COUNT(*) as count
                          FROM transaksi_items 
                          WHERE auto_confirmed = 1 
                            AND auto_confirmed_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                          GROUP BY DATE(auto_confirmed_at)
                          ORDER BY date DESC
                          LIMIT 10";
            
            $dailyResult = $conn->query($dailyQuery);
            
            if ($dailyResult && $dailyResult->num_rows > 0) {
                echo "Auto-confirm per hari (30 hari terakhir):\n";
                while ($row = $dailyResult->fetch_assoc()) {
                    echo "- {$row['date']}: {$row['count']} konfirmasi\n";
                }
            }
            break;
            
        case 'force-confirm':
            echo "PERINGATAN: Ini akan memaksa konfirmasi semua transaksi yang eligible!\n";
            echo "Tekan Ctrl+C dalam 5 detik untuk membatalkan...\n";
            sleep(5);
            
            echo "\nMemaksa konfirmasi...\n";
            
            // Jalankan auto confirm
            include 'auto_confirm_received.php';
            break;
            
        case 'rollback-today':
            echo "Rollback auto-confirm yang dilakukan hari ini...\n";
            
            $conn->begin_transaction();
            
            try {
                // Reset status items yang auto-confirmed hari ini
                $rollbackItems = "UPDATE transaksi_items 
                                 SET status_item = NULL, auto_confirmed = 0, auto_confirmed_at = NULL
                                 WHERE auto_confirmed = 1 
                                   AND DATE(auto_confirmed_at) = CURDATE()";
                
                $result1 = $conn->query($rollbackItems);
                $affected_items = $conn->affected_rows;
                
                // Hapus notifikasi hari ini
                $rollbackNotif = "DELETE FROM notifications_admin 
                                 WHERE type = 'auto_confirmed_received' 
                                   AND DATE(created_at) = CURDATE()";
                
                $result2 = $conn->query($rollbackNotif);
                $affected_notif = $conn->affected_rows;
                
                if ($result1 && $result2) {
                    $conn->commit();
                    echo "✓ Rollback berhasil:\n";
                    echo "  - Items direset: $affected_items\n";
                    echo "  - Notifikasi dihapus: $affected_notif\n";
                } else {
                    throw new Exception("Gagal rollback");
                }
                
            } catch (Exception $e) {
                $conn->rollback();
                throw $e;
            }
            break;
            
        default:
            throw new Exception("Command tidak dikenal: $command");
    }
    
    echo "\n=== SELESAI ===\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>