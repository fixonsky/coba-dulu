<?php
// File: diagnostic_booking_system.php
// Comprehensive diagnostic tool untuk sistem booking removal

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Diagnostic: Booking Removal System</title>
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
    </style>
</head>
<body>
    <h1>🔧 Diagnostic: Booking Removal System</h1>
    
    <?php
    require_once 'koneksi.php';
    require_once 'remove_booking_dates_helper.php';
    
    echo "<div class='step'>";
    echo "<h2>Step 1: Database Connection Test</h2>";
    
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
    
    echo "<div class='step'>";
    echo "<h2>Step 2: Table Structure Analysis</h2>";
    
    // Check table structures
    $tables_to_check = [
        'unavailable_dates' => ['product_id', 'date'],
        'riwayat_pesanan' => ['id_transaksi', 'id_produk', 'id_penyedia', 'tanggal_mulai', 'tanggal_selesai'],
        'transaksi_items' => ['id_transaksi', 'id_produk', 'status_item'],
        'form_katalog' => ['id', 'id_user']
    ];
    
    foreach ($tables_to_check as $table => $required_fields) {
        echo "<h3>Table: $table</h3>";
        
        $result = $conn->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows == 0) {
            echo "<div class='error'>❌ Table '$table' not found!</div>";
            continue;
        }
        
        $result = $conn->query("DESCRIBE $table");
        if ($result) {
            echo "<table>";
            echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>";
            $existing_fields = [];
            while ($row = $result->fetch_assoc()) {
                $existing_fields[] = $row['Field'];
                echo "<tr>";
                echo "<td>{$row['Field']}</td>";
                echo "<td>{$row['Type']}</td>";
                echo "<td>{$row['Null']}</td>";
                echo "<td>{$row['Key']}</td>";
                echo "<td>{$row['Default']}</td>";
                echo "</tr>";
            }
            echo "</table>";
            
            // Check required fields
            $missing_fields = array_diff($required_fields, $existing_fields);
            if (empty($missing_fields)) {
                echo "<div class='success'>✅ All required fields present</div>";
            } else {
                echo "<div class='error'>❌ Missing fields: " . implode(', ', $missing_fields) . "</div>";
            }
        }
    }
    echo "</div>";
    
    echo "<div class='step'>";
    echo "<h2>Step 3: Sample Data Analysis</h2>";
    
    // Check sample data in each table
    echo "<h3>Recent Unavailable Dates</h3>";
    $result = $conn->query("SELECT * FROM unavailable_dates ORDER BY date DESC LIMIT 10");
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>ID</th><th>Product ID</th><th>Date</th><th>Reason</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['id']}</td>";
            echo "<td>{$row['product_id']}</td>";
            echo "<td>{$row['date']}</td>";
            echo "<td>" . ($row['reason'] ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='warning'>⚠️ No unavailable dates found</div>";
    }
    
    echo "<h3>Recent Riwayat Pesanan</h3>";
    $result = $conn->query("SELECT * FROM riwayat_pesanan ORDER BY created_at DESC LIMIT 5");
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>ID Transaksi</th><th>ID Produk</th><th>ID Penyedia</th><th>Tanggal Mulai</th><th>Tanggal Selesai</th><th>Created At</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['id_transaksi']}</td>";
            echo "<td>{$row['id_produk']}</td>";
            echo "<td>{$row['id_penyedia']}</td>";
            echo "<td>{$row['tanggal_mulai']}</td>";
            echo "<td>{$row['tanggal_selesai']}</td>";
            echo "<td>{$row['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "<div class='warning'>⚠️ No riwayat pesanan found</div>";
    }
    
    echo "<h3>Transaksi Items Status</h3>";
    $result = $conn->query("SELECT status_item, COUNT(*) as count FROM transaksi_items GROUP BY status_item");
    if ($result && $result->num_rows > 0) {
        echo "<table>";
        echo "<tr><th>Status</th><th>Count</th></tr>";
        while ($row = $result->fetch_assoc()) {
            echo "<tr>";
            echo "<td>{$row['status_item']}</td>";
            echo "<td>{$row['count']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
    
    echo "<div class='step'>";
    echo "<h2>Step 4: Test Helper Function</h2>";
    
    // Test form
    echo "<form method='POST'>";
    echo "<h3>Test Booking Removal Function</h3>";
    echo "<p>Transaction ID: <input type='text' name='test_transaction_id' placeholder='Enter transaction ID' required /></p>";
    echo "<p>Product ID: <input type='number' name='test_product_id' placeholder='Enter product ID' required /></p>";
    echo "<p>Provider ID: <input type='number' name='test_provider_id' placeholder='Enter provider ID' required /></p>";
    echo "<p><button type='submit' name='test_function'>🧪 Test Function</button></p>";
    echo "</form>";
    
    if (isset($_POST['test_function'])) {
        $test_transaction_id = $_POST['test_transaction_id'];
        $test_product_id = intval($_POST['test_product_id']);
        $test_provider_id = intval($_POST['test_provider_id']);
        
        echo "<h3>Function Test Results</h3>";
        echo "<div class='info'>Testing with: Transaction=$test_transaction_id, Product=$test_product_id, Provider=$test_provider_id</div>";
        
        // Clear previous logs
        ob_start();
        
        // Call the function
        $result = removeBookingDatesIfBothConfirmed($conn, $test_transaction_id, $test_product_id, $test_provider_id);
        
        // Capture any output
        $function_output = ob_get_clean();
        
        echo "<h4>Function Result:</h4>";
        echo "<pre>" . json_encode($result, JSON_PRETTY_PRINT) . "</pre>";
        
        if (!empty($function_output)) {
            echo "<h4>Function Output:</h4>";
            echo "<div class='log'>$function_output</div>";
        }
        
        // Show detailed analysis
        echo "<h4>Detailed Analysis:</h4>";
        
        // Check provider confirmation
        $providerQuery = "SELECT COUNT(*) as count FROM riwayat_pesanan 
                         WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ?";
        $stmt = $conn->prepare($providerQuery);
        $stmt->bind_param("sii", $test_transaction_id, $test_product_id, $test_provider_id);
        $stmt->execute();
        $providerResult = $stmt->get_result()->fetch_assoc();
        $providerConfirmed = $providerResult['count'] > 0;
        
        echo "<p><strong>Provider Confirmed:</strong> " . ($providerConfirmed ? '✅ YES' : '❌ NO') . " (Found {$providerResult['count']} records in riwayat_pesanan)</p>";
        
        // Check renter confirmation
        $renterQuery = "SELECT COUNT(*) as count FROM transaksi_items ti
                       INNER JOIN form_katalog fc ON ti.id_produk = fc.id
                       WHERE ti.id_transaksi = ? AND ti.id_produk = ? AND fc.id_user = ? 
                       AND ti.status_item = 'costume_returned'";
        $stmt = $conn->prepare($renterQuery);
        $stmt->bind_param("sii", $test_transaction_id, $test_product_id, $test_provider_id);
        $stmt->execute();
        $renterResult = $stmt->get_result()->fetch_assoc();
        $renterConfirmed = $renterResult['count'] > 0;
        
        echo "<p><strong>Renter Confirmed:</strong> " . ($renterConfirmed ? '✅ YES' : '❌ NO') . " (Found {$renterResult['count']} records with status 'costume_returned')</p>";
        
        // Check booking dates
        if ($providerConfirmed) {
            $bookingQuery = "SELECT tanggal_mulai, tanggal_selesai FROM riwayat_pesanan 
                           WHERE id_transaksi = ? AND id_produk = ? AND id_penyedia = ? 
                           ORDER BY created_at DESC LIMIT 1";
            $stmt = $conn->prepare($bookingQuery);
            $stmt->bind_param("sii", $test_transaction_id, $test_product_id, $test_provider_id);
            $stmt->execute();
            $bookingData = $stmt->get_result()->fetch_assoc();
            
            if ($bookingData) {
                $startDate = $bookingData['tanggal_mulai'];
                $endDate = $bookingData['tanggal_selesai'];
                echo "<p><strong>Booking Dates:</strong> $startDate to $endDate</p>";
                
                // Check existing unavailable dates
                $unavailableQuery = "SELECT COUNT(*) as count FROM unavailable_dates 
                                   WHERE product_id = ? AND date BETWEEN ? AND ?";
                $stmt = $conn->prepare($unavailableQuery);
                $stmt->bind_param("iss", $test_product_id, $startDate, $endDate);
                $stmt->execute();
                $unavailableResult = $stmt->get_result()->fetch_assoc();
                
                echo "<p><strong>Unavailable Dates to Remove:</strong> {$unavailableResult['count']} dates found</p>";
            }
        }
    }
    echo "</div>";
    
    echo "<div class='step'>";
    echo "<h2>Step 5: Error Log Analysis</h2>";
    
    // Try to read PHP error log
    $error_log_paths = [
        'php_errors.log',
        '/var/log/php_errors.log',
        '/tmp/php_errors.log',
        ini_get('error_log')
    ];
    
    echo "<h3>Recent PHP Errors (if accessible)</h3>";
    $log_found = false;
    
    foreach ($error_log_paths as $log_path) {
        if ($log_path && file_exists($log_path) && is_readable($log_path)) {
            $log_found = true;
            echo "<h4>Log file: $log_path</h4>";
            
            // Read last 50 lines
            $lines = file($log_path);
            $recent_lines = array_slice($lines, -50);
            
            // Filter for HELPER: messages
            $helper_lines = array_filter($recent_lines, function($line) {
                return strpos($line, 'HELPER:') !== false || strpos($line, 'PROSES_PESANAN:') !== false;
            });
            
            if (!empty($helper_lines)) {
                echo "<div class='log'>" . implode('', $helper_lines) . "</div>";
            } else {
                echo "<div class='warning'>No HELPER: or PROSES_PESANAN: messages found in recent logs</div>";
            }
            break;
        }
    }
    
    if (!$log_found) {
        echo "<div class='warning'>⚠️ PHP error log not accessible. Check server configuration.</div>";
        echo "<p>Current error_log setting: " . ini_get('error_log') . "</p>";
    }
    
    echo "</div>";
    
    echo "<div class='step'>";
    echo "<h2>Step 6: Recommendations</h2>";
    
    echo "<div class='info'>";
    echo "<h3>💡 Troubleshooting Steps:</h3>";
    echo "<ol>";
    echo "<li><strong>Verify Data Flow:</strong> Ensure that when provider confirms return, data is properly moved to riwayat_pesanan</li>";
    echo "<li><strong>Check Timing:</strong> Verify that helper function is called AFTER data is committed to database</li>";
    echo "<li><strong>Test Manually:</strong> Use the test form above with real transaction data</li>";
    echo "<li><strong>Monitor Logs:</strong> Check error_log() calls in the helper function</li>";
    echo "<li><strong>Database Transactions:</strong> Ensure database operations are properly committed</li>";
    echo "</ol>";
    echo "</div>";
    
    echo "<div class='warning'>";
    echo "<h3>⚠️ Common Issues:</h3>";
    echo "<ul>";
    echo "<li>Helper function called before data is committed to database</li>";
    echo "<li>Transaction rollback preventing data persistence</li>";
    echo "<li>Incorrect parameter passing to helper function</li>";
    echo "<li>Database connection issues or timeouts</li>";
    echo "<li>SQL query errors due to field name mismatches</li>";
    echo "</ul>";
    echo "</div>";
    
    echo "</div>";
    ?>
    
    <script>
    // Auto-refresh logs every 30 seconds if testing
    if (window.location.search.includes('auto_refresh=1')) {
        setTimeout(function() {
            window.location.reload();
        }, 30000);
    }
    </script>
</body>
</html>