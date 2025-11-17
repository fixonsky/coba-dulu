<?php
// File: test_complete_booking_system.php
// Test lengkap untuk sistem booking removal

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Test Complete Booking System</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .success { color: green; font-weight: bold; }
        .error { color: red; font-weight: bold; }
        .warning { color: orange; font-weight: bold; }
        .info { color: blue; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .step { background: #f8f9fa; padding: 15px; margin: 10px 0; border-left: 4px solid #007bff; }
        .log { background: #000; color: #0f0; padding: 10px; font-family: monospace; white-space: pre-wrap; max-height: 300px; overflow-y: auto; }
        form { background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 10px 0; }
        .result { background: #e9ecef; padding: 10px; border-radius: 5px; margin: 10px 0; }
    </style>
</head>
<body>
    <h1>🔧 Test Complete Booking System</h1>
    
    <?php
    require_once 'koneksi.php';
    require_once 'remove_booking_dates_helper.php';
    
    // Test 1: Basic database connectivity
    echo "<div class='step'>";
    echo "<h2>Test 1: Database Connectivity</h2>";
    try {
        if ($conn->connect_error) {
            echo "<div class='error'>❌ Database connection failed: " . $conn->connect_error . "</div>";
            exit;
        } else {
            echo "<div class='success'>✅ Database connected successfully</div>";
        }
    } catch (Exception $e) {
        echo "<div class='error'>❌ Exception: " . $e->getMessage() . "</div>";
        exit;
    }
    echo "</div>";
    
    // Test 2: Check if tables exist and have correct structure
    echo "<div class='step'>";
    echo "<h2>Test 2: Table Structure Verification</h2>";
    
    $required_tables = [
        'unavailable_dates' => ['product_id', 'date'],
        'riwayat_pesanan' => ['id_transaksi', 'id_produk', 'id_penyedia', 'tanggal_mulai', 'tanggal_selesai'],
        'transaksi_items' => ['id_transaksi', 'id_produk', 'status_item'],
        'form_katalog' => ['id', 'id_user']
    ];
    
    $all_tables_ok = true;
    foreach ($required_tables as $table => $required_fields) {
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows == 0) {
            echo "<div class='error'>❌ Table '$table' not found!</div>";
            $all_tables_ok = false;
            continue;
        }
        
        $result = $conn->query("DESCRIBE $table");
        $existing_fields = [];
        while ($row = $result->fetch_assoc()) {
            $existing_fields[] = $row['Field'];
        }
        
        $missing_fields = array_diff($required_fields, $existing_fields);
        if (empty($missing_fields)) {
            echo "<div class='success'>✅ Table '$table' - OK</div>";
        } else {
            echo "<div class='error'>❌ Table '$table' - Missing fields: " . implode(', ', $missing_fields) . "</div>";
            $all_tables_ok = false;
        }
    }
    
    if ($all_tables_ok) {
        echo "<div class='success'>✅ All required tables and fields are present</div>";
    }
    echo "</div>";
    
    // Test 3: Create test data
    echo "<div class='step'>";
    echo "<h2>Test 3: Create Test Scenario</h2>";
    
    if (isset($_POST['create_test_data'])) {
        try {
            $test_transaction_id = 'TEST' . date('His');
            $test_product_id = 1; // Assuming product ID 1 exists
            $test_provider_id = 1; // Assuming provider ID 1 exists
            $test_start_date = date('Y-m-d', strtotime('+1 day'));
            $test_end_date = date('Y-m-d', strtotime('+3 days'));
            
            echo "<div class='info'>Creating test scenario with:</div>";
            echo "<ul>";
            echo "<li>Transaction ID: $test_transaction_id</li>";
            echo "<li>Product ID: $test_product_id</li>";
            echo "<li>Provider ID: $test_provider_id</li>";
            echo "<li>Date Range: $test_start_date to $test_end_date</li>";
            echo "</ul>";
            
            // Step 1: Create unavailable dates (simulate booking)
            $conn->begin_transaction();
            
            $current_date = $test_start_date;
            $dates_created = 0;
            while ($current_date <= $test_end_date) {
                $insertUnavailable = "INSERT INTO unavailable_dates (product_id, date, reason) VALUES (?, ?, ?)";
                $stmt = $conn->prepare($insertUnavailable);
                $reason = "Test booking for transaction $test_transaction_id";
                $stmt->bind_param("iss", $test_product_id, $current_date, $reason);
                if ($stmt->execute()) {
                    $dates_created++;
                }
                $current_date = date('Y-m-d', strtotime($current_date . ' +1 day'));
            }
            
            echo "<div class='success'>✅ Created $dates_created unavailable dates</div>";
            
            // Step 2: Simulate renter confirmation (update transaksi_items)
            // First, check if transaksi_items record exists, if not create one
            $checkTransaksi = "SELECT COUNT(*) as count FROM transaksi_items WHERE id_transaksi = ? AND id_produk = ?";
            $stmt = $conn->prepare($checkTransaksi);
            $stmt->bind_param("si", $test_transaction_id, $test_product_id);
            $stmt->execute();
            $transaksiExists = $stmt->get_result()->fetch_assoc()['count'] > 0;
            
            if (!$transaksiExists) {
                $insertTransaksi = "INSERT INTO transaksi_items (id_transaksi, id_produk, status_item, quantity, harga) VALUES (?, ?, 'costume_returned', 1, 50000)";
                $stmt = $conn->prepare($insertTransaksi);
                $stmt->bind_param("si", $test_transaction_id, $test_product_id);
                $stmt->execute();
                echo "<div class='success'>✅ Created transaksi_items record with 'costume_returned' status</div>";
            } else {
                $updateTransaksi = "UPDATE transaksi_items SET status_item = 'costume_returned' WHERE id_transaksi = ? AND id_produk = ?";
                $stmt = $conn->prepare($updateTransaksi);
                $stmt->bind_param("si", $test_transaction_id, $test_product_id);
                $stmt->execute();
                echo "<div class='success'>✅ Updated existing transaksi_items to 'costume_returned' status</div>";
            }
            
            // Step 3: Simulate provider confirmation (insert into riwayat_pesanan)
            $insertRiwayat = "INSERT INTO riwayat_pesanan (
                id_pesanan_asli, id_transaksi, id_user, id_produk, id_penyedia,
                nama_penyewa, nomor_hp, nama_kostum, size, quantity,
                tanggal_pinjam, jumlah_hari, tanggal_mulai, tanggal_selesai,
                tanggal_pengembalian, status
            ) VALUES (999, ?, 1, ?, ?, 'Test User', '081234567890', 'Test Costume', 'M', 1, ?, 3, ?, ?, NOW(), 'selesai')";
            
            $stmt = $conn->prepare($insertRiwayat);
            $stmt->bind_param("siississs", 
                $test_transaction_id, $test_product_id, $test_provider_id,
                $test_start_date, $test_start_date, $test_end_date
            );
            
            if ($stmt->execute()) {
                echo "<div class='success'>✅ Created riwayat_pesanan record (provider confirmation)</div>";
            }
            
            $conn->commit();
            
            // Store test data in session for next test
            $_SESSION['test_transaction_id'] = $test_transaction_id;
            $_SESSION['test_product_id'] = $test_product_id;
            $_SESSION['test_provider_id'] = $test_provider_id;
            $_SESSION['test_start_date'] = $test_start_date;
            $_SESSION['test_end_date'] = $test_end_date;
            
            echo "<div class='success'>✅ Test data created successfully!</div>";
            
        } catch (Exception $e) {
            $conn->rollback();
            echo "<div class='error'>❌ Error creating test data: " . $e->getMessage() . "</div>";
        }
    } else {
        echo "<form method='POST'>";
        echo "<p>Click to create a complete test scenario:</p>";
        echo "<button type='submit' name='create_test_data'>🧪 Create Test Data</button>";
        echo "</form>";
    }
    echo "</div>";
    
    // Test 4: Test the helper function
    echo "<div class='step'>";
    echo "<h2>Test 4: Test Helper Function</h2>";
    
    session_start();
    if (isset($_SESSION['test_transaction_id']) || isset($_POST['manual_test'])) {
        if (isset($_POST['manual_test'])) {
            $test_transaction_id = $_POST['manual_transaction_id'];
            $test_product_id = intval($_POST['manual_product_id']);
            $test_provider_id = intval($_POST['manual_provider_id']);
        } else {
            $test_transaction_id = $_SESSION['test_transaction_id'];
            $test_product_id = $_SESSION['test_product_id'];
            $test_provider_id = $_SESSION['test_provider_id'];
        }
        
        echo "<div class='info'>Testing with: Transaction=$test_transaction_id, Product=$test_product_id, Provider=$test_provider_id</div>";
        
        // Capture error logs
        ob_start();
        
        $result = removeBookingDatesIfBothConfirmed($conn, $test_transaction_id, $test_product_id, $test_provider_id);
        
        $output = ob_get_clean();
        
        echo "<div class='result'>";
        echo "<h4>Function Result:</h4>";
        echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT) . "</pre>";
        
        if ($result['booking_dates_removed']) {
            echo "<div class='success'>🎉 SUCCESS: Booking dates were removed!</div>";
        } else {
            echo "<div class='warning'>⚠️ PARTIAL: " . ($result['reason'] ?? 'Unknown reason') . "</div>";
        }
        echo "</div>";
        
        // Verify the result
        if (isset($_SESSION['test_start_date']) && isset($_SESSION['test_end_date'])) {
            $verifyQuery = "SELECT COUNT(*) as remaining FROM unavailable_dates WHERE product_id = ? AND date BETWEEN ? AND ?";
            $stmt = $conn->prepare($verifyQuery);
            $stmt->bind_param("iss", $test_product_id, $_SESSION['test_start_date'], $_SESSION['test_end_date']);
            $stmt->execute();
            $remaining = $stmt->get_result()->fetch_assoc()['remaining'];
            
            echo "<div class='result'>";
            echo "<h4>Verification:</h4>";
            echo "<p>Remaining unavailable dates in range: $remaining</p>";
            if ($remaining == 0) {
                echo "<div class='success'>✅ All booking dates successfully removed!</div>";
            } else {
                echo "<div class='warning'>⚠️ $remaining dates still remain</div>";
            }
            echo "</div>";
        }
    }
    
    // Manual test form
    echo "<form method='POST'>";
    echo "<h4>Manual Test</h4>";
    echo "<p>Transaction ID: <input type='text' name='manual_transaction_id' placeholder='Enter transaction ID' required /></p>";
    echo "<p>Product ID: <input type='number' name='manual_product_id' placeholder='Enter product ID' required /></p>";
    echo "<p>Provider ID: <input type='number' name='manual_provider_id' placeholder='Enter provider ID' required /></p>";
    echo "<p><button type='submit' name='manual_test'>🧪 Test Manual</button></p>";
    echo "</form>";
    
    echo "</div>";
    
    // Test 5: Cleanup test data
    echo "<div class='step'>";
    echo "<h2>Test 5: Cleanup Test Data</h2>";
    
    if (isset($_POST['cleanup_test_data']) && isset($_SESSION['test_transaction_id'])) {
        try {
            $test_transaction_id = $_SESSION['test_transaction_id'];
            $test_product_id = $_SESSION['test_product_id'];
            
            // Remove test data
            $conn->query("DELETE FROM unavailable_dates WHERE reason LIKE '%Test booking for transaction $test_transaction_id%'");
            $conn->query("DELETE FROM transaksi_items WHERE id_transaksi = '$test_transaction_id'");
            $conn->query("DELETE FROM riwayat_pesanan WHERE id_transaksi = '$test_transaction_id'");
            
            // Clear session
            unset($_SESSION['test_transaction_id']);
            unset($_SESSION['test_product_id']);
            unset($_SESSION['test_provider_id']);
            unset($_SESSION['test_start_date']);
            unset($_SESSION['test_end_date']);
            
            echo "<div class='success'>✅ Test data cleaned up successfully!</div>";
            
        } catch (Exception $e) {
            echo "<div class='error'>❌ Error cleaning up test data: " . $e->getMessage() . "</div>";
        }
    } elseif (isset($_SESSION['test_transaction_id'])) {
        echo "<form method='POST'>";
        echo "<p>Remove all test data created in this session?</p>";
        echo "<button type='submit' name='cleanup_test_data'>🗑️ Cleanup Test Data</button>";
        echo "</form>";
    } else {
        echo "<div class='info'>ℹ️ No test data to cleanup</div>";
    }
    
    echo "</div>";
    ?>
    
</body>
</html>