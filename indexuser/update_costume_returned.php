<?php

session_name('penyewa_session');
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['id_user'])) {
    echo json_encode(['success' => false, 'message' => 'User not logged in']);
    exit();
}

$user_id = $_SESSION['id_user']; // This is the ID of the user (customer) currently logged in.

// Menggunakan 'item_id' yang diterima dari JS sebagai id_item di transaksi_items
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['transaction_id']) || !isset($_POST['item_id'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request. Missing transaction_id or item_id.']);
    exit();
}

require_once 'db_connection.php';

$conn = getDBConnection();
$conn->begin_transaction();

$transaction_id = $_POST['transaction_id'];
$id_item = $_POST['item_id']; // Ini adalah id_item di transaksi_items
$provider_id_from_post = isset($_POST['provider_id']) ? $_POST['provider_id'] : null;

try {
    // 1. Fetch item data dan cari pesanan yang sesuai dengan item ini
    $getItemDataQuery = "SELECT
                            ti.id_item,
                            ti.id_produk,
                            ti.id_transaksi,
                            ti.status_item,
                            fc.judul_post as nama_kostum,
                            dt.id_user as provider_id,
                            t.id_user as customer_id,
                            t.nama_lengkap as customer_name,
                            ak.nama as provider_name,
                            p.id_pesanan -- Ambil id_pesanan dari tabel pesanan
                         FROM transaksi_items ti
                         JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
                         JOIN form_katalog fc ON ti.id_produk = fc.id
                         JOIN data_toko dt ON fc.id_user = dt.id_user
                         JOIN akun_toko ak ON dt.id_user = ak.id
                         LEFT JOIN pesanan p ON p.id_transaksi = ti.id_transaksi AND p.id_produk = ti.id_produk
                         WHERE ti.id_transaksi = ?
                           AND ti.id_item = ?
                           AND t.id_user = ?
                           AND ti.status_item IN ('rented', 'costume_received', 'pesanan_diterima_penyewa', 'costume_returned', 'provider_confirmed_returned')";

    $getItemDataStmt = $conn->prepare($getItemDataQuery);
    if (!$getItemDataStmt) {
        throw new Exception("Prepare statement failed: " . $conn->error);
    }
    $getItemDataStmt->bind_param("sii", $transaction_id, $id_item, $user_id);
    $getItemDataStmt->execute();
    $itemResult = $getItemDataStmt->get_result();
    $itemData = $itemResult->fetch_assoc();

    if (!$itemData) {
        throw new Exception('Item not found or unauthorized.');
    }

    $currentStatus = $itemData['status_item'];

    if (!in_array($currentStatus, ['rented', 'costume_received', 'pesanan_diterima_penyewa', 'costume_returned', 'provider_confirmed_returned'])) {
        throw new Exception("Status item tidak valid untuk konfirmasi pengembalian: {$currentStatus}");
    }

    // PERBAIKAN: Handle status provider_confirmed_returned
    if ($currentStatus === 'provider_confirmed_returned') {
        $newStatus = 'both_confirmed_returned';
    } elseif ($currentStatus === 'costume_received' || $currentStatus === 'rented' || $currentStatus === 'pesanan_diterima_penyewa') {
        $newStatus = 'customer_returned';
    } else {
        $newStatus = 'customer_returned'; // fallback
    }

    $costumeName = $itemData['nama_kostum'];
    $provider_id = $itemData['provider_id'];
    $customer_name = $itemData['customer_name'];
    $provider_name = $itemData['provider_name'];
    $id_pesanan = $itemData['id_pesanan']; // Gunakan id_pesanan dari hasil query

    $updateItemQuery = "UPDATE transaksi_items SET status_item = ?, updated_at = CURRENT_TIMESTAMP WHERE id_transaksi = ? AND id_item = ?";
    $updateItemStmt = $conn->prepare($updateItemQuery);
    if (!$updateItemStmt) {
        throw new Exception("Prepare statement failed for update item: " . $conn->error);
    }
    $updateItemStmt->bind_param("ssi", $newStatus, $transaction_id, $id_item);
    $updateItemStmt->execute();

    if ($updateItemStmt->affected_rows === 0) {
        throw new Exception('Failed to update item status or status already set.');
    }

    // 3. Record customer's return confirmation menggunakan id_item
    $insertCustomerReturnQuery = "INSERT INTO customer_return_confirmations (id_transaksi, id_item, id_user) VALUES (?, ?, ?)";
    $insertCustomerReturnStmt = $conn->prepare($insertCustomerReturnQuery);
    if (!$insertCustomerReturnStmt) {
        throw new Exception("Prepare statement failed for customer return confirmation: " . $conn->error);
    }
    $insertCustomerReturnStmt->bind_param("sii", $transaction_id, $id_item, $user_id);
    $insertCustomerReturnStmt->execute();

    // PERBAIKAN: Update logika pengecekan provider confirmation
    $providerConfirmed = false;
    if ($id_pesanan) {
        $providerConfirmedQuery = "SELECT COUNT(*) FROM provider_return_confirmations
                                   WHERE id_pesanan = ?";
        $providerConfirmedStmt = $conn->prepare($providerConfirmedQuery);
        if ($providerConfirmedStmt) {
            $providerConfirmedStmt->bind_param("i", $id_pesanan);
            $providerConfirmedStmt->execute();
            $providerConfirmedResult = $providerConfirmedStmt->get_result();
            if ($providerConfirmedResult) {
                $providerConfirmed = $providerConfirmedResult->fetch_assoc()['COUNT(*)'] > 0;
            }
        }
    }

    // 5. Set status berdasarkan kondisi provider confirmation
    if ($currentStatus === 'provider_confirmed_returned') {
        // Jika sebelumnya provider sudah konfirmasi, sekarang both parties sudah konfirmasi
        $finalStatus = 'both_confirmed_returned';
        $responseMessage = 'Penyewaan telah selesai. Kedua pihak telah mengkonfirmasi pengembalian.';
        $bothConfirmed = true;
    } else {
        // Jika provider belum konfirmasi, status tetap customer_returned
        $responseMessage = 'Konfirmasi pengembalian berhasil. Menunggu konfirmasi dari penyedia.';
        $bothConfirmed = false;
    }
    
    $newStatus = isset($finalStatus) ? $finalStatus : $newStatus;

// 5. Set status berdasarkan kondisi provider confirmation
if ($providerConfirmed) {
    // Jika provider sudah konfirmasi sebelumnya, update ke both_confirmed_returned
    $finalStatus = 'both_confirmed_returned';
    
    // Update transaksi_items ke status final
    $updateFinalStatusQuery = "UPDATE transaksi_items 
                              SET status_item = ? 
                              WHERE id_transaksi = ? AND id_item = ?";
    $stmtFinalUpdate = $conn->prepare($updateFinalStatusQuery);
    $stmtFinalUpdate->bind_param("ssi", $finalStatus, $transaction_id, $id_item);
    $stmtFinalUpdate->execute();
    
    error_log("✅ Kedua belah pihak sudah konfirmasi pengembalian kostum - transaksi: {$transaction_id}, item: {$id_item}, pesanan: {$id_pesanan}. Stok sudah dikembalikan oleh penyedia.");

    $newStatus = $finalStatus;
} else {
    // Jika provider belum konfirmasi, status tetap customer_returned
    error_log("✅ Penyewa konfirmasi pengembalian - transaksi: {$transaction_id}, item: {$id_item}. Menunggu konfirmasi penyedia untuk pengembalian stok.");
}

    // 6. Add notification for admin
    addAdminNotificationReturnedCostume($conn, $transaction_id, $user_id, $provider_id, $costumeName, $id_pesanan, $customer_name, $provider_name);

    $conn->commit();

    $responseMessage = $providerConfirmed
        ? 'Penyewaan telah selesai. Kedua pihak telah mengkonfirmasi pengembalian.'
        : 'Konfirmasi pengembalian berhasil. Menunggu konfirmasi dari penyedia.';

    echo json_encode([
        'success' => true,
        'message' => $responseMessage,
        'both_confirmed' => $providerConfirmed,
        'new_status' => $newStatus,
        'item_name' => $costumeName
    ]);

} catch (Exception $e) {
    $conn->rollback();
    error_log("Error in update_costume_returned.php: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

// Function to add notification to admin for returned costume
function addAdminNotificationReturnedCostume($conn, $transaction_id, $customer_id, $provider_id, $costume_name, $id_pesanan_for_notification, $customer_name, $provider_name) {
    try {
        // Create notifications_admin table if it doesn't exist
        $createNotificationTable = "CREATE TABLE IF NOT EXISTS `notifications_admin` (
            `id` int(11) NOT NULL AUTO_INCREMENT,
            `type` varchar(100) NOT NULL,
            `title` varchar(255) NOT NULL,
            `message` text NOT NULL,
            `id_transaksi` varchar(10) DEFAULT NULL,
            `id_pesanan` int(11) DEFAULT NULL,
            `id_user` int(11) DEFAULT NULL,
            `id_provider` int(11) DEFAULT NULL,
            `icon` varchar(50) DEFAULT NULL,
            `class` varchar(50) DEFAULT NULL,
            `is_read` tinyint(1) DEFAULT 0,
            `created_at` timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $conn->query($createNotificationTable);

        // Only insert notification if id_pesanan exists
        if ($id_pesanan_for_notification) {
            $notification_type = 'customer_returned_costume';
            $notification_title = 'Konfirmasi Pengembalian Kostum oleh Pelanggan';
            $notification_message = "Pelanggan '{$customer_name}' telah mengkonfirmasi pengembalian kostum '{$costume_name}' (Transaksi: {$transaction_id}, Pesanan ID: {$id_pesanan_for_notification}) kepada penyedia {$provider_name}.";
            $notification_icon = 'mdi-truck-return';
            $notification_class = 'is-primary';

            $insertNotificationQuery = "INSERT INTO notifications_admin
                                (id_transaksi, id_pesanan, id_user, id_provider, type, title, message, icon, class)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $stmtInsertNotification = $conn->prepare($insertNotificationQuery);

            if (!$stmtInsertNotification) {
                error_log("Failed to prepare notification insert: " . $conn->error);
                throw new Exception("Failed to prepare notification insert: " . $conn->error);
            }

            $stmtInsertNotification->bind_param(
                "siiisssss",
                $transaction_id,
                $id_pesanan_for_notification,
                $customer_id,
                $provider_id,
                $notification_type,
                $notification_title,
                $notification_message,
                $notification_icon,
                $notification_class
            );

            if (!$stmtInsertNotification->execute()) {
                error_log("Failed to insert notification: " . $stmtInsertNotification->error);
                throw new Exception("Failed to insert notification: " . $stmtInsertNotification->error);
            }
        }

    } catch (Exception $e) {
        error_log("Error adding admin notification for returned costume: " . $e->getMessage());
        throw $e;
    }
}

?>