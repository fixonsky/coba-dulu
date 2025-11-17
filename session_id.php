<?php
session_start();

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php?error=sesi_berakhir");
    exit();
}

$iduser = $_SESSION['id_user'];
echo "User ID yang digunakan: " . $iduser;
?>
