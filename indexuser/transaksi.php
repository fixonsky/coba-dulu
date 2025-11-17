<?php
session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['id_user'])) {
    echo "<script>
        if(confirm('Silahkan login terlebih dahulu')) {
            window.location.href = '/TUGAS_AKHIR_KESYA/login.php';
        } else {
            window.location.href = 'index.php';
        }
    </script>";
    exit();
}

require_once 'check_blacklist.php';
redirectIfBlacklisted($_SESSION['id_user']);

require_once 'cart_functions.php';
require_once 'db_connection.php';

$conn = getDBConnection();
$user_id = $_SESSION['id_user'];

$records_per_page = 20;
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

// Hitung total records
$count_query = "SELECT COUNT(*) as total FROM (
    SELECT DISTINCT t.id_transaksi, ti.id_item
    FROM transaksi t
    INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
    INNER JOIN form_katalog fc ON ti.id_produk = fc.id
    LEFT JOIN data_toko dt ON fc.id_user = dt.id_user
    WHERE t.id_user = ? 
    AND dt.id_user IS NOT NULL
) as subquery";

$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param("i", $user_id);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$total_records = $count_result->fetch_assoc()['total'];
$count_stmt->close();

// Hitung total pages
$total_pages = ceil($total_records / $records_per_page);

// Ensure page is within valid range
if ($page < 1) $page = 1;
if ($page > $total_pages && $total_pages > 0) $page = $total_pages;

function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'Baru saja';
    if ($time < 3600) return floor($time/60) . ' menit yang lalu';
    if ($time < 86400) return floor($time/3600) . ' jam yang lalu';
    if ($time < 2592000) return floor($time/86400) . ' hari yang lalu';
    if ($time < 31536000) return floor($time/2592000) . ' bulan yang lalu';
    return floor($time/31536000) . ' tahun yang lalu';
}

function checkAndCreateDueNotifications($conn, $userId) {
    $today = date('Y-m-d');
    
    // Query untuk mencari kostum user ini yang sudah jatuh tempo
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
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("isis", $userId, $today, $userId, $today);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Insert notifikasi jatuh tempo
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read, created_at) 
                                  VALUES (?, ?, 'costume_due_return', ?, ?, 'zmdi-time', 'warning', 0, NOW())";
            
            $title = "Kostum Jatuh Tempo Hari Ini";
            $message = "Kostum '{$row['nama_kostum']}' jatuh tempo hari ini. Segera lakukan konfirmasi pengembalian.";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                $stmtInsert->bind_param("isss", $userId, $row['id_transaksi'], $title, $message);
                $stmtInsert->execute();
                $stmtInsert->close();
            }
        }
        $stmt->close();
    }
}

function getPenyewaNotifications($conn, $userId) {
    checkAndCreateDueNotifications($conn, $userId);
    checkAndCreateOverdueNotifications($conn, $userId);
    
    // Hapus notifikasi yang sudah lebih dari 2 minggu (jalankan di background)
    cleanupOldNotifications($conn, $userId);
    
    $notifications = [];
    
    if ($userId) {
        // Ambil notifikasi dari tabel notifications_penyewa (sesuai dengan mark_notification_read.php)
        $sql = "SELECT id, title, message, type, is_read, id_transaksi, created_at 
                FROM notifications_penyewa 
                WHERE id_user = ? 
                ORDER BY created_at DESC";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $notifications[] = [
                    'id' => $row['id'],
                    'title' => $row['title'],
                    'message' => $row['message'],
                    'type' => $row['type'],
                    'is_read' => $row['is_read'],
                    'id_transaksi' => $row['id_transaksi'],
                    'created_at' => $row['created_at'],
                    'time_ago' => timeAgo($row['created_at']),
                    'class' => $row['type'] === 'costume_overdue_return' ? 'danger notification-overdue' : 
                              ($row['type'] === 'costume_due_return' ? 'warning notification-due-return' : 
                              ($row['type'] === 'order_approved' ? 'success' : 'info')),
                    'icon' => $row['type'] === 'costume_overdue_return' ? 'fa-exclamation-triangle' : 
                             ($row['type'] === 'costume_due_return' ? 'fa-clock-o' : 
                             ($row['type'] === 'order_approved' ? 'fa-check-circle' : 'fa-info-circle'))
                ];
            }
            $stmt->close();
        }
        
        // Jika tidak ada notifikasi khusus, tambahkan notifikasi default
        if (empty($notifications)) {
            $notifications[] = [
                'id' => 'no_notifications',
                'title' => 'Selamat Datang!',
                'message' => 'Belum ada notifikasi untuk Anda.',
                'type' => 'info',
                'is_read' => 1,
                'id_transaksi' => null,
                'created_at' => date('Y-m-d H:i:s'),
                'time_ago' => 'Baru saja',
                'class' => 'info',
                'icon' => 'fa-info-circle'
            ];
        }
    }
    
    return $notifications;
}

// Dapatkan notifikasi untuk user yang sedang login
$penyewaNotifications = [];
$unreadPenyewaCount = 0;

if (isset($_SESSION['id_user'])) {
    try {
        $penyewaNotifications = getPenyewaNotifications($conn, $_SESSION['id_user']);
        
        // Hitung unread notifications dari tabel notifications_penyewa
        $unreadPenyewaCount = 0;
        foreach ($penyewaNotifications as $notification) {
            if ($notification['is_read'] == 0) {
                $unreadPenyewaCount++;
            }
        }
        
        echo "<!-- Debug: Found {$unreadPenyewaCount} unread notifications -->\n";
        
        // Batasi display count ke 99 maksimal untuk badge
        $displayCount = $unreadPenyewaCount > 99 ? 99 : $unreadPenyewaCount;
        $displayText = $unreadPenyewaCount > 99 ? '99+' : $unreadPenyewaCount;
        
    } catch (Exception $e) {
        echo "<!-- Debug Notification Error: " . $e->getMessage() . " -->\n";
        $penyewaNotifications = [];
        $unreadPenyewaCount = 0;
        $displayCount = 0;
        $displayText = 0;
    }
} else {
    $penyewaNotifications = [];
    $unreadPenyewaCount = 0;
    $displayCount = 0;
    $displayText = 0;
}

// Create necessary tables if they don't exist
$createRejectionTable = "CREATE TABLE IF NOT EXISTS `rejection_reasons` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_transaksi` varchar(10) NOT NULL,
    `id_pesanan` int(11) NOT NULL,
    `id_penyedia` int(11) NOT NULL,
    `id_produk` int(11) NOT NULL,
    `reason` text NOT NULL,
    `tanggal_penolakan` timestamp DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `id_transaksi` (`id_transaksi`),
    KEY `id_pesanan` (`id_pesanan`),
    KEY `id_penyedia` (`id_penyedia`),
    KEY `id_produk` (`id_produk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$createRefundTable = "CREATE TABLE IF NOT EXISTS `refunds` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_transaksi` varchar(10) NOT NULL,
    `id_pesanan` int(11) DEFAULT NULL,
    `id_produk` int(11) DEFAULT NULL,
    `id_penyedia` int(11) DEFAULT NULL,
    `bukti_refund_path` varchar(255) NOT NULL,
    `catatan_refund` text,
    `tanggal_refund` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
    `status_refund` enum('processed','completed') DEFAULT 'processed',
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_refund_item` (`id_transaksi`,`id_pesanan`,`id_produk`),
    KEY `id_transaksi` (`id_transaksi`),
    KEY `idx_produk` (`id_produk`),
    KEY `idx_penyedia` (`id_penyedia`),
    KEY `idx_pesanan` (`id_pesanan`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

// Execute table creation queries
$conn->query($createRejectionTable);
$conn->query($createRefundTable);

$createCustomerReturnTable = "CREATE TABLE IF NOT EXISTS `customer_return_confirmations` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_transaksi` varchar(10) NOT NULL,
    `id_item` int(11) NOT NULL,
    `id_user` int(11) NOT NULL,
    `confirmed_at` timestamp DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_customer_return` (`id_transaksi`, `id_item`, `id_user`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$conn->query($createCustomerReturnTable);

function checkAndCreateOverdueNotifications($conn, $userId) {
    $today = date('Y-m-d');
    
    // Query untuk mencari kostum yang sudah lewat jatuh tempo
    $query = "SELECT DISTINCT
                ti.id_transaksi,
                ti.id_item,
                ti.id_produk,
                ti.status_item,
                fc.judul_post as nama_kostum,
                p.tanggal_selesai,
                DATEDIFF(?, p.tanggal_selesai) as days_overdue
              FROM transaksi_items ti
              INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
              INNER JOIN form_katalog fc ON ti.id_produk = fc.id
              INNER JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
                  AND ti.id_produk = p.id_produk
              WHERE t.id_user = ?
              AND ti.status_item = 'costume_received'
              AND p.tanggal_selesai < ?
              AND NOT EXISTS (
                  SELECT 1 FROM notifications_penyewa np 
                  WHERE np.id_transaksi = ti.id_transaksi 
                  AND np.id_user = ?
                  AND np.type = 'costume_overdue_return'
                  AND DATE(np.created_at) = ?
              )";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("sisss", $today, $userId, $today, $userId, $today);
        $stmt->execute();
        $result = $stmt->get_result();
        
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
            if ($row['days_overdue'] > 0) {
                // Insert notifikasi lewat jatuh tempo
                $insertNotification = "INSERT INTO notifications_penyewa 
                                      (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                                      VALUES (?, ?, 'costume_overdue_return', ?, ?, 'zmdi-alarm', 'danger', 0)";
                
                $stmtInsert = $conn->prepare($insertNotification);
                if ($stmtInsert) {
                    $title = 'Kostum Lewat Jatuh Tempo Pengembalian';
                    $message = "Penyewaan kostum '{$row['nama_kostum']}' dengan ID transaksi {$row['id_transaksi']} sudah lewat {$row['days_overdue']} hari dari tanggal jatuh tempo. Silakan lakukan konfirmasi pengembalian kostum.";
                    
                    $stmtInsert->bind_param("isss", 
                        $userId, 
                        $row['id_transaksi'], 
                        $title, 
                        $message
                    );
                    
                    $stmtInsert->execute();
                    $stmtInsert->close();
                }
            }
        }
        $stmt->close();
    }
}

function cleanupOldNotifications($conn, $userId) {
    try {
        // Hapus notifikasi yang sudah lebih dari 2 minggu (14 hari)
        $sql = "DELETE FROM notifications_penyewa 
                WHERE id_user = ? 
                AND created_at < DATE_SUB(NOW(), INTERVAL 14 DAY)";
        
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Exception $e) {
        error_log("Error in cleanupOldNotifications: " . $e->getMessage());
    }
}

// Panggil fungsi pengecekan lewat jatuh tempo untuk user yang sedang login
if (isset($_SESSION['id_user'])) {
    checkAndCreateOverdueNotifications($conn, $user_id);
}

// Working query (keep only this one)
$query = "SELECT 
    t.id_transaksi,
    t.tanggal_transaksi,
    t.total_harga,
    t.status_validasi,
    COALESCE(ti.status_item, t.status_validasi) as status,
    prc.confirmed_at as provider_return_confirmed,
    t.nama_lengkap,
    t.email, 
    t.nomor_hp,  
    t.payment_account,
    t.user_bank,
    t.user_account_number,
    
    COALESCE(fc.judul_post) as nama_kostum,
    SUBSTRING_INDEX(fc.foto_kostum, ',', 1) AS foto_kostum,
    
    dt.name as penyedia,
    dt.id_user as id_penyedia,
    
    COALESCE(fc.jumlah_hari, 1) as durasi_hari,
    
    COALESCE(
        p.tanggal_mulai,
        CASE 
            WHEN ti.tanggal_peminjaman IS NOT NULL AND ti.tanggal_peminjaman != '' THEN
                STR_TO_DATE(SUBSTRING_INDEX(ti.tanggal_peminjaman, ',', 1), '%Y-%m-%d')
            ELSE DATE(t.tanggal_transaksi)
        END
    ) as tanggal_sewa,
    
    COALESCE(
        p.tanggal_selesai,
        CASE 
            WHEN ti.tanggal_peminjaman IS NOT NULL AND ti.tanggal_peminjaman != '' THEN
                STR_TO_DATE(SUBSTRING_INDEX(ti.tanggal_peminjaman, ',', -1), '%Y-%m-%d')
            ELSE DATE_ADD(DATE(t.tanggal_transaksi), INTERVAL COALESCE(fc.jumlah_hari, 1) DAY)
        END
    ) as tanggal_selesai,
    
    fc.harga_sewa as total_harga_per_penyedia,
    ti.id_item,
    ti.quantity,
    ti.harga_satuan,
    ti.tanggal_peminjaman,
    ti.size,

    CASE 
        WHEN ti.status_item = 'refunded' THEN rr.reason
        WHEN ti.status_item = 'rejected' THEN rr.reason
        ELSE NULL
    END as rejection_reason,

    rr.reason as provider_rejection_reason,
    rr.id_pesanan as rejected_order_id,
    
    rf.bukti_refund_path as refund_proof,
    rf.catatan_refund as refund_notes,
    rf.tanggal_refund as refund_date,
    rf.status_refund as refund_status,
    rf.id as refund_id,

    -- Refund dari penyewa (tabel refunds_penyewa)  
    rp.bukti_refund_path as refund_penyewa_proof,
    rp.catatan_refund as refund_penyewa_notes,
    rp.tanggal_refund as refund_penyewa_date,
    rp.status_refund as refund_penyewa_status,
    rp.id as refund_penyewa_id,

    -- Refund dari admin (tabel refunds_admin yang baru)
    ra.bukti_refund_path as admin_refund_proof,
    ra.catatan_refund as admin_refund_notes,
    ra.tanggal_refund as admin_refund_date,
    ra.status_refund as admin_refund_status,
    ra.id as admin_refund_id
    
    
FROM transaksi t
INNER JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
INNER JOIN form_katalog fc ON ti.id_produk = fc.id
LEFT JOIN pesanan p ON t.id_transaksi = p.id_transaksi 
    AND p.id_user = t.id_user 
    AND ti.id_produk = p.id_produk 
    AND p.id_produk = fc.id
LEFT JOIN data_toko dt ON fc.id_user = dt.id_user
LEFT JOIN provider_return_confirmations prc ON p.id_pesanan = prc.id_pesanan 
    AND prc.id_penyedia = dt.id_user
LEFT JOIN rejection_reasons rr ON t.id_transaksi = rr.id_transaksi 
    AND rr.id_penyedia = dt.id_user
    AND rr.id_produk = p.id_produk
    AND rr.id_pesanan = p.id_pesanan

LEFT JOIN refunds rf ON rf.id_transaksi = t.id_transaksi 
    AND (rf.status_refund = 'completed' OR rf.status_refund = 'processed')

LEFT JOIN refunds_penyewa rp ON rp.id_transaksi = t.id_transaksi 
    AND rp.id_produk = ti.id_produk 
    AND rp.id_penyewa = t.id_user

LEFT JOIN refunds_admin ra ON ra.id_transaksi = t.id_transaksi

WHERE t.id_user = ? 
  AND dt.id_user IS NOT NULL

ORDER BY t.tanggal_transaksi DESC, dt.name ASC, ti.id_item ASC
LIMIT ? OFFSET ?";

$stmt = $conn->prepare($query);
if (!$stmt) {
    die("Prepare failed: " . $conn->error);
}
$stmt->bind_param("iii", $user_id, $records_per_page, $offset); // MODIFIKASI INI
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Transaksi</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
<!--===============================================================================================-->	
    <link rel="icon" type="image/png" href="images/icons/favicon.png"/>
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/bootstrap/css/bootstrap.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/font-awesome-4.7.0/css/font-awesome.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/iconic/css/material-design-iconic-font.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="fonts/linearicons-v1.0.0/icon-font.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/animate/animate.css">
<!--===============================================================================================-->	
    <link rel="stylesheet" type="text/css" href="vendor/css-hamburgers/hamburgers.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/animsition/css/animsition.min.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/select2/select2.min.css">
<!--===============================================================================================-->	
    <link rel="stylesheet" type="text/css" href="vendor/daterangepicker/daterangepicker.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/slick/slick.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/MagnificPopup/magnific-popup.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="vendor/perfect-scrollbar/perfect-scrollbar.css">
<!--===============================================================================================-->
    <link rel="stylesheet" type="text/css" href="css/util.css">
    <link rel="stylesheet" type="text/css" href="css/main.css">
<!--===============================================================================================-->

<style>

@media (max-width: 1200px) {
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }
    
    .table th, .table td {
        white-space: nowrap;
    }

    .table {
        min-width: 1400px;
    }
}

@media (max-width: 768px) {
    .table th, .table td {
        padding: 12px 8px !important;
        font-size: 12px !important;
    }
    
    .btn {
        padding: 6px 10px !important;
        font-size: 11px !important;
        margin: 2px !important;
    }
    
    .badge {
        display: inline-block;
        padding: 8px 16px;
        font-size: 13px;
        font-weight: 600;
        border-radius: 15px;
        text-align: center;
        white-space: nowrap;
    }

    .badge-warning {
        background-color: #ffc107;
        color: #212529;
    }

    .badge-success {
        background-color: #28a745;
        color: white;
    }

    .badge-info {
        background-color: #17a2b8;
        color: white;
    }

    .badge-danger {
        background-color: #dc3545;
        color: white;
    }

    .badge-secondary {
        background-color: #6c757d;
        color: white;
    }

    .badge-primary {
        background-color: #007bff;
        color: white;
    }

    .table {
        min-width: 1200px;
    }

    .modal-dialog {
        margin-top: 80px !important;
        margin-left: 10px !important;
        margin-right: 10px !important;
        max-width: calc(100% - 20px) !important;
    }
    
    .modal-body {
        max-height: 50vh !important;
    }
}

@media (max-width: 576px) {
    .container {
        padding-left: 15px;
        padding-right: 15px;
    }
    
    .table-responsive {
        margin-left: -15px;
        margin-right: -15px;
        border-radius: 0 !important;
    }
    
    .table {
        border-radius: 0 !important;
        min-width: 1000px;
    }

    /* Modal adjustments for small mobile */
    .modal-dialog {
        margin-top: 60px !important;
        margin-left: 5px !important;
        margin-right: 5px !important;
        max-width: calc(100% - 10px) !important;
    }
    
    .modal-body {
        max-height: 45vh !important;
    }
}

.modal-backdrop {
    z-index: 9998 !important;
}

/* Modal z-index fix */
.modal {
    z-index: 9999 !important;
}

/* Header z-index (pastikan tidak lebih tinggi dari modal) */
.header-v4 {
    z-index: 1000 !important;
}

/* Ensure modal content is scrollable */
.modal-content {
    max-height: 80vh;
    display: flex;
    flex-direction: column;
}

.modal-body {
    flex: 1;
    overflow-y: auto;
}

.badge {
    display: inline-block;
    padding: 8px 16px;
    font-size: 13px;
    font-weight: 600;
    border-radius: 15px;
    text-align: center;
    white-space: nowrap;
}

.badge-warning {
    background-color: #ffc107 !important;
    color: #212529 !important;
}

.badge-success {
    background-color: #28a745 !important;
    color: white !important;
}

.badge-info {
    background-color: #17a2b8 !important;
    color: white !important;
}

.badge-danger {
    background-color: #dc3545 !important;
    color: white !important;
}

.badge-secondary {
    background-color: #6c757d !important;
    color: white !important;
}

.badge-primary {
    background-color: #007bff !important;
    color: white !important;
}

#rejectionModal .modal-content {
    border-radius: 10px;
    border: none;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
}

#rejectionModal .modal-header {
    background: linear-gradient(135deg, #dc3545, #c82333);
    color: white;
    border-radius: 10px 10px 0 0;
    border-bottom: none;
}

#rejectionModal .modal-title {
    font-weight: 600;
    font-size: 18px;
}

#rejectionModal .modal-body {
    padding: 25px;
    line-height: 1.6;
}

#rejectionModal .rejection-content {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 8px;
    border-left: 4px solid #dc3545;
    margin-top: 15px;
}

#rejectionModal .rejection-text {
    font-size: 14px;
    color: #495057;
    margin: 0;
}

.icon-header-noti[data-notify]:not([data-notify=""]):not([data-notify="0"])::after {
    content: attr(data-notify);
    position: absolute;
    top: 8px;
    right: 6px;
    min-width: 18px;
    height: 18px;
    background: #ff3b3b;
    color: #fff;
    font-size: 12px;
    font-weight: bold;
    border-radius: 50%;
    text-align: center;
    line-height: 18px;
    z-index: 2;
    box-shadow: 0 2px 6px rgba(0,0,0,0.15);
    pointer-events: none;
    display: inline-block;
}
.icon-header-noti:not([data-notify]):not([data-notify=""]):not([data-notify="0"])::after {
    display: none !important;
    content: none !important;
}

.table td img {
    transition: transform 0.2s ease;
}

.table td img:hover {
    transform: scale(1.1);
    cursor: pointer;
}

/* Responsive untuk foto kostum */
@media (max-width: 768px) {
    .table td div[style*="width: 50px"] {
        width: 40px !important;
        height: 40px !important;
    }
}

@media (max-width: 576px) {
    .table td div[style*="width: 50px"] {
        width: 35px !important;
        height: 35px !important;
    }
}

/* Overdue transaction styling */
.transaction-overdue {
    background-color: #fff3cd !important;
    border-left: 4px solid #ffc107 !important;
}

.transaction-overdue:hover {
    background-color: #fff3cd !important;
}


.icon-header-noti[data-notify]:after {
    content: attr(data-notify);
    position: absolute;
    top: 8px;
    right: 6px;
    min-width: 18px;
    height: 18px;
    background: #ff3b3b;
    color: #fff;
    font-size: 12px;
    font-weight: bold;
    border-radius: 50%;
    text-align: center;
    line-height: 18px;
    z-index: 2;
    box-shadow: 0 2px 6px rgba(0,0,0,0.15);
    pointer-events: none;
    display: inline-block;
}

.icon-header-noti[data-notify="99+"]:after {
    width: 22px;
    border-radius: 11px;
    font-size: 9px;
}

.notification-dropdown {
    position: absolute;
    right: 0;
    top: 100%;
    min-width: 320px;
    max-width: 400px;
    background: white;
    border: 1px solid #e6e6e6;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    z-index: 1000;
    margin-top: 5px;
    border-radius: 4px;
    overflow: hidden;
}

.notification-header {
    padding: 15px 20px;
    background: #f8f9fa;
    border-bottom: 1px solid #e6e6e6;
    font-weight: 600;
    color: #333;
}

.notification-list {
    max-height: 350px;
    overflow-y: auto;
}

.notification-item {
    padding: 12px 20px;
    border-bottom: 1px solid #f0f0f0;
    cursor: pointer;
    transition: all 0.3s ease;
    position: relative;
}

.notification-item:hover {
    background-color: #f8f9fa;
    transform: translateX(2px);
}

.notification-item.unread {
    background-color: #f0f8ff;
    border-left: 3px solid #4a90e2;
}

.notification-item.unread::before {
    content: '';
    position: absolute;
    top: 50%;
    right: 15px;
    width: 8px;
    height: 8px;
    background-color: #4a90e2;
    border-radius: 50%;
    transform: translateY(-50%);
}

.notification-item.marking-read {
    opacity: 0.6;
    pointer-events: none;
}

.notification-item.danger {
    border-left: 4px solid #dc3545;
    background-color: #f8d7da;
    animation: pulse-danger 2s infinite;
}

.notification-item.danger:hover {
    background-color: #fcebeb;
}

.notification-item.success {
    border-left: 3px solid #27ae60;
    background-color: #f0fff4;
}

.notification-item.success:hover {
    background-color: #e8f8ed;
}

.notification-item.warning {
    border-left: 3px solid #f39c12;
    background-color: #fffcf0;
}

.notification-item.warning .icon {
    color: #947600;
}

.notification-item.warning:hover {
    background-color: #fef9e7;
}

.notification-due-return {
    animation: pulse-warning 2s infinite;
}

@keyframes pulse-warning {
    0% { box-shadow: 0 0 0 0 rgba(255, 221, 87, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(255, 221, 87, 0); }
    100% { box-shadow: 0 0 0 0 rgba(255, 221, 87, 0); }
}

/* Icon colors untuk berbagai tipe notifikasi */
.notification-item.danger .notification-title {
    color: #721c24;
    font-weight: bold;
}

.notification-item.danger .icon {
    color: #dc3545;
}

@keyframes pulse-danger {
    0% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0.7); }
    70% { box-shadow: 0 0 0 10px rgba(220, 53, 69, 0); }
    100% { box-shadow: 0 0 0 0 rgba(220, 53, 69, 0); }
}

.notification-overdue {
    animation: pulse-danger 2s infinite;
}

.notification-item.success .notification-title {
    color: #27ae60;
}

.notification-item.warning .notification-title {
    color: #f39c12;
}

.notification-title {
    font-size: 14px;
    font-weight: 600;
    color: #333;
    margin-bottom: 4px;
}

.notification-message {
    font-size: 13px;
    color: #666;
    line-height: 1.4;
    margin-bottom: 4px;
}

.notification-time {
    font-size: 11px;
    color: #999;
}

.notification-footer {
    padding: 10px 20px;
    background: #f8f9fa;
    border-top: 1px solid #e6e6e6;
    text-align: center;
}

.notification-footer a {
    color: #4a90e2;
    text-decoration: none;
    font-size: 13px;
}

.notification-footer a:hover {
    text-decoration: underline;
}

.notification-empty {
    padding: 30px 20px;
    text-align: center;
    color: #999;
    font-size: 14px;
}

.wrap-header-notification {
    position: fixed;
    top: 0;
    right: -100%;
    width: 100%;
    max-width: 400px;
    height: 100vh;
    background: white;
    z-index: 1100;
    transition: right 0.3s ease;
    box-shadow: -4px 0 15px rgba(0,0,0,0.1);
    overflow-y: auto;
}

.wrap-header-notification.show-header-notification {
    right: 0;
}

.header-notification {
    height: 100%;
    display: flex;
    flex-direction: column;
}

.header-notification-title {
    padding: 20px;
    background: #f8f9fa;
    border-bottom: 1px solid #e6e6e6;
    font-size: 18px;
    font-weight: 600;
    color: #333;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.header-notification-content {
    flex: 1;
    overflow-y: auto;
    padding: 10px 0;
}

/* BAGIAN 1: Paksa tabel agar 'wrap' dan patuh pada lebar */
    /* INI ADALAH BAGIAN YANG HILANG */
    body .wrap-table-shopping-cart .table-responsive .table {
        width: 100% !important;
        min-width: 0 !important;      /* KUNCI MENGHAPUS SCROLL */
        table-layout: fixed;          /* KUNCI MEMBUAT PERSENTASE BERFUNGSI */
    }

    /* BAGIAN 2: Izinkan teks di header dan sel untuk 'wrap' */
    /* INI JUGA PENTING */
    body .wrap-table-shopping-cart .table-responsive .table th,
    body .wrap-table-shopping-cart .table-responsive .table td {
        white-space: normal !important; /* Mengganti 'nowrap' */
        overflow-wrap: break-word;  
    }

    /* BAGIAN 3: Menimpa 'min-width' dari media query */
    /* INI JUGA PENTING */
    @media (max-width: 1200px) {
        body .wrap-table-shopping-cart .table-responsive .table { min-width: 0 !important; }
    }
    @media (max-width: 992px) {
        body .wrap-table-shopping-cart .table-responsive .table { min-width: 0 !important; }
    }
    @media (max-width: 768px) {
        body .wrap-table-shopping-cart .table-responsive .table { min-width: 0 !important; }
    }
    
    /* PERBAIKAN: Atur lebar kolom untuk tabel transaksi */
.table-responsive table {
    width: 100% !important;
    table-layout: fixed !important;
}

.table-responsive th,
.table-responsive td {
    white-space: normal !important;
    overflow-wrap: break-word !important;
}

/* Atur lebar kolom spesifik */
.table-responsive th:nth-child(1),
.table-responsive td:nth-child(1) { 
    width: 5% !important; /* No */
}

.table-responsive th:nth-child(2),
.table-responsive td:nth-child(2) { 
    width: 10% !important; /* ID Transaksi */
}

.table-responsive th:nth-child(3),
.table-responsive td:nth-child(3) { 
    width: 6% !important; /* Foto */
}

.table-responsive th:nth-child(4),
.table-responsive td:nth-child(4) { 
    width: 12% !important; /* Nama Kostum */
}

.table-responsive th:nth-child(5),
.table-responsive td:nth-child(5) { 
    width: 10% !important; /* Penyedia */
}

.table-responsive th:nth-child(6),
.table-responsive td:nth-child(6) { 
    width: 6% !important; /* Ukuran */
}

.table-responsive th:nth-child(7),
.table-responsive td:nth-child(7) { 
    width: 5% !important; /* Qty */
}

.table-responsive th:nth-child(8),
.table-responsive td:nth-child(8) { 
    width: 8% !important; /* Harga Satuan */
}

.table-responsive th:nth-child(9),
.table-responsive td:nth-child(9) { 
    width: 8% !important; /* Total Harga */
}

.table-responsive th:nth-child(10),
.table-responsive td:nth-child(10) { 
    width: 8% !important; /* Tanggal Sewa */
}

.table-responsive th:nth-child(11),
.table-responsive td:nth-child(11) { 
    width: 8% !important; /* Tanggal Selesai */
}

/* KOLOM STATUS - DIPERKECIL */
.table-responsive th:nth-child(12),
.table-responsive td:nth-child(12) { 
    width: 8% !important; /* Status - DIPERKECIL */
    text-align: center !important;
}

.table-responsive th:nth-child(13),
.table-responsive td:nth-child(13) { 
    width: 16% !important; /* Aksi */
    text-align: center !important;
}

/* Untuk tampilan mobile, tetap pertahankan scroll horizontal */
@media (max-width: 1200px) {
    .table-responsive {
        overflow-x: auto !important;
        -webkit-overflow-scrolling: touch !important;
    }
    
    .table-responsive table {
        min-width: 1200px !important;
    }
}

/* Pastikan badge di kolom status tidak terlalu lebar */
.table-responsive td:nth-child(12) .badge {
    display: inline-block;
    max-width: 100%;
    padding: 6px 10px !important;
    font-size: 11px !important;
    white-space: normal !important;
    line-height: 1.3 !important;
}
    
/* BAGIAN BACKGROUND RIWAYAT TRANSAKSI */
.transaction-history-section {
    background: #ffffff;
    border-radius: 15px;
    padding: 30px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.08);
    margin-bottom: 30px;
    border: 1px solid #e9ecef;
}

.transaction-history-section h4 {
    color: #2c3e50;
    font-weight: 700;
    margin-bottom: 25px;
    text-align: center;
    position: relative;
    padding-bottom: 15px;
}

.transaction-history-section h4:after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 80px;
    height: 3px;
    background: #3498db;
    border-radius: 3px;
}

.filter-section {
    background: #f8f9fa;
    padding: 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    border: 1px solid #dee2e6;
}

.filter-section label {
    font-weight: 600;
    color: #2c3e50;
    margin-bottom: 8px;
    display: block;
}

.filter-section .form-control {
    border: 2px solid #dee2e6;
    border-radius: 8px;
    padding: 10px 15px;
    font-size: 14px;
    transition: all 0.3s ease;
    background: #ffffff;
}

.filter-section .form-control:focus {
    border-color: #3498db;
    box-shadow: 0 0 0 0.2rem rgba(52, 152, 219, 0.15);
    background: white;
}

/* PERBAIKAN TABEL TRANSAKSI */
.table-container {
    background: white;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
    margin-bottom: 30px;
    border: 1px solid #e9ecef;
}

.table thead th {
    background: #2c3e50;
    color: white;
    font-weight: 600;
    padding: 15px 12px;
    border: none;
    text-align: center;
    vertical-align: middle;
    font-size: 13px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    border-bottom: 2px solid #34495e;
}

.table tbody tr {
    transition: all 0.3s ease;
    border-bottom: 1px solid #f1f3f4;
}

.table tbody tr:hover {
    background-color: #f8f9fa;
}

.table tbody td {
    padding: 15px 12px;
    vertical-align: middle;
    border: none;
    font-size: 13px;
    color: #555;
    text-align: center;
}

/* STYLING UNTUK FOTO KOSTUM */
.costum-image {
    width: 50px;
    height: 50px;
    border-radius: 8px;
    object-fit: cover;
    border: 2px solid #e9ecef;
    transition: all 0.3s ease;
}

.costum-image:hover {
    transform: scale(1.1);
    border-color: #3498db;
}

/* PERBAIKAN KOLOM AKSI - PENTING! */
.action-buttons {
    display: flex;
    gap: 5px;
    justify-content: center;
    align-items: center;
    flex-wrap: wrap;
    min-height: 60px;
}

.action-buttons .btn {
    padding: 6px 12px;
    font-size: 11px;
    border-radius: 6px;
    transition: all 0.3s ease;
    border: none;
    margin: 2px;
    white-space: nowrap;
    min-width: 80px;
}

.action-buttons .btn:hover {
    transform: translateY(-1px);
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

/* Pastikan tombol dalam kolom aksi sejajar vertikal */
.action-buttons .btn,
.action-buttons .badge,
.action-buttons span {
    vertical-align: middle;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

/* PERBAIKAN BADGE UNTUK KOLOM STATUS */
.table tbody td:nth-child(12) .badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 8px 12px;
    font-size: 11px;
    font-weight: 600;
    border-radius: 12px;
    text-align: center;
    white-space: normal;
    line-height: 1.3;
    min-height: 32px;
    word-break: break-word;
}

/* STYLING UNTUK PESAN KOSONG */
.empty-state {
    text-align: center;
    padding: 60px 20px;
    color: #6c757d;
}

.empty-state i {
    font-size: 64px;
    margin-bottom: 20px;
    opacity: 0.5;
}

.empty-state p {
    font-size: 16px;
    margin: 0;
}


/* ANIMASI */
@keyframes fadeIn {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

.table tbody tr {
    animation: fadeIn 0.5s ease;
}

/* PERBAIKAN RESPONSIVE UNTUK KOLOM AKSI */
@media (max-width: 768px) {
    .action-buttons {
        flex-direction: column;
        gap: 3px;
    }
    
    .action-buttons .btn {
        font-size: 10px;
        padding: 5px 8px;
        min-width: 70px;
        width: 100%;
        margin: 1px 0;
    }
    
    .table tbody td:nth-child(12) .badge {
        font-size: 10px;
        padding: 6px 10px;
    }
}

/* PERBAIKAN TOMBOL SPESIFIK DALAM KOLOM AKSI */
.action-buttons .btn-sm {
    padding: 6px 10px !important;
    font-size: 11px !important;
}

.action-buttons .btn-outline-primary {
    border: 1px solid #3498db;
    color: #3498db;
    background: transparent;
}

.action-buttons .btn-outline-primary:hover {
    background: #3498db;
    color: white;
}

.action-buttons .btn-success {
    background: #27ae60;
    border: 1px solid #27ae60;
}

.action-buttons .btn-warning {
    background: #f39c12;
    border: 1px solid #f39c12;
    color: white;
}

.action-buttons .btn-info {
    background: #3498db;
    border: 1px solid #3498db;
}

.action-buttons .btn-danger {
    background: #e74c3c;
    border: 1px solid #e74c3c;
}

/* Pastikan text-muted juga sejajar */
.action-buttons .text-muted {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 32px;
}

/* Styling untuk informasi refund */
.refund-info-section {
    margin-bottom: 25px;
    padding: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.refund-info-section h5 {
    font-size: 16px;
}

.refund-info-section p {
    font-size: 14px;
    line-height: 1.5;
}

/* Responsive design untuk informasi refund */
@media (max-width: 768px) {
    .refund-info-section {
        padding: 15px;
    }
    
    .refund-info-section h5 {
        font-size: 15px;
    }
    
    .refund-info-section p {
        font-size: 13px;
    }
    
    .refund-info-section .col-md-1 {
        margin-bottom: 10px;
    }
}

.pagination-container {
    display: flex;
    justify-content: center;
    align-items: center;
    margin-top: 30px;
    padding: 20px 0;
}

.pagination-info {
    text-align: center;
    margin-bottom: 15px;
    color: #6c757d;
    font-size: 14px;
}

.pagination {
    display: flex;
    list-style: none;
    padding: 0;
    margin: 0;
    flex-wrap: wrap;
    justify-content: center;
}

.pagination .page-item {
    margin: 2px;
}

.pagination .page-link {
    border: 1px solid #dee2e6;
    padding: 8px 16px;
    color: #007bff;
    text-decoration: none;
    border-radius: 5px;
    transition: all 0.3s ease;
    font-weight: 500;
    min-width: 45px;
    text-align: center;
}

.pagination .page-link:hover {
    background-color: #e9ecef;
    border-color: #dee2e6;
}

.pagination .page-item.active .page-link {
    background-color: #007bff;
    border-color: #007bff;
    color: white;
}

.pagination .page-item.disabled .page-link {
    color: #6c757d;
    pointer-events: none;
    background-color: #f8f9fa;
    border-color: #dee2e6;
}

/* Responsive paging */
@media (max-width: 768px) {
    .pagination .page-link {
        padding: 6px 12px;
        font-size: 14px;
        min-width: 40px;
    }
    
    .pagination-info {
        font-size: 13px;
    }
}

@media (max-width: 576px) {
    .pagination .page-link {
        padding: 5px 10px;
        font-size: 13px;
        min-width: 35px;
    }
    
    .pagination-info {
        font-size: 12px;
    }
}
</style>
</head>
<body class="animsition">
    
    <!-- Header -->
    <header class="header-v4">
        <!-- Header desktop -->
        <div class="container-menu-desktop">
            <div class="wrap-menu-desktop how-shadow1">
                <nav class="limiter-menu-desktop container">
                    <!-- Logo desktop -->		
                    <a href="#" class="logo">
                        <img src="images/icons/logo-01.png" alt="IMG-LOGO">
                    </a>

                    <!-- Menu desktop -->
                    <div class="menu-desktop">
                        <ul class="main-menu">
                            <li><a href="index.php">Home</a></li>
                            <li class="active-menu"><a href="transaksi.php">Transaksi</a></li>
                            <li><a href="shoping-cart.php">Keranjang</a></li>
                        </ul>
                    </div>	

                    <!-- Icon header -->
                    <div class="wrap-icon-header flex-w flex-r-m">

                        <?php if (isset($_SESSION['id_user'])): ?>
                            <!-- Cart -->
                            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" 
                                data-notify="<?php echo getCartCount(); ?>">
                                <i class="zmdi zmdi-shopping-cart"></i>
                            </div>

                            <!-- Notification -->
                            <?php if ($unreadPenyewaCount > 0): ?>
                            <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                                data-notify="<?php echo $unreadPenyewaCount; ?>" style="position: relative;">
                            <?php else: ?>
                            <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                                style="position: relative;">
                            <?php endif; ?>
                                <i class="zmdi zmdi-notifications"></i>


                                <!-- Notification Dropdown Desktop -->
                                <div class="notification-dropdown dis-none">
                                    <div class="notification-header">
                                        <span>Notifikasi</span>
                                    </div>
                                    <div class="notification-list">
                                        <?php if (empty($penyewaNotifications) || (count($penyewaNotifications) == 1 && $penyewaNotifications[0]['id'] == 0)): ?>
                                            <div class="notification-empty">
                                                <i class="zmdi zmdi-info-outline" style="font-size: 24px; color: #ccc; margin-bottom: 10px;"></i>
                                                <p>Belum ada notifikasi</p>
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($penyewaNotifications as $notification): ?>
                                                <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?> <?php echo $notification['class']; ?>"
                                                     data-id="<?php echo $notification['id']; ?>"
                                                     data-type="<?php echo htmlspecialchars($notification['type']); ?>"
                                                     data-transaksi="<?php echo htmlspecialchars($notification['id_transaksi'] ?? ''); ?>">
                                                    <div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                                    <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                                                    <div class="notification-time"><?php echo timeAgo($notification['created_at']); ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                    <div class="notification-footer">
                                        <a href="#" class="view-all-notifications">Lihat Semua Notifikasi</a>
                                    </div>
                                </div>
                            </div>

                            <!-- Profile -->
                            <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="position: relative;">
                                <a href="#" class="icon-header-noti js-show-profile-dropdown">
                                    <i class="zmdi zmdi-account" style="font-size: 22px;"></i>
                                </a>
                                
                                <!-- Dropdown Profile - EXACT SAME STYLE AS INDEX.PHP -->
                                <div class="profile-dropdown dis-none" 
                                    style="display: none; position: absolute; right: 0; top: 100%; min-width: 160px; background: white; border: 1px solid #e6e6e6; box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000; margin-top: 5px; padding: 15px 20px 8px 20px;">
                                    <div class="p-b-8">
                                        <a href="profile.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                            <i class="zmdi zmdi-account m-r-8"></i> Kelola Profil
                                        </a>
                                    </div>
                                    <div class="p-t-8 p-b-8 bor12">
                                        <a href="logout.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                            <i class="zmdi zmdi-power m-r-8"></i> Logout
                                        </a>
                                    </div>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11">
                                <a href="/TUGAS_AKHIR_KESYA/login.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                    <i class="zmdi zmdi-account m-r-8"></i> Login
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </nav>
            </div>	
        </div>

        <!-- Header Mobile -->
        <div class="wrap-header-mobile">
    <!-- Logo moblie -->        
    <div class="logo-mobile">
        <a href="index.php"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
    </div>

    <!-- Icon header -->
    <div class="wrap-icon-header flex-w flex-r-m m-r-15">

        <?php if (isset($_SESSION['id_user'])): ?>
            <!-- Cart icon mobile -->
            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" 
                data-notify="<?php echo getCartCount(); ?>">
                <i class="zmdi zmdi-shopping-cart"></i>
            </div>

            <!-- Notification icon mobile -->
            <?php if ($unreadPenyewaCount > 0): ?>
            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile" 
                data-notify="<?php echo $displayText; ?>">
            <?php else: ?>
            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile">
            <?php endif; ?>
                <i class="zmdi zmdi-notifications"></i>
            </div>

            <!-- Profile icon mobile -->
            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 js-show-profile-dropdown">
                <i class="zmdi zmdi-account"></i>
            </div>
        <?php else: ?>
            <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10" onclick="window.location.href='/TUGAS_AKHIR_KESYA/login.php'">
                <i class="zmdi zmdi-account"></i>
            </div>
        <?php endif; ?>
    </div>

    <!-- Button show menu -->
    <div class="btn-show-menu-mobile hamburger hamburger--squeeze">
        <span class="hamburger-box">
            <span class="hamburger-inner"></span>
        </span>
    </div>
</div>

        <!-- Menu Mobile -->
        <div class="menu-mobile">
            <ul class="topbar-mobile">
                <li>
                    <div class="left-top-bar">
                        Free shipping for standard order over $100
                    </div>
                </li>

                <li>
                    <div class="right-top-bar flex-w h-full">
                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            Help & FAQs
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            My Account
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            EN
                        </a>

                        <a href="#" class="flex-c-m p-lr-10 trans-04">
                            USD
                        </a>
                    </div>
                </li>
            </ul>

            <ul class="main-menu-m">
                <li>
                    <a href="index.php">Home</a>
                    <ul class="sub-menu-m">
                        <li><a href="profile_toko.php">Homepage 1</a></li>
                        <li><a href="home-02.html">Homepage 2</a></li>
                        <li><a href="home-03.html">Homepage 3</a></li>
                    </ul>
                    <span class="arrow-main-menu-m">
                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                    </span>
                </li>

                <li>
                    <a href="index.php">Shop</a>
                </li>

                <li>
                    <a href="transaksi.php" class="label1 rs1" data-label1="hot">Transaksi</a>
                </li>

                <li>
                    <a href="blog.html">Blog</a>
                </li>

                <li>
                    <a href="about.html">About</a>
                </li>

                <li>
                    <a href="contact.html">Contact</a>
                </li>
            </ul>
        </div>

        <!-- Modal Search -->
        <div class="modal-search-header flex-c-m trans-04 js-hide-modal-search">
            <div class="container-search-header">
                <button class="flex-c-m btn-hide-modal-search trans-04 js-hide-modal-search">
                    <img src="images/icons/icon-close2.png" alt="CLOSE">
                </button>

                <form class="wrap-search-header flex-w p-l-15">
                    <input class="plh3" type="text" name="search" placeholder="Search...">
                </form>
            </div>
        </div>
    </header>

    <!-- Cart -->
    <div class="header-cart flex-col-l p-l-65 p-r-25">
        <div class="header-cart-title flex-w flex-sb-m p-b-8">
            <span class="mtext-103 cl2">
                Your Cart (<?php echo getCartCount(); ?>)
            </span>

            <div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-cart">
                <i class="zmdi zmdi-close"></i>
            </div>
        </div>
        
        <div class="header-cart-content flex-w js-pscroll">
            <?php if (empty(getCartItems())): ?>
                <p class="stext-107 cl6 p-t-15">Your cart is empty</p>
            <?php else: ?>
                <ul class="header-cart-wrapitem w-full">
                    <?php 
                    $total = 0;
                    foreach (getCartItems() as $cartKey => $item): 
                        $productId = $item['product_id'];
                        $quantity = $item['quantity'];
                        $size = isset($item['size']) ? $item['size'] : '';
                        
                        // Get product details from database
                        $query = "SELECT id, judul_post, harga_sewa, SUBSTRING_INDEX(foto_kostum, ',', 1) AS foto_kostum 
                                FROM form_katalog WHERE id = ?";
                        $stmt = $conn->prepare($query);
                        $stmt->bind_param("i", $productId);
                        $stmt->execute();
                        $result_cart = $stmt->get_result();
                        $product = $result_cart->fetch_assoc();
                        
                        if ($product) {
                            $subtotal = $product['harga_sewa'] * $quantity;
                            $total += $subtotal;
                    ?>
                    <li class="header-cart-item flex-w flex-t m-b-12">
                        <div class="header-cart-item-img">
                            <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($product['foto_kostum']); ?>" 
                                onerror="this.onerror=null; this.src='images/default-product.jpg';" 
                                alt="IMG">
                        </div>

                        <div class="header-cart-item-txt p-t-8">
                            <a href="product-detail.php?id=<?php echo $product['id']; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                                <?php echo htmlspecialchars($product['judul_post']); ?>
                            </a>

                            <span class="header-cart-item-info">
                                <?php if ($size): ?>
                                    Size <?php echo htmlspecialchars($size); ?><br>
                                <?php endif; ?>
                                <?php echo $quantity; ?> x Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?>
                            </span>
                            <a href="?action=remove&id=<?php echo $product['id']; ?>&size=<?php echo urlencode($size); ?>" class="header-cart-item-remove cl1">
                                Remove
                            </a>
                        </div>
                    </li>
                    <?php } endforeach; ?>
                </ul>
                
                <div class="w-full">
                    <div class="header-cart-total w-full p-tb-40">
                        Total: Rp <?php echo number_format($total, 0, ',', '.'); ?>
                    </div>

                    <div class="header-cart-buttons flex-w w-full">
                        <a href="shoping-cart.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-r-8 m-b-10">
                            View Cart
                        </a>
                        <a href="checkout.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-b-10">
                            Check Out
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="wrap-header-cart js-panel-cart">
        <div class="s-full js-hide-cart"></div>

        <div class="header-cart flex-col-l p-l-65 p-r-25">
            <div class="header-cart-title flex-w flex-sb-m p-b-8">
                <span class="mtext-103 cl2">
                    Your Cart (<?php echo getCartCount(); ?>)
                </span>

                <div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-cart">
                    <i class="zmdi zmdi-close"></i>
                </div>
            </div>
            
            <div class="header-cart-content flex-w js-pscroll">
                <?php if (empty(getCartItems())): ?>
                    <p class="stext-107 cl6 p-t-15">Your cart is empty</p>
                <?php else: ?>
                    <ul class="header-cart-wrapitem w-full">
                        <?php 
                        $total = 0;
                        foreach (getCartItems() as $cartKey => $item): 
                            $productId = $item['product_id'];
                            $quantity = $item['quantity'];
                            $size = isset($item['size']) ? $item['size'] : '';
                            
                            // Get product details from database
                            $query = "SELECT id, judul_post, harga_sewa, SUBSTRING_INDEX(foto_kostum, ',', 1) AS foto_kostum 
                                    FROM form_katalog WHERE id = ?";
                            $stmt = $conn->prepare($query);
                            $stmt->bind_param("i", $productId);
                            $stmt->execute();
                            $result_cart = $stmt->get_result();
                            $product = $result_cart->fetch_assoc();
                            
                            if ($product) {
                                $subtotal = $product['harga_sewa'] * $quantity;
                                $total += $subtotal;
                        ?>
                        <li class="header-cart-item flex-w flex-t m-b-12">
                            <div class="header-cart-item-img">
                                <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($product['foto_kostum']); ?>" 
                                    onerror="this.onerror=null; this.src='images/default-product.jpg';" 
                                    alt="IMG">
                            </div>

                            <div class="header-cart-item-txt p-t-8">
                                <a href="product-detail.php?id=<?php echo $product['id']; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                                    <?php echo htmlspecialchars($product['judul_post']); ?>
                                </a>

                                <span class="header-cart-item-info">
                                    <?php if ($size): ?>
                                        Size <?php echo htmlspecialchars($size); ?><br>
                                    <?php endif; ?>
                                    <?php echo $quantity; ?> x Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?>
                                </span>
                                <a href="?action=remove&id=<?php echo $product['id']; ?>&size=<?php echo urlencode($size); ?>" class="header-cart-item-remove cl1">
                                    Remove
                                </a>
                            </div>
                        </li>
                        <?php } endforeach; ?>
                    </ul>
                    
                    <div class="w-full">
                        <div class="header-cart-total w-full p-tb-40">
                            Total: Rp <?php echo number_format($total, 0, ',', '.'); ?>
                        </div>

                        <div class="header-cart-buttons flex-w w-full">
                            <a href="shoping-cart.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-r-8 m-b-10">
                                View Cart
                            </a>
                            <a href="checkout.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-b-10">
                                Check Out
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Notification Panel Mobile -->
        <div class="wrap-header-notification js-panel-notification">
            <div class="s-full js-hide-notification"></div>
            
            <div class="header-notification">
                <div class="header-notification-title">
                    <span>Notifikasi</span>
                    <div class="js-hide-notification" style="cursor: pointer; font-size: 20px;">
                        <i class="zmdi zmdi-close"></i>
                    </div>
                </div>
                
                <div class="header-notification-content">
                    <?php if (empty($penyewaNotifications) || (count($penyewaNotifications) == 1 && $penyewaNotifications[0]['id'] == 0)): ?>
                        <div class="notification-empty">
                            <i class="zmdi zmdi-info-outline" style="font-size: 32px; color: #ccc; margin-bottom: 15px;"></i>
                            <p>Belum ada notifikasi</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($penyewaNotifications as $notification): ?>
                            <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?> <?php echo $notification['class']; ?>"
                                data-id="<?php echo $notification['id']; ?>"
                                data-type="<?php echo htmlspecialchars($notification['type']); ?>"
                                data-transaksi="<?php echo htmlspecialchars($notification['id_transaksi'] ?? ''); ?>">
                                <div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                                <div class="notification-time"><?php echo timeAgo($notification['created_at']); ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Transaksi Content -->
    <!-- Transaksi Content -->
<section class="bg0 p-t-104 p-b-116">
    <div class="container-fluid">
        <div class="flex-w flex-tr">
            <div class="w-full p-lr-15-lg" style="margin-top: -50px;">
                <div class="transaction-history-section">
                    <h4 class="mtext-105 cl2 txt-center p-b-30">
                        <i class="fa fa-history m-r-10"></i>Riwayat Transaksi
                    </h4>

                    <!-- Filter Section -->
                    <div class="filter-section">
                        <div class="row align-items-center">
                            <div class="col-md-6">
                                <label for="filterStatus">
                                    <i class="fa fa-filter m-r-5"></i>Filter Status Transaksi
                                </label>
                                <select id="filterStatus" name="filter_status" class="form-control">
                                    <option value="">-- Semua Status --</option>
                                    <option value="waiting_validation" <?php if(isset($_GET['filter_status']) && $_GET['filter_status']=='waiting_validation') echo 'selected'; ?>>Menunggu validasi pesanan</option>
                                    <option value="approved" <?php if(isset($_GET['filter_status']) && $_GET['filter_status']=='approved') echo 'selected'; ?>>Pesanan diterima dan sedang diproses</option>
                                    <option value="waiting_return_confirmation" <?php if(isset($_GET['filter_status']) && $_GET['filter_status']=='waiting_return_confirmation') echo 'selected'; ?>>Menunggu konfirmasi pengembalian kostum</option>
                                    <option value="refunded" <?php if(isset($_GET['filter_status']) && $_GET['filter_status']=='refunded') echo 'selected'; ?>>Pesanan direfund</option>
                                    <option value="admin_refund_completed" <?php if(isset($_GET['filter_status']) && $_GET['filter_status']=='admin_refund_completed') echo 'selected'; ?>>Refund Admin Berhasil</option>
                                </select>
                            </div>
                            <div class="col-md-6 text-right">
                                <small class="text-muted">
                                    <i class="fa fa-info-circle m-r-5"></i>
                                    Total transaksi: <strong><?php echo $total_records; ?></strong>
                                    <?php if ($total_pages > 1): ?>
                                    | Halaman <strong><?php echo $page; ?></strong> dari <strong><?php echo $total_pages; ?></strong>
                                    <?php endif; ?>
                                </small>
                            </div>
                        </div>
                    </div>

                    <!-- Refund Information Section -->
                    <div class="alert alert-info refund-info-section" style="border-radius: 10px; border-left: 4px solid #17a2b8; background-color: #f8f9fa;">
                        <div class="row align-items-center">
                            <div class="col-md-1 text-center">
                                <i class="fa fa-info-circle" style="font-size: 24px; color: #17a2b8;"></i>
                            </div>
                            <div class="col-md-11">
                                <h5 style="color: #17a2b8; margin-bottom: 8px; font-weight: 600;">
                                    <i class="fa fa-money"></i> Informasi Penting Tentang Refund
                                </h5>
                                <p style="margin-bottom: 5px; color: #495057;">
                                    <strong>Perhatian:</strong> Pengajuan refund hanya dapat dilakukan selama pesanan masih dalam status 
                                    <span class="badge badge-warning">"Menunggu Validasi Pesanan"</span>.
                                </p>
                                <p style="margin-bottom: 0; color: #495057;">
                                    <i class="fa fa-clock-o"></i> <strong>Batas Waktu:</strong> Segera ajukan refund sebelum admin memvalidasi pesanan Anda. 
                                    Setelah Admin memvalidasi pesanan anda, tombol refund akan hilang dan pengajuan refund tidak lagi dapat dilakukan.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Transaction Table -->
                    <div class="table-container">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th style="width: 5%;">No</th>
                                        <th style="width: 10%;">ID Transaksi</th>
                                        <th style="width: 6%; text-align: center;">Foto</th>
                                        <th style="width: 12%;">Nama Kostum</th>
                                        <th style="width: 10%;">Penyedia</th>
                                        <th style="width: 6%; text-align: center;">Ukuran</th>
                                        <th style="width: 5%; text-align: center;">Qty</th>
                                        <th style="width: 8%; text-align: right;">Harga Satuan</th>
                                        <th style="width: 8%; text-align: right;">Total Harga</th>
                                        <th style="width: 8%; text-align: center;">Tanggal Sewa</th>
                                        <th style="width: 8%; text-align: center;">Tanggal Selesai</th>
                                        <th style="width: 8%; text-align: center;">Status</th>
                                        <th style="width: 16%; text-align: center;">Aksi</th>
                                    </tr>
                                </thead>
                            <tbody>
                                <?php 
                                $no = 1;
                                if ($result->num_rows > 0):
                                    while ($row = $result->fetch_assoc()): 

                                         $foto_kostum = 'default.jpg';
                                        if (!empty($row['foto_kostum'])) {
                                            $foto_kostum = $row['foto_kostum'];
                                        }

                                        $display_status = $row['status'];

                                        if (!empty($row['admin_refund_status']) && $row['admin_refund_status'] == 'processed') {
                                            $display_status = 'admin_refund_completed';
                                        } 
                                        elseif ($row['status'] == 'refunded' || (!empty($row['status_validasi']) && $row['status_validasi'] == 'refunded')) {
                                            $display_status = 'admin_refund_completed';
                                        }
                                        // Prioritas kedua: refund dari penyewa completed
                                        elseif (!empty($row['refund_penyewa_status']) && $row['refund_penyewa_status'] == 'completed') {
                                            $display_status = 'refund_penyewa_completed';
                                        }
                                        // Status lainnya sesuai dengan logic yang sudah ada
                                        elseif ($row['status'] == 'pending') {
                                            $display_status = 'waiting_validation';
                                        } elseif ($row['status'] == 'approved' || $row['status'] == 'all_providers_approved') {
                                            $display_status = 'approved';
                                        } elseif ($row['status'] == 'provider_confirmed_received') {
                                            $display_status = 'provider_confirmed_received';
                                        } elseif ($row['status'] == 'customer_confirmed_received') {
                                            $display_status = 'costume_received';
                                        } elseif ($row['status'] == 'both_confirmed_received') {
                                            $display_status = 'both_confirmed_received';
                                        } elseif ($row['status'] == 'provider_confirmed_returned') {
                                            $display_status = 'provider_confirmed_returned';
                                        } elseif ($row['status'] == 'customer_confirmed_return') {
                                            $display_status = 'costume_returned';
                                        } elseif ($row['status'] == 'both_confirmed_returned') {
                                            $display_status = '';
                                        }

                                        // Set class CSS berdasarkan display_status
                                        switch($display_status) {
                                            case 'admin_refund_completed':
                                                $status_class = 'badge badge-success';
                                                $status_text = 'Refund Berhasil Diproses';
                                                break;
                                            case 'refunded':
                                                $status_text = 'Refund Berhasil (Admin)';
                                                $status_class = 'badge-success';
                                                break;                                          
                                            case 'refund_penyewa_completed':
                                                $status_class = 'badge badge-success';
                                                break;
                                            case 'refund_penyewa_processing':
                                                $status_class = 'badge badge-warning';
                                                break;

                                            case 'refund_processing':
                                                $status_class = 'badge badge-warning';
                                                break;
                                            case 'refund_requested':
                                                $status_class = 'badge badge-warning';
                                                break;
                                            case 'waiting_validation':
                                                $status_class = 'badge badge-secondary';
                                                break;
                                            case 'approved':
                                                $status_class = 'badge badge-info';
                                                break;
                                            case 'provider_confirmed_received':
                                                $status_class = 'badge badge-primary';
                                                break;
                                            case 'costume_received':
                                                $status_class = 'badge badge-primary';
                                                break;
                                            case 'both_confirmed_received':
                                                $status_class = 'badge badge-primary';
                                                break;
                                            case 'costume_returned':
                                                $status_class = 'badge badge-success';
                                                break;
                                            case 'both_confirmed_returned':
                                                $status_text = 'Penyewaan Telah Selesai'; 
                                                $status_class = 'badge badge-success';
                                                break;
                                            case 'customer_returned':
                                                $status_class = 'badge badge-success';
                                                $status_text = 'Kostum Telah Dikembalikan';
                                                break;
                                            default:
                                                $status_class = 'badge badge-secondary';
                                        }

                                        // Set text status
                                        switch($display_status) {
                                            case 'refund_penyewa_completed':
                                                $status_text = 'Refund Berhasil';
                                                break;
                                            case 'refund_penyewa_processing':
                                                $status_text = 'Refund Sedang Diproses';
                                                break;
                                            case 'refunded':
                                                $status_text = 'Refund Berhasil (Admin)';
                                                break;
                                            case 'refund_processing':
                                                $status_text = 'Refund Sedang Diproses (Admin)';
                                                break;
                                            case 'refund_requested':
                                                $status_text = 'Refund Diajukan - Menunggu Admin';
                                                break;
                                            case 'waiting_validation':
                                                $status_text = 'Menunggu Validasi Pesanan';
                                                break;
                                            case 'approved':
                                                $status_text = 'Pesanan Disetujui';
                                                break;
                                            case 'provider_confirmed_received':
                                                $status_text = 'Penyedia Konfirmasi Diambil';
                                                break;
                                            case 'costume_received':
                                                $status_text = 'Kostum Diterima';
                                                break;
                                            case 'both_confirmed_received':
                                                $status_text = 'Kostum Diterima (Konfirmasi Lengkap)';
                                                break;
                                            case 'costume_returned':
                                                $status_text = 'Kostum Dikembalikan';
                                                break;
                                            case 'both_confirmed_returned':
                                                $status_text = 'Penyewan Telah Selesai';
                                                break;
                                            case 'refund_processing':
                                                $status_text = 'Pesanan Ditolak - Proses Refund';
                                                break;
                                            case 'waiting_validation_refund':
                                                $status_text = 'Menunggu Validasi - Refund Diajukan';
                                                break;
                                            default:
                                                $status_text = ucfirst(str_replace('_', ' ', $display_status));
                                        }

                                        // Jika filter dipilih, tampilkan hanya data yang sesuai
                                        if (!empty($_GET['filter_status'])) {
                                            $filter_match = false;
                                            
                                            switch($_GET['filter_status']) {
                                                case 'waiting_validation':
                                                    // HANYA tampilkan status yang benar-benar waiting validation
                                                    // JANGAN termasuk status yang berkaitan dengan refund/rejection
                                                    $filter_match = ($display_status == 'waiting_validation' && 
                                                                $row['status'] != 'refunded' && 
                                                                $row['status'] != 'rejected' &&
                                                                empty($row['refund_status']) &&
                                                                empty($row['admin_refund_status']));
                                                    break;
                                                case 'approved':
                                                    // Tampilkan status approved - PERBAIKAN: lebih fleksibel
                                                    $filter_match = (
                                                        $display_status == 'approved' || 
                                                        $row['status'] == 'approved' || 
                                                        $row['status'] == 'all_providers_approved'
                                                    );
                                                    break;
                                                case 'waiting_return_confirmation':
                                                    // Hanya tampilkan status menunggu konfirmasi pengembalian
                                                    $filter_match = ($display_status == 'provider_confirmed_returned' || 
                                                                $display_status == 'costume_received' ||
                                                                $display_status == 'both_confirmed_received');
                                                    break;
                                                case 'refunded':
                                                    // Hanya tampilkan status refund yang sudah selesai
                                                    $filter_match = ($display_status == 'admin_refund_completed' || 
                                                                $display_status == 'refund_penyewa_completed' ||
                                                                $display_status == 'refunded');
                                                    break;
                                                case 'admin_refund_completed':
                                                    // Hanya tampilkan refund admin yang selesai
                                                    $filter_match = ($display_status == 'admin_refund_completed');
                                                    break;
                                            }
                                            
                                            if (!$filter_match) continue;
                                        }
                                        
                                ?>
                                
                                <tr>
                                        <td class="text-center"><?php echo $no++; ?></td>
                                        <td class="text-center">
                                            <strong><?php echo htmlspecialchars($row['id_transaksi']); ?></strong>
                                        </td>
                                        <td class="text-center">
                                            <?php
                                            $foto_kostum = 'default.jpg';
                                            if (!empty($row['foto_kostum'])) {
                                                $foto_kostum = $row['foto_kostum'];
                                            }
                                            ?>
                                            <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($foto_kostum); ?>" 
                                                 class="costum-image"
                                                 alt="<?php echo htmlspecialchars($row['nama_kostum']); ?>"
                                                 onerror="this.onerror=null; this.src='../bibong/foto_kostum/default.jpg';">
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($row['nama_kostum'] ?: 'Data tidak tersedia'); ?></strong>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['penyedia'] ?? 'N/A'); ?></td>
                                        <td class="text-center">
                                            <span class="badge badge-primary"><?php echo htmlspecialchars($row['size'] ?? '-'); ?></span>
                                        </td>
                                        <td class="text-center"><?php echo (int)($row['quantity'] ?? 1); ?></td>
                                        <td class="text-right">
                                            Rp <?php echo number_format($row['harga_satuan'] ?? 0, 0, ',', '.'); ?>
                                        </td>
                                        <td class="text-right">
                                            <strong>Rp <?php echo number_format($row['subtotal'] ?? ($row['harga_satuan'] * $row['quantity']), 0, ',', '.'); ?></strong>
                                        </td>
                                        <td class="text-center">
                                            <?php 
                                            $tanggal_mulai = '';
                                            if (!empty($row['tanggal_peminjaman'])) {
                                                $dates = explode(',', $row['tanggal_peminjaman']);
                                                $tanggal_mulai = !empty($dates[0]) ? date('d/m/Y', strtotime($dates[0])) : '-';
                                            } else {
                                                $tanggal_mulai = !empty($row['tanggal_sewa']) ? date('d/m/Y', strtotime($row['tanggal_sewa'])) : '-';
                                            }
                                            echo $tanggal_mulai;
                                            ?>
                                        </td>
                                        <td class="text-center">
                                            <?php 
                                            $tanggal_akhir = '';
                                            if (!empty($row['tanggal_peminjaman'])) {
                                                $dates = explode(',', $row['tanggal_peminjaman']);
                                                $tanggal_akhir = !empty($dates[count($dates)-1]) ? date('d/m/Y', strtotime($dates[count($dates)-1])) : '-';
                                            } else {
                                                $tanggal_akhir = !empty($row['tanggal_selesai']) ? date('d/m/Y', strtotime($row['tanggal_selesai'])) : '-';
                                            }
                                            echo $tanggal_akhir;
                                            ?>
                                        </td>
                                    <td class="text-center">
                                        <?php
                                        $current_status = $row['status'];

                                        $status_class = '';
                                        $status_text = '';
                                        $display_status = '';

                                        if (!empty($row['admin_refund_status']) && $row['admin_refund_status'] == 'processed') {
                                            $display_status = 'admin_refund_completed';
                                            $status_class = 'badge badge-success';
                                            $status_text = 'Refund Berhasil Diproses';
                                        } 
                                        // TAMBAHKAN INI - prioritas kedua untuk transaksi yang status_validasi = 'refunded'
                                        elseif ($row['status'] == 'refunded' || $row['status_validasi'] == 'refunded') {
                                            $display_status = 'admin_refund_completed';
                                            $status_class = 'badge badge-success';
                                            $status_text = 'Refund Berhasil Diproses';
                                        }
                                        // Cek apakah ada refund dari penyewa yang sudah diproses  
                                        elseif (!empty($row['refund_penyewa_status']) && $row['refund_penyewa_status'] == 'processed') {
                                            $display_status = 'refund_penyewa_completed';
                                        } 
                                        // Cek refund dari provider rejection (completed)
                                        elseif (!empty($row['refund_status']) && $row['refund_status'] == 'completed') {
                                            $status_class = 'badge badge-success';
                                            $status_text = 'Pesanan Ditolak dan Sudah Refund';
                                            $display_status = 'refunded';
                                        } 
                                        // Cek refund dari provider rejection (processed) - HANYA jika bukan dari admin
                                        elseif (!empty($row['refund_status']) && $row['refund_status'] == 'processed' && empty($row['admin_refund_status'])) {
                                            $status_class = 'badge badge-warning';
                                            $status_text = 'Pesanan Ditolak - Proses Refund';
                                            $display_status = 'refund_processing';
                                        } else {
                                            // 2. Jika belum ada refund, cek status normal
                                            switch($row['status']) {
                                                case 'pending':
                                                case 'pending_provider_approval':
                                                case 'approved_by_admin':
                                                case 'validated':
                                                case 'admin_approved':
                                                case 'waiting_provider':
                                                case 'provider_rejected': // PENTING: Jika ditolak penyedia, tetap tampilkan "Menunggu Validasi"
                                                    // Cek jika ada refund yang sedang diproses - JANGAN masukkan ke waiting_validation
                                                    if (!empty($row['refund_status']) && $row['refund_status'] == 'processed') {
                                                        $status_class = 'badge badge-info';
                                                        $status_text = 'Pesanan Ditolak - Proses Refund';
                                                        $display_status = 'refund_processing';
                                                    } 
                                                    // Cek jika status adalah provider_rejected dengan refund
                                                    elseif ($row['status'] == 'provider_rejected' && !empty($row['refund_status'])) {
                                                        $status_class = 'badge badge-info';
                                                        $status_text = 'Pesanan Ditolak - Proses Refund';
                                                        $display_status = 'refund_processing';
                                                    }
                                                    else {
                                                        $status_class = 'badge badge-warning';
                                                        $status_text = 'Menunggu Validasi Pesanan';
                                                        $display_status = 'waiting_validation';
                                                    }
                                                    break;
                                                case 'all_providers_approved':
                                                case 'approved':
                                                    $status_class = 'badge badge-success';
                                                    $status_text = 'Pesanan Diterima dan Sedang Diproses';
                                                    $display_status = 'approved';
                                                    break;
                                                case 'customer_returned':
                                                    $status_class = 'badge badge-success';
                                                    $status_text = 'Kostum Telah Dikembalikan';
                                                    $display_status = 'customer_returned';
                                                    break;
                                                case 'provider_confirmed_received':
                                                    $status_class = 'badge badge-warning';
                                                    $status_text = 'Penyedia <br> konfirmasi';
                                                    $display_status = 'provider_confirmed_received';
                                                    break;
                                                case 'both_confirmed_received':
                                                    $status_class = 'badge badge-info';
                                                    $status_text = 'Pesanan Telah Diterima (Kedua Pihak Konfirmasi)';
                                                    $display_status = 'both_confirmed_received';
                                                    break;
                                                case 'refund_requested':
                                                    $status_class = 'badge badge-info';
                                                    $status_text = 'Refund Diajukan - Menunggu Admin';
                                                    $display_status = 'refund_requested';
                                                    break;
                                                case 'provider_confirmed_returned':
                                                    $status_class = 'badge badge-warning';
                                                    $status_text = 'Penyedia Konfirmasi Kostum Dikembalikan - Menunggu Konfirmasi Anda';
                                                    $display_status = 'provider_confirmed_returned';
                                                    break;
                                                case 'costume_received':
                                                    // Cek apakah provider sudah konfirmasi return
                                                    if (!empty($row['provider_return_confirmed'])) {
                                                        $status_class = 'badge badge-warning';
                                                        $status_text = 'Penyedia Konfirmasi Kostum Dikembalikan - Menunggu Konfirmasi Anda';
                                                        $display_status = 'provider_confirmed_returned';
                                                    } else {
                                                        $status_class = 'badge badge-info';
                                                        $status_text = 'Pesanan Telah Diterima oleh Penyewa';
                                                        $display_status = 'costume_received';
                                                    }
                                                    break;
                                                case 'costume_returned':
                                                    $status_class = 'badge badge-primary';
                                                    $status_text = 'Kostum Telah Dikembalikan';
                                                    $display_status = 'costume_returned';
                                                    break;
                                                case 'rejected':
                                                    $status_class = 'badge badge-danger';
                                                    $status_text = 'Ditolak Admin';
                                                    $display_status = 'rejected';
                                                    break;
                                                case 'refund_processed':
                                                    $status_class = 'badge badge-info';
                                                    $status_text = 'Pesanan Ditolak dan Sudah Direfund';
                                                    $display_status = 'refund_processed';
                                                    break;
                                                default:
                                                    // Status lain yang belum terdefinisi
                                                    if (strpos($row['status'], 'admin') !== false || 
                                                        strpos($row['status'], 'validated') !== false || 
                                                        strpos($row['status'], 'approve') !== false ||
                                                        $row['status'] == 'validated' ||
                                                        $row['status'] == 'waiting_provider') {
                                                        $status_class = 'badge badge-warning';
                                                        $status_text = 'Menunggu Validasi Pesanan';
                                                        $display_status = 'waiting_validation';
                                                    } else {
                                                        $status_class = 'badge badge-secondary';
                                                        $status_text = 'Status: ' . ucfirst($row['status']);
                                                        $display_status = 'unknown';
                                                    }
                                            }
                                        }
                                        ?>
                                        <span class="<?php echo $status_class; ?>" style="padding: 8px 16px; border-radius: 15px; font-size: 13px;">
                                            <?php echo $status_text; ?>
                                        </span>
                                    </td>
                                    <td style="vertical-align: middle; text-align: center;">
                                        <div class="action-buttons">

                                            <?php if ($display_status == 'admin_refund_completed'): ?>
                                                <!-- Status refund admin selesai: hanya tombol Detail Refund -->
                                                <button class="btn btn-sm btn-info" onclick="showAdminRefundDetail('<?php echo $row['id_transaksi']; ?>', '<?php echo $row['admin_refund_id']; ?>')" style="margin: 3px; padding: 8px 15px; font-size: 13px;">
                                                    <i class="fa fa-money"></i> Detail Refund
                                                </button>
                                        
                                            <?php elseif ($display_status == 'refund_penyewa_completed'): ?>
                                                <!-- Status refund penyewa selesai: hanya tombol Detail Refund Penyewa -->
                                                <?php 
                                                // Cari ID refund penyewa untuk item yang sudah completed
                                                $refund_penyewa_id = null;
                                                if (!empty($row['refund_penyewa_id'])) {
                                                    $refund_penyewa_id = $row['refund_penyewa_id'];
                                                } else {
                                                    // Jika tidak ada di query, cari manual
                                                    $checkRefundQuery = "SELECT id FROM refunds_penyewa 
                                                                        WHERE id_transaksi = ? AND id_produk = ? AND id_penyewa = ? 
                                                                        AND status_refund = 'completed'";
                                                    $checkStmt = $conn->prepare($checkRefundQuery);
                                                    $checkStmt->bind_param("sii", $row['id_transaksi'], $row['id_produk'], $user_id);
                                                    $checkStmt->execute();
                                                    $checkResult = $checkStmt->get_result();
                                                    if ($checkResult->num_rows > 0) {
                                                        $refundData = $checkResult->fetch_assoc();
                                                        $refund_penyewa_id = $refundData['id'];
                                                    }
                                                    $checkStmt->close();
                                                }
                                                ?>
                                                <?php if ($refund_penyewa_id): ?>
                                                    <button class="btn btn-sm btn-info" onclick="showRefundPenyewaDetail('<?php echo $row['id_transaksi']; ?>', '<?php echo $refund_penyewa_id; ?>')">
                                                        <i class="fa fa-money"></i> Detail Refund
                                                    </button>
                                                <?php else: ?>
                                                    <span class="badge badge-success">Refund Selesai</span>
                                                <?php endif; ?>
                                            
                                            <?php elseif ($display_status == 'refunded'): ?>
                                                <!-- Status refund admin selesai: hanya tombol Detail Refund Admin -->
                                                <button class="btn btn-sm btn-info" onclick="showRefundDetail('<?php echo $row['id_transaksi']; ?>', '<?php echo $row['refund_id']; ?>')">
                                                    <i class="fa fa-money"></i> Detail Refund (Admin)
                                                </button>
                                            
                                            <?php else: ?>
                                                <button class="btn btn-sm btn-outline-primary" onclick="viewDetail('<?php echo $row['id_transaksi']; ?>', '<?php echo $row['id_penyedia']; ?>', '<?php echo $row['id_item']; ?>')">
                                                    <i class="fa fa-eye"></i> Detail
                                                </button>

                                            <?php if ($display_status == 'refund_penyewa_processing'): ?>
                                                    <!-- Status sedang diproses refund penyewa -->
                                                    <span class="badge badge-warning" style="padding: 8px 16px; border-radius: 15px; font-size: 11px;">
                                                        Refund Penyewa Sedang Diproses
                                                    </span>

                                                <?php elseif ($display_status == 'refund_processing'): ?>
                                                    <!-- Status sedang diproses refund admin -->
                                                    <span class="badge badge-warning" style="padding: 8px 16px; border-radius: 15px; font-size: 11px;">
                                                        Refund Admin Sedang Diproses
                                                    </span>

                                                <?php elseif ($display_status == 'waiting_validation'): ?>
                                                    <?php 
                                                    // Query untuk mengecek status_item dari transaksi_items yang specific
                                                    $checkItemStatusQuery = "SELECT status_item FROM transaksi_items WHERE id_transaksi = ? AND id_item = ?";
                                                    $stmtCheckItem = $conn->prepare($checkItemStatusQuery);
                                                    $stmtCheckItem->bind_param("si", $row['id_transaksi'], $row['id_item']);
                                                    $stmtCheckItem->execute();
                                                    $itemStatusResult = $stmtCheckItem->get_result();
                                                    $itemStatus = $itemStatusResult->fetch_assoc();
                                                    $stmtCheckItem->close();
                                                    ?>
                                                    
                                                    <?php if ($itemStatus && $itemStatus['status_item'] == 'pending'): ?>
                                                        <!-- Show refund button for pending items -->
                                                        <button class="btn btn-sm btn-warning" onclick="requestRefund('<?php echo $row['id_transaksi']; ?>', <?php echo $row['id_item']; ?>, '<?php echo addslashes($row['nama_kostum']); ?>')" style="margin: 3px; padding: 8px 15px; font-size: 13px;">
                                                            <i class="fa fa-money"></i> Refund
                                                        </button>

                                                    <?php elseif ($row['status'] == 'refund_requested'): ?>
                                                        <!-- Tampilkan status menunggu jika sudah request refund -->
                                                        <span class="text-muted">
                                                            <i class="fa fa-clock-o"></i> Menunggu Admin
                                                        </span>
                                                    <?php endif; ?>

                                                <?php elseif ($display_status == 'approved'): ?>
                                                    <!-- Tombol "Pesanan Telah Diambil" -->
                                                    <button class="btn btn-sm btn-success" onclick="confirmReceiveCostume('<?php echo $row['id_transaksi']; ?>', '<?php echo $row['id_penyedia']; ?>', '<?php echo $row['id_item']; ?>', '<?php echo addslashes($row['nama_kostum']); ?>')" style="margin: 3px; padding: 8px 15px; font-size: 13px;">
                                                        <i class="fa fa-check"></i> Pesanan Telah Diambil
                                                    </button>
                                                <?php elseif ($display_status == 'provider_confirmed_received'): ?>
                                                    <!-- Tombol konfirmasi penyewa -->
                                                    <button class="btn btn-sm btn-success" onclick="confirmReceiveCostume('<?php echo $row['id_transaksi']; ?>', '<?php echo $row['id_penyedia']; ?>', '<?php echo $row['id_item']; ?>', '<?php echo htmlspecialchars($row['nama_kostum'], ENT_QUOTES); ?>')" style="margin: 3px; padding: 8px 15px; font-size: 13px;">
                                                        <i class="fa fa-check"></i> Konfirmasi Saya Sudah Terima
                                                    </button>
                                                
                                                <?php elseif ($display_status == 'costume_received' || $display_status == 'both_confirmed_received'|| $display_status == 'provider_confirmed_returned'): ?>
                                                    <?php 
                                                    // Cek apakah customer sudah konfirmasi return dengan pengecekan tabel exists
                                                    $customerReturned = false;
                                                    $checkTableExists = $conn->query("SHOW TABLES LIKE 'customer_return_confirmations'");
                                                    if ($checkTableExists->num_rows > 0) {
                                                        $checkCustomerReturn = "SELECT COUNT(*) as count FROM customer_return_confirmations 
                                                                            WHERE id_transaksi = ? AND id_item = ? AND id_user = ?";
                                                        $stmtCustomerCheck = $conn->prepare($checkCustomerReturn);
                                                        if ($stmtCustomerCheck) {
                                                            $stmtCustomerCheck->bind_param("sii", $row['id_transaksi'], $row['id_item'], $user_id);
                                                            $stmtCustomerCheck->execute();
                                                            $result_check = $stmtCustomerCheck->get_result();
                                                            if ($result_check) {
                                                                $customerReturned = $result_check->fetch_assoc()['count'] > 0;
                                                            }
                                                        }
                                                    }
                                                    ?>
                                                    
                                                    <?php if (!$customerReturned): ?>
                                                        <button class="btn btn-warning btn-sm mt-1" 
                                                                onclick="confirmReturnCostume('<?php echo $row['id_transaksi']; ?>', <?php echo $row['id_penyedia']; ?>, <?php echo $row['id_item']; ?>, '<?php echo addslashes($row['nama_kostum']); ?>')"
                                                            <i class="fa fa-undo"></i> Kostum Telah Dikembalikan
                                                        </button>
                                                    <?php endif; ?>
                            
                                                <?php elseif ($display_status == 'costume_returned'): ?>
                                                    <!-- Status selesai -->
                                                    <span class="badge badge-success" style="padding: 8px 16px; border-radius: 15px; font-size: 13px;">
                                                        <i class="fa fa-check-circle"></i> Penyewaan Telah Selesai
                                                    </span>
                                                <?php elseif ($row['status'] == 'provider_confirmed_return'): ?>
                                                    <span class="badge badge-warning">Penyedia konfirmasi return</span>
                                                    
                                                    <?php 
                                                    // Cek apakah customer sudah konfirmasi return dengan pengecekan tabel exists
                                                    $customerReturned = false;
                                                    $checkTableExists = $conn->query("SHOW TABLES LIKE 'customer_return_confirmations'");
                                                    if ($checkTableExists->num_rows > 0) {
                                                        $checkCustomerReturn = "SELECT COUNT(*) as count FROM customer_return_confirmations 
                                                                            WHERE id_transaksi = ? AND id_item = ? AND id_user = ?";
                                                        $stmtCustomerCheck = $conn->prepare($checkCustomerReturn);
                                                        if ($stmtCustomerCheck) {
                                                            $stmtCustomerCheck->bind_param("sii", $row['id_transaksi'], $row['id_item'], $user_id);
                                                            $stmtCustomerCheck->execute();
                                                            $result_check = $stmtCustomerCheck->get_result();
                                                            if ($result_check) {
                                                                $customerReturned = $result_check->fetch_assoc()['count'] > 0;
                                                            }
                                                        }
                                                    }
                                                    ?>
                                                            
                                                <?php elseif ($display_status == 'both_confirmed_returned'): ?>
                                                    <!-- Kedua pihak sudah konfirmasi return -->
                                                    <span class="badge badge-success" style="padding: 8px 16px;">
                                                        <i class="fa fa-check-circle"></i> Penyewaan Telah Selesai
                                                    </span>

            
                                                <?php elseif ($row['status'] == 'rejected'): ?>
                                                    <?php if (!empty($row['provider_rejection_reason'])): ?>
                                                        <button class="btn btn-danger btn-sm" onclick="showProviderRejectionDetail('<?php echo $row['id_transaksi']; ?>', '<?php echo htmlspecialchars($row['provider_rejection_reason']); ?>')">
                                                            <i class="fa fa-exclamation-triangle"></i> Lihat Alasan
                                                        </button>
                                                    <?php endif; ?>

                                                <?php endif; ?>

                                                <?php if ($display_status != 'refunded'): ?>
                                                    <!-- Tombol hapus hanya muncul jika bukan status refunded
                                                    <button class="btn btn-sm btn-danger" onclick="deleteTransaction('<?php echo $row['id_transaksi']; ?>', '<?php echo htmlspecialchars($row['nama_kostum'], ENT_QUOTES); ?>')" style="margin: 3px; padding: 8px 15px; font-size: 13px;">
                                                        <i class="fa fa-trash"></i> Hapus
                                                    </button> -->
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php 
                                    endwhile;
                                else:
                                ?>
                                <tr>
                                    <td colspan="13">
                                        <div class="empty-state">
                                            <i class="fa fa-inbox"></i>
                                            <p>Belum ada transaksi</p>
                                            <a href="index.php" class="btn btn-primary mt-3">
                                                <i class="fa fa-shopping-bag m-r-5"></i>Mulai Berbelanja
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Paging Section -->
                    <?php if ($total_pages > 1): ?>
                    <div class="pagination-info">
                        Menampilkan <?php echo ($offset + 1); ?> - <?php echo min($offset + $result->num_rows, $total_records); ?> dari <?php echo $total_records; ?> transaksi
                    </div>
                    
                    <div class="pagination-container">
                        <ul class="pagination">
                            <!-- Previous Page -->
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?><?php echo isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : ''; ?>" aria-label="Previous">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                            
                            <!-- Page Numbers -->
                            <?php
                            // Tampilkan maksimal 5 halaman di sekitar halaman aktif
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            // Jika di awal, tampilkan lebih banyak halaman di kanan
                            if ($start_page == 1) {
                                $end_page = min($total_pages, 5);
                            }
                            
                            // Jika di akhir, tampilkan lebih banyak halaman di kiri
                            if ($end_page == $total_pages) {
                                $start_page = max(1, $total_pages - 4);
                            }
                            
                            // Tampilkan halaman pertama jika tidak termasuk
                            if ($start_page > 1) {
                                echo '<li class="page-item"><a class="page-link" href="?page=1' . (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') . '">1</a></li>';
                                if ($start_page > 2) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                            }
                            
                            for ($i = $start_page; $i <= $end_page; $i++) {
                                $active_class = $i == $page ? 'active' : '';
                                echo '<li class="page-item ' . $active_class . '"><a class="page-link" href="?page=' . $i . (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') . '">' . $i . '</a></li>';
                            }
                            
                            // Tampilkan halaman terakhir jika tidak termasuk
                            if ($end_page < $total_pages) {
                                if ($end_page < $total_pages - 1) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                echo '<li class="page-item"><a class="page-link" href="?page=' . $total_pages . (isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : '') . '">' . $total_pages . '</a></li>';
                            }
                            ?>
                            
                            <!-- Next Page -->
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?><?php echo isset($_GET['filter_status']) ? '&filter_status=' . htmlspecialchars($_GET['filter_status']) : ''; ?>" aria-label="Next">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                    <?php endif; ?>

                    <div class="text-center mt-4">
                        <a href="index.php" class="flex-c-m stext-101 cl0 size-117 bg3 bor14 hov-btn3 p-lr-15 trans-04 pointer">
                            <i class="fa fa-shopping-bag m-r-10"></i>Kembali Belanja
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="bg3 p-t-75 p-b-32">
        <div class="container">
            <div class="row">
                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Categories
                    </h4>

                    <ul>
                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Women
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Men
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Shoes
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Watches
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Help
                    </h4>

                    <ul>
                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Track Order
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Returns 
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                Shipping
                            </a>
                        </li>

                        <li class="p-b-10">
                            <a href="#" class="stext-107 cl7 hov-cl1 trans-04">
                                FAQs
                            </a>
                        </li>
                    </ul>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        GET IN TOUCH
                    </h4>

                    <p class="stext-107 cl7 size-201">
                        Any questions? Let us know in store at 8th floor, 379 Hudson St, New York, NY 10018 or call us on (+1) 96 716 6879
                    </p>

                    <div class="p-t-27">
                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-facebook"></i>
                        </a>

                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-instagram"></i>
                        </a>

                        <a href="#" class="fs-18 cl7 hov-cl1 trans-04 m-r-16">
                            <i class="fa fa-pinterest-p"></i>
                        </a>
                    </div>
                </div>

                <div class="col-sm-6 col-lg-3 p-b-50">
                    <h4 class="stext-301 cl0 p-b-30">
                        Newsletter
                    </h4>

                    <form>
                        <div class="wrap-input1 w-full p-b-4">
                            <input class="input1 bg-none plh1 stext-107 cl7" type="text" name="email" placeholder="email@example.com">
                            <div class="focus-input1 trans-04"></div>
                        </div>

                        <div class="p-t-18">
                            <button class="flex-c-m stext-101 cl0 size-103 bg1 bor1 hov-btn2 p-lr-15 trans-04">
                                Subscribe
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="p-t-40">
                <div class="flex-c-m flex-w p-b-18">
                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-01.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-02.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-03.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-04.png" alt="ICON-PAY">
                    </a>

                    <a href="#" class="m-all-1">
                        <img src="images/icons/icon-pay-05.png" alt="ICON-PAY">
                    </a>
                </div>

                <p class="stext-107 cl6 txt-center">
                    Copyright &copy;<script>document.write(new Date().getFullYear());</script> All rights reserved | Made with <i class="fa fa-heart-o" aria-hidden="true"></i> by <a href="https://colorlib.com" target="_blank">Colorlib</a> &amp; distributed by <a href="https://themewagon.com" target="_blank">ThemeWagon</a>
                </p>
            </div>
        </div>

        <!-- Detail Modal -->
     <div class="modal fade" id="detailModal" tabindex="-1" role="dialog" aria-labelledby="detailModalLabel" aria-hidden="true" style="z-index: 9999;">
        <div class="modal-dialog modal-lg" role="document" style="max-width: 900px; margin-top: 120px;">
            <div class="modal-content" style="border-radius: 15px; border: none; box-shadow: 0 10px 30px rgba(0,0,0,0.2);">
                <div class="modal-header" style="background: #333; color: white; border-radius: 15px 15px 0 0; padding: 20px 30px; border: none;">
                    <h4 class="modal-title" id="detailModalLabel" style="font-weight: 600; margin: 0;">
                        <i class="fa fa-info-circle" style="margin-right: 10px;"></i>Detail Transaksi
                    </h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; opacity: 0.8; font-size: 28px;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" style="padding: 0; max-height: 60vh; overflow-y: auto;">
                    <div id="modal-loading" class="text-center" style="padding: 50px;">
                        <i class="fa fa-spinner fa-spin fa-2x" style="color: #333;"></i>
                        <p style="margin-top: 15px; color: #666;">Memuat detail transaksi...</p>
                    </div>
                    <div id="modal-content" style="display: none;">
                        <!-- Content will be loaded here -->
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="rejectionModal" tabindex="-1" role="dialog" aria-labelledby="rejectionModalLabel" aria-hidden="true" style="z-index: 9999;">
            <div class="modal-dialog" role="document" style="max-width: 600px; margin-top: 120px;">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="rejectionModalLabel">
                            <i class="fa fa-exclamation-triangle"></i> Alasan Penolakan Transaksi
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white; opacity: 0.8;">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <strong>ID Transaksi:</strong> <span id="rejectionTransactionId" class="text-primary"></span>
                        </div>
                        <div class="rejection-content">
                            <p class="rejection-text" id="rejectionReasonText"></p>
                        </div>
                        <div class="mt-3">
                            <small class="text-muted">
                                <i class="fa fa-info-circle"></i> 
                                Silakan hubungi admin jika Anda memiliki pertanyaan lebih lanjut mengenai penolakan ini.
                            </small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fa fa-times"></i> Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    \
    <div class="modal fade" id="refundDetailModal" tabindex="-1" role="dialog" aria-labelledby="refundDetailModalLabel" aria-hidden="true" style="z-index: 9999;">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">
                <div class="modal-header" style="background: linear-gradient(135deg, #28a745, #20a943); color: white;">
                    <h5 class="modal-title" id="refundDetailModalLabel">Detail Refund</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close" style="color: white;">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body" id="refundDetailModalBody">
                    <!-- Content akan diisi via JavaScript -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>
    

    </footer>

    <!-- Back to top -->
    <div class="btn-back-to-top" id="myBtn">
        <span class="symbol-btn-back-to-top">
            <i class="zmdi zmdi-chevron-up"></i>
        </span>
    </div>

<!--===============================================================================================-->	
    <script src="vendor/jquery/jquery-3.2.1.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/animsition/js/animsition.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/bootstrap/js/popper.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/select2/select2.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/daterangepicker/moment.min.js"></script>
    <script src="vendor/daterangepicker/daterangepicker.js"></script>
<!--===============================================================================================-->
    <script src="vendor/slick/slick.min.js"></script>
    <script src="js/slick-custom.js"></script>
<!--===============================================================================================-->
    <script src="vendor/parallax100/parallax100.js"></script>
    <script>
        $('.parallax100').parallax100();
    </script>
<!--===============================================================================================-->
    <script src="vendor/MagnificPopup/jquery.magnific-popup.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/isotope/isotope.pkgd.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/sweetalert/sweetalert.min.js"></script>
<!--===============================================================================================-->
    <script src="vendor/perfect-scrollbar/perfect-scrollbar.min.js"></script>
<!--===============================================================================================-->
    <script src="js/main.js"></script>

<script>
$(document).on('click', '.js-show-notification', function(e) {
    e.preventDefault();
    e.stopPropagation();
    
    // Tutup profile dropdown jika terbuka
    $('.profile-dropdown').addClass('dis-none');
    $('.profile-dropdown').css('display', 'none');
    
    // Toggle notification dropdown
    if ($('.notification-dropdown').hasClass('dis-none')) {
        $('.notification-dropdown').removeClass('dis-none');
        $('.notification-dropdown').css('display', 'block');

        $.post('reset_notification_badge.php', { user_id: <?php echo $_SESSION['id_user'] ?? 0; ?> }, function() {
            $('.js-show-notification').removeAttr('data-notify');
            $('.js-show-notification-mobile').removeAttr('data-notify');
        });
    } else {
        $('.notification-dropdown').addClass('dis-none');
        $('.notification-dropdown').css('display', 'none');
    }
    
    // Tutup dropdown cart jika terbuka
    $('.js-show-cart').removeClass('show-header-cart');
    $('.header-cart').removeClass('show-header-cart');
});

$(document).on('click', '.js-show-profile-dropdown', function(e) {
    e.preventDefault();
    e.stopPropagation();

    // Tutup notification dropdown jika terbuka
    $('.notification-dropdown').addClass('dis-none');
    $('.notification-dropdown').css('display', 'none');
    
    // Toggle profile dropdown
    if ($('.profile-dropdown').hasClass('dis-none')) {
        $('.profile-dropdown').removeClass('dis-none');
        $('.profile-dropdown').css('display', 'block');
    } else {
        $('.profile-dropdown').addClass('dis-none');
        $('.profile-dropdown').css('display', 'none');
    }
    
    // Tutup dropdown cart jika terbuka
    $('.js-show-cart').removeClass('show-header-cart');
    $('.header-cart').removeClass('show-header-cart');
});

// Tutup dropdown saat klik di luar
$(document).click(function(e) {
    if (!$(e.target).closest('.profile-dropdown').length && 
        !$(e.target).hasClass('js-show-profile-dropdown') &&
        !$(e.target).closest('.notification-dropdown').length && 
        !$(e.target).hasClass('js-show-notification')) {
        $('.profile-dropdown').addClass('dis-none');
        $('.profile-dropdown').css('display', 'none');
        $('.notification-dropdown').addClass('dis-none');
        $('.notification-dropdown').css('display', 'none');
    }
});

// Prevent dropdown close saat klik di dalamnya
$(document).on('click', '.profile-dropdown, .notification-dropdown', function(e) {
    e.stopPropagation();
});

$(document).ready(function(){
    <?php if (isset($_SESSION['id_user'])): ?>
    $('.icon-header-noti.js-show-cart').attr('data-notify', <?php echo getCartCount(); ?>);
    <?php endif; ?>

    const unreadCount = <?php echo $unreadPenyewaCount; ?>;
    updateNotificationBadge(unreadCount);
    
    // Handle remove item from cart
    $('.header-cart-item-remove').on('click', function(e){
        e.preventDefault();
        window.location.href = $(this).attr('href');
    });
    
    // Handle clear cart
    $('.clear-cart-btn').on('click', function(e){
        e.preventDefault();
        window.location.href = '?action=clear';
    });
});

// Handle logout
$(document).on('click', 'a[href="logout.php"]', function(e) {
    e.preventDefault();
    $.ajax({
        url: 'logout.php',
        type: 'GET',
        success: function() {
            // Reload halaman untuk update tampilan
            window.location.href = 'index.php';
        }
    });
});

// Mobile notification toggle
$(document).on('click', '.js-show-notification-mobile', function(e) {
    e.preventDefault();
    $('.js-panel-notification').addClass('show-header-notification');
});

$(document).on('click', '.js-hide-notification', function(e) {
    $('.js-panel-notification').removeClass('show-header-notification');
});

// Handle notification item click
$(document).on('click', '.notification-item', function(e) { 
    e.preventDefault();
    e.stopPropagation();

    const notifId = $(this).data('id');
    const notifType = $(this).data('type');
    const transaksiId = $(this).data('transaksi');

    // Skip jika ini adalah notifikasi kosong
    if (notifId === 'no_notifications') {
        return;
    }
    
    // Mark as read
    if ($(this).hasClass('unread')) {
        $(this).removeClass('unread').addClass('marking-read');
        
        // Get current count and decrement
        const currentNotify = $('.js-show-notification').attr('data-notify');
        let currentCount = 0;
        
        if (currentNotify === '99+') {
            // If showing 99+, we need to get the actual count from PHP session or make an AJAX call
            // For now, just keep it as 99+ since we don't know the exact number
            currentCount = 99;
        } else {
            currentCount = currentNotify ? parseInt(currentNotify) : 0;
        }
        
        const newCount = Math.max(0, currentCount - 1);
        updateNotificationBadge(newCount);
        
        if (notifId && notifId !== 'no_notifications') {
            markNotificationAsRead(notifId);
        }
    }

    // Tutup dropdown/panel dulu
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    $('.js-panel-notification').removeClass('show-header-notification');
    
    if (notifType === 'costume_overdue_return') {
        // Handle klik notifikasi lewat jatuh tempo pengembalian
        console.log('Handling overdue return notification');
        
        // Show toast message
        if (typeof swal !== 'undefined') {
            swal({
                title: "Kostum Lewat Jatuh Tempo!",
                text: "Kostum Anda sudah melewati tanggal jatuh tempo pengembalian. Segera lakukan konfirmasi pengembalian untuk menghindari denda.",
                icon: "warning",
                buttons: {
                    cancel: "Nanti",
                    confirm: {
                        text: "Lihat Transaksi",
                        value: true,
                    }
                }
            }).then((willView) => {
                if (willView) {
                    // Scroll to the overdue transaction
                    setTimeout(() => {
                        var table = document.querySelector('table');
                        if (table) {
                            table.scrollIntoView({ behavior: 'smooth', block: 'start' });
                        }
                    }, 500);
                }
                // Reload halaman setelah alert ditutup
                location.reload();
            });
            return; // Keluar dari fungsi, jangan lanjut ke reload otomatis
        } else {
            alert('Kostum Anda sudah lewat jatuh tempo pengembalian. Silakan segera lakukan konfirmasi pengembalian.');
            setTimeout(() => {
                var table = document.querySelector('table');
                if (table) {
                    table.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
                location.reload();
            }, 1000);
            return; // Keluar dari fungsi, jangan lanjut ke reload otomatis
        }
    } else if (notifType === 'costume_due_return') {
        // Handle klik notifikasi jatuh tempo pengembalian
        console.log('Handling due return notification');
        setTimeout(() => {
            var table = document.querySelector('table');
            if (table) {
                table.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            location.reload();
        }, 1000);
        return; // Keluar dari fungsi, jangan lanjut ke reload otomatis
    }

    // Reload halaman transaksi untuk update data
    setTimeout(function() {
        window.location.reload();
    }, 200);
});

// Update function markNotificationAsRead sesuai dengan struktur file yang sudah ada:
function markNotificationAsRead(notifId) {
    fetch('mark_notification_read.php', {
        method: 'POST',
        body: JSON.stringify({ notification_id: notifId }),
        headers: { 'Content-Type': 'application/json' }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update the badge count
            updateNotificationBadge(data.unread_count);
        }
    })
    .catch(error => { 
        console.error('Error marking notification as read:', error); 
    });
}

function updateNotificationBadge(unreadCount = null) {
    // Jika unreadCount tidak diberikan, hitung dari DOM
    if (unreadCount === null) {
        const currentNotify = $('.js-show-notification').attr('data-notify');
        unreadCount = currentNotify ? parseInt(currentNotify) : 0;
    }
    
    // Update desktop notification badge
    if (unreadCount > 0) {
        // Format badge display: show 99+ if count > 99
        const displayText = unreadCount > 99 ? '99+' : unreadCount.toString();
        $('.js-show-notification').attr('data-notify', displayText);
        $('.js-show-notification-mobile').attr('data-notify', displayText);
    } else {
        $('.js-show-notification').removeAttr('data-notify');
        $('.js-show-notification-mobile').removeAttr('data-notify');
    }
}

// Handle view all notifications
$(document).on('click', '.view-all-notifications', function(e) {
    e.preventDefault();
    // Reload halaman untuk refresh data
    window.location.reload();
});

// Tutup dropdown saat klik di luar
$(document).click(function(e) {
    if (!$(e.target).closest('.profile-dropdown').length && 
        !$(e.target).hasClass('js-show-profile-dropdown') &&
        !$(e.target).closest('.notification-dropdown').length && 
        !$(e.target).hasClass('js-show-notification')) {
        $('.profile-dropdown').addClass('dis-none');
        $('.profile-dropdown').css('display', 'none');
        $('.notification-dropdown').addClass('dis-none');
        $('.notification-dropdown').css('display', 'none');
    }
});

// Prevent dropdown close saat klik di dalamnya
$(document).on('click', '.profile-dropdown, .notification-dropdown', function(e) {
    e.stopPropagation();
});

// Transaction actions
function viewDetail(transactionId, providerId, itemId) {
    // Show modal and load content
    $('#detailModal').modal('show');
    $('#modal-loading').show();
    $('#modal-content').hide();
    
    // Ensure modal appears above header
    setTimeout(function() {
        $('#detailModal').css('z-index', '9999');
        $('.modal-backdrop').css('z-index', '9998');
    }, 100);
    
    // Load detail content via AJAX
    $.ajax({
        url: 'get_transaction_detail.php',
        method: 'GET',
        data: {
            id_transaksi: transactionId,
            id_provider: providerId,
            id_item: itemId
        },
        success: function(response) {
            $('#modal-loading').hide();
            $('#modal-content').html(response).show();
        },
        error: function(xhr, status, error) {
            $('#modal-loading').hide();
            $('#modal-content').html(`
                <div class="text-center" style="padding: 50px; color: #dc3545;">
                    <i class="fa fa-exclamation-triangle fa-2x"></i>
                    <p style="margin-top: 15px;">Gagal memuat detail transaksi</p>
                </div>
            `).show();
        }
    });
}

function highlightOverdueTransactions() {
    // Highlight rows with overdue costume_received status
    var rows = document.querySelectorAll('tbody tr');
    rows.forEach(function(row) {
        var statusBadge = row.querySelector('.badge-success');
        var dateCell = row.cells[6]; // Assuming tanggal selesai is in column 6
        
        if (statusBadge && statusBadge.textContent.includes('Kostum Diterima') && dateCell) {
            var endDate = new Date(dateCell.textContent);
            var today = new Date();
            
            if (endDate < today) {
                row.style.backgroundColor = '#f8d7da';
                row.style.border = '2px solid #dc3545';
                row.style.animation = 'pulse-danger 2s infinite';
                
                // Add overdue indicator
                if (!row.querySelector('.overdue-indicator')) {
                    var overdueIndicator = document.createElement('span');
                    overdueIndicator.className = 'badge badge-danger overdue-indicator';
                    overdueIndicator.textContent = 'LEWAT JATUH TEMPO';
                    overdueIndicator.style.marginLeft = '10px';
                    
                    var statusCell = row.querySelector('.badge-success').parentElement;
                    statusCell.appendChild(overdueIndicator);
                }
            }
        }
    });
}

// Auto-check for overdue transactions on page load
document.addEventListener('DOMContentLoaded', function() {
    setTimeout(highlightOverdueTransactions, 1000);
});

function showRejectionReason(rejectionMessage, transactionId) {
    console.log('DEBUG: rejectionMessage =', rejectionMessage);
    console.log('DEBUG: transactionId =', transactionId);

    // Clean up any existing modal backdrops first
    $('.modal-backdrop').remove();
    $('body').removeClass('modal-open');
    
    // Extract reason
    let reasonText = rejectionMessage;
    const reasonMatch = rejectionMessage.match(/Alasan:\s*([^.]+)/);
    if (reasonMatch) {
        reasonText = reasonMatch[1].trim();
    } else {
        reasonText = rejectionMessage
            .replace(/Transaksi Anda dengan ID .+ telah ditolak oleh admin\.\s*/i, '')
            .replace(/Total transaksi: Rp [\d,.]+/i, '')
            .replace(/\s+/g, ' ')
            .trim();
    }
    
    // Use correct SweetAlert syntax (simple alert without callback)
    swal("Alasan Penolakan", "ID Transaksi: " + transactionId + "\n\nAlasan Penolakan:\n" + reasonText, "info");
    
    // Cleanup after SweetAlert closes
    setTimeout(function() {
        $('.modal-backdrop').remove();
        $('body').removeClass('modal-open').css('padding-right', '');
        $(document).off('focusin.modal');
    }, 100);
}

function closeCustomModal() {
    $('#customRejectionModal').remove();
}


$('#detailModal').on('shown.bs.modal', function () {
    $(this).css('z-index', '9999');
    $('.modal-backdrop').css('z-index', '9998');
    
    // Adjust position to avoid header overlap
    $(this).find('.modal-dialog').css('margin-top', '120px');
});

// Reset z-index when modal is hidden
$('#detailModal').on('hidden.bs.modal', function () {
    $(this).css('z-index', '');
    $('.modal-backdrop').css('z-index', '');
});

function cancelTransaction(transactionId) {
    swal({
        title: "Batalkan Transaksi?",
        text: "Apakah Anda yakin ingin membatalkan transaksi ini?",
        type: "warning",
        showCancelButton: true,
        confirmButtonColor: "#DD6B55",
        confirmButtonText: "Ya, Batalkan!",
        cancelButtonText: "Tidak"
    }, function(isConfirm) {
        if (isConfirm) {
            // Send AJAX request to cancel transaction
            $.ajax({
                url: 'cancel_transaction.php',
                method: 'POST',
                data: {
                    transaction_id: transactionId
                },
                success: function(response) {
                    if (response.success) {
                        swal("Dibatalkan!", "Transaksi telah dibatalkan.", "success")
                        .then(function() {
                            location.reload();
                        });
                    } else {
                        swal("Error!", response.message, "error");
                    }
                },
                error: function() {
                    swal("Error!", "Terjadi kesalahan sistem.", "error");
                }
            });
        }
    });
}

function confirmReceiveCostumeSafe(buttonElement) {
    const transactionId = buttonElement.getAttribute('data-transaction-id');
    const providerId = buttonElement.getAttribute('data-provider-id');
    const itemId = buttonElement.getAttribute('data-item-id');
    const namaKostum = buttonElement.getAttribute('data-nama-kostum');
    
    confirmReceiveCostume(transactionId, providerId, itemId, namaKostum);
}

function confirmReceiveCostume(transactionId, providerId, itemId, namaKostum) {
    swal("Konfirmasi Penerimaan", "Apakah Anda yakin telah menerima kostum \"" + namaKostum + "\"?", "warning", {
        buttons: {
            cancel: "Batal", 
            confirm: "Ya, Sudah Diterima"
        }
    }).then(function(isConfirm) {
        if (isConfirm) {
            // Show loading
            swal({
                title: "Memproses...",
                text: "Sedang mengupdate status penerimaan",
                icon: "info",
                buttons: false,
                closeOnClickOutside: false,
                closeOnEsc: false
            });

            $.ajax({
                url: 'update_costume_received.php',
                method: 'POST',
                data: {
                    transaction_id: transactionId,
                    provider_id: providerId,
                    item_id: itemId
                },
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        swal("Berhasil!", response.message, "success").then(function() {
                            if (response.trigger_admin_refresh) {
                                // Buat request ke admin untuk refresh notifikasi
                                fetch('/TUGAS_AKHIR_KESYA/transaksi.php?ajax=notifications&force_refresh=1', {
                                    method: 'GET',
                                    cache: 'no-cache'
                                }).catch(e => console.log('Admin refresh triggered'));
                            }
                            location.reload(); // Reload untuk update status
                        });
                    } else {
                        swal("Error!", response.message, "error");
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Receive costume error:', error);
                    swal("Error!", "Terjadi kesalahan saat memproses permintaan", "error");
                }
            });
        }
    });
}


function confirmReturnCostume(transactionId, providerId, itemId, namaKostum) {
     showRatingModal(transactionId, providerId, itemId, namaKostum);
}

function showRatingModal(transactionId, providerId, itemId, namaKostum) {
    // Buat modal HTML untuk rating dan review
    const modalHtml = `
            <div id="ratingModal" class="modal-overlay" style="
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: rgba(0,0,0,0.5);
                display: flex;
                align-items: center;
                justify-content: center;
                z-index: 9999;
            ">
                <div class="modal-content" style="
                    background: white;
                    padding: 30px;
                    border-radius: 10px;
                    max-width: 500px;
                    width: 90%;
                    max-height: 80vh;
                    overflow-y: auto;
                ">
                    <h3 style="text-align: center; margin-bottom: 20px; color: #333;">
                        Beri Rating untuk "${namaKostum}"
                    </h3>
                    
                    <div style="text-align: center; margin-bottom: 20px;">
                        <p style="color: #666; margin-bottom: 15px;">Bagaimana pengalaman Anda dengan kostum ini?</p>
                        
                        <div class="rating-container" style="margin-bottom: 20px;">
                            <span style="display: block; margin-bottom: 10px; font-weight: bold;">Rating:</span>
                            <div class="star-rating" id="starRating">
                                <i class="fa fa-star star" data-rating="1"></i>
                                <i class="fa fa-star star" data-rating="2"></i>
                                <i class="fa fa-star star" data-rating="3"></i>
                                <i class="fa fa-star star" data-rating="4"></i>
                                <i class="fa fa-star star" data-rating="5"></i>
                            </div>
                            <input type="hidden" id="selectedRating" value="0">
                        </div>
                        
                        <div style="margin-bottom: 20px; text-align: left;">
                            <label for="reviewText" style="display: block; margin-bottom: 5px; font-weight: bold;">
                                Review (opsional):
                            </label>
                            <textarea id="reviewText" 
                                placeholder="Bagikan pengalaman Anda dengan kostum ini..." 
                                style="
                                    width: 100%;
                                    height: 100px;
                                    padding: 10px;
                                    border: 1px solid #ddd;
                                    border-radius: 5px;
                                    resize: vertical;
                                    font-family: inherit;
                                "></textarea>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 10px; justify-content: center;">
                        <button id="skipRatingBtn" class="btn btn-secondary" style="
                            padding: 10px 20px;
                            border: 1px solid #ccc;
                            background: #f8f9fa;
                            color: #6c757d;
                            border-radius: 5px;
                            cursor: pointer;
                        ">
                            Tidak
                        </button>
                        <button id="submitRatingBtn" class="btn btn-primary" style="
                            padding: 10px 20px;
                            border: none;
                            background: #007bff;
                            color: white;
                            border-radius: 5px;
                            cursor: pointer;
                            opacity: 0.5;
                        " disabled>
                            Beri Rating
                        </button>
                    </div>
                </div>
            </div>
            
            <style>
            .star-rating {
                font-size: 24px;
                color: #ddd;
            }
            .star-rating .star {
                cursor: pointer;
                transition: color 0.2s;
                margin: 0 2px;
            }
            .star-rating .star:hover,
            .star-rating .star.active {
                color: #ffc107;
            }
            .btn:hover {
                opacity: 0.8;
            }
            .btn:disabled {
                cursor: not-allowed;
            }
            .btn:disabled:hover {
                opacity: 0.5;
            }
            </style>
        `;
    
    // Tambahkan modal ke body
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    // Setup event listeners untuk rating stars
    const stars = document.querySelectorAll('#starRating .star');
    const selectedRatingInput = document.getElementById('selectedRating');
    const submitBtn = document.getElementById('submitRatingBtn');
    
    stars.forEach(star => {
        star.addEventListener('mouseover', function() {
            const rating = parseInt(this.getAttribute('data-rating'));
            highlightStars(rating);
        });
        
        star.addEventListener('mouseout', function() {
            const currentRating = parseInt(selectedRatingInput.value);
            highlightStars(currentRating);
        });
        
        star.addEventListener('click', function() {
            const rating = parseInt(this.getAttribute('data-rating'));
            selectedRatingInput.value = rating;
            highlightStars(rating);
            
            // Enable submit button
            submitBtn.disabled = false;
            submitBtn.style.opacity = '1';
        });
    });
    
    function highlightStars(rating) {
        stars.forEach((star, index) => {
            if (index < rating) {
                star.classList.add('active');
            } else {
                star.classList.remove('active');
            }
        });
    }
    
    // Event listener untuk tombol "Tidak"
    document.getElementById('skipRatingBtn').addEventListener('click', function() {
        closeRatingModal();
        proceedWithReturn(transactionId, providerId, itemId, namaKostum);
    });
    
    // Event listener untuk tombol "Beri Rating"
    document.getElementById('submitRatingBtn').addEventListener('click', function() {
        const rating = parseInt(selectedRatingInput.value);
        const reviewText = document.getElementById('reviewText').value;
        
        if (rating > 0) {
            submitRating(transactionId, providerId, itemId, namaKostum, rating, reviewText);
        }
    });
    
    // Close modal saat klik di luar
    document.getElementById('ratingModal').addEventListener('click', function(e) {
        if (e.target === this) {
            closeRatingModal();
        }
    });
}

function closeRatingModal() {
    const modal = document.getElementById('ratingModal');
    if (modal) {
        modal.remove();
    }
}

function submitRating(transactionId, providerId, itemId, namaKostum, rating, reviewText) {
    // Show loading
    const submitBtn = document.getElementById('submitRatingBtn');
    const originalText = submitBtn.textContent;
    submitBtn.textContent = 'Menyimpan...';
    submitBtn.disabled = true;
    
    $.ajax({
        url: 'submit_rating.php',
        method: 'POST',
        data: {
            transaction_id: transactionId,
            provider_id: providerId,
            item_id: itemId,
            costume_name: namaKostum,
            rating: rating,
            review_text: reviewText
        },
        dataType: 'json',
        success: function(response) {
            if (response.success) {
                closeRatingModal();
                swal("Terima Kasih!", "Rating dan review Anda telah disimpan.", "success")
                .then(function() {
                    proceedWithReturn(transactionId, providerId, itemId, namaKostum);
                });
            } else {
                swal("Error!", response.message || "Gagal menyimpan rating", "error");
                submitBtn.textContent = originalText;
                submitBtn.disabled = false;
            }
        },
        error: function(xhr, status, error) {
            console.error('Submit rating error:', error);
            swal("Error!", "Terjadi kesalahan saat menyimpan rating", "error");
            submitBtn.textContent = originalText;
            submitBtn.disabled = false;
        }
    });
}

function proceedWithReturn(transactionId, providerId, itemId, namaKostum) {
    // Ini adalah konfirmasi pengembalian yang asli
    swal("Konfirmasi Pengembalian", "Apakah Anda yakin telah mengembalikan kostum \"" + namaKostum + "\"?", "warning", {
        buttons: {
            cancel: "Batal",
            confirm: "Ya, Sudah Dikembalikan"
        }
    }).then(function(isConfirm) {
        if (isConfirm) {
            // Show loading state
            swal({
                title: "Memproses...",
                text: "Sedang mengupdate status pengembalian",
                icon: "info",
                buttons: false,
                closeOnClickOutside: false,
                closeOnEsc: false
            });

            $.ajax({
                url: 'update_costume_returned.php',
                method: 'POST',
                data: {
                    transaction_id: transactionId,
                    provider_id: providerId,
                    item_id: itemId
                },
                dataType: 'json',
                beforeSend: function() {
                    console.log('Sending costume return data:', {
                        transaction_id: transactionId,
                        provider_id: providerId,
                        item_id: itemId
                    });
                },
                success: function(response) {
                    console.log('Costume return response:', response);
                    
                    if (response.success) {
                        // Update UI immediately
                        const button = $(`button[onclick*="confirmReturnCostume('${transactionId}', ${providerId}, ${itemId}"]`);
                        button.closest('td').html('<span class="badge badge-info">Menunggu konfirmasi penyedia</span>');
                        
                        swal("Berhasil!", response.message, "success").then(function() {
                            if (response.trigger_admin_refresh) {
                                fetch('/TUGAS_AKHIR_KESYA/transaksi.php?ajax=notifications&force_refresh=1', {
                                    method: 'GET',
                                    cache: 'no-cache'
                                }).catch(e => console.log('Admin refresh triggered'));
                            }
                            location.reload();
                        });
                    } else {
                        swal("Error!", response.message, "error");
                    }
                },
                error: function(xhr, status, error) {
                    console.error('Return costume error:', error);
                    swal("Error!", "Terjadi kesalahan saat memproses permintaan", "error");
                }
            });
        }
    });
}

// Function to update the return button UI immediately
function updateReturnButtonUI(itemId, response) {
    try {
        // Find the button for this specific item
        let button = $('button[onclick*="' + itemId + '"]').filter('[onclick*="confirmReturnCostume"]');
        
        if (button.length > 0) {
            let parentCell = button.closest('td');
            
            // Create success badge
            let successBadge = '<span class="badge badge-success" style="padding: 8px 16px; margin: 2px;"><i class="fa fa-check-circle"></i> Customer Konfirmasi</span>';
            
            // Replace button with badge
            button.replaceWith(successBadge);
            
            // Update status in the same row if exists
            let statusCell = button.closest('tr').find('.badge').first();
            if (statusCell.length > 0) {
                if (response.both_confirmed) {
                    statusCell.removeClass('badge-warning badge-info').addClass('badge-success');
                    statusCell.html('<i class="fa fa-check-circle"></i> Kedua Pihak Konfirmasi');
                } else {
                    statusCell.removeClass('badge-warning').addClass('badge-info');
                    statusCell.html('<i class="fa fa-clock-o"></i> Menunggu Provider');
                }
            }
            
            // Animate the change
            parentCell.effect("highlight", {color: "#d4edda"}, 1000);
            
        } else {
            console.log('Button not found for item:', itemId);
        }
    } catch (e) {
        console.error('Error updating return UI:', e);
        // Fallback to page reload
        setTimeout(function() {
            location.reload();
        }, 1500);
    }
}

function showRefundProof(refundProofPath, namaKostum) {
    // Create modal HTML
    const modalHTML = `
        <div class="modal fade" id="refundProofModal" tabindex="-1" role="dialog" aria-labelledby="refundProofModalLabel" aria-hidden="true" style="z-index: 10000;">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="refundProofModalLabel">
                            <i class="fa fa-money"></i> Bukti Refund - ${namaKostum}
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body text-center">
                        <p><strong>Bukti transfer refund:</strong></p>
                        <img src="../${refundProofPath}" 
                             alt="Bukti Refund" 
                             class="img-fluid" 
                             style="max-width: 100%; max-height: 70vh; border-radius: 8px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fa fa-times"></i> Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Remove existing modal if any
    $('#refundProofModal').remove();
    
    // Add modal to body
    $('body').append(modalHTML);
    
    // Show modal
    $('#refundProofModal').modal('show');
    
    // Remove modal from DOM when closed
    $('#refundProofModal').on('hidden.bs.modal', function () {
        $(this).remove();
    });
}

function showProviderRejectionDetail(transactionId, rejectionReason) {
    swal("Pesanan Ditolak oleh Penyedia", 
         "ID Transaksi: " + transactionId + "\n\nAlasan Penolakan:\n" + rejectionReason, 
         "warning");
}

function showRefundDetail(transactionId, refundId) {
    // Handle empty or null refundId
    if (!refundId || refundId === 'null' || refundId === '') {
        refundId = 0; // Default value to get latest refund
    }
    
    console.log('showRefundDetail called with:', transactionId, refundId); // Debug log
    
    // Create modal HTML untuk menampilkan detail refund
    const modalHTML = `
        <div class="modal fade" id="refundDetailModal" tabindex="-1" role="dialog" aria-labelledby="refundDetailModalLabel" aria-hidden="true" style="z-index: 10000;">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header" style="background: linear-gradient(135deg, #17a2b8, #138496); color: white;">
                        <h5 class="modal-title" id="refundDetailModalLabel">
                            <i class="fa fa-money"></i> Detail Refund - ${transactionId}
                        </h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true" style="color: white;">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body" id="refundDetailContent">
                        <div class="text-center" style="padding: 20px;">
                            <i class="fa fa-spinner fa-spin fa-2x" style="color: #17a2b8;"></i>
                            <p style="margin-top: 15px; color: #666;">Memuat detail refund...</p>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">
                            <i class="fa fa-times"></i> Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
    // Remove existing modal if any
    $('#refundDetailModal').remove();
    
    // Add modal to body
    $('body').append(modalHTML);
    
    // Show modal
    $('#refundDetailModal').modal('show');
    
    // Load refund detail via AJAX
    $.ajax({
        url: 'get_refund_detail.php',
        method: 'GET',
        data: { 
            id_transaksi: transactionId,
            refund_id: refundId 
        },
        timeout: 10000, // 10 second timeout
        success: function(response) {
            console.log('AJAX Success:', response); // Debug log
            $('#refundDetailContent').html(response);
        },
        error: function(xhr, status, error) {
            console.error('AJAX Error Details:');
            console.error('Status:', status);
            console.error('Error:', error);
            console.error('Response Text:', xhr.responseText);
            console.error('Status Code:', xhr.status);
            
            let errorMessage = 'Gagal memuat detail refund';
            if (xhr.responseText) {
                errorMessage += '<br><small>Detail: ' + xhr.responseText.substring(0, 200) + '</small>';
            }
            
            $('#refundDetailContent').html(`
                <div class="text-center" style="padding: 20px; color: #dc3545;">
                    <i class="fa fa-exclamation-triangle fa-2x"></i>
                    <p style="margin-top: 15px;">${errorMessage}</p>
                    <p><small>Status: ${status} (${xhr.status})</small></p>
                </div>
            `);
        }
    });
    
    // Remove modal from DOM when closed
    $('#refundDetailModal').on('hidden.bs.modal', function () {
        $(this).remove();
    });
}

function deleteTransaction(transactionId, namaKostum) {
    // Menggunakan confirm() native JavaScript untuk menghindari konflik SweetAlert
    if (confirm("Apakah Anda yakin ingin menghapus transaksi untuk kostum \"" + namaKostum + "\"?\n\nData yang dihapus tidak dapat dikembalikan!")) {
        // Send AJAX request to delete transaction
        $.ajax({
            url: 'delete_transaction.php',
            method: 'POST',
            data: {
                transaction_id: transactionId
            },
            dataType: 'json',
            success: function(response) {
                console.log('Delete Response:', response);
                if (response.success) {
                    swal("Terhapus!", "Transaksi berhasil dihapus.", "success");
                    setTimeout(function() {
                        location.reload();
                    }, 1500);
                } else {
                    swal("Error!", response.message || "Gagal menghapus transaksi.", "error");
                }
            },
            error: function(xhr, status, error) {
                console.log('Delete Error:', xhr.responseText);
                swal("Error!", "Terjadi kesalahan sistem: " + error, "error");
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var filterSelect = document.getElementById('filterStatus');
    if (filterSelect) {
        filterSelect.addEventListener('change', function() {
            var val = this.value;
            var url = new URL(window.location.href);
            if (val) {
                url.searchParams.set('filter_status', val);
            } else {
                url.searchParams.delete('filter_status');
            }
            window.location.href = url.toString();
        });
    }
});

function requestRefund(transactionId, itemId, namaKostum) {
    swal({
        title: "Konfirmasi Refund",
        text: `Apakah Anda yakin ingin meminta refund untuk kostum "${namaKostum}"?\n\nRefund hanya dapat dilakukan selama pesanan masih dalam status "Menunggu Validasi Admin".`,
        icon: "warning",
        buttons: {
            cancel: "Batal",
            confirm: {
                text: "Ya, Minta Refund",
                value: true,
                className: "btn-warning"
            }
        },
        dangerMode: true,
    })
    .then((willRefund) => {
        if (willRefund) {
            // Show loading
            swal({
                title: "Memproses...",
                text: "Sedang mengirim request refund ke admin",
                icon: "info",
                buttons: false,
                closeOnClickOutside: false,
                closeOnEsc: false
            });

            // Send request to NEW endpoint (bukan ke sistem lama)
            fetch('request_refund.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    transaction_id: transactionId,
                    item_id: itemId
                })
            })
            .then(response => response.json())
            .then(data => {
                swal.close();
                
                if (data.success) {
                    swal("Berhasil!", data.message, "success")
                    .then(() => {
                        // Refresh halaman untuk update status
                        window.location.reload();
                    });
                } else {
                    swal("Error!", data.message, "error");
                }
            })
            .catch(error => {
                swal.close();
                console.error('Error:', error);
                swal("Error!", "Terjadi kesalahan saat mengajukan refund. Silakan coba lagi.", "error");
            });
        }
    });
}

// Tambahkan fungsi ini di bagian JavaScript (sekitar baris 2760):

function showRefundPenyewaDetail(transactionId, refundPenyewaId) {
    console.log('showRefundPenyewaDetail called with:', transactionId, refundPenyewaId);
    
    if (!refundPenyewaId || refundPenyewaId === 'null' || refundPenyewaId === '') {
        swal("Error", "ID refund penyewa tidak valid", "error");
        return;
    }

    fetch(`get_refund_penyewa_detail.php?transaction_id=${transactionId}&refund_id=${refundPenyewaId}`, {
        method: 'GET',
        credentials: 'same-origin'
    })
    .then(response => {
        console.log('Response status:', response.status);
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    })
    .then(data => {
        console.log('Response data:', data);
        
        if (data.success) {
            const refundData = data.data;
            let modalContent = `
                <div class="modal fade" id="refundPenyewaDetailModal" tabindex="-1" role="dialog">
                    <div class="modal-dialog modal-lg" role="document">
                        <div class="modal-content">
                            <div class="modal-header" style="background: linear-gradient(135deg, #28a745, #20c997); color: white;">
                                <h5 class="modal-title">
                                    <i class="fa fa-money"></i> Detail Refund Penyewa
                                </h5>
                                <button type="button" class="close" data-dismiss="modal" style="color: white;">
                                    <span>&times;</span>
                                </button>
                            </div>
                            <div class="modal-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <h6><strong>Informasi Transaksi:</strong></h6>
                                        <p><strong>ID Transaksi:</strong> ${refundData.id_transaksi}</p>
                                        <p><strong>Nama Produk:</strong> ${refundData.nama_produk || 'N/A'}</p>
                                        <p><strong>Penyedia:</strong> ${refundData.nama_penyedia || 'N/A'}</p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6><strong>Detail Refund:</strong></h6>
                                        <p><strong>Status:</strong> <span class="badge badge-success">Selesai</span></p>
                                        <p><strong>Tanggal Refund:</strong> ${refundData.tanggal_refund ? new Date(refundData.tanggal_refund).toLocaleDateString('id-ID') : 'N/A'}</p>
                                        <p><strong>Catatan:</strong> ${refundData.catatan_refund || 'Tidak ada catatan'}</p>
                                    </div>
                                </div>
                                
                                ${refundData.bukti_refund_path ? `
                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <h6><strong>Bukti Transfer Refund:</strong></h6>
                                            <div class="text-center">
                                                <img src="../${refundData.bukti_refund_path}" 
                                                     class="img-fluid" 
                                                     style="max-height: 300px; border: 1px solid #ddd; border-radius: 8px;"
                                                     alt="Bukti Refund">
                                                <br>
                                                <small class="text-muted">Klik gambar untuk memperbesar</small>
                                            </div>
                                        </div>
                                    </div>
                                ` : `
                                    <div class="alert alert-warning">
                                        <i class="fa fa-exclamation-triangle"></i>
                                        Bukti transfer refund tidak tersedia.
                                    </div>
                                `}
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-dismiss="modal">
                                    <i class="fa fa-times"></i> Tutup
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            `;
            
            // Remove existing modal if any
            $('#refundPenyewaDetailModal').remove();
            
            // Add modal to body
            $('body').append(modalContent);
            
            // Show modal
            $('#refundPenyewaDetailModal').modal('show');
            
            // Handle image click for enlargement
            $('#refundPenyewaDetailModal img').click(function() {
                const imgSrc = $(this).attr('src');
                showImageModal(imgSrc, 'Bukti Transfer Refund');
            });
            
        } else {
            swal("Error", data.message || "Gagal mengambil detail refund", "error");
        }
    })
    .catch(error => {
        console.error('Error:', error);
        swal("Error", "Gagal mengambil detail refund. Silakan coba lagi.", "error");
    });
}

// Helper function untuk show image modal (jika belum ada)
function showImageModal(imageSrc, title = 'Gambar') {
    const imageModalContent = `
        <div class="modal fade" id="imageModal" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-lg" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">${title}</h5>
                        <button type="button" class="close" data-dismiss="modal">
                            <span>&times;</span>
                        </button>
                    </div>
                    <div class="modal-body text-center">
                        <img src="${imageSrc}" class="img-fluid" style="max-width: 100%;" alt="${title}">
                    </div>
                </div>
            </div>
        </div>
    `;
    
    $('#imageModal').remove();
    $('body').append(imageModalContent);
    $('#imageModal').modal('show');
}

function showAdminRefundDetail(transactionId, refundId) {
    fetch(`get_admin_refund_detail.php?id_transaksi=${transactionId}&refund_id=${refundId}`)
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                const refund = data.refund;
                
                const modalBody = document.getElementById('refundDetailModalBody');
                modalBody.innerHTML = `
                    <div class="refund-detail-content">
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <strong>ID Transaksi:</strong><br>
                                ${refund.id_transaksi}
                            </div>
                            <div class="col-md-6">
                                <strong>Nama Kostum:</strong><br>
                                ${refund.nama_kostum || 'Tidak tersedia'}
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <strong>Tanggal Refund:</strong><br>
                                ${refund.tanggal_refund}
                            </div>
                            <div class="col-md-6">
                                <strong>Status:</strong><br>
                                <span class="badge badge-success">Refund Berhasil Diproses</span>
                            </div>
                        </div>
                        
                        <div class="row mb-3">
                            <div class="col-12">
                                <strong>Catatan Refund:</strong><br>
                                ${refund.catatan_refund || 'Tidak ada catatan'}
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-12">
                                <strong>Bukti Transfer Refund:</strong><br>
                                ${refund.bukti_refund_path ? `
                                    <div class="text-center mt-2">
                                        <img src="${refund.bukti_refund_path}" 
                                             class="img-thumbnail" 
                                             style="max-width: 300px; cursor: pointer;"
                                             alt="Bukti Transfer Refund"
                                             onclick="showImageModal('${refund.bukti_refund_path}', 'Bukti Transfer Refund')">
                                    </div>
                                ` : 'Tidak ada bukti transfer'}
                            </div>
                        </div>
                    </div>
                `;
                
                const modalLabel = document.getElementById('refundDetailModalLabel');
                modalLabel.textContent = 'Detail Refund Admin';
                
                $('#refundDetailModal').modal('show');
            } else {
                alert('Error: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat mengambil detail refund');
        });
}

</script>

</body>
</html>