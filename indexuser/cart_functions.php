<?php

if (session_status() === PHP_SESSION_NONE) {
    session_name('penyewa_session');
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once 'db_connection.php';

function addToCart($productId, $quantity = 1, $size = '') {
    if (!isset($_SESSION['id_user'])) {
        return ['status' => 'error', 'message' => 'User not logged in'];
    }

    $quantity = max(1, (int)$quantity);
    $productId = (int)$productId;
    $size = trim($size);

    $userId = $_SESSION['id_user'];

    $availableStock = checkProductStock($productId);
    if ($availableStock === false) {
        return ['status' => 'error', 'message' => 'Product not found'];
    }

    $conn = getDBConnection();
    
    // Cek apakah kolom size ada di tabel
    $checkColumn = $conn->query("SHOW COLUMNS FROM user_cart LIKE 'size'");
    $hasSize = $checkColumn->num_rows > 0;
    
    if ($hasSize) {
        // Check if item with same product and size already exists
        $stmt = $conn->prepare("SELECT quantity FROM user_cart WHERE user_id = ? AND product_id = ? AND size = ?");
        $stmt->bind_param("iis", $userId, $productId, $size);
        $stmt->execute();
        $result = $stmt->get_result();
        $currentQtyDB = $result->num_rows > 0 ? $result->fetch_assoc()['quantity'] : 0;
    } else {
        // Fallback untuk kolom size yang belum ada
        $stmt = $conn->prepare("SELECT quantity FROM user_cart WHERE user_id = ? AND product_id = ?");
        $stmt->bind_param("ii", $userId, $productId);
        $stmt->execute();
        $result = $stmt->get_result();
        $currentQtyDB = $result->num_rows > 0 ? $result->fetch_assoc()['quantity'] : 0;
    }
   
    $newQty = $currentQtyDB + $quantity;

    if ($newQty > $availableStock) {
        return ['status' => 'error', 'message' => 'Not enough stock available'];
    }

    // Update database
    if ($currentQtyDB > 0) {
        if ($hasSize) {
            $stmt = $conn->prepare("UPDATE user_cart SET quantity = ? WHERE user_id = ? AND product_id = ? AND size = ?");
            $stmt->bind_param("iiis", $newQty, $userId, $productId, $size);
        } else {
            $stmt = $conn->prepare("UPDATE user_cart SET quantity = ? WHERE user_id = ? AND product_id = ?");
            $stmt->bind_param("iii", $newQty, $userId, $productId);
        }
    } else {
        if ($hasSize) {
            $stmt = $conn->prepare("INSERT INTO user_cart (user_id, product_id, quantity, size) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("iiis", $userId, $productId, $quantity, $size);
        } else {
            $stmt = $conn->prepare("INSERT INTO user_cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
            $stmt->bind_param("iii", $userId, $productId, $quantity);
        }
    }
    $stmt->execute();

    // Update session cart with size key
    if (!isset($_SESSION['cart'][$userId])) {
        $_SESSION['cart'][$userId] = [];
    }
    
    $cartKey = $productId . '_' . $size;
    $_SESSION['cart'][$userId][$cartKey] = [
        'product_id' => $productId,
        'quantity' => $newQty,
        'size' => $size
    ];
    
    return ['status' => 'success', 'count' => getCartCount()];
}

function removeFromCart($productId, $size = '') {
    if (!isset($_SESSION['id_user'])) {
        return false;
    }
    
    $userId = $_SESSION['id_user'];

    // Remove from database
    $conn = getDBConnection();
    if ($size) {
        $stmt = $conn->prepare("DELETE FROM user_cart WHERE user_id = ? AND product_id = ? AND size = ?");
        $stmt->bind_param("iis", $userId, $productId, $size);
    } else {
        $stmt = $conn->prepare("DELETE FROM user_cart WHERE user_id = ? AND product_id = ?");
        $stmt->bind_param("ii", $userId, $productId);
    }
    $stmt->execute();

    // Remove from session
    $cartKey = $productId . '_' . $size;
    if (isset($_SESSION['cart'][$userId][$cartKey])) {
        unset($_SESSION['cart'][$userId][$cartKey]);
        return true;
    }
    return false;
}

function updateCartQuantity($productId, $quantity, $size = '') {
    if (!isset($_SESSION['id_user'])) {
        return ['status' => 'error', 'message' => 'User not logged in'];
    }
    
    $quantity = max(1, (int)$quantity);
    $productId = (int)$productId;
    $userId = $_SESSION['id_user'];

    // Check available stock
    $availableStock = checkProductStock($productId);
    if ($availableStock === false) {
        return ['status' => 'error', 'message' => 'Product not found'];
    }

    if ($quantity > $availableStock) {
        return ['status' => 'error', 'message' => 'Not enough stock available'];
    }

    // Update database
    $conn = getDBConnection();
    $stmt = $conn->prepare("UPDATE user_cart SET quantity = ? WHERE user_id = ? AND product_id = ? AND size = ?");
    $stmt->bind_param("iiis", $quantity, $userId, $productId, $size);
    $stmt->execute();

    // Update session
    $cartKey = $productId . '_' . $size;
    $_SESSION['cart'][$userId][$cartKey] = [
        'product_id' => $productId,
        'quantity' => $quantity,
        'size' => $size
    ];
    
    return ['status' => 'success', 'count' => getCartCount()];
}
    
function getCartItems() {
    if (!isset($_SESSION['id_user'])) {
        return [];
    }
    
    $userId = $_SESSION['id_user'];

    if (!isset($_SESSION['cart'][$userId]) || empty($_SESSION['cart'][$userId])) {
        loadCartFromDatabase($userId);
    }

    return $_SESSION['cart'][$userId] ?? [];
}

function getCartCount() {
    if (!isset($_SESSION['id_user'])) {
        return 0;
    }
    
    $userId = $_SESSION['id_user'];
    
    // If session cart is empty but user is logged in, load from database
    if (!isset($_SESSION['cart'][$userId])) {
        loadCartFromDatabase($userId);
    }
    
    $totalCount = 0;
    foreach ($_SESSION['cart'][$userId] ?? [] as $item) {
        $totalCount += $item['quantity'];
    }
    
    return $totalCount;
}

function getCartTotalAmount() {
    if (!isset($_SESSION['id_user'])) {
        return 0;
    }
    $userId = $_SESSION['id_user'];
    $conn = getDBConnection();
    $total = 0;
    $stmt = $conn->prepare("SELECT uc.quantity, fk.harga_sewa FROM user_cart uc JOIN form_katalog fk ON uc.product_id = fk.id WHERE uc.user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $total += $row['quantity'] * $row['harga_sewa'];
    }
    return $total;
}

function clearCart() {
    if (!isset($_SESSION['id_user'])) {
        return false;
    }
    
    $userId = $_SESSION['id_user'];

    // Clear database
    $conn = getDBConnection();
    $stmt = $conn->prepare("DELETE FROM user_cart WHERE user_id = ?");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $_SESSION['cart'][$userId] = [];
    return true;
}

function loadCartFromDatabase($userId) {
    $conn = getDBConnection();
    
    // Cek apakah kolom size ada di tabel
    $checkColumn = $conn->query("SHOW COLUMNS FROM user_cart LIKE 'size'");
    $hasSize = $checkColumn->num_rows > 0;
    
    if ($hasSize) {
        $stmt = $conn->prepare("SELECT product_id, quantity, size FROM user_cart WHERE user_id = ?");
    } else {
        $stmt = $conn->prepare("SELECT product_id, quantity, '' as size FROM user_cart WHERE user_id = ?");
    }
    
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $_SESSION['cart'][$userId] = [];
    while ($row = $result->fetch_assoc()) {
        $size = $row['size'] ?? '';
        $cartKey = $row['product_id'] . '_' . $size;
        $_SESSION['cart'][$userId][$cartKey] = [
            'product_id' => $row['product_id'],
            'quantity' => $row['quantity'],
            'size' => $size
        ];
    }
}

// Helper function untuk cek stok produk
function checkProductStock($productId) {
    $conn = getDBConnection();
    $stmt = $conn->prepare("SELECT stok FROM form_katalog WHERE id = ?");
    $stmt->bind_param("i", $productId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        return false;
    }

    $row = $result->fetch_assoc();
    return (int)$row['stok'];
}
?>