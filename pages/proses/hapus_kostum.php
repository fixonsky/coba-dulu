<?php

session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id'])) {
    $kostumId = $_POST['id'];

    $conn = new mysqli("localhost", "root", "password123", "daftar_akun");
    if ($conn->connect_error) {
        die("Connection failed: " . $conn->connect_error);
    }

    $query = "DELETE FROM form_katalog WHERE id = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("i", $kostumId);

    if ($stmt->execute()) {
        echo 'success';
    } else {
        echo 'error';
    }

    $stmt->close();
    $conn->close();
}
?>
