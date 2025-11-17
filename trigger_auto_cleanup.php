<?php
// File: trigger_auto_cleanup.php
// Simple trigger untuk auto cleanup yang bisa dipanggil dari file manapun

require_once 'complete_auto_cleanup_system.php';

// Function sederhana untuk trigger cleanup
function triggerCleanup($idTransaksi, $source = 'unknown') {
    global $autoCleanup;
    
    try {
        $result = $autoCleanup->processAutoCleanup($idTransaksi, null, $source);
        
        if ($result['success'] && $result['total_cleaned'] > 0) {
            return [
                'success' => true,
                'cleaned' => true,
                'message' => "Berhasil menghapus {$result['total_cleaned']} booking dates dari kalender",
                'details' => $result
            ];
        } else {
            return [
                'success' => true,
                'cleaned' => false,
                'message' => 'Belum semua pihak konfirmasi atau tidak ada booking dates yang perlu dihapus',
                'details' => $result
            ];
        }
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'cleaned' => false,
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
}
?>