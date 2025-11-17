<?php
echo "=== DEBUG PRODUCT DETAIL ===<br>";

// 1. Test error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);
echo "1. Error reporting enabled<br>";

// 2. Test session
try {
    session_name('penyewa_session');
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    echo "2. Session OK - Status: " . session_status() . "<br>";
    if (isset($_SESSION['id_user'])) {
        echo "   User ID: " . $_SESSION['id_user'] . "<br>";
    } else {
        echo "   No user session<br>";
    }
} catch (Exception $e) {
    echo "2. Session ERROR: " . $e->getMessage() . "<br>";
}

// 3. Test cart_functions.php
try {
    require_once 'cart_functions.php';
    echo "3. cart_functions.php loaded OK<br>";
} catch (Exception $e) {
    echo "3. cart_functions.php ERROR: " . $e->getMessage() . "<br>";
    die("Stopping here due to cart_functions error");
}

// 4. Test database connection
try {
    $conn = new mysqli("localhost", "root", "password123", "daftar_akun");
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    echo "4. Database connection OK<br>";
    $conn->set_charset("utf8");
} catch (Exception $e) {
    echo "4. Database ERROR: " . $e->getMessage() . "<br>";
    die("Stopping here due to database error");
}

// 5. Test simple query
try {
    $result = $conn->query("SELECT COUNT(*) as total FROM form_katalog LIMIT 1");
    if ($result) {
        $row = $result->fetch_assoc();
        echo "5. Simple query OK - Total kostum: " . $row['total'] . "<br>";
    } else {
        throw new Exception("Query failed: " . $conn->error);
    }
} catch (Exception $e) {
    echo "5. Simple query ERROR: " . $e->getMessage() . "<br>";
}

// 6. Test notification functions
try {
    echo "6. Testing notification functions...<br>";
    
    function testTimeAgo($datetime) {
        $time = time() - strtotime($datetime);
        
        if ($time < 60) return 'Baru saja';
        if ($time < 3600) return floor($time/60) . ' menit yang lalu';
        return 'OK';
    }
    
    echo "   timeAgo function: " . testTimeAgo('2024-01-01 12:00:00') . "<br>";
    
    // Test notification query dengan user yang bermasalah
    if (isset($_SESSION['id_user'])) {
        $userId = $_SESSION['id_user'];
        echo "   Testing notifications for user: $userId<br>";
        
        // Query sederhana untuk test
        $sql = "SELECT COUNT(*) as count FROM notifications_penyewa WHERE id_user = ?";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                $row = $result->fetch_assoc();
                echo "   Existing notifications: " . $row['count'] . "<br>";
            } else {
                echo "   Execute failed: " . $stmt->error . "<br>";
            }
            $stmt->close();
        } else {
            echo "   Prepare failed: " . $conn->error . "<br>";
        }
    }
    
} catch (Exception $e) {
    echo "6. Notification functions ERROR: " . $e->getMessage() . "<br>";
}

// 7. Test complex query (yang mungkin bermasalah)
if (isset($_SESSION['id_user'])) {
    try {
        echo "7. Testing complex notification query...<br>";
        $userId = $_SESSION['id_user'];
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
                  LIMIT 1";
        
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                echo "   Complex query executed OK<br>";
                if ($result->num_rows > 0) {
                    echo "   Found " . $result->num_rows . " rows<br>";
                } else {
                    echo "   No rows found (normal)<br>";
                }
            } else {
                echo "   Complex query execute failed: " . $stmt->error . "<br>";
            }
            $stmt->close();
        } else {
            echo "   Complex query prepare failed: " . $conn->error . "<br>";
        }
    } catch (Exception $e) {
        echo "7. Complex query ERROR: " . $e->getMessage() . "<br>";
    }
}

// 8. Test product query
if (isset($_GET['id'])) {
    try {
        echo "8. Testing product query with ID: " . $_GET['id'] . "<br>";
        $kostumId = $_GET['id'];
        
        $query = "SELECT f.id, f.judul_post, f.status
                  FROM form_katalog f
                  WHERE f.id = ? AND f.status = 'published'";
        $stmt = $conn->prepare($query);
        if ($stmt) {
            $stmt->bind_param("i", $kostumId);
            if ($stmt->execute()) {
                $result = $stmt->get_result();
                if ($result->num_rows > 0) {
                    $kostum = $result->fetch_assoc();
                    echo "   Product found: " . $kostum['judul_post'] . "<br>";
                } else {
                    echo "   Product NOT found with ID: $kostumId<br>";
                }
            } else {
                echo "   Product query execute failed: " . $stmt->error . "<br>";
            }
            $stmt->close();
        } else {
            echo "   Product query prepare failed: " . $conn->error . "<br>";
        }
    } catch (Exception $e) {
        echo "8. Product query ERROR: " . $e->getMessage() . "<br>";
    }
} else {
    echo "8. No product ID provided<br>";
}

echo "<br>=== DEBUG COMPLETE ===<br>";
echo "If you see this message, the issue is not in the basic components.<br>";
echo "The problem might be in a specific function that's called later in the original file.<br>";

$conn->close();
?>