<?php
$photo1 = $_GET['photo1'];
$photo2 = $_GET['photo2'];

// Path lengkap ke file foto
$basePath = "uploads/";
$file1 = $basePath . $photo1;
$file2 = $basePath . $photo2;

header('Content-Type: image/jpeg');

// Gabungkan dua gambar secara vertikal
$img1 = imagecreatefromjpeg($file1);
$img2 = imagecreatefromjpeg($file2);

$width = max(imagesx($img1), imagesx($img2));
$height = imagesy($img1) + imagesy($img2);

$mergedImg = imagecreatetruecolor($width, $height);

imagecopy($mergedImg, $img1, 0, 0, 0, 0, imagesx($img1), imagesy($img1));
imagecopy($mergedImg, $img2, 0, imagesy($img1), 0, 0, imagesx($img2), imagesy($img2));

imagejpeg($mergedImg);
imagedestroy($img1);
imagedestroy($img2);
imagedestroy($mergedImg);
?>
