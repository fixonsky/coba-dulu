<?php


// File: laporan.php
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
// PERBAIKAN: Hitung unread count yang benar - hanya yang read = false
$unreadCount = count(array_filter($notifications, function($n) { 
    return !$n['read']; 
}));

// Ambil parameter search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';

// Query kosong untuk laporan - TABEL AKAN KOSONG
$sql = "SELECT 
           l.id_laporan,
           l.id_transaksi,
           l.tanggal_laporan,
           l.username_penyedia as id_penyedia,
           l.username_penyewa as id_penyewa,
           l.status_laporan,
           l.deskripsi_laporan,
           l.link_bukti,
           l.nama_penyewa,
           l.nama_kostum,
           CASE 
               WHEN at.status = 'Blacklist' THEN 'Diblokir'
               ELSE l.status_laporan 
           END as display_status,
           at.status as akun_status
        FROM laporan l
        LEFT JOIN user_profiles up ON l.username_penyewa = up.username
        LEFT JOIN akun_toko at ON up.user_id = at.id
        WHERE 1=1";

if ($filter === 'pending') {
    $sql .= " AND l.status_laporan = 'Pending' AND (at.status IS NULL OR at.status != 'Blacklist')";
} elseif ($filter === 'diblokir') {
    $sql .= " AND at.status = 'Blacklist'";
} elseif ($filter === 'resolved') {
    $sql .= " AND l.status_laporan = 'Resolved' AND (at.status IS NULL OR at.status != 'Blacklist')";
}

$countSql = "SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN l.status_laporan = 'Pending' AND (at.status IS NULL OR at.status != 'Blacklist') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN at.status = 'Blacklist' THEN 1 ELSE 0 END) as diblokir,
                SUM(CASE WHEN l.status_laporan = 'Resolved' AND (at.status IS NULL OR at.status != 'Blacklist') THEN 1 ELSE 0 END) as resolved
             FROM laporan l
             LEFT JOIN user_profiles up ON l.username_penyewa = up.username
             LEFT JOIN akun_toko at ON up.user_id = at.id";

$countResult = $conn->query($countSql);
$counts = $countResult->fetch_assoc();

if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND (l.id_laporan LIKE '%$searchTerm%' 
              OR l.id_transaksi LIKE '%$searchTerm%'
              OR l.deskripsi_laporan LIKE '%$searchTerm%'
              OR l.status_laporan LIKE '%$searchTerm%'
              OR l.username_penyedia LIKE '%$searchTerm%'
              OR l.username_penyewa LIKE '%$searchTerm%')";
}


$sql .= " ORDER BY tanggal_laporan DESC";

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
  <title>Data Laporan</title>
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

table.laporan-table {
  width: 100%;
  border-collapse: collapse;
}
table.laporan-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
}
table.laporan-table tr:nth-child(even) {
  background-color: #f8fff8;
}
table.laporan-table tr:hover {
  background-color: #f0fdf0;
}

/* Navbar Styles */
.navbar {
  position: fixed;
  top: 0;
  left: 260px;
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

.navbar-menu {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  width: 100%;
}

.navbar-end {
  display: flex;
  align-items: center;
  gap: 1rem;
}


.navbar-brand,
.navbar-item.is-hidden-desktop {
  display: none;
}

.navbar-brand {
  padding-left: 20px;
}

.navbar-item {
  position: relative;
  cursor: pointer;
}

.navbar-link {
  padding: 0 15px;
}

.navbar-dropdown {
  border-top: 2px solid #485fc7;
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
  margin-left: 260px;
  margin-top: 60px;
  padding: 1rem;
  width: calc(100% - 260px);
  min-height: calc(100vh - 60px);
  background-color: #f5f5f5;
  z-index: 10;
}

.notification.blue {
  margin-top: 0 !important;
  border-radius: 8px;
  margin-bottom: 1rem;
}

.card.has-table {
  border-radius: 12px;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
  border: 1px solid #e2e8f0;
  background: white;
  margin-bottom: 1rem;
}

.notification-badge {
  position: absolute;
  top: -5px;
  right: -5px;
  background-color: #ef4444;
  color: white;
  border-radius: 50%;
  width: 18px;
  height: 18px;
  font-size: 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-weight: bold;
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

.notification-item {
  padding: 12px 20px !important;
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

.notification-message {
  font-size: 14px;
  color: #374151;
  margin-bottom: 4px;
}

.notification-time {
  font-size: 12px;
  color: #9ca3af;
}



.notification-empty {
  padding: 40px 20px;
  text-align: center;
  color: #9ca3af;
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
  gap: 0.5rem;
}

/* Akun info styling */
.akun-info {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 2px;
  min-height: 30px;
}

.akun-info .username {
  font-weight: 500;
  word-break: break-word;
  max-width: 100%;
  font-size: 0.8rem;
  line-height: 1.2;
}


.tag {
  font-size: 0.75rem;
  height: 1.5em;
  padding-left: 0.75em;
  padding-right: 0.75em;
}

.tag.is-danger.is-light i {
  margin-right: 5px;
}

.modal-card {
  max-height: 90vh;
  overflow-y: auto;
}

.modal-card-body {
  max-height: 70vh;
  overflow-y: auto;
}

body {
  margin: 0;
  padding: 0;
  background-color: #f5f5f5;
}

#app {
  position: relative;
  min-height: 100vh;
}

/* Dropdown Menu Styling */
.dropdown {
    position: relative;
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
  position: absolute;
  top: 100%;
  right: 0;
  background: white;
  border: 1px solid #e2e8f0;
  border-radius: 6px;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
  display: none;
  min-width: 150px;
}


.dropdown-menu a {
  display: block;
  padding: 0.5rem 1rem;
  color: #374151;
  text-decoration: none;
}

.dropdown-menu a:hover {
  background-color: #f3f4f6;
}

.dropdown:hover .dropdown-menu {
    display: block;
}


.card-header {
  background-color: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
  border-radius: 12px 12px 0 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 1rem 1.5rem;
}

.card-header-left {
  display: flex;
  align-items: center;
  flex: 1;
  justify-content: flex-start;
}

.card-header-right {
  display: flex;
  align-items: center;
  gap: 15px;
}

.card-header-title {
  font-size: 1.1rem;
  font-weight: 600;
  color: #1f2937;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}

.card-content {
  padding: 0;
  border-radius: 0 0 12px 12px;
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
    gap: 8px;
}

.control.has-icons-left .input {
    padding-left: 0.75em; /* Kembalikan ke nilai default */
    border-radius: 4px 0 0 4px; /* Radius hanya di kiri */
    border: 1px solid #dbdbdb;
    height: 2.5em;
    font-size: 1rem;
    border-right: none; /* Hilangkan border kanan untuk menyambung dengan button */
}

.control.has-icons-left .icon.is-left {
    display: none; /* Sembunyikan icon di dalam input */
}

/* Styling untuk field has-addons */
.field.has-addons {
    display: flex;
    margin-bottom: 0;
}

.field.has-addons .control:first-child .input {
    border-radius: 4px 0 0 4px;
}

.field.has-addons .control:last-child .button {
    border-radius: 0 4px 4px 0;
    border-left: none;
}

.field.has-addons .control .button {
    height: 2.5em;
    border: 1px solid #dbdbdb;
    border-left: none;
}

.field.has-addons .control .button.is-primary {
    background-color: #485fc7;
    border-color: #485fc7;
    color: white;
}

.field.has-addons .control .button.is-primary:hover {
    background-color: #3a51bb;
    border-color: #3a51bb;
}

/* Pastikan input dan button sejajar */
.field.has-addons .control:not(:last-child) {
    margin-right: 0;
}

.field.has-addons .control:first-child:not(:only-child) .input,
.field.has-addons .control:first-child:not(:only-child) .select select {
    border-bottom-right-radius: 0;
    border-top-right-radius: 0;
}

.field.has-addons .control:last-child:not(:only-child) .input,
.field.has-addons .control:last-child:not(:only-child) .select select {
    border-bottom-left-radius: 0;
    border-top-left-radius: 0;
}

.table-container {
  overflow-x: auto;
  background-color: white;
  border-radius: 8px;
  min-height: 400px;
  max-width: 100%;
  border: 1px solid #e2e8f0;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
}

.laporan-table {
  width: 100%;
  
  border-spacing: 0;
  font-size: 0.875rem;
  min-width: unset;
  border: 2px solid #e8f5e8; /* Border hijau muda */
  border-radius: 8px;
  overflow: hidden;
  background-color: white;
}

.laporan-table th,
.laporan-table td {
  padding: 8px 6px;
  border-right: 1px solid #e0e0e0;
  border-bottom: 1px solid #e0e0e0;
  text-align: left;
  vertical-align: top;
  word-wrap: break-word;
  white-space: normal;
  line-height: 1.3;
}

.laporan-table th:last-child,
.laporan-table td:last-child {
  border-right: none;
}

.laporan-table tbody tr:last-child td {
  border-bottom: none;
}

/* PERBAIKAN: Atur lebar kolom yang lebih spesifik */
.laporan-table th:nth-child(1), /* ID Laporan */
.laporan-table td:nth-child(1) {
  width: 8%;
  min-width: 80px;
  font-size: 0.8rem; /* Font lebih kecil */
}

.laporan-table th:nth-child(2), /* ID Transaksi */
.laporan-table td:nth-child(2) {
  width: 8%;
  min-width: 80px;
  font-size: 0.8rem;
}

.laporan-table th:nth-child(3), /* Tanggal Laporan */
.laporan-table td:nth-child(3) {
  width: 10%;
  min-width: 100px;
  font-size: 0.8rem;
}

/* PERBAIKAN: Kolom username lebih kompak */
.laporan-table th:nth-child(4), /* Username Penyedia */
.laporan-table td:nth-child(4) {
  width: 12%;
  min-width: 100px;
  font-size: 0.8rem;
}

.laporan-table th:nth-child(5), /* Username Penyewa */
.laporan-table td:nth-child(5) {
  width: 12%;
  min-width: 100px;
  font-size: 0.8rem;
}

.laporan-table th:nth-child(6), /* Status */
.laporan-table td:nth-child(6) {
  width: 8%;
  min-width: 70px;
  text-align: center;
  font-size: 0.75rem;
}

.laporan-table th:nth-child(7), /* Detail Laporan */
.laporan-table td:nth-child(7) {
  width: 20%;
  min-width: 100px;
  text-align: center;
}

.laporan-table th:nth-child(8), /* Aksi */
.laporan-table td:nth-child(8) {
  width: 12%;
  min-width: 100px;
  text-align: center;
}

.laporan-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
  font-weight: 600;
  position: sticky;
  top: 0;
  z-index: 10;
  border-bottom: 2px solid #2e7d2e;
}

.laporan-table thead {
  background-color: #e8f5e8;
  border-bottom: 2px solid #2e7d2e;
}

.laporan-table td:nth-child(7) { /* Detail Laporan column */
  min-width: 100px;
  text-align: center;
}

.laporan-table td:nth-child(8) { /* Aksi column */
  min-width: 120px;
  text-align: center;
}

.laporan-table td:nth-child(9) { /* Link Bukti column */
  min-width: 100px;
  text-align: center;
}

.laporan-table td:nth-child(10) { /* Aksi column */
  min-width: 120px;
  text-align: center;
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

.box {
  box-shadow: 0 2px 3px rgba(10, 10, 10, 0.1);
  border-radius: 6px;
}

.content p {
  margin-bottom: 0.5rem;
}

.tag.is-info.is-small,
.tag.is-primary.is-small {
  font-size: 0.65rem;
  height: 1.25em;
}

.actions-cell .buttons {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 10px;
}

.image img {
  cursor: pointer;
  transition: transform 0.2s ease;
}

.image img:hover {
  transform: scale(1.05);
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

.notification.is-warning.is-light {
  border-left: 4px solid #ff9800;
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

/* Notification styling yang lebih lengkap */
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

#notification-dropdown .navbar-dropdown {
  border-top: 2px solid #485fc7;
  box-shadow: 0 8px 16px rgba(10, 10, 10, 0.1);
  right: -100px !important;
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

.button.is-small {
  font-size: 0.7rem;
  padding: 4px 8px;
  height: 1.8rem;
}

.button.is-small .icon {
  width: 12px;
  height: 12px;
}

.button.is-small .icon.is-small {
  font-size: 0.7rem;
}

/* Loading animation */
.mdi-spin {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

.filter-tabs {
  display: inline-flex;
  align-items: center;
  margin-left: 0px;
  background: #f8f9fa;
  border-radius: 6px;
  padding: 4px;
  border: 1px solid #e9ecef;
}

.filter-tabs .tabs {
  margin: 0;
  display: flex;
}

.filter-tabs .tabs ul {
  border-bottom: none;
  margin: 0;
  display: flex;
  align-items: center;
}

.filter-tabs .tabs li {
  margin: 0 2px;
}

.filter-tabs .tabs li a {
  border: none;
  padding: 6px 10px;
  font-weight: 500;
  color: #666;
  transition: all 0.2s ease;
  border-radius: 4px;
  font-size: 0.8rem;
  display: flex;
  align-items: center;
  gap: 6px;
  white-space: nowrap;
}

.filter-tabs .tabs li.is-active a {
  color: white;
  background-color: #485fc7;
  box-shadow: 0 2px 4px rgba(72, 95, 199, 0.3);
}

.filter-tabs .tabs li a:hover:not(.is-active) {
  color: #485fc7;
  background-color: #e8f0fe;
}

.filter-count {
  background: rgba(255,255,255,0.8);
  color: #666;
  border-radius: 10px;
  padding: 1px 4px;
  font-size: 0.6rem;
  font-weight: 600;
  min-width: 16px;
  text-align: center;
}

.filter-tabs .tabs li.is-active .filter-count {
  background: rgba(255,255,255,0.2);
  color: white;
}

.filter-tabs .tabs li a:hover .filter-count {
  background: #485fc7;
  color: white;
}

#large-image-preview-modal .modal-content {
  background: transparent !important;
  box-shadow: none !important;
}

#large-image-preview-modal .modal-background {
  background-color: rgba(0, 0, 0, 0.9) !important;
}

/* Bukti grid responsiveness */
.bukti-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
  gap: 15px;
  margin-top: 10px;
}

@media (max-width: 768px) {
  .bukti-grid {
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 10px;
  }

  .section.main-section {
    margin-left: 0;
    width: 100%;
    padding: 0.5rem;
  }
  
  .aside {
    transform: translateX(-100%);
  }
  
  .navbar {
    left: 0;
  }
}

.bukti-image-container {
  position: relative;
  border-radius: 8px;
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(0,0,0,0.1);
  background: white;
  cursor: pointer;
  transition: transform 0.2s;
}

.bukti-image-container:hover {
  transform: scale(1.02);
}

.bukti-image-container img {
  width: 100%;
  height: 150px;
  object-fit: cover;
  display: block;
}

.status-text {
  font-weight: 600;
  font-size: 0.7rem;
  padding: 2px 6px;
  border-radius: 3px;
  display: inline-block;
}

.status-pending {
  color: #b38b00; /* Warna kuning gelap untuk pending */
}

.status-diblokir {
  color: #f14668; /* Warna merah untuk diblokir */
}

.status-resolved {
  color: #48c78e; /* Warna hijau untuk resolved */
}

.status-default {
  color: #3e8ed0; /* Warna biru untuk status lainnya */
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

.modal-card-foot {
  background-color: #f8f9fa;
  border-top: 1px solid #e9ecef;
  border-radius: 0 0 6px 6px;
  padding: 1rem 1.5rem;
  display: flex;
  justify-content: flex-end;
  align-items: center;
}

.modal-card-foot .button {
  min-width: 100px;
  display: flex;
  align-items: center;
  gap: 8px;
  transition: all 0.2s ease;
}

.modal-card-foot .button:hover {
  background-color: #f8f9fa;
  border-color: #dbdbdb;
  transform: translateY(-1px);
}

.modal-card-head {
  background-color: #f8f9fa;
  border-bottom: 1px solid #e9ecef;
  border-radius: 6px 6px 0 0;
  padding: 1rem 1.5rem;
  display: flex;
  justify-content: space-between;
  align-items: center;
}

.modal-card-title {
  font-weight: 600;
  color: #374151;
  margin: 0;
}

.modal-card-head .delete {
  background: none;
  border: none;
  font-size: 1.5rem;
  cursor: pointer;
  color: #6b7280;
  transition: color 0.2s ease;
}

.modal-card-head .delete:hover {
  color: #374151;
}

</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR -->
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
      <li class="active">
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

<!-- Navbar sama seperti peminjaman.php -->
<nav class="navbar">
  <div class="navbar-menu">
    <div class="navbar-end">
      <!-- Notifikasi -->
      <div class="navbar-item" id="notification-dropdown">
        <a href="#" onclick="toggleNotifications(event)">
          <span class="icon" style="position: relative;">
            🔔
            <span class="notification-badge" id="notification-badge" style="<?php echo $unreadCount > 0 ? 'display: flex;' : 'display: none;'; ?>"><?php echo $unreadCount; ?></span>
          </span>
        </a>
        <div id="notification-menu">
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
    </div>
  </div>
</nav>

<!-- KONTEN UTAMA LAPORAN -->
<section class="section main-section">
  <div class="notification blue">
    <div class="level">
      <div class="level-left">
        <div class="level-item">
          <div>
            <h3 class="title">Data Laporan</h3>
            <h6 class="subtitle">Laporan dari Penyedia Kostum</h6>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="card has-table">
    <header class="card-header">
      <div class="card-header-left">
        <div class="card-header-title" style="display: flex; align-items: center; gap: 5px;">
          <span class="icon"><i class="mdi mdi-chart-line"></i></span>
          <span>Tabel Laporan</span>
          
          <!-- Filter Tabs - Pindah ke samping title DENGAN STYLE INLINE -->
          <div class="filter-tabs" style="margin-left: 100px !important;">
            <div class="tabs">
              <ul>
                <li class="<?php echo $filter === 'all' ? 'is-active' : ''; ?>">
                  <a href="?filter=all<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>">
                    <span class="icon is-small"><i class="mdi mdi-view-list"></i></span>
                    <span>Semua</span>
                    <span class="filter-count"><?php echo number_format($counts['total']); ?></span>
                  </a>
                </li>
                <li class="<?php echo $filter === 'pending' ? 'is-active' : ''; ?>">
                  <a href="?filter=pending<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>">
                    <span class="icon is-small"><i class="mdi mdi-clock-outline"></i></span>
                    <span>Pending</span>
                    <span class="filter-count"><?php echo number_format($counts['pending']); ?></span>
                  </a>
                </li>
                <li class="<?php echo $filter === 'diblokir' ? 'is-active' : ''; ?>">
                  <a href="?filter=diblokir<?php echo !empty($search) ? '&search=' . urlencode($search) : ''; ?>">
                    <span class="icon is-small"><i class="mdi mdi-account-cancel"></i></span>
                    <span>Diblokir</span>
                    <span class="filter-count"><?php echo number_format($counts['diblokir']); ?></span>
                  </a>
                </li>
              </ul>
            </div>
          </div>
        </div>
      </div>
      
      <div class="card-header-right">
        <!-- Search Bar -->
        <div class="card-header-search">
          <form method="GET" action="" class="search-form">
            <input type="hidden" name="filter" value="<?php echo htmlspecialchars($filter); ?>">
            <div class="field has-addons">
              <div class="control">
                <input class="input" type="text" name="search" placeholder="Cari ID laporan, transaksi, atau deskripsi..." value="<?php echo htmlspecialchars($search); ?>">
              </div>
              <div class="control">
                <button type="submit" class="button is-primary">
                  <span class="icon"><i class="mdi mdi-magnify"></i></span>
                </button>
              </div>
            </div>
            <?php if (!empty($search) || $filter !== 'all'): ?>
              <a href="laporan.php" class="button is-light" style="margin-left: 8px;" title="Reset Filter">
                <span class="icon"><i class="mdi mdi-refresh"></i></span>
              </a>
            <?php endif; ?>
          </form>
        </div>
      </div>
    </header>
    
    <div class="card-content">
      <div class="table-container">
        <table class="table is-striped is-hoverable laporan-table">
          <thead>
            <tr>
              <th>ID Laporan</th>
              <th>ID Transaksi</th>
              <th>Tanggal</th>
              <th>Penyedia</th>
              <th>Penyewa</th>
              <th>Status</th>
              <th>Detail</th>
              <th>Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($result && $result->num_rows > 0): ?>
              <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                  <td>
                    <span style="font-size: 0.8rem; font-weight: 500;">
                      <?= htmlspecialchars($row['id_laporan']) ?>
                    </span>
                  </td>
                  <td>
                    <span style="font-size: 0.8rem;">
                      <?= htmlspecialchars($row['id_transaksi']) ?>
                    </span>
                  </td>
                  <td>
                    <span style="font-size: 0.8rem;">
                      <?= date('d/m/Y', strtotime($row['tanggal_laporan'])) ?>
                    </span>
                  </td>
                  <td>
                    <div class="akun-info">
                      <span class="username">
                        <?= htmlspecialchars($row['id_penyedia']) ?>
                      </span>
                      
                    </div>
                  </td>
                  <td>
                    <div class="akun-info">
                      <span class="username">
                        <?= htmlspecialchars($row['id_penyewa']) ?>
                      </span>
                     
                    </div>
                  </td>
                  <td>
                    <?php 
                    // Tentukan class dan warna berdasarkan status
                    if ($row['akun_status'] === 'Blacklist' || $row['display_status'] === 'Diblokir') {
                        $statusClass = 'status-diblokir';
                        $statusText = 'Diblokir';
                    } elseif ($row['status_laporan'] === 'Pending') {
                        $statusClass = 'status-pending';
                        $statusText = $row['status_laporan'];
                    } elseif ($row['status_laporan'] === 'Resolved') {
                        $statusClass = 'status-resolved';
                        $statusText = $row['status_laporan'];
                    } else {
                        $statusClass = 'status-default';
                        $statusText = $row['status_laporan'];
                    }
                    ?>
                    <span class="status-text <?= $statusClass ?>">
                      <?= htmlspecialchars($statusText) ?>
                    </span>
                  </td>
                  <td>
                  <!-- PERBAIKAN: Tombol Detail Laporan dengan parameter yang benar -->
                  <button class="button is-small is-info view-detail" 
                          onclick="showDetailModal(
                            '<?= htmlspecialchars($row['id_laporan'], ENT_QUOTES) ?>', 
                            '<?= htmlspecialchars($row['nama_penyewa'], ENT_QUOTES) ?>',
                            '<?= htmlspecialchars($row['nama_kostum'], ENT_QUOTES) ?>',
                            '<?= htmlspecialchars($row['deskripsi_laporan'], ENT_QUOTES) ?>',
                            '<?= htmlspecialchars($row['link_bukti'], ENT_QUOTES) ?>'
                          )">
                    <span class="icon is-small">
                      <i class="mdi mdi-eye"></i>
                    </span>
                    <span>Detail</span>
                  </button>
                </td>
                  <td>
                    <div class="actions-cell">
                      <div class="buttons">
                        <?php if ($row['akun_status'] === 'Blacklist'): ?>
                          <!-- Jika akun sudah diblokir, tampilkan teks "Blocked" -->
                          <span class="status-text status-diblokir">
                            <i class="mdi mdi-account-cancel"></i>
                            Blocked
                          </span>
                        <?php else: ?>
                          <!-- TAMBAH: Tombol Blacklist untuk akun yang belum diblokir -->
                          <button class="button is-small is-danger blacklist-btn" 
                                  data-username="<?= htmlspecialchars($row['id_penyewa'], ENT_QUOTES) ?>" 
                                  data-nama="<?= htmlspecialchars($row['nama_penyewa'], ENT_QUOTES) ?>"
                                  title="Blacklist Penyewa">
                            <span class="icon">
                              <i class="mdi mdi-account-cancel"></i>
                            </span>
                            <span>Blacklist</span>
                          </button>
                        <?php endif; ?>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endwhile; ?>
            <?php else: ?>
              <tr>
                <td colspan="8" style="text-align: center; padding: 20px; color: #666;">
                  <i class="mdi mdi-alert-circle" style="font-size: 24px; margin-bottom: 10px; display: block;"></i>
                  Tidak ada data laporan yang ditemukan.
                </td>
              </tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<!-- Modal Detail Laporan -->
<div id="detail-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card" style="width: 90%; max-width: 900px;">
    <header class="modal-card-head">
      <p class="modal-card-title">Detail Laporan</p>
      <button class="delete" onclick="closeModal()"></button>
    </header>
    <section class="modal-card-body">
      <div class="content">
        <p><strong>ID Laporan:</strong> <span id="modal-id-laporan"></span></p>
        <p><strong>Nama Penyewa:</strong> <span id="modal-nama-penyewa"></span></p>
        <p><strong>Nama Kostum:</strong> <span id="modal-nama-kostum"></span></p>
        <p><strong>Deskripsi Masalah:</strong></p>
        <div class="box" style="background-color: #f8f9fa;">
          <p id="modal-deskripsi" style="margin: 0; white-space: pre-wrap;"></p>
        </div>
        <div id="modal-bukti-container">
          <!-- Bukti images will be loaded here -->
        </div>
      </div>
    </section>
    <!-- TAMBAH: Footer dengan tombol tutup -->
    <footer class="modal-card-foot" style="justify-content: flex-end; padding: 1rem 1.5rem; border-top: 1px solid #dbdbdb;">
      <button class="button" onclick="closeModal()">
        <span class="icon">
          <i class="mdi mdi-close"></i>
        </span>
        <span>Tutup</span>
      </button>
    </footer>
  </div>
</div>

<div id="blacklist-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card" style="width: 90%; max-width: 500px;">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-account-cancel"></i></span>
        Blacklist Penyewa
      </p>
      <button class="delete" onclick="closeBlacklistModal()"></button>
    </header>
    <section class="modal-card-body">
      <div class="field">
        <label class="label">Username Penyewa</label>
        <div class="control">
          <input class="input" type="text" id="blacklist-username" readonly>
        </div>
      </div>
      <div class="field">
        <label class="label">Nama Penyewa</label>
        <div class="control">
          <input class="input" type="text" id="blacklist-nama" readonly>
        </div>
      </div>
      <div class="field">
        <label class="label">Alasan Blacklist</label>
        <div class="control">
          <textarea class="textarea" id="blacklist-reason" placeholder="Masukkan alasan blacklist..." rows="4"></textarea>
        </div>
      </div>
      <div class="notification is-warning is-light">
        <strong>Peringatan:</strong> Tindakan blacklist akan melarang penyewa ini untuk melakukan pemesanan di masa mendatang.
      </div>
    </section>
    <footer class="modal-card-foot">
      <button class="button is-danger" onclick="confirmBlacklist()">
        <span class="icon"><i class="mdi mdi-account-cancel"></i></span>
        <span>Blacklist</span>
      </button>
      <button class="button" onclick="closeBlacklistModal()">Batal</button>
    </footer>
  </div>
</div>

<script>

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

  fetch('laporan.php?ajax=notifications')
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

  // Setup untuk event listener lainnya yang sudah ada
  document.addEventListener('click', function(e) {
    if (e.target.closest('.blacklist-btn')) {
      const btn = e.target.closest('.blacklist-btn');
      const username = btn.getAttribute('data-username');
      const nama = btn.getAttribute('data-nama');
      showBlacklistModal(username, nama);
    }
  });

  // Close notifications when clicking outside
  document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notification-dropdown');
    if (dropdown && !dropdown.contains(event.target) && notificationDropdownVisible) {
      closeNotifications();
    }
  });

  // ESC key untuk menutup notifications dan modal
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeNotifications();
      closeModal();
      closeBlacklistModal();
    }
  });

  // Event listener untuk modal
  const modal = document.getElementById('detail-modal');
  const modalBackground = modal.querySelector('.modal-background');
  const deleteButton = modal.querySelector('.delete');
  
  modalBackground.addEventListener('click', closeModal);
  deleteButton.addEventListener('click', closeModal);

  const blacklistModal = document.getElementById('blacklist-modal');
  const blacklistBackground = blacklistModal.querySelector('.modal-background');
  
  blacklistBackground.addEventListener('click', closeBlacklistModal);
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
    fetch('laporan.php?ajax=notifications')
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
  
  fetch('laporan.php?ajax=mark_all_read')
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
  fetch(`laporan.php?ajax=mark_read&id=${notifId}`)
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
  fetch('laporan.php?ajax=notifications')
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

// Handle different notification types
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
      showNotificationToast('Menampilkan laporan yang perlu ditangani...');
      setTimeout(() => {
        const table = document.querySelector('table');
        if (table) {
          table.scrollIntoView({ behavior: 'smooth', block: 'start' });
          highlightPendingReports();
        }
      }, 500);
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

function highlightPendingReports() {
  const rows = document.querySelectorAll('table tbody tr');
  
  rows.forEach(row => {
    const statusTag = row.querySelector('.tag.is-warning');
    if (statusTag && statusTag.textContent.includes('Pending')) {
      // Highlight baris laporan pending
      row.style.backgroundColor = '#fff3cd';
      row.style.border = '2px solid #ffc107';
      row.style.transition = 'all 0.3s ease';
      
      // Hilangkan highlight setelah 10 detik
      setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.border = '';
      }, 10000);
    }
  });
}

// Update notification badge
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

document.addEventListener('DOMContentLoaded', function() {

  document.addEventListener('click', function(e) {
    if (e.target.closest('.blacklist-btn')) {
      const btn = e.target.closest('.blacklist-btn');
      const username = btn.getAttribute('data-username');
      const nama = btn.getAttribute('data-nama');
      showBlacklistModal(username, nama);
    }
  });

  document.addEventListener('click', function(event) {
    if (!event.target.closest('#notification-dropdown')) {
      closeNotifications();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeNotifications();
      closeModal();
      closeBlacklistModal();
    }
  });

  // Event listener untuk menutup modal
  const modal = document.getElementById('detail-modal');
  const modalBackground = modal.querySelector('.modal-background');
  const deleteButton = modal.querySelector('.delete');
  
  modalBackground.addEventListener('click', closeModal);
  deleteButton.addEventListener('click', closeModal);

  const blacklistModal = document.getElementById('blacklist-modal');
  const blacklistBackground = blacklistModal.querySelector('.modal-background');
  
  blacklistBackground.addEventListener('click', closeBlacklistModal);
  
  // ESC key untuk menutup modal
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
    }
  });
});

function showDetailModal(idLaporan, namaPenyewa, namaKostum, deskripsi, linkBukti) {
  console.log('showDetailModal called with:', { 
    idLaporan, namaPenyewa, namaKostum, deskripsi, linkBukti 
  });
  
  // Set basic info
  document.getElementById('modal-id-laporan').textContent = idLaporan;
  document.getElementById('modal-nama-penyewa').textContent = namaPenyewa;
  document.getElementById('modal-nama-kostum').textContent = namaKostum;
  document.getElementById('modal-deskripsi').textContent = deskripsi;
  
  // Handle multiple evidence images
  const buktiContainer = document.getElementById('modal-bukti-container');
  buktiContainer.innerHTML = '';
  
  if (linkBukti && linkBukti.trim() !== '' && linkBukti !== 'null') {
    const buktiFiles = linkBukti.split(',').map(file => file.trim()).filter(file => file !== '');
    
    if (buktiFiles.length > 0) {
      const buktiGrid = document.createElement('div');
      buktiGrid.className = 'bukti-grid';
      buktiGrid.style.cssText = `
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
        gap: 15px;
        margin-top: 10px;
      `;
      
      buktiFiles.forEach((filePath, index) => {
        const cleanPath = filePath.trim();
        // Pastikan path dimulai dari root domain
        const fullPath = cleanPath.startsWith('http') ? cleanPath : 
                        cleanPath.startsWith('/') ? cleanPath : 
                        'bibong/' + cleanPath;
        
        const imageContainer = document.createElement('div');
        imageContainer.className = 'bukti-image-container';
        imageContainer.style.cssText = `
          position: relative;
          border-radius: 8px;
          overflow: hidden;
          box-shadow: 0 2px 8px rgba(0,0,0,0.1);
          background: white;
          cursor: pointer;
          transition: transform 0.2s;
        `;
        
        imageContainer.innerHTML = `
          <img src="${fullPath}" 
               alt="Bukti Laporan ${index + 1}" 
               style="width: 100%; height: 150px; object-fit: cover; display: block;"
               onclick="showLargeImagePreview('${fullPath}', 'Bukti Laporan ${index + 1}')"
               onerror="this.parentElement.innerHTML='<div style=&quot;padding: 20px; text-align: center; color: #999; height: 150px; display: flex; flex-direction: column; justify-content: center;&quot;><i class=&quot;mdi mdi-image-broken&quot; style=&quot;font-size: 24px;&quot;></i><br><small>Gambar tidak dapat dimuat</small><br><small style=&quot;color: #666; font-size: 10px;&quot;>${fullPath}</small></div>'">
          <div style="padding: 8px; text-align: center; font-size: 12px; color: #666; background: #f8f9fa;">
            Bukti ${index + 1}
          </div>
        `;
        
        // Hover effect
        imageContainer.addEventListener('mouseenter', function() {
          this.style.transform = 'scale(1.02)';
        });
        
        imageContainer.addEventListener('mouseleave', function() {
          this.style.transform = 'scale(1)';
        });
        
        buktiGrid.appendChild(imageContainer);
      });
      
      buktiContainer.innerHTML = '<p><strong>Bukti Laporan:</strong></p>';
      buktiContainer.appendChild(buktiGrid);
    } else {
      buktiContainer.innerHTML = '<p><strong>Bukti Laporan:</strong> <em>Tidak ada bukti yang diupload</em></p>';
    }
  } else {
    buktiContainer.innerHTML = '<p><strong>Bukti Laporan:</strong> <em>Tidak ada bukti yang diupload</em></p>';
  }
  
  // Show modal
  document.getElementById('detail-modal').classList.add('is-active');
}

function showLargeImagePreview(imageSrc, title) {
  console.log('Opening large preview for:', imageSrc);
  
  // Buat modal preview gambar besar
  const imageModal = document.createElement('div');
  imageModal.className = 'modal is-active';
  imageModal.id = 'large-image-preview-modal';
  imageModal.style.zIndex = '2000'; // Lebih tinggi dari modal detail
  
  imageModal.innerHTML = `
    <div class="modal-background" onclick="closeLargeImagePreview()"></div>
    <div class="modal-content" style="max-width: 95vw; max-height: 95vh; display: flex; align-items: center; justify-content: center;">
      <div style="position: relative; max-width: 100%; max-height: 100%;">
        <img src="${imageSrc}" 
             alt="${title}" 
             style="max-width: 100%; max-height: 95vh; object-fit: contain; border-radius: 8px; box-shadow: 0 4px 20px rgba(0,0,0,0.3);"
             onerror="this.parentElement.innerHTML='<div style=&quot;padding: 40px; text-align: center; color: white; background: rgba(0,0,0,0.8); border-radius: 8px;&quot;><i class=&quot;mdi mdi-image-broken&quot; style=&quot;font-size: 48px;&quot;></i><h3>Gambar tidak dapat dimuat</h3><p>${imageSrc}</p></div>'">
        <div style="position: absolute; top: -40px; left: 0; right: 0; text-align: center; color: white; background: rgba(0,0,0,0.7); padding: 10px; border-radius: 4px;">
          <strong>${title}</strong>
        </div>
        <button onclick="closeLargeImagePreview()" 
                style="position: absolute; top: -35px; right: 10px; background: rgba(255,255,255,0.9); border: none; border-radius: 50%; width: 30px; height: 30px; cursor: pointer; font-size: 16px; color: #333;">
          ×
        </button>
      </div>
    </div>
  `;
  
  document.body.appendChild(imageModal);
  
  // Auto remove setelah 30 detik untuk mencegah memory leak
  setTimeout(() => {
    if (document.getElementById('large-image-preview-modal')) {
      closeLargeImagePreview();
    }
  }, 30000);
  
  // ESC key handler
  const escHandler = function(e) {
    if (e.key === 'Escape') {
      closeLargeImagePreview();
      document.removeEventListener('keydown', escHandler);
    }
  };
  document.addEventListener('keydown', escHandler);
}

function closeLargeImagePreview() {
  const imageModal = document.getElementById('large-image-preview-modal');
  if (imageModal) {
    imageModal.remove();
  }
}

function downloadAllEvidence(files) {
  files.forEach((filePath, index) => {
    setTimeout(() => {
      const cleanPath = filePath.trim();
      const fullPath = cleanPath.startsWith('http') ? cleanPath : 
                      cleanPath.startsWith('/') ? cleanPath : 
                      'bibong/' + cleanPath;
      
      const link = document.createElement('a');
      link.href = fullPath;
      link.download = `bukti_laporan_${index + 1}`;
      link.target = '_blank'; // Fallback jika download gagal
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
    }, index * 500); // Delay to prevent browser blocking multiple downloads
  });
}

// TAMBAH: Fungsi untuk modal blacklist
function showBlacklistModal(username, nama) {
  console.log('showBlacklistModal called with:', username, nama);
  
  // Sanitize input untuk keamanan
  username = username || '';
  nama = nama || '';
  
  document.getElementById('blacklist-username').value = username;
  document.getElementById('blacklist-nama').value = nama;
  document.getElementById('blacklist-reason').value = '';
  document.getElementById('blacklist-modal').classList.add('is-active');
}

function closeBlacklistModal() {
  const modal = document.getElementById('blacklist-modal');
  if (modal) {
    modal.classList.remove('is-active');
  }
}

function confirmBlacklist() {
  const username = document.getElementById('blacklist-username').value;
  const nama = document.getElementById('blacklist-nama').value;
  const reason = document.getElementById('blacklist-reason').value.trim();
  
  if (!reason) {
    alert('Alasan blacklist harus diisi!');
    return;
  }
  
  // Show loading state
  const confirmBtn = document.querySelector('#blacklist-modal .button.is-danger');
  confirmBtn.classList.add('is-loading');
  confirmBtn.disabled = true;
  
  // Prepare form data instead of JSON
  const formData = new FormData();
  formData.append('username_penyewa', username);
  formData.append('reason', reason);
  formData.append('id_laporan', ''); // Optional
  
  // Kirim request ke backend
  fetch('proses_blacklist.php', {
    method: 'POST',
    body: formData // Use FormData instead of JSON
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      closeBlacklistModal();
      showNotificationToast(`Penyewa ${nama} berhasil di-blacklist`, 'success');
      
      // Optional: Refresh halaman setelah 2 detik
      setTimeout(() => {
        location.reload();
      }, 2000);
    } else {
      throw new Error(data.message || 'Gagal memproses blacklist');
    }
  })
  .catch(error => {
    console.error('Error:', error);
    alert('Error: ' + error.message);
  })
  .finally(() => {
    // Remove loading state
    confirmBtn.classList.remove('is-loading');
    confirmBtn.disabled = false;
  });
}

// TAMBAH: Fungsi untuk preview gambar yang lebih besar
function showImagePreview(imageSrc) {
  console.log('Trying to preview image:', imageSrc);
  
  // Buat modal sementara untuk preview gambar
  const imageModal = document.createElement('div');
  imageModal.className = 'modal is-active';
  imageModal.innerHTML = `
    <div class="modal-background" onclick="this.parentElement.remove()"></div>
    <div class="modal-content">
      <p class="image">
        <img src="${imageSrc}" alt="Preview Bukti" 
             style="max-width: 100%; max-height: 90vh; object-fit: contain;"
             onerror="this.parentElement.innerHTML='<div class=&quot;notification is-danger&quot;><strong>Error:</strong> Gambar tidak dapat dimuat.<br><small>Path: ${imageSrc}</small></div>'">
      </p>
    </div>
    <button class="modal-close is-large" onclick="this.parentElement.remove()"></button>
  `;
  
  document.body.appendChild(imageModal);
  
  // Auto remove setelah 15 detik
  setTimeout(() => {
    if (imageModal.parentElement) {
      imageModal.remove();
    }
  }, 15000);
}

// PERBAIKI: Fungsi closeModal untuk handle multiple modals
function closeModal() {
  const detailModal = document.getElementById('detail-modal');
  if (detailModal) {
    detailModal.classList.remove('is-active');
  }
}

// Navbar dropdown functionality
document.addEventListener('click', (e) => {
  const dropdowns = document.querySelectorAll('.navbar-item.has-dropdown');
  dropdowns.forEach(dropdown => {
    if (!dropdown.contains(e.target)) {
      dropdown.classList.remove('is-active');
    }
  });
});

const navbarItems = document.querySelectorAll('.navbar-item.has-dropdown');
navbarItems.forEach(item => {
  item.addEventListener('click', (e) => {
    item.classList.toggle('is-active');
  });
});

// Export functions (placeholder)
function exportData(format) {
  alert(`Export ${format.toUpperCase()} akan diimplementasikan.`);
}

function printData() {
  window.print();
}
</script>

<!-- FOOTER SAMA DENGAN peminjaman.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>

<?php $conn->close(); ?>