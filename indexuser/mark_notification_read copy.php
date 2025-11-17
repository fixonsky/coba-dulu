<?php

session_name('penyewa_session');
session_start();
require_once 'db_connection.php';

header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

// PERBAIKAN: Handle both POST and JSON input
$notificationId = null;

// Cek apakah data dikirim sebagai JSON (dari JavaScript)
$input = json_decode(file_get_contents('php://input'), true);
if ($input && isset($input['notif_id'])) {
    $notificationId = (int)$input['notif_id'];
}
// Fallback ke POST method untuk compatibility
elseif (isset($_POST['notification_id'])) {
    $notificationId = (int)$_POST['notification_id'];
}

if (!$notificationId) {
    echo json_encode(['success' => false, 'message' => 'Notification ID required']);
    exit;
}

$userId = (int)$_SESSION['id_user'];

try {
    $conn = getDBConnection();
    
    // Update notification sebagai read
    $query = "UPDATE notifications_penyewa 
            SET is_read = 1, updated_at = NOW() 
            WHERE id = ? AND id_user = ? AND is_read = 0";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param("ii", $notificationId, $userId);
    
    if ($stmt->execute()) {
        // Hitung jumlah unread notifications yang tersisa
        $countQuery = "SELECT COUNT(*) as unread_count 
                       FROM notifications_penyewa 
                       WHERE id_user = ? AND is_read = 0";
        $countStmt = $conn->prepare($countQuery);
        $countStmt->bind_param("i", $userId);
        $countStmt->execute();
        $countResult = $countStmt->get_result();
        $unreadCount = $countResult->fetch_assoc()['unread_count'];
        
        echo json_encode([
            'success' => true, 
            'message' => 'Notification marked as read',
            'unread_count' => $unreadCount
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update notification']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>