<?php

session_start();

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$db_host    = "localhost";
$db_user    = "root";
$db_pass    = "password123";
$db_name    = "daftar_akun";

// Membuat koneksi
$koneksi    = new mysqli ($db_host, $db_user, $db_pass, $db_name);

if ($koneksi->connect_error) {
    die("Koneksi gagal: " . $koneksi->connect_error);
}

// Jika form login dikirimkan
if (isset($_POST["signin"])) {
    $email = $_POST['your_email'];
    $password = $_POST['your_pass'];

    if (empty($email) || empty($password)) {
        $_SESSION['error'] = "Silakan masukkan email dan juga password.";
        header("Location: login.php");
        exit();
    } else {
        // Query UNION untuk mencari di semua tabel
        $query = "
            SELECT id, email, password, id_level, 'akun_admin' AS user_type FROM akun_admin WHERE email = ?
            UNION
            SELECT id, email, password, id_level, 'akun_toko' AS user_type FROM akun_toko WHERE email = ?
            UNION
            SELECT id, email, password, id_level, 'akun_pengguna' AS user_type FROM akun_pengguna WHERE email = ?
        ";

        // Gunakan prepared statement untuk menghindari SQL injection
        $stmt = $koneksi->prepare($query);
        $stmt->bind_param("sss", $email, $email, $email);
        $stmt->execute();
        $result = $stmt->get_result();

        // Cek apakah query berhasil dijalankan
        if ($result === false) {
            die("Query gagal: " . $koneksi->error);
        }

        // Jika pengguna ditemukan
        if ($result->num_rows > 0) {
            $user = $result->fetch_array(MYSQLI_ASSOC);

            // Verifikasi password
            if (password_verify($password, $user['password'])) {
                $_SESSION["id_user"] = $user["id"];
                $_SESSION["email"] = $user["email"];
                $_SESSION["id_level"] = $user["id_level"];
                $_SESSION["user_type"] = $user["user_type"];
   
                // Redirect berdasarkan id_level
                switch ($_SESSION["id_level"]) {
                    case "1":
                        header("Location: registertoko.php");
                        break;
                    case "2":
                        header("Location: index_admin.php");
                        break;
                    case "3":
                        header("Location: index_pemilik_toko.php");
                        break;
                    case "4":
                        header("Location: index.php");
                        break;
                    default:
                        header("Location: login.php?gagal");
                        break;
                }
            } else {
                $_SESSION['error'] = "Password salah.";
                header("Location: login.php?gagal1");
                exit();
            }
        } else {
            echo "Username atau password salah";
            header("Location: login.php?gagal2");
        }
        echo "Session ID User: " . $_SESSION['id_user'] . "<br>";


        $stmt->close();
    }
}

$koneksi->close();

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>Halaman Login</title>

    <!-- Font Icon -->
    <link rel="stylesheet" href="fonts/material-icon/css/material-design-iconic-font.min.css">

    <!-- Main css -->
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

    <div class="main">
        <!-- Sing in  Form -->
        <section class="sign-in">
            <div class="container">
                <div class="signin-content">
                    <div class="signin-image">
                        <figure><img style= "padding-top : 40px" src="images/signin-image.jpg" alt="sing up image"></figure>

                        <div class="atau-text" style="text-align: center; margin-top: 5px; margin-bottom: 5px;">Sudah punya akun? silahkan login di bawah</div>

                        <a href="login.php" class="signup-image-link" onmouseover="this.style.color='red'" onmouseout="this.style.color='#007bff'">Masuk</a>
                    </div>

                    <div class="signin-form" style = "padding-top : 20px;">
                        <h2 class="form-title" style="font-size: 30px;">Buat Akun Baru</h2>
                        <form method="POST" action=""  enctype="multipart/form-data" class="register-form" id="login-form">
                            <div class="form-group">
                                <label for="nama_lengkap"><i class="zmdi zmdi-account"></i></label>
						        <input type="text" name="nama_lengkap" id="nama_lengkap" placeholder="Nama Lengkap" required>
                            </div>
                            <div class="form-group">
                                <label for="email"><i class="zmdi zmdi-email"></i></label>
                                <input type="email" name="email" id="email" placeholder="Email" required>
                            </div>
                            <div class="form-group">
                                <label for="nomor_telepon"><i class="zmdi zmdi-phone"></i></label>
                                <input type="text" name="nomor_telepon" id="nomor_telepon" placeholder="Nomor Telepon" required>
                            </div>
                            <div class="form-group">
                                <label for="your_pass"><i class="zmdi zmdi-lock"></i></label>
                                <input type="password" name="your_pass" id="your_pass" placeholder="Password"/>
                            </div>
                            <div class="form-group">
                                <label for="alamat_lengkap"><i class="zmdi zmdi-pin"></i></label>
                                <input type="text" name="alamat_lengkap" id="alamat_lengkap" placeholder="Alamat Lengkap" required>
                            </div>
                            <div class="form-group">
                                <label for="tanggal_lahir"><i class="zmdi zmdi-calendar"></i></label>
                                <input type="date" name="tanggal_lahir" id="tanggal_lahir" placeholder= "Tanggal lahir" required>
                            </div>
                            <div class="form-group form-button">
                                <input type="submit" name="signup" id="signup" class="form-submit" value="Sign Up"/>
                            </div>
                        </form>
                            
                        </div>
                    </div>
                </div>
            </div>
        </section>

    </div>

    <!-- JS -->
    <script src="vendor/jquery/jquery.min.js"></script>
    <script src="js/main.js"></script>
</body><!-- This templates was made by Colorlib (https://colorlib.com) -->
</html>