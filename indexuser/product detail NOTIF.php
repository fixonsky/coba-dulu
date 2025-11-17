<?php
echo "<!-- DEBUG: Start of product-detail.php -->";

// ISI FILE product_detail.php :
session_name('penyewa_session');
session_start();
ini_set('memory_limit', '256M');
ini_set('max_execution_time', 30);

if (session_status() !== PHP_SESSION_ACTIVE) {
    echo "<!-- ERROR: Session failed to start. -->";
    return;
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<!-- Debug: Starting product-detail page load -->\n";

require_once 'check_blacklist.php';
redirectIfBlacklisted($_SESSION['id_user']);

require_once 'cart_functions.php';

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    error_log("Database connection failed: " . $conn->connect_error);
    // Jangan die(), tapi berikan fallback
    $conn = null;
}

if ($conn) {
    $conn->set_charset("utf8");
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
    if (!$conn || !$userId) {
        return; // Skip jika tidak ada connection atau user ID
    }
    
    try {
        $today = date('Y-m-d');
        
        // Query untuk mencari kostum user ini yang sudah jatuh tempo - dengan error handling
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
        if (!$stmt) {
            error_log("Prepare failed in checkAndCreateDueNotifications: " . $conn->error);
            return;
        }
        
        if (!$stmt->bind_param("isis", $userId, $today, $userId, $today)) {
            error_log("Bind param failed in checkAndCreateDueNotifications: " . $stmt->error);
            $stmt->close();
            return;
        }
        
        if (!$stmt->execute()) {
            error_log("Execute failed in checkAndCreateDueNotifications: " . $stmt->error);
            $stmt->close();
            return;
        }
        
        $result = $stmt->get_result();
        if (!$result) {
            error_log("Get result failed in checkAndCreateDueNotifications: " . $conn->error);
            $stmt->close();
            return;
        }
        
        while ($row = $result->fetch_assoc()) {
            // Insert notifikasi jatuh tempo dengan error handling
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read) 
                                  VALUES (?, ?, 'costume_due_return', ?, ?, 'zmdi-alarm', 'warning', 0)";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                $title = 'Jatuh Tempo Pengembalian Kostum';
                $message = "Penyewaan kostum '{$row['nama_kostum']}' dengan ID transaksi {$row['id_transaksi']} sudah mencapai tanggal jatuh tempo hari ini. Silakan melakukan konfirmasi pengembalian kostum.";
                
                if ($stmtInsert->bind_param("iss", $userId, $row['id_transaksi'], $title, $message)) {
                    if (!$stmtInsert->execute()) {
                        error_log("Insert notification failed in checkAndCreateDueNotifications: " . $stmtInsert->error);
                    }
                }
                $stmtInsert->close();
            }
        }
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Exception in checkAndCreateDueNotifications: " . $e->getMessage());
    }
}

function checkAndCreateOverdueNotifications($conn, $userId) {
    if (!$conn || !$userId) {
        return; // Skip jika tidak ada connection atau user ID
    }
    
    try {
        $today = date('Y-m-d');
        
        // Query untuk mencari kostum yang sudah lewat jatuh tempo - dengan error handling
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
        if (!$stmt) {
            error_log("Prepare failed in checkAndCreateOverdueNotifications: " . $conn->error);
            return;
        }
        
        if (!$stmt->bind_param("sisss", $today, $userId, $today, $userId, $today)) {
            error_log("Bind param failed in checkAndCreateOverdueNotifications: " . $stmt->error);
            $stmt->close();
            return;
        }
        
        if (!$stmt->execute()) {
            error_log("Execute failed in checkAndCreateOverdueNotifications: " . $stmt->error);
            $stmt->close();
            return;
        }
        
        $result = $stmt->get_result();
        if (!$result) {
            error_log("Get result failed in checkAndCreateOverdueNotifications: " . $conn->error);
            $stmt->close();
            return;
        }
        
        while ($row = $result->fetch_assoc()) {
            $days_overdue = $row['days_overdue'];
            $nama_kostum = $row['nama_kostum'];
            $id_transaksi = $row['id_transaksi'];
            
            // Buat pesan notifikasi sesuai permintaan user
            $title = "Kostum Terlambat Dikembalikan";
            $message = "Penyewaan pada kostum {$nama_kostum} dengan id {$id_transaksi} sudah lewat {$days_overdue} hari dari tanggal jatuh tempo. Silahkan lakukan konfirmasi pengembalian kostum";
            
            // Insert notifikasi lewat jatuh tempo dengan error handling
            $insertNotification = "INSERT INTO notifications_penyewa 
                                  (id_user, id_transaksi, type, title, message, icon, class, is_read)
                                  VALUES (?, ?, 'costume_overdue_return', ?, ?, 'zmdi-alarm', 'danger', 0)";
            
            $stmtInsert = $conn->prepare($insertNotification);
            if ($stmtInsert) {
                if ($stmtInsert->bind_param("isss", $userId, $id_transaksi, $title, $message)) {
                    if (!$stmtInsert->execute()) {
                        error_log("Insert notification failed in checkAndCreateOverdueNotifications: " . $stmtInsert->error);
                    }
                }
                $stmtInsert->close();
            }
        }
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Exception in checkAndCreateOverdueNotifications: " . $e->getMessage());
    }
}

function cleanupOldNotifications($conn, $userId) {
    if (!$conn || !$userId) {
        return;
    }
    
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
    $notifications = [];
    
    if (!$conn || !$userId) {
        return [[
            'id' => 'no_notifications',
            'title' => 'Belum ada notifikasi',
            'message' => 'Saat ini tidak ada notifikasi untuk Anda.',
            'type' => 'info',
            'is_read' => 1,
            'id_transaksi' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'time_ago' => 'Baru saja'
        ]];
    }
    
    try {
        checkAndCreateDueNotifications($conn, $userId);
        checkAndCreateOverdueNotifications($conn, $userId);
        
        // Hapus notifikasi yang sudah lebih dari 2 minggu (jalankan di background)
        cleanupOldNotifications($conn, $userId);
        
        // Ambil notifikasi dari tabel notifications_penyewa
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
                    'time_ago' => timeAgo($row['created_at'])
                ];
            }
            $stmt->close();
        }
        
    } catch (Exception $e) {
        error_log("Error in getPenyewaNotifications: " . $e->getMessage());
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

$isProvider = false;

// Cek session penyedia
if (session_name() === 'penyedia_session' || 
    isset($_SESSION['provider_id']) || 
    isset($_SESSION['penyedia_id']) ||
    (isset($_SESSION['user_type']) && $_SESSION['user_type'] === 'penyedia')) {
    $isProvider = true;
}

// Cek dari HTTP_REFERER apakah datang dari dashboard penyedia
if (!$isProvider && isset($_SERVER['HTTP_REFERER'])) {
    if (strpos($_SERVER['HTTP_REFERER'], 'bibong') !== false || 
        strpos($_SERVER['HTTP_REFERER'], 'INDEXXX') !== false) {
        $isProvider = true;
    }
}




// Handle cart actions
if (isset($_GET['action'])) {
	if (!isset($_SESSION['id_user'])) {
        echo "<script>
            if(confirm('Silahkan login terlebih dahulu')) {
                window.location.href = 'login.php';
            }
        </script>";
        exit();
    }

    switch ($_GET['action']) {
        case 'remove':
            if (isset($_GET['id'])) {
                removeFromCart($_GET['id']);
            }
            break;
        case 'clear':
            clearCart();
            break;
    }
    header("Location: index.php");
    return;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_to_cart'])) {
    if (!isset($_SESSION['id_user'])) {
        echo "<script>
            if(confirm('Silahkan login terlebih dahulu')) {
                window.location.href = 'login.php';
            }
        </script>";
        return;
    }
	
	$productId = $_POST['product_id'];

    $stockQuery = "SELECT stok FROM form_katalog WHERE id = ? AND status = 'published'";
    $stockStmt = $conn->prepare($stockQuery);
    if ($stockStmt) {
        $stockStmt->bind_param("i", $productId);
        $stockStmt->execute();
        $stockResult = $stockStmt->get_result();
        if ($stockResult && $stockResult->num_rows > 0) {
            $stockData = $stockResult->fetch_assoc();
            if ($stockData['stok'] <= 0) {
                echo "<script>
                    alert('Maaf, stok kostum ini sedang habis. Silahkan pilih kostum lain atau coba lagi nanti.');
                    window.history.back();
                </script>";
                $stockStmt->close();
                return;
            }
        }
        $stockStmt->close();
    }

    $quantity = $_POST['quantity'] ?? 1;
    $size = $_POST['size'] ?? '';

	if (empty($size) || $size === 'Choose an option') {
        echo "<script>
            alert('Silakan pilih ukuran terlebih dahulu');
            window.location.href = 'product-detail.php?id=".$productId."';
        </script>";
        return;
    }
    
    addToCart($productId, $quantity, $size);
    
    // Set session variable for product name
    $_SESSION['added_product_name'] = $_POST['product_name'];
	$_SESSION['added_product_size'] = $size;
    
    // Redirect back to product page
	header("Location: product-detail.php?id=".$productId, true, 303);
    return;
}

if (isset($_GET['id'])) {
    $kostumId = $_GET['id'];

    echo "<!-- Debug: Loading product with ID: " . $kostumId . " -->\n";


    if (!$conn) {
        echo "<!-- ERROR: Database connection not available -->";
        return;
    }


    $query = "SELECT f.id, f.judul_post, f.ukuran, f.harga_sewa, f.foto_kostum, 
                 f.kategori, f.series, f.karakter, f.gender, f.deskripsi, f.jumlah_hari, 
                 f.kebijakan_penyewaan, t.name AS nama_toko, t.username AS username_toko,
                 f.stok, f.status
          FROM form_katalog f
          LEFT JOIN data_toko t ON f.id_user = t.id_user
          WHERE f.id = ? AND f.status = 'published'";
    $stmt = $conn->prepare($query);
    if (!$stmt) {
        error_log("Error preparing query: " . $conn->error);
        echo "<!-- ERROR: Error preparing query: " . $conn->error . " -->";
        return;
    }
    
    if (!$stmt->bind_param("i", $kostumId)) {
        error_log("Error binding parameters: " . $stmt->error);
        echo "<!-- ERROR: Error binding parameters: " . $stmt->error . " -->";
        return;
    }
    
    if (!$stmt->execute()) {
       error_log("Error executing query: " . $stmt->error);
        echo "<!-- ERROR: Error executing query: " . $stmt->error . " -->";
        return;
    }
    
    $result = $stmt->get_result();
    if (!$result) {
        error_log("Error getting result: " . $conn->error);
        echo "<!-- ERROR: Error getting result: " . $conn->error . " -->";
        return;
    }
    
    $kostum = $result->fetch_assoc();

    echo "<!-- Debug: Query executed, found " . ($kostum ? "1" : "0") . " result -->\n";
    
    if (!$kostum) {
        echo "Product not found with ID: " . $kostumId;
        return;
    }
    

    // Pisahkan string foto_kostum menjadi array
    $foto_kostum = explode(',', $kostum['foto_kostum']);
    $kostum['foto_array'] = array_map('trim', $foto_kostum);

	// Query untuk mengambil tanggal yang sudah dibooking
    $bookedDates = [];
    $queryBookedDates = "SELECT date FROM unavailable_dates WHERE product_id = ?";
    $stmtBookedDates = $conn->prepare($queryBookedDates);
    if ($stmtBookedDates) {
        $stmtBookedDates->bind_param("i", $kostumId);
        $stmtBookedDates->execute();
        $resultBookedDates = $stmtBookedDates->get_result();
        while ($row = $resultBookedDates->fetch_assoc()) {
            $bookedDates[] = $row['date'];
        }
        $stmtBookedDates->close();
    }
    $stmt->close();
} else {
    echo "<!-- ERROR: Invalid product ID - no ID parameter provided -->";
    return;
}

if (!$kostum) {
    echo "<!-- Debug: Product not found with ID: " . $kostumId . " -->\n";
    echo "<!-- ERROR: Product not found with ID: " . $kostumId . " -->";
    return;
}

$reviewsQuery = "SELECT 
                    cr.*, 
                    cr.id_user,
                    cr.rating, 
                    cr.review_text, 
                    cr.created_at,
                    COALESCE(up.username, cr.username, CONCAT('User_', cr.id_user)) as display_username
                FROM costume_reviews cr 
                LEFT JOIN user_profiles up ON cr.id_user = up.user_id
                WHERE cr.id_produk = ? 
                ORDER BY cr.created_at DESC";
$reviewsStmt = $conn->prepare($reviewsQuery);
$reviewsStmt->bind_param("i", $kostum['id']);
$reviewsStmt->execute();
$reviewsResult = $reviewsStmt->get_result();
$reviews = $reviewsResult->fetch_all(MYSQLI_ASSOC);

// Calculate average rating
$avgRating = 0;
$totalReviews = count($reviews);
if ($totalReviews > 0) {
    $totalRating = array_sum(array_column($reviews, 'rating'));
    $avgRating = round($totalRating / $totalReviews, 1);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
	<title>Product Detail</title>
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
	<!-- Add FullCalendar CSS -->
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css">
<!--===============================================================================================-->
	
<style>
    .store-info {
        margin-bottom: 15px;
        padding-bottom: 10px;
        border-bottom: 1px solid #eee;
    }
    .store-name {
        font-weight: 500;
        color: #333;
        font-size: 16px;
    }
    .store-username {
        font-size: 13px;
        color: #888;
    }
	.shop-link {
		color: #666;
		text-decoration: none;
		transition: all 0.3s;
	}
	.shop-link:hover {
		color: #333;
		text-decoration: underline;
	}
	.disabled {
		pointer-events: none;
	}
	    /* Calendar styling to match the theme */
		#calendar {
        font-family: 'Poppins', sans-serif;
        border: 1px solid #e6e6e6;
        border-radius: 4px;
        padding: 5px;
        background: #fff;
    }
    
    .fc-header-toolbar {
        margin-bottom: 0.5em !important;
    }
    
    .fc-button {
        background: #717fe0 !important;
        border: none !important;
        color: white !important;
        text-transform: capitalize !important;
        border-radius: 2px !important;
        padding: 3px 8px !important;
        font-size: 12px !important;
    }
    
    .fc-button:hover {
        background: #4a5bd1 !important;
    }
    
    .fc-button-primary:not(:disabled).fc-button-active {
        background: #4a5bd1 !important;
    }
    
    .fc-daygrid-day-number {
        color: #333;
    }
    
    .fc-day-today {
        background-color: rgba(113, 127, 224, 0.1) !important;
    }
    
    .fc-day-disabled {
        background-color: #f9f9f9;
        color: #ccc;
    }

	.fc-day-booked {
        background-color: rgba(255, 77, 77, 0.1) !important;
        position: relative;
    }
    
    .fc-day-booked:after {
        content: '';
        position: absolute;
        bottom: 2px;
        left: 50%;
        transform: translateX(-50%);
        width: 6px;
        height: 6px;
        background-color: #ff4d4d;
        border-radius: 50%;
    }
    
    /* Style untuk event booked */
    .fc-daygrid-event {
        font-size: 0.7em;
        padding: 1px 3px;
        border-radius: 2px;
    }
	.modal-overlay {
		display: none;
		position: fixed;
		top: 0;
		left: 0;
		right: 0;
		bottom: 0;
		background-color: rgba(0, 0, 0, 0.5);
		z-index: 1100;
		justify-content: center;
		align-items: center;
	}

	.modal-content {
		background-color: white;
		padding: 20px;
		border-radius: 5px;
		width: 400px;
		max-width: 90%;
	}

	.fc-day-selected {
		background-color: rgba(0, 123, 255, 0.3) !important;
	}

	.booking-btn-container {
		margin-top: 15px;
		text-align: center;
		display: none;
	}

	#bookingBtn {
		background-color: #717fe0;
		color: white;
		padding: 8px 20px;
		border: none;
		border-radius: 4px;
		font-weight: bold;
		transition: all 0.3s ease;
	}

	#bookingBtn:hover {
		background-color: #4a5bd1;
	}

	#bookingBtn:disabled {
		background-color: #cccccc;
		cursor: not-allowed;
	}

	#add-to-cart-btn:disabled {
		background-color: #cccccc !important;
		cursor: not-allowed !important;
		opacity: 0.6;
	}

	#add-to-cart-btn:disabled:hover {
		background-color: #cccccc !important;
	}

	.size-required-warning {
		color: #ff4d4d;
		font-size: 12px;
		margin-top: 5px;
		display: none;
	}

	/* Styling untuk bintang review yang tidak dapat diklik */
	.wrap-rating i {
		cursor: default !important;
		pointer-events: none !important;
		transition: none !important;
	}

	.item-rating {
		cursor: default !important;
		pointer-events: none !important;
		transition: none !important;
	}

	/* Pastikan warna bintang tetap konsisten */
	.wrap-rating .zmdi-star {
		color: #ffc107 !important;
	}

	.wrap-rating .zmdi-star-outline {
		color: #e0e0e0 !important;
	}

	/* Override semua possible hover states */
	.wrap-rating:hover i,
	.wrap-rating i:hover,
	.item-rating:hover,
	.wrap-rating:hover .zmdi-star,
	.wrap-rating:hover .zmdi-star-outline {
		color: inherit !important;
	}

	/* Khusus untuk bintang yang terisi */
	.wrap-rating:hover .zmdi-star,
	.wrap-rating .zmdi-star:hover {
		color: #ffc107 !important;
	}

	/* Khusus untuk bintang yang kosong */
	.wrap-rating:hover .zmdi-star-outline,
	.wrap-rating .zmdi-star-outline:hover {
		color: #e0e0e0 !important;
	}

	/* Override any CSS inheritance from main.css */
	.wrap-rating.fs-18.cl11 i {
		color: inherit !important;
	}

	.wrap-rating.fs-18.cl11 .zmdi-star {
		color: #ffc107 !important;
	}

	.wrap-rating.fs-18.cl11 .zmdi-star-outline {
		color: #e0e0e0 !important;
	}

	/* Disable any interactive states */
	.wrap-rating,
	.wrap-rating * {
		user-select: none !important;
		-webkit-user-select: none !important;
		-moz-user-select: none !important;
		-ms-user-select: none !important;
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

	.notification-item.warning:hover {
		background-color: #fef9e7;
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

	.profile-dropdown {
		display: none;
		position: absolute;
		right: 0;
		top: 100%;
		min-width: 160px;
		background: white;
		border: 1px solid #e6e6e6;
		box-shadow: 0 2px 10px rgba(0,0,0,0.1);
		z-index: 1000;
		margin-top: 5px;
		padding: 15px 20px 8px 20px;
	}

	.profile-dropdown .p-b-8 {
		padding-bottom: 8px;
	}

	.profile-dropdown a {
		display: flex;
		align-items: center;
		justify-content: center;
		padding: 4px 0;
		color: #666;
		text-decoration: none;
		transition: all 0.4s;
		font-size: 13px;
	}

	.profile-dropdown a:hover {
		color: #333;
		text-decoration: none;
	}

	.profile-dropdown a i {
		margin-right: 8px;
	}

	.m-r-8 {
		margin-right: 8px;
	}

	/* Pastikan CSS untuk dis-none class ada */
	.dis-none {
		display: none !important;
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

    .stock-warning {
        animation: fadeIn 0.5s ease-in;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    #add-to-cart-btn.stock-disabled {
        background-color: #dc3545 !important;
        border-color: #dc3545 !important;
        cursor: not-allowed !important;
        opacity: 0.8;
    }

    #add-to-cart-btn.stock-disabled:hover {
        background-color: #dc3545 !important;
        border-color: #dc3545 !important;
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
</style>
</head>
<body class="animsition">

	
	<!-- Header -->
	<header class="header-v4">
		<!-- Header desktop -->
        <div class="container-menu-desktop">
            <!-- Topbar -->
            

            <div class="wrap-menu-desktop how-shadow1">
                <nav class="limiter-menu-desktop container">
                    
                    <!-- Logo desktop -->		
                    <a href="#" class="logo">
                        <img src="images/icons/logo-01.png" alt="IMG-LOGO">
                    </a>

                    <!-- Menu desktop -->
                    <div class="menu-desktop">
                        <ul class="main-menu">
                            <li class="active-menu">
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
                    <div class="wrap-icon-header flex-w flex-r-m">
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 js-show-modal-search">
                            <i class="zmdi zmdi-search"></i>
                        </div>

                        <?php if (isset($_SESSION['id_user'])): ?>
                            <?php if ($unreadPenyewaCount > 0): ?>
                                <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                                    data-notify="<?php echo $displayText; ?>" style="position: relative;">
                            <?php else: ?>
                                <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-notification" 
                                    style="position: relative;">
                            <?php endif; ?>
                                <i class="zmdi zmdi-notifications"></i>
                                
                                <!-- Dropdown notifikasi Desktop -->
                                <div class="notification-dropdown dis-none" style="display: none;">
                                    <div class="notification-header">
                                        Notifikasi
                                    </div>
                                    <div class="notification-list">
                                        <?php if (!empty($penyewaNotifications)): ?>
                                            <?php foreach($penyewaNotifications as $notification): ?>
                                                <div class="notification-item <?php echo !$notification['is_read'] ? 'unread' : ''; ?> <?php echo $notification['class']; ?>" 
                                                    data-id="<?php echo $notification['id']; ?>"
                                                    data-type="<?php echo $notification['type']; ?>"
                                                    data-transaksi="<?php echo $notification['id_transaksi']; ?>">
                                                    <div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                                                    <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                                                    <div class="notification-time"><?php echo $notification['time_ago']; ?></div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <div class="notification-empty">Tidak ada notifikasi</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="notification-footer">
                                        <a href="transaksi.php" class="view-all-notifications">Lihat Semua</a>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11 icon-header-noti js-show-cart" 
                            data-notify="<?php echo getCartCount(); ?>">
                            <i class="zmdi zmdi-shopping-cart"></i>
                        </div>

                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-l-22 p-r-11" style="position: relative;">
                            <a href="#" class="icon-header-noti js-show-profile-dropdown">
                                <i class="zmdi zmdi-account" style="font-size: 22px;"></i>
                            </a>
                            
                            <!-- Profile Dropdown -->
                            <div class="profile-dropdown dis-none" 
                                style="display: none; position: absolute; right: 0; top: 100%; min-width: 160px; background: white; border: 1px solid #e6e6e6; box-shadow: 0 2px 10px rgba(0,0,0,0.1); z-index: 1000; margin-top: 5px; padding: 15px 20px 8px 20px;">
                                <div class="p-b-8">
                                    <a href="profile.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                        <i class="zmdi zmdi-account m-r-8"></i> Profil
                                    </a>
                                </div>
                                <div class="p-b-8">
                                    <a href="logout.php" class="flex-c-m stext-101 cl6 hov-cl1 trans-04 p-tb-4">
                                        <i class="zmdi zmdi-power m-r-8"></i> Logout
                                    </a>
                                </div>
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
                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 js-show-modal-search">
                    <i class="zmdi zmdi-search"></i>
                </div>

                <?php if (isset($_SESSION['id_user'])): ?>
                    <?php if ($unreadPenyewaCount > 0): ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile" 
                            data-notify="<?php echo $displayText; ?>">
                    <?php else: ?>
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-notification-mobile">
                    <?php endif; ?>
                        <i class="zmdi zmdi-notifications"></i>
                    </div>
                <?php endif; ?>

                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 p-l-10 icon-header-noti js-show-cart" 
                    data-notify="<?php echo getCartCount(); ?>">
                    <i class="zmdi zmdi-shopping-cart"></i>
                </div>

                <?php if (isset($_SESSION['id_user'])): ?>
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
					<button class="flex-c-m trans-04">
						<i class="zmdi zmdi-search"></i>
					</button>
					<input class="plh3" type="text" name="search" placeholder="Search...">
				</form>
			</div>
		</div>
	</header>

	<!-- Cart -->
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
                    <ul class="header-cart-wrapitem w-full">
                        <?php foreach (getCartItems() as $item): 
                        // Ambil detail produk dari database
                        $productId = $item['product_id'];
                        $conn = new mysqli("localhost", "root", "password123", "daftar_akun");
                        $conn->set_charset("utf8");
                        $stmt = $conn->prepare("SELECT judul_post, harga_sewa, foto_kostum FROM form_katalog WHERE id = ?");
                        $stmt->bind_param("i", $productId);
                        $stmt->execute();
                        $result = $stmt->get_result();
                        $product = $result->fetch_assoc();
                        $stmt->close();
                        $conn->close();

                        // Pastikan data produk ada
                        $judul_post = $product['judul_post'] ?? 'Produk tidak ditemukan';
                        $harga_sewa = $product['harga_sewa'] ?? 0;
                        $foto_kostum = $product['foto_kostum'] ?? '';
                        // Ambil nama file foto pertama
                        $fotoArr = $foto_kostum ? explode(',', $foto_kostum) : [];
                        $imgSrc = isset($fotoArr[0]) && $fotoArr[0] ? '../bibong/foto_kostum/' . trim($fotoArr[0]) : 'images/no-image.png';
                    ?>
                            <li class="header-cart-item flex-w flex-t m-b-12">
                                <div class="header-cart-item-img">
                                    <img src="<?php echo htmlspecialchars($imgSrc); ?>" alt="IMG" style="width: 60px; height: 60px; object-fit: cover;">
                                </div>
                                <div class="header-cart-item-txt p-t-8">
                                    <a href="product-detail.php?id=<?php echo $productId; ?>" class="header-cart-item-name m-b-18 hov-cl1 trans-04">
                                        <?php echo htmlspecialchars($judul_post); ?>
                                    </a>
                                    <span class="header-cart-item-info">
                                        <?php echo $item['quantity']; ?> x Rp <?php echo number_format($harga_sewa, 0, ',', '.'); ?>
                                    </span>
                                    <span class="header-cart-item-info">
                                        Ukuran: <?php echo htmlspecialchars($item['size']); ?>
                                    </span>
                                </div>
                                <div class="header-cart-item-remove">
                                    <a href="?action=remove&id=<?php echo $productId; ?>" class="flex-c-m sizexs-btn-addcart bg8 hov1 trans-04" 
                                        style="width: 30px; height: 30px; color: white; text-decoration: none;">
                                        ×
                                    </a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    
                    <div class="w-full">
                        <div class="header-cart-total w-full p-tb-40">
                            Total: Rp <?php
                                        $cartTotal = function_exists('getCartTotalAmount') ? getCartTotalAmount() : 0;
                                        echo "Total: Rp " . number_format($cartTotal, 0, ',', '.');
                                        ?>
                        </div>

                        <div class="header-cart-buttons flex-w w-full">
                            <a href="shoping-cart.php" class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 m-r-8 m-b-10">
                                View Cart
                            </a>

                            <a href="?action=clear" class="flex-c-m stext-101 cl0 size-107 bg6 bor2 hov-btn3 p-lr-15 trans-04 m-b-10 clear-cart-btn">
                                Clear Cart
                            </a>
                        </div>
                </div>
            </div>
        </div>
    </div>


    <!-- Notification Panel Mobile - TERPISAH dari cart -->
    <div class="wrap-header-notification js-panel-notification">
        <div class="s-full js-hide-notification"></div>

        <div class="header-notification flex-col-l p-l-65 p-r-25">
            <div class="header-notification-title flex-w flex-sb-m p-b-8">
                <span class="mtext-103 cl2">
                    Notifikasi (<?php echo $unreadPenyewaCount; ?>)
                </span>
                <div class="fs-35 lh-10 cl2 p-lr-5 pointer hov-cl1 trans-04 js-hide-notification">
                    <i class="zmdi zmdi-close"></i>
                </div>
            </div>
            
            <div class="header-notification-content flex-w js-pscroll">
                <?php if (empty($penyewaNotifications) || $penyewaNotifications[0]['id'] === 'no_notifications'): ?>
                    <div class="notification-empty">
                        <i class="zmdi zmdi-notifications-none" style="font-size: 48px; color: #ddd; margin-bottom: 15px;"></i>
                        <p>Belum ada notifikasi</p>
                    </div>
                <?php else: ?>
                    <?php foreach($penyewaNotifications as $notification): ?>
                        <div class="notification-item w-full <?php echo !$notification['is_read'] ? 'unread' : ''; ?> <?php echo $notification['class']; ?>" 
                            data-id="<?php echo $notification['id']; ?>"
                            data-type="<?php echo $notification['type']; ?>"
                            data-transaksi="<?php echo $notification['id_transaksi']; ?>"
                            style="padding: 15px; border-bottom: 1px solid #f0f0f0; cursor: pointer;">
                            <div class="notification-title" style="font-weight: 600; margin-bottom: 5px;"><?php echo htmlspecialchars($notification['title']); ?></div>
                            <div class="notification-message" style="font-size: 13px; color: #666; margin-bottom: 5px;"><?php echo htmlspecialchars($notification['message']); ?></div>
                            <div class="notification-time" style="font-size: 11px; color: #999;"><?php echo $notification['time_ago']; ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="w-full">
                <div class="flex-w flex-sb-m p-t-18 p-b-15">
                    <div class="flex-w flex-m m-r-20 m-tb-5">
                        <a href="transaksi.php" class="stext-107 cl6 hov-cl1 trans-04 view-all-notifications">
                            Lihat Semua Notifikasi
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
		

	<!-- Product Detail -->
<section class="sec-product-detail bg0 p-t-65 p-b-60">
    <div class="container">
        <div class="row">
            <div class="col-md-6 col-lg-7 p-b-30">
                <div class="p-l-25 p-r-30 p-lr-0-lg">
                    <div class="wrap-slick3 flex-sb flex-w">
                        <div class="wrap-slick3-dots"></div>
                        <div class="wrap-slick3-arrows flex-sb-m flex-w"></div>

                        <div class="slick3 gallery-lb">
                            <!-- Gambar utama dari database -->
                           <?php foreach ($kostum['foto_array'] as $foto): ?>
								<?php 
								$path_foto = "../bibong/foto_kostum/" . $foto;
								// Debugging - bisa dihapus setelah semua berhasil
								// echo "Path: " . $path_foto . " - Exists: " . (file_exists($path_foto) ? 'Ya' : 'Tidak') . "<br>";
								?>
								<div class="item-slick3" data-thumb="<?php echo $path_foto; ?>">
									<div class="wrap-pic-w pos-relative">
										<img src="<?php echo $path_foto; ?>" 
											alt="<?php echo htmlspecialchars($kostum['judul_post']); ?>"
											onerror="this.onerror=null; this.src='images/default-product.jpg';">
										<a class="flex-c-m size-108 how-pos1 bor0 fs-16 cl10 bg0 hov-btn3 trans-04" 
										href="<?php echo $path_foto; ?>">
											<i class="fa fa-expand"></i>
										</a>
									</div>
								</div>
							<?php endforeach; ?>

                           
                            
                        </div>
                    </div>
                </div>
            </div>
                
            <div class="col-md-6 col-lg-5 p-b-30">
                <div class="p-r-50 p-t-5 p-lr-0-lg">

				<!-- Tambahkan info toko di sini -->
				<div class="flex-w align-items-center mb-3">
					<div class="flex-col-l">
						<span class="stext-106 cl6" style="font-weight: 500; font-size: 16px;">
							<?php echo htmlspecialchars($kostum['nama_toko']); ?>
						</span>
						<a href="profile_toko.php?username=<?php echo urlencode($kostum['username_toko']); ?>" 
							class="stext-106 shop-link" style="font-weight: 500; font-size: 16px;">
							<span class="input-group-text">
							@
							</span>
							<?php echo htmlspecialchars($kostum['username_toko']); ?>
						</a>
					</div>
				</div>
                    <!-- Judul dari database -->
                    <h4 class="mtext-105 cl2 js-name-detail p-b-14">
                        <?php echo htmlspecialchars($kostum['judul_post']); ?>
                    </h4>

                    <!-- Harga dari database -->
                    <span class="mtext-106 cl2">
                        Rp <?php echo number_format($kostum['harga_sewa'], 0, ',', '.'); ?> / <?php echo htmlspecialchars($kostum['jumlah_hari']); ?> hari
                    </span>

			
                    <!-- Deskripsi tetap pakai template -->
                    <p class="stext-102 cl3 p-t-23" style="white-space: pre-line;">
						<?php echo !empty($kostum['deskripsi']) ? htmlspecialchars($kostum['deskripsi']) : 'Deskripsi produk tidak tersedia'; ?>
					</p>
                    
                    <!-- Ukuran dari database -->
                    <div class="p-t-33">
                        <div class="flex-w flex-r-m p-b-10">
                            <div class="size-203 flex-c-m respon6">
                                Size
                            </div>

                            <div class="size-204 respon6-next">
                                <div class="rs1-select2 bor8 bg0">
                                    <select class="js-select2" name="time">
                                        <option>Choose an option</option>
										<?php
										if (!empty($kostum['ukuran'])) {
                                            $ukuranArray = explode(',', $kostum['ukuran']);
                                            foreach ($ukuranArray as $ukuranItem) {
                                                $ukuranItem = trim($ukuranItem);
                                                
                                                // Parse format Size(LD/LP)
                                                if (preg_match('/^(.+)\((\d+)\/(\d+)\)$/', $ukuranItem, $matches)) {
                                                    $size = $matches[1];
                                                    $ld = $matches[2];
                                                    $lp = $matches[3];
                                                    $displayText = "Size $size (LD:$ld LP:$lp)";
                                                    echo "<option value='$size'>$displayText</option>";
                                                } else {
                                                    // Fallback untuk format lama
                                                    echo "<option value='$ukuranItem'>Size $ukuranItem</option>";
                                                }
                                            }
                                        }
										?>
                                    </select>
                                    <div class="dropDownSelect2"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Bagian color selection tetap pakai template -->
                
                        <!-- Bagian quantity dan add to cart tetap pakai template -->
						<!-- Menjadi ini: -->
						<form method="post" action="product-detail.php" id="add-to-cart-form">
							<input type="hidden" name="add_to_cart" value="1">
							<input type="hidden" name="product_id" value="<?php echo $kostum['id']; ?>">
							<input type="hidden" name="product_name" value="<?php echo htmlspecialchars($kostum['judul_post']); ?>">
							<input type="hidden" name="size" id="selected-size-input" value="">
							
							<div class="flex-w flex-r-m p-b-10">
								<div class="size-204 flex-w flex-m respon6-next">
									<div class="wrap-num-product flex-w m-r-20 m-tb-10">
										<div class="btn-num-product-down cl8 hov-btn3 trans-04 flex-c-m" id="btn-minus">
											<i class="fs-16 zmdi zmdi-minus"></i>
										</div>

										<input class="mtext-104 cl3 txt-center num-product" 
											type="number" 
											name="quantity" 
											value="1" 
											min="1" 
											max="<?php echo $kostum['stok']; ?>"
											id="quantity-input">

										<div class="btn-num-product-up cl8 hov-btn3 trans-04 flex-c-m" id="btn-plus">
											<i class="fs-16 zmdi zmdi-plus"></i>
										</div>
									</div>

										<button type="submit" id="add-to-cart-btn" 
												class="flex-c-m stext-101 cl0 size-101 bg1 bor1 hov-btn1 p-lr-15 trans-04 js-addcart-detail">
											Add to cart
										</button>
									
								</div>
							</div>
						</form>
					</div>

					<!-- Calendar Section - Added below social media -->
					<div class="p-t-20">
						<h5 class="mtext-108 cl2 p-b-7"  style="font-size: 14px;">
							Rental Availability
						</h5>
						<div id="calendar" style="min-width: 100px; padding-right : -400px;"></div>
					</div>
                </div>
            </div>
        </div>
		
			<div class="bor10 m-t-50 p-t-43 p-b-40">
				<!-- Tab01 -->
				<div class="tab01">
					<!-- Nav tabs -->
					<ul class="nav nav-tabs" role="tablist">

						<li class="nav-item p-b-10">
							<a class="nav-link active" data-toggle="tab" href="#policy" role="tab">Kebijakan Penyewaan</a>
						</li>

						<li class="nav-item p-b-10">
							<a class="nav-link" data-toggle="tab" href="#information" role="tab">Additional information</a>
						</li>

						<li class="nav-item p-b-10">
							<a class="nav-link" data-toggle="tab" href="#reviews" role="tab">Reviews (1)</a>
						</li>
					</ul>

					<!-- Tab panes -->
					<div class="tab-content p-t-43">
						<!-- -
						<div class="tab-pane fade show active" id="description" role="tabpanel">
							<div class="how-pos2 p-lr-15-md">
								<p class="stext-102 cl6">
								<?php echo !empty($kostum['deskripsi']) ? nl2br(htmlspecialchars($kostum['deskripsi'])) : 'Deskripsi produk tidak tersedia'; ?>
								</p>
							</div>
						</div> -->

					<!-- Kebijakan Penyewaan -->
					<div class="tab-pane fade show active" id="policy" role="tabpanel">
						<div class="how-pos2 p-lr-15-md">
							<p class="stext-102 cl6">
								<?php echo !empty($kostum['kebijakan_penyewaan']) ? nl2br(htmlspecialchars($kostum['kebijakan_penyewaan'])) : 'Kebijakan penyewaan tidak tersedia'; ?>
							</p>
						</div>
					</div>

						<!-- additional information -->
						<div class="tab-pane fade" id="information" role="tabpanel">
							<div class="row">
								<div class="col-sm-10 col-md-8 col-lg-6 m-lr-auto">
									<ul class="p-lr-28 p-lr-15-sm">
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Kategori
											</span>
											<span class="stext-102 cl6 size-206">
												<?php echo htmlspecialchars($kostum['kategori']); ?>
											</span>
										</li>
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Series
											</span>
											<span class="stext-102 cl6 size-206">
												<?php echo htmlspecialchars($kostum['series']); ?>
											</span>
										</li>
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Karakter
											</span>
											<span class="stext-102 cl6 size-206">
											<?php echo !empty($kostum['karakter']) ? htmlspecialchars($kostum['karakter']) : '-'; ?>
											</span>
										</li>
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Ukuran
											</span>
											<span class="stext-102 cl6 size-206">
												<?php 
                                                // Parse dan tampilkan ukuran dengan format baru
                                                $ukuranDisplay = '';
                                                if (!empty($kostum['ukuran'])) {
                                                    $ukuranArray = explode(',', $kostum['ukuran']);
                                                    $ukuranFormatted = [];
                                                    foreach ($ukuranArray as $ukuranItem) {
                                                        $ukuranItem = trim($ukuranItem);
                                                        
                                                        // Parse format Size(LD/LP)
                                                        if (preg_match('/^(.+)\((\d+)\/(\d+)\)$/', $ukuranItem, $matches)) {
                                                            $size = $matches[1];
                                                            $ld = $matches[2];
                                                            $lp = $matches[3];
                                                            $ukuranFormatted[] = "$size (LD:$ld LP:$lp)";
                                                        } else {
                                                            // Fallback untuk format lama
                                                            $ukuranFormatted[] = $ukuranItem;
                                                        }
                                                    }
                                                    $ukuranDisplay = implode(', ', $ukuranFormatted);
                                                }
                                                echo htmlspecialchars($ukuranDisplay);
                                                ?>
											</span>
										</li>
										<li class="flex-w flex-t p-b-7">
											<span class="stext-102 cl3 size-205">
												Gender
											</span>
											<span class="stext-102 cl6 size-206">
												<?php echo htmlspecialchars($kostum['gender']); ?>
											</span>
										</li>
									</ul>
								</div>
							</div>
						</div>

						<!-- - -->
						<a class="nav-link" data-toggle="tab" href="#reviews" role="tab">Reviews (<?php echo $totalReviews; ?>)</a>
						<div class="tab-pane fade" id="reviews" role="tabpanel">
							<div class="row">
								<div class="col-sm-10 col-md-8 col-lg-6 m-lr-auto">
									<div class="p-b-30 m-lr-15-sm">
										<!-- Review Statistics -->
										<div class="p-b-30">
											<h5 class="mtext-108 cl2 p-b-7">Rating & Reviews</h5>
											<?php if ($totalReviews > 0): ?>
												<div class="flex-w flex-m p-b-20">
													<div class="m-r-20">
														<span class="mtext-106 cl2" style="font-size: 2em;"><?php echo $avgRating; ?></span>
														<div class="wrap-rating fs-18 cl11">
															<?php for ($i = 1; $i <= 5; $i++): ?>
																<i class="zmdi <?php echo ($i <= $avgRating) ? 'zmdi-star' : 'zmdi-star-outline'; ?>"></i>
															<?php endfor; ?>
														</div>
														<span class="stext-102 cl6">Dari <?php echo $totalReviews; ?> review</span>
													</div>
												</div>
											<?php else: ?>
												<p class="stext-102 cl6">Belum ada review untuk kostum ini.</p>
											<?php endif; ?>
										</div>

										<!-- Reviews List -->
										<?php if ($totalReviews > 0): ?>
                                            <?php foreach ($reviews as $review): ?>
                                                <div class="flex-w flex-t p-b-30">
                                                    <div class="wrap-pic-s size-109 bor0 of-hidden m-r-18 m-t-6">
                                                        <?php
                                                        // Ambil foto profil user dari database untuk review ini
                                                        $profileQuery = "SELECT profile_photo FROM user_profiles WHERE user_id = ?";
                                                        $profileStmt = $conn->prepare($profileQuery);
                                                        $profileStmt->bind_param("i", $review['id_user']);
                                                        $profileStmt->execute();
                                                        $profileResult = $profileStmt->get_result();
                                                        $userProfile = $profileResult->fetch_assoc();
                                                        
                                                        $userPhoto = !empty($userProfile['profile_photo']) ? $userProfile['profile_photo'] : 'images/avatar-01.jpg';
                                                        ?>
                                                        <img src="<?php echo htmlspecialchars($userPhoto); ?>" alt="AVATAR" 
                                                            style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover;"
                                                            onerror="this.onerror=null; this.src='images/avatar-01.jpg';">
                                                    </div>

                                                    <div class="size-207">
                                                        <div class="flex-w flex-sb-m p-b-17">
                                                            <span class="mtext-107 cl2 p-r-20">
                                                                <?php 
                                                                // PERBAIKAN: Gunakan display_username yang sudah diperbaiki dari query
                                                                echo htmlspecialchars($review['display_username']); 
                                                                ?>
                                                            </span>

                                                            <span class="wrap-rating fs-18 cl11">
																<?php for ($i = 1; $i <= 5; $i++): ?>
																	<i class="item-rating zmdi <?php echo ($i <= $review['rating']) ? 'zmdi-star' : 'zmdi-star-outline'; ?>"></i>
																<?php endfor; ?>
															</span>
                                                        </div>
                                                        <?php if (!empty($review['review_text'])): ?>
                                                            <p class="stext-102 cl6">
                                                                <?php echo nl2br(htmlspecialchars($review['review_text'])); ?>
                                                            </p>
                                                        <?php endif; ?>
                                                        <span class="stext-102 cl8 p-t-10">
                                                            <?php echo date('d M Y H:i', strtotime($review['created_at'])); ?>
                                                        </span>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
		<div class="bg6 flex-c-m flex-w size-302 m-t-73 p-tb-15">
    <span class="stext-107 cl6 p-lr-25">
        ID: <?php echo htmlspecialchars($kostum['id']); ?>
    </span>
    <span class="stext-107 cl6 p-lr-25">
        Kategori: <?php echo htmlspecialchars($kostum['kategori']); ?>
    </span>
</div>
	</section>


	<!-- Related Products -->
	<section class="sec-relate-product bg0 p-t-45 p-b-105">
		<div class="container">
			<div class="p-b-45">
				<h3 class="ltext-106 cl5 txt-center">
					Related Products
				</h3>
			</div>

			<!-- Slide2 -->
			<div class="wrap-slick2">
				<div class="slick2">
					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-01.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Esprit Ruffle Shirt
									</a>

									<span class="stext-105 cl3">
										$16.64
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-02.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Herschel supply
									</a>

									<span class="stext-105 cl3">
										$35.31
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-03.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Only Check Trouser
									</a>

									<span class="stext-105 cl3">
										$25.50
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-04.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Classic Trench Coat
									</a>

									<span class="stext-105 cl3">
										$75.00
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-05.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Front Pocket Jumper
									</a>

									<span class="stext-105 cl3">
										$34.75
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-06.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Vintage Inspired Classic 
									</a>

									<span class="stext-105 cl3">
										$93.20
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-07.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Shirt in Stretch Cotton
									</a>

									<span class="stext-105 cl3">
										$52.66
									</span>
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

					<div class="item-slick2 p-l-15 p-r-15 p-t-15 p-b-15">
						<!-- Block2 -->
						<div class="block2">
							<div class="block2-pic hov-img0">
								<img src="images/product-08.jpg" alt="IMG-PRODUCT">

								<a href="#" class="block2-btn flex-c-m stext-103 cl2 size-102 bg0 bor2 hov-btn1 p-lr-15 trans-04 js-show-modal1">
									Quick View
								</a>
							</div>

							<div class="block2-txt flex-w flex-t p-t-14">
								<div class="block2-txt-child1 flex-col-l ">
									<a href="product-detail.html" class="stext-104 cl4 hov-cl1 trans-04 js-name-b2 p-b-6">
										Pieces Metallic Printed
									</a>

									<span class="stext-105 cl3">
										$18.96
									</span>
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
					<!-- Link back to Colorlib can't be removed. Template is licensed under CC BY 3.0. -->
Copyright &copy;<script>document.write(new Date().getFullYear());</script> All rights reserved | Made with <i class="fa fa-heart-o" aria-hidden="true"></i> by <a href="https://colorlib.com" target="_blank">Colorlib</a> &amp; distributed by <a href="https://themewagon.com" target="_blank">ThemeWagon</a>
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

	<!-- Modal1 -->
	<div class="wrap-modal1 js-modal1 p-t-60 p-b-20">
		<div class="overlay-modal1 js-hide-modal1"></div>

		<div class="container">
			<div class="bg0 p-t-60 p-b-30 p-lr-15-lg how-pos3-parent">
				<button class="how-pos3 hov3 trans-04 js-hide-modal1">
					<img src="images/icons/icon-close.png" alt="CLOSE">
				</button>

				<div class="row">
					<div class="col-md-6 col-lg-7 p-b-30">
						<div class="p-l-25 p-r-30 p-lr-0-lg">
							<div class="wrap-slick3 flex-sb flex-w">
								<div class="wrap-slick3-dots"></div>
								<div class="wrap-slick3-arrows flex-sb-m flex-w"></div>

								<div class="slick3 gallery-lb">
									<div class="item-slick3" data-thumb="images/product-detail-01.jpg">
										<div class="wrap-pic-w pos-relative">
											<img src="images/product-detail-01.jpg" alt="IMG-PRODUCT">

											<a class="flex-c-m size-108 how-pos1 bor0 fs-16 cl10 bg0 hov-btn3 trans-04" href="images/product-detail-01.jpg">
												<i class="fa fa-expand"></i>
											</a>
										</div>
									</div>

									<div class="item-slick3" data-thumb="images/product-detail-02.jpg">
										<div class="wrap-pic-w pos-relative">
											<img src="images/product-detail-02.jpg" alt="IMG-PRODUCT">

											<a class="flex-c-m size-108 how-pos1 bor0 fs-16 cl10 bg0 hov-btn3 trans-04" href="images/product-detail-02.jpg">
												<i class="fa fa-expand"></i>
											</a>
										</div>
									</div>

									<div class="item-slick3" data-thumb="images/product-detail-03.jpg">
										<div class="wrap-pic-w pos-relative">
											<img src="images/product-detail-03.jpg" alt="IMG-PRODUCT">

											<a class="flex-c-m size-108 how-pos1 bor0 fs-16 cl10 bg0 hov-btn3 trans-04" href="images/product-detail-03.jpg">
												<i class="fa fa-expand"></i>
											</a>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
					
					<div class="col-md-6 col-lg-5 p-b-30">
						<div class="p-r-50 p-t-5 p-lr-0-lg">
							<h4 class="mtext-105 cl2 js-name-detail p-b-14">
								Lightweight Jacket
							</h4>

							<span class="mtext-106 cl2">
								$58.79
							</span>

							<p class="stext-102 cl3 p-t-23">
								Nulla eget sem vitae eros pharetra viverra. Nam vitae luctus ligula. Mauris consequat ornare feugiat.
							</p>
							
							<!--  -->
							<div class="p-t-33">
								<div class="flex-w flex-r-m p-b-10">
									<div class="size-203 flex-c-m respon6">
										Size
									</div>

									<div class="size-204 respon6-next">
										<div class="rs1-select2 bor8 bg0">
											<select class="js-select2" name="time">
												<option>Choose an option</option>
												<option>Size S</option>
												<option>Size M</option>
												<option>Size L</option>
												<option>Size XL</option>
											</select>
											<div class="dropDownSelect2"></div>
										</div>
									</div>
								</div>

								<div class="flex-w flex-r-m p-b-10">
									<div class="size-203 flex-c-m respon6">
										Color
									</div>

									<div class="size-204 respon6-next">
										<div class="rs1-select2 bor8 bg0">
											<select class="js-select2" name="time">
												<option>Choose an option</option>
												<option>Red</option>
												<option>Blue</option>
												<option>White</option>
												<option>Grey</option>
											</select>
											<div class="dropDownSelect2"></div>
										</div>
									</div>
								</div>
							</div>

							<!-- Tambahkan input hidden untuk data produk -->
							<input type="hidden" id="product-id" value="<?php echo $kostum['id']; ?>">
							<input type="hidden" id="selected-size" value="">

							<!--  -->
							<div class="flex-w flex-m p-l-100 p-t-40 respon7">
								<div class="flex-m bor9 p-r-10 m-r-11">
									<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 js-addwish-detail tooltip100" data-tooltip="Add to Wishlist">
										<i class="zmdi zmdi-favorite"></i>
									</a>
								</div>

								<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Facebook">
									<i class="fa fa-facebook"></i>
								</a>

								<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Twitter">
									<i class="fa fa-twitter"></i>
								</a>

								<a href="#" class="fs-14 cl3 hov-cl1 trans-04 lh-10 p-lr-5 p-tb-2 m-r-8 tooltip100" data-tooltip="Google Plus">
									<i class="fa fa-google-plus"></i>
								</a>
							</div>
						</div>
					</div>
				</div>
			</div>
		</div>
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
                <a href="/TUGAS_AKHIR_KESYA/login.php" class="btn btn-primary">Login</a>
            </div>
        </div>
    </div>
</div>

<div id="bookingModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Booking Details</h3>
            <button class="close-modal" id="closeBookingModal">&times;</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label for="bookingName">Nama Pemesan</label>
                <input type="text" class="form-control" id="bookingName" placeholder="Masukkan nama pemesan">
            </div>
            <div class="form-group">
                <label>Tanggal yang Dipilih:</label>
                <div id="selectedDatesPreview" style="max-height: 100px; overflow-y: auto; padding: 5px; border: 1px solid #eee; border-radius: 4px;"></div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" id="cancelBooking">Batal</button>
            <button type="button" class="btn btn-primary" id="confirmBooking">Konfirmasi</button>
        </div>
    </div>
</div>

	<!-- Add FullCalendar JS -->
	<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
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

<!--===============================================================================================-->
	<script src="vendor/perfect-scrollbar/perfect-scrollbar.min.js"></script>
	<script>
		$('.js-pscroll').each(function(){
			$(this).css('position','relative');
			$(this).css('overflow','hidden');
			var ps = new PerfectScrollbar(this, {
				wheelSpeed: 1,
				scrollingThreshold: 1000,
				wheelPropagation: false,
			});

			$(window).on('resize', function(){
				ps.update();
			})
		});
	</script>
<!--===============================================================================================-->
	

<script src="js/main.js"></script>

<script>
// Handle back button after adding to cart
if (window.history && window.history.replaceState) {
    // Replace current history entry with the product page URL
    // This prevents the redirect from creating a new history entry
    window.history.replaceState(null, null, window.location.href);
    
    // If we came from index.php, set a flag
    if (document.referrer.indexOf("index.php") > -1) {
        sessionStorage.setItem('fromIndex', 'true');
    }
}

// Show the success message if product was added
<?php if (isset($_SESSION['added_product_name'])): ?>
    $(document).ready(function(){
        var nameProduct = "<?php echo $_SESSION['added_product_name']; ?>";
        swal(nameProduct, "is added to cart !", "success");
        
        // Update cart counter
        $('.icon-header-noti').attr('data-notify', <?php echo getCartCount(); ?>);
        
        <?php unset($_SESSION['added_product_name']); ?>
        
        // If we came from index, modify the history
        if (sessionStorage.getItem('fromIndex') === 'true') {
            sessionStorage.removeItem('fromIndex');
            // Replace current history with index.php
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, null, 'index.php');
            }
        }
    });
<?php endif; ?>

echo "<!-- DEBUG: End of product-detail.php -->";
</script>
<script>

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
        window.location.href = 'transaksi.php';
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
    } else {
        // Redirect ke halaman transaksi untuk semua tipe notifikasi lainnya
        setTimeout(function() {
            window.location.href = 'transaksi.php';
        }, 200);
    }
});

// Function untuk mark notification as read - TAMBAHKAN INI jika belum ada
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
        unreadCount = document.querySelectorAll('.notification-item.unread').length;
    }
    
    // Update desktop notification badge
    if (unreadCount > 0) {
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
    window.location.href = 'transaksi.php';
});

// Handle logout
$(document).on('click', 'a[href="logout.php"]', function(e) {
    e.preventDefault();
    $.ajax({
        url: 'logout.php',
        type: 'GET',
        success: function() {
            window.location.href = 'index.php';
        }
    });
});

$(document).ready(function() {

	var selectedSize = '';
    
    // Handle size selection
    $('.js-select2').on('change', function() {
        selectedSize = $(this).val();
        $('#selected-size-input').val(selectedSize);
        
        var currentStock = <?php echo $kostum['stok']; ?>;
        
        // Enable/disable add to cart button based on size selection AND stock availability
        if (selectedSize && selectedSize !== 'Choose an option') {
            $('.size-required-warning').hide();
            
            if (currentStock <= 0) {
                // Tetap disabled dan tampilkan "Stok Habis" meskipun size sudah dipilih
                $('#add-to-cart-btn').prop('disabled', true).text('Stok Habis').css({
                    'background-color': '#dc3545',
                    'border-color': '#dc3545',
                    'cursor': 'not-allowed'
                });
              
            } else {
                $('#add-to-cart-btn').prop('disabled', false).text('Add to cart');
                $('.stock-warning').remove();
            }
        } else {
            if (currentStock <= 0) {
                // Tetap disabled untuk stok habis
                $('#add-to-cart-btn').prop('disabled', true).text('Stok Habis');
            } else {
                $('#add-to-cart-btn').prop('disabled', true);
            }
            selectedSize = '';
            $('.size-required-warning').show();
        }
    });

	 // Fungsi untuk menangani pengiriman form
	 $('#add-to-cart-form').on('submit', function(e) {
        e.preventDefault();

        // Check stock availability first
        var currentStock = <?php echo $kostum['stok']; ?>;
        if (currentStock <= 0) {
            $('#add-to-cart-btn').prop('disabled', true).text('Stok Habis').css({
                'background-color': '#cccccc',
                'cursor': 'not-allowed',
                'opacity': '0.6'
            });
            $('#quantity-input, #btn-plus, #btn-minus').prop('disabled', true);
            $('.js-select2').prop('disabled', true);
            
          
        }
        
        var selectedSize = $('#selected-size-input').val();
        var quantity = parseInt($('#quantity-input').val()) || 1;

		// Cek apakah user sudah login
        <?php if (!isset($_SESSION['id_user'])): ?>
            $('#loginModal').modal('show');
            return false;
        <?php endif; ?>
        
		if (!selectedSize || selectedSize === 'Choose an option') {
            alert('Silahkan pilih ukuran terlebih dahulu');
            $('.size-required-warning').show();
            return false;
        }
        
        // Validasi quantity
        if (quantity > currentStock) {
            alert('Jumlah yang diminta (' + quantity + ') melebihi stok yang tersedia (' + currentStock + ')');
            return false;
        }

        // Jika semua validasi lolos, kirim form
        $('#add-to-cart-btn').prop('disabled', true).html('Adding...');

        // Ambil data dari form
        var formData = $(this).serialize();
        var productId = $('input[name="product_id"]').val();
        
        // Kirim data via AJAX
        $.ajax({
            url: 'product-detail.php?id=' + productId,
            type: 'POST',
            data: formData,
            success: function(response) {
                // Tampilkan notifikasi sukses
                var productName = $('input[name="product_name"]').val();
                swal(productName + " (Size: " + selectedSize + ")", "is added to cart!", "success");
                
                // Update jumlah item di cart
                $('.icon-header-noti').attr('data-notify', <?php echo getCartCount(); ?>);
                
				$('#add-to-cart-btn').prop('disabled', false).html('Add to cart');

                // Refresh halaman untuk update data
                location.reload();
            },
            error: function(xhr, status, error) {
                swal("Error", "Failed to add product to cart", "error");
                $('#add-to-cart-btn').prop('disabled', false).html('Add to cart');
            }
        });
    });

    // Fungsi untuk update state tombol
    function updateButtonStates() {
		var maxStock = <?php echo $kostum['stok']; ?>;
        var quantityInput = $('#quantity-input');
        var btnPlus = $('#btn-plus');
        var btnMinus = $('#btn-minus')

        var currentValue = parseInt(quantityInput.val()) || 1;
        
        // Disable tombol minus jika quantity = 1
        if (currentValue <= 1) {
            btnMinus.addClass('disabled');
            btnMinus.css('pointer-events', 'none');
            btnMinus.css('opacity', '0.5');
        } else {
            btnMinus.removeClass('disabled');
            btnMinus.css('pointer-events', 'auto');
            btnMinus.css('opacity', '1');
        }
        
        // Disable tombol plus jika quantity >= stok
        if (currentValue >= maxStock) {
            btnPlus.addClass('disabled');
            btnPlus.css('pointer-events', 'none');
            btnPlus.css('opacity', '0.5');
        } else {
            btnPlus.removeClass('disabled');
            btnPlus.css('pointer-events', 'auto');
            btnPlus.css('opacity', '1');
        }
    }

	// Event untuk tombol minus
    $('#btn-minus').on('click', function(e) {
        e.preventDefault();
        var currentValue = parseInt($('#quantity-input').val()) || 1;
        if (currentValue > 1) {
            $('#quantity-input').val(currentValue - 1).trigger('change');
        }
        updateButtonStates();
    });

	// Event untuk tombol plus
    $('#btn-plus').on('click', function(e) {
        e.preventDefault();
        var currentValue = parseInt($('#quantity-input').val()) || 1;
        if (currentValue < <?php echo $kostum['stok']; ?>) {
            $('#quantity-input').val(currentValue + 1).trigger('change');
        }
        updateButtonStates();
    });

    // Event untuk input manual
    $('#quantity-input').on('change input', function() {
        var value = parseInt($(this).val()) || 1;
        var maxStock = <?php echo $kostum['stok']; ?>;
        
        if (value < 1) {
            value = 1;
        } else if (value > maxStock) {
            value = maxStock;
        }
        
        $(this).val(value);
        updateButtonStates();
    });

    // Inisialisasi awal
    updateButtonStates();


    // Check stok saat halaman dimuat
    var currentStock = <?php echo $kostum['stok']; ?>;
    if (currentStock <= 0) {
        $('#add-to-cart-btn').prop('disabled', true).text('Stok Habis').css({
            'background-color': '#dc3545',
            'border-color': '#dc3545',
            'cursor': 'not-allowed'
        });
        // Disable quantity input dan tombol +/- TAPI BIARKAN size selector tetap aktif
        $('#quantity-input, #btn-plus, #btn-minus').prop('disabled', true);
        
       
    } else {
        $('#add-to-cart-btn').prop('disabled', true);
    }
});
</script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar');
	var bookedDates = <?php echo json_encode($bookedDates); ?>;
    var selectedDates = [];
    var isSelectingDates = false;
	var productId = <?php echo $kostum['id']; ?>;
   
    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        headerToolbar: {
            left: 'prev',
            center: 'title',
            right: 'next'
        },
        height: 'auto',
        dayMaxEvents: true,
        validRange: {
            start: new Date() // Only show current and future dates
        },
		events: function(fetchInfo, successCallback, failureCallback) {
            // Format bookedDates menjadi format event untuk FullCalendar
            var events = bookedDates.map(function(date) {
                return {
                    title: 'Booked',
                    start: date,
                    allDay: true,
                    display: 'background',
                    backgroundColor: '#ff4d4d',
                    className: 'fc-event-booked'
                };
            });
            successCallback(events);
        },
		dayCellDidMount: function(info) {
            if (info.date < new Date()) {
                info.el.classList.add('fc-day-disabled');
            }
        }
    });
    
    calendar.render();


    // Tampilkan modal booking
    function showBookingModal() {
        if (!selectedDates || selectedDates.length === 0) return;
        
        $('#confirmBooking').off('click').on('click', confirmBooking);

        // Format dates for display
        var formattedDates = selectedDates.map(function(date) {
            var d = new Date(date);
            return d.toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
        });
        
        // Update the preview in the modal
        $('#selectedDatesPreview').html(
            formattedDates.map(function(date) {
                return '<div class="selected-date-item">' + date + '</div>';
            }).join('')
        );
        
        // Show the modal
        $('#bookingModal').css('display', 'flex');
        $('#bookingName').focus();
    }
    
    // Konfirmasi booking
    function confirmBooking() {
        var bookingName = $('#bookingName').val().trim();
        
        if (!bookingName) {
            alert('Harap masukkan nama pemesan');
            return;
        }

        if (!selectedDates || selectedDates.length === 0) {
            alert('Silakan pilih setidaknya satu tanggal');
            return;
        }
        
        $('#confirmBooking').prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i> Memproses...');
        
        var bookingData = {
            product_id: productId,
            booked_by: bookingName,
            dates: selectedDates
        };

        $.ajax({
            url: 'save_unavailable_dates.php',
            method: 'POST',
            contentType: 'application/json',
            data: JSON.stringify(bookingData),
            dataType: 'json',
            success: function(response) {
                if (response && response.status === 'success') {
                    swal('Booking Berhasil', 'Booking telah berhasil disimpan!', 'success');
                    $('#bookingModal').hide();
                    
                    // Refresh kalender untuk menampilkan tanggal yang baru dibooking
                    calendar.refetchEvents();
                    
                    selectedDates = [];
                    $('.fc-day-selected').removeClass('fc-day-selected');
                    $('.booking-btn-container').hide();
                    $('#bookingName').val('');
                } else {
                    alert(response?.message || 'Gagal menyimpan booking');
                }
                $('#confirmBooking').prop('disabled', false).html('Konfirmasi');
            },
            error: function(xhr, status, error) {
                console.error('Error booking:', error, xhr.responseText);
                let errorMsg = 'Terjadi kesalahan saat menyimpan booking';
                try {
                    const response = JSON.parse(xhr.responseText);
                    if (response && response.message) {
                        errorMsg = response.message;
                    }
                } catch (e) {
                    console.error("Error parsing response:", e);
                }
                alert(errorMsg);
                $('#confirmBooking').prop('disabled', false).html('Konfirmasi');
            }
        });
    }

	function showProviderMessage() {
		alert('Maaf, sebagai penyedia layanan Anda tidak dapat menambahkan produk ke keranjang. Fitur ini hanya tersedia untuk penyewa.');
	}

	$(document).ready(function() {
		<?php if ($isProvider): ?>
		// Disable functionality untuk penyedia
		$('.js-select2').prop('disabled', true).css('opacity', '0.5');
		$('#add-to-cart-form input, #add-to-cart-form select').not('[type="hidden"]').prop('disabled', true);
		
		// Override cart functions
		$('.js-show-cart').off('click').on('click', function(e) {
			e.preventDefault();
			showProviderMessage();
		});
		<?php endif; ?>
		
		// ... existing JavaScript code ...
	});

    // Close modal handlers
    $('#closeBookingModal, #cancelBooking').on('click', function() {
        $('#bookingModal').hide();
    });

    // Allow pressing Enter in the name field to confirm
    $('#bookingName').on('keypress', function(e) {
        if (e.which === 13) {
            confirmBooking();
        }
    });
});

function checkBlacklistStatus() {
    // Hanya cek jika user sudah login
    <?php if (isset($_SESSION['id_user']) && isset($_SESSION['id_level']) && $_SESSION['id_level'] == '4'): ?>
    
    fetch('check_blacklist_status.php', {
        method: 'GET',
        credentials: 'same-origin'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.blacklisted) {
            // Tampilkan modal/alert
            showBlacklistAlert(data.message);
        }
    })
    .catch(error => {
        console.error('Error checking blacklist status:', error);
    });
    
    <?php endif; ?>
}

// Function untuk menampilkan alert blacklist
function showBlacklistAlert(message) {
    // Buat modal overlay
    const overlay = document.createElement('div');
    overlay.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0, 0, 0, 0.5);
        display: flex;
        justify-content: center;
        align-items: center;
        z-index: 10000;
    `;

    // Buat modal content
    const modal = document.createElement('div');
    modal.style.cssText = `
        background: white;
        padding: 30px;
        border-radius: 10px;
        max-width: 400px;
        text-align: center;
        box-shadow: 0 4px 20px rgba(0, 0, 0, 0.3);
    `;

    modal.innerHTML = `
        <h3 style="color: #e74c3c; margin-bottom: 20px;">
            <i class="fa fa-exclamation-triangle" style="margin-right: 10px;"></i>
            Akun Diblokir
        </h3>
        <p style="margin-bottom: 25px; line-height: 1.5;">${message}</p>
        <button id="blacklist-ok-btn" style="
            background-color: #e74c3c;
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            font-weight: bold;
        ">OK</button>
    `;

    overlay.appendChild(modal);
    document.body.appendChild(overlay);

    // Handle OK button click
    document.getElementById('blacklist-ok-btn').addEventListener('click', function() {
        // Redirect ke halaman utama sebagai pengunjung
        window.location.href = 'index.php';
    });

    // Prevent clicking outside to close
    overlay.addEventListener('click', function(e) {
        if (e.target === overlay) {
            e.preventDefault();
            e.stopPropagation();
        }
    });
}

// Jalankan pengecekan saat halaman dimuat
document.addEventListener('DOMContentLoaded', function() {
    checkBlacklistStatus();
});

// Jalankan pengecekan secara berkala (setiap 30 detik)
setInterval(function() {
    checkBlacklistStatus();
}, 30000);

console.log('Product Detail Page Debug Info:');
console.log('Product ID from URL:', <?php echo isset($_GET['id']) ? $_GET['id'] : 'null'; ?>);
console.log('Product data loaded:', <?php echo isset($kostum) && $kostum ? 'true' : 'false'; ?>);
<?php if (isset($kostum) && $kostum): ?>
console.log('Product name:', '<?php echo addslashes($kostum['judul_post']); ?>');
console.log('Product status:', '<?php echo addslashes($kostum['status'] ?? 'unknown'); ?>');
<?php endif; ?>

// Check for PHP errors
window.addEventListener('load', function() {
    console.log('Page loaded successfully');
});

</script>

<style>
/* Fix untuk rating stars yang berubah saat hover */
.wrap-rating i.zmdi-star {
    color: #ffc107 !important;
}

.wrap-rating i.zmdi-star-outline {
    color: #e0e0e0 !important;
}

/* Override hover effects */
.wrap-rating:hover i.zmdi-star,
.wrap-rating i.zmdi-star:hover {
    color: #ffc107 !important;
}

.wrap-rating:hover i.zmdi-star-outline,
.wrap-rating i.zmdi-star-outline:hover {
    color: #e0e0e0 !important;
}

/* Disable pointer events completely */
.wrap-rating,
.wrap-rating * {
    pointer-events: none !important;
    cursor: default !important;
}
</style>

</body>

</html>