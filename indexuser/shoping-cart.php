
<?php
session_name('penyewa_session');
session_start();
if (!isset($_SESSION['terms_accepted'])) {
    $_SESSION['terms_accepted'] = false;
}

if (isset($_SESSION['id_user']) && !$_SESSION['terms_accepted']) {
    // Terms modal akan ditampilkan melalui JavaScript
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    die("Session failed to start.");
}

require_once 'cart_functions.php';

require_once 'check_blacklist.php';
redirectIfBlacklisted($_SESSION['id_user']);


$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set timezone
date_default_timezone_set('Asia/Jakarta');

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
            'title' => 'Selamat Datang!',
            'message' => 'Belum ada notifikasi untuk Anda.',
            'type' => 'info',
            'is_read' => 1,
            'id_transaksi' => null,
            'created_at' => date('Y-m-d H:i:s'),
            'time_ago' => 'Baru saja',
            'class' => 'info',
            'icon' => 'fa-info-circle'
        ]];
    }
    
    try {
        checkAndCreateDueNotifications($conn, $userId);
        checkAndCreateOverdueNotifications($conn, $userId);
        
        // Hapus notifikasi yang sudah lebih dari 2 minggu (jalankan di background)
        cleanupOldNotifications($conn, $userId);
        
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
        
    } catch (Exception $e) {
        error_log("Error in getPenyewaNotifications: " . $e->getMessage());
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

// Handle checkout process
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['checkout'])) {

	
	 // Update cart quantities from form before checkout
    if (isset($_POST['quantity']) && is_array($_POST['quantity'])) {
		foreach ($_POST['quantity'] as $cartKey => $quantity) {
			if ($quantity > 0) {
				// Extract product_id and size from form data
				$productId = $_POST['product_id'][$cartKey];
				$size = $_POST['size'][$cartKey];
				updateCartQuantity($productId, $quantity, $size);
			} else {
				$productId = $_POST['product_id'][$cartKey];
				$size = $_POST['size'][$cartKey];
				removeFromCart($productId, $size);
			}
		}
	}

    // Pastikan keranjang tidak kosong
    if (!empty(getCartItems())) {
		if (!isset($_SESSION['id_user'])) {
            die("Error: User not logged in or session expired.");
        }
        $id_user = $_SESSION['id_user'];

		function generateUniqueTransactionId() {
            // Format: 3 huruf random + 3 angka random
            $letters = '';
            $numbers = '';
            
            // Generate 3 huruf random
            for ($i = 0; $i < 3; $i++) {
                $letters .= chr(rand(65, 90)); // A-Z
            }
            
            // Generate 3 angka random
            for ($i = 0; $i < 3; $i++) {
                $numbers .= rand(0, 9);
            }
            
            return $letters . $numbers;
        }

        // Generate unique transaction ID and check if it exists
        do {
            $unique_transaction_id = generateUniqueTransactionId();
            $check_query = "SELECT COUNT(*) as count FROM transaksi WHERE id_transaksi = ?";
            $check_stmt = $conn->prepare($check_query);
            $check_stmt->bind_param("s", $unique_transaction_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            $exists = $check_result->fetch_assoc()['count'] > 0;
        } while ($exists);

		$getUsernameQuery = "SELECT 
			COALESCE(up.username, CONCAT('User_', ?)) as username
			FROM user_profiles up 
			WHERE up.user_id = ?
			UNION ALL
			SELECT CONCAT('User_', ?) as username
			WHERE NOT EXISTS (SELECT 1 FROM user_profiles WHERE user_id = ?)
			LIMIT 1";
        $stmtUsername = $conn->prepare($getUsernameQuery);

		if (!$stmtUsername) {
			throw new Exception("Error preparing username query: " . $conn->error);
		}

        $stmtUsername->bind_param("iiii", $id_user, $id_user, $id_user, $id_user);
		$stmtUsername->execute();
		$usernameResult = $stmtUsername->get_result();
		$usernameData = $usernameResult->fetch_assoc();
        
        $username_penyewa = $usernameData ? $usernameData['username'] : 'User_' . $id_user;

		$nama_lengkap = $username_penyewa;
        $nomor_hp = $conn->real_escape_string($_POST['nomor_hp']);
        $email = $conn->real_escape_string($_POST['email']);
        $payment_account = $conn->real_escape_string($_POST['payment_account']);
        $user_bank = $conn->real_escape_string($_POST['user_bank']);
        $user_account_number = $conn->real_escape_string($_POST['user_account_number']);

		$grandTotal = 0;
        $cartItemsWithDetails = []; // Array untuk menyimpan detail item cart
    
        foreach (getCartItems() as $cartKey => $item) {
			$productId = $item['product_id'];
			$quantity = $item['quantity'];
			$size = $item['size'];
			
			$query = "SELECT f.id, f.judul_post, f.harga_sewa, f.jumlah_hari, 
                                             SUBSTRING_INDEX(f.foto_kostum, ',', 1) AS foto_kostum,
                                             t.name AS nama_toko, t.username AS username_toko
                                      FROM form_katalog f
                                      LEFT JOIN data_toko t ON f.id_user = t.id_user
                                      WHERE f.id = ?";
			$stmt = $conn->prepare($query);
			$stmt->bind_param("i", $productId);
			$stmt->execute();
			$result = $stmt->get_result();
			$product = $result->fetch_assoc();
			
			if ($product) {
				$hargaSatuan = $product['harga_sewa'];
				$totalHargaItem = $hargaSatuan * $quantity; // Total harga per item (harga satuan x quantity)
				$grandTotal += $totalHargaItem; // Tambahkan ke grand total
				
				// Simpan detail untuk debugging dan penyimpanan ke database
				$cartItemsWithDetails[$cartKey] = [
					'product_id' => $productId,
					'quantity' => $quantity,
					'size' => $size,
					'harga_satuan' => $hargaSatuan,
					'total_harga_item' => $totalHargaItem,
					'nama_kostum' => $product['judul_post']
				];
			}
		}

		$paymentProofPath = '';
		if (isset($_FILES['payment_proof']) && $_FILES['payment_proof']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'payment_proofs/';
            
            // Buat direktori jika belum ada
            if (!file_exists($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            
            // Validasi file
            $allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];
            $fileType = $_FILES['payment_proof']['type'];
            $fileExt = strtolower(pathinfo($_FILES['payment_proof']['name'], PATHINFO_EXTENSION));

			// Validasi ekstensi dan type
            $allowedExts = ['jpg', 'jpeg', 'png', 'pdf'];
            if (!in_array($fileExt, $allowedExts)) {
                die("Format file tidak diizinkan. Hanya JPG, PNG, dan PDF yang diperbolehkan.");
            }
            
			// Validasi ukuran file (maksimal 2MB)
            if ($_FILES['payment_proof']['size'] > 2 * 1024 * 1024) {
                die("Ukuran file terlalu besar. Maksimal 2MB.");
            } 

            // Generate nama file unik dengan timestamp
            $fileName = date('Y-m-d_H-i-s') . '_' . uniqid() . '.' . $fileExt;
            $targetPath = $uploadDir . $fileName;
            
            // Pindahkan file
            if (move_uploaded_file($_FILES['payment_proof']['tmp_name'], $targetPath)) {
                $paymentProofPath = $targetPath;
            } else {
                die("Gagal mengupload bukti pembayaran. Error: " . error_get_last()['message']);
            }
        } else {
             $uploadError = $_FILES['payment_proof']['error'] ?? 'File tidak ada';
            die("Bukti pembayaran harus diupload. Error code: " . $uploadError);
        }

		$conn->begin_transaction();
		
		try {
			
			$query = "INSERT INTO transaksi (
                id_transaksi, id_user, nama_lengkap, nomor_hp, email,
                total_harga, payment_account, user_bank, user_account_number, 
                payment_proof_path, status_validasi, tanggal_transaksi
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
			
			$stmt = $conn->prepare($query);
            if (!$stmt) {
                throw new Exception("Prepare failed for main transaction: " . $conn->error);
            }

			$status_validasi = 'pending';
            $stmt->bind_param(
                "sisssdsssss", 
                $unique_transaction_id, $id_user, $nama_lengkap, $nomor_hp, $email,
                $grandTotal, $payment_account, $user_bank, $user_account_number,
                $paymentProofPath, $status_validasi
            );

			if (!$stmt->execute()) {
				throw new Exception("Gagal menyimpan transaksi: " . $stmt->error);
			}
			
			// Simpan item transaksi
			foreach ($cartItemsWithDetails as $cartKey => $itemDetail) {
				$booking_dates = isset($_POST['booking_dates'][$itemDetail['product_id']]) ? 
					$conn->real_escape_string($_POST['booking_dates'][$itemDetail['product_id']]) : '';
				
				$query = "INSERT INTO transaksi_items (
					id_transaksi, id_produk, quantity, harga_satuan, subtotal, tanggal_peminjaman, size, status_item
				) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
				
				$stmt = $conn->prepare($query);
				if (!$stmt) {
                    throw new Exception("Prepare failed for transaction items: " . $conn->error);
                }

				$status_item = 'pending';
				
				$stmt->bind_param(
                    "siiddsss", 
                    $unique_transaction_id, 
                    $itemDetail['product_id'],        // Gunakan dari $itemDetail
                    $itemDetail['quantity'],          // Gunakan dari $itemDetail
                    $itemDetail['harga_satuan'],      // Gunakan dari $itemDetail
                    $itemDetail['total_harga_item'],  // Gunakan dari $itemDetail sebagai subtotal
                    $booking_dates,                   // Tanggal peminjaman
                    $itemDetail['size'],              // Size dari $itemDetail
                    $status_item                      // Status item
                );
				
				if (!$stmt->execute()) {
					throw new Exception("Gagal menyimpan item transaksi: " . $stmt->error);
				}
			}
			
			// Commit transaksi jika semua berhasil
			$conn->commit();
			
			// Kosongkan keranjang
			clearCart();
			
			// Redirect ke halaman konfirmasi
			
			$_SESSION['show_success_modal'] = true;
			$_SESSION['transaction_id'] = $unique_transaction_id;
			$_SESSION['total_amount'] = $grandTotal;

			// Redirect ke halaman konfirmasi terpisah
			header("Location: checkout_success.php");
			exit();
			
		} catch (Exception $e) {
			// Rollback jika terjadi error
			$conn->rollback();
			
			// Hapus file bukti pembayaran jika sudah diupload
			if ($paymentProofPath && file_exists($paymentProofPath)) {
				unlink($paymentProofPath);
			}
			
			// Tampilkan pesan error
			$error = "Terjadi kesalahan saat memproses transaksi: " . $e->getMessage();
			echo "<div class='alert alert-danger'>$error</div>";
		}
    }
}

// Handle cart actions
if (isset($_GET['action'])) {
    switch ($_GET['action']) {
        case 'remove':
            if (isset($_GET['id'])) {
                $size = isset($_GET['size']) ? $_GET['size'] : '';
                removeFromCart($_GET['id'], $size);
            }
            // Redirect back to shopping cart
            header("Location: shoping-cart.php");
            exit();
            break;
        case 'clear':
            clearCart();
            // Redirect back to shopping cart
            header("Location: shoping-cart.php");
            exit();
            break;
    }
}

$grandTotal = 0;
foreach (getCartItems() as $cartKey => $item) {
    $productId = $item['product_id'];
    $quantity = $item['quantity'];
    
    $query = "SELECT f.id, f.judul_post, f.harga_sewa, f.jumlah_hari, 
                 SUBSTRING_INDEX(f.foto_kostum, ',', 1) AS foto_kostum,
                 t.name AS nama_toko, t.username AS username_toko
          FROM form_katalog f
          LEFT JOIN data_toko t ON f.id_user = t.id_user
          WHERE f.id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    $product = $result->fetch_assoc();
    
    if ($product) {
        $subtotal = $product['harga_sewa'] * $quantity;
        $grandTotal += $subtotal;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
	<title>Shoping Cart</title>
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
	<link rel="stylesheet" type="text/css" href="vendor/perfect-scrollbar/perfect-scrollbar.css">
<!--===============================================================================================-->
	<link rel="stylesheet" type="text/css" href="css/util.css">
	<link rel="stylesheet" type="text/css" href="css/main.css">
	<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css">
<!--===============================================================================================-->

<style>
.cart-section {
    margin: 2rem 0;
}

.cart-totals-container {
    width: 100%;
    margin: 0 auto;
    /* Hapus margin kiri dan kanan yang berlebihan */
    margin-left: 0 !important;
    margin-right: 0 !important;
    padding-right: 50px;
}

/* Untuk responsive design */
@media (max-width: 1199px) {
    .cart-totals-container {
        padding-right: 15px;
    }
}

@media (max-width: 768px) {
    .cart-totals-container {
        padding-right: 15px;
        padding-left: 15px;
    }
    
    .wrap-table-shopping-cart {
        border-width: 2px;
    }
}

/* Pastikan container pembungkus Cart Totals mengikuti lebar tabel */
.col-12.m-lr-auto .m-l-25.m-r--38.m-lr-0-xl {
    /* Container ini akan otomatis mengikuti lebar yang sama dengan tabel */
}

/* Improved styling for cart totals section */
.cart-totals {
    border-radius: 10px;
    box-shadow: 0 0 15px rgba(0, 0, 0, 0.05);
}

/* Input fields styling */
.cart-totals input,
.cart-totals select,
.cart-totals textarea {
    transition: all 0.3s;
    border-radius: 4px;
}

.cart-totals input:focus,
.cart-totals select:focus,
.cart-totals textarea:focus {
    border-color: #717fe0;
    box-shadow: 0 0 0 0.2rem rgba(113, 127, 224, 0.25);
}

/* Section dividers */
.section-divider {
    border-bottom: 1px solid #e6e6e6;
    margin: 15px 0;
    padding-bottom: 15px;
}

/* File upload button styling */
.file-upload-btn {
    display: flex;
    align-items: center;
    background-color: #f8f9fa;
    border: 1px solid #ced4da;
    border-radius: 4px;
    padding: 8px 15px;
    transition: all 0.3s;
}

.file-upload-btn:hover {
    background-color: #e9ecef;
}

/* Preview container */
.preview-container {
    margin-top: 10px;
    padding: 10px;
    border: 1px dashed #ced4da;
    border-radius: 4px;
    text-align: center;
}

/* Make checkout button stand out */
.checkout-btn {
    transition: all 0.3s;
}

.checkout-btn:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
}	

/* Style untuk form rekening bank */
.bank-info-section {
    background: white;
    border-radius: 8px;
    padding: 20px;
    margin-bottom: 20px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}

.bank-info-section h4 {
    font-size: 18px;
    color: #333;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 1px solid #eee;
}

.bank-option {
    display: flex;
    align-items: center;
    padding: 10px;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 10px;
    cursor: pointer;
    transition: all 0.3s;
}

.bank-option:hover {
    border-color: #717fe0;
    background-color: #f8f9fe;
}

.bank-option.active {
    border-color: #717fe0;
    background-color: #f0f4ff;
}

.bank-logo {
    width: 40px;
    margin-right: 15px;
}

.bank-details {
    flex-grow: 1;
}

.bank-name {
    font-weight: 500;
    margin-bottom: 5px;
}

.account-number {
    font-size: 14px;
    color: #666;
}

/* Input number tanpa spinner */
input[type=number]::-webkit-inner-spin-button, 
input[type=number]::-webkit-outer-spin-button { 
    -webkit-appearance: none;
    margin: 0;
}

input[type=number] {
    -moz-appearance: textfield;
}
/* Modal Overlay */
.modal-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background-color: rgba(0,0,0,0.5);
    z-index: 9999; /* Pastikan lebih tinggi dari navbar */
    justify-content: center;
    align-items: center;
    overflow-y: auto; /* Untuk scroll jika konten terlalu panjang */
    padding: 20px;
}

.modal-content {
    background: white;
    padding: 20px;
    border-radius: 8px;
    width: 95%;
    max-width: 800px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    margin-top: 60px; /* Beri jarak dari navbar */
}

/* Calendar Styling */
#bookingCalendar {
    width: 100%;
    font-family: 'Poppins', sans-serif;
    font-size: 14px;
}

.fc .fc-toolbar {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
}



.fc .fc-toolbar-title {
    font-size: 1.1em;
    margin: 0;
}

.fc .fc-button {
    background: #717fe0;
    border: none;
    padding: 5px 10px;
    font-size: 0.8em;
    height: auto;
    line-height: 1.5;
}

.fc .fc-button:hover {
    background: #4a5bd1;
}

.fc .fc-view-harness {
    min-height: 300px;
}

.fc-daygrid-day {
    padding: 2px;
}

.fc-daygrid-day-number {
    font-size: 0.9em;
    padding: 2px;
}

.fc-day-disabled {
    background-color: #f9f9f9;
    color: #ccc;
}

.fc-day-booked {
    background-color: rgba(255, 77, 77, 0.1);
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

.fc-day-selected {
    background-color: rgba(113, 127, 224, 0.2);
}

.selected-dates-container {
    margin-top: 15px;
    padding: 10px;
    background: #f8f9fa;
    border-radius: 4px;
}

.selected-dates-container h4 {
    margin: 0 0 10px 0;
    font-size: 0.9em;
    color: #333;
}

.selected-date-badge {
    display: inline-block;
    background: #717fe0;
    color: white;
    padding: 3px 8px;
    border-radius: 3px;
    margin: 2px;
    font-size: 0.8em;
}

.fc-event-booked,
.fc-event-booked-with-name {
    background-color: #ff4d4d !important;
    border-color: #ff4d4d !important;
    color: white !important;
    pointer-events: none !important;
    cursor: not-allowed !important;
}

.fc-day-disabled {
    background-color: #f9f9f9 !important;
    color: #ccc !important;
    pointer-events: none !important;
}

.fc-day-selected {
    background-color: rgba(113, 127, 224, 0.2) !important;
}

.column-3-5 {
    width: 10%;
    min-width: 80px;
    text-align: center;
}

.column-0-5 {
    width: 12%;
    min-width: 100px;
    text-align: center;
    padding: 15px 8px;
}

.table-shopping-cart .column-1 {
    padding-right: 5px !important; /* Kurangi padding kanan foto */
    vertical-align: middle;
}

.table-shopping-cart .column-2 {
    padding-left: 5px !important; /* Kurangi padding kiri nama */
    vertical-align: middle;
}

.table-shopping-cart td.column-0-5 .shop-info-cart .shop-name {
    display: block;
    margin-top: 46px !important; 
}

/* CSS BARU (Blok 2): 
   Ini untuk mengatur JARAK KECIL antara 'name' dan 'username' agar rapat.
   Ubah '4px' jika ingin sedikit lebih jauh atau lebih dekat.
*/
.table-shopping-cart td.column-0-5 .shop-info-cart .shop-username {
    display: block;
    margin-top: 4px !important; 
}

.how-itemcart1 img {
    max-width: 60px !important; /* Batasi lebar gambar */
    max-height: 60px !important; /* Batasi tinggi gambar */
    width: auto !important;
    height: auto !important;
    object-fit: cover;
    border-radius: 4px;
    margin: 0 !important;
    padding: 0 !important;
}

/* Container gambar */
.how-itemcart1 {
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 !important;
    padding: 0 !important;
}

/* Styling nama produk agar lebih compact */
.table-shopping-cart .column-2 a {
    line-height: 1.3 !important;
    margin: 0 !important;
    padding: 0 !important;
    display: block;
    word-wrap: break-word;
}

/* TAMBAH CSS BARU ini (yang belum ada): */

/* Kurangi spacing antar kolom secara global */


/* Ove

/* Header tabel */
.table-shopping-cart .table_head th:nth-child(2) {
    width: 6% !important;
    min-width: 60px !important;
    max-width: 60px !important;
}

.table-shopping-cart .table_head th:nth-child(3) {
    width: 22% !important;
    min-width: 150px !important;
}

@media (max-width: 768px) {
    .table-shopping-cart .column-1 {
        padding-right: 3px !important;
    }
    
    .table-shopping-cart .column-2 {
        padding-left: 3px !important;
    }
    
    .how-itemcart1 img {
        max-width: 50px !important;
        max-height: 50px !important;
    }
}

/* Untuk tablet */
@media (min-width: 769px) and (max-width: 1024px) {
    .table-shopping-cart .column-1 {
        padding-right: 6px !important;
    }
    
    .table-shopping-cart .column-2 {
        padding-left: 6px !important;
    }
}

/* Pastikan tidak ada margin tambahan yang mengganggu */
.table-shopping-cart .column-1,
.table-shopping-cart .column-2 {
    border-spacing: 0;
    border-collapse: collapse;
}

.column-3 {
    width: 15%;
    min-width: 100px;
}

.column-3-5 {
    width: 10%;
    min-width: 80px;
}

.column-4 {
    width: 8%;
    min-width: 70px;
}

.column-5 {
    width: 12%;
    min-width: 90px;
    text-align: center;
    vertical-align: middle;
    padding: 15px 8px;
}

.column-6 {
    width: 12%;
    min-width: 100px;
    text-align: center;
    vertical-align: middle;
    padding: 15px 8px;
}

.column-7 {
    width: 8%;
    min-width: 70px;
    text-align: center;
    vertical-align: middle;
    padding: 15px 8px;
    height: auto; /* Pastikan height mengikuti content */
}

.total-price-container {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: 60px;
    text-align: center;
}

/* Container untuk action button */
.action-container {
    display: flex;
    flex-direction: column; /* Sama dengan booking-container */
    align-items: center;
    justify-content: center;
    min-height: 60px;
    height: 60px;
    gap: 8px; /* Sama dengan booking-container */
}

.booking-container,
.action-container,
.total-price-container {
    min-height: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.table-shopping-cart .column-6 .booking-container,
.table-shopping-cart .column-7 .action-container {
    min-height: 60px;
    height: 60px;
    display: flex;
    align-items: center;
    justify-content: center;
    position: relative;
}

.table-shopping-cart .column-6 .booking-container {
    flex-direction: column;
    gap: 8px;
}

.table-shopping-cart .column-7 .action-container {
    flex-direction: row;
    margin-top: -20px !important; /* Horizontal untuk action button */
}

/* Force center alignment untuk button */
.table-shopping-cart .select-dates-btn,
.table-shopping-cart .action-btn {
    margin: 0 !important;
    position: relative;
    top: 0 !important;
    transform: none !important;
}

/* Styling untuk tombol remove */
.action-btn {
    min-width: 70px;
    padding: 8px 12px !important;
    font-size: 12px !important;
    line-height: 1.2 !important;
    white-space: nowrap;
    border-radius: 4px;
    position: relative;
    top: -50px !important; /* Geser ke atas 15px */
}

.action-btn,
.table-shopping-cart .action-btn {
    background-color: #800000 !important; /* Maroon */
    border: 2px solid #800000 !important;
    color: #ffffff !important; /* Putih untuk kontras yang baik */
    transition: all 0.3s ease !important;
}

/* Hover effect untuk tombol remove */
.action-btn:hover,
.table-shopping-cart .action-btn:hover {
    background-color: #a00000 !important; /* Maroon lebih terang saat hover */
    border-color: #a00000 !important;
    color: #ffffff !important;
    transform: translateY(-1px);
    box-shadow: 0 4px 8px rgba(128, 0, 0, 0.3);
}

/* Focus state untuk accessibility */
.action-btn:focus,
.table-shopping-cart .action-btn:focus {
    background-color: #800000 !important;
    border-color: #800000 !important;
    color: #ffffff !important;
    outline: 2px solid rgba(128, 0, 0, 0.5);
    outline-offset: 2px;
}

/* Active state */
.action-btn:active,
.table-shopping-cart .action-btn:active {
    background-color: #600000 !important; /* Maroon lebih gelap saat diklik */
    border-color: #600000 !important;
    color: #ffffff !important;
    transform: translateY(0);
}

/* Pastikan text tetap terbaca dengan baik */
.action-btn .stext-101,
.table-shopping-cart .action-btn .stext-101 {
    color: #ffffff !important;
    font-weight: 600 !important;
    text-shadow: none !important;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .action-btn,
    .table-shopping-cart .action-btn {
        background-color: #800000 !important;
        border-color: #800000 !important;
        color: #ffffff !important;
        font-size: 11px !important;
        padding: 6px 10px !important;
    }
    
    .action-btn:hover,
    .table-shopping-cart .action-btn:hover {
        background-color: #a00000 !important;
        border-color: #a00000 !important;
    }
}

/* Override any conflicting bg8 class */
.bg8.action-btn,
.table-shopping-cart .bg8.action-btn {
    background-color: #800000 !important;
    border-color: #800000 !important;
}

.bg8.action-btn:hover,
.table-shopping-cart .bg8.action-btn:hover {
    background-color: #a00000 !important;
    border-color: #a00000 !important;
}

.compact-notice-wrapper {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border: 2px solid #f39c12;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(243, 156, 18, 0.2);
    margin-bottom: 15px;
    /* Hapus margin yang sudah ada dan biarkan container yang mengatur */
}

/* Untuk responsive design - pastikan menyesuaikan ukuran layar seperti tabel */
@media (max-width: 1199px) {
    .compact-notice-wrapper {
        /* Container akan mengatur margin secara otomatis */
    }
}

.booking-container {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    min-height: 60px;
    height: 60px;
    gap: 8px;
}

/* Styling tombol pilih tanggal */
.select-dates-btn {
    min-width: 90px;
    padding: 8px 12px !important;
    font-size: 12px !important;
    line-height: 1.2 !important;
    white-space: nowrap;
    border-radius: 4px;
}

/* Status tanggal yang dipilih */
.booking-status {
    text-align: center;
    max-width: 100%;
    word-wrap: break-word;
    font-size: 11px;
    line-height: 1.3;
}

.booking-status small {
    display: block;
    color: #666;
    font-size: 10px;
    margin-top: 2px;
}


.shop-info-cart {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    min-height: 60px;
}

.table-shopping-cart td.column-0-5 {
    display: flex !important;
    align-items: center !important;     /* center secara vertikal */
    justify-content: flex-start !important; /* rata kiri */
    padding-left: 6px !important;
}

/* Pastikan konten di dalamnya tidak memiliki margin/padding yang mengganggu */
.table-shopping-cart td.column-0-5 .shop-info-cart,
.table-shopping-cart td.column-0-5 .shop-info-cart > * {
    margin: 0 !important;
    padding: 0 !important;
}

/* Pada layar kecil tetap center agar rapi */
@media (max-width: 576px) {
    .table-shopping-cart td.column-0-5 {
        justify-content: center !important;
        text-align: center !important;
        padding-left: 0 !important;
    }
}

.table-shopping-cart .column-0-5 .shop-info-cart {
    height: 100%;                /* isi mengisi tinggi cell agar bisa disejajarkan */
    min-height: 60px;            /* tetap jaga ukuran minimum */
    display: flex;
    flex-direction: column;
    justify-content: center;     /* centering vertikal */
    align-items: flex-start;     /* align kiri */
    text-align: left;
    padding-left: 6px;
    margin: 0;                   /* hilangkan margin yang mengganggu */
}

/* Pastikan tidak ada margin default di anaknya */
.table-shopping-cart .column-0-5 .shop-info-cart > * {
    margin: 0;
}

/* Sedikit penyesuaian tampilan username */
.table-shopping-cart .column-0-5 .shop-info-cart .shop-username {
    font-size: 11px;
    color: #666;
}

.table-shopping-cart td.column-0-5 > .shop-info-cart {
    display: flex !important;
    flex-direction: column !important;
    justify-content: center !important;   /* vertikal center */
    align-items: flex-start !important;    /* rata kiri */
    text-align: left !important;
    padding-left: 6px !important;
    margin: 0 !important;
}

/* pastikan anaknya tidak punya margin/padding yg mengganggu */
.table-shopping-cart td.column-0-5 > .shop-info-cart > * {
    margin: 0 !important;
    padding: 0 !important;
}

/* fallback, sedikit koreksi vertikal pada desktop jika masih perlu */
@media (min-width: 768px) {
    .table-shopping-cart td.column-0-5 > .shop-info-cart {
        /* tambahkan sedikit offset jika konten masih terasa 'naik' */
        transform: translateY(2px);
    }
}

/* pada layar kecil tetap center agar rapi */
@media (max-width: 576px) {
    .table-shopping-cart td.column-0-5 > .shop-info-cart {
        align-items: center !important;
        text-align: center !important;
        padding-left: 0 !important;
        transform: none !important;
    }
}

.table-shopping-cart .shop-info-cart {
    flex-direction: column;
    align-items: flex-start;   /* kiri */
    justify-content: center;   /* vertikal center */
    text-align: left;
    padding-left: 6px;
}

.table-shopping-cart .shop-info-cart .shop-name {
    margin-bottom: 2px;
}

.table-shopping-cart .shop-info-cart .shop-username {
    font-size: 11px;
    color: #666;
}

/* Kembali center pada layar kecil agar rapi */
@media (max-width: 576px) {
    .table-shopping-cart .shop-info-cart {
        align-items: center;
        text-align: center;
        padding-left: 0;
    }
}

.shop-name {
    margin-bottom: 5px;
}

.shop-name .stext-105 {
    font-weight: 600;
    font-size: 13px;
    line-height: 1.2;
    color: #333;
}

.shop-username {
    font-size: 11px;
}

.shop-username a {
    color: #888;
    text-decoration: none;
    transition: color 0.3s;
}

.shop-username a:hover {
    color: #717fe0;
    text-decoration: underline;
}

/* Responsive adjustments */
@media (min-width: 768px) {
	.table-shopping-cart .column-0-5 {
        display: block;
        width: 100%;
        text-align: left;
        padding: 5px 15px;
    }
    
    .table-shopping-cart .column-0-5:before {

        font-weight: bold;
    }
    
    .shop-info-cart {
        align-items: flex-start;
        text-align: left;
    }

	.table-shopping-cart .column-3-5 {
        width: 15%;
        min-width: 60px;
        font-size: 12px;
    }

	.shop-name .stext-105 {
        font-size: 14px;
    }
    
    .shop-username {
        font-size: 12px;
    }

    .fc .fc-toolbar {
        flex-direction: row;
        align-items: center;
    }
    
    .fc .fc-toolbar-title {
        font-size: 1.3em;
    }
    
    #bookingCalendar {
        font-size: 16px;
    }
}

@media screen and (max-width: 576px) {
	.table-shopping-cart {
        font-size: 12px;
    }
    
    .shop-info-cart {
        min-height: auto;
        padding: 5px 0;
    }
    
    .shop-name .stext-105 {
        font-size: 13px;
    }

    .table-shopping-cart .column-4 {
        display: block;
        width: 100%;
        text-align: left;
        padding: 5px 15px;
    }
    
    .table-shopping-cart .column-4:before {
        content: "Quantity: ";
        font-weight: bold;
    }
    
    .quantity-display-readonly {
        align-items: flex-start;
        text-align: left;
        background-color: transparent;
        border: none;
        padding: 5px 0;
    }
}

.quantity-display {
    min-width: 80px;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-direction: column;
    text-align: center;
}

.quantity-display .stext-104 {
    color: #333;
    font-weight: 600;
    line-height: 1.2;
}

.quantity-display small {
    color: #888;
    font-size: 10px;
    margin-top: 2px;
    font-weight: normal;
    line-height: 1;
}

.quantity-display-readonly {
    min-width: 80px;
    display: flex;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 10px;
    background-color: #f8f9fa;
    border: 1px solid #dee2e6;
    border-radius: 4px;
}

.quantity-display-readonly .quantity-text {
    font-weight: 600;
    font-size: 16px;
    color: #333;
    margin: 0;
}

    cursor: pointer;

#bookingCalendar .fc-daygrid-day {
    cursor: pointer !important;
}

#bookingCalendar .fc-daygrid-day:hover {
    background-color: #f0f8ff !important;
    transition: background-color 0.2s ease;
}

/* Untuk tanggal yang disabled tetap gunakan cursor default */
#bookingCalendar .fc-day-disabled {
    cursor: not-allowed !important;
}

/* Untuk tanggal yang sudah dibooking tetap gunakan cursor not-allowed */
#bookingCalendar .fc-day[style*="pointer-events: none"] {
    cursor: not-allowed !important;
}

/* Pastikan semua elemen day cell menggunakan pointer */
#bookingCalendar .fc-daygrid-day-frame,
#bookingCalendar .fc-daygrid-day-events,
#bookingCalendar .fc-daygrid-day-bg {
    cursor: pointer !important;
}

/* Styling untuk header kalender agar tidak ikut berubah cursor */
#bookingCalendar .fc-col-header-cell {
    cursor: default !important;
}

#bookingCalendar .fc-button {
    cursor: pointer !important;
}
/* Style untuk tanggal yang dipilih sementara */
.fc-day-temp-selected {
    background-color: rgba(113, 127, 224, 0.3) !important;
    border: 2px solid #717fe0 !important;
    cursor: pointer !important;
}

#bookingCalendar .fc-daygrid-day * {
    cursor: pointer !important;
}

/* Kecuali untuk yang sudah disabled atau booked */
#bookingCalendar .fc-day-disabled *,
#bookingCalendar .fc-day[style*="pointer-events: none"] * {
    cursor: not-allowed !important;
}

@keyframes blink {
    0%, 50% { opacity: 1; }
    51%, 100% { opacity: 0.3; }
}

/* Success Modal Styling */

#successModal {
    display: none;
    justify-content: center;
    align-items: center;
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: rgba(0,0,0,0.5);
    z-index: 10000;
}

#successModal.show {
    display: flex !important;
}

#successModal .modal-content {
    animation: modalFadeIn 0.3s ease-out;
    position: relative;
    margin: 0 auto;
    max-width: 500px;
    width: 90%;
    text-align: center;
    background: white;
    border-radius: 8px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    overflow: hidden;
}

#successModal.modal-overlay {
    padding: 0;
    margin: 0;
    display: flex;
    justify-content: center;
    align-items: center;
}

/* Responsive untuk mobile */
@media (max-width: 768px) {
    #successModal .modal-content {
        width: 95%;
        max-width: 400px;
        margin: 20px;
    }
}

@keyframes modalFadeIn {
    from { 
        opacity: 0; 
        transform: scale(0.7); 
    }
    to { 
        opacity: 1; 
        transform: scale(1); 
    }
}

#successModal .fa-check-circle {
    animation: checkBounce 0.6s ease-out 0.2s both;
}

@keyframes checkBounce {
    0% { transform: scale(0); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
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
    display: flex;
    align-items: center;
}

.notification-title i {
    margin-right: 8px;
    font-size: 14px;
}

.notification-message {
    font-size: 13px;
    color: #666;
    line-height: 1.4;
    margin-bottom: 4px;
    word-wrap: break-word;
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

/* Badge notification */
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

#termsModal {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    width: 100vw;
    height: 100vh;
    background-color: rgba(0,0,0,0.8);
    z-index: 10001;
    justify-content: center;
    align-items: center;
    overflow-y: auto;
    padding: 20px;
}

#termsModal.show {
    display: flex !important;
}

#termsModal .modal-content {
    background: white;
    border-radius: 10px;
    box-shadow: 0 10px 30px rgba(0,0,0,0.3);
    max-width: 600px;
    width: 100%;
    max-height: 80vh;
    overflow-y: auto;
    position: relative;
    animation: modalSlideIn 0.3s ease-out;
}

@keyframes modalSlideIn {
    from { 
        opacity: 0; 
        transform: translateY(-50px); 
    }
    to { 
        opacity: 1; 
        transform: translateY(0); 
    }
}

.terms-header {
    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
    color: white;
    padding: 20px;
    border-radius: 10px 10px 0 0;
    text-align: center;
}

.terms-header h3 {
    margin: 0;
    font-size: 20px;
    font-weight: 600;
}

.terms-body {
    padding: 25px;
    line-height: 1.6;
    color: #333;
}

.terms-body h4 {
    color: #667eea;
    margin: 20px 0 10px 0;
    font-size: 16px;
    font-weight: 600;
    border-bottom: 2px solid #f0f0f0;
    padding-bottom: 5px;
}

.terms-body h4:first-child {
    margin-top: 0;
}

.terms-body p {
    margin: 10px 0;
    font-size: 14px;
    text-align: justify;
}

.terms-body ul {
    margin: 10px 0;
    padding-left: 20px;
}

.terms-body li {
    margin: 5px 0;
    font-size: 14px;
}

.terms-footer {
    background: #f8f9fa;
    padding: 20px 25px;
    border-radius: 0 0 10px 10px;
    border-top: 1px solid #e6e6e6;
}

.terms-checkbox {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
    cursor: pointer;
}

.terms-checkbox input[type="checkbox"] {
    margin-right: 10px;
    transform: scale(1.2);
    cursor: pointer;
}

.terms-checkbox label {
    font-size: 14px;
    color: #333;
    cursor: pointer;
    font-weight: 500;
}

.terms-buttons {
    display: flex;
    gap: 10px;
}

.terms-buttons button {
    flex: 1;
    padding: 12px 20px;
    border: none;
    border-radius: 5px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.3s;
}

.btn-decline {
    background: #dc3545;
    color: white;
}

.btn-decline:hover {
    background: #c82333;
}

.btn-accept {
    background: #28a745;
    color: white;
}

.btn-accept:hover {
    background: #218838;
}

.btn-accept:disabled {
    background: #6c757d;
    cursor: not-allowed;
}

/* Responsive */
@media (max-width: 768px) {
    #termsModal {
        padding: 10px;
    }
    
    #termsModal .modal-content {
        max-height: 90vh;
    }
    
    .terms-header {
        padding: 15px;
    }
    
    .terms-header h3 {
        font-size: 18px;
    }
    
    .terms-body {
        padding: 20px;
    }
    
    .terms-footer {
        padding: 15px 20px;
    }
    
    .terms-buttons {
        flex-direction: column;
    }

    .column-6 {
        width: 15%;
        min-width: 80px;
        padding: 10px 5px;
    }
    
    .select-dates-btn {
        min-width: 70px;
        padding: 6px 8px !important;
        font-size: 10px !important;
    }
    
    .booking-status {
        font-size: 10px;
    }

    .column-5 {
        width: 15%;
        min-width: 80px;
        padding: 10px 5px;
    }
    
    .column-7 {
        width: 12%;
        min-width: 60px;
        padding: 10px 5px;
    }
    
    .action-btn {
        min-width: 60px;
        padding: 6px 8px !important;
        font-size: 10px !important;
    }
}

.admin-fee-notice {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border: 2px solid #f39c12;
    border-radius: 12px;
    padding: 20px;
    margin: 20px 0;
    box-shadow: 0 4px 15px rgba(243, 156, 18, 0.2);
    position: relative;
    overflow: hidden;
}

.admin-fee-notice::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, #f39c12, #e67e22, #d68910);
}

.admin-fee-notice .notice-header {
    display: flex;
    align-items: center;
    margin-bottom: 15px;
}

.admin-fee-notice .notice-icon {
    font-size: 24px;
    color: #e67e22;
    margin-right: 12px;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.1); }
    100% { transform: scale(1); }
}

.admin-fee-notice .notice-title {
    font-size: 18px;
    font-weight: bold;
    color: #c0392b;
    margin: 0;
}

.admin-fee-notice .notice-content {
    color: #8b4513;
    line-height: 1.6;
}

.admin-fee-notice .highlight-text {
    background: #fff;
    padding: 3px 8px;
    border-radius: 4px;
    font-weight: bold;
    color: #d35400;
    border: 1px solid #f39c12;
}

.admin-fee-notice ul {
    margin: 10px 0;
    padding-left: 20px;
}

.admin-fee-notice li {
    margin-bottom: 8px;
    position: relative;
}

.admin-fee-notice li::marker {
    color: #e67e22;
}

.alert.alert-warning {
    border: 2px solid #f39c12;
    border-radius: 12px;
    box-shadow: 0 4px 15px rgba(243, 156, 18, 0.15);
    position: relative;
    overflow: hidden;
}

.alert.alert-warning::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 4px;
    background: linear-gradient(90deg, #f39c12, #e67e22, #d68910);
}

.alert.alert-warning ul li {
    margin-bottom: 6px;
    line-height: 1.4;
}

.alert.alert-warning ul li::marker {
    color: #e67e22;
}

/* Responsive adjustments */
@media (max-width: 768px) {
    .alert.alert-warning .d-flex {
        flex-direction: column;
    }
    
    .alert.alert-warning .mr-3 {
        margin-right: 0 !important;
        margin-bottom: 10px;
        text-align: center;
    }
    
    .alert.alert-warning h5 {
        font-size: 16px !important;
    }
    
    .alert.alert-warning h6 {
        font-size: 14px !important;
    }
}


.icon-header-noti[data-notify="99+"]:after {
    width: 22px;
    border-radius: 11px;
    font-size: 9px;
}

.compact-notice-wrapper {
    background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
    border: 2px solid #f39c12;
    border-radius: 12px;
    overflow: hidden;
    box-shadow: 0 4px 15px rgba(243, 156, 18, 0.2);
    margin-bottom: 15px;
}

.compact-notice-header {
    padding: 15px 20px;
    cursor: pointer;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: rgba(255, 255, 255, 0.3);
    transition: all 0.3s ease;
    user-select: none;
}

.compact-notice-header:hover {
    background: rgba(255, 255, 255, 0.5);
}

.notice-icon-wrapper {
    display: flex;
    align-items: center;
}

.notice-title {
    font-weight: 600;
    color: #c0392b;
    font-size: 16px;
}

.toggle-btn {
    display: flex;
    align-items: center;
    color: #e67e22;
    font-size: 14px;
    font-weight: 500;
}

.toggle-text {
    margin-right: 8px;
}

.toggle-icon {
    transition: transform 0.3s ease;
}

.toggle-icon.rotated {
    transform: rotate(180deg);
}

.compact-notice-content {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.4s ease;
    padding: 0 20px;
    background: rgba(255, 255, 255, 0.8);
}

.compact-notice-content.expanded {
    max-height: 1000px;
    padding: 20px;
}

.notice-section {
    margin-bottom: 20px;
}

.notice-section h6 {
    color: #e67e22;
    font-weight: 600;
    margin-bottom: 10px;
    font-size: 14px;
    display: flex;
    align-items: center;
}

.notice-section h6 i {
    margin-right: 8px;
    width: 16px;
}

.notice-section ul {
    margin: 0;
    padding-left: 20px;
    color: #333;
}

.notice-section li {
    margin-bottom: 6px;
    font-size: 13px;
    line-height: 1.4;
}

.notice-warning {
    background: #fff;
    border: 1px solid #e74c3c;
    border-left: 4px solid #e74c3c;
    border-radius: 6px;
    padding: 12px;
    margin-bottom: 12px;
    color: #c0392b;
    font-size: 13px;
    line-height: 1.4;
}

.notice-warning i {
    margin-right: 6px;
    color: #e74c3c;
}

.notice-tip {
    background: #e8f5e8;
    border: 1px solid #27ae60;
    border-left: 4px solid #27ae60;
    border-radius: 6px;
    padding: 12px;
    color: #1e7e34;
    font-size: 13px;
    line-height: 1.4;
}

.notice-tip i {
    margin-right: 6px;
    color: #27ae60;
}

/* Responsive */
@media (max-width: 768px) {
    .compact-notice-header {
        padding: 12px 15px;
    }
    
    .notice-title {
        font-size: 14px;
    }
    
    .toggle-btn {
        font-size: 12px;
    }
    
    .compact-notice-content.expanded {
        padding: 15px;
    }
    
    .notice-section h6 {
        font-size: 13px;
    }
    
    .notice-section li {
        font-size: 12px;
    }
}

/* Animation for smooth expand/collapse */
@keyframes expandNotice {
    from { max-height: 0; opacity: 0; }
    to { max-height: 1000px; opacity: 1; }
}

@keyframes collapseNotice {
    from { max-height: 1000px; opacity: 1; }
    to { max-height: 0; opacity: 0; }
}

.wrap-table-shopping-cart {
    border: 3px solid #e6e6e6;
    border-radius: 8px;
    overflow: hidden;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
}

.table-shopping-cart {
    border: none;
    border-collapse: collapse;
}

.table-shopping-cart th,
.table-shopping-cart td {
    border: none !important;
}

.table-shopping-cart .table_head th {
    border: none !important;
    background-color: #f8f9fa;
}

.table-shopping-cart .table_row td {
    border: none !important;
}

/* Menebalkan border cart totals */
.cart-totals-container {
    border: 3px solid #e6e6e6 !important;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
}

.bor10 {
    border: 3px solid #e6e6e6 !important;
    border-radius: 8px;
}

/* Border untuk elemen bor15 (wrapper cart totals) */
.bor15 {
    border: 3px solid #e6e6e6 !important;
    border-radius: 8px;
}

//* Menebalkan border input fields dalam cart totals */
.cart-totals-container .bor8 {
    border: 2px solid #e6e6e6 !important;
    border-radius: 4px;
}

.cart-totals-container .bor8:focus-within {
    border-color: #717fe0 !important;
    border-width: 2px !important;
}

/* Border untuk section dalam cart totals - divider */
.cart-totals-container .bor12 {
    border-bottom: 2px solid #e6e6e6 !important;
}

/* Border untuk bagian total akhir */
.cart-totals-container .flex-w.flex-t.p-t-27 {
    border-top: 3px solid #333;
    border-bottom: none;
    margin-top: 15px;
    padding-top: 15px;
}

/* Styling khusus untuk tabel header */
.table-shopping-cart thead th,
.table-shopping-cart tbody td,
.table-shopping-cart tr {
    border: none !important;
}


/* Styling untuk row tabel */
.table-shopping-cart .table_row td {
    border: 1.5px solid #e6e6e6;
    border-bottom: 2px solid #e6e6e6;
}

/* Hover effect untuk tabel */
.table-shopping-cart .table_row:hover {
    background-color: #f8f9fa;
    border-color: #717fe0;
}

.table-shopping-cart .table_row:hover td {
    border-color: #717fe0;
}

/* Border untuk section dalam cart totals */
.cart-totals-container .flex-w.flex-t {
    border-bottom: 2px solid #e6e6e6;
}


/* Responsive adjustments */
@media (max-width: 768px) {
    .wrap-table-shopping-cart {
        border-width: 2px;
    }
    
    .bor10,
    .bor15 {
        border-width: 2px !important;
    }
}

.wrap-table-shopping-cart .table-shopping-cart td.column-0-5 {
    display: flex !important;
    align-items: center !important;       /* center vertikal */
    justify-content: flex-start !important;/* left horizontal */
    padding-left: 8px !important;
    vertical-align: middle !important;
    box-sizing: border-box !important;
}

.wrap-table-shopping-cart .table-shopping-cart td.column-0-5 > .shop-info-cart {
    display: flex !important;
    flex-direction: column !important;
    justify-content: center !important;   /* center konten secara vertikal */
    align-items: flex-start !important;    /* rata kiri */
    height: 100% !important;
    min-height: 60px !important;
    margin: 0 !important;
    padding: 0 !important;
    transform: none !important;            /* batalkan translateY jika ada */
}

/* Pastikan Remove button tidak di-offset ke atas */
.wrap-table-shopping-cart .table-shopping-cart .action-btn {
    top: 0 !important;
    transform: none !important;
    display: inline-flex !important;
    align-items: center !important;
    justify-content: center !important;
}

/* Mobile: tetap center agar rapi */
@media (max-width: 576px) {
    .wrap-table-shopping-cart .table-shopping-cart td.column-0-5 {
        justify-content: center !important;
        text-align: center !important;
        padding-left: 0 !important;
    }
    .wrap-table-shopping-cart .table-shopping-cart td.column-0-5 > .shop-info-cart {
        align-items: center !important;
        text-align: center !important;
        padding-left: 0 !important;
    }
}

.table-shopping-cart td.column-0-5 .action-btn {
    margin-top: -16px !important; /* Atur nilai sesuai kebutuhan, misal -20px untuk lebih ke atas */
}

/* Perbaikan alignment form rekening bank */
.bank-form-row {
    display: flex;
    flex-wrap: wrap;
    margin-left: -8px;
    margin-right: -8px;
    align-items: flex-start; /* Pastikan sejajar di atas */
}

.bank-form-col {
    flex: 0 0 50%;
    max-width: 50%;
    padding-left: 8px;
    padding-right: 8px;
    box-sizing: border-box;
}

/* Pastikan label dan input memiliki tinggi yang konsisten */
.bank-form-col .stext-110 {
    min-height: 24px;
    display: block;
    margin-bottom: 8px;
}

.bank-form-col .bor8 {
    min-height: 50px;
    display: flex;
    align-items: center;
}

/* Responsive design untuk mobile */
@media (max-width: 768px) {
    .bank-form-col {
        flex: 0 0 100%;
        max-width: 100%;
        margin-bottom: 15px;
    }
    
    .bank-form-col:last-child {
        margin-bottom: 0;
    }
}

/* Pastikan input dan select memiliki tinggi yang sama */
.bank-form-col input,
.bank-form-col select {
    height: 45px;
    border: none;
    outline: none;
    width: 100%;
    background: transparent;
}

/* Perbaikan spacing untuk form rekening */
.flex-w.flex-t.bor12.p-t-15.p-b-15 {
    padding-top: 20px;
    padding-bottom: 20px;
}

/* Pastikan konsistensi vertical alignment */
.bank-form-col .m-b-5 {
    margin-bottom: 8px !important;
}

.bank-form-col .m-b-12 {
    margin-bottom: 12px !important;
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
                        <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 js-show-modal-search">
                            <i class="zmdi zmdi-search"></i>
                        </div>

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

        <!-- Header Mobile - Sama persis dengan index.php -->
        <div class="wrap-header-mobile">
            <!-- Logo moblie -->        
            <div class="logo-mobile">
                <a href="index.html"><img src="images/icons/logo-01.png" alt="IMG-LOGO"></a>
            </div>

            <!-- Icon header -->
            <div class="wrap-icon-header flex-w flex-r-m m-r-15">
                <div class="icon-header-item cl2 hov-cl1 trans-04 p-r-11 js-show-modal-search">
                    <i class="zmdi zmdi-search"></i>
                </div>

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


	<!-- breadcrumb -->
	<div class="container">
		<div class="bread-crumb flex-w p-l-25 p-r-15 p-t-30 p-lr-0-lg">
			<a href="index.html" class="stext-109 cl8 hov-cl1 trans-04">
				Home
				<i class="fa fa-angle-right m-l-9 m-r-10" aria-hidden="true"></i>
			</a>

			<span class="stext-109 cl4">
				Shoping Cart
			</span>
		</div>
	</div>
		

	<!-- Shoping Cart -->
	<form class="bg0 p-t-75 p-b-85" method="post" action="shoping-cart.php" enctype="multipart/form-data"> 
        <div class="container">
            <div class="row">
                <!-- HIMBAUAN - DIPINDAHKAN KE ATAS DAN DIKECILKAN -->
                <div class="col-12 m-b-15">
                    <div class="m-l-25 m-r--38 m-lr-0-xl">
                        <!-- Himbauan Compact -->
                        <div class="compact-notice-wrapper">
                            <div class="compact-notice-header" id="noticeToggle">
                                <div class="notice-icon-wrapper">
                                    <i class="fas fa-exclamation-triangle" style="color: #f39c12; margin-right: 10px;"></i>
                                    <span class="notice-title">⚠️ PENTING: Himbauan Pembayaran & Checkout</span>
                                </div>
                                <div class="toggle-btn">
                                    <span class="toggle-text">Lihat Detail</span>
                                    <i class="fas fa-chevron-down toggle-icon"></i>
                                </div>
                            </div>
                            
                            <!-- Konten yang bisa diperluas -->
                            <div class="compact-notice-content" id="noticeContent">
                                <div class="notice-section">
                                    <h6><i class="zmdi zmdi-shopping-cart"></i> Setelah Checkout:</h6>
                                    <ul>
                                        <li>Pesanan tidak dapat dibatalkan secara langsung</li>
                                        <li>Proses pengembalian dana membutuhkan waktu maksimal <strong>3 hari kerja</strong></li>
                                        <li>Pastikan semua data dan tanggal sewa sudah benar sebelum checkout</li>
                                    </ul>
                                </div>

                                <div class="notice-section">
                                    <h6><i class="zmdi zmdi-money"></i> Tentang Biaya Transfer:</h6>
                                    <ul>
                                        <li><strong>BIAYA ADMIN TRANSFER SUDAH TERMASUK</strong> dalam total pembayaran yang tertera</li>
                                        <li>Pastikan Anda mentransfer <strong>TEPAT SESUAI JUMLAH</strong> tanpa menambah atau mengurangi</li>
                                        <li>Biaya admin antar bank <strong>SUDAH DIPERHITUNGKAN</strong> dalam total</li>
                                        <li>Simpan bukti transfer dengan baik dan upload pada form yang tersedia</li>
                                    </ul>
                                </div>

                                <div class="notice-warning">
                                    <i class="zmdi zmdi-info"></i>
                                    <strong>Catatan:</strong> Jika terjadi selisih pembayaran karena biaya admin yang tidak diperhitungkan, 
                                    proses validasi dapat tertunda atau transaksi dibatalkan.
                                </div>

                                <div class="notice-tip">
                                    <i class="zmdi zmdi-check-circle"></i>
                                    <strong>Tips:</strong> Cek total transfer 2-3 kali sebelum mengirim dan pastikan nama rekening tujuan sesuai.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12 m-lr-auto m-b-30">
                    <div class="m-l-25 m-r--38 m-lr-0-xl">
						<div class="wrap-table-shopping-cart">
							<?php if (empty(getCartItems())): ?>
									<div class="text-center p-t-30 p-b-30">
										<p class="stext-107 cl6">Your cart is empty</p>
										<a href="index.php" class="flex-c-m stext-101 cl0 size-116 bg3 bor14 hov-btn3 p-lr-15 trans-04 pointer">
											Continue Shopping
										</a>
									</div>
							<?php else: ?>
								<table class="table-shopping-cart">
									<tr class="table_head">
                                        <th class="column-0-5">Toko</th>
                                        <th class="column-1">Product</th>
                                        <th class="column-2"></th>
                                        <th class="column-3">Price / Day</th>
                                        <th class="column-3-5">Size</th>
                                        <th class="column-4">Quantity</th>
                                        <th class="column-5">Total</th>
                                        <th class="column-6">Booking</th>
                                        <th class="column-7">Action</th>
                                    </tr>

									<?php 
									$grandTotal = 0;
									foreach (getCartItems() as $cartKey => $item): 
										$productId = $item['product_id'];
										$quantity = $item['quantity'];
										$size = $item['size'];
										
										$query = "SELECT f.id, f.judul_post, f.harga_sewa, f.jumlah_hari, 
                                                         SUBSTRING_INDEX(f.foto_kostum, ',', 1) AS foto_kostum,
                                                         t.name AS nama_toko, t.username AS username_toko
                                                  FROM form_katalog f
                                                  LEFT JOIN data_toko t ON f.id_user = t.id_user
                                                  WHERE f.id = ?";
										$stmt = $conn->prepare($query);
										$stmt->bind_param("i", $productId);
										$stmt->execute();
										$result = $stmt->get_result();
										$product = $result->fetch_assoc();
										
										if ($product) {
											$subtotal = $product['harga_sewa'] * $quantity;
											$grandTotal += $subtotal;
									?>
									<tr class="table_row">
										<td class="column-0-5">
                                            <div class="shop-info-cart">
                                                <div class="shop-name">
                                                    <span class="stext-105 cl3"><?php echo htmlspecialchars($product['nama_toko'] ?? 'Toko Tidak Dikenal'); ?></span>
                                                </div>
                                                <div class="shop-username">
                                                    <a href="profile_toko.php?username=<?php echo urlencode($product['username_toko'] ?? ''); ?>" 
                                                       class="stext-107 cl6 hov-cl1 trans-04">
                                                        @<?php echo htmlspecialchars($product['username_toko'] ?? 'unknown'); ?>
                                                    </a>
                                                </div>
                                            </div>
                                        </td>
										<td class="column-1">
                                            <div class="how-itemcart1">
                                                <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($product['foto_kostum']); ?>" 
                                                    onerror="this.onerror=null; this.src='images/default-product.jpg';" 
                                                    alt="IMG">
                                            </div>
                                        </td>
										<td class="column-2">
											<a href="product-detail.php?id=<?php echo $product['id']; ?>" class="stext-104 cl4 hov-cl1 trans-04">
												<?php echo htmlspecialchars($product['judul_post']); ?>
											</a>
										</td>
										<td class="column-3" data-duration="<?php echo $product['jumlah_hari']; ?>" data-price="<?php echo $product['harga_sewa']; ?>">
											Rp <?php echo number_format($product['harga_sewa'], 0, ',', '.'); ?> / <?php echo $product['jumlah_hari']; ?> hari
										</td>
										<td class="column-3-5">
											<div class="quantity-display">
												<?php 
                                                // Parse size untuk menampilkan LD dan LP
                                                $sizeDisplay = htmlspecialchars($size);
                                                
                                                // Cek apakah ini size dengan format baru S(LD/LP)
                                                if (preg_match('/^(.+)\((\d+)\/(\d+)\)$/', $size, $matches)) {
                                                    $sizeOnly = $matches[1];
                                                    $ld = $matches[2];
                                                    $lp = $matches[3];
                                                    $sizeDisplay = $sizeOnly . '<br><small>(LD:' . $ld . ' LP:' . $lp . ')</small>';
                                                }
                                                ?>
												<span class="stext-104 cl3"><?php echo $sizeDisplay; ?></span>
											</div>
										</td>
										<td class="column-4">
                                            <!-- UBAH BAGIAN INI: Hapus tombol plus/minus, hanya tampilkan quantity -->
                                            <div class="quantity-display-readonly">
                                                <span class="stext-104 cl3 quantity-text"><?php echo $quantity; ?></span>
                                                <!-- Hidden input untuk menyimpan data quantity -->
                                                <input type="hidden" name="quantity[<?php echo $cartKey; ?>]" value="<?php echo $quantity; ?>">
                                                <input type="hidden" name="product_id[<?php echo $cartKey; ?>]" value="<?php echo $productId; ?>">
                                                <input type="hidden" name="size[<?php echo $cartKey; ?>]" value="<?php echo $size; ?>">
                                            </div>
                                        </td>
										<td class="column-5">
                                            <div class="total-price-container">
                                                <span class="stext-104 cl3">Rp <?php echo number_format($subtotal, 0, ',', '.'); ?></span>
                                            </div>
                                        </td>
										<td class="column-6">
                                            <div class="booking-container">
                                                <button type="button" 
                                                        class="flex-c-m stext-101 cl0 size-107 bg3 bor2 hov-btn3 p-lr-15 trans-04 select-dates-btn" 
                                                        data-product-id="<?php echo $productId; ?>">
                                                    Pilih Tanggal
                                                </button>
                                                <input type="hidden" id="booking-dates-<?php echo $productId; ?>" name="booking_dates[<?php echo $productId; ?>]" value="">
                                                <div id="selected-dates-<?php echo $productId; ?>" class="booking-status stext-107 cl6">
                                                    <small>Belum dipilih</small>
                                                </div>
                                            </div>
                                        </td>
										<td class="column-7">
                                            <div class="action-container">
                                                <a href="shoping-cart.php?action=remove&id=<?php echo $productId; ?>&size=<?php echo urlencode($size); ?>" 
                                                class="flex-c-m stext-101 cl0 size-107 bg8 bor2 hov-btn3 p-lr-15 trans-04 action-btn">
                                                    Remove
                                                </a>
                                            </div>
                                        </td>
									</tr>
									<?php } endforeach; ?>
								</table>
							<?php endif; ?>
                        </div>	
                    </div>
                </div>

                <?php if (!empty(getCartItems())): ?>
                    <div class="col-12 m-lr-auto">
                        <div class="m-l-25 m-r--38 m-lr-0-xl">
                            <div class="flex-w flex-sb-m bor15 p-t-18 p-b-15 p-lr-40 p-lr-15-sm">
                                <div class="bor10 p-lr-40 p-t-30 p-b-40 p-lr-15-sm cart-totals-container">
                                    <h4 class="mtext-109 cl2 p-b-30">
                                        Cart Totals
                                    </h4>

                                    <div class="flex-w flex-t bor12 p-b-13">
                                        <div class="size-208">
                                            <span class="stext-110 cl2">
                                                Subtotal:
                                            </span>
                                        </div>

                                        <div class="size-209">
                                            <span class="mtext-110 cl2">
                                                Rp <?php echo number_format($grandTotal, 0, ',', '.'); ?>
                                            </span>
                                        </div>
                                    </div>

                                <!-- Replace the "Data Penyewa & Bukti Pembayaran" section with this code: -->
                                <div class="flex-w flex-t bor12 p-t-15 p-b-30">
                                    <div class="w-full">
                                        <span class="stext-110 cl2 p-b-15 d-block">
                                            Data Penyewa:
                                        </span>

                                        <div class="p-t-15">
                                            <div class="bor8 bg0 m-b-12">
                                                <input class="stext-111 cl8 plh3 size-111 p-lr-15" 
                                                    type="tel" 
                                                    name="nomor_hp" 
                                                    placeholder="Masukkan Nomor HP Anda" 
                                                    required 
                                                    inputmode="numeric"
                                                    pattern="[0-9]*"
                                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')"
                                                >   
                                            </div>

                                            <div class="bor8 bg0 m-b-12">
                                                <input class="stext-111 cl8 plh3 size-111 p-lr-15 w-full" type="email" name="email" placeholder="Email" required>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div style="background: #f8f9fa; border: 2px dashed #6c757d; border-radius: 8px; padding: 15px; margin: 15px 0;">
                                    <div style="text-align: center; margin-bottom: 10px;">
                                        <i class="zmdi zmdi-upload" style="font-size: 24px; color: #6c757d;"></i>
                                    </div>
                                    <p style="text-align: center; margin: 0; color: #6c757d; font-weight: bold;">
                                        Upload Bukti Transfer yang Jelas dan Lengkap
                                    </p>
                                    <p style="text-align: center; margin: 5px 0 0 0; color: #6c757d; font-size: 14px;">
                                        Pastikan nominal, tanggal, dan nama penerima terlihat dengan jelas
                                    </p>
                                </div>
                                                    
                                <!-- Pembayaran Section -->
                                <div class="flex-w flex-t bor12 p-t-15 p-b-30">
                                    <div class="w-full">
                                        <span class="stext-110 cl2 p-b-15 d-block">
                                            Informasi Pembayaran:
                                        </span>

                                        <div class="p-b-15">
                                            <!-- Pilih Rekening Pembayaran -->
                                            <div class="m-b-15">
                                                <label class="stext-110 cl2 m-b-5 d-block">
                                                    Pilih Rekening Pembayaran:
                                                </label>
                                                <div class="bor8 bg0 m-b-12">
                                                    <select class="stext-111 cl8 plh3 size-111 p-lr-15 w-full" name="payment_account" required>
                                                        <option value="" disabled selected>-- Pilih Bank --</option>
                                                        <option value="BCA">BCA - 1234567890 (a.n. KEYRENTAL)</option>
                                                        <option value="MANDIRI">MANDIRI - 1100123456789 (a.n. KEYRENTAL)</option>
                                                        <option value="BRI">BRI - 002345678901234 (a.n. KEYRENTAL)</option>
                                                        <option value="MANDIRI">MANDIRI - 1100123456789 (a.n. KEYRENTAL)</option>
                                                        <option value="BNI">BNI - 9876543210 (a.n. KEYRENTAL)</option>
                                                    </select>
                                                </div>
                                                <p class="stext-101 cl6 p-t-5">Harap transfer ke rekening yang dipilih</p>
                                            </div>

                                            <div class="flex-w flex-t bor12 p-t-15 p-b-15">
                                                <div class="w-full">
                                                    <span class="stext-110 cl2 p-b-30 d-block">
                                                        Informasi Rekening Anda:
                                                    </span>

                                                    <div class="row">
                                                        <!-- Bank Selection -->
                                                        <div class="col-md-6 m-b-15">
                                                            <label class="stext-110 cl2 m-b-5 d-block">
                                                                Bank Anda:
                                                            </label>
                                                            <div class="bor8 bg0 m-b-12">
                                                                <select class="stext-111 cl8 plh3 size-111 p-lr-15 w-full" name="user_bank" required>
                                                                    <option value="" disabled selected>-- Pilih Bank Anda --</option>
                                                                    <option value="BCA">BCA</option>
                                                                    <option value="BRI">BRI</option>
                                                                    <option value="BNI">BNI</option>
                                                                    <option value="Mandiri">Mandiri</option>
                                                                    <option value="BSI">BSI</option>
                                                                    <option value="CIMB">CIMB</option>
                                                                    <option value="Danamon">Danamon</option>
                                                                    <option value="Permata">Permata</option>
                                                                    <option value="OCBC">OCBC</option>
                                                                    <option value="Maybank">Maybank</option>
                                                                </select>
                                                            </div>
                                                        </div>
                                                        
                                                        <!-- Account Number -->
                                                        <div class="col-md-6 m-b-15">
                                                            <label class="stext-110 cl2 m-b-5 d-block">
                                                                Nomor Rekening Anda:
                                                            </label>
                                                            <div class="bor8 bg0">
                                                                <input class="stext-111 cl8 plh3 size-111 p-lr-15 w-full" 
                                                                    type="number" 
                                                                    name="user_account_number" 
                                                                    placeholder="Nomor Rekening Anda" 
                                                                    required
                                                                    min="0"
                                                                    inputmode="numeric"
                                                                    oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="alert alert-info" style="background: #f0f8ff; border-left: 4px solid #0066cc; padding: 10px 15px; margin-top: 15px;">
                                                        <p class="stext-107 cl6" style="margin-bottom: 5px;">
                                                            <i class="zmdi zmdi-info-outline" style="margin-right: 5px;"></i>
                                                            Pastikan nomor rekening Anda valid untuk proses pengembalian dana jika diperlukan.
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                                                                    
                                            <!-- Payment Proof -->
                                            <div class="m-b-15">
                                                <label class="stext-110 cl2 m-b-5 d-block">
                                                    Bukti Pembayaran:
                                                </label>
                                                <div class="bor8 bg0 d-flex align-items-center p-lr-10 p-tb-5">
                                                    <input type="file" id="paymentProofInput" name="payment_proof" accept="image/*,.pdf" style="display: none;" required>
                                                    <button type="button" class="flex-c-m stext-101 cl0 size-107 bg7 bor11 hov-btn3 p-lr-15 trans-04" 
                                                        onclick="document.getElementById('paymentProofInput').click()">
                                                        Pilih File
                                                    </button>
                                                    <span id="paymentProofName" class="stext-107 cl7 p-l-10">Belum ada file dipilih</span>
                                                </div>
                                                <div id="payment-preview" class="m-t-10" style="display:none;">
                                                    <img id="payment-preview-image" src="#" alt="Preview" style="max-width: 100%; max-height: 150px;"/>
                                                    <button type="button" class="flex-c-m stext-101 cl0 size-107 bg3 bor14 hov-btn3 p-lr-15 trans-04 pointer m-t-10" 
                                                        onclick="removePaymentProof()">
                                                        Hapus File
                                                    </button>
                                                </div>
                                                <p class="stext-101 cl6 p-t-5">(Format: JPG/PNG/PDF, maks 2MB)</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>				

                                <div class="flex-w flex-t p-t-27 p-b-33">
                                    <div class="size-208">
                                        <span class="mtext-101 cl2">
                                            Total:
                                        </span>
                                    </div>

                                    <div class="size-209 p-t-1">
                                        <span class="mtext-110 cl2">
                                            Rp <?php echo number_format($grandTotal, 0, ',', '.'); ?>
                                        </span>
                                    </div>
                                </div>

                                <div style="background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%); border: 2px solid #28a745; border-radius: 10px; padding: 20px; margin: 20px 0; text-align: center;">
                                    <p style="margin: 0 0 10px 0; font-size: 18px; font-weight: bold; color: #155724;">
                                        <i class="zmdi zmdi-shield-check" style="margin-right: 8px; font-size: 20px;"></i>
                                        Dengan melanjutkan checkout, Anda menyetujui:
                                    </p>
                                    <p style="margin: 0; color: #155724; font-size: 16px;">
                                        Telah memahami ketentuan pembayaran termasuk biaya admin yang sudah diperhitungkan dalam total
                                    </p>
                                </div>

                                <button type="submit" name="checkout" value="1" class="flex-c-m stext-101 cl0 size-116 bg3 bor14 hov-btn3 p-lr-15 trans-04 pointer">
                                    Proceed to Checkout
                                </button>
                            </div>
                        </div>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</form>
		

	<div id="calendarModal" class="modal-overlay">
		<div class="modal-content" style="width: 80%; max-width: 800px;">
			<div class="modal-header">
				<h3 class="modal-title">Pilih Tanggal Booking</h3>
				<button class="close-modal" id="closeCalendarModal">&times;</button>
			</div>
			<div class="modal-body">
				<div id="bookingCalendar"></div>
				<div class="selected-dates-container" style="margin-top: 20px;">
					<h4>Tanggal Dipilih:</h4>
					<div id="selectedDatesList" style="max-height: 100px; overflow-y: auto;"></div>
				</div>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-secondary" id="cancelBookingDates">Batal</button>
				<button type="button" class="btn btn-primary" id="confirmBookingDates">Simpan</button>
			</div>
		</div>
	</div>

	<!-- Success Modal -->
	<div id="successModal" class="modal-overlay" style="display: none;">
		<div class="modal-content">
			<div style="padding: 30px 20px;">
				<div style="color: #28a745; font-size: 48px; margin-bottom: 20px;">
					<i class="fa fa-check-circle"></i>
				</div>
				<h3 style="color: #28a745; margin-bottom: 15px;">Checkout Berhasil!</h3>
				<p style="margin-bottom: 10px;">Terima kasih telah memesan!</p>
				<p style="margin-bottom: 10px;">
					<strong>Nomor Transaksi: <span id="transactionId">#</span></strong>
				</p>
				<p style="margin-bottom: 20px;">
					<strong>Total Pembayaran: Rp <span id="totalAmount">0</span></strong>
				</p>
				<div style="background: #e7f3ff; padding: 15px; border-radius: 5px; margin-bottom: 20px; text-align: left;">
					<h5 style="color: #0066cc; margin-bottom: 10px;">Instruksi Pembayaran:</h5>
					<ol style="margin: 0; padding-left: 20px; color: #666;">
						<li>Lakukan transfer ke rekening yang telah ditentukan</li>
						<li>Admin akan memvalidasi pembayaran Anda dalam 1x24 jam</li>
						<li>Anda akan menerima notifikasi setelah pembayaran divalidasi</li>
					</ol>
				</div>
				<button onclick="closeSuccessModal()" class="flex-c-m stext-101 cl0 size-116 bg3 bor14 hov-btn3 p-lr-15 trans-04 pointer" style="width: 100%;">
					Kembali ke Beranda
				</button>
			</div>
		</div>
	</div>
	
		

	


	<!-- Back to top -->
	<div class="btn-back-to-top" id="myBtn">
		<span class="symbol-btn-back-to-top">
			<i class="zmdi zmdi-chevron-up"></i>
		</span>
	</div>

    <div id="termsModal" class="modal-overlay">
    <div class="modal-content">
        <div class="terms-header">
            <h3>Syarat & Ketentuan Penyewaan Kostum</h3>
        </div>
        <div class="terms-body">
            <h4>Peran Marketplace</h4>
            <p>Aplikasi ini hanya berfungsi sebagai perantara untuk mempertemukan penyewa kostum dengan penyedia kostum. Segala bentuk perjanjian sewa-menyewa adalah tanggung jawab kedua belah pihak (penyewa dan penyedia).</p>

            <h4>Pembayaran</h4>
            <ul>
                <li>Pembayaran dilakukan melalui transfer ke rekening admin marketplace.</li>
                <li>Setelah melakukan pembayaran, penyewa wajib mengunggah bukti transfer pada form yang tersedia.</li>
            </ul>

            <h4>Kebijakan Pesanan</h4>
            <ul>
                <li>Pesanan yang sudah dibayar tidak dapat dibatalkan dan dana tidak dapat dikembalikan.</li>
                <li>Segala resiko yang timbul akibat ketidaksesuaian kostum, kerusakan, kehilangan, ataupun denda sepenuhnya menjadi tanggung jawab penyewa dan penyedia.</li>
            </ul>

            <h4>Batasan Tanggung Jawab Marketplace</h4>
            <p>Marketplace tidak bertanggung jawab atas:</p>
            <ul>
                <li>Kualitas, kesesuaian, atau kondisi kostum yang disewa.</li>
                <li>Kerusakan, kehilangan, keterlambatan, atau perselisihan antara penyewa dan penyedia.</li>
                <li>Tuntutan hukum yang timbul akibat perjanjian sewa.</li>
            </ul>

            <h4>Persetujuan</h4>
            <p>Dengan melanjutkan proses transaksi dan mengunggah bukti pembayaran, penyewa dianggap telah membaca, memahami, dan menyetujui seluruh Syarat & Ketentuan ini.</p>
        </div>
        <div class="terms-footer">
            <div class="terms-checkbox">
                <input type="checkbox" id="termsAcceptCheckbox">
                <label for="termsAcceptCheckbox">Saya telah membaca dan menyetujui Syarat & Ketentuan di atas</label>
            </div>
            <div class="terms-buttons">
                <button type="button" class="btn-decline" onclick="declineTerms()">Tolak</button>
                <button type="button" class="btn-accept" id="acceptTermsBtn" onclick="acceptTerms()" disabled>Setuju</button>
            </div>
        </div>
    </div>
</div>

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
	<script src="vendor/MagnificPopup/jquery.magnific-popup.min.js"></script>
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

        $(document).ready(function() {
            $('#noticeToggle').on('click', function() {
                const content = $('#noticeContent');
                const toggleIcon = $('.toggle-icon');
                const toggleText = $('.toggle-text');
                
                if (content.hasClass('expanded')) {
                    // Collapse
                    content.removeClass('expanded');
                    toggleIcon.removeClass('rotated');
                    toggleText.text('Lihat Detail');
                } else {
                    // Expand
                    content.addClass('expanded');
                    toggleIcon.addClass('rotated');
                    toggleText.text('Sembunyikan');
                }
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

$(document).on('click', '.notification-item', function(e) { 
    e.preventDefault();
    e.stopPropagation();
    const notifId = $(this).data('id');
    const notifType = $(this).data('type');
    const transaksiId = $(this).data('transaksi');
    if (notifId === 'no_notifications') return;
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
    } else {
        $(this).addClass('marking-read');
    }
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    $('.js-panel-notification').removeClass('show-header-notification');
    if (notifType === 'costume_overdue_return' || notifType === 'costume_due_return') {
        redirectToTransaction();
    }
});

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

function redirectToTransaction() {
    $('.notification-dropdown').addClass('dis-none').css('display', 'none');
    $('.js-panel-notification').removeClass('show-header-notification');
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
    } else {
        $notificationIcon.removeAttr('data-notify');
    }
}

function closeSuccessModal() {
    $('#successModal').hide();
    window.location.href = 'index.php';
}
$(document).ready(function() {
	let currentProductId = null;
    let selectedDates = [];
    let tempSelectedDates = []; // Array untuk menyimpan pilihan sementara
    let calendar = null;
    let rentalDuration = 1;
    let productData = {};
    let bookedDatesCache = []; // Cache untuk tanggal yang sudah dibooking

    const unreadCount = <?php echo $unreadPenyewaCount; ?>;
    updateNotificationBadge(unreadCount);
    
	 // Buka modal saat tombol "Pilih Tanggal" diklik
	 $(document).on('click', '.select-dates-btn', function() {
		currentProductId = $(this).data('product-id');
		
		// Reset cache tanggal booking saat berganti produk
		bookedDatesCache = [];
		
		// Ambil data produk dari baris tabel
		const row = $(this).closest('tr');
		const priceText = row.find('.column-3').text().trim();
		
		// Simpan data produk
		productData[currentProductId] = {
			rentalDuration: parseInt(row.find('.column-3').attr('data-duration')) || 1
		};
		
		rentalDuration = productData[currentProductId].rentalDuration;
		
		// Ambil tanggal yang sudah dipilih sebelumnya (jika ada)
		const savedDates = $('#booking-dates-' + currentProductId).val();
		selectedDates = savedDates ? savedDates.split(',') : [];

		tempSelectedDates = [];
		
		// Inisialisasi kalender jika belum ada
		if (!calendar) {
			initCalendar();
		} else {
			// Hancurkan dan buat ulang kalender untuk memastikan data bersih
			calendar.destroy();
			initCalendar();
		}
		
		// Tampilkan modal
		$('#calendarModal').css('display', 'flex');
		updateSelectedDatesList();
	});

	// Tutup modal
	$('#closeCalendarModal, #cancelBookingDates').on('click', function() {
		// Reset pilihan sementara
		tempSelectedDates = [];
		$('.fc-day-temp-selected').removeClass('fc-day-temp-selected');
		
		// Reset cache saat modal ditutup untuk mencegah data tercampur
		bookedDatesCache = [];
		
		$('#calendarModal').hide();
	});

	<?php 
// HANYA tampilkan modal jika POST request dengan data valid dan belum ditampilkan
if (isset($_SESSION['show_success_modal']) && $_SESSION['show_success_modal'] === true && 
    isset($_SESSION['transaction_id']) && !empty(trim($_SESSION['transaction_id'])) && $_SESSION['transaction_id'] !== 'N/A' && 
    isset($_SESSION['total_amount']) && is_numeric($_SESSION['total_amount']) && (float)$_SESSION['total_amount'] > 0): ?>
    
    $(document).ready(function() {
        // Show success modal
        $('#transactionId').text('#<?php echo htmlspecialchars($_SESSION['transaction_id']); ?>');
        $('#totalAmount').text('<?php echo number_format((float)$_SESSION['total_amount'], 0, ',', '.'); ?>');
        $('#successModal').show();
    });
    
    <?php 
    // Clear session data setelah modal ditampilkan
    unset($_SESSION['show_success_modal']);
    unset($_SESSION['transaction_id']);
    unset($_SESSION['total_amount']);
    ?>
    
<?php endif; ?>


	

	function closeSuccessModal() {
		$('#successModal').hide();
		// Redirect ke index
		window.location.href = 'index.php';
	}

	// Close modal when clicking outside
	$('#successModal').on('click', function(e) {
		if (e.target === this) {
			closeSuccessModal();
		}
	});
	

	// Fungsi untuk mengecek apakah tanggal sudah dibooking
    function isDateBooked(dateStr) {
        return bookedDatesCache.includes(dateStr);
    }

	function checkDateRangeAvailability(startDateStr, duration) {
        const startDate = new Date(startDateStr);
        const unavailableDates = [];
        
        for (let i = 0; i < duration; i++) {
            const currentDate = new Date(startDate);
            currentDate.setDate(startDate.getDate() + i);
            const currentDateStr = currentDate.toISOString().split('T')[0];
            
            if (isDateBooked(currentDateStr)) {
                unavailableDates.push(currentDateStr);
            }
        }
        
        return unavailableDates;
    }

	// Fungsi inisialisasi kalender
    function initCalendar() {
		const calendarEl = document.getElementById('bookingCalendar');
		
		calendar = new FullCalendar.Calendar(calendarEl, {
			initialView: 'dayGridMonth',
			headerToolbar: {
				left: 'prev',
				center: 'title',
				right: 'next'
			},
			height: 'auto',
			validRange: {
				start: new Date() // Hanya tampilkan tanggal sekarang dan setelahnya
			},
			events: function(fetchInfo, successCallback, failureCallback) {
				// Pastikan currentProductId ada sebelum mengambil data
				if (!currentProductId) {
					bookedDatesCache = [];
					successCallback([]);
					return;
				}
				
				$.ajax({
					url: '/TUGAS_AKHIR_KESYA/bibong/get_booked_dates.php?product_id=' + currentProductId,
					type: 'GET',
					dataType: 'json',
					success: function(response) {
						if (response.status === 'success') {
							// Reset dan isi ulang cache dengan data produk yang benar
							bookedDatesCache = response.booked_dates.map(item => item.date);
							
							const events = response.booked_dates.map(item => {
								// Semua tanggal yang dibooking akan ditampilkan sebagai "Booked"
								return {
									title: 'Booked', // Ubah dari menampilkan nama menjadi "Booked"
									start: item.date,
									allDay: true,
									display: 'background',
									backgroundColor: '#ff4d4d', // Gunakan warna merah tua untuk semua booking
									className: 'fc-event-booked',
									extendedProps: {
										isBooked: true,
										bookedBy: item.booked_by,
										productId: currentProductId
									}
								};
							});
							successCallback(events);
						} else {
							// Reset cache jika tidak ada data
							bookedDatesCache = [];
							successCallback([]);
						}
					},
					error: function(xhr, status, error) {
						console.error('Error fetching booked dates:', error);
						// Reset cache jika terjadi error
						bookedDatesCache = [];
						successCallback([]);
					}
				});
			},

			dayCellDidMount: function(info) {
				const dateStr = info.date.toISOString().split('T')[0];
				
				// Tandai tanggal yang sudah lewat
				if (info.date < new Date()) {
					info.el.classList.add('fc-day-disabled');
					info.el.style.backgroundColor = '#f9f9f9';
					info.el.style.color = '#ccc';
					info.el.style.pointerEvents = 'none';
					return;
				}
				
				// Tandai tanggal yang sudah dipilih (confirmed)
				if (selectedDates.includes(dateStr)) {
					info.el.classList.add('fc-day-selected');
				}
				
				// Tandai tanggal yang dipilih sementara
				if (tempSelectedDates.includes(dateStr)) {
					info.el.classList.add('fc-day-temp-selected');
				}
			},

			eventDidMount: function(info) {
				const dateStr = info.event.startStr;
				const dateEl = document.querySelector(`[data-date="${dateStr}"]`);
				
				// Pastikan event ini untuk produk yang sedang aktif
				if (dateEl && info.event.extendedProps && 
					info.event.extendedProps.isBooked && 
					info.event.extendedProps.productId === currentProductId) {
					
					// Terapkan styling untuk tanggal yang dibooking
					dateEl.style.cursor = 'not-allowed';
					dateEl.style.pointerEvents = 'none';
					dateEl.style.opacity = '0.8';
					
					// Gunakan warna merah tua untuk semua tanggal yang dibooking
					dateEl.style.backgroundColor = '#ff4d4d';
					dateEl.style.border = '1px solid #ff2626';
				}
			},

			eventsSet: function(events) {
				// Tunggu sebentar untuk memastikan DOM sudah terupdate
				setTimeout(() => {
					events.forEach(event => {
						// Pastikan event ini untuk produk yang sedang aktif
						if (event.extendedProps && 
							event.extendedProps.isBooked && 
							event.extendedProps.productId === currentProductId) {
							
							const dateStr = event.startStr;
							const dateEl = document.querySelector(`[data-date="${dateStr}"]`);
							
							if (dateEl) {
								dateEl.style.cursor = 'not-allowed';
								dateEl.style.pointerEvents = 'none';
								dateEl.style.opacity = '0.8';
								
								// Gunakan warna merah tua untuk semua tanggal yang dibooking
								dateEl.style.backgroundColor = '#ff4d4d';
								dateEl.style.border = '1px solid #ff2626';
							}
						}
					});
				}, 100);
			},

			dateClick: function(info) {
				// Cek apakah tanggal sudah lewat
				if (info.date < new Date()) return;
				
				const dateStr = info.dateStr;
			
				// Cek apakah tanggal sudah dibooking untuk produk ini
				if (isDateBooked(dateStr)) {
					// Tidak lakukan apa-apa jika tanggal sudah dibooking
					return false;
				}

				// Cek rentang tanggal untuk durasi sewa
				const unavailableDates = checkDateRangeAvailability(dateStr, rentalDuration);

				if (unavailableDates.length > 0) {
					// Jika ada tanggal dalam rentang yang sudah dibooking, tidak lakukan apa-apa
					return false;
				}
				
				// Hapus semua pilihan sementara sebelumnya
				tempSelectedDates = [];
				$('.fc-day-temp-selected').removeClass('fc-day-temp-selected');
				
				// Tambahkan rentang tanggal berdasarkan durasi sewa ke pilihan sementara
				const startDate = new Date(dateStr);
				let datesAdded = 0;

				for (let i = 0; i < rentalDuration; i++) {
					const currentDate = new Date(startDate);
					currentDate.setDate(startDate.getDate() + i);
					const currentDateStr = currentDate.toISOString().split('T')[0];
					
					// Double check: pastikan tanggal tidak dibooking dan valid
					if (!isDateBooked(currentDateStr) && currentDate >= new Date()) {
						tempSelectedDates.push(currentDateStr);
						const dateCell = $(`.fc-day[data-date="${currentDateStr}"]`);
						dateCell.addClass('fc-day-temp-selected');
						datesAdded++;
					}
				}

				if (datesAdded === 0) {
					return false;
				}
				
				updateSelectedDatesList();
				return false;
			}
		});
		
		calendar.render();
	}
            
     function updateSelectedDatesList() {
        const container = $('#selectedDatesList');
        container.empty();
        
        // Tampilkan tanggal yang sudah confirmed
        if (selectedDates.length > 0) {
            container.append('<h5 style="color: #28a745; margin-bottom: 10px;">Tanggal Terpilih:</h5>');
            
            // Urutkan tanggal
            const sortedConfirmed = [...selectedDates].sort((a, b) => new Date(a) - new Date(b));
            
            if (sortedConfirmed.length > 1) {
                const startDate = new Date(sortedConfirmed[0]);
                const endDate = new Date(sortedConfirmed[sortedConfirmed.length - 1]);
                
                const formattedStart = startDate.toLocaleDateString('id-ID', {
                    day: 'numeric',
                    month: 'short'
                });
                
                const formattedEnd = endDate.toLocaleDateString('id-ID', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric'
                });
                
                container.append(`
                    <span class="selected-date-badge" style="background-color: #28a745;">${formattedStart} - ${formattedEnd} (${sortedConfirmed.length} hari)</span>
                `);
            } else {
                const formattedDate = new Date(sortedConfirmed[0]).toLocaleDateString('id-ID', {
                    weekday: 'short',
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric'
                });
                
                container.append(`
                    <span class="selected-date-badge" style="background-color: #28a745;">${formattedDate}</span>
                `);
            }
        }
        
        // Tampilkan tanggal yang dipilih sementara
        if (tempSelectedDates.length > 0) {
            if (selectedDates.length > 0) {
                container.append('<br><br>');
            }
            container.append('<h5 style="color: #717fe0; margin-bottom: 10px;">Pilihan Sementara:</h5>');
            
            // Urutkan tanggal sementara
            const sortedTemp = [...tempSelectedDates].sort((a, b) => new Date(a) - new Date(b));
            
            if (sortedTemp.length > 1) {
                const startDate = new Date(sortedTemp[0]);
                const endDate = new Date(sortedTemp[sortedTemp.length - 1]);
                
                const formattedStart = startDate.toLocaleDateString('id-ID', {
                    day: 'numeric',
                    month: 'short'
                });
                
                const formattedEnd = endDate.toLocaleDateString('id-ID', {
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric'
                });
                
                container.append(`
                    <span class="selected-date-badge" style="background-color: #717fe0;">${formattedStart} - ${formattedEnd} (${sortedTemp.length} hari)</span>
                `);
            } else {
                const formattedDate = new Date(sortedTemp[0]).toLocaleDateString('id-ID', {
                    weekday: 'short',
                    day: 'numeric',
                    month: 'short',
                    year: 'numeric'
                });
                
                container.append(`
                    <span class="selected-date-badge" style="background-color: #717fe0;">${formattedDate}</span>
                `);
            }
        }
        
        // Jika tidak ada tanggal yang dipilih sama sekali
        if (selectedDates.length === 0 && tempSelectedDates.length === 0) {
            container.append('<p>Belum ada tanggal dipilih</p>');
        }
    }

	// Validasi sebelum checkout
    $('form').on('submit', function(e) {
        // Cek apakah ini form checkout
        if ($(this).find('button[name="checkout"]').length > 0) {
            let allDatesSelected = true;
            let missingProducts = [];
            
            // Loop melalui semua produk di keranjang
            $('.table_row').each(function() {
                const row = $(this);
                const productName = row.find('.column-2 a').text().trim();
                const productId = row.find('input[name^="quantity"]').attr('name').match(/\d+/)[0];
                const bookingDates = $('#booking-dates-' + productId).val();
                
                // Cek apakah tanggal booking sudah dipilih
                if (!bookingDates || bookingDates.trim() === '') {
                    allDatesSelected = false;
                    missingProducts.push(productName);
                }
            });
            
            // Jika ada produk yang belum dipilih tanggal bookingnya
            if (!allDatesSelected) {
                e.preventDefault(); // Mencegah form submit
                
                let message = 'Harap pilih tanggal booking untuk produk berikut:\n\n';
                missingProducts.forEach((product, index) => {
                    message += `${index + 1}. ${product}\n`;
                });
                message += '\nSilakan klik tombol "Pilih Tanggal" untuk memilih tanggal booking sebelum melanjutkan checkout.';
                
                alert(message);
                return false;
            }
        }
    });

	$('#confirmBookingDates').on('click', function() {
		if (tempSelectedDates.length === 0 && selectedDates.length === 0) {
			alert('Silakan pilih setidaknya satu tanggal');
			return;
		}
		
		// Jika ada pilihan sementara, gunakan itu. Jika tidak, tetap gunakan yang lama
		const finalDates = tempSelectedDates.length > 0 ? tempSelectedDates : selectedDates;
		
		// Simpan tanggal yang dipilih
		$('#booking-dates-' + currentProductId).val(finalDates.join(','));
		
		// Format tampilan tanggal
		let formattedText;
		if (finalDates.length > 1) {
			const sortedDates = [...finalDates].sort((a, b) => new Date(a) - new Date(b));
			const startDate = new Date(sortedDates[0]);
			const endDate = new Date(sortedDates[sortedDates.length - 1]);
			
			formattedText = `${startDate.getDate()} - ${endDate.getDate()} ${endDate.toLocaleDateString('id-ID', { month: 'short' })} (${finalDates.length} hari)`;
		} else {
			formattedText = new Date(finalDates[0]).toLocaleDateString('id-ID', {
				day: 'numeric',
				month: 'short',
				year: 'numeric'
			});
		}

		$('#selected-dates-' + currentProductId).html(formattedText);
		
		// Update selectedDates dan reset tempSelectedDates
		selectedDates = [...finalDates];
		tempSelectedDates = [];
		$('.fc-day-temp-selected').removeClass('fc-day-temp-selected');
		
		// Tutup modal
		$('#calendarModal').hide();
	});

// Hapus event handler yang mungkin duplikat
    $(document).off('click', '.btn-num-product-down').off('click', '.btn-num-product-up').off('change', '.num-product');

    // // Fungsi untuk menghitung ulang total
    // function updateTotals() {
	// 	var grandTotal = 0;
		
	// 	// Loop melalui semua produk di keranjang
	// 	$('.table_row').each(function() {
	// 		var row = $(this);
			
	// 		// Coba ambil harga dari data attribute terlebih dahulu
	// 		var hargaSatuan = parseInt(row.find('.column-3').attr('data-price'));
			
	// 		// Jika tidak ada data-price, ambil dari parsing text
	// 		if (!hargaSatuan || isNaN(hargaSatuan)) {
	// 			var priceText = row.find('.column-3').text();
	// 			var priceMatch = priceText.match(/Rp\s*([\d,.]+)/);
				
	// 			if (priceMatch) {
	// 				// Hapus titik/koma pemisah ribuan dan konversi ke integer
	// 				hargaSatuan = parseInt(priceMatch[1].replace(/[.,]/g, '')) || 0;
	// 			} else {
	// 				hargaSatuan = 0;
	// 			}
	// 		}
			
	// 		// Ambil quantity dari input hidden
	// 		var quantityInput = row.find('input[name^="quantity"]');
	// 		var quantity = parseInt(quantityInput.val()) || 1;
			
	// 		// Hitung subtotal
	// 		var subtotal = hargaSatuan * quantity;
			
	// 		// Update tampilan subtotal di kolom
	// 		var formattedSubtotal = 'Rp ' + subtotal.toLocaleString('id-ID');
	// 		row.find('.column-5').text(formattedSubtotal);
			
	// 		grandTotal += subtotal;
			
	// 		console.log(`Produk: Harga satuan: ${hargaSatuan}, Quantity: ${quantity}, Subtotal: ${subtotal}`);
	// 	});
		
	// 	// Update grand total dengan format yang benar
	// 	var formattedGrandTotal = 'Rp ' + grandTotal.toLocaleString('id-ID');
		
	// 	// Update di semua tempat yang menampilkan total
	// 	$('.size-209 .mtext-110.cl2').text(formattedGrandTotal);
		
	// 	// Update jumlah item di icon cart
	// 	var itemCount = $('.table_row').length;
	// 	$('.icon-header-noti.js-show-cart').attr('data-notify', itemCount);
		
	// 	console.log(`Grand Total: ${grandTotal}, Formatted: ${formattedGrandTotal}`);
	// }

    // // Handle tombol minus
    // $(document).on('click', '.btn-num-product-down', function(e) {
    //     e.preventDefault();
    //     var input = $(this).next('.num-product');
    //     var currentVal = parseInt(input.val()) || 1;
    //     if (currentVal > 1) {
    //         input.val(currentVal - 1).trigger('change');
    //     }
    // });

    // // Handle tombol plus
    // $(document).on('click', '.btn-num-product-up', function(e) {
    //     e.preventDefault();
    //     var input = $(this).prev('.num-product');
    //     var currentVal = parseInt(input.val()) || 1;
    //     input.val(currentVal + 1).trigger('change');
    // });

    // // Handle perubahan manual
    // $(document).on('change', '.num-product', function() {
    //     var currentVal = parseInt($(this).val()) || 1;
    //     if (currentVal < 1) {
    //         $(this).val(1);
    //     }
    //     updateTotals();
    // });

    // // Inisialisasi pertama kali
    // updateTotals();
});

$(document).ready(function() {
    // Cek apakah user sudah menyetujui terms
    <?php if (!$_SESSION['terms_accepted']): ?>
        // Tampilkan modal terms
        $('#termsModal').addClass('show');
        // Disable scrolling pada body
        $('body').css('overflow', 'hidden');
    <?php endif; ?>
    
    // Handle checkbox change
    $('#termsAcceptCheckbox').on('change', function() {
        const acceptBtn = $('#acceptTermsBtn');
        if ($(this).is(':checked')) {
            acceptBtn.prop('disabled', false);
        } else {
            acceptBtn.prop('disabled', true);
        }
    });
});

function acceptTerms() {
    // Set session via AJAX
    $.ajax({
        url: 'set_terms_accepted.php',
        method: 'POST',
        data: { accept_terms: true },
        success: function(response) {
            // Tutup modal
            $('#termsModal').removeClass('show');
            // Enable scrolling kembali
            $('body').css('overflow', 'auto');
        },
        error: function() {
            alert('Terjadi kesalahan. Silakan coba lagi.');
        }
    });
}

function declineTerms() {
    // Redirect ke halaman utama
    alert('Anda harus menyetujui Syarat & Ketentuan untuk dapat mengakses halaman ini.');
    window.location.href = 'index.php';
}
</script>



<!-- Add this JavaScript right before the closing </body> tag -->
<script>
// Payment proof file input handler
document.getElementById('paymentProofInput').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        // Check file size (max 2MB)
        if (file.size > 2 * 1024 * 1024) {
            alert('Ukuran file terlalu besar. Maksimal 2MB.');
            this.value = ''; // Clear the file input
            return;
        }
        
        // Check file type
        const validTypes = ['image/jpeg', 'image/png', 'application/pdf'];
        const fileType = file.type.toLowerCase();
        const fileExt = file.name.split('.').pop().toLowerCase();
        const isValidType = validTypes.includes(fileType) || 
                          (fileExt === 'pdf' && fileType === 'application/octet-stream') || 
                          (fileExt === 'jpg' && fileType === 'image/jpg');
        
        if (!isValidType) {
            alert('Format file tidak didukung. Harap unggah JPG, PNG, atau PDF.');
            this.value = ''; // Clear the file input
            return;
        }
        
        // Display file name
        document.getElementById('paymentProofName').textContent = file.name;
        
        // Show preview if image
        if (fileType.includes('image')) {
            const reader = new FileReader();
            reader.onload = function(event) {
                document.getElementById('payment-preview-image').src = event.target.result;
                document.getElementById('payment-preview').style.display = 'block';
            };
            reader.readAsDataURL(file);
        } else {
            // For PDF files, show a generic icon
            document.getElementById('payment-preview-image').src = 'images/pdf-icon.png';
            document.getElementById('payment-preview').style.display = 'block';
        }
    }
});

function removePaymentProof() {
    document.getElementById('paymentProofInput').value = '';
    document.getElementById('paymentProofName').textContent = 'Belum ada file dipilih';
    document.getElementById('payment-preview').style.display = 'none';
    document.getElementById('payment-preview-image').src = '#';
}
</script>

</body>
</html>