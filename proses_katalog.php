<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$host = 'localhost'; // Nama host
$user = 'root'; // Username database
$pass = 'password123'; // Password database
$dbname = 'daftar_akun'; // Nama database

// Koneksi ke database
$conn = new mysqli($host, $user, $pass, $dbname);

echo '<pre>';
var_dump($_POST);
echo '</pre>';
exit();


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
    $igPostUrl = $_POST['igPostUrl'];
    $deskripsi = $_POST['deskripsi'];
    $keterangan = $_POST['keterangan'];

    // Proses upload foto
    $fotoKostum = ''; // Variabel untuk menyimpan nama file
    if (!empty($_FILES['input_foto']['name'][0])) {
        $fotoArray = [];
        foreach ($_FILES['input_foto']['tmp_name'] as $key => $tmp_name) {
            $filename = time() . "_" . basename($_FILES['input_foto']['name'][$key]);
            $targetPath = "uploads/" . $filename;
            if (move_uploaded_file($tmp_name, $targetPath)) {
                $fotoArray[] = $filename;
            }
        }
        $fotoKostum = implode(',', $fotoArray); // Gabungkan nama file menjadi string
    }

    // Masukkan data ke database
    $sql = "INSERT INTO form_katalog (judul_post, kategori, series, karakter, ukuran, muat_sampai, gender, harga_sewa, jumlah_hari, ig_post_url, deskripsi, keterangan, foto_kostum)
            VALUES ('$judulPost', '$kategori', '$series', '$karakter', '$ukuran', '$muatSampai', '$gender', '$hargaSewa', '$jumlahHari', '$igPostUrl', '$deskripsi', '$keterangan', '$fotoKostum')";

    if ($conn->query($sql) === TRUE) {
        echo "Data berhasil disimpan!";
        header("Location: form_katalog.php?status=success");
        exit();

    } else {
        echo "Error: " . $sql . "<br>" . $conn->error;
    }

    $conn->close(); // Tutup koneksi
} 
?>
