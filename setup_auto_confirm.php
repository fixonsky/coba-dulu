<?php
/**
 * Auto Setup: Auto Confirm System
 * Script untuk setup otomatis sistem auto-konfirmasi
 */

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

echo "=== AUTO CONFIRM SYSTEM SETUP ===\n";
echo "Waktu: " . date('Y-m-d H:i:s') . "\n\n";

$baseDir = __DIR__;

// Daftar file yang diperlukan
$requiredFiles = [
    'auto_confirm_received.php' => 'Script utama auto-konfirmasi',
    'migration_auto_confirm.php' => 'Migration database',
    'test_auto_confirm.php' => 'Script testing',
    'auto_confirm_utility.php' => 'Utility tools',
    'run_auto_confirm.bat' => 'Windows batch script',
    'run_auto_confirm.sh' => 'Linux shell script'
];

echo "1. VERIFIKASI FILE\n";
echo str_repeat("-", 30) . "\n";

$missingFiles = [];
foreach ($requiredFiles as $file => $description) {
    $filePath = $baseDir . DIRECTORY_SEPARATOR . $file;
    if (file_exists($filePath)) {
        echo "✓ $file: ADA\n";
    } else {
        echo "✗ $file: TIDAK ADA\n";
        $missingFiles[] = $file;
    }
}

if (!empty($missingFiles)) {
    echo "\nError: File berikut tidak ditemukan:\n";
    foreach ($missingFiles as $file) {
        echo "- $file\n";
    }
    echo "\nPastikan semua file sudah dibuat terlebih dahulu.\n";
    exit(1);
}

echo "\n2. MENJALANKAN MIGRATION DATABASE\n";
echo str_repeat("-", 30) . "\n";

try {
    echo "Menjalankan migration...\n";
    
    // Jalankan migration
    ob_start();
    include $baseDir . DIRECTORY_SEPARATOR . 'migration_auto_confirm.php';
    $migrationOutput = ob_get_clean();
    
    echo $migrationOutput;
    
} catch (Exception $e) {
    echo "Error migration: " . $e->getMessage() . "\n";
    exit(1);
}

echo "\n3. MENJALANKAN TEST SYSTEM\n";
echo str_repeat("-", 30) . "\n";

try {
    echo "Menjalankan test...\n";
    
    // Jalankan test
    ob_start();
    include $baseDir . DIRECTORY_SEPARATOR . 'test_auto_confirm.php';
    $testOutput = ob_get_clean();
    
    echo $testOutput;
    
} catch (Exception $e) {
    echo "Error test: " . $e->getMessage() . "\n";
    echo "Sistem mungkin masih berfungsi, silakan cek manual.\n";
}

echo "\n4. SETUP INSTRUKSI\n";
echo str_repeat("-", 30) . "\n";

$os = strtoupper(substr(PHP_OS, 0, 3));

if ($os === 'WIN') {
    echo "WINDOWS DETECTED\n";
    echo "Untuk setup scheduled task:\n";
    echo "1. Buka Task Scheduler\n";
    echo "2. Buat Basic Task baru\n";
    echo "3. Nama: Auto Confirm Costume Received\n";
    echo "4. Trigger: Daily, repeat every 6 hours\n";
    echo "5. Action: Start a program\n";
    echo "6. Program: " . $baseDir . DIRECTORY_SEPARATOR . "run_auto_confirm.bat\n";
    echo "7. Start in: " . $baseDir . "\n\n";
    
    echo "Atau jalankan manual dengan:\n";
    echo "cd \"$baseDir\"\n";
    echo "run_auto_confirm.bat\n";
    
} else {
    echo "LINUX/UNIX DETECTED\n";
    echo "Untuk setup cron job:\n";
    echo "1. Edit crontab: crontab -e\n";
    echo "2. Tambahkan baris:\n";
    echo "   0 */6 * * * $baseDir/run_auto_confirm.sh >> /var/log/auto_confirm.log 2>&1\n\n";
    
    echo "Atau jalankan manual dengan:\n";
    echo "cd \"$baseDir\"\n";
    echo "chmod +x run_auto_confirm.sh\n";
    echo "./run_auto_confirm.sh\n";
}

echo "\n5. TESTING MANUAL\n";
echo str_repeat("-", 30) . "\n";
echo "Untuk test manual, jalankan:\n";
echo "php auto_confirm_received.php\n\n";

echo "Untuk monitoring:\n";
echo "php auto_confirm_utility.php show-stats\n\n";

echo "Untuk test system:\n";
echo "php test_auto_confirm.php\n\n";

echo "=== SETUP SELESAI ===\n";
echo "Sistem auto-konfirmasi siap digunakan!\n\n";

echo "CATATAN PENTING:\n";
echo "- Script akan berjalan setiap 6 jam (recommended)\n";
echo "- Auto-konfirmasi terjadi setelah tepat 2 hari\n";
echo "- Setiap auto-konfirmasi akan tercatat dan membuat notifikasi admin\n";
echo "- Gunakan utility tools untuk monitoring dan maintenance\n";

?>