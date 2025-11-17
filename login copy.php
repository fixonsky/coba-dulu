<?php

// session_start();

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
        // Start session untuk menampilkan error
        session_name('general_session');
        session_start();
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
                
                // Set session name berdasarkan id_level untuk memisahkan session
                switch ($user["id_level"]) {
                    case "1":
                        session_name('admin_session');
                        session_start();
                        $_SESSION["id_user"] = $user["id"];
                        $_SESSION["email"] = $user["email"];
                        $_SESSION["id_level"] = $user["id_level"];
                        $_SESSION["user_type"] = $user["user_type"];
                        header("Location: registertoko.php");
                        break;
                    case "2":
                        session_name('penyedia_session'); // Session khusus untuk penyedia
                        session_start();
                        $_SESSION["id_user"] = $user["id"];
                        $_SESSION["email"] = $user["email"];
                        $_SESSION["id_level"] = $user["id_level"];
                        $_SESSION["user_type"] = $user["user_type"];
                        header("Location: bibong/INDEXXX.php");
                        break;
                    case "3":
                        session_name('toko_session');
                        session_start();
                        $_SESSION["id_user"] = $user["id"];
                        $_SESSION["email"] = $user["email"];
                        $_SESSION["id_level"] = $user["id_level"];
                        $_SESSION["user_type"] = $user["user_type"];
                        header("Location: index_pemilik_toko.php");
                        break;
                    case "4":
                        session_name('penyewa_session'); // Session khusus untuk penyewa
                        session_start();
                        $_SESSION["id_user"] = $user["id"];
                        $_SESSION["email"] = $user["email"];
                        $_SESSION["id_level"] = $user["id_level"];
                        $_SESSION["user_type"] = $user["user_type"];
                        header("Location: indexuser/index.php");
                        break;
                    default:
                        session_name('general_session');
                        session_start();
                        header("Location: login.php?gagal");
                        break;
                }
                exit();
            } else {
                session_name('general_session');
                session_start();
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
                        <figure><img src="images/signin-image.jpg" alt="sing up image"></figure>
                        <a href="login2.php" class="signup-image-link" onmouseover="this.style.color='red'" onmouseout="this.style.color='#007bff'">Buat Akun</a>

                        <div class="atau-text" style="text-align: center; margin-top: 5px; margin-bottom: 5px;">atau</div>

                        <a href="register_toko.php" class="signup-image-link" onmouseover="this.style.color='red'" onmouseout="this.style.color='#007bff'">Daftar sebagai pemilik toko</a>
                    </div>

                    <div class="signin-form" style = "padding-top : 50px;">
                        <h2 class="form-title" style="font-size: 30px;">Masuk Akun Anda</h2>
                        <form method="POST" class="register-form" id="login-form">
                            <div class="form-group">
                                <label for="your_email"><i class="zmdi zmdi-email"></i></label>
						        <input type="email" name="your_email" id="your_email" placeholder="Email" required>
                            </div>
                            <div class="form-group">
                                <label for="your_pass"><i class="zmdi zmdi-lock"></i></label>
                                <input type="password" name="your_pass" id="your_pass" placeholder="Password"/>
                            </div>
                            <div class="form-group">
                                <input type="checkbox" name="remember-me" id="remember-me" class="agree-term" />
                                <label for="remember-me" class="label-agree-term"><span><span></span></span>Remember me</label>
                            </div>
                            <div class="form-group form-button">
                                <input type="submit" name="signin" id="signin" class="form-submit" value="Log in"/>
                            </div>
                        </form>
                        <div class="social-login">
                            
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