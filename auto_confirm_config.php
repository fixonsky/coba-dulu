<?php
/**
 * Auto Confirm Configuration
 * File konfigurasi untuk sistem auto-konfirmasi
 */

// ===== KONFIGURASI WAKTU AUTO-KONFIRMASI =====

// Durasi waktu tunggu sebelum auto-konfirmasi
// Format: [angka, satuan]
// Satuan yang didukung: 'MINUTE', 'HOUR', 'DAY'

// Contoh penggunaan:
// [5, 'MINUTE']   = 5 menit
// [2, 'HOUR']     = 2 jam  
// [1, 'DAY']      = 1 hari
// [3, 'DAY']      = 3 hari

define('AUTO_CONFIRM_DURATION', 5);        // Angka durasi
define('AUTO_CONFIRM_UNIT', 'MINUTE');     // Satuan waktu

// ===== KONFIGURASI DATABASE =====
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASSWORD', 'password123');
define('DB_NAME', 'daftar_akun');

// ===== KONFIGURASI LOGGING =====
define('ENABLE_LOGGING', true);            // Aktifkan logging
define('LOG_FILE', __DIR__ . '/auto_confirm.log'); // File log

// ===== KONFIGURASI NOTIFIKASI =====
define('ENABLE_ADMIN_NOTIFICATION', true); // Kirim notifikasi ke admin
define('NOTIFICATION_TYPE', 'auto_confirmed_received');

// ===== FUNGSI HELPER =====

/**
 * Mendapatkan SQL condition untuk waktu
 */
function getTimeCondition() {
    $duration = AUTO_CONFIRM_DURATION;
    $unit = AUTO_CONFIRM_UNIT;
    
    return "TIMESTAMPDIFF($unit, p.updated_at, NOW()) >= $duration";
}

/**
 * Mendapatkan nama field untuk output
 */
function getTimeFieldName() {
    $unit = strtolower(AUTO_CONFIRM_UNIT);
    $duration = AUTO_CONFIRM_DURATION;
    
    switch($unit) {
        case 'minute':
            return $duration == 1 ? 'minute_passed' : 'minutes_passed';
        case 'hour':
            return $duration == 1 ? 'hour_passed' : 'hours_passed';
        case 'day':
            return $duration == 1 ? 'day_passed' : 'days_passed';
        default:
            return 'time_passed';
    }
}

/**
 * Mendapatkan SQL field untuk select
 */
function getTimeSelectField() {
    $unit = AUTO_CONFIRM_UNIT;
    return "TIMESTAMPDIFF($unit, p.updated_at, NOW()) as " . getTimeFieldName();
}

/**
 * Mendapatkan deskripsi waktu untuk pesan
 */
function getTimeDescription() {
    $duration = AUTO_CONFIRM_DURATION;
    $unit = strtolower(AUTO_CONFIRM_UNIT);
    
    $unitName = [
        'minute' => $duration == 1 ? 'menit' : 'menit',
        'hour' => $duration == 1 ? 'jam' : 'jam', 
        'day' => $duration == 1 ? 'hari' : 'hari'
    ];
    
    return "$duration " . ($unitName[$unit] ?? $unit);
}

/**
 * Log message jika logging diaktifkan
 */
function logMessage($message) {
    if (ENABLE_LOGGING) {
        $timestamp = date('Y-m-d H:i:s');
        $logEntry = "[$timestamp] $message\n";
        file_put_contents(LOG_FILE, $logEntry, FILE_APPEND | LOCK_EX);
    }
}

/**
 * Mendapatkan koneksi database
 */
function getDatabaseConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    
    if ($conn->connect_error) {
        throw new Exception("Koneksi database gagal: " . $conn->connect_error);
    }
    
    $conn->set_charset("utf8mb4");
    return $conn;
}

// ===== VALIDASI KONFIGURASI =====

// Validasi unit waktu
$validUnits = ['MINUTE', 'HOUR', 'DAY'];
if (!in_array(AUTO_CONFIRM_UNIT, $validUnits)) {
    throw new Exception("Unit waktu tidak valid. Gunakan: " . implode(', ', $validUnits));
}

// Validasi durasi
if (!is_numeric(AUTO_CONFIRM_DURATION) || AUTO_CONFIRM_DURATION <= 0) {
    throw new Exception("Durasi harus berupa angka positif");
}

?>