<?php
// File: test_booking_removal_manual.php
header('Content-Type: text/html; charset=UTF-8');

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";

try {
    $conn = new mysqli($host, $user, $password, $database);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    $conn->set_charset("utf8");
    
    echo "<h2>🧪 Manual Test Booking Removal</h2>";
    echo "<hr>";
    
    if (isset($_POST['test_removal'])) {
        $transaction_id = $_POST['transaction_id'];
        $product_id = $_POST['product_id'];
        $provider_id = $_POST['provider_id'];
        
        echo "<h3>Testing Removal for:</h3>";
        echo "<ul>";
        echo "<li>Transaction ID: $transaction_id</li>";
        echo "<li>Product ID: $product_id</li>";
        echo "<li>Provider ID: $provider_id</li>";
        echo "</ul>";
        
        // Check current booking dates before removal
        echo "<h4>Booking dates BEFORE removal:</h4>";
        $checkBeforeQuery = "SELECT date FROM unavailable_dates WHERE product_id = ? ORDER BY date";
        $stmt = $conn->prepare($checkBeforeQuery);
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $beforeResult = $stmt->get_result();
        
        if ($beforeResult->num_rows > 0) {
            echo "<ul>";
            while ($row = $beforeResult->fetch_assoc()) {
                echo "<li>{$row['date']}</li>";
            }
            echo "</ul>";
        } else {
            echo "<p>No booking dates found</p>";
        }
        
        // Test helper function
        require_once 'remove_booking_dates_helper.php';
        $result = removeBookingDatesIfBothConfirmed($conn, $transaction_id, $product_id, $provider_id);
        
        echo "<h4>Helper Function Result:</h4>";
        echo "<pre>";
        print_r($result);
        echo "</pre>";
        
        // Check booking dates after removal
        echo "<h4>Booking dates AFTER removal:</h4>";
        $stmt->execute(); // Reuse the same query
        $afterResult = $stmt->get_result();
        
        if ($afterResult->num_rows > 0) {
            echo "<ul>";
            while ($row = $afterResult->fetch_assoc()) {
                echo "<li>{$row['date']}</li>";
            }
            echo "</ul>";
        } else {
            echo "<p style='color: green;'>✅ All booking dates removed successfully!</p>";
        }
    }
    
    echo "<h3>Test Manual Removal</h3>";
    echo "<form method='POST'>";
    echo "<p>Transaction ID: <input type='text' name='transaction_id' placeholder='ABC123' required /></p>";
    echo "<p>Product ID: <input type='number' name='product_id' placeholder='1' required /></p>";
    echo "<p>Provider ID: <input type='number' name='provider_id' placeholder='1' required /></p>";
    echo "<p><button type='submit' name='test_removal'>Test Removal</button></p>";
    echo "</form>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . $e->getMessage() . "</p>";
}
?>