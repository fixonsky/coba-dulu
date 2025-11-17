<?php
require 'koneksi.php'; // koneksi ke database

if (isset($_GET['token'])) {
    // Ambil token dari parameter GET
    $token = trim($_GET['token']);

    // Validasi token: pastikan hanya berisi karakter heksadesimal
    if (!preg_match('/^[a-f0-9]{100}$/i', $token)) {
        die("Token tidak valid.");
    }

    // Gunakan prepared statement untuk keamanan
    $stmt = $koneksi->prepare("SELECT * FROM akun_toko WHERE token = ?");
    $stmt->bind_param('s', $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        // Token ditemukan, update status is_verified
        $stmt = $koneksi->prepare("UPDATE akun_toko SET is_verified = 1, token = NULL WHERE token = ?");
        $stmt->bind_param('s', $token);
        $stmt->execute();

        echo "Akun Anda sudah diverifikasi. <a href='index_admin.php'>Lengkapi Data Akun Anda</a>";
    } else {
        echo "Token tidak valid.";
    }
} else {
    echo "Token tidak ditemukan.";
}
?>
