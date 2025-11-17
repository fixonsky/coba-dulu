<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);


include 'koneksi.php';
include 'session_id.php';



//     $query = "SELECT * FROM data_toko WHERE id_user = ?";
//     $stmt = $conn->prepare($query);
//     $stmt->bind_param("i", $_SESSION['id_user']);
//     $stmt->execute();
//     $result = $stmt->get_result();

//     if ($result->num_rows > 0) {
//     echo "Data valid!";
//     } else {
//     echo "ID User tidak valid atau tidak terdaftar di database!";
//     }

//  // Validasi apakah id_user ada di tabel akun_toko
//     $stmt = $conn->prepare("SELECT id FROM akun_toko WHERE id = ?");
//     $stmt->bind_param("i", $iduser);
//     $stmt->execute();
//     $result = $stmt->get_result();

//     if ($result->num_rows === 0) {
//         die("User ID tidak valid. Silakan login!");
//     }

//     // Ambil data toko berdasarkan id_user
//     $stmt = $conn->prepare("SELECT * FROM data_toko WHERE id_user = ?");
//     $stmt->bind_param("i", $iduser);
//     $stmt->execute();
//     $data_toko = $stmt->get_result()->fetch_assoc(); // Ambil data toko pertama jika ada
//     $stmt->close();

// if ($_SERVER["REQUEST_METHOD"] == "POST") {
 
//         //Ambil data dari form
//     $judulPost = $_POST['judulPost'];
//     $kategori = $_POST['kategori'];
//     $series = $_POST['series'];
//     $karakter = $_POST['karakter'];
//     $ukuran = $_POST['ukuran'];
//     $muatSampai = $_POST['muatSampai'];
//     $gender = $_POST['gender'];
//     $hargaSewa = $_POST['hargaSewa'];
//     $jumlahHari = $_POST['jumlahHari'];
//     $kebijakan = $_POST['kebijakan'];
//     $deskripsi = $_POST['deskripsi'];
//     $keterangan = $_POST['keterangan'];

//     // Proses upload foto
//     $fotoKostum = '';
//     if (!empty($_FILES['input_foto']['name'][0])) {
//         $fotoArray = [];
//         foreach ($_FILES['input_foto']['tmp_name'] as $key => $tmp_name) {
//             $filename = time() . "_" . basename($_FILES['input_foto']['name'][$key]);
//             $targetPath = "foto_kostum/" . $filename;
//             if (move_uploaded_file($tmp_name, $targetPath)) {
//                 $fotoArray[] = $filename;
//             }
//         }
//         $fotoKostum = implode(',', $fotoArray);
//     }

//     // Masukkan data ke database
//     $stmt = $conn->prepare("INSERT INTO form_katalog (id_user, judul_post, kategori, series, karakter, ukuran, muat_sampai, gender, harga_sewa, jumlah_hari, kebijakan_penyewaan, deskripsi, keterangan, foto_kostum) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");    
//     // Mengikat parameter
//     $stmt->bind_param("isssssssssssss", $iduser, $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum);

//     if ($stmt->execute()) {
//         echo "Data berhasil disimpan!";
//         header("Location: index_admin.php?status=success");
//         exit();
//     } else {
//         echo "Error: " . $stmt->error; // Mencetak error pada stmt
//     }
//     $stmt->close();

    // Ambil data dari form profile admin
//     $username = htmlspecialchars($_POST['username']);
//     $name = htmlspecialchars($_POST['name']);
//     $medsos_instagram = htmlspecialchars($_POST['medsos_instagram']);
//     $medsos_facebook = htmlspecialchars($_POST['medsos_facebook']);
//     $alamat = htmlspecialchars($_POST['alamat']);
//     $deskripsi = htmlspecialchars($_POST['deskripsi']);

//     // Proses upload foto profil
//     $profile_photo = $data_toko['profile_photo'] ?? null;
//     if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == UPLOAD_ERR_OK) {
//         if (!is_dir('foto_kostum')) {
//             mkdir('foto_kostum', 0755, true); // Buat direktori jika belum ada
//         }
//         $profile_photo = 'foto_kostum/' . basename($_FILES['profile_photo']['name']);
//         move_uploaded_file($_FILES['profile_photo']['tmp_name'], $profile_photo);
//     }

//     // Proses upload foto toko
//     $foto_toko = $data_toko['foto_toko'] ?? null;
//     if (isset($_FILES['foto_toko']) && $_FILES['foto_toko']['error'] == UPLOAD_ERR_OK) {
//         if (!is_dir('foto_kostum')) {
//             mkdir('foto_kostum', 0755, true);
//         }
//         $foto_toko = 'foto_kostum/' . basename($_FILES['foto_toko']['name']);
//         move_uploaded_file($_FILES['foto_toko']['tmp_name'], $foto_toko);
//     }

//     if ($result->num_rows > 0) {
//         // Jika tombol update_profile ditekan
//         if (isset($_POST['update_profile'])) {
//             $stmt = $conn->prepare(
//                 "UPDATE data_toko SET username = ?, name = ?, medsos_instagram = ?, medsos_facebook = ?, alamat = ?, deskripsi = ?, profile_photo = ?, foto_toko = ? WHERE id_user = ?"
//             );
//             $stmt->bind_param("ssssssssi", $username, $name, $medsos_instagram, $medsos_facebook, $alamat, $deskripsi, $profile_photo, $foto_toko, $iduser);

//             if ($stmt->execute()) {
//                 echo "Data berhasil diperbarui!";
//             } else {
//                 echo "Gagal memperbarui data: " . $conn->error;
//             }
//         }
//     } else {
//         // Jika tombol submit_profile ditekan
//         if (isset($_POST['submit_profile'])) {
//             $stmt = $conn->prepare(
//                 "INSERT INTO data_toko (id_user, username, name, medsos_instagram, medsos_facebook, alamat, deskripsi, profile_photo, foto_toko) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
//             );
//             $stmt->bind_param("issssssss", $iduser, $username, $name, $medsos_instagram, $medsos_facebook, $alamat, $deskripsi, $profile_photo, $foto_toko);

//             if ($stmt->execute()) {
//                 echo "<script>alert('Data berhasil disimpan!'); window.location.href='index_admin.php';</script>";
//             } else {
//                 echo "<script>alert('Terjadi kesalahan saat menyimpan data!');</script>";
//             }
//         }
//     }

// $conn->close();
?>

<!DOCTYPE html>
 <head>
  <title>
   Edit Profile
  </title>
  <link crossorigin="anonymous" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" integrity="sha384-T3c6CoIi6uLrA9TneNEoa7RxnatzjcDSCmG1MXxSR1GAsXEV/Dwwykc2MPK8M2HN" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">

  <style>
   body {
            font-family: Arial, sans-serif;
            padding-bottom : 0px;
            background-color : #E5E1DA;
        }
        .sidebar {
            width: 250px;
            position: fixed;
            height: 150%;
            background-color: black;
            color: white;
            padding-top: 20px;
            margin-top : -5px;
            margin-left : -10px;
        }
        .sidebar a {
            padding: 10px 15px;
            text-decoration: none;
            font-size: 18px;
            color: white;
            display: block;
            margin-left : 10px;
            margin-top : 10px;
        }
        .sidebar a:hover {
            background-color: #575d63;
        }
        .sidebar .active {
            background-color: #007bff;
        }
        .sidebar .logout {
            color: red;
        }
        .content {
            margin-left: 260px;
            padding: 20px;
        }
        .navbar {
            background-color: white;
            position : relative;
            z-index: 0;
            margin-left : 240px;  
        }
        .navbar-brand {
            color: #ffeb3b !important;

        }
        .navbar-nav .nav-link {
            color: #ffffff !important;
        }
        .nav-item {
            padding-top: 10px;
        }

        .dropdown {
            position: relative;
        }

        .dropdown-menu {
            position: absolute;
            z-index: 1050; /* atau nilai lebih tinggi jika diperlukan */
        }

        .btn-remove {
        cursor: pointer;
        color: red; /* Warna merah untuk tombol hapus */
        margin-left: 5px; /* Jarak antar tombol dan gambar */
        }

        @font-face {
          font-family: 'MyFont';
          src: url('Cigra Free Demo.eot'); /* IE9 Compat Modes */
          src: url('fonts/cigra/Cigra Free Demo.ttf') format('truetype'); /* Safari, Android, iOS */
          font-style: normal;
          font-weight: normal;
          text-rendering: optimizeLegibility;
        }
  </style>
 </head>
 <body>
  <div class="sidebar">
   <div class="text-center mb-4">
    <img src="witch.png" width="100"/>
    <h4 style = "padding-top:20px; font-family: 'MyFont'; font-weight:bold; color:#FFE6A9; font-size: 30px;">
     KeyRental
    </h4>
   </div>
    <a href="dashboard_admin.php" class="menu-item" data-page="dashboard_admin"><i class="fas fa-th-large"></i> Dashboard</a>
    <a href="profile_admin.php" class="menu-item" data-page="profile_admin"><i class="fas fa-user"></i> Profil</a>
    <a href="katalog_kostum.php" class="menu-item" data-page="katalog_kostum"><i class="fas fa-book"></i> Katalog Kostum</a>
    <a href="transaksi_real.php" class="menu-item" data-page="transaksi_real"><i class="fas fa-clipboard-list"></i> Transaksi</a>
    <a class="logout" href="#">
    <i class="fas fa-trash-alt">
    </i>
    Hapus Akun
   </a> 
    </div>
   </div>
  </div>
  <nav class="navbar navbar-expand-lg navbar-dark">
  <div class="container-fluid">
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav ms-auto">
        <li class="nav-item">
          <a class="notification-icon" style="padding-right : 10px;" href="#">
            <i class="fas fa-bell fa-lg" style="padding-top : 10px;"></i>
            <span class="notification-badge"></span>
          </a>
        </li>
        <li class="nav-item dropdown" style="position: relative; margin-top: -10px; z-index:1050;">
          <a class="nav-link dropdown-toggle" href="#" id="navbarDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false" style="z-index : 1050;">
            <img src="profile.jpeg" alt="User Profile" class="rounded-circle" width="40" height="40">
          </a>
          <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="navbarDropdown">
            <li><a class="dropdown-item" href="#"><i class="fas fa-user"></i> Profile</a></li>
            <li><a class="dropdown-item" href="#"><i class="fas fa-lock"></i> Change Password</a></li>
            <li><a class="dropdown-item" href="#"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
          </ul>
        </li>
      </ul>
    </div>
  </div>
</nav>
  <div id="content" class="content">
        <div id="main-content">Loading...</div>
    </div>

    <script src="https://ajax.googleapis.com/ajax/libs/jquery/3.5.1/jquery.min.js"></script>
    <script src="/TUGAS_AKHIR_KESYA/javascript/index_form_katalog2.js"></script>
    <script src="/TUGAS_AKHIR_KESYA/javascript/katalog_kostum.js"></script>
    <script>
       function previewImage(event) {
        const reader = new FileReader();
        reader.onload = function(){
            const output = document.getElementById('photo-preview');
            output.src = reader.result;
        }
        reader.readAsDataURL(event.target.files[0]);
    }

    document.addEventListener('DOMContentLoaded', function() {
        const profilTokoInput = document.getElementById('profile-photo');
        if (profilTokoInput) {
            profilTokoInput.addEventListener('change', previewImage);
        }
    });

    document.querySelector('form').addEventListener('submit', function(e) {
    console.log("Form submitted!");
    });
      </script>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script> <!-- Optional if needed -->
<script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.6/dist/umd/popper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
 </body>
</html>