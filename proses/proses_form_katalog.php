<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

include 'koneksi.php';
include 'session_id.php';

$iduser = $_SESSION['id_user'];


$data = [];


if (isset($_GET['id'])) {
    $id = $_GET['id'];
    echo "<script>console.log('ID received: $id');</script>";
    if (is_numeric($id)) {
        // ID valid, lanjutkan proses
        // Misalnya, ambil data dari database
        $query = "SELECT * FROM form_katalog WHERE id = ? AND id_user = ?";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("ii", $id, $_SESSION['id_user']);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result->num_rows > 0) {
            $data = $result->fetch_assoc();
            // Tampilkan form dengan data
        } else {
            echo "Data tidak ditemukan.";
        }
    } else {
        echo "ID tidak valid.";
    }
} else {
    echo "Parameter ID tidak ada.";
}

$data = array_merge([
    'judul_post' => '',
    'kategori' => '',
    'series' => '',
    'karakter' => '',
    'ukuran' => '',
    'muat_sampai' => '',
    'gender' => '',
    'harga_sewa' => '',
    'jumlah_hari' => '',
    'kebijakan_penyewaan' => '',
    'deskripsi' => '',
    'keterangan' => '',
    'foto_kostum' => '',
], $data);

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Ambil data dari form
    $judulPost = $_POST['judulPost'];
    $kategori = $_POST['kategori'];
    $series = $_POST['series'];
    $karakter = $_POST['karakter'];
    $ukuran = $_POST['ukuran'];
    $muatSampai = $_POST['muatSampai'];
    $gender = $_POST['gender'];
    $hargaSewa = $_POST['hargaSewa'];
    $jumlahHari = $_POST['jumlahHari'];
    $kebijakan = $_POST['kebijakan'];
    $deskripsi = $_POST['deskripsi'];
    $keterangan = $_POST['keterangan'];
  
    // Proses upload foto
    $fotoKostum = '';
    if (!empty($_FILES['input_foto']['name'][0])) {
        $fotoArray = [];
        foreach ($_FILES['input_foto']['tmp_name'] as $key => $tmp_name) {
            $filename = time() . "_" . basename($_FILES['input_foto']['name'][$key]);
            $filename = str_replace(' ', '_', $filename); // Mengganti spasi dengan _
            $targetPath = "foto_kostum/" . $filename;
            if (move_uploaded_file($tmp_name, $targetPath)) {
                $fotoArray[] = $filename;
            }
        }
        $fotoKostum = implode(',', $fotoArray);
    }
  
    $id = isset($_POST['id']) ? intval($_POST['id']) : null;
    // Proses simpan data
  if ($id > 0) { // Jika ID ada, berarti kita ingin memperbarui data
      $query = "UPDATE form_katalog SET judul_post = ?, kategori = ?, series = ?, karakter = ?, ukuran = ?, muat_sampai = ?, gender = ?, harga_sewa = ?, jumlah_hari = ?, kebijakan_penyewaan = ?, deskripsi = ?, keterangan = ?, foto_kostum = ? WHERE id = ? AND id_user = ?";
      $stmt = $conn->prepare($query);
      $stmt->bind_param("sssssssssssssii", $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum, $id, $iduser);
      if ($stmt->execute()) {
          header("Location: /TUGAS_AKHIR_KESYA/index_admin.php?status=updated");
          exit();
      } else {
          echo "Error: " . $stmt->error;
      }
  } else { 
    $query = "INSERT INTO form_katalog (id_user, judul_post, kategori, series, karakter, ukuran, muat_sampai, gender, harga_sewa, jumlah_hari, kebijakan_penyewaan, deskripsi, keterangan, foto_kostum) 
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
      $stmt = $conn->prepare($query);
    $stmt->bind_param("isssssssssssss", $iduser, $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum);
  }
    if ($stmt->execute()) {
      header("Location: /TUGAS_AKHIR_KESYA/index_admin.php?status=success");
      exit();
    } else {
        echo "Error: " . $stmt->error; // Mencetak error pada stmt
    }
  
    $conn->close();
  }
?>