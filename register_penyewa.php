<?php 
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'koneksi.php'; // Panggil file koneksi

require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

$showAlert = false;
$alertMessage = "";
$alertType = "";

function kirimEmailVerifikasi($email, $token) {
    $mail = new PHPMailer(true);

    try {
        // Konfigurasi SMTP
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com'; 
        $mail->SMTPAuth = true;
        $mail->Username = 'leekesyaaaa@gmail.com'; // Ganti dengan email Gmail Anda
        $mail->Password = 'wrpj paex vkmi rjoo';   // Ganti dengan password Gmail atau App password
        $mail->SMTPSecure = 'tls';
        $mail->Port = 587;

        // Pengirim dan penerima
        $mail->setFrom('KeyRental@gmail.com', 'KeyRental');
        $mail->addAddress($email);

        // Isi email
        $mail->isHTML(true);
        $mail->Subject = 'Verifikasi Akun Anda';
        $mail->Body = "Klik link berikut untuk memverifikasi akun Anda: 
        <a href='http://localhost/TUGAS_AKHIR_KESYA/verifikasi.php?token=$token'>Verifikasi Akun</a>";

        $mail->send();
        return true;
    } catch (Exception $e) {
        return false;
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
	$nama = $_POST['nama'];
    $email = $_POST['email'];
	$no_telepon = $_POST['no_telepon'];
	$password = password_hash($_POST['password'], PASSWORD_BCRYPT); 
    $token = bin2hex(random_bytes(50)); // Buat token acak
	$is_verified = 0;

	$target_dir = "uploads/";
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }

	// Validasi apakah email atau nomor telepon sudah terdaftar
    $query = "SELECT * FROM akun_toko WHERE email = '$email' OR no_telepon = '$no_telepon'";
    $result = mysqli_query($conn, $query);

    if (mysqli_num_rows($result) > 0) {
        echo "<script>alert('Email atau nomor telepon sudah terdaftar. Silakan gunakan data yang lain.');</script>";
    } else {
        // File upload: Foto KTP
        $ktp_photo_name = basename($_FILES['ktp_photo']['name']);
        $ktp_photo_path = $target_dir . uniqid() . "_" . $ktp_photo_name;
        $ktp_photo_tmp = $_FILES['ktp_photo']['tmp_name'];

        // File upload: Selfie dengan KTP
        $ktp_photo2_name = basename($_FILES['ktp_photo2']['name']);
        $ktp_photo2_path = $target_dir . uniqid() . "_" . $ktp_photo2_name;
        $ktp_photo2_tmp = $_FILES['ktp_photo2']['tmp_name'];


		// Validasi file upload
		$allowed_types = ['image/jpeg', 'image/png', 'image/jpg'];
		if (!in_array(mime_content_type($ktp_photo_tmp), $allowed_types) || !in_array(mime_content_type($ktp_photo2_tmp), $allowed_types)) {
			die("Hanya file JPG, JPEG, dan PNG yang diperbolehkan.");
		}

		if ($_FILES['ktp_photo']['size'] > 5 * 1024 * 1024 || $_FILES['ktp_photo2']['size'] > 5 * 1024 * 1024) {
			die("Ukuran file tidak boleh lebih dari 5MB.");
		}

		// Pindahkan file ke direktori tujuan
		if (move_uploaded_file($ktp_photo_tmp, $ktp_photo_path) && move_uploaded_file($ktp_photo2_tmp, $ktp_photo2_path)) {
			chmod($ktp_photo_path, 0644); // Izin baca untuk semua, tulis hanya untuk pemilik
			chmod($ktp_photo2_path, 0644);
			// Simpan data ke database
			$sql = "INSERT INTO akun_toko (nama, email, no_telepon, password, token, is_verified, ktp_photo, ktp_photo2, id_level, status) 
					VALUES ('$nama', '$email', '$no_telepon', '$password', '$token', 0, '$ktp_photo_path', '$ktp_photo2_path', 4, 'Menunggu Konfirmasi Admin')";
			if (mysqli_query($conn, $sql)) {
				// Kirim email verifikasi
				if (kirimEmailVerifikasi($email, $token)) {
					$showAlert = true;
					$alertType = "success";
					$alertMessage = "Pendaftaran berhasil! Data Anda telah dikirim dan sedang menunggu verifikasi admin. Silakan cek email untuk verifikasi akun.";
				} else {
					$showAlert = true;
					$alertType = "warning";
					$alertMessage = "Pendaftaran berhasil tetapi gagal mengirim email verifikasi. Silakan hubungi admin.";
				}
			}
    	} else {
        	echo "Terjadi kesalahan saat mengunggah file.";
    	}
	}

}

?>


<!doctype html>
<html lang="en">
  <head>
  	<title>Register Toko</title>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

	<link href="https://fonts.googleapis.com/css?family=Lato:300,400,700&display=swap" rel="stylesheet">

	<link rel="stylesheet" href="https://stackpath.bootstrapcdn.com/font-awesome/4.7.0/css/font-awesome.min.css">
	
	<link rel="stylesheet" href="REGISTER_TOKO/css/style.css">

	<style>
		.modal-backdrop {
			position: fixed;
			top: 0;
			left: 0;
			width: 100%;
			height: 100%;
			background-color: rgba(0, 0, 0, 0.5);
			z-index: 9998;
			display: flex;
			justify-content: center;
			align-items: center;
		}

		.modal-content {
			background-color: white;
			padding: 30px;
			border-radius: 10px;
			box-shadow: 0 5px 15px rgba(0, 0, 0, 0.3);
			max-width: 500px;
			width: 90%;
			animation: modalFadeIn 0.3s ease-out;
		}

		@keyframes modalFadeIn {
			from {
				opacity: 0;
				transform: translateY(-50px);
			}
			to {
				opacity: 1;
				transform: translateY(0);
			}
		}

		.modal-header {
			display: flex;
			justify-content: space-between;
			align-items: center;
			margin-bottom: 20px;
			padding-bottom: 15px;
			border-bottom: 1px solid #eee;
		}

		.modal-title {
			font-size: 1.5rem;
			font-weight: bold;
			margin: 0;
		}

		.modal-body {
			margin-bottom: 20px;
		}

		.modal-footer {
			text-align: right;
		}

		.btn-close {
			background: #007bff;
			color: white;
			border: none;
			padding: 10px 20px;
			border-radius: 5px;
			cursor: pointer;
			font-size: 1rem;
		}

		.btn-close:hover {
			background: #0056b3;
		}

		.alert-success .modal-title {
			color: #155724;
		}

		.alert-warning .modal-title {
			color: #856404;
		}

		.alert-danger .modal-title {
			color: #721c24;
		}
		</style>

	</head>
	<body>

	<?php if ($showAlert): ?>
	<div class="modal-backdrop">
		<div class="modal-content alert-<?php echo $alertType; ?>">
			<div class="modal-header">
				<h3 class="modal-title">
					<?php 
					if ($alertType == 'success') echo '<i class="fa fa-check-circle"></i> Berhasil!';
					elseif ($alertType == 'danger') echo '<i class="fa fa-exclamation-circle"></i> Gagal!';
					else echo '<i class="fa fa-info-circle"></i> Informasi!';
					?>
				</h3>
			</div>
			<div class="modal-body">
				<p style="margin: 0; font-size: 1.1rem; line-height: 1.5;"><?php echo $alertMessage; ?></p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn-close" onclick="this.closest('.modal-backdrop').style.display='none'">Tutup</button>
			</div>
		</div>
	</div>
	<?php endif; ?>

	<section class="ftco-section">
		<div class="container">
			<div class="row justify-content-center">
				<div class="col-md-6 text-center mb-5">
					<h2 class="heading-section">Selamat Datang di KeyRental!</h2>
				</div>
			</div>
			<div class="row justify-content-center">
				<div class="col-md-12 col-lg-10">
					<div class="wrap d-md-flex">
						<div class="img" style="background-image: url(icon_registerpenyewa.jpg); background-size : 600px 600px; margin-bottom : 40px; margin-left: 40px;">
			      </div>
						<div class="login-wrap p-4 p-md-5">
			      	<div class="d-flex">
			      		<div class="w-100">
			      			<h3 class="mb-4">Daftar Sebagai Penyewa</h3>
			      		</div>
			      	</div>
					  <form action="" method="POST" enctype="multipart/form-data" class="signin-form">
					<div class="form-group mb-3">
						<label class="label" for="nama">Nama</label>
						<input type="text" name="nama" class="form-control" placeholder="Nama" required>
					</div>
					<div class="form-group mb-3">
						<label class="label" for="no_telepon">No. Telepon</label>
						<input type="text" name="no_telepon" class="form-control" placeholder="No. Telepon" required>
					</div>
					<div class="form-group mb-3">
						<label class="label" for="email">Email</label>
						<input type="email" name="email" class="form-control" placeholder="Email" required>
					</div>
					<div class="form-group">
						<label class="label" for="password">Password</label>
						<input type="password" name="password" class="form-control" placeholder="Password" required/>
					</div>
					<div class="form-group mb-3">
						<label class="label" for="ktp-photo">Upload Foto KTP</label>
						<input type="file" name="ktp_photo" class="form-control" id="ktp-photo" accept="image/*" required>
					</div>
					<div class="form-group mb-3">
						<label for="ktp-photo2">Upload Foto Selfie dengan KTP</label>
						<input type="file" name="ktp_photo2" class="form-control" id="ktp-photo2" accept="image/*" required>
					</div>
					<div class="form-group">
						<button type="submit" class="form-control btn btn-primary rounded submit px-3">Daftar</button>
					</div>
					<div class="form-group d-md-flex">
						<div class="w-50 text-left">
							<label class="checkbox-wrap checkbox-primary mb-0">Remember Me
									<input type="checkbox" checked>
									<span class="checkmark"></span>
										</label>
									</div>
									<div class="w-50 text-md-right">
										<a href="#">Forgot Password</a>
									</div>
						
		            </div>
		          </form>
		          <p class="text-center">Sudah punya akun? <br> <a data-toggle="tab" href="login.php">Login</a></p>
		        </div>
		      </div>
				</div>
			</div>
		</div>
	</section>

	<script src="js/jquery.min.js"></script>
  <script src="js/popper.js"></script>
  <script src="js/bootstrap.min.js"></script>
  <script src="js/main.js"></script>

	</body>
</html>

