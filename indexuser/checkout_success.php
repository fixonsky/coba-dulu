<?php
session_name('penyewa_session');
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

if (!isset($_SESSION['checkout_success']) || !$_SESSION['checkout_success']) {
    header("Location: shoping-cart.php");
    exit();
}

// Ambil data dari session jika query database gagal
$transaction_data = $_SESSION['transaction_data'] ?? [
    'id_transaksi' => 'N/A',
    'total_harga' => 0,
    'tanggal' => date('Y-m-d H:i:s')
];

// Hapus session setelah digunakan
unset($_SESSION['checkout_success']);
unset($_SESSION['id_transaksi']);
unset($_SESSION['transaction_data']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <!-- Header yang sama dengan shoping-cart.php -->
</head>
<body>
    <!-- Isi halaman konfirmasi -->
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card mt-5">
                    <div class="card-header bg-success text-white">
                        <h3>Checkout Berhasil</h3>
                    </div>
                    <div class="card-body">
                        <h4>Terima kasih telah memesan!</h4>
                        <p>Nomor Transaksi Anda: <strong>#<?php echo htmlspecialchars($transaction_data['id_transaksi']); ?></strong></p>
                        <p>Total Pembayaran: <strong>Rp <?php echo number_format($transaction_data['total_harga'], 0, ',', '.'); ?></strong></p>
                        <p>Status: <span class="badge badge-warning">Menunggu Validasi</span></p>
                        
                        <div class="alert alert-info mt-4">
                            <h5>Instruksi Pembayaran:</h5>
                            <ol>
                                <li>Lakukan transfer ke rekening yang telah ditentukan</li>
                                <li>Admin akan memvalidasi pembayaran Anda dalam 1x24 jam</li>
                                <li>Anda akan menerima email konfirmasi setelah pembayaran divalidasi</li>
                            </ol>
                        </div>
                        
                        <a href="index.php" class="btn btn-primary">Kembali ke Beranda</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>