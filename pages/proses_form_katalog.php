<?php

include 'koneksi.php';
include 'session_id.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $result = $conn->query("SELECT id FROM akun_toko WHERE id = '$iduser'");
    if ($result->num_rows === 0) {
        die("User ID tidak valid. Silakan login!");
    }

// Validasi jika semua field sudah terisi
    if (isset($_POST['submit'])) {
        $requiredFields = [
            'judulPost', 'kategori', 'series', 'karakter', 
            'ukuran', 'muatSampai', 'gender', 
            'hargaSewa', 'jumlahHari', 'deskripsi', 
            'kebijakan', 'keterangan'
        ];

        foreach ($requiredFields as $field) {
            if (empty($_POST[$field])) {
                die("Field $field belum terisi. Harap isi semua field yang diperlukan.");
            }
        }
    }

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

  // Proses simpan data
if ($id) { // Jika ID ada, berarti kita ingin memperbarui data
    $stmt = $conn->prepare("UPDATE form_katalog SET judul_post = ?, kategori = ?, series = ?, karakter = ?, ukuran = ?, muat_sampai = ?, gender = ?, harga_sewa = ?, jumlah_hari = ?, kebijakan_penyewaan = ?, deskripsi = ?, keterangan = ?, foto_kostum = ? WHERE id = ? AND id_user = ?");
    $stmt->bind_param("sssssssssssssii", $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum, $id, $iduser);
} else { 
  $stmt = $conn->prepare("INSERT INTO form_katalog (id_user, judul_post, kategori, series, karakter, ukuran, muat_sampai, gender, harga_sewa, jumlah_hari, kebijakan_penyewaan, deskripsi, keterangan, foto_kostum) 
  VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
  $stmt->bind_param("isssssssssssss", $iduser, $judulPost, $kategori, $series, $karakter, $ukuran, $muatSampai, $gender, $hargaSewa, $jumlahHari, $kebijakan, $deskripsi, $keterangan, $fotoKostum);
}
  if ($stmt->execute()) {
    echo "Data berhasil disimpan!";
    header("Location: form_katalog2.php?status=success");
    exit();
  } else {
      echo "Error: " . $stmt->error; // Mencetak error pada stmt
  }

  $conn->close();
}

?>