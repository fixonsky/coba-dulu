<?php
// File: booking_cleanup_api.php (FIXED VERSION)
// API endpoint untuk memicu cleanup booking dates dari frontend

session_start();
header('Content-Type: application/json');

// Logging untuk debugging
ini_set('log_errors', 1);
error_reporting(E_ALL);

try {
    // Pastikan file cleanup ada
    if (!file_exists(__DIR__ . '/cleanup_completed_bookings.php')) {
        throw new Exception('Cleanup script file not found at: ' . __DIR__ . '/cleanup_completed_bookings.php');
    }
    
    require_once 'cleanup_completed_bookings.php';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        error_log("Booking cleanup API called via POST");
        
        $result = cleanupCompletedBookings();
        
        if (isset($result['error'])) {
            echo json_encode([
                'success' => false,
                'message' => 'Cleanup failed: ' . $result['error'],
                'details' => $result
            ]);
        } else {
            echo json_encode([
                'success' => true,
                'message' => $result['message'] ?? 'Cleanup completed successfully',
                'cleaned_count' => $result['cleaned'] ?? 0,
                'details' => $result['details'] ?? []
            ]);
        }
    } else {
        // GET request - return status saja
        echo json_encode([
            'success' => true,
            'message' => 'Booking cleanup API is ready',
            'available_methods' => ['POST'],
            'timestamp' => date('Y-m-d H:i:s')
        ]);
    }
    
} catch (Exception $e) {
    error_log("Booking cleanup API error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => 'Cleanup failed: ' . $e->getMessage(),
        'error_details' => [
            'file' => $e->getFile(),
            'line' => $e->getLine()
        ]
    ]);
}
?>