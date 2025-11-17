<?php
// File: debug_notification_system.php
// Debug script to test notification system

require_once 'koneksi.php';

echo "<h1>Debug Notification System</h1>";

// Test 1: Check if notifications_admin table exists
echo "<h2>1. Check notifications_admin table</h2>";
$checkTable = $conn->query("SHOW TABLES LIKE 'notifications_admin'");
if ($checkTable->num_rows > 0) {
    echo "✅ Table exists<br>";
    
    // Get all notifications
    $allNotifs = $conn->query("SELECT * FROM notifications_admin ORDER BY created_at DESC LIMIT 10");
    echo "Total notifications: " . $allNotifs->num_rows . "<br>";
    
    if ($allNotifs->num_rows > 0) {
        echo "<table border='1'>";
        echo "<tr><th>ID</th><th>Type</th><th>Title</th><th>Message</th><th>ID Transaksi</th><th>Is Read</th><th>Created At</th></tr>";
        while ($row = $allNotifs->fetch_assoc()) {
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . $row['type'] . "</td>";
            echo "<td>" . htmlspecialchars($row['title']) . "</td>";
            echo "<td>" . htmlspecialchars($row['message']) . "</td>";
            echo "<td>" . $row['id_transaksi'] . "</td>";
            echo "<td>" . ($row['is_read'] ? 'Yes' : 'No') . "</td>";
            echo "<td>" . $row['created_at'] . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
} else {
    echo "❌ Table does not exist<br>";
}

// Test 2: Test getNotifications function
echo "<h2>2. Test getNotifications function</h2>";
function getNotifications($conn) {
    $notifications = [];
    
    // Test admin notifications query
    $sql_admin_notifications = "SELECT id, type, title, message, id_transaksi, id_user, created_at, is_read 
                                FROM notifications_admin 
                                WHERE type IN ('provider_confirmed_received', 'provider_confirmed_returned', 
                                              'customer_received_costume', 'customer_returned_costume') 
                                AND is_read = 0 
                                ORDER BY created_at DESC 
                                LIMIT 20";
    $result_admin_notifications = $conn->query($sql_admin_notifications);
    
    if ($result_admin_notifications && $result_admin_notifications->num_rows > 0) {
        while ($row = $result_admin_notifications->fetch_assoc()) {
            $notifications[] = [
                'id' => 'admin_notif_' . $row['id'],
                'type' => $row['type'],
                'title' => $row['title'],
                'message' => $row['message'],
                'time' => 'Test time',
                'read' => $row['is_read'] == 1
            ];
        }
    }
    
    return $notifications;
}

$notifications = getNotifications($conn);
echo "getNotifications returned " . count($notifications) . " notifications<br>";

foreach ($notifications as $notif) {
    echo "- " . $notif['type'] . ": " . $notif['title'] . " (Read: " . ($notif['read'] ? 'Yes' : 'No') . ")<br>";
}

// Test 3: Create a test notification
echo "<h2>3. Create test notification</h2>";
$testSql = "INSERT INTO notifications_admin (type, title, message, id_transaksi, id_user, is_read) 
            VALUES ('customer_received_costume', 'Test Notification', 'This is a test notification', 'TEST001', 1, 0)";
if ($conn->query($testSql)) {
    echo "✅ Test notification created successfully<br>";
} else {
    echo "❌ Failed to create test notification: " . $conn->error . "<br>";
}

$conn->close();
?>