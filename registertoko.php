<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'koneksi_akun.php';

require 'vendor/phpmailer/phpmailer/src/PHPMailer.php';
require 'vendor/phpmailer/phpmailer/src/SMTP.php';
require 'vendor/phpmailer/phpmailer/src/Exception.php';

// Koneksi ke database
$conn = new mysqli('localhost', 'root', 'password123', 'user');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = $_POST['email'];
    $password = password_hash($_POST['password'], PASSWORD_BCRYPT);
    $id_level = 3; // id_level untuk penjual
    $is_verified = 0; // Belum terverifikasi
    $token = md5(rand()); // Token verifikasi unik

    // Cek apakah file diupload
    if (isset($_FILES['ktp_photo']) && isset($_FILES['ktp_photo2'])) {
        if ($_FILES['ktp_photo']['error'] === 0 && $_FILES['ktp_photo2']['error'] === 0) {
            // Proses upload file
            $ktp_photo = $_FILES['ktp_photo'];
            $ktp_photo2 = $_FILES['ktp_photo2'];

            // Nama file unik
            $ktp_photo_name = uniqid() . '-' . $ktp_photo['name'];
            $ktp_photo2_name = uniqid() . '-' . $ktp_photo2['name'];

            // Upload file ke folder 'uploads/'
            move_uploaded_file($ktp_photo['tmp_name'], 'uploads/' . $ktp_photo_name);
            move_uploaded_file($ktp_photo2['tmp_name'], 'uploads/' . $ktp_photo2_name);

            // Simpan ke database
            $stmt = $conn->prepare("INSERT INTO pemilik_rental (email, password, id_level, is_verified, verification_token, ktp_photo, ktp_photo2) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("ssiisss", $email, $password, $id_level, $is_verified, $token, $ktp_photo_name, $ktp_photo2_name);

            if ($stmt->execute()) {
                // Kirim email verifikasi
                $mail = new PHPMailer(true);

                try {
                    // Konfigurasi SMTP
                    $mail->isSMTP();
                    $mail->Host = 'smtp.gmail.com';  // Ganti dengan host SMTP yang Anda gunakan
                    $mail->SMTPAuth = true;
                    $mail->Username = 'leekesyaaaa@gmail.com'; // Ganti dengan email Anda
                    $mail->Password = 'leehangyul'; // Ganti dengan password email Anda
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                    $mail->Port = 587;

                    // Pengaturan email
                    $mail->setFrom('kesyaramitae@gmail.com', 'Keyrental');
                    $mail->addAddress($email);  // Email penerima

                    $mail->isHTML(true);
                    $mail->Subject = 'Verifikasi Email Anda';
                    $mail->Body = "Klik tautan ini untuk verifikasi akun Anda: <a href='http://yourdomain.com/verify.php?token=$token'>Verifikasi Email</a>";

                    // Kirim email
                    $mail->send();
                    echo "Pendaftaran berhasil, silakan cek email untuk verifikasi.";
                } catch (Exception $e) {
                    echo "Pendaftaran berhasil tetapi email verifikasi gagal dikirim. Error: {$mail->ErrorInfo}";
                }
            } else {
                echo "Gagal menyimpan data ke database.";
            }
        } else {
            echo "Error pada file KTP atau Selfie KTP.";
        }
    } else {
        echo "File KTP atau Selfie KTP belum diupload.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Sign Up Form</title>

    <link rel="stylesheet" href="fonts/material-icon/css/material-design-iconic-font.min.css">
    <link rel="stylesheet" href="css/style.css">
    <link rel="manifest" href="manifest.json">
    <meta name="theme-color" content="#3E4EB8">
</head>
<body>

    <div class="main">
        <section class="signup">
            <div class="container">
                <div class="signup-content">
                    <div class="signup-form">
                        <h2 class="form-title">Daftar Sebagai Pemilik Sewa</h2>
                        <form method="POST" class="register-form" id="register-form" enctype="multipart/form-data" action="registertoko.php">
                            <div class="form-group">
                                <label for="email"><i class="zmdi zmdi-email"></i></label>
                                <input type="email" name="email" id="email" placeholder="Email" required/>
                            </div>
                            <div class="form-group">
                                <label for="password"><i class="zmdi zmdi-lock"></i></label>
                                <input type="password" name="password" id="password" placeholder="Password" required/>
                            </div>
                            <div class="form-group">
                                <label for="ktp-photo">Upload Foto KTP</label><br>
                                <input type="file" name="ktp_photo" id="ktp-photo" accept="image/*" required/>
                            </div>
                            <div class="form-group">
                                <label for="ktp-photo2">Upload Foto Selfie dengan KTP</label><br>
                                <input type="file" name="ktp_photo2" id="ktp-photo2" accept="image/*" required/>
                            </div>
                            <div class="form-group form-button">
                                <input type="submit" name="signup" id="signup" class="form-submit" value="Daftar"/>
                            </div>
                        </form>
                    </div>
                    <div class="signup-image">
                        <figure><img src="images/signup-image.jpg" alt="sign up image"></figure>
                        <a href="#" class="signup-image-link">I am already a member</a>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="js/main.js"></script>

    <script>
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', () => {
                navigator.serviceWorker.register('/Tugas_AKHIR_KESYA/service-worker.js')
                    .then(registration => {
                        console.log('Service Worker registered with scope:', registration.scope);
                    })
                    .catch(err => {
                        console.log('Service Worker registration failed:', err);
                    });
            });
        }
    </script>
    
</body>
</html>
