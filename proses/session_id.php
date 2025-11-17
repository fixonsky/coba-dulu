<?php
session_start();

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php?error=sesi_berakhir");
    exit();
}

$iduser = $_SESSION['id_user'];
echo "User ID yang digunakan: " . $iduser;

include 'koneksi.php';
$result = $conn->query("SELECT id FROM akun_toko WHERE id = '$iduser'");
if ($result->num_rows === 0) {
    die("User ID tidak valid. Silakan login!");
}


?>
