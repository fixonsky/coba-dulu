<?php

session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

// Enable error reporting dan logging
error_reporting(E_ALL);
ini_set('display_errors', 0); // Jangan tampilkan error di output
ini_set('log_errors', 1);
ini_set('error_log', 'error.log');

// Log semua input yang diterima
error_log("=== Submit Rating Debug ===");
error_log("POST data: " . print_r($_POST, true));
error_log("Session data: " . print_r($_SESSION, true));

if (!isset($_SESSION['id_user'])) {
    error_log("ERROR: User not logged in");
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    error_log("ERROR: Invalid request method: " . $_SERVER['REQUEST_METHOD']);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

// Cek apakah file db_connection.php ada
if (!file_exists('db_connection.php')) {
    error_log("ERROR: db_connection.php not found");
    echo json_encode(['success' => false, 'message' => 'Database connection file not found']);
    exit();
}

require_once 'db_connection.php';

try {
    error_log("Attempting to get database connection...");
    $conn = getDBConnection();
    
    if (!$conn) {
        error_log("ERROR: Failed to get database connection");
        echo json_encode(['success' => false, 'message' => 'Database connection failed']);
        exit();
    }
    
    error_log("Database connection successful");
    $user_id = $_SESSION['id_user'];
    
    // Test database connection
    $testQuery = "SELECT 1 as test";
    $testResult = $conn->query($testQuery);
    if (!$testResult) {
        error_log("ERROR: Database test query failed: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Database test failed']);
        exit();
    }
    error_log("Database test query successful");

    // Create reviews table if not exists
    error_log("Creating reviews table...");
    $createReviewsTable = "CREATE TABLE IF NOT EXISTS `costume_reviews` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `id_produk` int(11) NOT NULL,
        `id_user` int(11) NOT NULL,
        `id_transaksi` varchar(10) NOT NULL,
        `id_item` int(11) NOT NULL,
        `username` varchar(100) NOT NULL,
        `rating` int(1) NOT NULL,
        `review_text` text,
        `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        KEY `id_produk` (`id_produk`),
        KEY `id_user` (`id_user`),
        UNIQUE KEY `unique_review` (`id_transaksi`, `id_item`, `id_user`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    
    $tableResult = $conn->query($createReviewsTable);
    if (!$tableResult) {
        error_log("ERROR: Failed to create reviews table: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Failed to create reviews table']);
        exit();
    }
    error_log("Reviews table created/verified successfully");
    
    // Get input data
    $transaction_id = $_POST['transaction_id'] ?? '';
    $provider_id = $_POST['provider_id'] ?? '';
    $item_id = $_POST['item_id'] ?? '';
    $costume_name = $_POST['costume_name'] ?? '';
    $rating = intval($_POST['rating'] ?? 0);
    $review_text = trim($_POST['review_text'] ?? '');
    
    error_log("Input validation - transaction_id: $transaction_id, item_id: $item_id, rating: $rating");
    
    // Validate input
    if (empty($transaction_id) || empty($item_id) || $rating < 1 || $rating > 5) {
        error_log("ERROR: Input validation failed");
        echo json_encode(['success' => false, 'message' => 'Data tidak lengkap atau rating tidak valid']);
        exit();
    }
    
    error_log("Input validation passed");
    
    // Check if user_profiles table exists and check its structure
    $checkUserProfilesTable = "SHOW TABLES LIKE 'user_profiles'";
    $checkResult = $conn->query($checkUserProfilesTable);
    $hasUserProfiles = ($checkResult && $checkResult->num_rows > 0);
    
    error_log("User_profiles table exists: " . ($hasUserProfiles ? 'true' : 'false'));
    
    // If user_profiles exists, check its column structure
    $userProfilesStructure = [];
    if ($hasUserProfiles) {
        $columnsQuery = "SHOW COLUMNS FROM user_profiles";
        $columnsResult = $conn->query($columnsQuery);
        if ($columnsResult) {
            while ($row = $columnsResult->fetch_assoc()) {
                $userProfilesStructure[] = $row['Field'];
            }
        }
        error_log("User_profiles columns: " . implode(', ', $userProfilesStructure));
    }
    
    // Get product ID and username - use correct column names based on actual table structure
    error_log("Getting product data...");
    
    if ($hasUserProfiles && in_array('user_id', $userProfilesStructure)) {
        // Query with user_profiles join using correct column name 'user_id'
        $getProductQuery = "SELECT 
                                ti.id_produk, 
                                COALESCE(up.username, up.name, t.nama_lengkap, CONCAT('User_', t.id_user)) as username
                            FROM transaksi_items ti
                            JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                            LEFT JOIN user_profiles up ON t.id_user = up.user_id
                            WHERE ti.id_transaksi = ? AND ti.id_item = ? AND t.id_user = ?";
    } else if ($hasUserProfiles && in_array('id_user', $userProfilesStructure)) {
        // Query with user_profiles join using 'id_user' column
        $getProductQuery = "SELECT 
                                ti.id_produk, 
                                COALESCE(up.username, up.name, t.nama_lengkap, CONCAT('User_', t.id_user)) as username
                            FROM transaksi_items ti
                            JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                            LEFT JOIN user_profiles up ON t.id_user = up.id_user
                            WHERE ti.id_transaksi = ? AND ti.id_item = ? AND t.id_user = ?";
    } else {
        // Fallback query without user_profiles
        $getProductQuery = "SELECT 
                                ti.id_produk, 
                                COALESCE(t.nama_lengkap, CONCAT('User_', t.id_user)) as username
                            FROM transaksi_items ti
                            JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                            WHERE ti.id_transaksi = ? AND ti.id_item = ? AND t.id_user = ?";
    }
    
    error_log("Using query: " . $getProductQuery);
    
    $stmt = $conn->prepare($getProductQuery);
    if (!$stmt) {
        error_log("ERROR: Prepare failed for product query: " . $conn->error);
        error_log("Query being prepared: " . $getProductQuery);
        echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
        exit();
    }
    
    error_log("Binding parameters: transaction_id=$transaction_id, item_id=$item_id, user_id=$user_id");
    $stmt->bind_param("sii", $transaction_id, $item_id, $user_id);
    
    if (!$stmt->execute()) {
        error_log("ERROR: Execute failed for product query: " . $stmt->error);
        echo json_encode(['success' => false, 'message' => 'Database execute failed: ' . $stmt->error]);
        exit();
    }
    
    $result = $stmt->get_result();
    $data = $result->fetch_assoc();
    
    error_log("Product query result: " . print_r($data, true));
    
    if (!$data) {
        error_log("ERROR: Item transaksi tidak ditemukan");
        echo json_encode(['success' => false, 'message' => 'Item transaksi tidak ditemukan']);
        exit();
    }
    
    $product_id = $data['id_produk'];
    $username = $data['username'] ?: 'User_' . $user_id;
    
    error_log("Product data retrieved - product_id: $product_id, username: $username");
    
    // Check if review already exists
    error_log("Checking existing review...");
    $checkExistingQuery = "SELECT id FROM costume_reviews 
                          WHERE id_transaksi = ? AND id_item = ? AND id_user = ?";
    $checkStmt = $conn->prepare($checkExistingQuery);
    if (!$checkStmt) {
        error_log("ERROR: Prepare check failed: " . $conn->error);
        echo json_encode(['success' => false, 'message' => 'Database prepare check failed: ' . $conn->error]);
        exit();
    }

    $checkStmt->bind_param("sii", $transaction_id, $item_id, $user_id);
    if (!$checkStmt->execute()) {
        error_log("ERROR: Execute check failed: " . $checkStmt->error);
        echo json_encode(['success' => false, 'message' => 'Database execute check failed: ' . $checkStmt->error]);
        exit();
    }
    
    $existingResult = $checkStmt->get_result();
    $reviewExists = $existingResult->num_rows > 0;
    
    error_log("Review exists check: " . ($reviewExists ? 'true' : 'false'));
    
    if ($reviewExists) {
        // Update existing review
        error_log("Updating existing review...");
        $updateQuery = "UPDATE costume_reviews 
                       SET rating = ?, review_text = ?, created_at = CURRENT_TIMESTAMP
                       WHERE id_transaksi = ? AND id_item = ? AND id_user = ?";
        $updateStmt = $conn->prepare($updateQuery);
        if (!$updateStmt) {
            error_log("ERROR: Prepare update failed: " . $conn->error);
            echo json_encode(['success' => false, 'message' => 'Database prepare update failed: ' . $conn->error]);
            exit();
        }

        $updateStmt->bind_param("issii", $rating, $review_text, $transaction_id, $item_id, $user_id);
        if (!$updateStmt->execute()) {
            error_log("ERROR: Execute update failed: " . $updateStmt->error);
            echo json_encode(['success' => false, 'message' => 'Database execute update failed: ' . $updateStmt->error]);
            exit();
        }
        
        error_log("Update affected rows: " . $updateStmt->affected_rows);
        
        if ($updateStmt->affected_rows > 0) {
            error_log("SUCCESS: Review updated successfully");
            echo json_encode(['success' => true, 'message' => 'Review berhasil diperbarui']);
        } else {
            error_log("WARNING: No rows affected in update");
            echo json_encode(['success' => false, 'message' => 'Gagal memperbarui review - no rows affected']);
        }
    } else {
        // Insert new review
        error_log("Inserting new review...");
        $insertQuery = "INSERT INTO costume_reviews (id_produk, id_user, id_transaksi, id_item, username, rating, review_text) 
                       VALUES (?, ?, ?, ?, ?, ?, ?)";
        $insertStmt = $conn->prepare($insertQuery);
        if (!$insertStmt) {
            error_log("ERROR: Prepare insert failed: " . $conn->error);
            echo json_encode(['success' => false, 'message' => 'Database prepare insert failed: ' . $conn->error]);
            exit();
        }
        
        error_log("Insert parameters: product_id=$product_id, user_id=$user_id, transaction_id=$transaction_id, item_id=$item_id, username=$username, rating=$rating");
        
        $insertStmt->bind_param("iisisss", $product_id, $user_id, $transaction_id, $item_id, $username, $rating, $review_text);
        if (!$insertStmt->execute()) {
            error_log("ERROR: Execute insert failed: " . $insertStmt->error);
            echo json_encode(['success' => false, 'message' => 'Database execute insert failed: ' . $insertStmt->error]);
            exit();
        }
        
        error_log("Insert affected rows: " . $insertStmt->affected_rows);
        
        if ($insertStmt->affected_rows > 0) {
            error_log("SUCCESS: Review inserted successfully");
            echo json_encode(['success' => true, 'message' => 'Review berhasil disimpan']);
        } else {
            error_log("WARNING: No rows affected in insert");
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan review - no rows affected']);
        }
    }

} catch (Exception $e) {
    error_log("EXCEPTION in submit_rating.php: " . $e->getMessage());
    error_log("Exception trace: " . $e->getTraceAsString());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan server: ' . $e->getMessage()]);
} catch (Error $e) {
    error_log("FATAL ERROR in submit_rating.php: " . $e->getMessage());
    error_log("Error trace: " . $e->getTraceAsString());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan fatal: ' . $e->getMessage()]);
}

if (isset($conn)) {
    $conn->close();
}

error_log("=== Submit Rating Debug End ===");
?>