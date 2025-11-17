<?php
session_start();
header('Content-Type: application/json');

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    
    if ($conn->connect_error) {
        throw new Exception("Database connection failed: " . $conn->connect_error);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (isset($input['notification_id'])) {
        $notif_id = $input['notification_id'];
        
        // Jika ID dimulai dengan 'admin_notif_', tandai sebagai dibaca di tabel notifications_admin
        if (strpos($notif_id, 'admin_notif_') === 0) {
            $id = str_replace('admin_notif_', '', $notif_id);
            $updateQuery = "UPDATE notifications_admin SET is_read = 1 WHERE id = ?";
            $stmt = $conn->prepare($updateQuery);
            $stmt->bind_param("i", $id);
            $stmt->execute();
        }
        
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid notification ID']);
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>