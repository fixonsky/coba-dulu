<?php
// File: test_costume_notifications.php
// Script untuk test apakah notification system bekerja

include_once('transaksi.php');

// Ambil notifications
$notifications = getNotifications($conn);

echo "<h1>Test Costume Notifications</h1>";
echo "<h2>All Notifications (" . count($notifications) . "):</h2>";

if (empty($notifications)) {
    echo "<p>No notifications found</p>";
} else {
    foreach ($notifications as $notif) {
        echo "<div style='border: 1px solid #ccc; margin: 10px; padding: 10px;'>";
        echo "<h3>" . htmlspecialchars($notif['title']) . "</h3>";
        echo "<p><strong>Type:</strong> " . htmlspecialchars($notif['type']) . "</p>";
        echo "<p><strong>Message:</strong> " . htmlspecialchars($notif['message']) . "</p>";
        echo "<p><strong>Time:</strong> " . htmlspecialchars($notif['time']) . "</p>";
        echo "<p><strong>Read:</strong> " . ($notif['read'] ? 'Yes' : 'No') . "</p>";
        if (isset($notif['costume_data'])) {
            echo "<p><strong>Costume Data:</strong> " . json_encode($notif['costume_data']) . "</p>";
        }
        echo "</div>";
    }
}

// Test AJAX endpoint
echo "<h2>Test AJAX Endpoint:</h2>";
echo "<button onclick='testNotificationAjax()'>Test Notification AJAX</button>";
echo "<div id='ajax-result'></div>";

echo "<script>
function testNotificationAjax() {
    fetch('transaksi.php?ajax=notifications')
        .then(response => response.json())
        .then(data => {
            document.getElementById('ajax-result').innerHTML = '<pre>' + JSON.stringify(data, null, 2) + '</pre>';
        })
        .catch(error => {
            document.getElementById('ajax-result').innerHTML = '<p style=\"color: red;\">Error: ' + error.message + '</p>';
        });
}
</script>";
?>