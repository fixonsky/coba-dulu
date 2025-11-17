<?php
// Tambahkan di awal file untuk memastikan error ditampilkan
session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);


// Debug session untuk troubleshooting
error_log("Profile Toko - Session ID: " . session_id());
error_log("Profile Toko - User ID: " . ($_SESSION['id_user'] ?? 'NULL'));
error_log("Profile Toko - Cart Data: " . (isset($_SESSION['cart']) ? json_encode($_SESSION['cart']) : 'empty'));

// PERBAIKAN: Tambahkan fungsi fallback yang sesuai dengan struktur cart_functions.php
if (!function_exists('safeGetCartCount')) {
    function safeGetCartCount() {
        if (!isset($_SESSION['id_user'])) {
            return 0;
        }
        
        $userId = $_SESSION['id_user'];
        
        // Sesuai dengan struktur di cart_functions.php
        if (!isset($_SESSION['cart'][$userId]) || !is_array($_SESSION['cart'][$userId])) {
            return 0;
        }
        
        $totalCount = 0;
        foreach ($_SESSION['cart'][$userId] as $item) {
            if (is_array($item) && isset($item['quantity'])) {
                $totalCount += $item['quantity'];
            }
        }
        
        return $totalCount;
    }
}

if (!function_exists('safeGetCartItems')) {
    function safeGetCartItems() {
        if (!isset($_SESSION['id_user'])) {
            return [];
        }
        
        $userId = $_SESSION['id_user'];
        
        // Sesuai dengan struktur di cart_functions.php
        if (!isset($_SESSION['cart'][$userId]) || !is_array($_SESSION['cart'][$userId])) {
            return [];
        }
        
        return $_SESSION['cart'][$userId];
    }
}

// Pastikan koneksi database sudah ada
require_once 'koneksi.php';
require_once 'db_connection.php';
require_once 'cart_functions.php';

// Function untuk time ago
// Function untuk time ago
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

// Function untuk notifikasi penyewa - SESUAI DENGAN STRUKTUR TABEL
function getPenyewaNotifications($conn, $userId) {
    // Panggil fungsi untuk generate notifikasi due/overdue (sama seperti index.php)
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
$displayText = '0';

if (isset($_SESSION['id_user'])) {
    try {
        $conn_notif = getDBConnection();
        $penyewaNotifications = getPenyewaNotifications($conn_notif, $_SESSION['id_user']);
        
        // Hitung unread notifications
        $unreadPenyewaCount = 0;
        foreach ($penyewaNotifications as $notification) {
            if ($notification['is_read'] == 0 && $notification['id'] !== 'no_notifications') {
                $unreadPenyewaCount++;
            }
        }
        
        // Batasi display count ke 99 maksimal untuk badge
        $displayCount = $unreadPenyewaCount > 99 ? 99 : $unreadPenyewaCount;
        $displayText = $unreadPenyewaCount > 99 ? '99+' : $unreadPenyewaCount;
        
    } catch (Exception $e) {
        $penyewaNotifications = [];
        $unreadPenyewaCount = 0;
        $displayCount = 0;
        $displayText = '0';
    }
}


$username_toko = isset($_GET['username']) ? $_GET['username'] : '';

if (empty($username_toko)) {
    die("Username toko tidak valid");
}


// Query untuk mendapatkan data toko
$conn = getDBConnection();
$query_toko = "SELECT * FROM data_toko WHERE username = ?";
$stmt_toko = $conn->prepare($query_toko);
if (!$stmt_toko) {
    die("Error prepare statement toko: " . $conn->error);
}
$stmt_toko->bind_param("s", $username_toko);
$stmt_toko->execute();
$result_toko = $stmt_toko->get_result();
$toko = $result_toko->fetch_assoc();

if (!$toko) {
    die("Toko tidak ditemukan");
}

// PAGINATION SETUP
$items_per_page = 12; // Jumlah item per halaman
$current_page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1; // Halaman saat ini

// Query untuk mendapatkan total produk toko (hanya yang published)
$query_total = "SELECT COUNT(*) as total FROM form_katalog 
                WHERE id_user = (SELECT id_user FROM data_toko WHERE username = ?)
                AND status = 'published'";
$stmt_total = $conn->prepare($query_total);
if (!$stmt_total) {
    die("Error prepare statement total: " . $conn->error);
}
$stmt_total->bind_param("s", $username_toko);
$stmt_total->execute();
$result_total = $stmt_total->get_result();
$total_data = $result_total->fetch_assoc()['total'];
$total_pages = ceil($total_data / $items_per_page); // Total halaman

// Adjust current page if it exceeds total pages
if ($current_page > $total_pages && $total_pages > 0) {
    $current_page = $total_pages;
}

$offset = ($current_page - 1) * $items_per_page; // Offset untuk query

// Query untuk mendapatkan produk toko ini dengan pagination (hanya yang published)
$query_produk = "SELECT f.*, p.published_at 
                 FROM form_katalog f
                 JOIN published_kostum p ON f.id = p.id_kostum  
                 WHERE f.id_user = (SELECT id_user FROM data_toko WHERE username = ?) 
                 AND f.status = 'published'
                 ORDER BY p.published_at DESC
                 LIMIT ? OFFSET ?";
$stmt_produk = $conn->prepare($query_produk);
if (!$stmt_produk) {
    die("Error prepare statement produk: " . $conn->error);
}
$stmt_produk->bind_param("sii", $username_toko, $items_per_page, $offset);
$stmt_produk->execute();
$produk_toko = $stmt_produk->get_result();


?>


<!DOCTYPE html>
<html lang="en">
<head>
    <title>Profile toko</title>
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
      /* Tambahan style untuk halaman profil toko */
    .shop-profile {
        background: white;
        border-radius: 8px;
        box-shadow: 0 2px 15px rgba(0,0,0,0.05);
        padding: 30px;
        margin-bottom: 30px;
        width: 100%;
        box-sizing: border-box;
    }

    .full-width-section {
        margin-left: -15px;
        margin-right: -15px;
        width: calc(100% + 30px);
    }

    .full-width-container {
        margin-left: -15px;
        margin-right: -15px;
        width: calc(100% + 30px);
    }

    .container .row .col-lg-12 .shop-profile {
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }
        
        .shop-header {
            display: flex;
            align-items: center;
            margin-bottom: 25px;
            position : relative;
        }
    
        .shop-header-right {
            position : absolute;
            text-align: center;
            padding-left: 960px;
            padding-top : 20px;
        }

        @media (max-width: 768px) {
            .shop-header {
                flex-direction: column;
                align-items: center;
            }
            
            .shop-header-right {
                position: static;
                margin-top: 20px;
            }
            
            .shop-info {
                margin-right: 0;
                text-align: center;
            }
        }

        .shop-toko-photo {
            width: 150px;
            height: 150px;
            object-fit: cover;
            border-radius: 8px;
            border: 3px solid #f3f3f3;
        }

        .shop-toko-label {
            font-size: 14px;
            color: #666;
            margin-top: 5px;
            font-weight: 500;
        }

        .shop-avatar {
            width: 150px; /* Ubah dari 100px menjadi 150px */
            height: 150px; /* Ubah dari 100px menjadi 150px */
            border-radius: 50%;
            object-fit: cover;
            margin-right: 20px;
            border: 3px solid #f3f3f3;
        }
        
        .shop-info {
            flex: 1;
            margin-right : 170px; 
        }
        
        .shop-name {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 5px;
            color: #333;
        }
        
        .shop-location {
            display: flex;
            align-items: center;
            color: #666;
            margin-bottom: 10px;
            font-size: 14px;
        }

        .shop-location i {
            margin-right: 8px; /* Tambahkan space antara icon dan teks */
        }
        
        .shop-stats {
            display: flex;
            gap: 20px;
        }
        
        .stat-item {
            text-align: center;
        }
        
        .stat-value {
            font-weight: 600;
            font-size: 18px;
            color: #333;
        }
        
        .stat-label {
            font-size: 12px;
            color: #888;
        }
        
        .shop-description {
            margin: 20px 0;
            line-height: 1.6;
            color: #555;
        }
        
        .shop-contact {
            background: #f9f9f9;
            padding: 15px;
            border-radius: 6px;
            margin-top: 20px;
        }
        
        .contact-btn {
            display: inline-block;
            background: #6c7ae0;
            color: white;
            padding: 10px 20px;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 500;
            margin-top: 10px;
            transition: all 0.3s;
        }
        
        .contact-btn:hover {
            background: #5a67c9;
        }
        
        .products-header {
            font-size: 20px;
            font-weight: 500;
            margin: 30px 0 20px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        
        .product-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom : 50px;
        }
        
        .product-card {
            background: white;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 3px 10px rgba(0,0,0,0.05);
            transition: transform 0.3s;
            display: block; /* Tambahkan ini untuk memastikan anchor tag berperilaku seperti block */
            text-decoration: none; /* Hilangkan underline dari link */
            color: inherit; /* Warisi warna teks dari parent */
        }

        .product-card:hover {
            transform: translateY(-5px);
            text-decoration: none; /* Pastikan tidak ada underline saat hover */
        }
        
        .product-image {
            width: 100%;
            height: 200px;
            object-fit: cover;
        }
        
        .product-info {
            padding: 15px;
        }
        
        .product-title {
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
        }
        
        .product-price {
            color: #6c7ae0;
            font-weight: 600;
            margin-bottom: 8px;
        }
        
        .product-details {
            font-size: 13px;
            color: #666;
            margin-bottom: 5px;
        }
        
        .product-tags {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 10px;
        }
        
        .tag {
            background: #f3f3f3;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 12px;
            color: #555;
        }

                /* Pagination Styles */
        .flex-c-m {
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .flex-w {
            flex-wrap: wrap;
        }

        .p-b-45 {
            padding-bottom: 45px;
        }

        .stext-101 {
            font-size: 10px;
            line-height: 1.5;
            font-weight: 400;
        }

        .cl5 {
            color: #333;
        }

        .size-103 {
            min-width: 40px;
            height: 40px;
        }

        .bor1 {
            border: 1px solid #e6e6e6;
        }

        .hov-btn1:hover {
            background-color: #717fe0 !important;
            color: white !important;
        }

        .p-lr-15 {
            padding-left: 15px;
            padding-right: 15px;
        }

        .trans-04 {
            transition: all 0.4s;
        }

        .bg2 {
            background-color: white;
        }

        .bg1 {
            background-color: #717fe0;
            color: white !important;
        }

        .active-pagination {
            background-color: #717fe0 !important;
            color: white !important;
        }

        .m-r-5 {
            margin-right: 5px;
        }

        .m-l-5 {
            margin-left: 5px;
        }

        .product-meta {
            font-size: 12px;
            color: #888;
            margin-bottom: 8px;
        }

        .product-date {
            display: block;
            font-style: italic;
        }

    .contact-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 10px;
    }

    .contact-btn {
        display: inline-flex;
        align-items: center;
        background: #6c7ae0;
        color: white;
        padding: 10px 20px;
        border-radius: 4px;
        text-decoration: none;
        font-weight: 500;
        transition: all 0.3s;
        border: none;
        cursor: pointer;
    }

    .contact-btn:hover {
        background: #5a67c9;
        text-decoration: none;
        color: white;
        transform: translateY(-2px);
    }

    .contact-btn-instagram {
        background: #E4405F;
    }

    .contact-btn-instagram:hover {
        background: #D32D4F;
    }

    .contact-btn i {
        margin-right: 8px;
        font-size: 16px;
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

.profile-dropdown {
    position: absolute;
    right: 0;
    top: 100%;
    min-width: 200px;
    background: white;
    border: 1px solid #e6e6e6;
    box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    z-index: 1000;
    margin-top: 5px;
    border-radius: 4px;
    overflow: hidden;
    padding: 15px 20px 8px 20px;
}

.profile-dropdown a {
    display: flex;
    align-items: center;
    padding: 8px 0;
    color: #333;
    text-decoration: none;
    transition: all 0.3s ease;
    font-size: 14px;
}

.profile-dropdown a:hover {
    color: #717fe0;
    transform: translateX(5px);
}

.profile-dropdown i {
    margin-right: 10px;
    width: 20px;
    text-align: center;
}

.bor12 {
    border-top: 1px solid #e6e6e6;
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
                    <div class="menu-desktop">
                        <ul class="main-menu">
                            <li>
                                <a href="index.php">Home</a>   

                            <li>
                                <a href="transaksi.php">Transaksi</a>
                            </li>

                            <li>
                                <a href="shoping-cart.php">Keranjang</a>
                            </li>
                        </ul>
                    </div>    

                    <!-- Icon header -->
                    <div class="wrap-icon-header flex-w flex-r-m">
    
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

                        <!-- Cart Icon -->
                        <?php 
                        // PERBAIKAN: Gunakan fungsi safe dengan error handling
                        $cartCount = 0;
                        $cartItems = [];

                        try {
                            // Coba gunakan fungsi original dulu
                            if (function_exists('getCartCount')) {
                                $cartCount = getCartCount();
                            } else {
                                // Fallback ke fungsi safe
                                $cartCount = safeGetCartCount();
                            }
                            
                            if (function_exists('getCartItems')) {
                                $cartItems = getCartItems();
                            } else {
                                $cartItems = safeGetCartItems();
                            }
                        } catch (Exception $e) {
                            // Jika masih error, set ke 0
                            error_log("Cart error in profile_toko: " . $e->getMessage());
                            $cartCount = 0;
                            $cartItems = [];
                        }
                        ?>

                        <?php if (isset($_SESSION['id_user'])): ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" 
                            data-notify="<?php echo $cartCount; ?>">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>
                        <?php else: ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-cart">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>
                        <?php endif; ?>

                        <!-- Profile Icon -->
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="position: relative;">
                            <a href="#" class="icon-header-noti js-show-profile-dropdown">
                                <i class="zmdi zmdi-account" style="font-size: 22px;"></i>
                            </a>
                            
                            <!-- Dropdown Profile - HAPUS INLINE STYLING, GUNAKAN CLASS SAJA -->
                            <div class="profile-dropdown dis-none">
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

        <!-- Header Mobile - Sama persis dengan index.php -->
        <div class="wrap-header-mobile">
            <!-- Logo moblie -->        
            <div class="logo-mobile">
                <a href="index.html"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
            </div>

            <!-- Icon header -->
            <div class="wrap-icon-header flex-w flex-r-m m-r-15">

                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" data-notify="2">
                    <i class="zmdi zmdi-shopping-cart"></i>
                </div>

                <a href="#" class="dis-block icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti" data-notify="0">
                    <i class="zmdi zmdi-favorite-outline"></i>
                </a>
            </div>

            <!-- Button show menu -->
            <div class="btn-show-menu-mobile hamburger hamburger--squeeze">
                <span class="hamburger-box">
                    <span class="hamburger-inner"></span>
                </span>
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
                    <a href="shoping-cart.php" class="label1 rs1" data-label1="hot">Features</a>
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
                    <button class="flex-c-m trans-04">
                        <i class="zmdi zmdi-search"></i>
                    </button>
                    <input class="plh3" type="text" name="search" placeholder="Search...">
                </form>
            </div>
        </div>
    </header>

    <!-- Cart - Sama persis dengan index.php -->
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
                <?php 
                // PERBAIKAN: Gunakan cart items yang sudah di-safe
                if (empty($cartItems)): ?>
                    <p class="stext-107 cl6 p-t-15">Your cart is empty</p>
                <?php else: ?>
                    <ul class="header-cart-wrapitem w-full">
                        <?php 
                        $total = 0;
                        foreach ($cartItems as $cartKey => $item): 
                            // PERBAIKAN: Validasi struktur item
                            if (!is_array($item) || !isset($item['product_id']) || !isset($item['quantity'])) {
                                continue;
                            }
                            
                            $productId = $item['product_id'];
                            $quantity = $item['quantity'];
                            $size = $item['size'] ?? '';
                            
                            // Get product details from database
                            $query = "SELECT id, judul_post, harga_sewa, SUBSTRING_INDEX(foto_kostum, ',', 1) AS foto_kostum 
                                    FROM form_katalog WHERE id = ?";
                            $stmt = $conn->prepare($query);
                            if ($stmt) {
                                $stmt->bind_param("i", $productId);
                                if ($stmt->execute()) {
                                    $result = $stmt->get_result();
                                    $product = $result->fetch_assoc();
                                    
                                    if ($product && isset($product['harga_sewa'])) {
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
                                    <?php echo $quantity; ?> x Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?>
                                    <?php if (!empty($size)): ?>
                                        <br>Size: <?php echo htmlspecialchars($size); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                        </li>
                        <?php 
                                    }
                                }
                                $stmt->close();
                            }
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

    <!-- Bagian Konten Utama Profil Toko -->
    <div class="container mt-4 mb-5">
        <div class="row">
            <div class="col-lg-12 full-width-section">
                <!-- Profil Toko -->
                <div class="shop-profile">
                    <div class="shop-header">
                        <img src="<?php 
                        // Periksa apakah foto profil ada
                        $profilePhotoPath = !empty($toko['profile_photo']) ? $toko['profile_photo'] : '../bibong/images/default-shop.jpg';
                        
                        // Jika path foto tidak mengandung folder, tambahkan folder foto_profil
                        if (!empty($toko['profile_photo'])) {
                            if (strpos($toko['profile_photo'], 'foto_profil/') === false && 
                                strpos($toko['profile_photo'], 'bibong/') === false) {
                                $profilePhotoPath = '../bibong/foto_profil/' . $toko['profile_photo'];
                            } elseif (strpos($toko['profile_photo'], 'foto_profil/') !== false) {
                                $profilePhotoPath = '../bibong/' . $toko['profile_photo'];
                            }
                        }
                        
                        echo htmlspecialchars($profilePhotoPath); 
                        ?>" 
                        alt="Avatar Toko" class="shop-avatar"
                        onerror="this.onerror=null; this.src='../bibong/images/default-shop.jpg';">
                            <div class="shop-info">
                                <h1 class="shop-name">
                                    <?php echo htmlspecialchars($toko['name']); ?>
                                    <span style="font-size: 18px; color: #666;">(@<?php echo htmlspecialchars($toko['username']); ?>)</span>
                                </h1>
                                <div class="shop-location">
                                    <i class="zmdi zmdi-pin"></i> 
                                    <?php echo !empty($toko['alamat']) ? htmlspecialchars($toko['alamat']) : 'Alamat belum diisi'; ?>
                                </div>
                                <div class="shop-stats">
                                    <div class="stat-item">
                                        <div class="stat-value"><?php echo $total_data; ?></div>
                                        <div class="stat-label">Kostum</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tambahkan bagian ini untuk foto toko -->
                            <div class="shop-header-right">
                                <div class="shop-toko-label">Foto Toko</div>
                                <?php
                                // Handle foto toko
                                $fotoTokoPath = !empty($toko['foto_toko']) ? $toko['foto_toko'] : '../bibong/images/default-store.jpg';
                                
                                if (!empty($toko['foto_toko'])) {
                                    if (strpos($toko['foto_toko'], 'foto_profil/') === false && 
                                        strpos($toko['foto_toko'], 'bibong/') === false) {
                                        $fotoTokoPath = '../bibong/foto_profil/' . $toko['foto_toko'];
                                    } elseif (strpos($toko['foto_toko'], 'foto_profil/') !== false) {
                                        $fotoTokoPath = '../bibong/' . $toko['foto_toko'];
                                    }
                                }
                                ?>
                                <img src="<?php echo htmlspecialchars($fotoTokoPath); ?>" 
                                    alt="Foto Toko" class="shop-toko-photo"
                                    onerror="this.onerror=null; this.src='../bibong/images/default-store.jpg';">
                            </div>
                        </div>
                    
                    <div class="shop-description">
                        <p><?php echo !empty($toko['deskripsi']) ? nl2br(htmlspecialchars($toko['deskripsi'])) : 'Deskripsi toko belum diisi'; ?></p>
                    </div>
                    
                    <div class="shop-contact">
                        <h4>Hubungi Kami:</h4>
                        
                        <div class="contact-buttons">
                            <!-- WhatsApp -->
                            <?php if (!empty($toko['medsos_whatsapp'])): ?>
                                <?php
                                // Format nomor WhatsApp untuk link
                                $whatsapp_number = preg_replace('/[^0-9]/', '', $toko['medsos_whatsapp']);
                                // Jika diawali dengan 0, ganti dengan 62
                                if (substr($whatsapp_number, 0, 1) === '0') {
                                    $whatsapp_number = '62' . substr($whatsapp_number, 1);
                                }
                                ?>
                                <a href="https://wa.me/<?php echo htmlspecialchars($whatsapp_number); ?>" class="contact-btn" target="_blank">
                                    <i class="zmdi zmdi-whatsapp"></i> WhatsApp
                                </a>
                            <?php endif; ?>
                            
                            <!-- Instagram -->
                            <?php if (!empty($toko['medsos_instagram'])): ?>
                                <a href="<?php echo htmlspecialchars($toko['medsos_instagram']); ?>" class="contact-btn contact-btn-instagram" target="_blank">
                                    <i class="zmdi zmdi-instagram"></i> Instagram
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                
                <!-- Daftar Produk -->
                <h2 class="products-header">
                    Kostum Tersedia (<?php echo $total_data; ?>) 
                    <?php if ($total_data > 0): ?>
                        - Menampilkan <?php 
                            $start_item = ($current_page - 1) * $items_per_page + 1;
                            $end_item = min($current_page * $items_per_page, $total_data);
                            echo $start_item.'-'.$end_item; 
                        ?> dari <?php echo $total_data; ?>
                    <?php endif; ?>
                </h2>

                <div class="product-grid">
                    <?php if ($produk_toko->num_rows > 0): ?>
                        <?php while ($produk = $produk_toko->fetch_assoc()): 
                            $foto_utama = !empty($produk['foto_kostum']) ? 
                                '../bibong/foto_kostum/' . explode(',', $produk['foto_kostum'])[0] : 
                                'images/default-product.jpg';
                        ?>
                            <a href="product-detail.php?id=<?php echo $produk['id']; ?>" class="product-card">
                                <img src="<?php echo $foto_utama; ?>" 
                                    alt="<?php echo htmlspecialchars($produk['judul_post']); ?>" class="product-image"
                                    onerror="this.onerror=null; this.src='images/default-product.jpg';">
                                <div class="product-info">
                                    <h3 class="product-title"><?php echo htmlspecialchars($produk['judul_post']); ?></h3>
                                    <div class="product-meta">
                                        <span class="product-date">Dipublikasikan: <?php echo date('d M Y', strtotime($produk['published_at'])); ?></span>
                                    </div>
                                    <div class="product-price">
                                        Rp <?php echo number_format($produk['harga_sewa'], 0, ',', '.'); ?> / <?php echo $produk['jumlah_hari']; ?> hari
                                    </div>
                                    <div class="product-details">Ukuran: <?php echo htmlspecialchars($produk['ukuran']); ?></div>
                                    <?php if (!empty($produk['series'])): ?>
                                        <div class="product-details">Series: <?php echo htmlspecialchars($produk['series']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($produk['karakter'])): ?>
                                        <div class="product-tags">
                                            <span class="tag"><?php echo htmlspecialchars($produk['karakter']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p class="stext-107 cl6">Toko ini belum memiliki produk yang dipublikasikan</p>
                    <?php endif; ?>
                </div>
                
                <!-- Pagination Controls -->
                <?php if ($total_pages > 1): ?>
                <div class="flex-c-m flex-w p-b-45">
                    <?php if ($current_page > 1): ?>
                        <a href="profile_toko.php?username=<?php echo $username_toko; ?>&page=<?php echo $current_page - 1; ?>" 
                        class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">
                            Previous
                        </a>
                    <?php endif; ?>
                    
                    <?php 
                    // Show page numbers
                    $start_page = max(1, $current_page - 2);
                    $end_page = min($total_pages, $current_page + 2);
                    
                    if ($start_page > 1) {
                        echo '<a href="profile_toko.php?username='.$username_toko.'&page=1" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">1</a>';
                        if ($start_page > 2) {
                            echo '<span class="flex-c-m stext-101 cl5 size-103 p-lr-15">...</span>';
                        }
                    }
                    
                    for ($i = $start_page; $i <= $end_page; $i++) {
                        if ($i == $current_page) {
                            echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$i.'" class="flex-c-m stext-101 cl5 size-103 bg1 bor1 hov-btn1 p-lr-15 trans-04 active-pagination">'.$i.'</a>';
                        } else {
                            echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$i.'" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">'.$i.'</a>';
                        }
                    }
                    
                    if ($end_page < $total_pages) {
                        if ($end_page < $total_pages - 1) {
                            echo '<span class="flex-c-m stext-101 cl5 size-103 p-lr-15">...</span>';
                        }
                        echo '<a href="profile_toko.php?username='.$username_toko.'&page='.$total_pages.'" class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">'.$total_pages.'</a>';
                    }
                    ?>
                    
                    <?php if ($current_page < $total_pages): ?>
                        <a href="profile_toko.php?username=<?php echo $username_toko; ?>&page=<?php echo $current_page + 1; ?>" 
                        class="flex-c-m stext-101 cl5 size-103 bg2 bor1 hov-btn1 p-lr-15 trans-04">
                            Next
                        </a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

     <!-- Footer - Sama persis dengan index.php -->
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
                    <!-- Link back to Colorlib can't be removed. Template is licensed under CC BY 3.0. -->
Copyright &copy;<script>document.write(new Date().getFullYear());</script> All rights reserved |Made with <i class="fa fa-heart-o" aria-hidden="true"></i> by <a href="https://colorlib.com" target="_blank">Colorlib</a> &amp; distributed by <a href="https://themewagon.com" target="_blank">ThemeWagon</a>
<!-- Link back to Colorlib can't be removed. Template is licensed under CC BY 3.0. -->

                </p>
            </div>
        </div>
    </footer>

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
                minimumResultsForSearch: 20,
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
                delegate: 'a', // the selector for gallery item
                type: 'image',
                gallery: {
                    enabled:true
                },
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
                swal(nameProduct, "is added to wishlist !", "success");

                $(this).addClass('js-addedwish-b2');
                $(this).off('click');
            });
        });

        $('.js-addwish-detail').each(function(){
            var nameProduct = $(this).parent().parent().parent().find('.js-name-detail').html();

            $(this).on('click', function(){
                swal(nameProduct, "is added to wishlist !", "success");

                $(this).addClass('js-addedwish-detail');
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
                var reader = new FileReader();
                
                reader.onload = function(e) {
                    $('#profile-photo-preview').attr('src', e.target.result);
                }
                
                reader.readAsDataURL(this.files[0]);
            }
        });
        
        // Toggle edit mode for profile fields
        $('.toggle-edit').click(function(e) {
            e.preventDefault();
            var row = $(this).closest('tr');
            row.find('.view-mode').toggle();
            row.find('.edit-form').toggle();
            
            // Focus on the first input in the form
            row.find('.edit-form input, .edit-form select').first().focus();
        });
        
        // Close all edit forms when clicking outside
        $(document).click(function(e) {
            if (!$(e.target).hasClass('toggle-edit') && !$(e.target).closest('.edit-form').length) {
                $('.view-mode').show();
                $('.edit-form').hide();
            }
        });
        
        // Prevent closing when clicking inside edit form
        $('.edit-form').click(function(e) {
            e.stopPropagation();
        });
    });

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

            // Reset badge notifikasi - SAMA PERSIS DENGAN INDEX.PHP
            <?php if (isset($_SESSION['id_user'])): ?>
            $.post('reset_notification_badge.php', { 
                user_id: <?php echo $_SESSION['id_user']; ?> 
            }, function() {
                $('.js-show-notification').removeAttr('data-notify');
            });
            <?php endif; ?>
        } else {
            $('.notification-dropdown').addClass('dis-none');
            $('.notification-dropdown').css('display', 'none');
        }
        
        // Tutup dropdown cart jika terbuka
        $('.js-show-cart').removeClass('show-header-cart');
        $('.header-cart').removeClass('show-header-cart');
    });

// Profile dropdown toggle
$(document).on('click', '.js-show-profile-dropdown', function(e) {
    e.preventDefault();
    e.stopPropagation();

    // Tutup notification dropdown jika terbuka
    $('.notification-dropdown').addClass('dis-none');
    $('.notification-dropdown').css('display', 'none');
    
    // Method khusus untuk template ini - SAMA PERSIS DENGAN INDEX.PHP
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

// Tutup semua dropdown saat klik di luar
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
    
    // Mark as read jika belum dibaca
    if ($(this).hasClass('unread')) {
        const notificationElement = $(this);
        
        // Kirim request ke mark_notification_read.php - SESUAI DENGAN STRUKTUR FILE
        $.ajax({
            url: 'mark_notification_read.php',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify({
                notif_id: notifId
            }),
            success: function(response) {
                if (response.success) {
                    notificationElement.removeClass('unread');
                    
                    // Update badge count sesuai response dari server
                    if (response.unread_count !== undefined) {
                        updateNotificationBadge(response.unread_count);
                    } else {
                        // Fallback: hitung manual dari DOM
                        let currentCount = parseInt($('.js-show-notification').attr('data-notify') || '0');
                        if (currentCount > 0) {
                            currentCount--;
                            if (currentCount > 0) {
                                $('.js-show-notification').attr('data-notify', currentCount);
                            } else {
                                $('.js-show-notification').removeAttr('data-notify');
                            }
                        }
                    }
                }
            },
            error: function(xhr, status, error) {
                console.error('Error marking notification as read:', error);
            }
        });
    }

    // Tutup dropdown
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    
    // Redirect berdasarkan type notifikasi - SAMA PERSIS DENGAN INDEX.PHP
    handleNotificationRedirect(notifType, transaksiId);
});

function handleNotificationRedirect(notifType, transaksiId) {
    switch(notifType) {
        case 'costume_overdue_return':
            setTimeout(function() {
                swal("Kostum Terlambat!", 
                     "Ada kostum yang sudah melewati batas waktu pengembalian. Silahkan cek halaman transaksi untuk detail lengkap.", 
                     "error", {
                    button: "Lihat Transaksi",
                }).then(function() {
                    window.location.href = 'transaksi.php';
                });
            }, 200);
            break;
            
        case 'costume_due_return':
            setTimeout(function() {
                swal("Pengingat Pengembalian", 
                     "Kostum Anda jatuh tempo hari ini. Silahkan segera lakukan pengembalian.", 
                     "warning", {
                    button: "Lihat Transaksi",
                }).then(function() {
                    window.location.href = 'transaksi.php?highlight=due_return';
                });
            }, 200);
            break;
            
        case 'order_approved':
            setTimeout(() => {
                swal("Pesanan Disetujui", 
                     "Pesanan Anda telah disetujui! Silahkan cek halaman transaksi untuk detail selanjutnya.", 
                     "success", {
                    button: "Lihat Transaksi",
                }).then(function() {
                    window.location.href = 'transaksi.php';
                });
            }, 200);
            break;
            
        default:
            // Default redirect ke transaksi
            setTimeout(function() {
                window.location.href = 'transaksi.php';
            }, 200);
    }
}

function updateNotificationBadge(unreadCount) {
    if (unreadCount > 0) {
        const displayText = unreadCount > 99 ? '99+' : unreadCount;
        $('.js-show-notification').attr('data-notify', displayText);
    } else {
        $('.js-show-notification').removeAttr('data-notify');
    }
}

// Handle view all notifications
$(document).on('click', '.view-all-notifications', function(e) {
    e.preventDefault();
    window.location.href = 'transaksi.php';
});

// Handle cart actions untuk user yang sudah login
$(document).ready(function(){
    <?php if (isset($_SESSION['id_user'])): ?>
    // Update cart counter when page loads dengan safe handling
    try {
        $('.icon-header-noti.js-show-cart').attr('data-notify', <?php echo $cartCount; ?>);
    } catch (e) {
        console.error('Error updating cart counter:', e);
        $('.icon-header-noti.js-show-cart').attr('data-notify', '0');
    }
    <?php endif; ?>
});

$(document).on('click', '.js-show-cart:not(.icon-header-noti)', function(e) {
    <?php if (!isset($_SESSION['id_user'])): ?>
    e.preventDefault();
    swal("Login Required", "Silahkan login terlebih dahulu untuk melihat keranjang", "warning", {
        button: "Login",
    }).then(function() {
        window.location.href = '/TUGAS_AKHIR_KESYA/login.php';
    });
    <?php endif; ?>
});
    
    </script>

    <script src="js/main.js"></script>
</body> 
</html>

<?php
$stmt_toko->close();
$stmt_produk->close();
$stmt_total->close();
$conn->close();
?>