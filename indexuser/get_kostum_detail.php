<?php
session_name('penyewa_session');
session_start();
require 'koneksi.php'; // Sesuaikan dengan file koneksi Anda

if(isset($_GET['id'])) {
    $id = $_GET['id'];
    
    $query = "SELECT * FROM form_katalog WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $kostum = $result->fetch_assoc();
    
    echo json_encode($kostum);
}
?>