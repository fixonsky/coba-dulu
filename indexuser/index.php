<?php
session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}


error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!-- Debug: Starting page load -->\n";

if (isset($_SESSION['id_user'])) {
    try {
        // Koneksi database untuk cek status
        $host = "localhost";
        $user = "root"; 
        $password = "password123";
        $database = "daftar_akun";
        $conn_check = new mysqli($host, $user, $password, $database);
        
        if ($conn_check->connect_error) {
            throw new Exception("Database connection failed");
        }
        
        // Query untuk cek status akun
        $check_status_query = "SELECT status FROM akun_toko WHERE id = ?";
        $stmt = $conn_check->prepare($check_status_query);
        
        if ($stmt) {
            $stmt->bind_param("i", $_SESSION['id_user']);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result && $result->num_rows > 0) {
                $user_data = $result->fetch_assoc();
                
                // Jika status adalah 'Blacklist', redirect dan destroy session
                if ($user_data['status'] === 'Blacklist') {
                    // Hapus session
                    session_unset();
                    session_destroy();
                    
                    // Redirect ke halaman login dengan pesan error
                    echo "<script>
                        alert('Akun Anda telah diblokir oleh admin. Silakan hubungi customer service untuk informasi lebih lanjut.');
                        window.location.href = '../login.php?blocked=1';
                    </script>";
                    exit();
                }
            }
            $stmt->close();
        }
        $conn_check->close();
    } catch (Exception $e) {
        // Jika ada error dalam pengecekan, lanjutkan saja (tidak mengganggu fungsi lain)
        error_log("Error checking blacklist status: " . $e->getMessage());
    }
}

try {
    require_once 'cart_functions.php';
    require_once 'db_connection.php';
    echo "<!-- Debug: Files loaded successfully -->\n";
} catch (Exception $e) {
    echo "<!-- Debug Error: " . $e->getMessage() . " -->\n";
    die("Error loading required files: " . $e->getMessage());
}


// Handle cart actions
if (isset($_GET['action'])) {
    if (!isset($_SESSION['id_user'])) {
        echo "<script>
            if(confirm('Silahkan login terlebih dahulu')) {
                window.location.href = '/TUGAS_AKHIR_KESYA/login.php';
            }
        </script>";
        exit();
    }

    switch ($_GET['action']) {
        case 'remove':
            if (isset($_GET['id'])) {
                $size = isset($_GET['size']) ? $_GET['size'] : '';
                removeFromCart($_GET['id'], $size);
            }
            break;
        case 'clear':
            clearCart();
            break;
    }
    header("Location: index.php");
    exit();
}

if (!function_exists('getDBConnection')) {
    die("Database connection function not found!");
}

try {
    $conn = getDBConnection();
    echo "<!-- Debug: Database connected -->\n";
} catch (Exception $e) {
    echo "<!-- Debug DB Error: " . $e->getMessage() . " -->\n";
    die("Database connection failed: " . $e->getMessage());
}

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
                
                $stmtInsert->bind_param("isss", // INIIIIIIIIIIIIIIIIIII NAAAAAAAAAAAAAAAAAAAAAAAAAAA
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

function checkAndCreateRefundNotifications($conn, $userId) {
    $query = "SELECT 
                id_transaksi,
                total_harga,
                tanggal_transaksi
              FROM transaksi 
              WHERE id_user = ?
              AND status_validasi = 'refunded'
              AND NOT EXISTS (
                  SELECT 1 FROM notifications_penyewa np 
                  WHERE np.id_transaksi = transaksi.id_transaksi 
                  AND np.id_user = ?
                  AND np.type = 'refund_completed'
              )";
    
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param("ii", $userId, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notificationsCreated = 0;
        
        while ($row = $result->fetch_assoc()) {
            // Insert notifikasi refund completed
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read, created_at) 
                                  VALUES (?, ?, 'refund_completed', ?, ?, 'zmdi-check', 'success', 0, NOW())";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                $title = 'Refund Berhasil Diproses';
                $message = "Refund untuk transaksi #{$row['id_transaksi']} sebesar Rp " . 
                          number_format($row['total_harga'], 0, ',', '.') . 
                          " telah berhasil diproses. Dana akan segera dikembalikan ke rekening Anda.";
                
                $stmtInsert->bind_param("isss", 
                    $userId, 
                    $row['id_transaksi'], 
                    $title, 
                    $message
                );
                
                if ($stmtInsert->execute()) {
                    $notificationsCreated++;
                    error_log("Successfully created refund notification for transaction #{$row['id_transaksi']}");
                } else {
                    error_log("Failed to create refund notification: " . $stmtInsert->error);
                }
                $stmtInsert->close();
            }
        }
        $stmt->close();
        
        // Debug info
        if ($notificationsCreated > 0) {
            error_log("Created {$notificationsCreated} refund notifications for user {$userId}");
        } else {
            error_log("No new refund notifications created for user {$userId}");
        }
    } else {
        error_log("Error preparing refund notification query: " . $conn->error);
    }
}

function getPenyewaNotifications($conn, $userId) {
    // Debug info
    error_log("Getting notifications for user: {$userId}");
    
    checkAndCreateDueNotifications($conn, $userId);
    checkAndCreateOverdueNotifications($conn, $userId);
    checkAndCreateRefundNotifications($conn, $userId);
    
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
            
            $totalNotifications = 0;
            $unreadCount = 0;
            
            while ($row = $result->fetch_assoc()) {
                $totalNotifications++;
                if ($row['is_read'] == 0) {
                    $unreadCount++;
                }
                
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
                              ($row['type'] === 'order_approved' ? 'success' : 
                              ($row['type'] === 'refund_completed' ? 'success' : 'info'))),
                    'icon' => $row['type'] === 'costume_overdue_return' ? 'fa-exclamation-triangle' : 
                             ($row['type'] === 'costume_due_return' ? 'fa-clock-o' : 
                             ($row['type'] === 'order_approved' ? 'fa-check-circle' : 
                             ($row['type'] === 'refund_completed' ? 'fa-money' : 'fa-info-circle')))
                ];
            }
            $stmt->close();
            
            // Debug info
            error_log("Total notifications found: {$totalNotifications}, Unread: {$unreadCount}");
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

// Konfigurasi paging
$records_per_page = 12; // 9 data per halaman
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $records_per_page;

// Ambil filter kategori dari URL
$category_filter = isset($_GET['kategori']) ? $_GET['kategori'] : '';
$search_keyword = isset($_GET['search']) ? trim($_GET['search']) : '';

$where_condition = "f.status = 'published' AND (p.is_canceled IS NULL OR p.is_canceled = 0)";

// Buat kondisi WHERE berdasarkan kategori
if ($category_filter == 'adat-daerah') {
    $where_condition .= " AND f.kategori = 'Adat Daerah'";
} elseif ($category_filter == 'cosplay') {
    $where_condition .= " AND f.kategori = 'Cosplay'";
}

if ($search_keyword !== '') {
    $where_condition .= " AND (f.judul_post LIKE ? OR f.series LIKE ? OR f.karakter LIKE ? OR f.kategori LIKE ?)";
}

// Hitung total data berdasarkan filter
$count_query = "SELECT COUNT(*) as total 
                FROM form_katalog f
                LEFT JOIN published_kostum p ON f.id = p.id_kostum
                LEFT JOIN data_toko t ON f.id_user = t.id_user
                WHERE {$where_condition}";

if ($search_keyword !== '') {
    $search_param = '%' . $search_keyword . '%';
    $count_stmt = $conn->prepare($count_query);
    $count_stmt->bind_param("ssss", $search_param, $search_param, $search_param, $search_param);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
} else {
    $count_result = $conn->query($count_query);
}

$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Logika untuk menampilkan kostum berdasarkan ID (jika ada parameter id di URL)
if (isset($_GET['id'])) {
    $kostumId = $_GET['id'];
    $query = "SELECT f.id, f.judul_post, f.kategori, f.series, f.karakter, f.ukuran, f.gender, f.harga_sewa, f.jumlah_hari,
                 SUBSTRING_INDEX(f.foto_kostum, ',', 1) AS foto_kostum, t.name AS nama_toko
          FROM form_katalog f
          LEFT JOIN published_kostum p ON f.id = p.id_kostum
          LEFT JOIN data_toko t ON f.id_user = t.id_user
          WHERE f.id = ? AND f.status = 'published'
          AND (p.is_canceled IS NULL OR p.is_canceled = 0)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $kostumId);
    $stmt->execute();
    $result = $stmt->get_result();
    $kostum = $result->fetch_assoc();
}

// Logika untuk mengambil semua kostum yang sudah diunggah
$queryAll = "SELECT 
        f.id, 
        f.judul_post, 
        f.kategori, 
        f.series, 
        f.karakter, 
        f.ukuran, 
        f.gender, 
        f.harga_sewa, 
        f.jumlah_hari,
        f.id_user,
        f.stok, 
        SUBSTRING_INDEX(f.foto_kostum, ',', 1) AS foto_kostum,
        t.name AS nama_toko
        FROM form_katalog f
        LEFT JOIN published_kostum p ON f.id = p.id_kostum
        LEFT JOIN data_toko t ON f.id_user = t.id_user
        WHERE {$where_condition}
        ORDER BY p.published_at DESC
        LIMIT ?, ?";

$stmtAll = $conn->prepare($queryAll);
if ($stmtAll === false) {
    die("Error preparing query: " . $conn->error);
}

if ($search_keyword !== '') {
    $search_param = '%' . $search_keyword . '%';
    if (!$stmtAll->bind_param("ssssii", $search_param, $search_param, $search_param, $search_param, $offset, $records_per_page)) {
        die("Error binding parameters: " . $stmtAll->error);
    }
} else {
    if (!$stmtAll->bind_param("ii", $offset, $records_per_page)) {
        die("Error binding parameters: " . $stmtAll->error);
    }
}


if (!$stmtAll->execute()) {
    die("Error executing query: " . $stmtAll->error);
}

$resultAll = $stmtAll->get_result();
if (!$resultAll) {
    die("Error getting result: " . $conn->error);
}

function updateUrlWithKategori($kategori) {
    $params = $_GET;
    $params['kategori'] = $kategori;
    unset($params['page']); // Reset ke page 1 saat ganti filter
    
    // Tambahkan search parameter jika ada
    $search_keyword = isset($_GET['search']) ? trim($_GET['search']) : '';
    if ($search_keyword !== '') {
        $params['search'] = $search_keyword;
    }
    
    return '?' . http_build_query($params);
}

function removeKategoriParam() {
    $params = $_GET;
    unset($params['kategori']);
    unset($params['page']); // Reset ke page 1
    
    // Tambahkan search parameter jika ada
    $search_keyword = isset($_GET['search']) ? trim($_GET['search']) : '';
    if ($search_keyword !== '') {
        $params['search'] = $search_keyword;
    }
    
    return count($params) > 0 ? '?' . http_build_query($params) : 'index.php';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
	<title>Product</title>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">

	<!-- PWA Meta Tags -->
    <meta name="theme-color" content="#717fe0">
    <meta name="description" content="Aplikasi untuk menyewa kostum secara online">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Sewa Kostum">
    <meta name="msapplication-TileColor" content="#717fe0">
    <meta name="msapplication-tap-highlight" content="no">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="manifest.json">
    
    <!-- PWA Icons -->
    <link rel="icon" type="image/png" href="images/icons/favicon.png"/>
    <link rel="apple-touch-icon" href="images/icons/icon-192x192.png">
    <link rel="apple-touch-icon" sizes="152x152" href="images/icons/icon-152x152.png">
    <link rel="apple-touch-icon" sizes="180x180" href="images/icons/icon-192x192.png">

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

.notification-empty {
    padding: 40px 20px;
    text-align: center;
    color: #999;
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

.block2-txt {
    padding: 20px;
    flex-grow: 1;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}

.block2-name {
    font-size: 16px;
    font-weight: 600;
    color: #333;
    margin-bottom: 8px;
    line-height: 1.4;
    min-height: 44px;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.block2-price {
    font-size: 18px;
    font-weight: 700;
    color: #e74c3c;
    margin-bottom: 10px;
}

.toko-info {
    font-size: 14px;
    color: #666;
    margin-bottom: 15px;
    padding: 8px 12px;
    background: #f8f9fa;
    border-radius: 5px;
    border-left: 3px solid #007bff;
}

/* Enhanced Button */
.block2-btn {
    background: linear-gradient(45deg, #007bff, #0056b3) !important;
    color: white !important;
    padding: 12px 20px;
    border: none;
    border-radius: 5px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    transition: all 0.3s ease;
    cursor: pointer;
    text-align: center;
    text-decoration: none;
    display: inline-block;
}

.block2-btn:hover {
    background: linear-gradient(45deg, #0056b3, #004494) !important;
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(0, 123, 255, 0.3);
    color: white !important;
}

/* Responsive Fixes */
@media (min-width: 1200px) {
    .isotope-grid .col-lg-3 {
        flex: 0 0 25%;
        max-width: 25%;
    }
}

@media (min-width: 992px) and (max-width: 1199.98px) {
    .isotope-grid .col-lg-3 {
        flex: 0 0 33.333333%;
        max-width: 33.333333%;
    }
}

@media (max-width: 991.98px) {
    .isotope-grid .col-lg-3 {
        flex: 0 0 50% !important;
        max-width: 50% !important;
    }
}

@media (max-width: 767.98px) {
    .isotope-grid .col-lg-3 {
        flex: 0 0 100% !important;
        max-width: 100% !important;
    }
}

.isotope-grid [class*="col-"] {
    padding-left: 20px !important;
    padding-right: 20px !important;
}

.isotope-grid .col-lg-3,
.isotope-grid .col-md-4, 
.isotope-grid .col-sm-6,
.isotope-grid .isotope-item {
    padding-left: 20px !important;
    padding-right: 20px !important;
}

/* Override Bootstrap dengan force specificity */
.bg0 .container .row.isotope-grid [class*="col-"] {
    padding-left: 20px !important;
    padding-right: 20px !important;
}

/* Target langsung class HTML yang ada */
.isotope-grid .col-sm-6.col-md-4.col-lg-3.p-b-35.isotope-item {
    padding-left: 20px !important;
    padding-right: 20px !important;
}

/* Tingkatkan height gambar */
.block2-pic {
    height: 300px !important;
    overflow: hidden !important;
}

.block2-pic img {
    width: 100% !important;
    height: 100% !important;
    object-fit: cover !important;
}

.flex-w.flex-sb-m.p-b-52 {
    justify-content: center !important;
}

.filter-tope-group {
    justify-content: center !important;
}

.js-show-modal-search {
    margin-right: 25px !important; /* Tambah jarak dari 15px ke 25px */
}

/* Khusus untuk desktop search icon */
.icon-header-item.js-show-modal-search.p-l-22 {
    margin-right: 30px !important; /* Tambah jarak dari 20px ke 30px */
}

.search-dropdown {
    position: absolute;
    top: 100%;
    right: 0;
    min-width: 350px;
    max-width: 400px;
    background: white;
    border: 1px solid #e6e6e6;
    box-shadow: 0 8px 25px rgba(0,0,0,0.15);
    z-index: 1000;
    margin-top: 8px;
    border-radius: 8px;
    overflow: hidden;
    opacity: 0;
    visibility: hidden;
    transform: translateY(-10px);
    transition: all 0.3s ease;
}

.search-dropdown.show {
    opacity: 1;
    visibility: visible;
    transform: translateY(0);
}

.search-dropdown-header {
    padding: 15px 20px;
    background: linear-gradient(45deg, #007bff, #0056b3);
    color: white;
    font-weight: 600;
    font-size: 14px;
    display: flex;
    align-items: center;
}

.search-dropdown-header i {
    margin-right: 8px;
    font-size: 16px;
}

.search-form-container {
    padding: 20px;
}

.search-form {
    display: flex;
    align-items: center;
    background: #f8f9fa;
    border: 2px solid #e9ecef;
    border-radius: 20px;
    padding: 6px 15px;
    transition: all 0.3s ease;
}

.search-form:focus-within {
    border-color: #007bff;
    box-shadow: 0 0 0 3px rgba(0, 123, 255, 0.1);
    background: white;
}

.search-form input {
    flex: 1;
    border: none;
    background: transparent;
    font-size: 14px;
    color: #495057;
    outline: none;
    padding: 8px 0;
}

.search-form input::placeholder {
    color: #6c757d;
    font-style: italic;
}

.search-form button {
    background: #007bff;
    border: none;
    color: white;
    padding: 8px 12px;
    border-radius: 15px;
    cursor: pointer;
    transition: all 0.3s ease;
    margin-left: 8px;
}

.search-form button:hover {
    background: #0056b3;
    transform: scale(1.05);
}

.search-tips {
    margin-top: 12px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 6px;
    font-size: 12px;
    color: #6c757d;
    text-align: center;
    border-left: 3px solid #007bff;
}

.search-dropdown-arrow {
    position: absolute;
    top: -8px;
    right: 20px;
    width: 0;
    height: 0;
    border-left: 8px solid transparent;
    border-right: 8px solid transparent;
    border-bottom: 8px solid #e6e6e6;
}

.search-dropdown-arrow::after {
    content: '';
    position: absolute;
    top: 1px;
    left: -7px;
    width: 0;
    height: 0;
    border-left: 7px solid transparent;
    border-right: 7px solid transparent;
    border-bottom: 7px solid white;
}

/* Responsive untuk mobile */
@media (max-width: 768px) {
    .search-dropdown {
        min-width: 300px;
        right: -10px;
    }
    
    .search-form-container {
        padding: 15px;
    }
}

/* Icon search styling */
.js-show-search-dropdown {
    position: relative;
    cursor: pointer;
    margin-right: 25px !important; /* Tambahkan margin khusus untuk dropdown search */
}

.js-show-search-dropdown:hover {
    color: #007bff !important;
}

/* Pastikan spacing yang baik antara search dan notification */
.js-show-search-dropdown + .icon-header-noti,
.js-show-search-dropdown + .icon-header-item {
    margin-left: 10px !important;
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
							<li>
								<a href="index.php">Home</a>
								<ul class="sub-menu">
									<li><a href="profile_toko.php">Homepage 1</a></li>
									<li><a href="home-02.html">Homepage 2</a></li>
									<li><a href="home-03.html">Homepage 3</a></li>
								</ul>
							</li>

							<!-- <li class="active-menu">
								<a href="product.html">Shop</a>
							</li> -->

							<li>
								<a href="transaksi.php">Transaksi</a>
							</li>

							<li>
								<a href="shoping-cart.php">Keranjang</a>
							</li>

							<!-- <li>
								<a href="about.html">About</a>
							</li>

							<li>
								<a href="contact.html">Contact</a>
							</li>  -->
						</ul>
					</div>	

					<!-- Icon header -->
					 
					<div class="wrap-icon-header flex-w flex-r-m">
						<div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-search-dropdown">
                            <i class="zmdi zmdi-search"></i>
                            
                            <!-- Search Dropdown -->
                            <div class="search-dropdown">
                                <div class="search-dropdown-arrow"></div>
                                <div class="search-dropdown-header">
                                    <i class="zmdi zmdi-search"></i>
                                    Cari Kostum
                                </div>
                                <div class="search-form-container">
                                    <form class="search-form" method="GET" action="index.php">
                                        <input type="text" name="search" placeholder="Nama kostum, karakter, atau series..." 
                                            value="<?php echo htmlspecialchars($search_keyword); ?>" autocomplete="off">
                                        <button type="submit">
                                            <i class="zmdi zmdi-search"></i>
                                        </button>
                                        <?php if ($category_filter): ?>
                                            <input type="hidden" name="kategori" value="<?php echo htmlspecialchars($category_filter); ?>">
                                        <?php endif; ?>
                                    </form>
                                    <div class="search-tips">
                                        💡 Ketik dan tekan Enter untuk mencari kostum
                                    </div>
                                </div>
                            </div>
                        </div>
                            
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

		<!-- Header Mobile -->
		<div class="wrap-header-mobile">
			<!-- Logo moblie -->		
			<div class="logo-mobile">
				<a href="index.html"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
			</div>

			<!-- Icon header -->
			<div class="wrap-icon-header flex-w flex-r-m m-r-15">
				
				<div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 js-show-search-dropdown">
                    <i class="zmdi zmdi-search"></i>
                    
                    <!-- Search Dropdown untuk mobile -->
                    <div class="search-dropdown">
                        <div class="search-dropdown-arrow"></div>
                        <div class="search-dropdown-header">
                            <i class="zmdi zmdi-search"></i>
                            Cari Kostum
                        </div>
                        <div class="search-form-container">
                            <form class="search-form" method="GET" action="index.php">
                                <input type="text" name="search" placeholder="Nama kostum, karakter, atau series..." 
                                    value="<?php echo htmlspecialchars($search_keyword); ?>" autocomplete="off">
                                <button type="submit">
                                    <i class="zmdi zmdi-search"></i>
                                </button>
                                <?php if ($category_filter): ?>
                                    <input type="hidden" name="kategori" value="<?php echo htmlspecialchars($category_filter); ?>">
                                <?php endif; ?>
                            </form>
                            <div class="search-tips">
                                💡 Ketik dan tekan Enter untuk mencari
                            </div>
                        </div>
                    </div>
                </div>

				<!-- Mobile Notification -->
                <!-- Mobile Notification -->
                <?php if ($unreadPenyewaCount > 0): ?>
                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile" 
                    data-notify="<?php echo $displayText; ?>">
                <?php else: ?>
                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile">
                <?php endif; ?>
					<i class="zmdi zmdi-notifications"></i>
				</div>

				<div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" data-notify="2">
					<i class="zmdi zmdi-shopping-cart"></i>
				</div>

				<a href="#" class="dis-block icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti" data-notify="0">
					<i class="zmdi zmdi-favorite-outline"></i>
				</a>

				<div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="display: flex; align-items: center;">
					<?php if (isset($_SESSION['id_user'])): ?>
						<span class="stext-107 cl6 p-r-5" style="font-size: 14px;">
							Saldo:
						</span>
						<span class="stext-106 cl3" style="font-weight: 600;">
							Rp 300.000
						</span>
					<?php else: ?>
						<a href="login.php" class="stext-106 cl3" style="font-weight: 600;">
							Login
						</a>
					<?php endif; ?>
				</div>
			</div>

		
		</div>

		
	</header>

		<!-- Cart -->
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

			<div class="wrap-header-notification js-panel-notification">
				<div class="s-full js-hide-notification"></div>
				
				<div class="header-notification flex-col-l p-l-25 p-r-25">
					<div class="header-notification-title flex-w flex-sb-m p-b-8">
						<span class="mtext-103 cl2">
							Notifikasi (<?php echo $displayText; ?>)
						</span>
						<div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-notification">
							<i class="zmdi zmdi-close"></i>
						</div>
					</div>
					
					<div class="header-notification-content flex-w js-pscroll">
						<?php if (empty($penyewaNotifications) || $penyewaNotifications[0]['id'] === 'no_notifications'): ?>
							<div class="notification-empty">
								<i class="zmdi zmdi-notifications-none" style="font-size: 48px; color: #ddd; margin-bottom: 10px;"></i>
								<p>Belum ada notifikasi</p>
							</div>
						<?php else: ?>
							<?php foreach($penyewaNotifications as $notification): ?>
							<div class="notification-item <?php echo $notification['unread'] ? 'unread' : ''; ?>" 
								data-id="<?php echo $notification['id']; ?>"
								data-type="<?php echo $notification['type']; ?>"
								data-transaksi="<?php echo $notification['id_transaksi']; ?>"
								data-pesanan="<?php echo $notification['id_pesanan']; ?>">
								<div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
								<div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
								<div class="notification-time"><?php echo htmlspecialchars($notification['time']); ?></div>
							</div>
							<?php endforeach; ?>
						<?php endif; ?>
						
						<div class="notification-footer">
							<a href="transaksi.php" class="view-all-notifications">Lihat Semua Transaksi</a>
						</div>
					</div>
				</div>
			</div>
		</div>
	</div>

	
	<!-- Product -->
	<div class="bg0 m-t-23 p-b-140" style="margin-top : 10px;">
		<div class="container">
			<div class="flex-w flex-sb-m p-b-52">
				<div class="flex-w flex-l-m filter-tope-group m-tb-10">
                    <?php
                    $current_filter = isset($_GET['kategori']) ? $_GET['kategori'] : '';
                    ?>
                    
                    <button class="stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5 <?php echo ($current_filter == '') ? 'how-active1' : ''; ?>" 
                            data-filter="*" 
                            onclick="window.location.href='<?php echo removeKategoriParam(); ?>'">
                        All Products
                    </button>

                    <button class="stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5 <?php echo ($current_filter == 'adat-daerah') ? 'how-active1' : ''; ?>" 
                            data-filter=".adat-daerah" 
                            onclick="window.location.href='<?php echo updateUrlWithKategori('adat-daerah'); ?>'">
                        Adat Daerah
                    </button>

                    <button class="stext-106 cl6 hov1 bor3 trans-04 m-r-32 m-tb-5 <?php echo ($current_filter == 'cosplay') ? 'how-active1' : ''; ?>" 
                            data-filter=".cosplay" 
                            onclick="window.location.href='<?php echo updateUrlWithKategori('cosplay'); ?>'">
                        Cosplay
                    </button>
                </div>
				
				<!-- Search product -->
				<div class="dis-none panel-search w-full p-t-10 p-b-15">
					<div class="bor8 dis-flex p-l-15">
						<button class="size-113 flex-c-m fs-16 cl2 hov-cl1 trans-04">
							<i class="zmdi zmdi-search"></i>
						</button>

						<input class="mtext-107 cl2 size-114 plh2 p-r-15" type="text" name="search-product" placeholder="Search">
					</div>	
				</div>
                
                <?php if ($search_keyword !== ''): ?>
                    <div class="w-full text-center p-b-52">
                        <h4 class="mtext-112 cl2 p-b-15">
                            Hasil pencarian untuk: "<strong><?php echo htmlspecialchars($search_keyword); ?></strong>" 
                            (<?php echo $total_records; ?> kostum ditemukan)
                        </h4>
                        <a href="index.php<?php echo $category_filter ? '?kategori=' . $category_filter : ''; ?>" 
                        class="stext-106 cl6 hov1 bor3 trans-04 p-lr-15 p-tb-8">
                            Hapus pencarian
                        </a>
                    </div>
                <?php endif; ?>

				<!-- Filter -->
				<div class="dis-none panel-filter w-full p-t-10">
					<div class="wrap-filter flex-w bg6 w-full p-lr-40 p-t-27 p-lr-15-sm">
						<div class="filter-col1 p-r-15 p-b-27">
							<div class="mtext-102 cl2 p-b-15">
								Sort By
							</div>

							<ul>
								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										Default
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										Popularity
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										Average rating
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04 filter-link-active">
										Newness
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										Price: Low to High
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										Price: High to Low
									</a>
								</li>
							</ul>
						</div>

						<div class="filter-col2 p-r-15 p-b-27">
							<div class="mtext-102 cl2 p-b-15">
								Price
							</div>

							<ul>
								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04 filter-link-active">
										All
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										$0.00 - $50.00
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										$50.00 - $100.00
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										$100.00 - $150.00
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										$150.00 - $200.00
									</a>
								</li>

								<li class="p-b-6">
									<a href="#" class="filter-link stext-106 trans-04">
										$200.00+
									</a>
								</li>
							</ul>
						</div>

						<div class="filter-col3 p-r-15 p-b-27">
							<div class="mtext-102 cl2 p-b-15">
								Color
							</div>

							<ul>
								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #222;">
										<i class="zmdi zmdi-circle"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04">
										Black
									</a>
								</li>

								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #4272d7;">
										<i class="zmdi zmdi-circle"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04 filter-link-active">
										Blue
									</a>
								</li>

								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #b3b3b3;">
										<i class="zmdi zmdi-circle"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04">
										Grey
									</a>
								</li>

								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #00ad5f;">
										<i class="zmdi zmdi-circle"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04">
										Green
									</a>
								</li>

								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #fa4251;">
										<i class="zmdi zmdi-circle"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04">
										Red
									</a>
								</li>

								<li class="p-b-6">
									<span class="fs-15 lh-12 m-r-6" style="color: #aaa;">
										<i class="zmdi zmdi-circle-o"></i>
									</span>

									<a href="#" class="filter-link stext-106 trans-04">
										White
									</a>
								</li>
							</ul>
						</div>

						<div class="filter-col4 p-b-27">
							<div class="mtext-102 cl2 p-b-15">
								Tags
							</div>

							<div class="flex-w p-t-4 m-r--5">
								<a href="#" class="flex-c-m stext-107 cl6 size-301 bor7 p-lr-15 hov-tag1 trans-04 m-r-5 m-b-5">
									Fashion
								</a>

								<a href="#" class="flex-c-m stext-107 cl6 size-301 bor7 p-lr-15 hov-tag1 trans-04 m-r-5 m-b-5">
									Lifestyle
								</a>

								<a href="#" class="flex-c-m stext-107 cl6 size-301 bor7 p-lr-15 hov-tag1 trans-04 m-r-5 m-b-5">
									Denim
								</a>

								<a href="#" class="flex-c-m stext-107 cl6 size-301 bor7 p-lr-15 hov-tag1 trans-04 m-r-5 m-b-5">
									Streetstyle
								</a>

								<a href="#" class="flex-c-m stext-107 cl6 size-301 bor7 p-lr-15 hov-tag1 trans-04 m-r-5 m-b-5">
									Crafts
								</a>
							</div>
						</div>
					</div>
				</div>
			</div>
		
		<div class="row isotope-grid" style="margin-top : -30px;">
			<?php if (isset($kostum)): ?>
			<?php 
			$staticCategoryClass = '';
			if (isset($kostum) && $kostum['kategori'] == 'Adat Daerah') {
				$staticCategoryClass = 'adat-daerah';
			} elseif (isset($kostum) && $kostum['kategori'] == 'Cosplay') {
				$staticCategoryClass = 'cosplay';
			}
			?>
			<div class="col-sm-6 col-md-4 col-lg-3 p-b-35 isotope-item <?php echo $staticCategoryClass; ?>">
				<!-- Block2 -->
				<div class="block2">
					<div class="block2-pic hov-img0" style="width: 100%; height: 300px; overflow: hidden;">
					<img src="../bibong/foto_kostum/<?php echo htmlspecialchars($kostum['foto_kostum']); ?>" class="kostum-image" 
						onerror="this.onerror=null; this.src='../bibong/foto_kostum/default.jpg';" 
						alt="IMG-PRODUCT">
					</div>

					<div class="block2-txt flex-w flex-t p-t-14">
						<div class="block2-txt-child1 flex-col-l ">
							<a href="product-detail.php?id=<?php echo $kostum['id']; ?>" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
								<?php echo htmlspecialchars($kostum['judul_post']); ?>
							</a>

							<span class="stext-105 cl3">
                            Rp <?php echo number_format($kostum['harga_sewa'], 0, ',', '.'); ?> / <?php echo $kostum['jumlah_hari']; ?> hari
                            </span>

								<!-- Nama Toko -->
								<div class="flex-w align-items-center mt-2">
								<span class="stext-107 cl6" style="font-size: 12px;">
									<i class="zmdi zmdi-store mr-1"></i>
									<?php echo htmlspecialchars($kostum['nama_toko']); ?>
								</span>
							</div>
						</div>

						<div class="block2-txt-child2 flex-r p-t-3">
							<a href="#" class="btn-addwish-b2 dis-block pos-relative js-addwish-b2">
								<img class="icon-heart1 dis-block trans-04" src="images/icons/icon-heart-01.png" alt="ICON">
								<img class="icon-heart2 dis-block trans-04 ab-t-l" src="images/icons/icon-heart-02.png" alt="ICON">
							</a>
						</div>
					</div>
				</div>
			</div>
			<?php endif; ?>

			
		<?php while ($row = $resultAll->fetch_assoc()): 
			// Tentukan class berdasarkan kategori
			$categoryClass = '';
			if ($row['kategori'] == 'Adat Daerah') {
				$categoryClass = 'adat-daerah';
			} elseif ($row['kategori'] == 'Cosplay') {
				$categoryClass = 'cosplay';
			}
		?>
        <!-- Tampilkan semua kostum yang sudah diunggah -->
        <div class="col-sm-6 col-md-4 col-lg-3 p-b-35 isotope-item <?php echo $categoryClass; ?>">
            <div class="block2">
                <div class="block2-pic hov-img0">
                    <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($row['foto_kostum']); ?>"  class="kostum-image"
                         onerror="this.onerror=null; this.src='../bibong/foto_kostum/default.jpg';" 
                         alt="IMG-PRODUCT">
                </div>
                <div class="block2-txt flex-w flex-t p-t-14">
                    <div class="block2-txt-child1 flex-col-l ">
						<a href="product-detail.php?id=<?php echo $row['id']; ?>" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
							<?php echo htmlspecialchars($row['judul_post']); ?>
						</a>
						<span class="stext-105 cl3">
                            Rp <?php echo number_format($row['harga_sewa'], 0, ',', '.'); ?> / <?php echo $row['jumlah_hari']; ?> hari
						</span>
						<div class="flex-w align-items-center" style="margin-top: 5px;">
							<span class="stext-107 cl6" style="font-size: 12px;">
								<i class="zmdi zmdi-store" style="margin-right: 5px;"></i>
								<?php echo htmlspecialchars($row['nama_toko']); ?>
							</span>
						</div>
						<div class="flex-w align-items-center mt-1">
							<span class="stext-107 cl6" style="font-size: 12px;">
								<i class="zmdi zmdi-check" style="margin-right: 5px;"></i>
								<?php if ($row['stok'] > 0): ?>
									Stok: <?php echo $row['stok']; ?>
								<?php else: ?>
									<span style="color: red; font-style: italic;">Stok Habis</span>
        						<?php endif; ?>
							</span>
						</div>
                    </div>
                </div>
            </div>
        </div>
    <?php endwhile; ?>

				
			</div>

			<!-- Paging Navigation -->
			<div class="flex-c-m flex-w w-full p-t-45">
                <nav aria-label="Page navigation">
                    <ul class="pagination justify-content-center">
                        <?php 
                        // Buat base URL dengan parameter yang ada
                        $base_params = $_GET;
                        unset($base_params['page']); // Hapus parameter page yang lama
                        
                        $base_url = count($base_params) > 0 ? '?' . http_build_query($base_params) . '&' : '?';
                        ?>

                        <?php if ($page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>" aria-label="Previous">
                                    <span aria-hidden="true">&laquo;</span>
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <?php 
                        // Tampilkan maksimal 5 nomor halaman
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        if ($start_page > 1): ?>
                            <li class="page-item">
                                <a class="page-link" href="<?php echo $base_url; ?>page=1">1</a>
                            </li>
                            <?php if ($start_page > 2): ?>
                                <li class="page-item disabled">
                                    <span class="page-link">...</span>
                                </li>
                            <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                            <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                <a class="page-link" href="<?php echo $base_url; ?>page=<?php echo $i; ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>

                        <?php if ($end_page < $total_pages): ?>
                            <?php if ($end_page < $total_pages - 1): ?>
                                <li class="page-item disabled">
                                    <span class="page-link">...</span>
                                </li>
                            <?php endif; ?>
                            <li class="page-item">
                                <a class="page-link" href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>"><?php echo $total_pages; ?></a>
                            </li>
                        <?php endif; ?>

                        <?php if ($page < $total_pages): ?>
                            <li class="page-item">
                                <a class="page-link" href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>" aria-label="Next">
                                    <span aria-hidden="true">&raquo;</span>
                                </a>
                            </li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>

			<!-- Info paging -->
			<div class="text-center text-muted mb-3" style = "margin-top : 10px;">
				Menampilkan <?php echo min($records_per_page, $resultAll->num_rows); ?> dari <?php echo $total_records; ?> data
			</div>

		</div>
	</div>

	<!-- Modal Quick View -->
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="productModalTitle">Product Detail</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <div class="row">
                    <div class="col-md-6">
                        <img id="modalProductImage" src="" class="img-fluid" alt="Product Image">
                    </div>
                    <div class="col-md-6">
                        <h3 id="modalProductName"></h3>
                        <h4 class="price" id="modalProductPrice"></h4>
                        <p id="modalProductDescription"></p>
                        
                        <!-- Form untuk memilih jumlah -->
                        <form id="addToCartForm">
                            <input type="hidden" id="productId" name="productId">
                            <div class="form-group">
                                <label for="quantity">Jumlah:</label>
                                <input type="number" class="form-control" id="quantity" name="quantity" min="1" value="1" max="1">
                                <small id="stockInfo" class="form-text text-muted">Stok tersedia: <span id="availableStock">1</span></small>
                            </div>
                            <button type="submit" class="btn btn-primary">Add to Cart</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>


		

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

	<!-- Modal Login -->
<div class="modal fade" id="loginModal" tabindex="-1" role="dialog" aria-labelledby="loginModalLabel" aria-hidden="true">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="loginModalLabel">Login Required</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
            <div class="modal-body">
                <p>Silahkan login terlebih dahulu untuk menambahkan produk ke keranjang.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-dismiss="modal">Batal</button>
                <a href="login.php" class="btn btn-primary">Login</a>
            </div>
        </div>
    </div>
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
$(document).ready(function() {
    // Show search dropdown
    $('.js-show-search-dropdown').click(function(e) {
        e.preventDefault();
        e.stopPropagation();
        
        // Tutup dropdown lain jika terbuka
        $('.notification-dropdown').removeClass('show').css('display', 'none');
        $('.profile-dropdown').addClass('dis-none').css('display', 'none');
        
        // Toggle search dropdown
        const dropdown = $(this).find('.search-dropdown');
        if (dropdown.hasClass('show')) {
            dropdown.removeClass('show');
        } else {
            // Tutup semua search dropdown lain
            $('.search-dropdown').removeClass('show');
            // Buka yang diklik
            dropdown.addClass('show');
            
            // Focus pada input search setelah dropdown terbuka
            setTimeout(function() {
                dropdown.find('input[name="search"]').focus();
            }, 100);
        }
    });

    // Close dropdown when clicking outside
    $(document).click(function(e) {
        if (!$(e.target).closest('.js-show-search-dropdown').length) {
            $('.search-dropdown').removeClass('show');
        }
    });

    // Prevent dropdown close when clicking inside
    $('.search-dropdown').click(function(e) {
        e.stopPropagation();
    });

    // Close dropdown with ESC key
    $(document).keydown(function(e) {
        if (e.keyCode === 27) {
            $('.search-dropdown').removeClass('show');
        }
    });

    // Handle form submission
    $('.search-form').submit(function(e) {
        const searchValue = $(this).find('input[name="search"]').val().trim();
        if (searchValue === '') {
            e.preventDefault();
            $(this).find('input[name="search"]').focus();
            return false;
        }
        // Form akan submit normal jika ada value
    });

    // Real-time search hint (optional)
    $('.search-form input[name="search"]').on('keyup', function() {
        const value = $(this).val();
        if (value.length > 0) {
            $(this).closest('.search-form-container').find('.search-tips').html('🔍 Tekan Enter untuk mencari: "<strong>' + value + '</strong>"');
        } else {
            $(this).closest('.search-form-container').find('.search-tips').html('💡 Ketik dan tekan Enter untuk mencari kostum');
        }
    });
});

// Handle cart actions
$(document).ready(function(){
	<?php if (isset($_SESSION['id_user'])): ?>
    $('.icon-header-noti.js-show-cart').attr('data-notify', <?php echo getCartCount(); ?>);
    <?php endif; ?>
    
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
// Profile dropdown toggle - versi yang benar
$(document).on('click', '.js-show-profile-dropdown', function(e) {
    e.preventDefault();
    e.stopPropagation();

	// Tutup notification dropdown jika terbuka
    $('.notification-dropdown').addClass('dis-none');
    $('.notification-dropdown').css('display', 'none');
    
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

// Notification dropdown toggle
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

// Mobile notification toggle
$(document).on('click', '.js-show-notification-mobile', function(e) {
    e.preventDefault();
    $('.js-panel-notification').addClass('show-header-notification');
});

$(document).on('click', '.js-hide-notification', function(e) {
    $('.js-panel-notification').removeClass('show-header-notification');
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

// Handle notification item click
$(document).on('click', '.notification-item', function(e) { 
    e.preventDefault();
    e.stopPropagation();

    const notifId = $(this).data('id');
    const notifType = $(this).data('type');
    const transaksiId = $(this).data('transaksi');
    const pesananId = $(this).data('pesanan');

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
    } else if (notifType === 'transaction_rejected') {
        // Handler rejection yang sudah ada...
        setTimeout(function() {
            swal("Transaksi Ditolak", 
                 "Salah satu transaksi Anda telah ditolak. Silahkan cek halaman transaksi untuk detail lengkap.", 
                 "error", {
                button: "Lihat Transaksi",
            }).then(function() {
                window.location.href = 'transaksi.php';
            });
        }, 200);
    } else if (notifType === 'order_approved' && transaksiId) {
        // Handler approval yang sudah ada...
        setTimeout(() => {
            swal("Pesanan Disetujui", 
                 "Pesanan Anda telah disetujui! Silahkan cek halaman transaksi untuk detail selanjutnya.", 
                 "success", {
                button: "Lihat Transaksi",
            }).then(function() {
                window.location.href = 'transaksi.php';
            });
        }, 200);
    } else {
        // Default: redirect ke halaman transaksi untuk notifikasi lainnya
        setTimeout(function() {
            window.location.href = 'transaksi.php';
        }, 200);
    }
});

// Function untuk mark notification as read
function handleNotificationClick(type, notifId, idTransaksi) {
    console.log('Notification clicked:', type, notifId, idTransaksi);
    
    // Mark notification as read jika belum dibaca
    if (notifId > 0) {
        markNotificationAsRead(notifId);
    }
    
    // Redirect berdasarkan type atau jika ada id_transaksi
    if (idTransaksi) {
        // Redirect ke halaman transaksi penyewa
        window.location.href = 'transaksi.php';
    } else {
        // Handle type lainnya jika diperlukan
        switch(type) {
            case 'success':
                showToast('Mengarahkan ke halaman transaksi...', 'success');
                setTimeout(() => {
                    window.location.href = 'transaksi.php';
                }, 1000);
                break;
			case 'costume_due_return':
				// Handle klik notifikasi jatuh tempo pengembalian
				showNotificationToast('Mengarahkan ke halaman transaksi untuk konfirmasi pengembalian...');
				setTimeout(() => {
					window.location.href = 'transaksi.php?highlight=due_return';
				}, 1000);
				break;
            case 'refund_completed':
                setTimeout(function() {
                    swal("Refund Berhasil!", 
                        "Refund untuk transaksi Anda telah berhasil diproses. Dana akan segera dikembalikan ke rekening Anda.", 
                        "success", {
                        button: "Lihat Transaksi",
                    }).then(function() {
                        window.location.href = 'transaksi.php';
                    });
                }, 200);
                break;
            default:
                console.log('Unknown notification type:', type);
        }
    }
    
    // Close dropdown
    document.getElementById('notificationDropdown').classList.remove('show');
}

// Update function markNotificationAsRead sesuai dengan struktur file yang sudah ada:
function markNotificationAsRead(notifId) {
    fetch('mark_notification_read.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify({
            notif_id: notifId  // Sesuai dengan yang ada di mark_notification_read.php
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Update UI - remove unread class
            const notifElement = document.querySelector(`[onclick*="${notifId}"]`);
            if (notifElement) {
                notifElement.classList.remove('unread');
            }
            
            // Update badge count dengan nilai dari response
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
        unreadCount = document.querySelectorAll('.notification-item.unread').length;
    }
    
    const badge = document.getElementById('notificationBadge');
    
    if (badge) {
        if (unreadCount > 0) {
            badge.textContent = unreadCount;
            badge.style.display = 'block';
        } else {
            badge.style.display = 'none';
        }
    }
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
            if (data.success && data.notifications_added > 0) {
                // Refresh notifikasi jika ada yang baru
                location.reload();
            }
        })
        .catch(error => {
            console.error('Error checking due costumes:', error);
        });
}, 5 * 60 * 1000); // 5 menit

// Handle view all notifications
$(document).on('click', '.view-all-notifications', function(e) {
    e.preventDefault();
    redirectToTransaction();
});

$(document).ready(function() {
    // Set active filter berdasarkan parameter URL
    var urlParams = new URLSearchParams(window.location.search);
    var kategori = urlParams.get('kategori');
    var search = urlParams.get('search');
    
    // Update active button state
    if (kategori === 'adat-daerah') {
        $('button[data-filter=".adat-daerah"]').addClass('how-active1');
        $('button[data-filter="*"]').removeClass('how-active1');
    } else if (kategori === 'cosplay') {
        $('button[data-filter=".cosplay"]').addClass('how-active1');
        $('button[data-filter="*"]').removeClass('how-active1');
    } else {
        $('button[data-filter="*"]').addClass('how-active1');
    }
    
    // Nonaktifkan click handler Isotope yang lama
    $('.filter-tope-group').off('click', 'button');
    
    // Filter items sudah dihandle oleh onclick di button
    // Isotope hanya untuk efek visual
    var $grid = $('.isotope-grid').isotope({
        itemSelector: '.isotope-item',
        layoutMode: 'fitRows'
    });
    
    // Apply filter visual berdasarkan URL parameter
    setTimeout(function() {
        if (kategori === 'adat-daerah') {
            $grid.isotope({ filter: '.adat-daerah' });
        } else if (kategori === 'cosplay') {
            $grid.isotope({ filter: '.cosplay' });
        } else {
            $grid.isotope({ filter: '*' });
        }
    }, 100);
});

</script>
<script>
$(document).ready(function() {
    // Handle Quick View button click
    $('.js-show-modal1').on('click', function(e) {
        e.preventDefault();
        
        // Get product data from attributes
        const productId = $(this).data('id');
        const maxStock = $(this).data('stok');
        
        // Set modal values
        $('#productId').val(productId);
        $('#quantity').attr('max', maxStock);
        $('#availableStock').text(maxStock);
        
        // Show modal
        $('#productModal').modal('show');
    });
    
    // Handle form submission
    $('#addToCartForm').on('submit', function(e) {
        e.preventDefault();
        
        const productId = $('#productId').val();
        const quantity = $('#quantity').val();
        const maxStock = parseInt($('#quantity').attr('max'));
        
        // Validate quantity
        if (quantity < 1 || quantity > maxStock) {
            alert('Jumlah yang diminta melebihi stok yang tersedia');
            return;
        }
        
        // Add to cart logic here
        alert('Produk berhasil ditambahkan ke keranjang');
        $('#productModal').modal('hide');
    });
    
    // Validate quantity input
    $('#quantity').on('change', function() {
        const value = parseInt($(this).val());
        const max = parseInt($(this).attr('max'));
        
        if (value < 1) {
            $(this).val(1);
        } else if (value > max) {
            $(this).val(max);
            alert('Jumlah tidak boleh melebihi stok yang tersedia');
        }
    });
});
</script>
<script>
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
</script>

<script>
	if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('./service-worker.js')
            .then(registration => {
                console.log('Service Worker registered with scope:', registration.scope);
                
                // Check for updates
                registration.addEventListener('updatefound', () => {
                    const newWorker = registration.installing;
                    newWorker.addEventListener('statechange', () => {
                        if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                            showUpdateAvailable();
                        }
                    });
                });
            })
            .catch(error => {
                console.log('Service Worker registration failed:', error);
            });
        });
    }
    
    // PWA Install Prompt
    let deferredPrompt;
    const installBtn = document.getElementById('installBtn');
    
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e;
        installBtn.style.display = 'block';
    });
    
    installBtn.addEventListener('click', async () => {
        if (deferredPrompt) {
            deferredPrompt.prompt();
            const { outcome } = await deferredPrompt.userChoice;
            console.log(`User response to the install prompt: ${outcome}`);
            deferredPrompt = null;
            installBtn.style.display = 'none';
        }
    });
    
    window.addEventListener('appinstalled', () => {
        console.log('PWA was installed');
        installBtn.style.display = 'none';
        showToast('Aplikasi berhasil diinstall!', 'success');
    });
    
    // Show update notification
    function showUpdateAvailable() {
        const updateNotification = document.createElement('div');
        updateNotification.innerHTML = `
            <div style="position: fixed; top: 20px; right: 20px; background: #007bff; color: white; padding: 15px 20px; border-radius: 8px; z-index: 9999; box-shadow: 0 4px 12px rgba(0,0,0,0.3);">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <span>🔄 Update tersedia!</span>
                    <button onclick="updateApp()" style="background: rgba(255,255,255,0.2); border: none; color: white; padding: 5px 10px; border-radius: 4px; cursor: pointer;">
                        Update
                    </button>
                    <button onclick="this.parentElement.parentElement.remove()" style="background: none; border: none; color: white; cursor: pointer;">
                        ×
                    </button>
                </div>
            </div>
        `;
        document.body.appendChild(updateNotification);
    }
    
    function updateApp() {
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistration().then(registration => {
                if (registration && registration.waiting) {
                    registration.waiting.postMessage({ action: 'skipWaiting' });
                    window.location.reload();
                }
            });
        }
    }
    
    function showToast(message, type) {
        const toast = document.createElement('div');
        toast.innerHTML = `
            <div style="position: fixed; top: 20px; right: 20px; background: ${type === 'success' ? '#28a745' : '#dc3545'}; color: white; padding: 15px 20px; border-radius: 8px; z-index: 9999;">
                ${message}
            </div>
        `;
        document.body.appendChild(toast);
        setTimeout(() => toast.remove(), 3000);
    }
</script>

	<script src="js/main.js"></script>

</body>
</html>
