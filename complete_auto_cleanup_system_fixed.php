<?php
// File: complete_auto_cleanup_system_fixed.php
// Sistem lengkap untuk auto cleanup booking dates - FIXED VERSION

require_once 'koneksi.php';

class AutoCleanupSystem {
    private $conn;
    
    public function __construct($connection) {
        $this->conn = $connection;
    }
    
    // Main function untuk cleanup otomatis
    public function processAutoCleanup($idTransaksi, $idProduk = null, $source = 'manual') {
        try {
            error_log("AutoCleanupSystem: Processing cleanup for transaction $idTransaksi from $source");
            
            // PERBAIKAN: Cek langsung dari riwayat_pesanan dan transaksi_items
            $query = "
                SELECT 
                    rp.id_transaksi,
                    rp.id_produk,
                    rp.nama_kostum,
                    rp.tanggal_mulai,
                    rp.tanggal_selesai,
                    rp.tanggal_pengembalian,
                    ti.status_item as renter_status,
                    COUNT(ud.id) as booking_count,
                    GROUP_CONCAT(ud.date ORDER BY ud.date) as booking_dates_list
                FROM riwayat_pesanan rp
                LEFT JOIN transaksi_items ti ON (ti.id_transaksi = rp.id_transaksi AND ti.id_produk = rp.id_produk)
                LEFT JOIN unavailable_dates ud ON (ud.product_id = rp.id_produk 
                                                   AND ud.date BETWEEN rp.tanggal_mulai AND rp.tanggal_selesai)
                WHERE rp.id_transaksi = ?";
            
            $params = [$idTransaksi];
            $types = "s";
            
            if ($idProduk !== null) {
                $query .= " AND rp.id_produk = ?";
                $params[] = $idProduk;
                $types .= "i";
            }
            
            $query .= " GROUP BY rp.id_transaksi, rp.id_produk";
            
            $stmt = $this->conn->prepare($query);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $cleanedItems = [];
            $totalCleaned = 0;
            
            while ($row = $result->fetch_assoc()) {
                error_log("Checking item: Transaction {$row['id_transaksi']}, Product {$row['id_produk']}");
                error_log("Provider confirmed: " . (!empty($row['tanggal_pengembalian']) ? 'YES' : 'NO'));
                error_log("Renter status: " . $row['renter_status']);
                error_log("Booking count: " . $row['booking_count']);
                error_log("Booking dates: " . $row['booking_dates_list']);
                
                $eligible = $this->checkEligibilityForCleanup($row);
                
                if ($eligible['ready']) {
                    error_log("Item eligible for cleanup, proceeding...");
                    $cleanupResult = $this->cleanupBookingDatesForItem($row);
                    if ($cleanupResult['success']) {
                        $cleanedItems[] = $cleanupResult;
                        $totalCleaned += $cleanupResult['deleted_count'];
                        error_log("Successfully cleaned {$cleanupResult['deleted_count']} booking dates");
                    } else {
                        error_log("Failed to cleanup: " . $cleanupResult['error']);
                    }
                } else {
                    error_log("Item not ready for cleanup: " . $eligible['reason']);
                }
            }
            
            return [
                'success' => true,
                'total_cleaned' => $totalCleaned,
                'cleaned_items' => $cleanedItems,
                'source' => $source
            ];
            
        } catch (Exception $e) {
            error_log("AutoCleanupSystem error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
                'source' => $source
            ];
        }
    }
    
    // PERBAIKAN: Cek apakah item siap untuk cleanup - FIXED untuk menangani status 'completed' 
    private function checkEligibilityForCleanup($itemData) {
        $providerConfirmed = !empty($itemData['tanggal_pengembalian']);
        
        // PERBAIKAN UTAMA: Terima kedua status 'costume_returned' dan 'completed'
        // Karena item yang sudah completed juga berarti kedua pihak sudah konfirmasi
        $renterConfirmed = in_array($itemData['renter_status'], ['costume_returned', 'completed']);
        
        $hasBookingDates = ($itemData['booking_count'] > 0);
        
        // PERBAIKAN: Log detail untuk debugging
        error_log("Eligibility check - Provider: " . ($providerConfirmed ? 'YES' : 'NO') . 
                 ", Renter: " . ($renterConfirmed ? 'YES' : 'NO') . 
                 " (status: {$itemData['renter_status']})" .
                 ", Booking dates: " . $itemData['booking_count']);
        
        return [
            'ready' => ($providerConfirmed && $renterConfirmed && $hasBookingDates),
            'provider_confirmed' => $providerConfirmed,
            'renter_confirmed' => $renterConfirmed,
            'booking_dates' => $itemData['booking_count'],
            'current_status' => $itemData['renter_status'],
            'reason' => $this->getEligibilityReason($providerConfirmed, $renterConfirmed, $hasBookingDates, $itemData['renter_status'])
        ];
    }
    
    // PERBAIKAN: Update pesan reason
    private function getEligibilityReason($provider, $renter, $dates, $currentStatus) {
        if (!$provider) return 'Menunggu konfirmasi penyedia (tanggal_pengembalian kosong)';  
        if (!$renter) return "Menunggu konfirmasi penyewa (status saat ini: $currentStatus, butuh: costume_returned atau completed)";
        if (!$dates) return 'Tidak ada booking dates yang perlu dihapus';
        return "Siap untuk cleanup (Provider: OK, Renter: OK dengan status $currentStatus, Booking dates: $dates)";
    }
    
    // Cleanup booking dates untuk item tertentu
    private function cleanupBookingDatesForItem($itemData) {
        try {
            error_log("Starting cleanup for product {$itemData['id_produk']}, dates {$itemData['tanggal_mulai']} to {$itemData['tanggal_selesai']}");
            
            // Hapus booking dates
            $deleteQuery = "DELETE FROM unavailable_dates 
                           WHERE product_id = ? 
                           AND date BETWEEN ? AND ?";
            
            $stmt = $this->conn->prepare($deleteQuery);
            $stmt->bind_param("iss", 
                $itemData['id_produk'],
                $itemData['tanggal_mulai'],
                $itemData['tanggal_selesai']
            );
            
            if ($stmt->execute()) {
                $deletedCount = $stmt->affected_rows;
                error_log("Deleted {$deletedCount} booking dates from unavailable_dates table");
                
                // PERBAIKAN: Hanya update ke completed jika belum completed
                if ($itemData['renter_status'] !== 'completed') {
                    $updateQuery = "UPDATE transaksi_items 
                                   SET status_item = 'completed' 
                                   WHERE id_transaksi = ? AND id_produk = ?";
                    $updateStmt = $this->conn->prepare($updateQuery);
                    $updateStmt->bind_param("si", $itemData['id_transaksi'], $itemData['id_produk']);
                    $updateStmt->execute();
                    
                    error_log("Updated status_item to completed for transaction {$itemData['id_transaksi']}, product {$itemData['id_produk']}");
                } else {
                    error_log("Status already completed for transaction {$itemData['id_transaksi']}, product {$itemData['id_produk']} - skipping update");
                }
                
                return [
                    'success' => true,
                    'transaksi' => $itemData['id_transaksi'],
                    'produk' => $itemData['id_produk'],
                    'nama_kostum' => $itemData['nama_kostum'],
                    'deleted_count' => $deletedCount,
                    'date_range' => $itemData['tanggal_mulai'] . ' to ' . $itemData['tanggal_selesai'],
                    'previous_status' => $itemData['renter_status']
                ];
            } else {
                throw new Exception("Failed to delete booking dates: " . $stmt->error);
            }
            
        } catch (Exception $e) {
            error_log("Error cleaning item: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
}

// Initialize system
$autoCleanup = new AutoCleanupSystem($conn);

// Functions untuk dipanggil dari file lain
function triggerAutoCleanupAfterRenterConfirmation($idTransaksi) {
    global $autoCleanup;
    return $autoCleanup->processAutoCleanup($idTransaksi, null, 'renter_confirmation');
}

function triggerAutoCleanupAfterProviderConfirmation($idTransaksi, $idProduk = null) {
    global $autoCleanup;
    return $autoCleanup->processAutoCleanup($idTransaksi, $idProduk, 'provider_confirmation');
}

// Jika dipanggil langsung via HTTP untuk testing
if (isset($_GET['action']) || isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $action = $_GET['action'] ?? $_POST['action'];
    
    switch ($action) {
        case 'test_cleanup':
            $idTransaksi = $_GET['id_transaksi'] ?? $_POST['id_transaksi'] ?? '';
            if (empty($idTransaksi)) {
                echo json_encode(['success' => false, 'error' => 'ID transaksi required']);
                break;
            }
            
            $result = $autoCleanup->processAutoCleanup($idTransaksi, null, 'manual_test');
            echo json_encode($result);
            break;
            
        default:
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
}
?>