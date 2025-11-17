<?php
$status = $_GET['status'] ?? 'default';
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pendaftaran - KeyRental</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .alert-container {
            max-width: 500px;
            margin: 0 auto;
        }
        .alert-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        .alert-content {
            text-align: center;
            padding: 2rem;
        }
        .btn-custom {
            background-color: #007bff;
            color: white;
            padding: 10px 30px;
            border-radius: 5px;
            text-decoration: none;
            display: inline-block;
            margin-top: 1rem;
        }
        .btn-custom:hover {
            background-color: #0056b3;
            color: white;
            text-decoration: none;
        }
    </style>
</head>

<body>
    <div class="vh-100 d-flex justify-content-center align-items-center">
        <div class="alert-container">
            <div class="alert alert-success alert-content">
                <?php if ($status === 'menunggu_konfirmasi'): ?>
                    <div class="alert-icon text-success">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                    <h2 class="alert-heading mb-3">Pendaftaran Berhasil!</h2>
                    <p class="mb-3">Data Anda telah berhasil dikirim dan sedang menunggu verifikasi dari admin.</p>
                    <p class="mb-4">Silakan periksa email Anda untuk verifikasi akun dan tunggu konfirmasi lebih lanjut.</p>
                    
                    <div class="alert alert-info mt-4">
                        <small>
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Informasi:</strong> Proses verifikasi membutuhkan waktu 1x24 jam. Anda akan menerima email ketika akun Anda sudah aktif.
                        </small>
                    </div>
                    
                    <a href="login.php" class="btn-custom mt-4">
                        <i class="fas fa-sign-in-alt me-2"></i>Kembali ke Login
                    </a>
                <?php else: ?>
                    <div class="alert-icon text-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <h2 class="alert-heading mb-3">Status Tidak Dikenali</h2>
                    <p class="mb-4">Terjadi kesalahan atau status tidak valid.</p>
                    <a href="register_penyewa.php" class="btn-custom">
                        <i class="fas fa-arrow-left me-2"></i>Kembali ke Pendaftaran
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Font Awesome untuk ikon -->
    <script src="https://kit.fontawesome.com/a076d05399.js" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.2.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>