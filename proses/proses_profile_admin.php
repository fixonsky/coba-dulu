<?php
session_start();

error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = 'localhost';
$user = 'root';
$pass = 'password123';
$dbname = 'daftar_akun';

$conn = new mysqli($host, $user, $pass, $dbname);
if ($conn->connect_error) {
    exit(json_encode(['error' => 'Koneksi ke database gagal']));
}

if (!isset($_SESSION['id_user'])) {
    header("Location: login.php?error=sesi_berakhir");
    exit();
}

$iduser = $_SESSION['id_user']; 

// Ambil data toko berdasarkan id_user
$query = "SELECT * FROM data_toko WHERE id_user = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $iduser);
$stmt->execute();
$data_toko = $stmt->get_result()->fetch_assoc();
$stmt->close();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = htmlspecialchars($_POST['username']);
    $name = htmlspecialchars($_POST['name']);
    $medsos_instagram = htmlspecialchars($_POST['medsos_instagram']);
    $medsos_facebook = htmlspecialchars($_POST['medsos_facebook']);
    $alamat = htmlspecialchars($_POST['alamat']);
    $deskripsi = htmlspecialchars($_POST['deskripsi']);

    // Validasi direktori upload
    $upload_dir = 'foto_kostum/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $profile_photo = $data_toko['profile_photo'] ?? null;
    if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == UPLOAD_ERR_OK) {
        $file_type = mime_content_type($_FILES['profile_photo']['tmp_name']);
        if (in_array($file_type, ['image/jpeg', 'image/png'])) {
            $profile_photo = $upload_dir . basename($_FILES['profile_photo']['name']);
            move_uploaded_file($_FILES['profile_photo']['tmp_name'], $profile_photo);
        }
    }

    $foto_toko = $data_toko['foto_toko'] ?? null;
    if (isset($_FILES['foto_toko']) && $_FILES['foto_toko']['error'] == UPLOAD_ERR_OK) {
        $file_type = mime_content_type($_FILES['foto_toko']['tmp_name']);
        if (in_array($file_type, ['image/jpeg', 'image/png'])) {
            $foto_toko = $upload_dir . basename($_FILES['foto_toko']['name']);
            move_uploaded_file($_FILES['foto_toko']['tmp_name'], $foto_toko);
        }
    }

    $query = "INSERT INTO data_toko (id_user, username, name, medsos_instagram, medsos_facebook, alamat, deskripsi, profile_photo, foto_toko) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE 
              username = ?, 
              name = ?, 
              medsos_instagram = ?, 
              medsos_facebook = ?, 
              alamat = ?, 
              deskripsi = ?, 
              profile_photo = ?, 
              foto_toko = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param(
    "issssssssssssssss", // **17 karakter sesuai jumlah parameter**
    $iduser, $username, $name, $medsos_instagram, $medsos_facebook, $alamat, $deskripsi, $profile_photo, $foto_toko,
    $username, $name, $medsos_instagram, $medsos_facebook, $alamat, $deskripsi, $profile_photo, $foto_toko
);

    if ($stmt->execute()) {
        $stmt->close();

        $query = "SELECT * FROM data_toko WHERE id_user = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $iduser);
        $stmt->execute();
        $data_toko = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        echo json_encode([
            'success' => true,
            'username' => $data_toko['username'],
            'name' => $data_toko['name'],
            'medsos_instagram' => $data_toko['medsos_instagram'],
            'medsos_facebook' => $data_toko['medsos_facebook'],
            'alamat' => $data_toko['alamat'],
            'deskripsi' => $data_toko['deskripsi'],
            'profile_photo' => $data_toko['profile_photo'],
            'foto_toko' => $data_toko['foto_toko'],
        ]);
        exit; 
    } else {
        echo json_encode(['error' => 'Gagal memperbarui profil: ' . $stmt->error]);
    }
} 

$conn->close();