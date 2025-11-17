<?php
$folder = __DIR__ . '/uploads'; // Ganti dengan folder yang ingin diperiksa

if (is_writable($folder)) {
    echo "Folder '$folder' memiliki akses tulis.";
} else {
    echo "Folder '$folder' TIDAK memiliki akses tulis.";
}

if (is_readable($folder)) {
    echo " Folder '$folder' memiliki akses baca.";
} else {
    echo " Folder '$folder' TIDAK memiliki akses baca.";
}
?>
