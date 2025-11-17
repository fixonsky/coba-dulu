<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "=== ADVANCED DEBUG PRODUCT DETAIL ===<br>";

// Simulasi exact sama seperti product-detail.php
session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

echo "User ID: " . ($_SESSION['id_user'] ?? 'Not set') . "<br>";
echo "Product ID: " . ($_GET['id'] ?? 'Not set') . "<br><br>";

try {
    require_once 'cart_functions.php';
    echo "✓ cart_functions.php loaded<br>";
} catch (Exception $e) {
    echo "✗ cart_functions.php ERROR: " . $e->getMessage() . "<br>";
    die();
}

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    echo "✗ Database connection failed: " . $conn->connect_error . "<br>";
    die();
}
$conn->set_charset("utf8");
echo "✓ Database connected<br>";

// Test timeAgo function
function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'Baru saja';
    if ($time < 3600) return floor($time/60) . ' menit yang lalu';
    if ($time < 86400) return floor($time/3600) . ' jam yang lalu';
    if ($time < 2592000) return floor($time/86400) . ' hari yang lalu';
    if ($time < 31536000) return floor($time/2592000) . ' bulan yang lalu';
    return floor($time/31536000) . ' tahun yang lalu';
}

// Test checkAndCreateDueNotifications
function testCheckAndCreateDueNotifications($conn, $userId) {
    echo "<br>--- Testing checkAndCreateDueNotifications ---<br>";
    try {
        $today = date('Y-m-d');
        echo "Today: $today<br>";
        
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
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("isis", $userId, $today, $userId, $today);
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        echo "✓ checkAndCreateDueNotifications query OK - Found: " . $result->num_rows . " rows<br>";
        
        $stmt->close();
        return true;
    } catch (Exception $e) {
        echo "✗ checkAndCreateDueNotifications ERROR: " . $e->getMessage() . "<br>";
        return false;
    }
}

// Test checkAndCreateOverdueNotifications  
function testCheckAndCreateOverdueNotifications($conn, $userId) {
    echo "<br>--- Testing checkAndCreateOverdueNotifications ---<br>";
    try {
        $today = date('Y-m-d');
        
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
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("sisss", $today, $userId, $today, $userId, $today);
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        echo "✓ checkAndCreateOverdueNotifications query OK - Found: " . $result->num_rows . " rows<br>";
        
        // Proses hasil (tanpa insert untuk test)
        $count = 0;
        while ($row = $result->fetch_assoc()) {
            $count++;
            echo "  Row $count: " . $row['nama_kostum'] . " (overdue: " . $row['days_overdue'] . " days)<br>";
        }
        
        $stmt->close();
        return true;
    } catch (Exception $e) {
        echo "✗ checkAndCreateOverdueNotifications ERROR: " . $e->getMessage() . "<br>";
        return false;
    }
}

// Test getPenyewaNotifications
function testGetPenyewaNotifications($conn, $userId) {
    echo "<br>--- Testing getPenyewaNotifications ---<br>";
    try {
        // Test checkAndCreateDueNotifications dulu
        if (!testCheckAndCreateDueNotifications($conn, $userId)) {
            return false;
        }
        
        $sql = "SELECT id, title, message, type, is_read, id_transaksi, created_at 
                FROM notifications_penyewa 
                WHERE id_user = ? 
                ORDER BY created_at DESC 
                LIMIT 10";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("i", $userId);
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        echo "✓ getPenyewaNotifications query OK - Found: " . $result->num_rows . " notifications<br>";
        
        $notifications = [];
        $count = 0;
        while ($row = $result->fetch_assoc()) {
            $count++;
            echo "  Notification $count: " . $row['type'] . " - " . $row['title'] . "<br>";
            $notifications[] = $row;
        }
        
        $stmt->close();
        return $notifications;
    } catch (Exception $e) {
        echo "✗ getPenyewaNotifications ERROR: " . $e->getMessage() . "<br>";
        return false;
    }
}

// Test semua fungsi notifikasi
if (isset($_SESSION['id_user'])) {
    echo "<br>=== TESTING NOTIFICATION FUNCTIONS ===<br>";
    
    $userId = $_SESSION['id_user'];
    
    // Test individual functions
    $dueResult = testCheckAndCreateDueNotifications($conn, $userId);
    $overdueResult = testCheckAndCreateOverdueNotifications($conn, $userId);
    $notifResult = testGetPenyewaNotifications($conn, $userId);
    
    if ($dueResult && $overdueResult && $notifResult !== false) {
        echo "<br>✓ All notification functions working<br>";
    } else {
        echo "<br>✗ Some notification functions failed<br>";
    }
}

// Test kostum loading
if (isset($_GET['id'])) {
    echo "<br>=== TESTING KOSTUM LOADING ===<br>";
    
    $kostumId = $_GET['id'];
    
    try {
        $query = "SELECT f.id, f.judul_post, f.ukuran, f.harga_sewa, f.foto_kostum, 
                     f.kategori, f.series, f.karakter, f.gender, f.deskripsi, f.jumlah_hari, 
                     f.kebijakan_penyewaan, t.name AS nama_toko, t.username AS username_toko,
                     f.stok, f.status
              FROM form_katalog f
              JOIN data_toko t ON f.id_user = t.id_user
              WHERE f.id = ? AND f.status = 'published'";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        
        $stmt->bind_param("i", $kostumId);
        if (!$stmt->execute()) {
            throw new Exception("Execute failed: " . $stmt->error);
        }
        
        $result = $stmt->get_result();
        $kostum = $result->fetch_assoc();
        
        if (!$kostum) {
            throw new Exception("Product not found with ID: " . $kostumId);
        }
        
        echo "✓ Kostum loaded: " . $kostum['judul_post'] . "<br>";
        echo "  Foto: " . $kostum['foto_kostum'] . "<br>";
        echo "  Stok: " . $kostum['stok'] . "<br>";
        
        // Test foto array
        $foto_kostum = explode(',', $kostum['foto_kostum']);
        $kostum['foto_array'] = array_map('trim', $foto_kostum);
        echo "  Foto array count: " . count($kostum['foto_array']) . "<br>";
        
        $stmt->close();
        
    } catch (Exception $e) {
        echo "✗ Kostum loading ERROR: " . $e->getMessage() . "<br>";
    }
}

// Test reviews loading
if (isset($_GET['id'])) {
    echo "<br>=== TESTING REVIEWS LOADING ===<br>";
    
    try {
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
        if (!$reviewsStmt) {
            throw new Exception("Reviews prepare failed: " . $conn->error);
        }
        
        $reviewsStmt->bind_param("i", $_GET['id']);
        if (!$reviewsStmt->execute()) {
            throw new Exception("Reviews execute failed: " . $reviewsStmt->error);
        }
        
        $reviewsResult = $reviewsStmt->get_result();
        $reviews = $reviewsResult->fetch_all(MYSQLI_ASSOC);
        
        echo "✓ Reviews loaded: " . count($reviews) . " reviews<br>";
        
        // Calculate average rating
        $avgRating = 0;
        $totalReviews = count($reviews);
        if ($totalReviews > 0) {
            $totalRating = array_sum(array_column($reviews, 'rating'));
            $avgRating = round($totalRating / $totalReviews, 1);
        }
        echo "  Average rating: $avgRating ($totalReviews reviews)<br>";
        
        $reviewsStmt->close();
        
    } catch (Exception $e) {
        echo "✗ Reviews loading ERROR: " . $e->getMessage() . "<br>";
    }
}

echo "<br>=== ADVANCED DEBUG COMPLETE ===<br>";
echo "All major components tested. If original file still shows blank,<br>";
echo "the issue might be in HTML rendering, JavaScript, or a specific PHP construct.<br>";

$conn->close();
?>