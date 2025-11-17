<?php


// File: payment.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';

// Koneksi ke database (sama dengan peminjaman.php)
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
    
    // Ambil data pengguna baru yang belum diverifikasi berdasarkan status dan is_verified
    $sql = "SELECT id, nama, email, status, is_verified FROM akun_toko 
            WHERE status = 'Menunggu Konfirmasi Admin' 
            ORDER BY id DESC 
            LIMIT 10";
    $result = $conn->query($sql);
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $notifications[] = [
                'id' => 'user_' . $row['id'],
                'type' => 'user',
                'title' => 'Pengguna Baru Menunggu Verifikasi',
                'message' => $row['nama'] . ' (' . $row['email'] . ') menunggu konfirmasi admin',
                'time' => 'Baru saja',
                'read' => false,
                'icon' => 'mdi-account-plus',
                'color' => 'is-info'
            ];
        }
    }

    // PERBAIKAN: Ambil SEMUA data transaksi pending, bukan hanya LIMIT 10
    $sql_transaksi = "SELECT t.id_transaksi, t.nama_lengkap, t.email, t.total_harga, t.tanggal_transaksi,
                             CASE 
                                 WHEN u.username IS NOT NULL THEN u.username
                                 ELSE 'Guest User'
                             END AS username 
                      FROM transaksi t
                      LEFT JOIN akun_toko u ON t.id_user = u.id
                      WHERE t.status_validasi = 'pending' 
                      ORDER BY t.tanggal_transaksi DESC";  // HAPUS LIMIT 10
    $result_transaksi = $conn->query($sql_transaksi);
    
    if ($result_transaksi && $result_transaksi->num_rows > 0) {
        while ($row = $result_transaksi->fetch_assoc()) {
            $displayName = !empty($row['nama_lengkap']) ? $row['nama_lengkap'] : $row['username'];
            
            $notifications[] = [
                'id' => 'trans_' . $row['id_transaksi'],
                'type' => 'transaction',
                'title' => 'Transaksi Menunggu Validasi',
                'message' => $displayName . ' - Rp ' . number_format($row['total_harga'], 0, ',', '.'),
                'time' => date('d M Y H:i', strtotime($row['tanggal_transaksi'])),
                'read' => false,
                'icon' => 'mdi-cash-multiple',
                'color' => 'is-warning',
                'email' => $row['email'],
                'total_harga' => $row['total_harga'],
                'id_transaksi' => $row['id_transaksi']
            ];
        }
    }

     // Jika tidak ada notifikasi sama sekali
    if (empty($notifications)) {
        $notifications[] = [
            'id' => 'no_notification',
            'type' => 'info',
            'title' => 'Tidak ada notifikasi baru',
            'message' => 'Semua aktivitas sudah ditangani',
            'time' => 'Sekarang',
            'read' => true,
            'icon' => 'mdi-check-circle',
            'color' => 'is-success'
        ];
        
        // Tambahkan notifikasi template lainnya hanya jika tidak ada aktivitas baru
        $templateNotifications = [
            [
                'id' => 'payment_reminder',
                'type' => 'payment',
                'title' => 'Pengingat Pembayaran',
                'message' => 'Ada beberapa pembayaran yang perlu diverifikasi',
                'time' => '2 jam lalu',
                'read' => true,
                'icon' => 'mdi-credit-card',
                'color' => 'is-info'
            ],
            [
                'id' => 'rental_reminder',
                'type' => 'rental',
                'title' => 'Pengingat Pengembalian',
                'message' => 'Kostum akan dikembalikan hari ini',
                'time' => '5 jam lalu',
                'read' => true,
                'icon' => 'mdi-calendar-clock',
                'color' => 'is-warning'
            ]
        ];
        
        $notifications = array_merge($notifications, $templateNotifications);
    }

    // Urutkan notifikasi berdasarkan tipe dan waktu (transaksi terbaru dulu, lalu user baru)
    usort($notifications, function($a, $b) {
        // Prioritas: transaction > user > lainnya
        $typePriority = ['transaction' => 1, 'user' => 2, 'info' => 3, 'payment' => 3, 'rental' => 3];
        
        $aPriority = $typePriority[$a['type']] ?? 4;
        $bPriority = $typePriority[$b['type']] ?? 4;
        
        if ($aPriority === $bPriority) {
            // Jika prioritas sama, urutkan berdasarkan waktu
            // Untuk yang memiliki timestamp, gunakan timestamp
            // Untuk yang tidak, gunakan urutan default
            return 0;
        }
        
        return $aPriority - $bPriority;
    });

    return $notifications;
}

if (isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    
    if ($_GET['ajax'] === 'notifications') {
        $notifications = getNotifications($conn);
        echo json_encode([
            'success' => true,
            'notifications' => $notifications,
            'unread_count' => count(array_filter($notifications, function($n) { return !$n['read']; }))
        ]);
        exit;
    }
    
    if ($_GET['ajax'] === 'mark_read' && isset($_GET['id'])) {
        // Dalam implementasi nyata, ini akan update database
        // Untuk sekarang, hanya return success
        echo json_encode(['success' => true, 'message' => 'Notifikasi ditandai sudah dibaca']);
        exit;
    }
    
    if ($_GET['ajax'] === 'mark_all_read') {
        // Dalam implementasi nyata, ini akan update semua notifikasi di database
        echo json_encode(['success' => true, 'message' => 'Semua notifikasi ditandai sudah dibaca']);
        exit;
    }
}

$notifications = getNotifications($conn);
// PERBAIKAN: Hitung unread count yang benar - hanya yang read = false
$unreadCount = count(array_filter($notifications, function($n) { 
    return !$n['read']; 
}));

// Ambil parameter search
$search = isset($_GET['search']) ? $_GET['search'] : '';

// Query untuk mengambil data payment - ini akan disesuaikan nanti berdasarkan kebutuhan Anda
$sql = "SELECT 
           'payment_sample' as id_payment,
           'sample_data' as payment_info,
           'pending' as status_payment
        FROM dual
        WHERE 1=1";

if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND ('sample_data' LIKE '%$searchTerm%')";
}

$sql .= " ORDER BY 'payment_sample' DESC";

$result = $conn->query($sql);

if ($result === false) {
    die("Error executing query: " . $conn->error . "<br>Full query: " . $sql);
}
?>
<!DOCTYPE html>
<html lang="en" class="">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Payment</title>
  <link rel="stylesheet" href="css/main.css?v=1628755089081">

<!-- CSS sama seperti peminjaman.php -->
<style>
/* Styling tabel */
table {
  width: 100%;
  border-collapse: collapse;
}
th, td {
  text-align: left;
  padding: 12px;
}
th {
  background-color: #f4f4f4;
}
tr:nth-child(even) {
  background-color: #f9f9f9;
}

table.payment-table {
  width: 100%;
  border-collapse: collapse;
}
table.payment-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
}
table.payment-table tr:nth-child(even) {
  background-color: #f8fff8;
}
table.payment-table tr:hover {
  background-color: #f0fdf0;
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

/* Modal Base Styling */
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

.tag.is-success {
  background-color: #48c78e;
  color: white;
}

.tag.is-warning {
  background-color: #ffe08a;
  color: rgba(0, 0, 0, 0.7);
}

.tag.is-danger {
  background-color: #f14668;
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

/* Dropdown Menu Styling */
.dropdown {
    position: relative;
    display: inline-block;
}

.dropdown-toggle {
    background-color: transparent;
    border: none;
    cursor: pointer;
    font-size: 1rem;
    color: inherit;
    display: flex;
    align-items: center;
    gap: 5px;
}

.dropdown-menu {
    display: none;
    position: absolute;
    background-color: white;
    min-width: 160px;
    box-shadow: 0px 8px 16px 0px rgba(0,0,0,0.2);
    z-index: 1;
    border-radius: 4px;
    padding: 0.5rem 0;
}

.dropdown-menu a {
    color: #4a4a4a;
    padding: 8px 16px;
    text-decoration: none;
    display: block;
    transition: background-color 0.3s;
}

.dropdown-menu a:hover {
    background-color: #f5f5f5;
}

.dropdown:hover .dropdown-menu {
    display: block;
}

.card-header-title {
    display: flex;
    align-items: center;
    gap: 8px;
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 20px;
}

.card-header-title {
    margin: 0;
    padding: 0;
}

.dropdown-toggle:hover {
    color: #485fc7;
}

/* Search Bar Styling */
.card-header-search {
    margin-left: auto;
    padding-right: 20px;
}

.search-form {
    display: flex;
    align-items: center;
}

.control.has-icons-left .input {
    padding-left: 2.5em;
    border-radius: 4px;
    border: 1px solid #dbdbdb;
    height: 2.5em;
    font-size: 1rem;
}

.control.has-icons-left .icon.is-left {
    left: 0.5em;
    color: #7a7a7a;
}

.table-container {
  overflow-x: auto;
  max-width: 100%;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
}

.payment-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
  min-width: 1000px;
}

.payment-table th,
.payment-table td {
  padding: 8px 6px;
  border: 1px solid #e0e0e0;
  text-align: left;
  vertical-align: top;
  word-wrap: break-word;
}

.payment-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
  font-weight: 600;
  position: sticky;
  top: 0;
  z-index: 10;
}

/* Compact styling for better space usage */
.akun-info {
  font-size: 0.8rem;
}

.button.is-small {
  font-size: 0.7rem;
  padding: 4px 8px;
}

.admin-container {
  display: flex;
  align-items: center;
  gap: 25px;
}

.navbar-item.desktop-icon-only {
  display: flex;
  align-items: right;
  text-decoration: none;
  color: inherit;
}

.navbar-item.desktop-icon-only .icon {
  font-size: 1.2rem;
}

.actions-cell {
  text-align: center;
  vertical-align: middle;
}

.actions-cell .buttons {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 10px;
}

.notification-item {
  padding: 8px 15px !important;
  border-bottom: 1px solid #f0f0f0;
  transition: background-color 0.2s;
}

.notification-item:hover {
  background-color: #f8f9fa !important;
}

.notification-item.is-unread {
  background-color: #f0f8ff;
}

.notification-item.is-read {
  opacity: 0.8;
}

.notification-item .notification {
  box-shadow: none !important;
  border: none !important;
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
  font-weight: bold;
  z-index: 1;
}

#notification-dropdown .navbar-dropdown {
  border-top: 2px solid #485fc7;
  box-shadow: 0 8px 16px rgba(10, 10, 10, 0.1);
}

.notification-loading {
  text-align: center;
  padding: 20px;
  color: #666;
}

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

.notification-item .notification {
  box-shadow: none !important;
  border: none !important;
  margin: 0 !important;
  padding: 0 !important;
  background: transparent !important;
}

.notification-item .notification > div {
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.notification-item .notification .icon {
  margin-top: 2px;
  font-size: 18px;
}

.notification-item .notification div[style*="flex: 1"] {
  flex: 1;
  min-width: 0;
}

.notification-item .notification div[style*="font-weight: 600"] {
  font-weight: 600 !important;
  font-size: 14px !important;
  margin-bottom: 4px !important;
  color: #2c3e50 !important;
  line-height: 1.3;
}

.notification-item .notification div[style*="font-size: 0.75rem"] {
  font-size: 13px !important;
  color: #6c757d !important;
  margin-bottom: 6px !important;
  line-height: 1.4;
}

.notification-item .notification div[style*="font-size: 0.7rem"] {
  font-size: 11px !important;
  color: #999 !important;
  font-style: italic;
}

.notification-item div[style*="background-color: #3273dc"] {
  width: 10px !important;
  height: 10px !important;
  background-color: #3273dc !important;
  border-radius: 50% !important;
  margin-top: 6px !important;
  flex-shrink: 0;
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

/* Link "Lihat semua notifikasi" */
#notification-menu .navbar-item:last-child {
  padding: 15px 20px !important;
  text-align: center !important;
  background-color: #fafafa !important;
  border-radius: 0 0 6px 6px !important;
  border-top: 1px solid #e9ecef !important;
}

#notification-menu .navbar-item:last-child strong {
  color: #485fc7 !important;
  font-size: 14px !important;
}

#notification-menu .navbar-item:last-child:hover {
  background-color: #e9ecef !important;
}

#notification-menu .navbar-divider {
  margin: 0 !important;
  background-color: #e9ecef !important;
}

/* Scrollbar styling */
#notifications-container::-webkit-scrollbar {
  width: 6px;
}

#notifications-container::-webkit-scrollbar-track {
  background: #f1f1f1;
  border-radius: 3px;
}

#notifications-container::-webkit-scrollbar-thumb {
  background: #c1c1c1;
  border-radius: 3px;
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

#notification-menu .navbar-item:first-child {
  background-color: #f8f9fa !important;
  border-bottom: 1px solid #e9ecef !important;
  padding: 12px 20px !important;
  border-radius: 6px 6px 0 0;
}

/* Container untuk daftar notifikasi */
#notifications-container {
  max-height: 350px;
  overflow-y: auto;
  padding: 0;
}

.notification-loading {
  text-align: center;
  padding: 20px;
  color: #666;
}

/* Scrollbar styling */
.table-container::-webkit-scrollbar {
  height: 8px;
}

.table-container::-webkit-scrollbar-track {
  background: #f1f1f1;
  border-radius: 4px;
}

.table-container::-webkit-scrollbar-thumb {
  background: #c1c1c1;
  border-radius: 4px;
}

.table-container::-webkit-scrollbar-thumb:hover {
  background: #a8a8a8;
}
</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR -->
<aside class="aside is-placed-left is-expanded">
  <div class="aside-tools">
    <div class="aside-tools-label">
      <span><b>KOSTUM</b> Admin</span>
    </div>
  </div>
  
  <div class="menu is-menu-main">
    <p class="menu-label">Menu Utama</p>
    <ul class="menu-list">
      <li><a href="index_admin.php">
        <span class="icon"><i class="mdi mdi-desktop-mac"></i></span>
        <span class="menu-item-label">Dashboard</span>
      </a></li>
      <li><a href="peminjaman.php">
        <span class="icon"><i class="mdi mdi-calendar-clock"></i></span>
        <span class="menu-item-label">Data Peminjaman</span>
      </a></li>
      <li class="is-active"><a href="payment.php">
        <span class="icon"><i class="mdi mdi-credit-card"></i></span>
        <span class="menu-item-label">Payment</span>
      </a></li>
      <li><a href="laporan.php">
        <span class="icon"><i class="mdi mdi-chart-line"></i></span>
        <span class="menu-item-label">Laporan</span>
      </a></li>
      <li><a href="refund.php">
        <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
        <span class="menu-item-label">Refund</span>
      </a></li>
    </ul>

    <p class="menu-label">Pengaturan</p>
    <ul class="menu-list">
      <li><a href="profile_ADMIN_FULL.php">
        <span class="icon"><i class="mdi mdi-account-circle"></i></span>
        <span class="menu-item-label">Profile</span>
      </a></li>
      <li><a href="pemberitahuan.php">
        <span class="icon"><i class="mdi mdi-bell"></i></span>
        <span class="menu-item-label">Pemberitahuan</span>
      </a></li>
      <li><a href="login.php">
        <span class="icon"><i class="mdi mdi-logout"></i></span>
        <span class="menu-item-label">Logout</span>
      </a></li>
    </ul>
  </div>
</aside>

<!-- Navbar sama seperti peminjaman.php -->
<nav class="navbar is-fixed-top is-hidden-mobile">
  <div class="navbar-brand">
    <a class="navbar-item" href="index_admin.php">
      <span class="icon"><i class="mdi mdi-account-circle"></i></span>
      <span>Admin Panel</span>
    </a>
  </div>
  
  <div class="navbar-menu">
    <div class="navbar-end">
      <div class="navbar-item has-dropdown is-hoverable" id="notification-dropdown">
        <a class="navbar-link" href="#" onclick="toggleNotifications(event)">
          <span class="icon" style="position: relative;">
            <i class="mdi mdi-bell"></i>
            <span id="notification-badge" class="badge" style="display: <?php echo $unreadCount > 0 ? 'flex' : 'none'; ?>;">
              <?php echo $unreadCount; ?>
            </span>
          </span>
        </a>
        
        <div id="notification-menu" class="navbar-dropdown" style="display: none; position: absolute; top: 100%; right: -120px; width: 380px; max-height: 500px; overflow-y: auto; background: white; border-radius: 6px; box-shadow: 0 8px 32px rgba(0, 0, 0, 0.12); border: 1px solid #e1e5e9; z-index: 1000;">
          <div class="navbar-item" style="background-color: #f8f9fa; border-bottom: 1px solid #e9ecef; padding: 12px 20px; border-radius: 6px 6px 0 0;">
            <div style="display: flex; justify-content: space-between; align-items: center;">
              <strong style="color: #2c3e50;">Notifikasi</strong>
              <a href="#" onclick="markAllAsRead(event)" style="color: #485fc7; font-size: 0.8rem; text-decoration: none;">Tandai semua dibaca</a>
            </div>
          </div>
          
          <div id="notifications-container" style="max-height: 350px; overflow-y: auto; padding: 0;">
            <div class="notification-loading">
              <i class="mdi mdi-loading mdi-spin"></i> Memuat notifikasi...
            </div>
          </div>
          
          <hr class="navbar-divider" style="margin: 0; background-color: #e9ecef;">
          <div class="navbar-item" style="padding: 15px 20px; text-align: center; background-color: #fafafa; border-radius: 0 0 6px 6px; border-top: 1px solid #e9ecef;">
            <strong style="color: #485fc7; font-size: 14px;">Lihat semua notifikasi</strong>
          </div>
        </div>
      </div>

      <div class="navbar-item has-dropdown is-hoverable">
        <div class="admin-container">
          <span>Admin</span>
          <a class="navbar-item desktop-icon-only" href="login.php">
            <span class="icon"><i class="mdi mdi-logout"></i></span>
          </a>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- KONTEN UTAMA PAYMENT -->
<section class="section main-section">
  <div class="notification blue" style="margin-top: -70px;">
    <div class="level">
      <div class="level-left">
        <div class="level-item">
          <div>
            <p class="title">Data Payment</p>
            <p class="subtitle">Kelola data pembayaran kostum</p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="card has-table">
    <header class="card-header" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 20px;">
      <div class="card-header-title" style="margin: 0; padding: 0; display: flex; align-items: center; gap: 8px;">
        <span class="icon"><i class="mdi mdi-credit-card"></i></span>
        <span>Data Payment</span>
        
        <div class="dropdown" style="margin-left: 15px;">
          <button class="dropdown-toggle" onclick="this.parentElement.querySelector('.dropdown-menu').style.display = this.parentElement.querySelector('.dropdown-menu').style.display === 'block' ? 'none' : 'block'">
            <span class="icon"><i class="mdi mdi-cog"></i></span>
            <span>Options</span>
            <span class="icon"><i class="mdi mdi-chevron-down"></i></span>
          </button>
          <div class="dropdown-menu">
            <a href="#" onclick="refreshPage()">Refresh Data</a>
            <a href="#" onclick="exportData()">Export Data</a>
            <a href="#" onclick="printData()">Print</a>
          </div>
        </div>
      </div>
      
      <div class="card-header-search" style="margin-left: auto; padding-right: 20px;">
        <form method="GET" action="payment.php" class="search-form" style="display: flex; align-items: center;">
          <div class="control has-icons-left">
            <input class="input" type="text" name="search" placeholder="Cari payment..." value="<?php echo htmlspecialchars($search); ?>" style="padding-left: 2.5em; border-radius: 4px; border: 1px solid #dbdbdb; height: 2.5em; font-size: 1rem;">
            <span class="icon is-left" style="left: 0.5em; color: #7a7a7a;">
              <i class="mdi mdi-magnify"></i>
            </span>
          </div>
        </form>
      </div>
    </header>

    <div class="card-content">
      <div class="table-container" style="overflow-x: auto; max-width: 100%; border: 1px solid #dbdbdb; border-radius: 6px;">
        <table class="payment-table" style="width: 100%; border-collapse: collapse; font-size: 0.875rem; min-width: 1000px;">
          <thead>
            <tr>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0; text-align: center;">No</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">ID Payment</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">Nama Customer</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">Tanggal Payment</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">Total Amount</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">Payment Method</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0;">Status</th>
              <th style="background-color: #e8f5e8; color: #2e7d2e; font-weight: 600; padding: 8px 6px; border: 1px solid #e0e0e0; text-align: center;">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php
            // Data sementara untuk tampilan tabel - nanti akan diisi dengan data sebenarnya
            $sampleData = [
                [
                    'id_payment' => 'PAY001',
                    'nama_customer' => 'John Doe',
                    'tanggal_payment' => '2025-08-24',
                    'total_amount' => 150000,
                    'payment_method' => 'Transfer Bank',
                    'status' => 'pending'
                ],
                [
                    'id_payment' => 'PAY002',
                    'nama_customer' => 'Jane Smith',
                    'tanggal_payment' => '2025-08-23',
                    'total_amount' => 200000,
                    'payment_method' => 'E-Wallet',
                    'status' => 'completed'
                ]
            ];
            
            if (empty($sampleData)) {
                echo '<tr><td colspan="8" style="text-align: center; padding: 20px; color: #999;">Tidak ada data payment</td></tr>';
            } else {
                $no = 1;
                foreach ($sampleData as $row) {
                    // Status styling
                    $statusClass = '';
                    $statusText = '';
                    
                    switch ($row['status']) {
                        case 'pending':
                            $statusClass = 'tag is-warning';
                            $statusText = 'Pending';
                            break;
                        case 'completed':
                            $statusClass = 'tag is-success';
                            $statusText = 'Completed';
                            break;
                        case 'failed':
                            $statusClass = 'tag is-danger';
                            $statusText = 'Failed';
                            break;
                        default:
                            $statusClass = 'tag is-light';
                            $statusText = ucfirst($row['status']);
                    }
                    
                    echo '<tr style="background-color: ' . ($no % 2 == 0 ? '#f8fff8' : 'white') . ';">';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0; text-align: center;">' . $no . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;">' . htmlspecialchars($row['id_payment']) . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;">' . htmlspecialchars($row['nama_customer']) . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;">' . date('d/m/Y', strtotime($row['tanggal_payment'])) . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;">Rp ' . number_format($row['total_amount'], 0, ',', '.') . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;">' . htmlspecialchars($row['payment_method']) . '</td>';
                    echo '<td style="padding: 8px 6px; border: 1px solid #e0e0e0;"><span class="' . $statusClass . '">' . $statusText . '</span></td>';
                    echo '<td class="actions-cell" style="padding: 8px 6px; border: 1px solid #e0e0e0; text-align: center;">
                            <div class="buttons" style="display: flex; justify-content: center; gap: 5px;">
                              <button class="button is-small is-info" onclick="viewPaymentDetail(\'' . $row['id_payment'] . '\')">
                                <span class="icon"><i class="mdi mdi-eye"></i></span>
                                <span>Detail</span>
                              </button>
                              <button class="button is-small is-success" onclick="approvePayment(\'' . $row['id_payment'] . '\')">
                                <span class="icon"><i class="mdi mdi-check"></i></span>
                                <span>Approve</span>
                              </button>
                              <button class="button is-small is-danger" onclick="rejectPayment(\'' . $row['id_payment'] . '\')">
                                <span class="icon"><i class="mdi mdi-close"></i></span>
                                <span>Reject</span>
                              </button>
                            </div>
                          </td>';
                    echo '</tr>';
                    $no++;
                }
            }
            ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<script>
// Notification functions (sama seperti peminjaman.php)
let notificationDropdownVisible = false;
let clientSideReadNotifications = [];

function toggleNotifications(event) {
  event.preventDefault();
  event.stopPropagation();
  
  const dropdown = document.getElementById('notification-dropdown');
  const menu = document.getElementById('notification-menu');
  
  notificationDropdownVisible = !notificationDropdownVisible;
  
  if (notificationDropdownVisible) {
    dropdown.classList.add('is-active');
    menu.style.display = 'block';
  } else {
    dropdown.classList.remove('is-active');
    menu.style.display = 'none';
  }
}

function closeNotifications() {
  const dropdown = document.getElementById('notification-dropdown');
  const menu = document.getElementById('notification-menu');
  
  dropdown.classList.remove('is-active');
  menu.style.display = 'none';
  notificationDropdownVisible = false;
}

function markNotificationAsRead(notifId) {
  fetch(`payment.php?ajax=mark_read&id=${notifId}`)
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        // Update UI
        const notifElement = document.querySelector(`[data-notification-id="${notifId}"]`);
        if (notifElement) {
          notifElement.classList.remove('is-unread');
          notifElement.classList.add('is-read');
        }
        
        // Update badge
        updateNotificationBadge();
        
        // Add to client-side read list
        if (!clientSideReadNotifications.includes(notifId)) {
          clientSideReadNotifications.push(notifId);
        }
      }
    })
    .catch(error => console.error('Error marking notification as read:', error));
}

function markAllAsRead(event) {
  event.preventDefault();
  event.stopPropagation();
  
  fetch('payment.php?ajax=mark_all_read')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        // Update all notification items
        document.querySelectorAll('.notification-item.is-unread').forEach(item => {
          item.classList.remove('is-unread');
          item.classList.add('is-read');
        });
        
        // Update badge
        const badge = document.getElementById('notification-badge');
        badge.style.display = 'none';
        badge.textContent = '0';
        
        // Show toast
        showNotificationToast('Semua notifikasi ditandai sudah dibaca', 'success');
        
        // Close dropdown after a short delay
        setTimeout(() => {
          closeNotifications();
        }, 1000);
      }
    })
    .catch(error => console.error('Error marking all notifications as read:', error));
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
        toast.parentElement.removeChild(toast);
      }
    }, 300);
  }, 3000);
}

// Payment specific functions
function viewPaymentDetail(paymentId) {
  alert('View detail payment: ' + paymentId);
  // Implementasi detail payment akan ditambahkan nanti
}

function approvePayment(paymentId) {
  if (confirm('Apakah Anda yakin ingin menyetujui pembayaran ini?')) {
    alert('Payment approved: ' + paymentId);
    // Implementasi approve payment akan ditambahkan nanti
  }
}

function rejectPayment(paymentId) {
  if (confirm('Apakah Anda yakin ingin menolak pembayaran ini?')) {
    alert('Payment rejected: ' + paymentId);
    // Implementasi reject payment akan ditambahkan nanti
  }
}

function refreshPage() {
  location.reload();
}

function exportData() {
  alert('Export data payment');
  // Implementasi export akan ditambahkan nanti
}

function printData() {
  window.print();
}

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
  console.log('Payment page loaded');
  
  // Close notifications when clicking outside
  document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notification-dropdown');
    if (!dropdown.contains(event.target)) {
      closeNotifications();
    }
  });

  // ESC key to close notifications
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeNotifications();
    }
  });
});

// Refresh notifications every 10 seconds
setInterval(function() {
  refreshNotifications();
}, 10000);

function refreshNotifications() {
  fetch('payment.php?ajax=notifications')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        updateNotificationsContainer(data.notifications);
        updateNotificationBadge();
      }
    })
    .catch(error => console.error('Error refreshing notifications:', error));
}

function updateNotificationsContainer(notifications) {
  const container = document.getElementById('notifications-container');
  if (!container) return;
  
  container.innerHTML = '';
  
  notifications.forEach(notif => {
    const isRead = clientSideReadNotifications.includes(notif.id) || notif.read;
    const readClass = isRead ? 'is-read' : 'is-unread';
    
    const notifElement = document.createElement('a');
    notifElement.className = `notification-item ${readClass}`;
    notifElement.setAttribute('data-notification-id', notif.id);
    notifElement.href = '#';
    notifElement.onclick = function(e) {
      handleNotificationItemClick(e, notif.id, notif.type);
    };
    
    notifElement.innerHTML = `
      <div class="notification">
        <div style="display: flex; align-items: flex-start; gap: 12px;">
          <span class="icon has-text-${notif.color.replace('is-', '')}" style="margin-top: 2px; font-size: 18px;">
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
          ${!isRead ? '<div style="width: 10px; height: 10px; background-color: #3273dc; border-radius: 50%; margin-top: 6px; flex-shrink: 0;"></div>' : ''}
        </div>
      </div>
    `;
    
    container.appendChild(notifElement);
  });
}

function handleNotificationItemClick(event, notifId, notifType) {
  event.preventDefault();
  event.stopPropagation();
  
  console.log('Notification clicked:', notifId, notifType);
  
  // Mark as read
  markNotificationAsRead(notifId);
  
  // Handle different notification types
  switch(notifType) {
    case 'user':
      // Navigate to user management
      break;
    case 'transaction':
      // Navigate to transaction details
      break;
    case 'payment':
      // Navigate to payment details
      break;
    default:
      break;
  }
  
  // Close dropdown after handling
  setTimeout(() => {
    closeNotifications();
  }, 500);
}
</script>

<!-- FOOTER -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>

<?php $conn->close(); ?>