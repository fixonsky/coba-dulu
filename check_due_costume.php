<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\check_due_costumes.php
require_once 'koneksi.php';

function checkAndNotifyDueCostumes($conn) {
    $today = date('Y-m-d');
    
    // Query untuk mencari kostum yang sudah jatuh tempo
    $query = "SELECT 
                ti.id_transaksi,
                ti.id_item,
                ti.id_produk,
                ti.status_item,
                fc.judul_post as nama_kostum,
                t.id_user,
                t.nama_lengkap as nama_penyewa,
                p.tanggal_selesai,
                DATEDIFF('$today', p.tanggal_selesai) as days_overdue
              FROM transaksi_items ti
              INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
              INNER JOIN form_katalog fc ON ti.id_produk = fc.id
              INNER JOIN pesanan p ON ti.id_transaksi = p.id_transaksi AND ti.id_produk = p.id_produk
              WHERE ti.status_item = 'costume_received'
              AND p.tanggal_selesai = '$today'
              AND NOT EXISTS (
                  SELECT 1 FROM notifications_penyewa np 
                  WHERE np.id_transaksi = ti.id_transaksi 
                  AND np.type = 'costume_due_return'
                  AND DATE(np.created_at) = '$today'
              )";
    
    $result = $conn->query($query);
    $notificationsAdded = 0;
    
    if ($result && $result->num_rows > 0) {
        // Pastikan tabel notifications_penyewa ada
        $createNotificationTable = "CREATE TABLE IF NOT EXISTS `notifications_penyewa` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `id_user` int(11) NOT NULL,
            `id_transaksi` varchar(10) DEFAULT NULL,
            `id_pesanan` int(11) DEFAULT NULL,
            `type` varchar(50) NOT NULL,
            `title` varchar(255) NOT NULL,
            `message` text NOT NULL,
            `icon` varchar(50) DEFAULT 'zmdi-notifications',
            `class` varchar(50) DEFAULT 'warning',
            `is_read` tinyint(1) DEFAULT 0,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $conn->query($createNotificationTable);
        
        while ($row = $result->fetch_assoc()) {
            // Insert notifikasi jatuh tempo
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                                  VALUES (?, ?, 'costume_due_return', ?, ?, 'zmdi-alarm', 'warning', 0)";
            
            $stmt = $conn->prepare($insertNotification);
            if ($stmt) {
                $title = 'Jatuh Tempo Pengembalian Kostum';
                $message = "Penyewaan kostum '{$row['nama_kostum']}' dengan ID transaksi {$row['id_transaksi']} sudah mencapai tanggal jatuh tempo hari ini. Silakan melakukan konfirmasi pengembalian kostum.";
                
                $stmt->bind_param("iss", 
                    $row['id_user'], 
                    $row['id_transaksi'], 
                    $title, 
                    $message
                );
                
                if ($stmt->execute()) {
                    $notificationsAdded++;
                    error_log("Notifikasi jatuh tempo ditambahkan untuk user {$row['id_user']}, transaksi {$row['id_transaksi']}");
                } else {
                    error_log("Gagal menambahkan notifikasi: " . $stmt->error);
                }
                $stmt->close();
            }
        }
    }
    
    return $notificationsAdded;
}

if (isset($_GET['run']) && $_GET['run'] === 'ajax') {
    $userId = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;
    
    if ($userId > 0) {
        try {
            $notificationsAdded = checkAndNotifyDueCostumesByUser($conn, $userId);
            echo json_encode([
                'success' => true,
                'notifications_added' => $notificationsAdded
            ]);
        } catch (Exception $e) {
            echo json_encode([
                'success' => false,
                'message' => $e->getMessage()
            ]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid user ID']);
    }
    exit;
}

function checkAndNotifyDueCostumesByUser($conn, $userId) {
    $today = date('Y-m-d');
    
    $query = "SELECT 
                ti.id_transaksi,
                ti.id_item,
                ti.id_produk,
                ti.status_item,
                fc.judul_post as nama_kostum,
                p.tanggal_selesai
              FROM transaksi_items ti
              INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
              INNER JOIN form_katalog fc ON ti.id_produk = fc.id
              INNER JOIN pesanan p ON ti.id_transaksi = p.id_transaksi AND ti.id_produk = p.id_produk
              WHERE t.id_user = ?
              AND ti.status_item = 'costume_received'
              AND p.tanggal_selesai = ?
              AND NOT EXISTS (
                  SELECT 1 FROM notifications_penyewa np 
                  WHERE np.id_transaksi = ti.id_transaksi 
                  AND np.id_user = ?
                  AND np.type = 'costume_due_return'
                  AND DATE(np.created_at) = ?
              )";
    
    $result = $conn->prepare($query);
    $result->bind_param("isis", $userId, $today, $userId, $today);
    $result->execute();
    $queryResult = $result->get_result();
    
    $notificationsAdded = 0;
    
    while ($row = $queryResult->fetch_assoc()) {
        $insertNotification = "INSERT INTO notifications_penyewa 
                              (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                              VALUES (?, ?, 'costume_due_return', ?, ?, 'zmdi-alarm', 'warning', 0)";
        
        $stmt = $conn->prepare($insertNotification);
        if ($stmt) {
            $title = 'Jatuh Tempo Pengembalian Kostum';
            $message = "Penyewaan kostum '{$row['nama_kostum']}' dengan ID transaksi {$row['id_transaksi']} sudah mencapai tanggal jatuh tempo hari ini. Silakan melakukan konfirmasi pengembalian kostum.";
            
            $stmt->bind_param("iss", 
                $userId, 
                $row['id_transaksi'], 
                $title, 
                $message
            );
            
            if ($stmt->execute()) {
                $notificationsAdded++;
            }
            $stmt->close();
        }
    }
    
    return $notificationsAdded;
}

// Jalankan fungsi pengecekan
try {
    $notificationsAdded = checkAndNotifyDueCostumes($conn);
    echo "Pengecekan selesai. {$notificationsAdded} notifikasi jatuh tempo ditambahkan.\n";
} catch (Exception $e) {
    error_log("Error dalam check_due_costumes.php: " . $e->getMessage());
    echo "Error: " . $e->getMessage() . "\n";
}

$conn->close();
?>