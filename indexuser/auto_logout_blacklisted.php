<?php
session_name('penyewa_session');

// Hapus semua session
if (session_status() !== PHP_SESSION_NONE) {
    session_start();
    session_unset();
    session_destroy();
}

// Redirect ke halaman utama
header("Location: indexuser/index.php");
exit();
?>