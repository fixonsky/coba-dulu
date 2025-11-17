<?php
// File: fix_peminjaman_aktif_duplicates.php
// Jalankan sekali saja untuk membersihkan data duplikat yang sudah ada

require 'vendor/autoload.php';

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// 1. Identifikasi dan hapus data duplikat
$cleanupSql = "DELETE pa1 FROM peminjaman_aktif pa1
               INNER JOIN peminjaman_aktif pa2 
               WHERE pa1.id_peminjaman_aktif < pa2.id_peminjaman_aktif 
               AND pa1.id_pesanan = pa2.id_pesanan";

$result = $conn->query($cleanupSql);
if ($result) {
    echo "Berhasil menghapus data duplikat: " . $conn->affected_rows . " baris<br>";
} else {
    echo "Error: " . $conn->error . "<br>";
}

// 2. Tambah unique constraint untuk mencegah duplikat di masa depan
$alterSql = "ALTER TABLE peminjaman_aktif ADD UNIQUE KEY unique_id_pesanan (id_pesanan)";
$alterResult = $conn->query($alterSql);
if ($alterResult) {
    echo "Berhasil menambahkan unique constraint pada id_pesanan<br>";
} else {
    echo "Constraint mungkin sudah ada atau error: " . $conn->error . "<br>";
}

$conn->close();
?>