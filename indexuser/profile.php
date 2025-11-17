<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

session_name('penyewa_session');
session_start();
if (session_status() !== PHP_SESSION_ACTIVE) {
    die("Session failed to start.");
}

echo "<!-- Debug: Session ID = " . session_id() . " -->\n";
echo "<!-- Debug: User ID from session = " . ($_SESSION['id_user'] ?? 'NULL') . " -->\n";

if (!isset($_SESSION['id_user'])) {
    header("Location: /TUGAS_AKHIR_KESYA/login.php");
    exit();
}

require_once 'check_blacklist.php';
redirectIfBlacklisted($_SESSION['id_user']);

require_once 'cart_functions.php';

require_once 'db_connection.php';
$conn = getDBConnection();

// Ambil data user dari database
$user_id = $_SESSION['id_user'];
$message = '';
$message_type = '';
$username_error = '';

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
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                                  VALUES (?, ?, 'costume_due_return', ?, ?, 'zmdi-alarm', 'warning', 0)";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                $title = 'Jatuh Tempo Pengembalian Kostum';
                $message = "Penyewaan kostum '{$row['nama_kostum']}' dengan ID transaksi {$row['id_transaksi']} sudah mencapai tanggal jatuh tempo hari ini. Silakan melakukan konfirmasi pengembalian kostum.";
                
                $stmtInsert->bind_param("iss", 
                    $userId, 
                    $row['id_transaksi'], 
                    $title, 
                    $message
                );
                
                $stmtInsert->execute();
                $stmtInsert->close();
            }
        }
        $stmt->close();
    }
}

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
              INNER JOIN pesanan p ON ti.id_transaksi = p.id_transaksi AND ti.id_produk = p.id_produk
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
        
        while ($row = $result->fetch_assoc()) {
            $days_overdue = $row['days_overdue'];
            $nama_kostum = $row['nama_kostum'];
            $id_transaksi = $row['id_transaksi'];
            
            // Buat pesan notifikasi sesuai permintaan user
            $title = "Kostum Terlambat Dikembalikan";
            $message = "Penyewaan pada kostum {$nama_kostum} dengan id {$id_transaksi} sudah lewat {$days_overdue} hari dari tanggal jatuh tempo. Silahkan lakukan konfirmasi pengembalian kostum";
            
            // Insert notifikasi lewat jatuh tempo
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read)
                                  VALUES (?, ?, 'costume_overdue_return', ?, ?, 'zmdi-alarm', 'danger', 0)";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                $stmtInsert->bind_param("isss", $userId, $id_transaksi, $title, $message);
                $stmtInsert->execute();
                $stmtInsert->close();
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
                ORDER BY created_at DESC 
                LIMIT 50"; // Ini hanya untuk menampilkan 50 notifikasi terakhir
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
                    'time_ago' => timeAgo($row['created_at'])
                ];
            }
            $stmt->close();
        }
        
        // Jika tidak ada notifikasi khusus, tambahkan notifikasi default
        if (empty($notifications)) {
            $notifications[] = [
                'id' => 'no_notifications',
                'title' => 'Belum ada notifikasi',
                'message' => 'Saat ini tidak ada notifikasi untuk Anda.',
                'type' => 'info',
                'is_read' => 1,
                'id_transaksi' => null,
                'created_at' => date('Y-m-d H:i:s'),
                'time_ago' => 'Baru saja'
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
        
        // Hitung unread notifications dengan query terpisah (tidak dibatasi LIMIT)
        $countSql = "SELECT COUNT(*) as unread_count FROM notifications_penyewa WHERE id_user = ? AND is_read = 0";
        $countStmt = $conn->prepare($countSql);
        $unreadPenyewaCount = 0;
        
        if ($countStmt) {
            $countStmt->bind_param("i", $_SESSION['id_user']);
            $countStmt->execute();
            $countResult = $countStmt->get_result();
            $countRow = $countResult->fetch_assoc();
            $unreadPenyewaCount = (int)$countRow['unread_count'];
            $countStmt->close();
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

try {
   
    // Debug: Check if user exists in akun_toko
    $stmt = $conn->prepare("SELECT id FROM akun_toko WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        die("User account not found in akun_toko table");
    }

    $account = [];
    $stmt = $conn->prepare("SELECT * FROM akun_toko WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $account = $result->fetch_assoc();
    
    // Ambil data profil
    $profile = [];
    $stmt = $conn->prepare("SELECT * FROM user_profiles WHERE user_id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $profile = $result->fetch_assoc();

    // Debug output
    echo "<!-- Debug: Account Data = " . print_r($account, true) . " -->\n";
    echo "<!-- Debug: Profile Data = " . print_r($profile, true) . " -->\n";

    // Jika profil belum ada, buat yang baru
    if (!$profile) {
        $stmt = $conn->prepare("INSERT INTO user_profiles (user_id) VALUES (?)");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $profile = ['user_id' => $user_id];
    }

    // Gabungkan data
    $user = array_merge($account ?: [], $profile ?: []);

    // Handle form submission
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
            $name = $_POST['name'] ?? $user['name'];
            $username = $_POST['username'] ?? $user['username'];
            $birth_date = $_POST['birth_date'] ?? $user['birth_date'];
            $gender = $_POST['gender'] ?? $user['gender'];
            $profile_photo = $user['profile_photo'] ?? null;

            if (!empty($username) && $username != ($user['username'] ?? '')) {
        // Perbaikan query: tambahkan kondisi untuk memeriksa username yang tidak NULL
        $stmt = $conn->prepare("SELECT user_id FROM user_profiles WHERE username = ? AND username IS NOT NULL AND user_id != ?");
        $stmt->bind_param("si", $username, $user_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $username_error = "Username sudah digunakan, silakan pilih username lain";
            $message = "Username sudah digunakan, silakan pilih username lain";
            $message_type = "danger";
        }
        $stmt->close();
    }

        // Jika tidak ada error username, lanjutkan proses update
        if (empty($username_error)) {
            $conn->begin_transaction();
            
            try {
                // Debug: Lihat informasi file yang diupload
                error_log("File upload info: " . print_r($_FILES, true));
                
                // Handle profile photo upload if exists
                if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
                    $allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
                    $max_size = 10 * 1024 * 1024; // 10MB
                    
                    $file_type = $_FILES['profile_photo']['type'];
                    $file_size = $_FILES['profile_photo']['size'];
                    
                    // Debug: Cek tipe dan ukuran file
                    error_log("File type: $file_type, Size: $file_size");
                    
                    if (in_array($file_type, $allowed_types) && $file_size <= $max_size) {
                        // Create upload directory if it doesn't exist
                        $upload_dir = 'profile_photos/';
                        if (!file_exists($upload_dir)) {
                            if (!mkdir($upload_dir, 0755, true)) {
                                throw new Exception("Gagal membuat direktori upload");
                            }
                        }
                        
                        // Generate unique filename
                        $file_ext = strtolower(pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION));
                        $filename = 'profile_' . $user_id . '_' . time() . '.' . $file_ext;
                        $destination = $upload_dir . $filename;
                        
                        // Debug: Cek path tujuan
                        error_log("Destination path: $destination");
                        
                        if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $destination)) {
                            // Delete old photo if exists
                            if ($profile_photo && file_exists($profile_photo)) {
                                unlink($profile_photo);
                            }
                            $profile_photo = $destination;
                            
                            // Debug: File berhasil diupload
                            error_log("File successfully uploaded to: $destination");
                        } else {
                            throw new Exception("Gagal mengunggah file. Error: " . $_FILES['profile_photo']['error']);
                        }
                    } else {
                        throw new Exception("File tidak valid. Hanya JPG, JPEG, PNG dengan ukuran maksimal 10MB yang diperbolehkan.");
                    }
                }
                
                // Update profile with photo - HANYA jika tidak ada error username
                $stmt = $conn->prepare("UPDATE user_profiles SET name=?, username=?, birth_date=?, gender=?, profile_photo=? WHERE user_id=?");
                if (!$stmt) {
                    throw new Exception("Prepare failed: " . $conn->error);
                }
                
                $stmt->bind_param("sssssi", $name, $username, $birth_date, $gender, $profile_photo, $user_id);
                
                if (!$stmt->execute()) {
                    throw new Exception("Execute failed: " . $stmt->error);
                }
                
                $conn->commit();
                
                // Debug: Update berhasil
                error_log("Profile updated successfully");
                
                // Update data tampilan
                $user['name'] = $name;
                $user['username'] = $username;
                $user['birth_date'] = $birth_date;
                $user['gender'] = $gender;
                if ($profile_photo) {
                    $user['profile_photo'] = $profile_photo;
                }
                
                $message = "Profil berhasil diperbarui!";
                $message_type = "success";
                
            } catch (Exception $e) {
                $conn->rollback();
                $message = "Error: " . $e->getMessage();
                $message_type = "danger";
                error_log("Error updating profile: " . $e->getMessage());
            }
        } else {
            // Jika ada error username, set message error
            $message = $username_error;
            $message_type = "danger";
        }
    }
} catch (Exception $e) {
    die("Error: " . $e->getMessage());
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <title>Profile</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- Semua link CSS sama dengan index.php -->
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
        /* Tambahkan ini di bagian <style> dalam <head> */
    .debug-panel {
        background: #f8f9fa;
        border: 1px solid #ddd;
        border-radius: 5px;
        padding: 15px;
        margin: 20px 0;
        font-family: monospace;
        font-size: 14px;
        max-height: 300px;
        overflow-y: auto;
    }
    .debug-title {
        font-weight: bold;
        margin-bottom: 10px;
        color: #333;
    }
    .debug-content {
        white-space: pre-wrap;
        word-break: break-all;
    }
    .profile-section {
        background: white;
        border-radius: 8px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        padding: 40px;
        margin-bottom: 30px;
        width: 100%;
        max-width: 100%;
        margin-left: 0;
        margin-right: 0;
    }

    .profile-header {
        font-size: 28px;
        font-weight: 600;
        margin-bottom: 30px;
        color: #333;
        text-align: center;
        border-bottom: 2px solid #f0f0f0;
        padding-bottom: 15px;
    }

    .profile-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
    }

    .profile-table tr:not(:last-child) {
        border-bottom: 1px solid #f0f0f0;
    }

    .profile-table td {
        padding: 20px 0;
        vertical-align: middle;
    }

    .profile-table td:first-child {
        font-weight: 600;
        width: 25%;
        color: #555;
        font-size: 16px;
    }

    .profile-table input,
    .profile-table select {
        border: 2px solid #e1e1e1;
        padding: 14px 15px; /* Diubah dari 12px menjadi 14px */
        border-radius: 6px;
        width: 100%;
        font-size: 16px; /* Diubah dari 15px menjadi 16px */
        transition: all 0.3s ease;
        background-color: #fff;
        min-height: 52px; /* Ditambahkan */
        line-height: 1.5; /* Ditambahkan */
        appearance: menulist; /* Ditambahkan */
        -webkit-appearance: menulist; /* Ditambahkan */
        -moz-appearance: menulist; /* Ditambahkan */
        cursor: pointer; /* Ditambahkan */
    }
    .profile-table tr:nth-child(4) td {
        padding: 25px 0;
    }

    .profile-table tr:nth-child(1) td,
    .profile-table tr:nth-child(2) td,
    .profile-table tr:nth-child(3) td {
        padding: 25px 0;
    }

    .profile-table input:focus,
    .profile-table select:focus {
        border-color: #4a90e2;
        box-shadow: 0 0 0 3px rgba(74, 144, 226, 0.1);
        outline: none;
    }

    .profile-table input[readonly] {
        background-color: #f8f9fa;
        color: #6c757d;
        cursor: not-allowed;
    }
        .verified-badge {
            color: #4CAF50;
            font-weight: 500;
            margin-left: 10px;
        }
        .edit-btn {
            color: #666;
            text-decoration: none;
            font-size: 14px;
        }
        .edit-btn:hover {
            color: #333;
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
    border-left: 3px solid #e74c3c;
    background-color: #fdf2f2;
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

.notification-item.warning:hover {
    background-color: #fef9e7;
}

.notification-item.danger .notification-title {
    color: #e74c3c;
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

.icon-header-noti[data-notify="99+"]:after {
    width: 22px;
    border-radius: 11px;
    font-size: 9px;
}

.container {
    max-width: 100%;
    padding-left: 20px;
    padding-right: 20px;
}

.photo-upload-section {
    text-align: center;
    margin-bottom: 30px;
    padding: 30px;
    background: #f8f9fa;
    border-radius: 10px;
    border: 2px dashed #dee2e6;
}

#profile-photo-preview {
    width: 180px;
    height: 180px;
    border-radius: 50%;
    object-fit: cover;
    border: 4px solid #fff;
    box-shadow: 0 6px 20px rgba(0,0,0,0.15);
    margin-bottom: 20px;
}

.upload-btn-wrapper {
    position: relative;
    display: inline-block;
    margin-bottom: 10px;
}

.upload-btn {
    background: #4a90e2;
    color: white;
    border: none;
    padding: 12px 25px;
    border-radius: 6px;
    cursor: pointer;
    font-size: 15px;
    font-weight: 500;
    transition: all 0.3s ease;
}

.upload-btn:hover {
    background: #357abd;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(74, 144, 226, 0.3);
}

.file-info {
    font-size: 13px;
    color: #6c757d;
    margin-top: 8px;
}

.submit-btn {
    background: linear-gradient(135deg, #4a90e2, #357abd);
    color: white;
    border: none;
    padding: 15px 40px;
    border-radius: 8px;
    cursor: pointer;
    font-size: 16px;
    font-weight: 600;
    transition: all 0.3s ease;
    box-shadow: 0 4px 15px rgba(74, 144, 226, 0.3);
    margin-top: 20px;
}

.submit-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 6px 20px rgba(74, 144, 226, 0.4);
}

.submit-btn:active {
    transform: translateY(0);
}

.is-invalid {
    border-color: #dc3545 !important;
    box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.1) !important;
}

/* Error message styling */
.error-message {
    color: #dc3545;
    font-size: 14px;
    margin-top: 8px;
    padding: 8px 12px;
    background: #f8d7da;
    border: 1px solid #f5c6cb;
    border-radius: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Success message adjustments */
.alert {
    border-radius: 8px;
    border: none;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

/* Mobile responsiveness */
@media (max-width: 768px) {
    .profile-section {
        padding: 25px 20px;
        margin: 10px 0;
    }
    
    .profile-table td:first-child {
        width: 35%;
        font-size: 14px;
    }
    
    .profile-table td {
        padding: 25px 0 !important; /* Tambahkan !important untuk menimpa */
    }
    
    #profile-photo-preview {
        width: 140px;
        height: 140px;
    }
    
    .profile-header {
        font-size: 24px;
    }
    
    .profile-table input,
    .profile-table select {
        min-height: 48px; /* Sesuaikan untuk mobile */
        font-size: 16px; /* Prevent zoom on iOS */
    }

    .search-dropdown {
        min-width: 300px;
        right: -10px;
    }
    
    .search-form-container {
        padding: 15px;
    }
}

.icon-header-noti[data-notify]:after {
    content: attr(data-notify);
    position: absolute;
    top: -8px;
    right: -8px;
    background: #ff4757;
    color: white;
    border-radius: 50%;
    width: 18px;
    height: 18px;
    font-size: 10px;
    font-weight: bold;
    display: flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    padding: 0 2px;
    box-sizing: border-box;
}

.icon-header-noti[data-notify="99+"]:after {
    width: 22px;
    border-radius: 11px;
    font-size: 9px;
}

/* Perbaikan layout navbar */
.limiter-menu-desktop.container {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 0 20px;
}

.menu-desktop {
    flex: 1;
    display: flex;
    justify-content: center;
}

.main-menu {
    display: flex;
    justify-content: center;
    gap: 40px;
    margin: 0;
    padding: 0;
}

.wrap-icon-header {
    display: flex;
    align-items: center;
    gap: 15px;
    flex-shrink: 0;
}

/* Pastikan logo tidak terlalu besar */
.logo img {
    max-height: 40px;
    width: auto;
}

/* Perbaikan spacing untuk icon */
.icon-header-item {
    padding: 10px 12px !important;
    margin: 0 2px;
}

/* Responsive adjustments */
@media (max-width: 1200px) {
    .main-menu {
        gap: 30px;
    }
    
    .wrap-icon-header {
        gap: 12px;
    }
}

@media (max-width: 992px) {
    .main-menu {
        gap: 25px;
    }
    
    .wrap-icon-header {
        gap: 10px;
    }
    
    .icon-header-item {
        padding: 8px 10px !important;
    }
}

.wrap-header-mobile {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 10px 15px;
}

.wrap-icon-header.flex-w.flex-r-m.m-r-15 {
    gap: 8px;
    margin-right: 0;
}

.logo-mobile img {
    max-height: 35px;
    width: auto;
}


    </style>
</head>
<body class="animsition">
    
    <!-- Header - Sama persis dengan index.php -->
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
                    <div class="menu-desktop" style="flex: 1; display: flex; justify-content: center;">
                        <ul class="main-menu" style="display: flex; justify-content: center; gap: 40px;">
                            <li>
                                <a href="index.php">Home</a>
                            </li>

                            <li>
                                <a href="transaksi.php">Transaksi</a>
                            </li>

                            <li>
                                <a href="shoping-cart.php">Keranjang</a>
                            </li>
                        </ul>
                    </div>	

                    <!-- Icon header -->
                    <div class="wrap-icon-header flex-w flex-r-m" style="justify-content: flex-end; gap: 15px;">
        
                        <!-- Notification Icon dengan data dari database -->
                        <?php if ($unreadPenyewaCount > 0): ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                            data-notify="<?php echo $displayText; ?>" style="position: relative;">
                        <?php else: ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                            style="position: relative;">
                        <?php endif; ?>
                            <i class="zmdi zmdi-notifications"></i>
                            
                            <!-- Notification Dropdown -->
                            <div class="notification-dropdown dis-none" style="display: none;">
                                <div class="notification-header">
                                    Notifikasi (<?php echo $displayText; ?>)
                                </div>
                                <div class="notification-list">
                                    <?php if (!empty($penyewaNotifications)): ?>
                                        <?php foreach ($penyewaNotifications as $notification): ?>
                                            <div class="notification-item <?php echo $notification['class']; ?> <?php echo $notification['is_read'] == 0 ? 'unread' : ''; ?>"
                                                data-id="<?php echo $notification['id']; ?>"
                                                data-type="<?php echo $notification['type']; ?>"
                                                data-transaksi="<?php echo $notification['id_transaksi']; ?>">
                                                <div class="notification-title">
                                                    <i class="fa <?php echo $notification['icon']; ?>"></i>
                                                    <?php echo htmlspecialchars($notification['title']); ?>
                                                </div>
                                                <div class="notification-message">
                                                    <?php echo htmlspecialchars($notification['message']); ?>
                                                </div>
                                                <div class="notification-time">
                                                    <?php echo $notification['time_ago']; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="notification-empty">
                                            Tidak ada notifikasi
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="notification-footer">
                                    <a href="#" class="view-all-notifications">Lihat Semua Notifikasi</a>
                                </div>
                            </div>
                        </div>

                        <?php if (isset($_SESSION['id_user'])): ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" 
                            data-notify="<?php echo getCartCount(); ?>">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>
                        <?php else: ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" 
                            onclick="alert('Silahkan login terlebih dahulu')">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>
                        <?php endif; ?>

                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="position: relative;">
                            <a href="#" class="icon-header-noti js-show-profile-dropdown">
                                <i class="zmdi zmdi-account" style="font-size: 22px;"></i>
                            </a>
                            
                            <!-- Dropdown Profile -->
                            <div class="profile-dropdown dis-none" 
                                style="display: none; position: absolute; right: 0; top: 100%; min-width: 160px; background: white; border: 1px solid #e6e6e6; box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000; margin-top: 5px; padding: 15px 20px 8px 20px;">
                                <?php if (isset($_SESSION['id_user'])): ?>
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
                                <?php else: ?>
                                    <div class="p-t-8 p-b-8">
                                        <a href="/TUGAS_AKHIR_KESYA/login.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                            <i class="zmdi zmdi-account m-r-8"></i> Login
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </nav>
            </div>	
        </div>

        <!-- Menu Mobile - Sama persis dengan index.php -->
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
                    <a href="index.html">Home</a>
                    <ul class="sub-menu-m">
                        <li><a href="index.html">Homepage 1</a></li>
                        <li><a href="home-02.html">Homepage 2</a></li>
                        <li><a href="home-03.html">Homepage 3</a></li>
                    </ul>
                    <span class="arrow-main-menu-m">
                        <i class="fa fa-angle-right" aria-hidden="true"></i>
                    </span>
                </li>

                <li>
                    <a href="product.html">Shop</a>
                </li>

                <li>
                    <a href="shoping-cart.html" class="label1 rs1" data-label1="hot">Features</a>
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


            </div>
        </div>
    </header>

    <!-- Cart - Sama persis dengan index.php -->
    <div class="wrap-header-cart js-panel-cart">
        <div class="s-full js-hide-cart"></div>

        <div class="header-cart flex-col-l p-l-65 p-r-25">
            <div class="header-cart-title flex-w flex-sb-m p-b-8">
                <span class="mtext-103 cl2">
                    Your Cart (<?php echo isset($_SESSION['id_user']) ? getCartCount() : 0; ?>)
                </span>
                <div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-cart">
                    <i class="zmdi zmdi-close"></i>
                </div>
            </div>
            
            <div class="header-cart-content flex-w js-pscroll">
                <?php if (!isset($_SESSION['id_user']) || empty(getCartItems())): ?>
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
                            $result = $stmt->get_result();
                            $product = $result->fetch_assoc();
                            
                            if ($product):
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
                                <a href="product-detail.php?id=<?php echo $productId; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                                    <?php echo htmlspecialchars($product['judul_post']); ?>
                                </a>

                                <span class="header-cart-item-info">
                                    <?php echo $quantity; ?> x Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?>
                                    <?php if ($size): ?>
                                        <br>Size: <?php echo htmlspecialchars($size); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </li>
                        <?php 
                            endif;
                        endforeach; 
                        ?>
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
    </div>

    <!-- Profile Content -->
    <div class="bg0 m-t-23 p-b-140" style="margin-top: 10px;">
        <div class="container" style="max-width: 100%; padding: 0 20px;">
            <?php if (!empty($message)): ?>
                <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert" style="margin: 20px 0;">
                    <?php echo $message; ?>
                    <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
            <?php endif; ?>

            <!-- Bagian Biodata Diri - Diperbaiki -->
            <div class="profile-section">
                <h2 class="profile-header">Ubah Biodata Diri</h2>
                <form method="POST" action="" enctype="multipart/form-data">
                    <!-- Photo Upload Section -->
                    <div class="photo-upload-section">
                        <div>
                            <?php if(!empty($user['profile_photo'])): ?>
                                <img id="profile-photo-preview" src="<?php echo htmlspecialchars($user['profile_photo']); ?>" 
                                    alt="Profile Photo">
                            <?php else: ?>
                                <img id="profile-photo-preview" src="images/default-profile.jpg" 
                                    alt="Default Profile">
                            <?php endif; ?>
                        </div>
                        
                        <div class="upload-btn-wrapper">
                            <input type="file" id="profile-photo-input" name="profile_photo" accept="image/jpeg,image/png,image/jpg" 
                                style="position: absolute; width: 100%; height: 100%; opacity: 0; left: 0; top: 0; cursor: pointer;">
                            <button type="button" class="upload-btn">
                                <i class="fa fa-camera" style="margin-right: 8px;"></i>
                                Pilih Foto Profile
                            </button>
                        </div>
                        <div class="file-info">
                            Format: JPG, JPEG, PNG (maksimal 10MB)
                        </div>
                        <?php if(!empty($user['profile_photo'])): ?>
                            <div class="file-info" style="color: #28a745;">
                                <i class="fa fa-check-circle"></i> Foto profile sudah diupload
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Form Fields -->
                    <table class="profile-table">
                        <tr>
                            <td>Nama Lengkap</td>
                            <td>
                                <input type="text" name="name" class="form-control" 
                                    value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>" 
                                    placeholder="Masukkan nama lengkap" required>
                            </td>
                        </tr>
                        <tr>
                            <td>Username</td>
                            <td>
                                <?php if (!empty($user['username'])): ?>
                                        <input type="text" name="username" class="form-control" 
                                            value="<?php echo htmlspecialchars($user['username']); ?>" 
                                            readonly
                                            title="Username tidak dapat diubah">
                                    <small style="color: #6c757d; font-size: 13px; display: block; margin-top: 8px;">
                                        <i class="fa fa-info-circle"></i> Username tidak dapat diubah setelah dibuat
                                    </small>
                                <?php else: ?>
                                    <input type="text" name="username" class="form-control <?php echo !empty($username_error) ? 'is-invalid' : ''; ?>" 
                                        value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" 
                                        placeholder="Pilih username unik" required>
                                    <?php if (!empty($username_error)): ?>
                                        <div class="error-message">
                                            <i class="fa fa-exclamation-triangle"></i> 
                                            <?php echo $username_error; ?>
                                        </div>
                                    <?php else: ?>
                                        <small style="color: #6c757d; font-size: 13px; display: block; margin-top: 8px;">
                                            <i class="fa fa-lightbulb-o"></i> Pilih username yang mudah diingat. Username tidak dapat diubah setelah dibuat.
                                        </small>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td>Tanggal Lahir</td>
                            <td>
                                <input type="date" name="birth_date" class="form-control" 
                                    value="<?php echo htmlspecialchars($user['birth_date'] ?? ''); ?>"
                                    max="<?php echo date('Y-m-d'); ?>">
                            </td>
                        </tr>
                        <tr>
                            <td>Jenis Kelamin</td>
                            <td>
                                <select name="gender" class="form-control">
                                    <option value="">Pilih Jenis Kelamin</option>
                                    <option value="Laki-laki" <?php echo ($user['gender'] ?? '') === 'Laki-laki' ? 'selected' : ''; ?>>Laki-laki</option>
                                    <option value="Perempuan" <?php echo ($user['gender'] ?? '') === 'Perempuan' ? 'selected' : ''; ?>>Perempuan</option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <td colspan="2" style="text-align: center; padding-top: 30px;">
                                <button type="submit" name="update_profile" class="submit-btn">
                                    <i class="fa fa-save" style="margin-right: 10px;"></i>
                                    Simpan Perubahan
                                </button>
                            </td>
                        </tr>
                    </table>
                </form>
            </div>
        </div>
    </div>

    <!-- Back to top -->
    <div class="btn-back-to-top" id="myBtn">
        <span class="symbol-btn-back-to-top">
            <i class="zmdi zmdi-chevron-up"></i>
        </span>
    </div>

    <!-- Semua script JS sama dengan index.php -->
    <!--===============================================================================================-->    
    <script src="vendor/jquery/jquery-3.2.1.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/animsition/js/animsition.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/bootstrap/js/popper.js"></script>
    <script src="vendor/bootstrap/js/bootstrap.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/select2/select2.min.js"></script>
    <script>
        $(".js-select2").each(function(){
            $(this).select2({
                dropdownParent: $(this).next('.dropDownSelect2')
            });
        })
    </script>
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
    <script>
        $('.gallery-lb').each(function() { // the containers for all your galleries
            $(this).magnificPopup({
                mainClass: 'mfp-fade'
            });
        });
    </script>
    <!--===============================================================================================-->
    <script src="vendor/isotope/isotope.pkgd.min.js"></script>
    <!--===============================================================================================-->
    <script src="vendor/sweetalert/sweetalert.min.js"></script>
    <script>
        $('.js-addwish-b2, .js-addwish-detail').on('click', function(e){
            e.preventDefault();
        });

        $('.js-addwish-b2').each(function(){
            var nameProduct = $(this).parent().parent().find('.js-name-b2').html();
            $(this).on('click', function(){
                $(this).off('click');
            });
        });

        $('.js-addwish-detail').each(function(){
            var nameProduct = $(this).parent().parent().parent().find('.js-name-detail').html();

            $(this).on('click', function(){
                $(this).off('click');
            });
        });

        /*---------------------------------------------*/

        $('.js-addcart-detail').each(function(){
            var nameProduct = $(this).parent().parent().parent().parent().find('.js-name-detail').html();
            $(this).on('click', function(){
                swal(nameProduct, "is added to cart !", "success");
            });
        });
    
    </script>
    <!--===============================================================================================-->
    <script src="vendor/perfect-scrollbar/perfect-scrollbar.min.js"></script>
    <!--===============================================================================================-->
    <script>
    // Handle cart actions
    $(document).ready(function(){
        // Update cart counter when page loads
        $('.icon-header-noti.js-show-cart').attr('data-notify', <?php echo getCartCount(); ?>);
        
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
    </script>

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

    $(document).on('click', '.js-show-notification-mobile', function(e) {
        e.preventDefault();
        $('.js-panel-notification').addClass('show-header-notification');
    });

    $(document).on('click', '.js-hide-notification', function(e) {
        $('.js-panel-notification').removeClass('show-header-notification');
    });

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
        markNotificationAsRead(notifId, $(this));
        
        let currentCount = parseInt($('.js-show-notification').attr('data-notify') || '0');
        if (currentCount > 0) {
            currentCount--;
            $('.js-show-notification').attr('data-notify', currentCount);
            $('.js-show-notification-mobile').attr('data-notify', currentCount);
            
            if (currentCount === 0) {
                $('.js-show-notification').removeAttr('data-notify');
                $('.js-show-notification-mobile').removeAttr('data-notify');
            }
        }
    } else {
        // Jika sudah dibaca, langsung redirect
        redirectToTransaction();
    }

    // Tutup dropdown/panel dulu
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    $('.js-panel-notification').removeClass('show-header-notification');
    
    if (notifType === 'costume_overdue_return') {
        // Untuk notifikasi kostum terlambat dikembalikan
        setTimeout(function() {
            swal("Kostum Terlambat!", 
                 "Ada kostum yang sudah melewati batas waktu pengembalian. Silahkan cek halaman transaksi untuk detail lengkap.", 
                 "error", {
                button: "Lihat Transaksi",
            }).then(function() {
                window.location.href = 'transaksi.php';
            });
        }, 200);
    } else if (notifType === 'costume_due_return') {
        // Handler due return yang sudah ada...
        setTimeout(function() {
            swal("Pengingat Pengembalian", 
                 "Kostum Anda jatuh tempo hari ini. Silahkan segera lakukan pengembalian.", 
                 "warning", {
                button: "Lihat Transaksi",
            }).then(function() {
                window.location.href = 'transaksi.php?highlight=due_return';
            });
        }, 200);
    } else {
        // Default: redirect ke halaman transaksi untuk notifikasi lainnya
        setTimeout(function() {
            window.location.href = 'transaksi.php';
        }, 200);
    }
});

function markNotificationAsRead(notifId) {
    fetch('mark_notification_read.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            notif_id: notifId
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update UI - remove unread class
            const notifElement = document.querySelector(`[data-id="${notifId}"]`);
            if (notifElement) {
                notifElement.classList.remove('unread');
            }
        }
    })
    .catch(error => {
        console.error('Error marking notification as read:', error);
    });
}

function redirectToTransaction() {
    // Tutup dropdown/panel dulu
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    $('.js-panel-notification').removeClass('show-header-notification');
    
    // Redirect dengan delay singkat untuk smooth transition
    setTimeout(function() {
        window.location.href = 'transaksi.php';
    }, 200);
}

setInterval(function() {
    fetch('check_due_costumes.php?run=ajax&user_id=<?php echo $_SESSION['id_user'] ?? 0; ?>')
        .then(response => response.json())
        .then(data => {
            // Optional: update badge
        });
}, 5 * 60 * 1000); // 5 menit

$(document).on('click', '.view-all-notifications', function(e) {
    e.preventDefault();
    redirectToTransaction();
});
    // Profile dropdown toggle - versi yang benar
    $(document).on('click', '.js-show-profile-dropdown', function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        // Method khusus untuk template ini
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

    function updateNotificationBadge(unreadCount = null) {
        if (unreadCount === null) {
            const currentNotify = $('.js-show-notification').attr('data-notify');
            unreadCount = currentNotify ? parseInt(currentNotify) : 0;
        }
        
        const $notificationIcon = $('.js-show-notification');
        
        if (unreadCount > 0) {
            // Format badge display: show 99+ if count > 99
            const displayCount = unreadCount > 99 ? '99+' : unreadCount.toString();
            $notificationIcon.attr('data-notify', displayCount);
            $notificationIcon.show();
            $('.js-show-notification-mobile').attr('data-notify', displayCount);
        } else {
            $notificationIcon.removeAttr('data-notify');
            $('.js-show-notification-mobile').removeAttr('data-notify');
        }
    }

    // Tutup dropdown saat klik di luar
    $(document).click(function(e) {
        if (!$(e.target).closest('.profile-dropdown').length && 
            !$(e.target).hasClass('js-show-profile-dropdown')) {
            $('.profile-dropdown').addClass('dis-none');
            $('.profile-dropdown').css('display', 'none');
        }
    });

    // Prevent dropdown close saat klik di dalamnya
    $(document).on('click', '.profile-dropdown', function(e) {
        e.stopPropagation();
    });


    </script>

<script>
    // Profile photo preview
    $(document).ready(function() {
        // Handle profile photo selection and preview
        $('#profile-photo-input').change(function() {
            if (this.files && this.files[0]) {
                var file = this.files[0];
                var fileSize = file.size / 1024 / 1024; // in MB
                
                // Check file size
                if (fileSize > 10) {
                    alert('Ukuran file terlalu besar. Maksimal 10MB.');
                    $(this).val('');
                    return;
                }
                
                // Check file type
                var validTypes = ['image/jpeg', 'image/jpg', 'image/png'];
                if (!validTypes.includes(file.type)) {
                    alert('Format file tidak didukung. Hanya JPG, JPEG, PNG yang diperbolehkan.');
                    $(this).val('');
                    return;
                }
                
                var reader = new FileReader();
                
                reader.onload = function(e) {
                    $('#profile-photo-preview').attr('src', e.target.result);
                }
                
                reader.readAsDataURL(file);
            }
        });
    });

    </script>

    <script src="js/main.js"></script>
</body>
</html>