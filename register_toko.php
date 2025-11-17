<?php 
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'koneksi.php'; // Panggil file koneksi

require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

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
    } catch (Exception $e) {
        echo "Pengiriman email gagal. Pesan kesalahan: {$mail->ErrorInfo}";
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
		// Bersihkan nama file dari karakter khusus
		$clean_ktp_name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $ktp_photo_name);
		$ktp_photo_path = $target_dir . uniqid() . "_" . $clean_ktp_name;
		$ktp_photo_tmp = $_FILES['ktp_photo']['tmp_name'];

		// File upload: Selfie dengan KTP
		$ktp_photo2_name = basename($_FILES['ktp_photo2']['name']);
		// Bersihkan nama file dari karakter khusus
		$clean_ktp2_name = preg_replace('/[^a-zA-Z0-9._-]/', '_', $ktp_photo2_name);
		$ktp_photo2_path = $target_dir . uniqid() . "_" . $clean_ktp2_name;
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
					VALUES (?, ?, ?, ?, ?, 0, ?, ?, 2, 'Menunggu Konfirmasi Admin')";
					
			$stmt = mysqli_prepare($conn, $sql);
			if ($stmt) {
				mysqli_stmt_bind_param($stmt, "sssssss", $nama, $email, $no_telepon, $password, $token, $ktp_photo_path, $ktp_photo2_path);
				
				if (mysqli_stmt_execute($stmt)) {
					// Kirim email verifikasi
					kirimEmailVerifikasi($email, $token);
					echo "<script>
						document.addEventListener('DOMContentLoaded', function() {
							showSuccessModal();
						});
					</script>";
				} else {
					echo "Terjadi kesalahan: " . mysqli_error($conn);
				}
				mysqli_stmt_close($stmt);
			} else {
				echo "Terjadi kesalahan dalam prepared statement: " . mysqli_error($conn);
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
	<!-- Ganti atau tambahkan link Bootstrap 5 di bagian head -->
	<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/css/bootstrap.min.css" rel="stylesheet">
	<link rel="stylesheet" href="REGISTER_TOKO/css/style.css">

	</head>
	<body>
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
						<div class="img" style="background-image: url(REGISTER_TOKO/images/bg-3.jpg); background-size : 400px 400px;">
			      </div>
						<div class="login-wrap p-4 p-md-5">
			      	<div class="d-flex">
			      		<div class="w-100">
			      			<h3 class="mb-4">Daftar Sebagai Rental Owner</h3>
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
		          <p class="text-center">Not a member? <a data-toggle="tab" href="#signup">Sign Up</a></p>
		        </div>
		      </div>
				</div>
			</div>
		</div>
	</section>

	<!-- Modal Success -->
<div class="modal fade" id="successModal" tabindex="-1" aria-labelledby="successModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center py-4">
                <div class="mb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" class="text-success" width="75" height="75"
                        fill="currentColor" viewBox="0 0 16 16">
                        <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0zm-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z" />
                    </svg>
                </div>
                <h4 class="mb-3 text-success">Pendaftaran Berhasil!</h4>
                <div class="text-start">
                    <p class="mb-2"><strong>Terima kasih telah mendaftar sebagai Rental Owner di KeyRental!</strong></p>
                    <p class="mb-2">Data pendaftaran Anda telah berhasil dikirim dan sedang dalam proses verifikasi oleh tim admin kami.</p>
                    
                    <div class="alert alert-info mt-3 mb-3">
                        <h6 class="mb-2"><i class="fa fa-info-circle"></i> Langkah Selanjutnya:</h6>
                        <ul class="mb-0 text-start ps-3">
                            <li>Tim admin akan melakukan verifikasi data dan dokumen Anda</li>
                            <li>Proses verifikasi membutuhkan waktu 1-3 hari kerja</li>
                            <li><strong>Hasil verifikasi akan dikirimkan ke email Anda</strong></li>
                            <li>Pastikan untuk memeriksa kotak masuk dan folder spam</li>
                        </ul>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-center">
                <button type="button" class="btn btn-primary px-4" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>

	<!-- Ganti script bootstrap di bagian bawah -->
	<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/js/bootstrap.bundle.min.js"></script>
	<script src="js/jquery.min.js"></script>
  <script src="js/popper.js"></script>
  <script src="js/bootstrap.min.js"></script>
  <script src="js/main.js"></script>

  <script>
function showSuccessModal() {
    var successModal = new bootstrap.Modal(document.getElementById('successModal'));
    successModal.show();
    
    // Reset form setelah berhasil submit
    document.querySelector('.signin-form').reset();
}
</script>

	</body>
</html>

