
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

// Query untuk refund - kosongkan untuk sementara sesuai permintaan
$sql = "SELECT r.id, r.id_transaksi, r.id_pesanan, r.id_produk, r.id_penyedia, r.bukti_refund_path, r.catatan_refund, r.tanggal_refund, r.status_refund,
        COALESCE(up_penyewa.name, t.nama_lengkap, 'N/A') AS nama_lengkap, t.email, t.nomor_hp, t.user_bank, t.user_account_number, t.payment_account, t.total_harga,
        COALESCE(up_penyewa.username, 'N/A') AS username_customer, 
        COALESCE(dt.username, 'N/A') AS username_penyedia, 
        COALESCE(dt.name, 'N/A') AS nama_penyedia,
        COALESCE(fk.judul_post, 'N/A') AS nama_produk,
        COALESCE(rr.reason, 'N/A') AS rejection_reason,
        p.status as pesanan_status, p.nama_penyewa, p.tanggal_mulai, p.tanggal_selesai
        FROM refunds r
        LEFT JOIN transaksi t ON r.id_transaksi = t.id_transaksi
        LEFT JOIN pesanan p ON r.id_pesanan = p.id_pesanan
        LEFT JOIN user_profiles up_penyewa ON t.id_user = up_penyewa.user_id
        LEFT JOIN user_profiles up_penyedia ON p.id_user = up_penyedia.user_id
        LEFT JOIN data_toko dt ON r.id_penyedia = dt.id_user
        LEFT JOIN form_katalog fk ON r.id_produk = fk.id
        LEFT JOIN rejection_reasons rr ON r.id_transaksi = rr.id_transaksi AND r.id_pesanan = rr.id_pesanan AND r.id_produk = rr.id_produk
        WHERE 1=1";

if (!empty($status_filter)) {
    if ($status_filter === 'processed') {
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

body {
  margin: 0;
  padding: 0;
  background-color: #f5f5f5;
}

#app {
  display: flex;
  min-height: 100vh;
}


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
  position: fixed;
  top: 0;
  left: 260px; /* Sesuaikan dengan lebar sidebar */
  right: 0;
  height: 60px;
  background-color: white;
  border-bottom: 1px solid #e2e8f0;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
  z-index: 90;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  padding: 0 1rem;
}

.main-content-wrapper {
  margin-left: 260px; /* Sesuaikan dengan lebar sidebar */
  margin-top: 60px; /* Sesuaikan dengan tinggi navbar */
  width: calc(100% - 260px); /* Kurangi lebar sidebar */
  min-height: calc(100vh - 60px);
  background-color: #f5f5f5;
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
  top: 10px !important;
  right: 10px !important;
  background: #ff3860 !important;
  color: white !important;
  border-radius: 50% !important;
  width: 20px !important;
  height: 20px !important;
  font-size: 11px !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  font-weight: bold !important;
  z-index: 2 !important;
  border: 2px solid white;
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
  padding: 1rem;
  width: 100%;
  box-sizing: border-box;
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
  height: auto; /* Ubah dari 1.5em ke auto */
  min-height: 1.5em; /* Tambahkan min-height */
  padding: 0.25em 0.75em; /* Tambahkan padding vertikal */
  line-height: 1.2; /* Atur line-height */
  display: inline-flex;
  align-items: center;
  justify-content: center;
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
.transaksi-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
  min-width: 100px; /* Increase karena ada lebih banyak kolom */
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
.col-total { width: 150px; text-align: center; }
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
  padding: 0 !important;
  border-bottom: 1px solid #f0f0f0;
  transition: all 0.2s ease;
  display: block !important;
  color: inherit !important;
  text-decoration: none !important;
  cursor: pointer;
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
  right: -120px !important;
  left: auto !important;
  width: 380px !important;
  max-height: 500px !important;
  overflow-y: auto;
  background: white;
  border-radius: 6px;
  box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12) !important;
  border: 1px solid #e1e5e9;
  z-index: 1000;
  display: none;
}

.card-header-title {
  flex-shrink: 0;
  white-space: nowrap;
}

.card-header-icon {
  flex-shrink: 0;
  display: flex;
  align-items: center;
  gap: 10px;
}

.card-header-title .select.is-small {
  max-width: 180px;
}

.card-header-title .field.has-addons {
  max-width: 300px;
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

.akun-info .tag {
    background-color: transparent !important;
    border: none !important;
    padding: 0 !important;
    height: auto !important;
}

.aside {
  position: fixed;
  top: 0;
  left: 0;
  width: 260px;
  height: 100vh;
  background-color: #2d3748;
  color: white;
  z-index: 100;
  overflow-y: auto;
}

.aside-tools {
  padding: 1rem;
  border-bottom: 1px solid #4a5568;
}

.admin-container {
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.menu {
  padding: 1rem 0;
}

.menu-label {
  padding: 0 1rem;
  color: #a0aec0;
  font-size: 0.875rem;
  font-weight: 600;
  margin-bottom: 0.5rem;
}

.menu-list {
  list-style: none;
}

.menu-list li {
  margin: 0;
}

.menu-list a {
  display: flex;
  align-items: center;
  padding: 0.75rem 1rem;
  color: #e2e8f0;
  text-decoration: none;
  transition: background-color 0.2s;
}

.menu-list a:hover,
.menu-list li.active a {
  background-color: #4a5568;
}

.menu-list .icon {
  margin-right: 0.75rem;
  width: 1.25rem;
}

.card.has-table {
  width: 100%;
  overflow: hidden;
}

.table-container {
  width: 100%;
  overflow-x: auto;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
}

.card-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-wrap: nowrap;
  min-width: 0; /* Penting untuk mencegah overflow */
}

#refund-proof-modal .modal-card {
  margin: 0 auto;
  max-height: 85vh; /* Lebih kecil dari sebelumnya */
  max-width: 90vw;  /* Lebih kecil dari full viewport */
  width: auto;
  overflow: hidden;
  position: relative;
  border-radius: 8px;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
}

#refund-proof-modal .modal-card-head {
  background: #f8f9fa;
  border-bottom: 1px solid #dee2e6;
  padding: 1rem 1.5rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
}

#refund-proof-modal .modal-card-title {
  font-size: 1.2rem;
  font-weight: 600;
  color: #2c3e50;
  margin: 0;
}

#refund-proof-modal .modal-card-body {
  padding: 1.5rem;
  display: flex;
  justify-content: center;
  align-items: center;
  background: #f8f9fa;
  max-height: 60vh; /* Batasi tinggi body modal */
  overflow: auto;
}

#refund-proof-image {
  max-width: 100%;
  max-height: 55vh; /* Lebih kecil dari container */
  width: auto;
  height: auto;
  object-fit: contain;
  border-radius: 6px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
  background: white;
  padding: 8px;
  border: 1px solid #e0e0e0;
}

/* Tombol tutup yang lebih jelas */
#refund-proof-modal .delete {
  position: absolute;
  top: 12px;
  right: 12px;
  background: #ff3860;
  border: none;
  border-radius: 50%;
  width: 32px;
  height: 32px;
  display: flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  z-index: 10;
  transition: all 0.2s ease;
}

#refund-proof-modal .delete:hover {
  background: #ff1f4b;
  transform: scale(1.1);
}

#refund-proof-modal .delete::before,
#refund-proof-modal .delete::after {
  content: '';
  position: absolute;
  width: 16px;
  height: 2px;
  background: white;
  border-radius: 1px;
}

#refund-proof-modal .delete::before {
  transform: rotate(45deg);
}

#refund-proof-modal .delete::after {
  transform: rotate(-45deg);
}

/* Tombol tambahan di footer untuk mobile */
#refund-proof-modal .modal-card-foot {
  background: #f8f9fa;
  border-top: 1px solid #dee2e6;
  padding: 1rem 1.5rem;
  display: flex;
  justify-content: flex-end;
  gap: 10px;
}

/* Responsive untuk mobile */
@media screen and (max-width: 768px) {
  #refund-proof-modal .modal-card {
    max-width: 95vw;
    max-height: 90vh;
    margin: 0 10px;
  }
  
  #refund-proof-modal .modal-card-body {
    padding: 1rem;
    max-height: 50vh;
  }
  
  #refund-proof-image {
    max-height: 45vh;
  }
}

@media screen and (max-width: 480px) {
  #refund-proof-modal .modal-card {
    max-width: 98vw;
    margin: 0 5px;
  }
  
  #refund-proof-modal .modal-card-head {
    padding: 0.75rem 1rem;
  }
  
  #refund-proof-modal .modal-card-body {
    padding: 0.75rem;
    max-height: 45vh;
  }
  
  #refund-proof-image {
    max-height: 40vh;
  }
}

/* Efek hover untuk tombol lihat bukti */
.view-payment:hover {
  transform: translateY(-1px);
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.15);
}

.notification-badge {
  position: absolute;
  top: -5px;
  right: -5px;
  background-color: #ef4444 !important;
  color: white !important;
  border-radius: 50% !important;
  width: 20px !important;
  height: 20px !important;
  font-size: 11px !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
  font-weight: bold !important;
  z-index: 2 !important;
  border: 2px solid white;
}

.notification-header {
  padding: 12px 20px !important;
  border-bottom: 1px solid #e9ecef !important;
  background-color: #f8f9fa !important;
  font-weight: 600;
  color: #374151;
  border-radius: 6px 6px 0 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
}
</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR SAMA DENGAN transaksi.php -->
<aside class="aside is-placed-left is-expanded">
  <div class="aside-tools">
    <div class="admin-container">
      <b>Admin Panel</b>
      <a title="Log out" class="navbar-item desktop-icon-only">
        <span class="icon">🚪</span>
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
      <li class="active">
        <a href="refund.php">
          <span class="icon">💸</span>
          <span class="menu-item-label">Refund</span>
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
      <li>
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
<nav class="navbar">
  <div class="navbar-end">
    <!-- Notifikasi -->
    <div class="navbar-item" id="notification-dropdown">
      <a href="#" onclick="toggleNotifications(event)">
        <span class="icon" style="position: relative;">
          🔔
          <span class="notification-badge" id="notification-badge" style="<?php echo $unreadCount > 0 ? 'display: flex;' : 'display: none;'; ?>"><?php echo $unreadCount; ?></span>
        </span>
      </a>
      <div id="notification-menu" style="display: none;">
        <div class="notification-header">
          Notifikasi Baru
          <button class="button is-small is-text" onclick="markAllAsRead(event)" style="float: right; font-size: 0.8rem; color: #485fc7;">
            Tandai semua dibaca
          </button>
        </div>
        
        <div id="notifications-container">
          <?php foreach($notifications as $notif): ?>
          <a class="notification-item <?php echo $notif['read'] ? 'is-read' : 'is-unread'; ?>" 
            href="#"
            data-id="<?php echo $notif['id']; ?>" 
            data-type="<?php echo $notif['type']; ?>"
            onclick="handleNotificationItemClick(event, '<?php echo $notif['id']; ?>', '<?php echo $notif['type']; ?>')">
            <div style="display: flex; align-items: flex-start; gap: 12px; padding: 12px 20px;">
              <span style="margin-top: 2px; font-size: 18px;">
                <?php 
                $iconMap = [
                  'user' => '👤',
                  'transaction' => '💳', 
                  'laporan' => '📋',
                  'refund' => '💸',
                  'pencairan' => '💰',
                  'info' => 'ℹ️'
                ];
                echo $iconMap[$notif['type']] ?? 'ℹ️';
                ?>
              </span>
              <div style="flex: 1; min-width: 0;">
                <div style="font-weight: 600; font-size: 14px; margin-bottom: 4px; color: #2c3e50; line-height: 1.3;">
                  <?php echo htmlspecialchars($notif['title']); ?>
                </div>
                <div style="font-size: 13px; color: #6c757d; margin-bottom: 6px; line-height: 1.4;">
                  <?php echo htmlspecialchars($notif['message']); ?>
                </div>
                <div style="font-size: 11px; color: #999; font-style: italic;">
                  <?php echo htmlspecialchars($notif['time']); ?>
                </div>
              </div>
              <?php if (!$notif['read']): ?>
              <div style="width: 10px; height: 10px; background-color: #3273dc; border-radius: 50%; margin-top: 6px; flex-shrink: 0;"></div>
              <?php endif; ?>
            </div>
          </a>
          <?php endforeach; ?>
        </div>
        
        <div style="padding: 15px 20px; text-align: center; background-color: #fafafa; border-radius: 0 0 6px 6px; border-top: 1px solid #e9ecef;">
          <strong><a href="notifications.php" style="color: #485fc7; font-size: 14px;">Lihat semua notifikasi</a></strong>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- KONTEN UTAMA REFUND -->
<div class="main-content-wrapper">
  <section class="section main-section">
    <?php if (!empty($alertMessage)): ?>
    <div class="notification <?= $alertType === 'success' ? 'is-success' : 'is-danger' ?>" id="alert-message">
      <button class="delete" onclick="closeAlert()"></button>
      <?= $alertMessage ?>
    </div>
    <?php endif; ?>

    <div class="notification blue" style="margin-top: 0;">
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

    <div class="card has-table" style="margin-top: 10px;">
      <header class="card-header">
        <p class="card-header-title">
          <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
          Daftar Refund
        </p>

        <!-- Status Filter TEPAT di sebelah judul -->
        <div class="card-header-icon" style="display: flex; align-items: center; gap: 10px; margin-right: auto;">
          <div class="select is-small">
            <select id="status-filter" onchange="filterByStatus()">
              <option value="">📋 Semua Status</option>
              <option value="processed" <?php echo $status_filter === 'processed' ? 'selected' : ''; ?>>⏳ Proses</option>
              <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>✅ Selesai</option>
            </select>
          </div>
        </div>

        <!-- Search Field di pojok kanan -->
        <div class="card-header-icon">
          <div class="field has-addons" style="display: flex; align-items: center;">
            <div class="control">
              <button class="button is-small is-primary" onclick="performSearch()" style="border-top-right-radius: 0; border-bottom-right-radius: 0; display: flex; align-items: center;">
                <span class="icon"><i class="mdi mdi-magnify"></i></span>
              </button>
            </div>
            <div class="control">
              <input class="input is-small" type="text" id="search-input" 
                    placeholder="Cari transaksi, customer, produk..." 
                    value="<?= htmlspecialchars($search); ?>" style="border-top-left-radius: 0; border-bottom-left-radius: 0;">
            </div>
          </div>
        </div>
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
                <th>Alasan Penolakan</th>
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
                              <span style="color: #485fc7; font-weight: 500;">@<?= htmlspecialchars($row['username_customer'] ?? 'N/A'); ?></span>
                          </div>
                      </td>
                      <td class="col-telepon"><?= htmlspecialchars($row['nomor_hp'] ?? 'N/A'); ?></td>
                      <td class="col-akun-penyedia">
                          <div class="akun-info">
                              <span class="username"><?= htmlspecialchars($row['nama_penyedia']); ?></span>
                              <span style="color: #485fc7; font-weight: 500;">@<?= htmlspecialchars($row['username_penyedia']); ?></span>
                          </div>
                      </td>
                      <td><?= htmlspecialchars($row['nama_produk']); ?></td>
                      <td class="col-bank-cust"><?= htmlspecialchars($row['user_bank'] ?? 'N/A'); ?></td>
                      <td class="col-no-rek"><?= htmlspecialchars($row['user_account_number'] ?? 'N/A'); ?></td>
                      <td class="col-bank-tujuan"><?= htmlspecialchars($row['payment_account'] ?? 'N/A'); ?></td>
                      <td class="col-total">Rp <?= number_format($row['total_harga'] ?? 0, 0, ',', '.'); ?></td>
                      <td>
                          <?php if ($row['rejection_reason'] !== 'N/A'): ?>
                              <button class="button is-small is-danger is-light" 
                                      onclick="viewRejectionReason('<?= htmlspecialchars($row['rejection_reason'], ENT_QUOTES); ?>', '<?= htmlspecialchars($row['id_transaksi']); ?>')">
                                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                                  <span>Lihat Alasan</span>
                              </button>
                          <?php else: ?>
                              <span class="tag is-grey is-light">Tidak ada</span>
                          <?php endif; ?>
                      </td>
                      <td class="col-status">
                          <?php if ($row['status_refund'] === 'processed'): ?>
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
                              
                              <?php if ($row['status_refund'] === 'processed'): ?>
                                  <button class="button is-small is-success" 
                                          onclick="processRefund(<?= $row['id'] ?>, '<?= htmlspecialchars($row['id_transaksi']) ?>')">
                                      <span class="icon"><i class="mdi mdi-check"></i></span>
                                      <span>Proses</span>
                                  </button>
                              <?php else: ?>
                                  <span class="tag is-success is-light">
                                      <i class="mdi mdi-check-circle"></i> Sudah Diproses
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
                          Tidak ada data refund yang ditemukan
                      </td>
                  </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>

<!-- Modal untuk view bukti refund - sama seperti di transaksi.php -->
<!-- Modal untuk view bukti refund -->
<div id="refund-proof-modal" class="modal">
  <div class="modal-background" onclick="closeModal()"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-receipt"></i></span>
        Bukti Refund
      </p>
      <button class="delete" aria-label="close" onclick="closeModal()"></button>
    </header>
    <section class="modal-card-body">
      <img id="refund-proof-image" src="" alt="Bukti Refund">
    </section>
    <footer class="modal-card-foot">
      <button type="button" class="button is-primary" onclick="closeModal()">
        <span class="icon"><i class="mdi mdi-close"></i></span>
        <span>Tutup</span>
      </button>
    </footer>
  </div>
</div>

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
                <input class="file-input" type="file" name="bukti_refund" id="process-refund-file" 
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
                     name="catatan_refund" 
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

  // Toggle visibility berdasarkan state saat ini
  if (menu.style.display === 'block') {
    // Jika sedang terbuka, tutup
    menu.style.display = 'none';
    dropdown.classList.remove('is-active');
    notificationDropdownVisible = false;
  } else {
    // Jika tertutup, buka
    menu.style.display = 'block';
    dropdown.classList.add('is-active');
    notificationDropdownVisible = true;

    // Reset badge ke 0 saat dropdown DIBUKA
    if (badge) {
      badge.style.display = 'none';
      badge.textContent = '0';
    }
    
    // Simpan snapshot detail_counts terakhir ke localStorage saat dropdown DIBUKA
    fetch('refund.php?ajax=notifications')
      .then(response => response.json())
      .then(data => {
        if (data.detail_counts) {
          localStorage.setItem('notifSnapshot', JSON.stringify(data.detail_counts));
        }
      })
      .catch(error => console.error('Error saving notification snapshot:', error));
  }
}

function handleNotificationItemClick(event, notifId, notifType) {
  event.preventDefault();
  event.stopPropagation();
  
  console.log('Notification clicked:', notifId, notifType);
  
  // Mark sebagai read di client side langsung
  const notifElement = event.currentTarget;
  notifElement.classList.remove('is-unread');
  notifElement.classList.add('is-read');
  
  // Hapus dot unread
  const unreadDot = notifElement.querySelector('div[style*="background-color: #3273dc"]');
  if (unreadDot) {
    unreadDot.remove();
  }
  
  // Mark sebagai read di server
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
  menu.style.display = 'none'; // Pastikan disembunyikan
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
  fetch('dashboard.php?ajax=notifications')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const detail = data.detail_counts || {};
        const badge = document.getElementById('notification-badge');
        
        const allNotifKeys = ['akun', 'transaksi', 'laporan', 'refund', 'pencairan'];
        let lastSnapshot = localStorage.getItem('notifSnapshot');
        
        // Buat default snapshot yang lengkap
        const defaultSnapshot = {};
        allNotifKeys.forEach(key => defaultSnapshot[key] = 0);
        
        lastSnapshot = lastSnapshot ? JSON.parse(lastSnapshot) : defaultSnapshot;
        
        // Pastikan semua key ada di detail
        allNotifKeys.forEach(key => {
          if (typeof detail[key] === 'undefined') detail[key] = 0;
        });
        
        let newCount = 0;
        
        // Hitung notifikasi yang benar-benar baru sejak snapshot terakhir
        allNotifKeys.forEach(key => {
          // Hanya hitung jika data saat ini lebih besar dari snapshot terakhir
          if (detail[key] > lastSnapshot[key]) {
            newCount += (detail[key] - lastSnapshot[key]);
          }
        });

        if (!notificationDropdownVisible) {
          if (newCount > 0) {
            badge.style.display = 'flex';
            badge.textContent = newCount;
          } else {
            badge.style.display = 'none';
            badge.textContent = '0';
          }
        } else {
          badge.style.display = 'none';
          badge.textContent = '0';
        }
        if (notificationDropdownVisible) {
          updateNotificationsContainer(data.notifications);
        }
      }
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
    // PERBAIKAN: Tentukan status read berdasarkan server + client side tracking
    const isReadOnClientSide = clientSideReadNotifications.includes(notif.id);
    const finalReadStatus = notif.read || isReadOnClientSide;
    
    const item = document.createElement('a');
    item.className = `navbar-item notification-item ${finalReadStatus ? 'is-read' : 'is-unread'}`;
    item.href = '#';
    item.setAttribute('data-id', notif.id);
    item.setAttribute('data-type', notif.type);
    item.setAttribute('onclick', `handleNotificationItemClick(event, '${notif.id}', '${notif.type}')`);
    
    item.innerHTML = `
      <div class="notification ${notif.class} is-light" style="margin: 0; padding: 10px; border-radius: 4px;">
        <div style="display: flex; align-items: flex-start; gap: 10px;">
          <span class="icon" style="margin-top: 2px;">
            <i class="${notif.icon}"></i>
          </span>
          <div style="flex: 1; min-width: 0;">
            <div style="font-weight: 600; font-size: 0.875rem; margin-bottom: 2px;">
              ${notif.title}
            </div>
            <div style="font-size: 0.75rem; color: #666; margin-bottom: 4px; line-height: 1.3;">
              ${notif.message}
            </div>
            <div style="font-size: 0.7rem; color: #999;">
              ${notif.time}
            </div>
          </div>
          ${!finalReadStatus ? '<div style="width: 8px; height: 8px; background-color: #3273dc; border-radius: 50%; margin-top: 4px;"></div>' : ''}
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
  
  let url = 'refund.php?';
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

function processRefund(refundId, transactionId) {
  document.getElementById('process-refund-transaction-id').textContent = transactionId;
  document.getElementById('process-refund-id').value = refundId;
  document.getElementById('process-refund-id-transaksi').value = transactionId;
  
  // Reset form
  document.getElementById('process-refund-form').reset();
  document.getElementById('process-refund-file-name').textContent = 'Belum ada file dipilih';
  
  // Show modal
  document.getElementById('process-refund-modal').classList.add('is-active');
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
      
      // Submit form
      fetch('proses_refund_item.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showToast('Refund berhasil diproses!', 'success');
          closeModal();
          location.reload(); // Refresh untuk update status
        } else {
          throw new Error(data.message || 'Gagal memproses refund');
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
  
  const alert = document.getElementById('alert-message');
  if (alert) {
    setTimeout(() => {
      alert.remove();
    }, 5000);
  }
  
  // Close notifications when clicking outside
  document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notification-dropdown');
    if (dropdown && !dropdown.contains(event.target) && notificationDropdownVisible) {
      closeNotifications();
    }
  });

  document.getElementById('search-input').addEventListener('keypress', function(e) {
  if (e.key === 'Enter') {
    performSearch();
  }
});

  // ESC key untuk menutup modal dan notifications
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
      closeNotifications();
    }
  });
  
  // Enter key untuk search
  document.getElementById('search-input').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
      performSearch();
    }
  });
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
  
  // Mark sebagai read di client side langsung
  const notifElement = event.currentTarget;
  notifElement.classList.remove('is-unread');
  notifElement.classList.add('is-read');
  
  // Hapus dot unread
  const unreadDot = notifElement.querySelector('div[style*="background-color: #3273dc"]');
  if (unreadDot) {
    unreadDot.remove();
  }
  
  // Mark sebagai read di server
  markNotificationAsRead(notifId);
  handleNotificationClick(notifType, notifId);
  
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

</script>

<!-- FOOTER SAMA DENGAN transaksi.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>
<?php $conn->close(); ?>