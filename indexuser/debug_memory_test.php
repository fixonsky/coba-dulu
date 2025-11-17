<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set memory limit lebih tinggi untuk test
ini_set('memory_limit', '512M');
ini_set('max_execution_time', 60);

echo "=== MEMORY & HTML RENDERING TEST ===<br>";

session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
$conn->set_charset("utf8");

echo "User ID: " . ($_SESSION['id_user'] ?? 'Not set') . "<br>";
echo "Memory limit: " . ini_get('memory_limit') . "<br>";
echo "Current memory usage: " . round(memory_get_usage()/1024/1024, 2) . " MB<br><br>";

// Test 1: Simulasi loading SEMUA notifications (seperti di file asli)
if (isset($_SESSION['id_user'])) {
    echo "=== TEST 1: Loading ALL notifications ===<br>";
    $userId = $_SESSION['id_user'];
    
    $start_time = microtime(true);
    $start_memory = memory_get_usage();
    
    try {
        // Query yang sama seperti di file asli (tanpa LIMIT)
        $sql = "SELECT id, title, message, type, is_read, id_transaksi, created_at 
                FROM notifications_penyewa 
                WHERE id_user = ? 
                ORDER BY created_at DESC";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $allNotifications = [];
        $count = 0;
        while ($row = $result->fetch_assoc()) {
            $count++;
            $allNotifications[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'message' => $row['message'],
                'type' => $row['type'],
                'is_read' => $row['is_read'],
                'id_transaksi' => $row['id_transaksi'],
                'created_at' => $row['created_at'],
                'time_ago' => 'Test time ago',
                'class' => $row['type'] === 'costume_overdue_return' ? 'danger notification-overdue' : 'info',
                'icon' => 'fa-test'
            ];
            
            // Test memory setiap 100 records
            if ($count % 100 == 0) {
                $current_memory = memory_get_usage();
                $memory_diff = round(($current_memory - $start_memory)/1024/1024, 2);
                echo "Loaded $count notifications - Memory used: +{$memory_diff} MB<br>";
                
                // Jika memory usage terlalu besar, stop
                if ($memory_diff > 100) {
                    echo "❌ MEMORY ISSUE DETECTED! Stopping at $count records<br>";
                    break;
                }
            }
        }
        
        $end_time = microtime(true);
        $end_memory = memory_get_usage();
        
        $execution_time = round($end_time - $start_time, 2);
        $memory_used = round(($end_memory - $start_memory)/1024/1024, 2);
        
        echo "✓ Loaded $count notifications in {$execution_time}s<br>";
        echo "✓ Memory used: {$memory_used} MB<br>";
        echo "✓ Peak memory: " . round(memory_get_peak_usage()/1024/1024, 2) . " MB<br>";
        
        $stmt->close();
        
        // Test processing notifications
        echo "<br>=== TEST 2: Processing notifications ===<br>";
        $unreadCount = 0;
        foreach ($allNotifications as $notification) {
            if (!$notification['is_read']) {
                $unreadCount++;
            }
        }
        echo "✓ Unread notifications: $unreadCount<br>";
        
        // Cek apakah ada infinite loop potential
        if ($count > 2000) {
            echo "⚠️ WARNING: Very large dataset ($count records) - potential performance issue<br>";
        }
        
    } catch (Exception $e) {
        echo "❌ ERROR in notifications loading: " . $e->getMessage() . "<br>";
    }
}

// Test 2: Simulasi HTML generation
echo "<br>=== TEST 3: HTML Generation Simulation ===<br>";

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>Test HTML</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body>
    <h1>Test HTML Generation</h1>
    
    <!-- Test notification rendering -->
    <?php if (isset($allNotifications) && is_array($allNotifications)): ?>
        <div class="notifications-test">
            <?php $displayed = 0; ?>
            <?php foreach ($allNotifications as $notification): ?>
                <?php if ($displayed < 20): // Limit untuk test ?>
                    <div class="notification-item <?php echo $notification['class']; ?>">
                        <div class="notification-title"><?php echo htmlspecialchars($notification['title']); ?></div>
                        <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                        <div class="notification-time"><?php echo $notification['time_ago']; ?></div>
                    </div>
                    <?php $displayed++; ?>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
        <p>Displayed <?php echo $displayed; ?> notifications (limited for test)</p>
    <?php endif; ?>
    
    <script>
        console.log('Test JavaScript loaded');
        // Test apakah ada JavaScript yang bermasalah
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM Content Loaded');
        });
    </script>
</body>
</html>
<?php
$html_content = ob_get_clean();
$html_size = strlen($html_content);

echo "✓ HTML generated successfully<br>";
echo "✓ HTML size: " . round($html_size/1024, 2) . " KB<br>";
echo "✓ Final memory usage: " . round(memory_get_usage()/1024/1024, 2) . " MB<br>";

// Test 3: Output HTML
echo "<br>=== TEST 4: HTML Output ===<br>";
echo "Click the link below to see if HTML renders properly:<br>";
echo "<a href='?show_html=1&id=" . ($_GET['id'] ?? '212') . "' target='_blank'>Show Test HTML</a><br>";

if (isset($_GET['show_html'])) {
    // Output the generated HTML
    echo $html_content;
    exit;
}

echo "<br>=== MEMORY TEST COMPLETE ===<br>";

$conn->close();
?>