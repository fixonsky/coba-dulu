<?php
// debug_upload_root.php - Letakkan di root folder (satu folder dengan peminjaman_aktif.php)
echo "<h3>Debug Upload Directory - Root Perspective</h3>";

// Test path dari perspektif root
$pathsToTest = [
    __DIR__ . "/bibong/uploads/bukti_diterima/",  // Path yang seharusnya
    __DIR__ . "/uploads/bukti_diterima/",         // Path salah
    "bibong/uploads/bukti_diterima/",             // Path relative
];

foreach ($pathsToTest as $index => $uploadDir) {
    echo "<h4>Path Test #" . ($index + 1) . ": " . htmlspecialchars($uploadDir) . "</h4>";
    echo "Directory exists: " . (file_exists($uploadDir) ? "✅ YES" : "❌ NO") . "<br>";
    
    if (file_exists($uploadDir)) {
        echo "Is writable: " . (is_writable($uploadDir) ? "✅ YES" : "❌ NO") . "<br>";
        
        $files = scandir($uploadDir);
        $fileCount = count($files) - 2;
        echo "Files in directory: " . $fileCount . "<br>";
        
        if ($fileCount > 0) {
            echo "File list:<br>";
            foreach ($files as $file) {
                if ($file !== '.' && $file !== '..') {
                    $filePath = $uploadDir . $file;
                    $webPath = "bibong/uploads/bukti_diterima/" . $file;
                    echo "- " . $file . " (" . number_format(filesize($filePath)) . " bytes)<br>";
                    echo "&nbsp;&nbsp;Web URL: <a href='$webPath' target='_blank'>$webPath</a><br>";
                }
            }
        }
    }
    echo "<hr>";
}

// Test URL accessibility
echo "<h4>URL Accessibility Test:</h4>";
$testUrl = "bibong/uploads/bukti_diterima/";
if (is_dir(__DIR__ . "/" . $testUrl)) {
    echo "✅ Directory exists via URL: $testUrl<br>";
    
    // Test first file if exists
    $files = scandir(__DIR__ . "/" . $testUrl);
    foreach ($files as $file) {
        if ($file !== '.' && $file !== '..') {
            $testFileUrl = $testUrl . $file;
            echo "Testing file: <a href='$testFileUrl' target='_blank'>$testFileUrl</a><br>";
            break;
        }
    }
} else {
    echo "❌ Directory not found: $testUrl<br>";
}
?>