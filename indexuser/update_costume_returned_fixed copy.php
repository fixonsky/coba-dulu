<?php
// File: indexuser/update_costume_returned_fixed.php
session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['transaction_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit();
}

require_once 'db_connection.php';

try {
    $conn = getDBConnection();
    $transaction_id = $_POST['transaction_id'];
    $user_id = $_SESSION['id_user'];
    
    // Provider ID wajib untuk update per penyedia
    if (!isset($_POST['provider_id'])) {
        echo json_encode(['success' => false, 'message' => 'Provider ID required']);
        exit();
    }
    
    $provider_id = $_POST['provider_id'];
    
    // Debug: Log input parameters
    error_log("Update costume returned - Transaction ID: $transaction_id, Provider ID: $provider_id, User ID: $user_id");
    
    // Pastikan kolom status_item ada
    $checkTableQuery = "SHOW COLUMNS FROM transaksi_items LIKE 'status_item'";
    $checkResult = $conn->query($checkTableQuery);
    
    if ($checkResult->num_rows == 0) {
        echo json_encode(['success' => false, 'message' => 'Kolom status_item belum ada. Silakan jalankan migration terlebih dahulu.']);
        exit();
    }
    
    // Cek apakah ada item yang bisa diupdate
    $checkQuery = "SELECT ti.id_item, ti.status_item, fc.judul_post, dt.name as penyedia
                   FROM transaksi_items ti 
                   INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                   INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                   INNER JOIN data_toko dt ON fc.id_user = dt.id_user
                   WHERE ti.id_transaksi = ? 
                   AND fc.id_user = ? 
                   AND t.id_user = ?";
    
    $checkStmt = $conn->prepare($checkQuery);
    $checkStmt->bind_param("iii", $transaction_id, $provider_id, $user_id);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();
    
    if ($checkResult->num_rows == 0) {
        echo json_encode([
            'success' => false, 
            'message' => 'Item tidak ditemukan untuk transaksi dan penyedia yang diberikan',
            'debug' => [
                'transaction_id' => $transaction_id,
                'provider_id' => $provider_id,
                'user_id' => $user_id
            ]
        ]);
        exit();
    }
    
    $itemData = $checkResult->fetch_assoc();
    
    // Update hanya item dari penyedia tertentu dalam transaksi ini
    $updateQuery = "UPDATE transaksi_items ti 
                    INNER JOIN form_katalog fc ON ti.id_produk = fc.id 
                    INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                    SET ti.status_item = 'costume_returned'
                    WHERE ti.id_transaksi = ? 
                    AND fc.id_user = ? 
                    AND t.id_user = ?
                    AND ti.status_item = 'costume_received'";
    
    $updateStmt = $conn->prepare($updateQuery);
    $updateStmt->bind_param("iii", $transaction_id, $provider_id, $user_id);
    
    if ($updateStmt->execute()) {
        if ($updateStmt->affected_rows > 0) {
            echo json_encode([
                'success' => true, 
                'message' => 'Status pengembalian kostum "' . $itemData['judul_post'] . '" dari penyedia "' . $itemData['penyedia'] . '" berhasil diperbarui menjadi "Kostum Telah Dikembalikan"',
                'affected_rows' => $updateStmt->affected_rows,
                'item_name' => $itemData['judul_post'],
                'provider_name' => $itemData['penyedia']
            ]);
        } else {
            echo json_encode([
                'success' => false, 
                'message' => 'Tidak ada item yang diupdate. Status saat ini: ' . $itemData['status_item'] . '. Item harus berstatus "costume_received" untuk bisa dikonfirmasi dikembalikan.',
                'current_status' => $itemData['status_item'],
                'item_name' => $itemData['judul_post'],
                'provider_name' => $itemData['penyedia']
            ]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Error executing update: ' . $updateStmt->error]);
    }
    
} catch (Exception $e) {
    error_log("Error in update_costume_returned_fixed.php: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Terjadi kesalahan sistem: ' . $e->getMessage()]);
}

require_once '../remove_booking_dates_helper.php';

// Tambahkan logika penghapusan booking dates setelah penyewa konfirmasi return
if (isset($updateStmt) && $updateStmt->affected_rows > 0) {
    try {
        // Cek dan hapus booking dates jika kedua pihak sudah konfirmasi
        $bookingResult = removeBookingDatesIfBothConfirmed(
            $conn,
            $transaction_id,
            $itemData['id_produk'], // Perlu ditambahkan ke query sebelumnya
            $provider_id
        );
        
        // Log hasil
        if ($bookingResult['booking_dates_removed']) {
            error_log("Booking dates successfully removed for transaction {$transaction_id}, provider {$provider_id}");
            
            // Update response JSON untuk memberitahu berhasil menghapus booking
            $responseData = json_decode(ob_get_contents(), true);
            if ($responseData && $responseData['success']) {
                $responseData['booking_dates_removed'] = true;
                $responseData['booking_info'] = $bookingResult;
                
                // Clear output buffer dan kirim response yang diperbarui
                ob_clean();
                echo json_encode($responseData);
            }
        } else {
            error_log("Booking dates not removed: " . json_encode($bookingResult));
            
            // Tambahkan info ke response bahwa masih menunggu konfirmasi pihak lain
            $responseData = json_decode(ob_get_contents(), true);
            if ($responseData && $responseData['success']) {
                $responseData['booking_dates_removed'] = false;
                $responseData['waiting_other_confirmation'] = true;
                $responseData['confirmation_status'] = $bookingResult;
                
                ob_clean();
                echo json_encode($responseData);
            }
        }
        
    } catch (Exception $e) {
        error_log("Error in booking dates removal process: " . $e->getMessage());
        // Tidak throw exception karena proses utama sudah berhasil
    }
}
?>