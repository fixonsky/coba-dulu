<?php
session_name('penyewa_session');
session_start();
if (!isset($_SESSION['id_user'])) exit;

$user_id = intval($_POST['user_id'] ?? 0);
if ($user_id !== intval($_SESSION['id_user'])) exit;

$conn = new mysqli("localhost", "root", "password123", "daftar_akun");
if ($conn->connect_error) exit;

// Set semua notifikasi unread menjadi read (reset badge)
$conn->query("UPDATE notifications_penyewa SET is_read = 1 WHERE id_user = $user_id AND is_read = 0");
$conn->close();
echo 'OK';