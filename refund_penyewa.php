<?php

// File: refund.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';

$host = "localhost";
$user = "root";
$password = "password123";
$database = "daftar_akun";
$conn = new mysqli($host, $user, $password, $database);

if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}


function getNotifications($conn) {
    $notifications = [];

    // 1. Verifikasi akun baru (group)
    $sqlAkun = "SELECT COUNT(*) as jumlah FROM akun_toko WHERE status = 'Menunggu Konfirmasi Admin'";
    $resAkun = $conn->query($sqlAkun);
    $rowAkun = $resAkun ? $resAkun->fetch_assoc() : ['jumlah' => 0];
    if ($rowAkun['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_verifikasi_akun',
            'type' => 'user',
            'icon' => 'mdi-account-plus',
            'class' => 'is-primary',
            'title' => 'Verifikasi akun baru',
            'message' => $rowAkun['jumlah'] . ' akun baru menunggu verifikasi admin',
            'time' => 'Baru saja',
            'read' => false,
        ];
    }

    // 2. Validasi transaksi baru (group)
    $sqlTrans = "SELECT COUNT(*) as jumlah FROM transaksi WHERE status_validasi = 'pending'";
    $resTrans = $conn->query($sqlTrans);
    $rowTrans = $resTrans ? $resTrans->fetch_assoc() : ['jumlah' => 0];
    if ($rowTrans['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_validasi_transaksi',
            'type' => 'transaction',
            'icon' => 'mdi-cash-multiple',
            'class' => 'is-warning',
            'title' => 'Validasi transaksi baru',
            'message' => $rowTrans['jumlah'] . ' transaksi baru menunggu validasi',
            'time' => 'Baru saja',
            'read' => false,
        ];
    }

    // 3. Periksa laporan baru (group)
    $sqlLap = "SELECT COUNT(*) as jumlah FROM laporan WHERE status_laporan = 'Pending'";
    $resLap = $conn->query($sqlLap);
    $rowLap = $resLap ? $resLap->fetch_assoc() : ['jumlah' => 0];
    if ($rowLap['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_laporan_baru',
            'type' => 'laporan',
            'icon' => 'mdi-file-document',
            'class' => 'is-info',
            'title' => 'Periksa laporan baru',
            'message' => $rowLap['jumlah'] . ' laporan baru menunggu pemeriksaan',
            'time' => 'Baru saja',
            'read' => false,
        ];
    }

    // 4. Proses refund baru (group)
    $sqlRefund = "SELECT COUNT(*) as jumlah FROM refunds WHERE status_refund = 'processed'";
    $resRefund = $conn->query($sqlRefund);
    $rowRefund = $resRefund ? $resRefund->fetch_assoc() : ['jumlah' => 0];
    if ($rowRefund['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_refund_baru',
            'type' => 'refund',
            'icon' => 'mdi-cash-refund',
            'class' => 'is-danger',
            'title' => 'Proses refund baru',
            'message' => $rowRefund['jumlah'] . ' refund baru sedang diproses',
            'time' => 'Baru saja',
            'read' => false,
        ];
    }

    // 5. Proses pencairan dana baru (group)
    $sqlPencairan = "SELECT COUNT(*) as jumlah FROM peminjaman WHERE bukti_pencairan_dana IS NULL OR bukti_pencairan_dana = ''";
    $resPencairan = $conn->query($sqlPencairan);
    $rowPencairan = $resPencairan ? $resPencairan->fetch_assoc() : ['jumlah' => 0];
    if ($rowPencairan['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_pencairan_dana',
            'type' => 'pencairan',
            'icon' => 'mdi-bank-transfer',
            'class' => 'is-success',
            'title' => 'Proses pencairan dana baru',
            'message' => $rowPencairan['jumlah'] . ' pencairan dana menunggu bukti pencairan',
            'time' => 'Baru saja',
            'read' => false,
        ];
    }

    // Jika tidak ada notifikasi sama sekali
    if (empty($notifications)) {
        $notifications[] = [
            'id' => 'no_new_activity',
            'type' => 'info',
            'icon' => 'mdi-information',
            'class' => 'is-info',
            'title' => 'Tidak ada aktivitas baru',
            'message' => 'Belum ada aktivitas baru yang perlu diverifikasi',
            'time' => 'Sekarang',
            'read' => true
        ];
    }

    // Urutkan notifikasi: user > transaction > laporan > refund > pencairan > info
    $typePriority = [
        'user' => 1,
        'transaction' => 2,
        'laporan' => 3,
        'refund' => 4,
        'pencairan' => 5,
        'info' => 6
    ];
    usort($notifications, function($a, $b) use ($typePriority) {
        $aPriority = $typePriority[$a['type']] ?? 99;
        $bPriority = $typePriority[$b['type']] ?? 99;
        return $aPriority - $bPriority;
    });

    return $notifications;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] === 'notifications') {
        // Hitung jumlah data baru per item, bukan per grup
        $countAkun = 0;
        $countTrans = 0;
        $countLap = 0;
        $countRefund = 0;
        $countPencairan = 0;

        $resAkun = $conn->query("SELECT COUNT(*) as count FROM akun_toko WHERE status = 'Menunggu Konfirmasi Admin'");
        if ($resAkun) {
            $row = $resAkun->fetch_assoc();
            $countAkun = $row['count'];
        }

        // Validasi transaksi baru
        $resTrans = $conn->query("SELECT COUNT(*) as count FROM transaksi WHERE status_validasi = 'pending'");
        if ($resTrans) {
            $row = $resTrans->fetch_assoc();
            $countTrans = $row['count'];
        }

        // Periksa laporan baru - PERBAIKAN: Gunakan 'Pending' dengan huruf kapital
        $resLap = $conn->query("SELECT COUNT(*) as count FROM laporan WHERE status_laporan = 'Pending'");
        if ($resLap) {
            $row = $resLap->fetch_assoc();
            $countLap = $row['count'];
        }

        // Proses refund baru
        $resRefund = $conn->query("SELECT COUNT(*) as count FROM refunds WHERE status_refund = 'processed'");
        if ($resRefund) {
            $row = $resRefund->fetch_assoc();
            $countRefund = $row['count'];
        }

        // Proses pencairan dana baru
        $resPencairan = $conn->query("SELECT COUNT(*) as count FROM peminjaman WHERE (bukti_pencairan_dana IS NULL OR bukti_pencairan_dana = '')");
        if ($resPencairan) {
            $row = $resPencairan->fetch_assoc();
            $countPencairan = $row['count'];
        }
        
        $totalNewData = $countAkun + $countTrans + $countLap + $countRefund + $countPencairan;

        $notifications = getNotifications($conn);
        echo json_encode([
            'success' => true,
            'notifications' => $notifications,
            'unread_count' => $totalNewData,
            'detail_counts' => [
                'akun' => $countAkun,
                'transaksi' => $countTrans,
                'laporan' => $countLap,
                'refund' => $countRefund,
                'pencairan' => $countPencairan
            ]
        ]);
        exit;
    }
    
    if ($_GET['ajax'] === 'mark_read' && isset($_GET['id'])) {
        echo json_encode(['success' => true, 'message' => 'Notifikasi ditandai sudah dibaca']);
        exit;
    }
    
    if ($_GET['ajax'] === 'mark_all_read') {
        echo json_encode(['success' => true, 'message' => 'Semua notifikasi ditandai sudah dibaca']);
        exit;
    }
}

$notifications = getNotifications($conn);
$unreadCount = count(array_filter($notifications, function($n) { return !$n['read']; }));

$alertMessage = '';
$alertType = '';
if (isset($_GET['message'])) {
    $alertMessage = htmlspecialchars($_GET['message']);
    $alertType = 'success';
} elseif (isset($_GET['error'])) {
    $alertMessage = htmlspecialchars($_GET['error']);
    $alertType = 'error';
}

// Ambil parameter search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$status_filter = isset($_GET['status_filter']) ? $_GET['status_filter'] : '';

$createRefundPenyewaTable = "CREATE TABLE IF NOT EXISTS `refunds_penyewa` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `id_transaksi` varchar(10) NOT NULL,
    `id_pesanan` int(11) DEFAULT NULL,
    `id_produk` int(11) DEFAULT NULL,
    `id_penyedia` int(11) DEFAULT NULL,
    `id_penyewa` int(11) NOT NULL,
    `bukti_refund_path` varchar(255) DEFAULT NULL,
    `catatan_refund` text,
    `tanggal_refund` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
    `status_refund` enum('requested','processed','completed') DEFAULT 'requested',
    PRIMARY KEY (`id`),
    UNIQUE KEY `unique_refund_penyewa_item` (`id_transaksi`,`id_pesanan`,`id_produk`,`id_penyewa`),
    KEY `id_transaksi` (`id_transaksi`),
    KEY `idx_produk` (`id_produk`),
    KEY `idx_penyedia` (`id_penyedia`),
    KEY `idx_pesanan` (`id_pesanan`),
    KEY `idx_penyewa` (`id_penyewa`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

$conn->query($createRefundPenyewaTable);

// Query untuk refund - kosongkan untuk sementara sesuai permintaan
$sql = "SELECT r.id, r.id_transaksi, r.id_pesanan, r.id_produk, r.id_penyedia, r.id_penyewa, 
        r.bukti_refund_path, r.catatan_refund, r.tanggal_refund, r.status_refund,
        COALESCE(up_penyewa.name, t.nama_lengkap, 'N/A') AS nama_lengkap, 
        t.email, t.nomor_hp, t.user_bank, t.user_account_number, t.payment_account, t.total_harga,
        COALESCE(up_penyewa.username, 'N/A') AS username_customer, 
        COALESCE(dt.username, 'N/A') AS username_penyedia, 
        COALESCE(dt.name, 'N/A') AS nama_penyedia,
        COALESCE(fk.judul_post, 'N/A') AS nama_produk,
        p.status as pesanan_status, p.nama_penyewa, p.tanggal_mulai, p.tanggal_selesai
        FROM refunds_penyewa r
        LEFT JOIN transaksi t ON r.id_transaksi = t.id_transaksi
        LEFT JOIN pesanan p ON r.id_pesanan = p.id_pesanan
        LEFT JOIN user_profiles up_penyewa ON r.id_penyewa = up_penyewa.user_id
        LEFT JOIN data_toko dt ON r.id_penyedia = dt.id_user
        LEFT JOIN form_katalog fk ON r.id_produk = fk.id
        WHERE 1=1";

if (!empty($status_filter)) {
    if ($status_filter === 'requested') {
        $sql .= " AND r.status_refund = 'requested'";
    } elseif ($status_filter === 'processed') {
        $sql .= " AND r.status_refund = 'processed'";
    } elseif ($status_filter === 'completed') {
        $sql .= " AND r.status_refund = 'completed'";
    }
}

if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND (t.nama_lengkap LIKE '%$searchTerm%' 
                 OR r.id_transaksi LIKE '%$searchTerm%' 
                 OR fk.judul_post LIKE '%$searchTerm%'
                 OR dt.name LIKE '%$searchTerm%')";
}

$sql .= " ORDER BY r.tanggal_refund DESC";

$result = $conn->query($sql);

if ($result === false) {
  die("Error executing query: " . $conn->error . "<br>Full query: " . $sql);
}
?>
<!DOCTYPE html>
<html lang="en" class="">
<head>
  <!-- HEADER SAMA PERSIS DENGAN transaksi.php -->
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Refund</title>
  <link rel="stylesheet" href="css/main.css?v=1628755089081">

<style>
table.transaksi-table {
  width: 100%;
  border-collapse: collapse;
}
table.transaksi-table th {
  background-color: #e3f2fd;
  color: #1976d2;
}
table.transaksi-table tr:nth-child(even) {
  background-color: #f5fbff;
}
table.transaksi-table tr:hover {
  background-color: #ebf5ff;
}

/* Navbar Styles */
.navbar {
  background-color: white;
  box-shadow: 0 2px 10px rgba(0,0,0,0.1);
  height: 60px;
  z-index: 100;
}

.navbar-brand {
  padding-left: 20px;
}

.navbar-item {
  padding: 0 15px;
  height: 60px;
}

.navbar-link {
  padding: 0 15px;
}

.navbar-dropdown {
  border-top: 2px solid #485fc7;
}

.badge {
  position: absolute;
  top: 8px;
  right: 8px;
  background: #ff3860;
  color: white;
  border-radius: 50%;
  width: 18px;
  height: 18px;
  font-size: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
}

.notification {
  padding: 10px;
  margin: 5px 0;
  border-radius: 4px;
}

.notification span {
  margin-left: 10px;
}

/* Adjust main content position */
.section.main-section {
  margin-top: 60px;
}

/* Modal Base Styling - PENTING UNTUK MODAL MUNCUL */
.modal {
  position: fixed;
  top: 0;
  left: 0;
  width: 100vw;
  height: 100vh;
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1000;
  opacity: 0;
  pointer-events: none;
  transition: opacity 0.2s ease;
}

.modal.is-active {
  opacity: 1;
  pointer-events: auto;
}

.modal:not(.is-active) {
  opacity: 0;
  pointer-events: none;
}

.modal-background {
  background-color: rgba(0, 0, 0, 0.6);
  position: absolute;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
}

.actions-cell {
  white-space: nowrap;
}

.actions-cell .buttons {
  justify-content: center;
}

.view-payment, .reject-payment {
  margin: 2px;
}

/* Akun info styling */
.akun-info {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 4px;
}

.akun-info .username {
  font-weight: 500;
}

.tag {
  font-size: 0.75rem;
  height: 1.5em;
  padding-left: 0.75em;
  padding-right: 0.75em;
}

.tag.is-primary {
  background-color: #485fc7;
  color: white;
}

.tag.is-info {
  background-color: #3e8ed0;
  color: white;
}

.modal-card {
  margin: 0 auto;
  max-height: calc(100vh - 40px);
  overflow: hidden;
  position: relative;
  width: 100%;
}

.modal-card-body {
  padding: 1rem;
  display: flex;
  justify-content: center;
  align-items: center;
  background-color: #f5f5f5;
}

/* Styling untuk gambar bukti pembayaran */
#payment-proof {
  max-width: 100%;
  max-height: 70vh;
  width: auto;
  height: auto;
  object-fit: contain;
  border-radius: 8px;
  box-shadow: 0 4px 8px rgba(0,0,0,0.1);
  background-color: white;
  padding: 10px;
  filter: brightness(1.1) contrast(1.05);
  opacity: 1;
}

/* Responsive untuk mobile */
@media screen and (max-width: 768px) {
  .card-header-title {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 10px !important;
  }
  
  .card-header-title .select.is-small {
    width: 100%;
    margin-left: 0 !important;
  }
  
  .card-header-title .field.has-addons {
    width: 100%;
    margin-left: 0 !important;
  }
  
  .card-header-title .field.has-addons .control:first-child {
    flex: 1;
  }
  
  .card-header-title .field.has-addons .input {
    width: 100%;
  }
}

/* Styling yang sama dengan file transaksi.php untuk konsistensi */
.table-container {
  overflow-x: auto;
  max-width: 100%;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
}

.transaksi-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
  min-width: 1200px; /* Kurangi dari 1400px karena satu kolom dihapus */
}

.transaksi-table th,
.transaksi-table td {
  padding: 8px 6px;
  border: 1px solid #e0e0e0;
  text-align: left;
  vertical-align: top;
  word-wrap: break-word;
}

.transaksi-table th {
  background-color: #e3f2fd;
  color: #1976d2;
  font-weight: 600;
  position: sticky;
  top: 0;
  z-index: 10;
}

/* Column specific widths untuk refund */
.col-no { width: 40px; text-align: center; }
.col-id-refund { width: 80px; text-align: center; }
.col-id-transaksi { width: 100px; text-align: center; }
.col-akun-customer { width: 150px; }
.col-telepon { width: 120px; text-align: center; }
.col-akun-penyedia { width: 150px; }
.col-bank-cust { width: 120px; text-align: center; }
.col-no-rek { width: 130px; text-align: center; }
.col-bank-tujuan { width: 120px; text-align: center; }
.col-total { width: 120px; text-align: center; }
.col-aksi { width: 150px; text-align: center; }
.col-status { width: 100px; text-align: center; }

/* Rest of the styles sama dengan transaksi.php */
.card-header-title .field.has-addons {
  margin-bottom: 0;
}

.card-header-title .select.is-small select {
  font-size: 0.8rem;
  height: 2rem;
  padding: 0 2rem 0 0.75rem;
  border-color: #dbdbdb;
  background-color: white;
}

.card-header-title .select.is-small:not(.is-multiple):not(.is-loading)::after {
  border-color: #485fc7;
  right: 0.625rem;
  z-index: 4;
}

.card-header-title .select.is-small select:focus {
  border-color: #485fc7;
  box-shadow: 0 0 0 0.125em rgba(72, 95, 199, 0.25);
}

/* Notification styles - sama dengan transaksi.php */
.notification-item {
  padding: 12px 20px !important;
  border-bottom: 1px solid #f0f0f0;
  transition: all 0.2s ease;
  display: block !important;
  color: inherit !important;
  text-decoration: none !important;
}

.notification-item:hover {
  background-color: #f8f9fa !important;
  transform: translateX(2px);
}

.notification-item.is-unread {
  background-color: #f0f8ff !important;
  border-left: 3px solid #3273dc;
}

.notification-item.is-read {
  opacity: 0.7;
}

#notification-dropdown .navbar-dropdown {
  border-top: 2px solid #485fc7;
  box-shadow: 0 8px 16px rgba(10, 10, 10, 0.1);
  right: -100px !important; /* Geser ke kiri agar tidak terpotong */
  left: auto !important;
  transform: translateX(0) !important;
  min-width: 380px !important;
  max-width: 400px !important;
}

#notification-dropdown {
  position: relative;
}

#notification-menu {
  position: absolute !important;
  top: 100% !important;
  right: -120px !important; /* Adjust positioning */
  left: auto !important;
  width: 380px !important;
  max-height: 500px !important;
  overflow-y: auto;
  background: white;
  border-radius: 6px;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12) !important;
  border: 1px solid #e1e5e9;
  z-index: 1000;
}

.card-header-title {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0;
}

.card-header-title .select.is-small {
  min-width: 160px;
}

.card-header-title .field.has-addons {
  margin-bottom: 0;
}

/* Filter styling untuk posisi baru */
.card-header-title .select.is-small select {
  font-size: 0.8rem;
  height: 2rem;
  padding: 0 2rem 0 0.75rem;
  border-color: #dbdbdb;
  background-color: white;
  transition: all 0.2s ease;
}

.card-header-title .select.is-small select:hover {
  border-color: #b5b5b5;
}

.card-header-title .select.is-small select:focus {
  border-color: #485fc7;
  box-shadow: 0 0 0 0.125em rgba(72, 95, 199, 0.25);
}

.card-header-title .select.is-small:not(.is-multiple):not(.is-loading)::after {
  border-color: #485fc7;
  right: 0.625rem;
  z-index: 4;
}

/* Responsive untuk mobile - update */
@media screen and (max-width: 768px) {
  .card-header-title {
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 10px !important;
  }
  
  .card-header-title > div:first-child {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  
  .card-header-title > div:first-child .select.is-small {
    width: 100%;
    min-width: unset;
  }
  
  .card-header-title > div:first-child .select.is-small select {
    width: 100%;
  }
  
  .card-header-title .field.has-addons {
    width: 100%;
  }
  
  .card-header-title .field.has-addons .control:first-child {
    flex: 1;
  }
  
  .card-header-title .field.has-addons .input {
    width: 100%;
  }
}

@media screen and (max-width: 480px) {
  .card-header-title > div:first-child {
    align-items: stretch;
  }
  
  .card-header-title > div:first-child span {
    text-align: center;
  }
}

#rejection-reason-modal .modal-card {
  width: 100%;
  max-width: 400px;
  margin: 0 10px;
  box-sizing: border-box;
}
@media (max-width: 480px) {
  #rejection-reason-modal .modal-card {
    max-width: 95vw;
    margin: 0 2vw;
  }
}
</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR SAMA DENGAN transaksi.php -->
<aside class="aside is-placed-left is-expanded">
  <div class="aside-tools">
    <div class="admin-container">
      Track Report
      <a title="Log out" class="navbar-item desktop-icon-only" style="padding-left: 90px;">
        <span style="text-align:right;">Log out</span>
      </a>
    </div>
  </div>
  
  <div class="menu is-menu-main">
    <p class="menu-label">General</p>
    <ul class="menu-list">
      <li>
        <a href="dashboard.php">
          <span class="icon">💰</span>
          <span class="menu-item-label">Dashboard</span>
        </a>
      </li>
      <li>
        <a href="tabless.php">
          <span class="icon">📊</span>
          <span class="menu-item-label">Kelola Akun</span>
        </a>
      </li>
      <li>
        <a href="transaksi.php">
          <span class="icon">💳</span>
          <span class="menu-item-label">Transaksi</span>
        </a>
      </li>
      <li>
        <a href="laporan.php">
          <span class="icon">📋</span>
          <span class="menu-item-label">Laporan</span>
        </a>
      </li>
      <li>
        <a href="refund.php">
          <span class="icon">💸</span>
          <span class="menu-item-label">Refund</span>
        </a>
      </li>
      <li>
        <a href="refund.php">
          <span class="icon">💸</span>
          <span class="menu-item-label">Refund Penyewa</span>
        </a>
      </li>
      <li>
        <a href="peminjaman.php">
          <span class="icon">📅</span>
          <span class="menu-item-label">Peminjaman Selesai</span>
        </a>
      </li>
      <li>
        <a href="peminjaman_aktif.php">
          <span class="icon">⏰</span>
          <span class="menu-item-label">Peminjaman Aktif</span>
        </a>
      </li>
      <li class="active">
        <a href="rating_review.php">
          <span class="icon">⭐</span>
          <span class="menu-item-label">Rating dan Review</span>
        </a>
      </li>
      <li>
        <a href="logout.php">
          <span class="icon">🔒</span>
          <span class="menu-item-label">Log Out</span>
        </a>
      </li>
    </ul>
  </div>
</aside>

<!-- Navbar -->
<nav class="navbar is-fixed-top is-hidden-mobile">
  <div class="navbar-brand">
    <div class="navbar-item is-hidden-desktop">
      <button class="button is-small is-primary is-outlined">
        <span class="icon">
          <i class="mdi mdi-menu"></i>
        </span>
      </button>
    </div>
  </div>
  
  <div class="navbar-menu">
    <div class="navbar-end">
      <!-- Notifikasi -->
      <div class="navbar-item has-dropdown" id="notification-dropdown">
        <a class="navbar-link" id="notification-bell" href="#" onclick="toggleNotifications(event)">
          <span class="icon" style="position: relative;">
            <i class="mdi mdi-bell"></i>
            <span class="badge" id="notification-badge" style="<?php echo $unreadCount > 0 ? '' : 'display: none;'; ?>"><?php echo $unreadCount; ?></span>
          </span>
        </a>
        <div class="navbar-dropdown is-right" id="notification-menu" style="width: 350px; max-height: 400px; overflow-y: auto; display: none;">
          <div class="navbar-item" style="border-bottom: 1px solid #dbdbdb; padding: 10px 15px; background-color: #f5f5f5;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
              <strong>Notifikasi</strong>
              <button class="button is-small is-text" id="mark-all-read" style="padding: 2px 8px;" onclick="markAllAsRead(event)">
                <span class="icon is-small"><i class="mdi mdi-check-all"></i></span>
                <span>Tandai semua dibaca</span>
              </button>
            </div>
          </div>
          
          <div id="notifications-container">
            <?php foreach($notifications as $notif): ?>
            <a class="navbar-item notification-item <?php echo $notif['read'] ? 'is-read' : 'is-unread'; ?>" 
              href="#"
              data-id="<?php echo $notif['id']; ?>" 
              data-type="<?php echo $notif['type']; ?>"
              onclick="handleNotificationItemClick(event, '<?php echo $notif['id']; ?>', '<?php echo $notif['type']; ?>')">
              <div class="notification <?php echo $notif['class']; ?> is-light" style="margin: 0; padding: 10px; border-radius: 4px;">
                <div style="display: flex; align-items: flex-start; gap: 10px;">
                  <span class="icon" style="margin-top: 2px;">
                    <i class="<?php echo $notif['icon']; ?>"></i>
                  </span>
                  <div style="flex: 1; min-width: 0;">
                    <div style="font-weight: 600; font-size: 0.875rem; margin-bottom: 2px;">
                      <?php echo htmlspecialchars($notif['title']); ?>
                    </div>
                    <div style="font-size: 0.75rem; color: #666; margin-bottom: 4px; line-height: 1.3;">
                      <?php echo htmlspecialchars($notif['message']); ?>
                    </div>
                    <div style="font-size: 0.7rem; color: #999;">
                      <?php echo htmlspecialchars($notif['time']); ?>
                    </div>
                  </div>
                  <?php if (!$notif['read']): ?>
                  <div style="width: 8px; height: 8px; background-color: #3273dc; border-radius: 50%; margin-top: 4px;"></div>
                  <?php endif; ?>
                </div>
              </div>
            </a>
            <?php endforeach; ?>
          </div>
          
          <hr class="navbar-divider">
          <a class="navbar-item has-text-centered" href="notifications.php">
            <strong>Lihat semua notifikasi</strong>
          </a>
        </div>
      </div>
      
      <!-- User menu -->
      <div class="navbar-item has-dropdown is-hoverable">
         <a class="navbar-link" id="notification-bell" href="#" onclick="toggleNotifications(event)">
          <span class="icon" style="position: relative;">
            <i class="mdi mdi-bell"></i>
            <span class="badge" id="notification-badge" style="<?= $unreadCount > 0 ? 'display: flex;' : 'display: none;' ?>">
              <?= $unreadCount ?>
            </span>
          </span>
         </a>
        
        <div class="navbar-dropdown" id="notification-menu" style="display: none;">
          <div class="navbar-item">
            <strong>Notifikasi</strong>
            <button class="button is-small is-text" onclick="markAllAsRead(event)" style="float: right;">
              Tandai semua dibaca
            </button>
          </div>
          
          <div id="notifications-container">
            <!-- Notifications will be loaded here -->
            <div class="notification-loading" style="text-align: center; padding: 20px;">
              <i class="mdi mdi-loading mdi-spin"></i> Memuat notifikasi...
            </div>
          </div>
          
          <hr class="navbar-divider">
          <div class="navbar-item">
            <strong><a href="#" onclick="viewAllNotifications()">Lihat semua notifikasi</a></strong>
          </div>
          <span class="icon"><i class="mdi mdi-account-circle"></i></span>
          <span>Admin</span>
        </a>
        <div class="navbar-dropdown">
          <a href="#" class="navbar-item">
            <span class="icon"><i class="mdi mdi-account"></i></span>
            <span>Profile</span>
          </a>
          <a href="#" class="navbar-item">
            <span class="icon"><i class="mdi mdi-cog"></i></span>
            <span>Settings</span>
          </a>
          <hr class="navbar-divider">
          <a href="login.php" class="navbar-item">
            <span class="icon"><i class="mdi mdi-logout"></i></span>
            <span>Log Out</span>
          </a>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- KONTEN UTAMA REFUND -->
<section class="section main-section">
  <?php if (!empty($alertMessage)): ?>
  <div class="notification <?= $alertType === 'success' ? 'is-success' : 'is-danger' ?>" id="alert-message">
    <button class="delete" onclick="closeAlert()"></button>
    <?= $alertMessage ?>
  </div>
  <?php endif; ?>

  <div class="notification blue">
    <div class="level">
      <div class="level-left">
        <div class="level-item">
          <div>
            <h3 class="title">Data Refund</h3>
            <h4 class="subtitle">Kelola semua data refund transaksi</h4>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="card has-table">
    <header class="card-header">
      <p class="card-header-title">
        <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
        Daftar Refund
        
        <!-- Status Filter TEPAT di samping judul -->
        <div class="select is-small" style="margin-left: 15px;">
          <select id="status-filter" onchange="filterByStatus()">
            <option value="">📋 Semua Status</option>
            <option value="requested" <?php echo $status_filter === 'requested' ? 'selected' : ''; ?>>📝 Diajukan</option>
            <option value="processed" <?php echo $status_filter === 'processed' ? 'selected' : ''; ?>>⏳ Proses</option>
            <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>✅ Selesai</option>
          </select>
        </div>
        
        <!-- Search Field di pojok kanan -->
        <div class="field has-addons" style="margin-left: auto;">
          <div class="control">
            <input class="input is-small" type="text" id="search-input" 
                   placeholder="Cari transaksi, customer, produk..." 
                   value="<?= htmlspecialchars($search); ?>">
          </div>
          <div class="control">
            <button class="button is-small is-primary" onclick="performSearch()">
              <span class="icon"><i class="mdi mdi-magnify"></i></span>
            </button>
          </div>
        </div>
      </p>
    </header>
    
    <div class="card-content">
      <div class="table-container">
        <table class="transaksi-table">
          <thead>
            <tr>
              <th class="col-no">No</th>
              <th class="col-id-refund">ID Refund</th>
              <th class="col-id-transaksi">ID Transaksi</th>
              <th class="col-akun-customer">Akun Customer</th>
              <th class="col-telepon">Telepon</th>
              <th class="col-akun-penyedia">Akun Penyedia</th>
              <th>Produk</th>
              <th class="col-bank-cust">Bank Cust</th>
              <th class="col-no-rek">No Rek</th>
              <th class="col-bank-tujuan">Bank Tujuan</th>
              <th class="col-total">Total</th>
              <th class="col-status">Status</th>
              <th class="col-aksi">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php 
            if ($result && $result->num_rows > 0):
                $counter = 1;
                while ($row = $result->fetch_assoc()): 
            ?>
                <tr>
                    <td class="col-no"><?= $counter++; ?></td>
                    <td class="col-id-refund"><?= htmlspecialchars($row['id']); ?></td>
                    <td class="col-id-transaksi"><?= htmlspecialchars($row['id_transaksi']); ?></td>
                    <td class="col-akun-customer">
                        <div class="akun-info">
                            <span class="username"><?= htmlspecialchars($row['nama_lengkap'] ?? 'N/A'); ?></span>
                            <span class="tag is-info is-small"><?= htmlspecialchars($row['username_customer'] ?? 'N/A'); ?></span>
                        </div>
                    </td>
                    <td class="col-telepon"><?= htmlspecialchars($row['nomor_hp'] ?? 'N/A'); ?></td>
                    <td class="col-akun-penyedia">
                        <div class="akun-info">
                            <span class="username"><?= htmlspecialchars($row['nama_penyedia']); ?></span>
                            <span class="tag is-primary is-small"><?= htmlspecialchars($row['username_penyedia']); ?></span>
                        </div>
                    </td>
                    <td><?= htmlspecialchars($row['nama_produk']); ?></td>
                    <td class="col-bank-cust"><?= htmlspecialchars($row['user_bank'] ?? 'N/A'); ?></td>
                    <td class="col-no-rek"><?= htmlspecialchars($row['user_account_number'] ?? 'N/A'); ?></td>
                    <td class="col-bank-tujuan"><?= htmlspecialchars($row['payment_account'] ?? 'N/A'); ?></td>
                    <td class="col-total">Rp <?= number_format($row['total_harga'] ?? 0, 0, ',', '.'); ?></td>
                    <td class="col-status">
                        <?php if ($row['status_refund'] === 'requested'): ?>
                            <span class="tag is-info status-badge status-requested">
                                <i class="mdi mdi-file-document-outline"></i> Diajukan
                            </span>
                        <?php elseif ($row['status_refund'] === 'processed'): ?>
                            <span class="tag is-warning status-badge status-processed">
                                <i class="mdi mdi-clock-outline"></i> Proses
                            </span>
                        <?php else: ?>
                            <span class="tag is-success status-badge status-completed">
                                <i class="mdi mdi-check-circle"></i> Selesai
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="col-aksi actions-cell">
                        <div class="buttons">
                            <?php if (!empty($row['bukti_refund_path'])): ?>
                                <button class="button is-small is-info view-payment" 
                                        onclick="viewRefundProof('<?= htmlspecialchars($row['bukti_refund_path']) ?>')">
                                    <span class="icon"><i class="mdi mdi-eye"></i></span>
                                    <span>Lihat Bukti</span>
                                </button>
                            <?php endif; ?>
                            
                            <?php if ($row['status_refund'] === 'requested'): ?>
                                <button class="button is-small is-warning" 
                                        onclick="processRefundPenyewa(<?= $row['id'] ?>, '<?= htmlspecialchars($row['id_transaksi']) ?>')">
                                    <span class="icon"><i class="mdi mdi-cog"></i></span>
                                    <span>Proses</span>
                                </button>
                            <?php elseif ($row['status_refund'] === 'processed'): ?>
                                <button class="button is-success is-small" title="Selesaikan Refund"
                                        onclick="completeRefundPenyewa(<?= $row['id'] ?>)">
                                    <span class="icon is-small">
                                        <i class="mdi mdi-check-circle"></i>
                                    </span>
                                    <span>Selesaikan</span>
                                </button>
                            <?php else: ?>
                                <span class="tag is-success is-light">
                                    <i class="mdi mdi-check-circle"></i> Sudah Selesai
                                </span>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php 
                endwhile;
            else: 
            ?>
                <tr>
                    <td colspan="14" style="text-align: center; padding: 20px; color: #999;">
                        Tidak ada data refund penyewa yang ditemukan
                    </td>
                </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<!-- Modal untuk view bukti refund - sama seperti di transaksi.php -->

<!-- Modal untuk view alasan penolakan -->
<div id="rejection-reason-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-alert-circle"></i></span>
        Alasan Penolakan - <span id="rejection-transaction-id"></span>
      </p>
      <button class="delete" aria-label="close" onclick="closeModal()"></button>
    </header>
    <section class="modal-card-body">
      <div class="notification is-danger is-light">
        <p id="rejection-reason-text"></p>
      </div>
    </section>
    <footer class="modal-card-foot" style="justify-content: flex-end;">
      <button type="button" class="button" onclick="closeModal()">
        <span class="icon"><i class="mdi mdi-close"></i></span>
        <span>Tutup</span>
      </button>
    </footer>
  </div>
</div>

<div id="refund-proof-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">Bukti Refund</p>
      <button class="delete" aria-label="close" onclick="closeModal()"></button>
    </header>
    <section class="modal-card-body">
      <img id="refund-proof-image" src="" alt="Bukti Refund" style="max-width: 100%; height: auto;">
    </section>
  </div>
</div>

<!-- Modal untuk proses refund -->
<div id="process-refund-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
        Proses Refund - <span id="process-refund-transaction-id"></span>
      </p>
      <button class="delete" aria-label="close" onclick="closeModal()"></button>
    </header>
    
    <section class="modal-card-body">
      <!-- Form upload bukti refund -->
      <form id="process-refund-form" enctype="multipart/form-data">
        <input type="hidden" id="process-refund-id" name="refund_id">
        <input type="hidden" id="process-refund-id-transaksi" name="id_transaksi">
        
        <div class="field">
            <label class="label">Upload Bukti Refund</label>
            <div class="control">
                <div class="file has-name is-fullwidth">
                <label class="file-label">
                    <input class="file-input" type="file" name="refund_proof" id="process-refund-file" 
                        accept="image/*,.pdf" required>
                    <span class="file-cta">
                    <span class="file-icon">
                        <i class="mdi mdi-upload"></i>
                    </span>
                    <span class="file-label">
                        Pilih file bukti refund...
                    </span>
                    </span>
                    <span class="file-name" id="process-refund-file-name">
                    Belum ada file dipilih
                    </span>
                </label>
                </div>
            </div>
            <p class="help">Upload bukti transfer refund (gambar atau PDF, max 5MB)</p>
        </div>

        <div class="field">
            <label class="label">Catatan Refund (Opsional)</label>
            <div class="control">
                <textarea class="textarea" 
                        name="notes" 
                        id="process-refund-notes"
                        placeholder="Tambahkan catatan mengenai proses refund..." 
                        rows="3"></textarea>
            </div>
        </div>
      </form>
    </section>
    
    <footer class="modal-card-foot">
      <button type="button" class="button is-success" id="submit-process-refund-btn">
        <span class="icon"><i class="mdi mdi-check"></i></span>
        <span>Proses Refund</span>
      </button>
      <button type="button" class="button" onclick="closeModal()">
        <span>Batal</span>
      </button>
    </footer>
  </div>
</div>

<script>
// JavaScript sama dengan transaksi.php untuk konsistensi

let notificationDropdownVisible = false;
let clientSideReadNotifications = [];
let lastSeenUnreadCount = 0;

document.addEventListener('DOMContentLoaded', function() {
  const badge = document.getElementById('notification-badge');
  const allNotifKeys = ['akun', 'transaksi', 'laporan', 'refund', 'pencairan'];
  
  // Buat objek defaultSnapshot yang lengkap (hanya sekali)
  const defaultSnapshot = {};
  allNotifKeys.forEach(key => defaultSnapshot[key] = 0);

  let lastSnapshot = localStorage.getItem('notifSnapshot');
  let isFirstLoad = false;
  
  // Ambil snapshot terakhir, atau gunakan default jika belum ada
  if (!lastSnapshot) {
    lastSnapshot = defaultSnapshot;
    isFirstLoad = true;
  } else {
    lastSnapshot = JSON.parse(lastSnapshot);
    // Pastikan semua key ada di lastSnapshot yang diambil dari localStorage
    allNotifKeys.forEach(key => {
      if (typeof lastSnapshot[key] === 'undefined') lastSnapshot[key] = 0;
    });
  }

  fetch('dashboard.php?ajax=notifications')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const detail = data.detail_counts || {};
        
        // Pastikan semua key ada di detail (data dari server)
        allNotifKeys.forEach(key => {
          if (typeof detail[key] === 'undefined') detail[key] = 0;
        });
        
        let newCount = 0;
        
        // **LOGIKA PERBAIKAN UTAMA:** Bandingkan data detail vs lastSnapshot untuk semua 5 kunci.
        allNotifKeys.forEach(key => {
          if (detail[key] > lastSnapshot[key]) {
            newCount += (detail[key] - lastSnapshot[key]);
          }
        });
        
        // Jika snapshot belum pernah di-set (first load), tampilkan badge sesuai total data
        if (isFirstLoad) {
          newCount = allNotifKeys.reduce((total, key) => total + (detail[key] || 0), 0);
        }
        
        if (badge) {
          if (newCount > 0) {
            badge.style.display = 'flex';
            badge.textContent = newCount;
          } else {
            badge.style.display = 'none';
            badge.textContent = '0';
          }
        }
      }
    });
});

function toggleNotifications(event) {
  event.preventDefault();
  event.stopPropagation();

  const dropdown = document.getElementById('notification-dropdown');
  const menu = document.getElementById('notification-menu');
  const badge = document.getElementById('notification-badge');

  notificationDropdownVisible = !notificationDropdownVisible;

  if (notificationDropdownVisible) {
    dropdown.classList.add('is-active');
    menu.style.display = 'block';

    // Reset badge saat icon notifikasi diklik
    if (badge) {
      badge.style.display = 'none';
      badge.textContent = '0';
    }
    // Simpan snapshot detail_counts terakhir ke localStorage
    fetch('dashboard.php?ajax=notifications')
      .then(response => response.json())
      .then(data => {
        if (data.detail_counts) {
          localStorage.setItem('notifSnapshot', JSON.stringify(data.detail_counts));
        }
      });
  } else {
    dropdown.classList.remove('is-active');
    menu.style.display = 'none';
  }
}

function handleNotificationItemClick(event, notifId, notifType) {
  event.preventDefault();
  event.stopPropagation();
  
  console.log('Notification clicked:', notifId, notifType);
  
  markNotificationAsRead(notifId);
  handleNotificationClick(notifType, notifId);
  
  setTimeout(() => {
    closeNotifications();
  }, 500);
}

function markAllAsRead(event) {
  event.preventDefault();
  event.stopPropagation();
  
  fetch('dashboard.php?ajax=mark_all_read')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const notificationItems = document.querySelectorAll('.notification-item');
        notificationItems.forEach(item => {
          item.classList.remove('is-unread');
          item.classList.add('is-read');
          
          const unreadDot = item.querySelector('div[style*="background-color: #3273dc"]');
          if (unreadDot) {
            unreadDot.remove();
          }
        });
        
        const badge = document.getElementById('notification-badge');
        badge.style.display = 'none';
        badge.textContent = '0';
        
        showNotificationToast('Semua notifikasi ditandai sudah dibaca');
      }
    })
    .catch(error => {
      console.error('Error marking all notifications as read:', error);
      showNotificationToast('Gagal menandai notifikasi', 'error');
    });
}

function closeNotifications() {
  const dropdown = document.getElementById('notification-dropdown');
  const menu = document.getElementById('notification-menu');
  
  dropdown.classList.remove('is-active');
  menu.style.display = 'none';
  notificationDropdownVisible = false;
}

function markNotificationAsRead(notifId) {
  fetch(`dashboard.php?ajax=mark_read&id=${notifId}`)
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const notifItem = document.querySelector(`[data-id="${notifId}"]`);
        if (notifItem) {
          notifItem.classList.remove('is-unread');
          notifItem.classList.add('is-read');
          
          const unreadDot = notifItem.querySelector('div[style*="background-color: #3273dc"]');
          if (unreadDot) {
            unreadDot.remove();
          }
        }

        if (!clientSideReadNotifications.includes(notifId)) {
          clientSideReadNotifications.push(notifId);
        }
        
        updateNotificationBadge();
      }
    })
    .catch(error => {
      console.error('Error marking notification as read:', error);
    });
}

setInterval(function() {
  refreshNotifications();
}, 10000); // Refresh setiap 10 detik

function refreshNotifications() {
    const timestamp = new Date().getTime();
    fetch(`refund_penyewa.php?ajax=notifications&_=${timestamp}`, {
        method: 'GET',
        cache: 'no-cache'
    })
    .then(response => response.json())
    .then(data => {
        if (data.success && data.notifications) {
            updateNotificationsContainer(data.notifications);
            updateNotificationBadge();
        }
    })
    .catch(error => {
        console.error('Error refreshing notifications:', error);
    });
}

function updateNotificationsContainer(notifications) {
  const container = document.getElementById('notifications-container');
  if (!container) return;
  
  // Pastikan notifications adalah array
  if (!Array.isArray(notifications)) {
    console.warn('Notifications data is not an array:', notifications);
    return;
  }
  
  container.innerHTML = '';
  
  notifications.forEach(notif => {
    const item = document.createElement('a');
    item.href = '#';
    item.className = `notification-item ${notif.read ? 'is-read' : 'is-unread'}`;
    item.onclick = function(event) { handleNotificationItemClick(event, notif.id, notif.type); };
    
    item.innerHTML = `
      <div class="notification ${notif.class}" style="margin: 0; padding: 0; background: transparent; box-shadow: none; border: none;">
        <div style="display: flex; align-items: flex-start; gap: 12px;">
          <span class="icon">
            <i class="mdi ${notif.icon}"></i>
          </span>
          <div style="flex: 1;">
            <div style="font-weight: 600; margin-bottom: 4px;">${notif.title}</div>
            <div style="font-size: 0.9em; color: #666; margin-bottom: 4px;">${notif.message}</div>
            <div style="font-size: 0.8em; color: #999;">${notif.time}</div>
          </div>
        </div>
      </div>
    `;
    
    container.appendChild(item);
  });
}

function handleNotificationClick(type, notifId) {
  switch(type) {
    case 'user':
      showNotificationToast('Mengarahkan ke halaman kelola akun...');
      setTimeout(() => window.location.href = 'tabless.php', 1000);
      break;
    case 'transaction':
      showNotificationToast('Mengarahkan ke halaman transaksi...');
      setTimeout(() => window.location.href = 'transaksi.php', 1000);
      break;
    case 'laporan':
      showNotificationToast('Mengarahkan ke halaman laporan...');
      setTimeout(() => window.location.href = 'laporan.php', 1000);
      break;
    case 'refund':
      showNotificationToast('Mengarahkan ke halaman refund...');
      setTimeout(() => window.location.href = 'refund.php', 1000);
      break;
    case 'pencairan':
      showNotificationToast('Mengarahkan ke halaman peminjaman...');
      setTimeout(() => window.location.href = 'peminjaman.php', 1000);
      break;
    default:
      showNotificationToast('Notifikasi diklik');
  }
}

function updateNotificationBadge() {
  const unreadItems = document.querySelectorAll('.notification-item.is-unread').length;
  const badge = document.getElementById('notification-badge');
  
  if (unreadItems > 0) {
    badge.style.display = 'flex';
    badge.textContent = unreadItems;
  } else {
    badge.style.display = 'none';
    badge.textContent = '0';
  }
}

function showNotificationToast(message, type = 'info') {
  const toast = document.createElement('div');
  toast.className = `notification is-${type} is-light`;
  toast.style.cssText = `
    position: fixed;
    top: 80px;
    right: 20px;
    z-index: 9999;
    min-width: 300px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateX(100%);
    transition: transform 0.3s ease;
  `;
  
  toast.innerHTML = `
    <div style="display: flex; align-items: center; gap: 10px;">
      <span class="icon">
        <i class="mdi mdi-${type === 'error' ? 'alert-circle' : 'information'}"></i>
      </span>
      <span>${message}</span>
    </div>
  `;
  
  document.body.appendChild(toast);
  
  setTimeout(() => {
    toast.style.transform = 'translateX(0)';
  }, 100);
  
  setTimeout(() => {
    toast.style.transform = 'translateX(100%)';
    setTimeout(() => {
      if (toast.parentNode) {
        toast.parentNode.removeChild(toast);
      }
    }, 300);
  }, 3000);
}

// Close notifications when clicking outside
document.addEventListener('click', function(event) {
  const dropdown = document.getElementById('notification-dropdown');
  if (dropdown && !dropdown.contains(event.target) && notificationDropdownVisible) {
    closeNotifications();
  }
});

// ESC key untuk menutup notifications
document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeNotifications();
  }
});

function performSearch() {
  const searchValue = document.getElementById('search-input').value;
  const statusFilter = document.getElementById('status-filter').value;
  
  let url = 'refund_penyewa.php?';  // Changed from 'refund.php' to 'refund_penyewa.php'
  let params = [];
  
  if (searchValue) {
    params.push('search=' + encodeURIComponent(searchValue));
  }
  
  if (statusFilter) {
    params.push('status_filter=' + encodeURIComponent(statusFilter));
  }
  
  if (params.length > 0) {
    url += params.join('&');
  }
  
  window.location.href = url;
}

function filterByStatus() {
  performSearch();
}

function viewRefundProof(imagePath) {
  document.getElementById('refund-proof-image').src = imagePath;
  document.getElementById('refund-proof-modal').classList.add('is-active');
}

function viewRefundDetail(refundId) {
  // Implementasi untuk melihat detail refund
  console.log('View refund detail:', refundId);
}

function completeRefund(refundId) {
  if (confirm('Apakah Anda yakin ingin menandai refund ini sebagai selesai?')) {
    // Implementasi untuk menyelesaikan refund
    console.log('Complete refund:', refundId);
  }
}

function closeModal() {
  document.querySelectorAll('.modal').forEach(modal => {
    modal.classList.remove('is-active');
  });
}

function closeAlert() {
  const alert = document.getElementById('alert-message');
  if (alert) {
    alert.remove();
  }
}

function viewRejectionReason(reason, transactionId) {
  document.getElementById('rejection-transaction-id').textContent = transactionId;
  document.getElementById('rejection-reason-text').textContent = reason;
  document.getElementById('rejection-reason-modal').classList.add('is-active');
}

function processRefundPenyewa(refundId, transactionId) {
  document.getElementById('process-refund-transaction-id').textContent = transactionId;
  document.getElementById('process-refund-id').value = refundId;
  document.getElementById('process-refund-id-transaksi').value = transactionId;
  
  // Reset form
  document.getElementById('process-refund-form').reset();
  document.getElementById('process-refund-file-name').textContent = 'Belum ada file dipilih';
  
  // Show modal
  document.getElementById('process-refund-modal').classList.add('is-active');
}


function completeRefundPenyewa(refundId) {
  if (confirm('Apakah Anda yakin ingin menandai refund penyewa ini sebagai selesai?')) {
    fetch('complete_refund_penyewa.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        refund_id: refundId,
        action: 'mark_complete'
      })
    })
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        showToast(data.message, 'success');
        setTimeout(() => {
          window.location.reload();
        }, 1000);
      } else {
        showToast(data.message, 'error');
      }
    })
    .catch(error => {
      console.error('Error:', error);
      showToast('Error: ' + error.message, 'error');
    });
  }
}


// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    const processRefundFile = document.getElementById('process-refund-file');
    if (processRefundFile) {
        processRefundFile.addEventListener('change', function() {
            const fileName = this.files[0] ? this.files[0].name : 'Belum ada file dipilih';
            document.getElementById('process-refund-file-name').textContent = fileName;
        });
    }

    const submitProcessRefundBtn = document.getElementById('submit-process-refund-btn');
    if (submitProcessRefundBtn) {
        submitProcessRefundBtn.addEventListener('click', function() {
            const form = document.getElementById('process-refund-form');
            const formData = new FormData(form);
            
            // Validate file
            const fileInput = document.getElementById('process-refund-file');
            if (!fileInput.files[0]) {
                alert('Silakan pilih file bukti refund terlebih dahulu');
                return;
            }
            
            // Check file size (5MB max)
            if (fileInput.files[0].size > 5 * 1024 * 1024) {
                alert('Ukuran file terlalu besar. Maksimal 5MB');
                return;
            }
            
            // Show loading
            this.classList.add('is-loading');
            this.disabled = true;
            
            // Submit form ke endpoint yang benar
            fetch('complete_refund_penyewa.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showToast('Refund penyewa berhasil diproses!', 'success');
                    closeModal();
                    location.reload(); // Refresh untuk update status
                } else {
                    throw new Error(data.message || 'Gagal memproses refund penyewa');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showToast('Error: ' + error.message, 'error');
            })
            .finally(() => {
                this.classList.remove('is-loading');
                this.disabled = false;
            });
        });
    }
});

function completeRefund(refundId) {
  if (confirm('Apakah Anda yakin ingin menandai refund ini sebagai selesai?')) {
    fetch('complete_refund.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
      },
      body: JSON.stringify({
        refund_id: refundId
      })
    })
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        showToast('Refund berhasil diselesaikan!', 'success');
        location.reload();
      } else {
        throw new Error(data.message || 'Gagal menyelesaikan refund');
      }
    })
    .catch(error => {
      console.error('Error:', error);
      showToast('Error: ' + error.message, 'error');
    });
  }
}

function showToast(message, type = 'info') {
  // Mapping type untuk kompatibilitas
  let toastType = type;
  if (type === 'error') {
    toastType = 'danger';
  } else if (type === 'success') {
    toastType = 'success';
  }
  
  showNotificationToast(message, toastType);
}

function showNotificationToast(message, type = 'info') {
  const toast = document.createElement('div');
  toast.className = `notification is-${type} is-light`;
  toast.style.cssText = `
    position: fixed;
    top: 20px;
    right: 20px;
    z-index: 9999;
    max-width: 400px;
    transform: translateX(100%);
    transition: transform 0.3s ease;
  `;
  
  toast.innerHTML = `
    <button class="delete" onclick="this.parentElement.remove()"></button>
    ${message}
  `;
  
  document.body.appendChild(toast);
  
  setTimeout(() => {
    toast.style.transform = 'translateX(0)';
  }, 100);
  
  setTimeout(() => {
    toast.style.transform = 'translateX(100%)';
    setTimeout(() => {
      if (toast.parentElement) {
        toast.remove();
      }
    }, 300);
  }, 3000);
}

// Refresh notifications periodically
setInterval(function() {
    refreshNotifications();
}, 30000); // 30 seconds

function refreshNotifications() {
    const timestamp = new Date().getTime();
    fetch(`refund.php?ajax=notifications&_=${timestamp}`, {
        method: 'GET',
        cache: 'no-cache'
    })
    .then(response => response.json())
    .then(data => {
        updateNotificationsContainer(data);
        updateNotificationBadge();
    })
    .catch(error => {
        console.error('Error refreshing notifications:', error);
    });
}

function updateNotificationsContainer(notifications) {
  const container = document.getElementById('notifications-container');
  if (!container) return;
  
  container.innerHTML = '';
  
  notifications.forEach(notif => {
    const item = document.createElement('a');
    item.href = '#';
    item.className = `notification-item ${notif.read ? 'is-read' : 'is-unread'}`;
    item.onclick = function(event) { handleNotificationItemClick(event, notif.id, notif.type); };
    
    item.innerHTML = `
      <div class="notification ${notif.class}" style="margin: 0; padding: 0; background: transparent; box-shadow: none; border: none;">
        <div style="display: flex; align-items: flex-start; gap: 12px;">
          <span class="icon" style="margin-top: 2px; font-size: 18px;">
            <i class="mdi ${notif.icon}"></i>
          </span>
          <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px; color: #2c3e50; line-height: 1.3;">
              ${notif.title}
            </div>
            <div style="font-size: 13px; color: #6c757d; margin-bottom: 6px; line-height: 1.4;">
              ${notif.message}
            </div>
            <div style="font-size: 11px; color: #999; font-style: italic;">
              ${notif.time}
            </div>
          </div>
          ${!notif.read ? '<div style="width: 10px; height: 10px; background-color: #3273dc; border-radius: 50%; margin-top: 6px; flex-shrink: 0;"></div>' : ''}
        </div>
      </div>
    `;
    
    container.appendChild(item);
  });
}

function handleNotificationItemClick(event, notifId, notifType) {
  event.preventDefault();
  event.stopPropagation();
  
  console.log('Notification clicked:', notifId, notifType);
  
  // Mark as read
  fetch(`refund.php?ajax=mark_read&id=${notifId}`)
    .then(response => response.json())
    .catch(error => console.error('Error marking notification as read:', error));
  
  setTimeout(() => {
    closeNotifications();
  }, 500);
}



function updateNotificationBadge() {
  const unreadItems = document.querySelectorAll('.notification-item.is-unread').length;
  const badge = document.getElementById('notification-badge');
  
  if (unreadItems > 0) {
    badge.textContent = unreadItems;
    badge.style.display = 'flex';
  } else {
    badge.style.display = 'none';
  }
}


function completeRefundPenyewa(refundId) {
    if (confirm('Apakah Anda yakin ingin menandai refund penyewa ini sebagai selesai?')) {
        fetch('complete_refund_penyewa.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                refund_id: refundId,
                action: 'mark_complete'
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message, 'success');
                setTimeout(() => {
                    window.location.reload();
                }, 1000);
            } else {
                showToast(data.message, 'error');
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showToast('Error: ' + error.message, 'error');
        });
    }
}
</script>

<!-- FOOTER SAMA DENGAN transaksi.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>
<?php $conn->close(); ?>