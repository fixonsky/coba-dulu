<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);
session_start();

header('Content-Type: application/json');

// Debug log
file_put_contents('debug.log', "[" . date('Y-m-d H:i:s') . "] Request Data:\n" . 
    print_r([
        'POST' => $_POST,
        'SESSION' => $_SESSION
    ], true) . "\n", FILE_APPEND);

// Validasi minimal
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed']);
    exit;
}

require_once 'cart_functions.php';

try {
    $productId = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    $quantity = isset($_POST['quantity']) ? (int)$_POST['quantity'] : 1;
    
    if ($productId <= 0) {
        throw new Exception("Invalid product ID");
    }

    $result = addToCart($productId, $quantity);
    
    if ($result['status'] !== 'success') {
        throw new Exception($result['message']);
    }

    echo json_encode([
        'status' => 'success',
        'message' => $result['message'],
        'cart_count' => getCartCount()
    ]);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'status' => 'error',
        'message' => $e->getMessage()
    ]);
}
?>