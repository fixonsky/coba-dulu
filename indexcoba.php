<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Website dengan Navbar dan Sidebar</title>
    <style>
        /* Reset beberapa elemen default */
body, h1, h3, ul, li, a {
    margin: 0;
    padding: 0;
    text-decoration: none;
    list-style: none;
}

body {
    font-family: Arial, sans-serif;
    line-height: 1.6;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    min-height: 100vh;
}

.navbar {
    background-color: #333;
    color: white;
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 1rem;
}

.navbar .logo {
    font-size: 1.5rem;
    font-weight: bold;
}

.navbar .nav-links {
    display: flex;
}

.navbar .nav-links li {
    margin-left: 1rem;
}

.navbar .nav-links a {
    color: white;
    font-size: 1rem;
}

.container {
    display: flex;
    flex: 1;
}

.sidebar {
    background-color: #f4f4f4;
    width: 200px;
    padding: 1rem;
    border-right: 1px solid #ddd;
}

.sidebar h3 {
    margin-bottom: 1rem;
}

.sidebar ul {
    list-style: none;
}

.sidebar ul li {
    margin-bottom: 0.5rem;
}

.sidebar ul li a {
    color: #333;
    text-decoration: none;
}

.main-content {
    flex: 1;
    padding: 1rem;
}

.main-content h1 {
    margin-bottom: 1rem;
}

.main-content p {
    margin-bottom: 1rem;
}
    </style>
</head>
<body>
   <div class="container mt-4">
  <h2 class="mb-4">Dashboard Admin</h2>
  
  <div class="row g-4">
    <!-- Akun yang perlu diverifikasi -->
    <div class="col-md-6 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <h5 class="card-title">Akun Menunggu Verifikasi</h5>
          <p class="card-text">Jumlah akun baru yang perlu diverifikasi.</p>
          <h3 class="text-primary">12</h3>
          <a href="verifikasi_akun.php" class="btn btn-sm btn-primary">Lihat Detail</a>
        </div>
      </div>
    </div>

    <!-- Transaksi yang perlu divalidasi -->
    <div class="col-md-6 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <h5 class="card-title">Transaksi Validasi</h5>
          <p class="card-text">Transaksi yang menunggu konfirmasi admin.</p>
          <h3 class="text-warning">8</h3>
          <a href="validasi_transaksi.php" class="btn btn-sm btn-warning">Lihat Detail</a>
        </div>
      </div>
    </div>

    <!-- Laporan yang belum ditangani -->
    <div class="col-md-6 col-lg-4">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <h5 class="card-title">Laporan Belum Ditangani</h5>
          <p class="card-text">Laporan penyewa/penyedia yang masih pending.</p>
          <h3 class="text-danger">5</h3>
          <a href="laporan_pending.php" class="btn btn-sm btn-danger">Lihat Detail</a>
        </div>
      </div>
    </div>

    <!-- Dana yang perlu dicairkan -->
    <div class="col-md-6 col-lg-6">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <h5 class="card-title">Dana Perlu Dicairkan</h5>
          <p class="card-text">Total permintaan pencairan saldo penyedia kostum.</p>
          <h3 class="text-success">Rp 3.250.000</h3>
          <a href="pencairan_dana.php" class="btn btn-sm btn-success">Lihat Detail</a>
        </div>
      </div>
    </div>

    <!-- Refund yang perlu diproses -->
    <div class="col-md-6 col-lg-6">
      <div class="card shadow-sm border-0">
        <div class="card-body">
          <h5 class="card-title">Refund Pending</h5>
          <p class="card-text">Permintaan pengembalian dana penyewa.</p>
          <h3 class="text-info">3</h3>
          <a href="refund.php" class="btn btn-sm btn-info">Lihat Detail</a>
        </div>
      </div>
    </div>
  </div>
</div>

</body>
</html>