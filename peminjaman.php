

<?php

// File: peminjaman.php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';

// Koneksi ke database (sama dengan tabless.php)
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

function formatTanggal($dateString) {
    if (empty($dateString) || $dateString == '0000-00-00' || $dateString == '0000-00-00 00:00:00' || $dateString == '01/01/1970') {
        return '-';
    }
    
    // Coba parsing tanggal
    $timestamp = strtotime($dateString);
    if ($timestamp === false) {
        return '-';
    }
    
    // Format untuk datetime (tanggal + waktu)
    if (strlen($dateString) > 10) {
        return date('d/m/Y H:i', $timestamp);
    } else {
        return date('d/m/Y', $timestamp);
    }
}

// Ambil parameter search
$search = isset($_GET['search']) ? $_GET['search'] : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';

// PAGINATION: Ambil parameter halaman dan set limit
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20; // 20 data per halaman
$offset = ($page - 1) * $limit;

// Query untuk mengambil data peminjaman dari transaksi yang sudah divalidasi
$sql = "SELECT 
           p.id_peminjaman,
           p.id_transaksi,
           COALESCE(
               t.tanggal_transaksi, 
               p.tanggal_diterima
           ) as tanggal_sewa,
           -- Nama penyewa dari transaksi atau dari peminjaman langsung
           CASE 
               WHEN t.nama_lengkap IS NOT NULL 
                    AND t.nama_lengkap != '' 
                    AND t.nama_lengkap != '0' 
               THEN t.nama_lengkap
               WHEN p.nama_penyewa IS NOT NULL 
                    AND p.nama_penyewa != '' 
                    AND p.nama_penyewa != '0' 
                    AND p.nama_penyewa != 'NULL' 
               THEN p.nama_penyewa
               WHEN up.username IS NOT NULL 
                    AND up.username != '' 
                    AND up.username != '0' 
               THEN up.username
               ELSE CONCAT('User-', p.id_penyewa)
           END AS nama_penyewa_asli,
           p.nomor_hp,
           -- Username dari akun user
           CASE 
               WHEN up.username IS NOT NULL AND up.username != '' AND up.username != '0' 
               THEN CONCAT('@', up.username)
               WHEN t.nama_lengkap IS NOT NULL AND t.nama_lengkap != '' AND t.nama_lengkap != '0' 
               THEN CONCAT('@', REPLACE(LOWER(t.nama_lengkap), ' ', ''))
               ELSE CONCAT('@user', p.id_penyewa)
           END AS username_penyewa,
           -- Nama penyedia dari data_toko
           COALESCE(
               NULLIF(dt.name, ''),
               NULLIF(dt.username, ''),
               CONCAT('Provider-', p.id_penyedia)
           ) as penyedia,
           p.nama_kostum,
           p.size,
           p.quantity,
           CASE 
               WHEN ti_min.earliest_date IS NOT NULL 
                    AND ti_min.earliest_date != '0000-00-00'
                    AND ti_min.earliest_date != ''
               THEN ti_min.earliest_date
               ELSE p.tanggal_mulai
           END as tanggal_mulai,
           p.tanggal_selesai,
           p.jumlah_hari,
           p.status_peminjaman,
           p.bukti_pencairan_dana,
           fc.foto_kostum,
           -- PERBAIKAN: Hitung total harga dengan handling data yang mungkin tidak lengkap
           COALESCE(
               (p.quantity * p.jumlah_hari * COALESCE(fc.harga_sewa, 50000)),
               (p.quantity * 50000)
           ) as total_harga
        FROM peminjaman p
        -- PERBAIKAN: LEFT JOIN dengan transaksi untuk data yang ada ID transaksi-nya
        LEFT JOIN transaksi t ON p.id_transaksi = t.id_transaksi
        LEFT JOIN user_profiles up ON p.id_penyewa = up.user_id
        -- JOIN untuk mendapatkan data produk dan penyedia
        LEFT JOIN form_katalog fc ON p.id_produk = fc.id
        LEFT JOIN data_toko dt ON fc.id_user = dt.id_user
        LEFT JOIN (
            SELECT 
                id_transaksi, 
                id_produk,
                MIN(
                    CASE 
                        -- Handle berbagai format tanggal
                        WHEN tanggal_peminjaman LIKE '%,%' THEN 
                            -- Jika format adalah tanggal multiple (dipisah koma), ambil tanggal pertama
                            TRIM(SUBSTRING_INDEX(tanggal_peminjaman, ',', 1))
                        WHEN tanggal_peminjaman LIKE '%|%' THEN 
                            -- Jika format menggunakan pipe, ambil bagian pertama sebelum pipe
                            TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(tanggal_peminjaman, '|', 1), ',', 1))
                        ELSE 
                            -- Jika format normal, gunakan langsung
                            tanggal_peminjaman
                    END
                ) as earliest_date
            FROM transaksi_items 
            WHERE tanggal_peminjaman IS NOT NULL 
            AND tanggal_peminjaman != ''
            AND tanggal_peminjaman != '0000-00-00'
            AND TRIM(tanggal_peminjaman) != ''
            GROUP BY id_transaksi, id_produk
        ) ti_min ON (p.id_transaksi = ti_min.id_transaksi AND p.id_produk = ti_min.id_produk)
        -- PERBAIKAN: Tampilkan semua data peminjaman, termasuk yang ID transaksi-nya '0' atau format lama
        WHERE 1=1";

$countSql = "SELECT COUNT(*) as total
        FROM peminjaman p
        LEFT JOIN transaksi t ON p.id_transaksi = t.id_transaksi
        LEFT JOIN user_profiles up ON p.id_penyewa = up.user_id
        LEFT JOIN form_katalog fc ON p.id_produk = fc.id
        LEFT JOIN data_toko dt ON fc.id_user = dt.id_user
        WHERE 1=1";

if (!empty($statusFilter)) {
    if ($statusFilter === 'proses') {
        $sql .= " AND (p.bukti_pencairan_dana IS NULL OR p.bukti_pencairan_dana = '' OR p.bukti_pencairan_dana = '0')";
        $countSql .= " AND (p.bukti_pencairan_dana IS NULL OR p.bukti_pencairan_dana = '' OR p.bukti_pencairan_dana = '0')";
    } elseif ($statusFilter === 'selesai') {
        $sql .= " AND (p.bukti_pencairan_dana IS NOT NULL AND p.bukti_pencairan_dana != '' AND p.bukti_pencairan_dana != '0')";
        $countSql .= " AND (p.bukti_pencairan_dana IS NOT NULL AND p.bukti_pencairan_dana != '' AND p.bukti_pencairan_dana != '0')";
    }
}

if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND (t.nama_lengkap LIKE '%$searchTerm%' 
              OR p.nama_penyewa LIKE '%$searchTerm%'
              OR p.id_transaksi LIKE '%$searchTerm%'
              OR p.nama_kostum LIKE '%$searchTerm%'
              OR up.username LIKE '%$searchTerm%'
              OR dt.username LIKE '%$searchTerm%')";
    $countSql .= " AND (t.nama_lengkap LIKE '%$searchTerm%' 
              OR p.nama_penyewa LIKE '%$searchTerm%'
              OR p.id_transaksi LIKE '%$searchTerm%'
              OR p.nama_kostum LIKE '%$searchTerm%'
              OR up.username LIKE '%$searchTerm%'
              OR dt.username LIKE '%$searchTerm%')";
}

$countResult = $conn->query($countSql);
$totalData = $countResult->fetch_assoc()['total'];
$totalPages = ceil($totalData / $limit);

$sql .= " ORDER BY p.tanggal_diterima DESC LIMIT $limit OFFSET $offset";

$result = $conn->query($sql);

if ($result === false) {
    die("Error executing query: " . $conn->error . "<br>Full query: " . $sql);
}

// Fungsi untuk mengambil tanggal mulai dan selesai dari string tanggal
function getDateRange($allDatesString) {
    if (empty($allDatesString)) {
        return ['tanggal_mulai' => null, 'tanggal_selesai' => null];
    }
    
    // Split berdasarkan | untuk setiap item transaksi
    $dateGroups = explode('|', $allDatesString);
    $allDates = array();
    
    foreach ($dateGroups as $dateGroup) {
        if (!empty($dateGroup)) {
            // Split berdasarkan koma untuk setiap tanggal
            $dates = explode(',', $dateGroup);
            foreach ($dates as $date) {
                $date = trim($date);
                if (!empty($date) && $date !== '') {
                    $allDates[] = $date;
                }
            }
        }
    }
    
    if (empty($allDates)) {
        return ['tanggal_mulai' => null, 'tanggal_selesai' => null];
    }
    
    // Urutkan tanggal
    sort($allDates);
    
    return [
        'tanggal_mulai' => $allDates[0],
        'tanggal_selesai' => end($allDates)
    ];
}
?>
<!DOCTYPE html>
<html lang="en" class="">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Peminjaman</title>
  <link rel="stylesheet" href="css/main.css?v=1628755089081">

<!-- CSS sama seperti sebelumnya -->
<style>
/* Styling tabel */


* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
}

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

table.peminjaman-table {
  width: 100%;
  border-collapse: collapse;
}
table.peminjaman-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
}
table.peminjaman-table tr:nth-child(even) {
  background-color: #f8fff8;
}
table.peminjaman-table tr:hover {
  background-color: #f0fdf0;
}

.navbar {
  position: fixed !important;
  top: 0 !important;
  left: 260px !important;
  right: 0 !important;
  height: 60px !important;
  background-color: white;
  border-bottom: 1px solid #e2e8f0;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
  z-index: 90;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  padding: 0 1rem;
  margin: 0 !important;
}


.navbar-end {
  display: flex;
  align-items: center;
  gap: 1rem;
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
    margin-top: 60px !important;
    margin-left: 260px;
    width: calc(100% - 260px);
    min-height: calc(100vh - 60px);
    padding: 1.5rem !important; /* Tambahkan padding yang konsisten */
    background-color: #f5f5f5;
    position: relative;
    z-index: 1;
}

#app {
  min-height: 100vh;
  position: relative;
  padding-top: 0; /* Beri padding top untuk mengkompensasi navbar fixed */
}


.card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
  border: 1px solid #e2e8f0;
  width: 100%;
  margin-bottom: 1rem;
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

body {
  margin: 0;
  padding: 0;
  overflow-x: hidden;
}

.container-fluid {
  padding: 0 !important;
  margin: 0 !important;
}

.card:first-child {
  margin-top: 0 !important;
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

.card-header-title {
    display: flex;
    align-items: center;
    gap: 8px;
}

.card-header {
  background-color: #f8fafc;
  border-bottom: 1px solid #e2e8f0;
  border-radius: 12px 12px 0 0;
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 1.25rem 2rem;
  flex-wrap: wrap;
  gap: 1rem;
}

.card-header-title {
  font-size: 1.25rem;
  font-weight: 600;
  color: #1f2937;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  flex: 1;
  min-width: 200px;
}

.dropdown-toggle:hover {
    color: #485fc7;
}

/* Search Bar Styling */
.card-header-search {
  display: flex;
  gap: 0.5rem;
  flex: 1;
  justify-content: flex-end;
  min-width: 250px;
}


.card-header-filters {
  display: flex;
  gap: 1rem;
  align-items: center;
  flex-wrap: wrap;
}

.card-info {
  background-color: #f9fafb;
  border-bottom: 1px solid #e2e8f0;
  padding: 0.75rem 1.5rem;
  display: flex;
  justify-content: flex-end;
  align-items: center;
}

.info-item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

.info-label {
  font-size: 0.875rem;
  color: #6b7280;
  font-weight: 500;
}

.info-value {
  font-size: 0.875rem;
  color: #1f2937;
  font-weight: 600;
  background-color: white;
  padding: 0.25rem 0.5rem;
  border-radius: 4px;
  border: 1px solid #d1d5db;
  min-width: 40px;
  text-align: center;
}

.filter-select {
  min-width: 180px;
  background-color: white;
  cursor: pointer;
}

.search-form {
    display: flex;
    align-items: center;
    gap: 0px;
}

.search-input {
  min-width: 250px;
}

.reset-filter {
  background-color: #6b7280;
  display: flex;
  align-items: center;
  gap: 0.25rem;
}

.reset-filter:hover {
  background-color: #4b5563;
}

.input {
  padding: 0.5rem;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  font-size: 0.875rem;
}

.button {
  padding: 0.5rem 1rem;
  background-color: #3b82f6;
  color: white;
  border: none;
  border-radius: 6px;
  cursor: pointer;
  font-size: 0.875rem;
}

.button:hover {
  background-color: #2563eb;
}


.control.has-icons-left .input {
    border-radius: 4px;
    border: 1px solid #dbdbdb;
    height: 2.5em;
    font-size: 1rem;
}

.control.has-icons-left .icon.is-left {
    color: #7a7a7a;
}

.search-form .control {
    margin-bottom: 0;
    margin-right: 8px;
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


#notifications-container::-webkit-scrollbar {
  width: 6px;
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

/* Responsive */
@media screen and (max-width: 768px) {
  .aside {
    transform: translateX(-100%);
  }
  
  .navbar {
    left: 0;
  }

  .notification.blue {
        padding: 1.25rem 1.5rem !important;
        min-height: 70px;
    }
    
    .notification.blue .icon {
        font-size: 24px !important;
        margin-right: 12px;
    }
    
    .notification.blue b {
        font-size: 24px !important;
    }

  .section.main-section {
    margin-left: 0;
    width: 100%;
    margin-top: 60px !important; /* Pastikan margin top tetap ada */
    padding: 1rem; /* Kembalikan padding */
  }
}


.table-container {
  overflow-x: auto;
  max-width: 100%;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
}

.search-form .input {
    border-radius: 4px 0 0 4px; /* Border radius hanya di kiri */
    border: 1px solid #dbdbdb;
    border-right: none; /* Hilangkan border kanan agar menyatu dengan button */
    height: 2.5em;
    font-size: 1rem;
    padding: 0 0.75em;
    min-width: 200px; /* Lebar minimum untuk input */
}

.search-form .button {
    border-radius: 0 4px 4px 0; /* Border radius hanya di kanan */
    border: 1px solid #dbdbdb;
    border-left: none; /* Hilangkan border kiri agar menyatu dengan input */
    background: #f5f5f5;
    height: 2.5em;
    transition: all 0.3s ease;
}

.search-form .button:hover {
    background: #e8e8e8;
    border-color: #b5b5b5;
}

.search-form .icon {
    color: #7a7a7a;
    cursor: pointer;
    transition: color 0.3s ease;
}

.search-form .icon:hover {
    color: #485fc7;
}

.peminjaman-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
  min-width: 1000px;
}

.peminjaman-table th,
.peminjaman-table td {
  padding: 8px 6px;
  border: 1px solid #e0e0e0;
  text-align: left;
  vertical-align: top;
  word-wrap: break-word;
}

.peminjaman-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
  font-weight: 600;
  position: sticky;
  top: 0;
  z-index: 10;
}

.detail-header {
    background-color: #e8f5e8;
    color: #2e7d2e;
    padding: 1rem;
    border-radius: 6px;
    margin-bottom: 1rem;
    text-align: center;
}

.detail-header .title {
    color: #2e7d2e !important;
    margin-bottom: 0;
}

/* Tabel detail produk */
.detail-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 0.875rem;
    min-width: 800px;
}

.detail-table th,
.detail-table td {
    padding: 8px 6px;
    border: 1px solid #e0e0e0;
    text-align: left;
    vertical-align: middle;
    word-wrap: break-word;
}

.detail-table th {
    background-color: #e8f5e8;
    color: #2e7d2e;
    font-weight: 600;
    font-size: 0.8rem;
    text-align: center;
}

.detail-table tr:nth-child(even) {
    background-color: #f8fff8;
}

.detail-table tr:hover {
    background-color: #f0fdf0;
}


/* Column widths untuk detail table */
.col-no { width: 40px; text-align: center; }
.col-id { width: 80px; text-align: center; }
.col-kostum { width: 150px; }
.col-size { width: 60px; text-align: center; }
.col-qty { width: 50px; text-align: center; }
.col-tanggal-sewa { width: 90px; text-align: center; }
.col-penyewa { width: 120px; }
.col-penyedia { width: 80px; text-align: center; }
.col-total { width: 90px; text-align: center; }
.col-tanggal-mulai { width: 90px; text-align: center; }
.col-tanggal-selesai { width: 90px; text-align: center; }
.col-detail { width: 60px; text-align: center; }
.col-status { width: 80px; text-align: center; }
.col-id-kostum { width: 80px; text-align: center; }
.col-foto { width: 80px; text-align: center; }
.col-nama-kostum { width: 200px; }
.col-penyedia { width: 100px; text-align: center; }
.col-harga { width: 100px; text-align: center; }
.col-durasi { width: 80px; text-align: center; }
.col-jumlah { width: 80px; text-align: center; }
.col-subtotal { width: 120px; text-align: center; }

/* Image dalam detail table */
.detail-table .image.is-48x48 {
    width: 80px;
    height: 80px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    background-color: #f9f9f9;
    border-radius: 4px;
    padding: 4px;
}

.detail-table .image.is-48x48 img {
    width: auto;
    height: auto;
    max-width: 72px;
    max-height: 72px;
    object-fit: contain; /* Ganti dari cover ke contain */
    border-radius: 4px;
    border: 1px solid #dbdbdb;
}

/* Perbaikan FINAL untuk gambar di detail kostum peminjaman - TIDAK TERPOTONG */
.columns .column.is-4 .image.is-256x256 {
    width: 100%;
    max-width: 100%;
    height: auto;
    margin: 0 auto;
    display: block;
    overflow: visible;
}

.columns .column.is-4 .image.is-256x256 img {
    width: 100%;
    height: auto !important;
    max-height: none !important;
    min-height: auto;
    object-fit: contain;
    border-radius: 8px;
    border: 1px solid #dbdbdb;
    background-color: #f5f5f5;
    padding: 8px;
    display: block;
}


#detail-modal .columns .column.is-4 .image.is-256x256 {
    width: 100%;
    max-width: 280px;
    height: auto;
    min-height: 200px;
    margin: 0 auto;
    display: flex;
    align-items: center;
    justify-content: center;
    overflow: visible;
    background-color: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
}


#detail-modal .columns .column.is-4 .image.is-256x256 img {
    width: auto !important;
    height: auto !important;
    max-width: 100% !important;
    max-height: 250px !important; /* Tingkatkan max-height */
    min-height: 180px;
    object-fit: contain !important;
    border-radius: 6px;
    border: 1px solid #dbdbdb;
    background-color: #f5f5f5;
    padding: 8px;
    display: block;
}

/* Pastikan container columns tidak membatasi ukuran gambar */
#detail-modal .columns {
    margin: 0 -0.75rem;
    width: 100%;
    align-items: stretch;
    min-height: 300px;
}

#detail-modal .columns .column {
    padding: 0.75rem;
    display: flex;
    flex-direction: column;
}

#detail-modal .columns .column.is-4 {
    display: flex;
    justify-content: center;
    align-items: flex-start;
    min-height: 280px; /* Tingkatkan min-height */
}

#detail-modal .columns .column.is-8 {
    min-height: 280px; /* Sesuaikan dengan column.is-4 */
}

/* Wrapper untuk figure image */
#detail-modal .columns .column.is-4 figure {
    width: 100%;
    height: 100%;
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 0;
}

/* Tags dalam detail table */
.detail-table .tag.is-small {
    font-size: 0.7rem;
    padding: 2px 6px;
    height: auto;
}

.detail-table .tag.is-light.is-success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.detail-table .tag.is-light.is-grey {
    background-color: #f8f9fa;
    color: #6c757d;
    border: 1px solid #e9ecef;
}

/* Total row styling */
.total-row th {
    background-color: #2e7d2e !important;
    color: white !important;
    font-size: 0.9rem;
    padding: 12px 6px;
}

/* Modal sizing untuk detail */
#detail-modal .modal-card {
    width: 90vw;
    max-width: 1000px;
    max-height: 95vh;
}

#detail-modal .modal-card-body {
    max-height: calc(95vh - 140px);
    overflow-y: auto;
    padding: 12rem 1.5rem 1.5rem 1.5rem; /* Tambahkan padding atas dari 2rem ke 2.5rem */
    background-color: white;
}

/* Styling khusus untuk detail-header di dalam modal */
#detail-modal .detail-header {
    background-color: #e8f5e8;
    color: #2e7d2e;
    padding: 0.75rem 1rem;
    border-radius: 6px;
    margin-bottom: 1.5rem; /* Tambahkan margin bawah lebih besar */
    margin-top: 12rem; /* Tambahkan margin atas agar turun dari top modal */
    text-align: center;
}

#detail-modal .detail-header .title {
    color: #2e7d2e !important;
    margin-bottom: 0;
    font-size: 1.1rem;
}

/* Container tabel di modal - pastikan tidak ada margin berlebih */
#detail-modal .table-container {
    margin-top: 0.5rem; /* Tambahkan sedikit margin atas */
}

/* Container gambar yang FLEKSIBEL - MENDUKUNG PORTRAIT */
#detail-modal .image-container {
    width: 100%;
    max-width: 500px;
    margin: 0 auto 1.5rem auto;
    display: flex;
    justify-content: center;
    align-items: center;
    background-color: #f9f9f9;
    border-radius: 8px;
    padding: 15px;
    border: 1px solid #e0e0e0;
    min-height: 300px;
}

/* Gambar - MENDUKUNG PORTRAIT DAN LANDSCAPE */
#detail-modal .image-container img {
    width: auto !important;
    height: auto !important;
    max-width: 100% !important;
    max-height: 600px !important;
    object-fit: contain !important;
    border-radius: 6px;
    display: block;
}

#detail-modal .modal-card-head,
#detail-modal .modal-card-foot {
    flex-shrink: 0;
}
/* Compact styling for better space usage */
.akun-info {
  font-size: 0.8rem;
}

.button.is-small {
  font-size: 0.7rem;
  padding: 4px 8px;
}

/* Mobile responsiveness */
@media screen and (max-width: 1024px) {
    #detail-modal .modal-card {
        width: 95vw;
        max-width: 900px;
        max-height: 95vh; /* Sesuaikan dengan perubahan utama */
    }
    
    #detail-modal .image-container {
        max-width: 450px;
        min-height: 250px;
    }
    
    #detail-modal .image-container img {
        max-height: 500px !important; /* Sesuaikan untuk tablet */
    }
    
    #detail-modal .columns .column.is-4 .image.is-256x256 {
        max-width: 250px;
        min-height: 180px;
    }
    
    #detail-modal .columns .column.is-4 .image.is-256x256 img {
        max-height: 180px !important;
        min-height: 130px;
    }

  .detail-table {
        font-size: 0.75rem;
        min-width: 850px;
    }
    
    .detail-table th,
    .detail-table td {
        padding: 6px 4px;
    }
    
    .detail-table .image.is-48x48 {
        width: 40px;
        height: 40px;
    }
    
    .detail-table .tag.is-small {
        font-size: 0.65rem;
        padding: 1px 4px;
    }
    
    .col-nama-kostum { width: 160px; }
    .col-size { width: 50px; }

  .peminjaman-table {
    font-size: 0.75rem;
  }
  
  .peminjaman-table th,
  .peminjaman-table td {
    padding: 6px 4px;
  }

  .card-header {
    flex-direction: column;
    align-items: stretch;
  }
  
  .card-header-title,
  .card-header-filters,
  .card-header-search {
    width: 100%;
    justify-content: flex-start;
  }
  
  .card-header-search {
    justify-content: stretch;
  }
}

@media screen and (max-width: 768px) {
      #detail-modal .modal-card {
        width: 98vw;
        max-width: 100%;
        max-height: 95vh;
    }
    
    #detail-modal .image-container {
        max-width: 100%;
        padding: 10px;
        min-height: 200px;
    }
    
    #detail-modal .image-container img {
        max-height: 400px !important; /* Sesuaikan untuk mobile */
    }
      #detail-modal .columns {
          flex-direction: column;
      }
      
      #detail-modal .columns .column.is-4 {
          width: 100%;
          min-height: 200px;
      }
      
      #detail-modal .columns .column.is-4 .image.is-256x256 {
          max-width: 220px;
          min-height: 160px;
      }
      
      #detail-modal .columns .column.is-4 .image.is-256x256 img {
          max-height: 160px !important;
          min-height: 120px;
      }
      
      #detail-modal .modal-card-body {
          padding: 1rem;
          max-height: calc(90vh - 140px);
          min-height: 400px;
      }

    .detail-table {
        font-size: 0.7rem;
        min-width: 700px;
    }
    
    .detail-header {
        padding: 0.75rem;
    }
    
    .detail-header .title {
        font-size: 1.1rem;
    }

    .modal-card-bukti {
        width: 95vw;
        margin: 0 auto;
    }
    
    .toko-info-box .columns {
        margin-bottom: 0;
    }
    
    .toko-info-box .column {
        padding: 0.5rem;
    }
}

@media screen and (max-height: 700px) {
    #detail-modal .modal-card {
        max-height: 85vh;
    }
    
    #detail-modal .modal-card-body {
        max-height: calc(85vh - 140px);
        min-height: 300px;
    }
    
    #detail-modal .image-container {
        max-height: 250px;
        min-height: 180px;
    }
    
    #detail-modal .image-container img {
        max-height: 200px !important;
        min-height: 150px;
    }
}

@media screen and (max-width: 480px) {
  .modal-card-bukti .columns.is-multiline .column.is-one-third,
  .modal-card-bukti .columns.is-multiline .column.is-half {
    width: 100%;
  }
  
  .upload-area {
    min-height: 80px; /* Diperkecil lebih lanjut */
    padding: 0.75rem 0.5rem; /* Diperkecil lebih lanjut */
  }
  
  .upload-area .icon.is-large {
    font-size: 1.5rem; /* Diperkecil lebih lanjut */
  }
  
  .upload-area p {
    font-size: 0.875rem; /* Diperkecil lebih lanjut */
    margin-bottom: 0.125rem; /* Diperkecil lebih lanjut */
  }
  
  .upload-area .help {
    font-size: 0.75rem; /* Diperkecil lebih lanjut */
  }
}

/* Loading animation */
.mdi-spin {
    animation: spin 1s linear infinite;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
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

.admin-container {
  display: flex;
  justify-content: space-between;
  align-items: center;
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

#notification-dropdown .navbar-dropdown {
  border-top: 2px solid #485fc7;
  box-shadow: 0 8px 16px rgba(10, 10, 10, 0.1);
}

.notification-loading {
  text-align: center;
  padding: 20px;
  color: #666;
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

.tag.is-returned {
    background-color: #8e44ad;
    color: white;
}

.tag.is-completed {
    background-color: #27ae60;
    color: white;
}

.col-bukti { 
  width: 120px; 
  text-align: center; 
}

.col-bukti .buttons {
  display: flex;
  flex-direction: column;
  gap: 2px;
  align-items: center;
}

.col-bukti .button {
  min-width: 70px;
}

/* Modal untuk upload bukti */
.modal-card-bukti {
  width: 500px;
  max-width: 90vw;
}

.modal-card-bukti .modal-card-body {
  padding: 1rem;
}

/* Styling untuk informasi toko */
.modal-card-bukti .notification {
  padding: 1rem; /* Diperkecil dari 1.25rem */
  border-radius: 6px;
  margin-bottom: 1rem; /* Diperkecil dari 1.5rem */
}

.modal-card-bukti .columns {
  margin-bottom: 0.5rem;
}

.modal-card-bukti .column {
  padding: 0.25rem;
}

.modal-card-bukti .field {
  margin-bottom: 0.5rem;
}

.modal-card-bukti .label.is-small {
  font-size: 0.8rem;
  margin-bottom: 0.25rem;
}

.modal-card-bukti .input.is-static {
  background-color: #f5f5f5;
  border-color: #dbdbdb;
  color: #363636;
  cursor: default;
  font-size: 0.875rem;
  padding: 0.5em 0.75em;
}

.upload-area {
  border: 2px dashed #dbdbdb;
  border-radius: 6px;
  padding: 1.5rem; /* Diperkecil dari 2rem */
  text-align: center;
  background-color: #fafafa;
  transition: all 0.3s ease;
  cursor: pointer;
  min-height: 120px; /* Diperkecil dari 150px */
  display: flex;
  align-items: center;
  justify-content: center;
}

/* Icon upload - DIKECILKAN */
.upload-area .icon.is-large {
  font-size: 2rem; /* Diperkecil dari mdi-48px */
}

.upload-area .mdi-48px {
  font-size: 2rem; /* Diperkecil */
}

.upload-area:hover {
  border-color: #485fc7;
  background-color: #f0f8ff;
}

.upload-area.drag-over {
  border-color: #485fc7;
  background-color: #f0f8ff;
}

#upload-content {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.75rem;
}

#upload-content p {
  margin-bottom: 0.25rem;
}

.file-input-wrapper {
  position: relative;
  overflow: hidden;
  display: inline-block;
}

.file-input {
  position: absolute;
  left: -9999px;
}

.preview-container {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.75rem; /* Diperkecil dari 1rem */
  padding: 0.75rem; /* Diperkecil dari 1rem */
}

.preview-image {
  max-width: 100px; /* Diperkecil dari 120px */
  max-height: 100px; /* Diperkecil dari 120px */
  border-radius: 6px;
  border: 1px solid #dbdbdb;
  object-fit: cover;
}

/* Modal View Bukti - DIKECILKAN */
#view-bukti-modal .modal-card {
  width: 500px; /* Diperkecil */
  max-width: 90vw;
}

#view-bukti-modal .modal-card-body {
  padding: 1rem; /* Diperkecil */
}

#view-bukti-modal img {
  max-width: 100%;
  max-height: 400px; /* Diperkecil dari 500px */
  border-radius: 6px;
}

.file-info {
  flex: 1;
  text-align: left;
}

.file-info p {
  margin-bottom: 0.5rem;
}

.toko-info-box {
    background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
    border-left: 4px solid #28a745;
    border-radius: 6px;
    margin-bottom: 1.5rem;
}

.toko-info-title {
    color: #28a745 !important;
    margin-bottom: 1rem !important;
    display: flex;
    align-items: center;
    gap: 8px;
}

.toko-info-field {
    margin-bottom: 0.5rem;
}

.toko-info-field .label {
    color: #6c757d;
    font-size: 0.8rem;
    margin-bottom: 0.25rem;
}

.toko-info-value {
    background-color: white;
    padding: 0.5rem;
    border-radius: 4px;
    border: 1px solid #dee2e6;
    font-weight: 500;
    min-height: 2rem;
    display: flex;
    align-items: center;
}

/* Responsive untuk modal bukti */
@media screen and (max-width: 768px) {
    .modal-card-bukti {
        width: 95vw;
        margin: 0 auto;
    }

    .modal-card-bukti .modal-card-body {
      padding: 0.75rem;
    }
    
    .modal-card-bukti .columns.is-multiline .column {
      padding: 0.15rem;
    }
    
    .upload-area {
      padding: 1rem 0.75rem; /* Diperkecil lebih lanjut */
      min-height: 100px; /* Diperkecil lebih lanjut */
    }
    
    .preview-container {
      flex-direction: column;
      text-align: center;
      gap: 0.5rem; /* Diperkecil lebih lanjut */
      padding: 0.5rem; /* Diperkecil lebih lanjut */
    }
    
    .file-info {
      text-align: center;
    }
    
    .toko-info-box .columns {
      margin-bottom: 0;
    }
    
    .toko-info-box .column {
      padding: 0.25rem; /* Diperkecil lebih lanjut */
    }
}

.tag.is-proses {
    background-color: #ff9800;
    color: white;
}

.filter-container {
  display: flex;
  align-items: center;
}

.filter-container .field.is-grouped {
  margin-bottom: 0;
}

.filter-container .select.is-small select {
  border-radius: 4px;
  border: 1px solid #dbdbdb;
  height: 2.25em;
  font-size: 0.875rem;
  padding: 0 2.5em 0 0.75em;
  background-color: white;
}

.filter-container .select.is-small::after {
  border-color: #3273dc;
}

/* Responsive filter */
@media screen and (max-width: 768px) {
  .card-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  
  .card-header-title {
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 10px;
  }
  
  .filter-container {
    margin-left: 0 !important;
  }
  
  .card-header-search {
      padding-right: 0;
      width: 100%;
  }
  
  .search-form {
      width: 100%;
  }
  
  .search-form .input {
      flex: 1;
      min-width: 150px;
  }
  
  .search-form .control {
      margin-right: 4px; /* Kurangi jarak di mobile */
  }
}

@media screen and (max-width: 480px) {
    #detail-modal .modal-card {
        width: 98vw;
    }
    
    #detail-modal .image-container {
        max-width: 280px;
        padding: 10px;
    }
    
    #detail-modal .image-container img {
        max-height: 300px !important;
    }

    #detail-modal .modal-card-body {
        min-height: 350px;
    }

  .card-header-title {
    flex-direction: column;
    align-items: flex-start;
  }
  
  .filter-container {
    align-self: stretch;
  }
  
  .filter-container .select.is-small {
    width: 100%;
  }
  
  .filter-container .select.is-small select {
    width: 100%;
  }

  .search-form {
      flex-direction: row; /* Pastikan tetap sejajar */
  }
  
  .search-form .input {
      min-width: 120px;
  }

  .notification.blue {
        padding: 1rem 1.25rem !important;
        min-height: 60px;
        text-align: center;
    }
    
    .notification.blue .flex {
        justify-content: center !important;
    }
    
    .notification.blue .icon {
        font-size: 22px !important;
        margin-right: 10px;
    }
    
    .notification.blue b {
        font-size: 22px !important;
    }
}

.tag.is-info.is-small,
.tag.is-primary.is-small {
    background-color: transparent !important;
    border: none !important;
    padding: 0 !important;
    height: auto !important;
    font-size: inherit !important;
}

.peminjaman-table .tag {
    background-color: transparent !important;
    border: none !important;
    padding: 0 !important;
    height: auto !important;
    font-size: inherit !important;
}

/* Pastikan warna font untuk status tetap terlihat */
.status-proses {
    color: #b38b00 !important;
    font-weight: 500;
}

.status-selesai {
    color: #2e7d32 !important;
    font-weight: 500;
}

.aside {
  position: fixed;
  top: 0;
  left: 0;
  width: 260px;
  height: 100vh;
  background-color: #2d3748;
  color: white;
  z-index: 100; /* Pastikan sidebar di atas konten lain */
}

.aside-tools {
  padding: 1rem;
  border-bottom: 1px solid #4a5568;
}

.notification.blue {
    background: linear-gradient(135deg, #209cee 0%, #1081d6 100%) !important;
    border: none !important;
    border-radius: 8px !important;
    padding: 1.5rem 2rem !important;
    margin: 0 0 1.5rem 0 !important;
    box-shadow: 0 4px 12px rgba(32, 156, 238, 0.3);
    min-height: 80px; /* Tinggi minimum */
    display: flex;
    align-items: center;
}

.notification.blue .flex {
    width: 100%;
    align-items: center !important;
}

.notification.blue .icon {
    color: white !important;
    margin-right: 15px;
    font-size: 28px !important;
}

.notification.blue b {
    color: white !important;
    font-size: 28px !important;
    font-weight: 700;
    text-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
}

.detail-table td:first-child {
  width: 40%;
  font-weight: 600;
}

.detail-table td:last-child {
  width: 60%;
}

.detail-table .image.is-256x256 {
  width: 100%;
  max-width: 250px;
  height: auto;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: center;
}

.detail-table .image.is-256x256 img {
  width: auto;
  height: auto;
  max-width: 100%;
  max-height: 200px;
  object-fit: contain;
  border-radius: 6px;
  border: 1px solid #dbdbdb;
  background-color: #f5f5f5;
  padding: 8px;
}

#detail-modal .detail-table .tag.is-light,
#detail-modal .detail-table .tag.is-info,
#detail-modal .detail-table .tag.is-primary,
#detail-modal .detail-table .tag.is-success,
#detail-modal .detail-table .tag.is-warning {
    background-color: transparent !important;
    border: none !important;
    padding: 0 !important;
    color: #1f2937 !important; /* Warna font gelap agar mudah dibaca */
    font-weight: 500;
}

.pagination {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 0.5rem;
  flex-wrap: wrap;
  margin: 1.5rem 0;
}

.pagination-previous,
.pagination-next {
  display: inline-flex;
  align-items: center;
  gap: 0.25rem;
  padding: 0.5rem 1rem;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
  background-color: white;
  color: #363636;
  text-decoration: none;
  font-size: 0.875rem;
  transition: all 0.2s ease;
  cursor: pointer;
}

.pagination-previous:not([disabled]):hover,
.pagination-next:not([disabled]):hover {
  border-color: #485fc7;
  background-color: #f5f5f5;
  color: #485fc7;
}

.pagination-previous .icon,
.pagination-next .icon {
  display: flex;
  align-items: center;
  justify-content: center;
}

.pagination-link {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.5em;
  height: 2.5em;
  padding: 0.25rem 0.5rem;
  border: 1px solid #dbdbdb;
  border-radius: 6px;
  background-color: white;
  color: #363636;
  text-decoration: none;
  font-size: 0.875rem;
  transition: all 0.2s ease;
  cursor: pointer;
}

.pagination-link:hover {
  border-color: #b5b5b5;
  background-color: #f5f5f5;
  color: #363636;
}

.pagination-link.is-current {
  background-color: #485fc7;
  border-color: #485fc7;
  color: #fff;
  font-weight: 600;
}

.pagination-link.is-current:hover {
  background-color: #3e50b4;
  border-color: #3e50b4;
}

.pagination-ellipsis {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-width: 2.5em;
  height: 2.5em;
  color: #b5b5b5;
  pointer-events: none;
}

.pagination-list {
  display: flex;
  align-items: center;
  gap: 0.25rem;
  list-style: none;
  margin: 0;
  padding: 0;
  flex-wrap: wrap;
  justify-content: center;
}

.pagination-list li {
  margin: 0;
  padding: 0;
}

@media screen and (max-width: 768px) {
  .pagination {
    flex-direction: column;
    gap: 1rem;
  }
  
  .pagination-previous,
  .pagination-next {
    width: 100%;
    justify-content: center;
  }
  
  .pagination-list {
    margin-top: 0;
  }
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

<!-- Navbar sama seperti sebelumnya -->
<nav class="navbar">
    <div class="navbar-end">
      <!-- Notifikasi -->
      <div class="navbar-item has-dropdown" id="notification-dropdown">
        <a href="#" onclick="toggleNotifications(event)">
           <span class="icon" style="position: relative;">
          🔔
          <span class="notification-badge" id="notification-badge" style="<?php echo $unreadCount > 0 ? 'display: flex;' : 'display: none;'; ?>"><?php echo $unreadCount; ?></span>
        </a>
        <div id="notification-menu">
          <div class="notification-header">
            Notifikasi Baru
            <button class="button is-small is-text" onclick="markAllAsRead(event)" style="float: right; font-size: 0.8rem; color: #485fc7;">
              Tandai semua dibaca
            </button>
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
      
      <!-- Profile -->
      <div class="navbar-item has-dropdown is-hoverable">
        <a class="navbar-link">
          <span class="icon-text">
            <span class="icon">
              <i class="mdi mdi-account-circle"></i>
            </span>
            <span>Admin</span>
          </span>
        </a>
        <div class="navbar-dropdown is-right">
          <a class="navbar-item">
            <span class="icon"><i class="mdi mdi-account"></i></span>
            Profil Saya
          </a>
          <a class="navbar-item">
            <span class="icon"><i class="mdi mdi-cog"></i></span>
            Pengaturan
          </a>
          <hr class="navbar-divider">
          <a class="navbar-item" href="login.php">
            <span class="icon"><i class="mdi mdi-logout"></i></span>
            Keluar
          </a>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- KONTEN UTAMA PEMINJAMAN -->
<section class="section main-section" style="margin-top: -580px !important; padding-top: 0 !important;">
  <div class="container-fluid" style="padding: 1rem; margin: 0;">
    <div class="notification blue" style="margin: 0 0 1rem 0 !important;">
      <div class="flex flex-col md:flex-row items-center justify-between space-y-3 md:space-y-0">
        <div>
          <span class="icon" style="font-size:25px"><i class="mdi mdi-calendar-clock"></i></span>
          <b style="font-size : 25px">Data Peminjaman</b>
        </div>
      </div>
    </div>

    <div class="card has-table" style="margin-top: 0 !important;">
      <header class="card-header">
        <div class="card-header-title">
          <span class="icon"><i class="mdi mdi-calendar-range"></i></span>
          <span>Daftar Peminjaman</span>
          <!-- Filter Status -->
          <div class="card-header-filters">
            <div class="filter-container">
              <div class="field is-grouped">
                <div class="control">
                  <div class="select is-small">
                    <select id="status-filter" onchange="filterByStatus()">
                      <option value="">Semua Status</option>
                      <option value="proses">Proses</option>
                      <option value="selesai">Selesai</option>
                    </select>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <div class="card-header-search">
            <form method="GET" action="peminjaman.php" class="search-form">
                <div class="control">
                    <input class="input" type="text" name="search" placeholder="Cari peminjaman..." value="<?= htmlspecialchars($search) ?>">
                </div>
                <button type="submit" class="button is-light"> <!-- PERBAIKAN: Hapus "search-input" dari class -->
                    <span class="icon">
                        <i class="mdi mdi-magnify"></i>
                    </span>
                </button>
                <!-- PERBAIKAN: Tambahkan input hidden untuk mempertahankan parameter status saat search -->
                <?php if (!empty($statusFilter)): ?>
                    <input type="hidden" name="status" value="<?= htmlspecialchars($statusFilter) ?>">
                <?php endif; ?>
            </form>
        </div>
        </div>
      </header>

      <div class="card-content">
        <div class="table-container">
          <table class="peminjaman-table">
            <thead>
              <tr>
                <th class="col-no">No</th>
                <th class="col-id">ID Transaksi</th>
                <th class="col-kostum">Nama Kostum</th>
                <th class="col-size">Size</th>
                <th class="col-qty">Qty</th>
                <th class="col-tanggal-sewa">Tanggal Sewa</th>
                <th class="col-penyewa">Penyewa</th>
                <th class="col-penyedia">Penyedia</th>
                <th class="col-total">Total</th>
                <th class="col-tanggal-mulai">Tanggal Mulai</th>
                <th class="col-tanggal-selesai">Tanggal Selesai</th>
                <th class="col-detail">Detail</th>
                <th class="col-status">Status</th>
                <th class="col-bukti">Bukti</th>
              </tr>
            </thead>
            <tbody>
              <?php
              if ($result && $result->num_rows > 0):
                  $counter = $offset + 1;
                  while ($row = $result->fetch_assoc()): 
                    $tanggalMulai = $row['tanggal_mulai'] ? date('d/m/Y', strtotime($row['tanggal_mulai'])) : '-';
                    $tanggalSelesai = $row['tanggal_selesai'] ? date('d/m/Y', strtotime($row['tanggal_selesai'])) : '-';
                    $tanggalSewa = $row['tanggal_sewa'] ? date('d/m/Y H:i', strtotime($row['tanggal_sewa'])) : '-';

                    // PERBAIKAN: Handle ID transaksi dengan format berbeda
                    $idTransaksi = $row['id_transaksi'];
                    $isValidTransactionId = !empty($idTransaksi) && $idTransaksi !== '0';
                    
                    // Karena sekarang data ditampilkan per kostum, tombol detail akan menampilkan detail kostum spesifik ini
                    $idPeminjaman = $row['id_peminjaman'];
                    $canShowDetail = !empty($idPeminjaman);
              ?>
                      <tr>
                          <td><?= $counter++; ?></td>
                          <td><small><?= htmlspecialchars($idTransaksi); ?></small></td>
                          <td>
                            <strong title="<?= htmlspecialchars($row['nama_kostum']); ?>">
                              <?= htmlspecialchars(substr($row['nama_kostum'], 0, 20)); ?><?= strlen($row['nama_kostum']) > 20 ? '...' : ''; ?>
                            </strong>
                          </td>
                          <td><span class="tag is-light is-small"><?= htmlspecialchars($row['size'] ?: '-'); ?></span></td>
                          <td><span style="color: #3e8ed0; font-weight: 500;"><?= $row['quantity']; ?></span></td>
                          <td>
                              <small>
                                  <?php 
                                  // PERBAIKAN: Format tanggal dari data yang sudah diambil dari transaksi
                                  if (!empty($row['tanggal_sewa']) && $row['tanggal_sewa'] != '0000-00-00') {
                                      echo date('d/m/Y', strtotime($row['tanggal_sewa']));
                                  } else {
                                      echo '-';
                                  }
                                  ?>
                              </small>
                          </td>
                          <td>
                            <div class="akun-info">
                              <span class="username" title="<?= htmlspecialchars($row['nama_penyewa_asli']); ?>">
                                <strong><?= htmlspecialchars(substr($row['nama_penyewa_asli'], 0, 15)); ?><?= strlen($row['nama_penyewa_asli']) > 15 ? '...' : ''; ?></strong>
                              </span>
                              <span style="color: #3e8ed0; font-weight: 500;" title="<?= htmlspecialchars($row['username_penyewa']); ?>">
                                  <?= htmlspecialchars(substr($row['username_penyewa'], 0, 12)); ?><?= strlen($row['username_penyewa']) > 12 ? '...' : ''; ?>
                              </span>
                            </div>
                          </td>
                          <td>
                            <span style="color: #485fc7; font-weight: 500;" title="<?= htmlspecialchars($row['penyedia']); ?>">
                                @<?= htmlspecialchars(substr($row['penyedia'] ?: 'Unknown', 0, 10)); ?><?= strlen($row['penyedia'] ?: '') > 10 ? '...' : ''; ?>
                            </span>
                          </td>
                          <td><small>Rp <?= number_format($row['total_harga'], 0, ',', '.'); ?></small></td>
                          <td><small><?= formatTanggal($row['tanggal_mulai']); ?></small></td>
                          <td><small><?= formatTanggal($row['tanggal_selesai']); ?></small></td>
                          <td>
                            <?php if ($canShowDetail): ?>
                            <button class="button is-small is-primary view-detail" 
                                    data-id="<?= htmlspecialchars($idPeminjaman); ?>"
                                    data-type="peminjaman"
                                    data-provider="<?= htmlspecialchars($row['penyedia']); ?>"
                                    title="Lihat Detail Kostum: <?= htmlspecialchars($row['nama_kostum']); ?>">
                                <span class="icon"><i class="mdi mdi-eye"></i></span>
                            </button>
                            <?php else: ?>
                            <span class="tag is-light is-small" title="Detail tidak tersedia">
                              <i class="mdi mdi-eye-off"></i> N/A
                            </span>
                            <?php endif; ?>
                          </td>
                          <td>
                            <?php
                            // PERBAIKAN: Status berdasarkan bukti_pencairan_dana - HILANGKAN BACKGROUND, SESUAIKAN WARNA FONT
                            if (empty($row['bukti_pencairan_dana']) || $row['bukti_pencairan_dana'] === '' || $row['bukti_pencairan_dana'] === null) {
                                // Jika bukti_pencairan_dana kosong/NULL -> status 'proses'
                                $statusColor = 'color: #b38b00; font-weight: 500;'; // Warna kuning tua
                                $statusText = 'Proses';
                            } else {
                                // Jika bukti_pencairan_dana ada isinya -> status 'selesai'
                                $statusColor = 'color: #2e7d32; font-weight: 500;'; // Warna hijau tua
                                $statusText = 'Selesai';
                            }
                            ?>
                            <span style="<?php echo $statusColor; ?>">
                                <?php echo $statusText; ?>
                            </span>
                          </td>
                          <td class="col-bukti">
                            <?php if (!empty($row['bukti_pencairan_dana'])): ?>
                                <button class="button is-small is-success" onclick="viewBukti('<?= htmlspecialchars($row['bukti_pencairan_dana']) ?>')">
                                  <span class="icon is-small">
                                    <i class="mdi mdi-eye"></i>
                                  </span>
                                  <span>Lihat</span>
                                </button>
                            <?php else: ?>
                              <button class="button is-small is-primary" onclick="uploadBukti('<?= $row['id_peminjaman'] ?>')">
                                <span class="icon is-small">
                                  <i class="mdi mdi-upload"></i>
                                </span>
                                <span>Upload</span>
                              </button>
                            <?php endif; ?>
                          </td>
                      </tr>
                  <?php endwhile; else: ?>
                      <tr>
                          <td colspan="10" style="text-align: center; padding: 20px;">
                              <?php if ($result === false): ?>
                                  Terjadi kesalahan dalam mengambil data.
                              <?php else: ?>
                                  Belum ada data peminjaman. Transaksi akan muncul di sini setelah divalidasi di halaman Transaksi.
                              <?php endif; ?>
                          </td>
                      </tr>
              <?php endif; ?>
          </tbody>
          </table>

          <!-- Pagination -->
          <?php if ($totalPages > 1): ?>
          <div style="margin-top: 0rem; padding: 0rem 0;">
            <nav class="pagination is-centered" role="navigation" aria-label="pagination">
              <!-- Previous Button -->
              <?php if ($page > 1): ?>
                <a class="pagination-previous" 
                  href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : '' ?>">
                    <span class="icon"><i class="mdi mdi-chevron-left"></i></span>
                    <span>Sebelumnya</span>
                </a>
              <?php else: ?>
                  <a class="pagination-previous" disabled style="pointer-events: none; opacity: 0.5;">
                      <span class="icon"><i class="mdi mdi-chevron-left"></i></span>
                      <span>Sebelumnya</span>
                  </a>
              <?php endif; ?>
              
              <!-- Next Button -->
              <?php if ($page < $totalPages): ?>
                  <a class="pagination-next" 
                    href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : '' ?>">
                      <span>Selanjutnya</span>
                      <span class="icon"><i class="mdi mdi-chevron-right"></i></span>
                  </a>
              <?php else: ?>
                  <a class="pagination-next" disabled style="pointer-events: none; opacity: 0.5;">
                      <span>Selanjutnya</span>
                      <span class="icon"><i class="mdi mdi-chevron-right"></i></span>
                  </a>
              <?php endif; ?>
              
              <!-- Page Numbers -->
              <ul class="pagination-list">
                  <?php
                  // Tampilkan maksimal 7 halaman
                  $startPage = max(1, $page - 3);
                  $endPage = min($totalPages, $page + 3);
                  
                  // Halaman pertama
                  if ($startPage > 1): ?>
                      <li><a class="pagination-link" href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : '' ?>">1</a></li>
                      <?php if ($startPage > 2): ?>
                          <li><span class="pagination-ellipsis">&hellip;</span></li>
                      <?php endif; ?>
                  <?php endif; ?>
                  
                  <!-- Halaman tengah -->
                  <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                      <li>
                          <a class="pagination-link <?= $i == $page ? 'is-current' : '' ?>" 
                            href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : '' ?>">
                              <?= $i ?>
                          </a>
                      </li>
                  <?php endfor; ?>
                  
                  <!-- Halaman terakhir -->
                  <?php if ($endPage < $totalPages): ?>
                      <?php if ($endPage < $totalPages - 1): ?>
                          <li><span class="pagination-ellipsis">&hellip;</span></li>
                      <?php endif; ?>
                      <li><a class="pagination-link" href="?page=<?= $totalPages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?><?= !empty($statusFilter) ? '&status=' . urlencode($statusFilter) : '' ?>"><?= $totalPages ?></a></li>
                  <?php endif; ?>
              </ul>
            </nav>
            
            <!-- Info Pagination -->
            <div style="text-align: center; margin-top: 1rem; color: #7a7a7a; font-size: 0.875rem;">
                Menampilkan <?= min($offset + 1, $totalData) ?> - <?= min($offset + $limit, $totalData) ?> dari <?= $totalData ?> data
                <?php if (!empty($search)): ?>
                    <br><small>Hasil pencarian untuk: "<?= htmlspecialchars($search) ?>"</small>
                <?php endif; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>

        </div>
      </div>
    </div>
  </div>
</section>

<!-- Modal Detail Peminjaman -->
<div id="detail-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-package-variant"></i></span>
        Detail Peminjaman
      </p>
      <button class="delete" aria-label="close"></button>
    </header>
    <section class="modal-card-body">
      <div id="detail-content">
        <div class="has-text-centered">
          <span class="icon is-large">
            <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
          </span>
          <p>Memuat detail peminjaman...</p>
        </div>
      </div>
    </section>
    <footer class="modal-card-foot">
      <button class="button" onclick="closeModal()">Tutup</button>
    </footer>
  </div>
</div>

<div id="upload-bukti-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card modal-card-bukti">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon">
          <i class="mdi mdi-upload"></i>
        </span>
        Upload Bukti Pencairan Dana
      </p>
      <button class="delete" aria-label="close" onclick="closeUploadBuktiModal()"></button>
    </header>
    <section class="modal-card-body">
      <!-- Informasi Toko Penyedia -->
      <div class="notification is-light" style="margin-bottom: 1.5rem;">
        <h6 class="title is-6" style="margin-bottom: 1rem;">
          <span class="icon">
            <i class="mdi mdi-store"></i>
          </span>
          Informasi Toko Penyedia
        </h6>
        
        <div class="columns is-multiline">
          <div class="column is-half">
            <div class="field">
              <label class="label is-small">Username Toko</label>
              <div class="control">
                <input class="input is-static" type="text" id="toko-username" value="Memuat..." readonly>
              </div>
            </div>
          </div>
          <div class="column is-half">
            <div class="field">
              <label class="label is-small">Nama Toko</label>
              <div class="control">
                <input class="input is-static" type="text" id="toko-name" value="Memuat..." readonly>
              </div>
            </div>
          </div>
        </div>
        
        <div class="field">
          <label class="label is-small">
            <span class="icon is-small">
              <i class="mdi mdi-bank"></i>
            </span>
            Informasi Rekening
          </label>
          <div class="columns is-multiline">
            <div class="column is-one-third">
              <div class="field">
                <label class="label is-small">Bank</label>
                <div class="control">
                  <input class="input is-static" type="text" id="toko-bank" value="-" readonly>
                </div>
              </div>
            </div>
            <div class="column is-one-third">
              <div class="field">
                <label class="label is-small">No. Rekening</label>
                <div class="control">
                  <input class="input is-static" type="text" id="toko-account" value="-" readonly>
                </div>
              </div>
            </div>
            <div class="column is-one-third">
              <div class="field">
                <label class="label is-small">Atas Nama</label>
                <div class="control">
                  <input class="input is-static" type="text" id="toko-holder" value="-" readonly>
                </div>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <!-- Form Upload -->
      <form id="upload-bukti-form" enctype="multipart/form-data">
        <input type="hidden" id="id_peminjaman" name="id_peminjaman">
        
        <div class="field">
          <label class="label">Pilih File Bukti Pencairan</label>
          <div class="control">
            <div class="upload-area" id="upload-area" onclick="document.getElementById('bukti-file').click()">
              <div id="upload-content">
                <span class="icon is-large">
                  <i class="mdi mdi-cloud-upload mdi-48px"></i>
                </span>
                <p><strong>Klik untuk memilih file</strong> atau drag & drop di sini</p>
                <p class="help">Format yang didukung: JPG, PNG, PDF (Max: 5MB)</p>
              </div>
              <div id="preview-container" class="preview-container" style="display: none;">
                <img id="preview-image" class="preview-image" style="display: none;">
                <div class="file-info">
                  <p id="file-name" class="has-text-weight-semibold"></p>
                  <p id="file-size" class="help"></p>
                  <button type="button" class="button is-small is-danger" onclick="removeFile()">
                    <span class="icon is-small">
                      <i class="mdi mdi-close"></i>
                    </span>
                    <span>Hapus</span>
                  </button>
                </div>
              </div>
            </div>
            <input type="file" id="bukti-file" name="bukti_file" accept=".jpg,.jpeg,.png,.pdf" onchange="previewFile(this)" style="display: none;">
          </div>
        </div>
      </form>
    </section>
    <footer class="modal-card-foot">
      <button class="button is-success" onclick="submitBukti()">
        <span class="icon">
          <i class="mdi mdi-upload"></i>
        </span>
        <span>Upload Bukti</span>
      </button>
      <button class="button" onclick="closeUploadBuktiModal()">Batal</button>
    </footer>
  </div>
</div>

<!-- Modal View Bukti -->
<div id="view-bukti-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon">
          <i class="mdi mdi-file-image"></i>
        </span>
        Bukti Pencairan Dana
      </p>
      <button class="delete" aria-label="close" onclick="closeViewBuktiModal()"></button>
    </header>
    <section class="modal-card-body">
      <div class="has-text-centered">
        <div id="bukti-content"></div>
      </div>
    </section>
    <footer class="modal-card-foot">
      <button class="button" onclick="closeViewBuktiModal()">Tutup</button>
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

function highlightUpcomingRentals() {
  const rows = document.querySelectorAll('table tbody tr');
  
  rows.forEach(row => {
    const statusCell = row.querySelector('td:last-child'); // Status column
    if (statusCell && statusCell.textContent.includes('Aktif')) {
      // Highlight baris peminjaman yang aktif
      row.style.backgroundColor = '#e3f2fd';
      row.style.border = '2px solid #2196f3';
      row.style.transition = 'all 0.3s ease';
      
      // Tambahkan badge "CEKSEGERA"
      const firstCell = row.querySelector('td:first-child');
      if (firstCell && !firstCell.querySelector('.check-badge')) {
        const badge = document.createElement('span');
        badge.className = 'tag is-info is-small check-badge';
        badge.style.marginLeft = '5px';
        badge.textContent = 'CEK SEGERA';
        firstCell.appendChild(badge);
      }
      
      // Hilangkan highlight setelah 10 detik
      setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.border = '';
        
        // Hilangkan badge setelah 30 detik
        setTimeout(() => {
          const badge = row.querySelector('.check-badge');
          if (badge) {
            badge.remove();
          }
        }, 30000);
      }, 10000);
    }
  });
}

document.addEventListener('DOMContentLoaded', function() {
  console.log('DOM loaded, setting up event listeners...');
  
  const detailButtons = document.querySelectorAll('.view-detail');
  console.log('Found detail buttons:', detailButtons.length);
  
  detailButtons.forEach(button => {
    button.addEventListener('click', function() {
      const id = this.getAttribute('data-id');
      const type = this.getAttribute('data-type');
      const provider = this.getAttribute('data-provider');
      
      if (type === 'peminjaman') {
        showDetailModalPeminjaman(id, provider);
      } else {
        showDetailModal(id, provider);
      }
    });
  });

  document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notification-dropdown');
    if (!dropdown.contains(event.target) && notificationDropdownVisible) {
      closeNotifications();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
      closeNotifications();
    }
  });
  
  // Event listener untuk menutup modal
  const modal = document.getElementById('detail-modal');
  const modalBackground = modal.querySelector('.modal-background');
  const deleteButton = modal.querySelector('.delete');
  
  modalBackground.addEventListener('click', closeModal);
  deleteButton.addEventListener('click', closeModal);
  
  // ESC key untuk menutup modal
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
    }
  });
});

function showDetailModal(idTransaksi, provider = null) {
  console.log('showDetailModal called with:', { idTransaksi, provider, type: typeof idTransaksi });

  const modal = document.getElementById('detail-modal');
  const content = modal.querySelector('#detail-content');

  if (!idTransaksi || idTransaksi === '0' || idTransaksi === 0 || idTransaksi === '' || idTransaksi === 'undefined') {
    content.innerHTML = `
      <div class="notification is-danger">
        <p><strong>Error:</strong> ID transaksi tidak valid</p>
        <p><small>ID yang diterima: "${idTransaksi}" (type: ${typeof idTransaksi})</small></p>
        <p><small>Silakan refresh halaman dan coba lagi</small></p>
      </div>
    `;
    modal.classList.add('is-active');
    return;
  }
  
  // Reset content
  content.innerHTML = `
    <div class="has-text-centered">
      <span class="icon is-large">
        <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
      </span>
      <p>Memuat detail peminjaman...</p>
      <p><small>ID Transaksi: ${idTransaksi}</small></p>
    </div>
  `;
  
  // Show modal
  modal.classList.add('is-active');
  
  // Ambil detail produk tanpa filter provider (agar tidak error/kosong)
  const idTransaksiString = String(idTransaksi).trim();
  let url = `get_detail_produk.php?id_transaksi=${encodeURIComponent(idTransaksi)}`;
  
  console.log('Fetching URL:', url);

  fetch(url)
    .then(response => {
      console.log('Response status:', response.status);
      return response.text();
    })
    .then(text => {
      console.log('Response text (first 200 chars):', text.substring(0, 200));
      
      // Cek jika response bukan JSON
      if (text.trim().startsWith('<') || text.includes('Parse error') || text.includes('Fatal error')) {
        throw new Error('Server returned HTML/PHP error instead of JSON');
      }
      
      let data;
      try {
        data = JSON.parse(text);
      } catch (parseError) {
        console.error('JSON Parse Error:', parseError);
        content.innerHTML = `
          <div class="notification is-danger">
            <p><strong>Parse Error:</strong> Response bukan JSON valid</p>
            <p><small>URL: ${url}</small></p>
            <p><small>ID Transaksi: ${idTransaksiString}</small></p>
            <pre style="font-size: 12px; max-height: 200px; overflow: auto; background: #f5f5f5; padding: 10px; border-radius: 4px;">${text.substring(0, 500)}</pre>
          </div>
        `;
        return;
      }
      
      console.log('Parsed data:', data);
      
      if (data.success) {
        displayPeminjamanDetails(data.products, idTransaksiString, content, null);
      } else {
        content.innerHTML = `
          <div class="notification is-danger">
            <p><strong>Error:</strong> ${data.message}</p>
            <p><small>URL: ${url}</small></p>
            <p><small>ID Transaksi: ${idTransaksiString}</small></p>
            ${data.debug_info ? `<pre style="font-size: 0.8rem; margin-top: 10px; background: #f5f5f5; padding: 10px; border-radius: 4px;">${JSON.stringify(data.debug_info, null, 2)}</pre>` : ''}
          </div>
        `;
      }
    })
    .catch(error => {
      console.error('Fetch error:', error);
      content.innerHTML = `
        <div class="notification is-danger">
          <p><strong>Network Error:</strong> ${error.message}</p>
          <p><small>URL: ${url}</small></p>
          <p><small>ID Transaksi: ${idTransaksiString}</small></p>
          <p><small>Periksa console browser untuk detail error</small></p>
        </div>
      `;
    });
}

function uploadBukti(idPeminjaman) {
  console.log('Upload bukti dipanggil dengan ID:', idPeminjaman);
  
  // Validate ID
  if (!idPeminjaman || idPeminjaman === '' || idPeminjaman === 'undefined' || idPeminjaman === 'null') {
    console.error('ID peminjaman tidak valid:', idPeminjaman);
    alert('ID peminjaman tidak valid');
    return;
  }
  
  // Set id peminjaman
  document.getElementById('id_peminjaman').value = idPeminjaman;
  
  // Reset form
  document.getElementById('upload-bukti-form').reset();
  document.getElementById('upload-content').style.display = 'flex';
  document.getElementById('preview-container').style.display = 'none';
  
  // Set loading state untuk informasi toko
  document.getElementById('toko-username').value = 'Memuat...';
  document.getElementById('toko-name').value = 'Memuat...';
  document.getElementById('toko-bank').value = 'Memuat...';
  document.getElementById('toko-account').value = 'Memuat...';
  document.getElementById('toko-holder').value = 'Memuat...';
  
  // Show modal first
  document.getElementById('upload-bukti-modal').classList.add('is-active');
  
  // Construct URL
  const url = `get_toko_info.php?id_peminjaman=${encodeURIComponent(idPeminjaman)}`;
  console.log('Fetching data from:', url);
  
  // Fetch data toko
  fetch(url)
    .then(response => {
      console.log('Response status:', response.status);
      return response.json();
    })
    .then(data => {
      console.log('Data received:', data);
      
      if (data.success) {
        // Update informasi toko di modal
        document.getElementById('toko-username').value = data.username || '-';
        document.getElementById('toko-name').value = data.name || '-';
        document.getElementById('toko-bank').value = data.bank_name || '-';
        document.getElementById('toko-account').value = data.account_number || '-';
        document.getElementById('toko-holder').value = data.account_holder || '-';
      } else {
        console.error('Error from server:', data.message);
        // Set error message
        document.getElementById('toko-username').value = 'Error: ' + data.message;
        document.getElementById('toko-name').value = 'Error loading data';
        document.getElementById('toko-bank').value = '-';
        document.getElementById('toko-account').value = '-';
        document.getElementById('toko-holder').value = '-';
      }
    })
    .catch(error => {
      console.error('Fetch error:', error);
      // Set error message
      document.getElementById('toko-username').value = 'Network Error';
      document.getElementById('toko-name').value = 'Failed to load';
      document.getElementById('toko-bank').value = '-';
      document.getElementById('toko-account').value = '-';
      document.getElementById('toko-holder').value = '-';
    });
}

// Modifikasi fungsi submitBukti untuk mengubah tombol setelah upload berhasil:
function submitBukti() {
  const form = document.getElementById('upload-bukti-form');
  const formData = new FormData(form);
  const fileInput = document.getElementById('bukti-file');
  
  if (!fileInput.files[0]) {
    alert('Silakan pilih file terlebih dahulu.');
    return;
  }
  
  // Show loading
  const submitBtn = event.target;
  const originalText = submitBtn.innerHTML;
  submitBtn.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span><span>Uploading...</span>';
  submitBtn.disabled = true;
  
  fetch('upload_bukti_pencairan.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      alert('Bukti berhasil diupload!');
      closeUploadBuktiModal();
      location.reload(); // Refresh halaman untuk memperbarui tampilan tombol
    } else {
      alert('Error: ' + (data.message || 'Gagal upload bukti'));
    }
  })
  .catch(error => {
    console.error('Error:', error);
    alert('Terjadi kesalahan saat upload');
  })
  .finally(() => {
    submitBtn.innerHTML = originalText;
    submitBtn.disabled = false;
  });
}


function displayPeminjamanDetails(products, idTransaksi, content, provider = null) {
  console.log('Displaying products:', products);
  console.log('ID Transaksi:', idTransaksi, 'Type:', typeof idTransaksi);
  console.log('Provider filter:', provider);
  
  if (!products || products.length === 0) {
    content.innerHTML = `
      <div class="notification is-warning">
        <p><strong>Tidak ada produk ditemukan untuk peminjaman ini</strong></p>
        <p><small>ID Transaksi: ${idTransaksi} (Format: ${typeof idTransaksi === 'string' && /^[A-Z]{3}[0-9]{3}$/.test(idTransaksi) ? 'Valid' : 'Invalid'})</small></p>
        ${provider ? `<p><small>Provider Filter: ${provider}</small></p>` : ''}
        <p><small>Kemungkinan penyebab:</small></p>
        <ul style="margin-left: 20px; font-size: 0.9rem;">
          <li>Data belum tersinkronisasi dari transaksi ke peminjaman</li>
          <li>Transaksi belum divalidasi</li>
          <li>Data masih dalam tahap pending</li>
          <li>Format ID transaksi tidak sesuai (harus ABC123)</li>
        </ul>
      </div>
    `;
    return;
  }
  
  // Filter produk berdasarkan provider jika ada
  let filteredProducts = products;
  if (provider && provider !== 'Unknown' && provider !== '') {
    filteredProducts = products.filter(product => 
      product.penyedia === provider || 
      product.penyedia.includes(provider) ||
      provider.includes(product.penyedia)
    );
  }
  
  let html = `
    <div class="table-container">
      ${provider ? `<h5 class="title is-6 mb-3 has-text-primary">Detail untuk Penyedia: @${provider}</h5>` : ''}
      <div class="notification is-info is-light mb-3">
        <p><strong>Info:</strong> Menampilkan ${filteredProducts.length} dari ${products.length} produk</p>
        <p><small>ID Transaksi: ${idTransaksi} (Format: ${typeof idTransaksi === 'string' && /^[A-Z]{3}[0-9]{3}$/.test(idTransaksi) ? 'Valid String ID' : 'Legacy/Invalid Format'})</small></p>
        ${products.length > 0 && products[0].source ? `<p><small>Data source: ${products[0].source}</small></p>` : ''}
      </div>
      <table class="detail-table">
        <thead>
          <tr>
            <th class="col-no">No</th>
            <th class="col-id-kostum">ID Kostum</th>
            <th class="col-foto">Foto</th>
            <th class="col-nama-kostum">Nama Kostum</th>
            <th class="col-size">Size</th>
            <th class="col-penyedia">Penyedia</th>
            <th class="col-harga">Harga/Hari</th>
            <th class="col-durasi">Durasi</th>
            <th class="col-jumlah">Jumlah</th>
            <th class="col-subtotal">Subtotal</th>
          </tr>
        </thead>
        <tbody>
  `;
  
  let grandTotal = 0;
  
  filteredProducts.forEach((product, index) => {
    const subtotal = parseFloat(product.total || 0);  // GANTI dengan product.total
    grandTotal += subtotal;

    let fotoSrc = 'images/no-image.png'; // default
    if (product.foto && product.foto !== 'images/no-image.png') {
      // Jika foto sudah mengandung path lengkap bibong/foto_kostum/, gunakan langsung
      if (product.foto.includes('bibong/foto_kostum/')) {
        fotoSrc = product.foto;
      } else {
        // Jika belum, tambahkan path bibong/foto_kostum/
        fotoSrc = `bibong/foto_kostum/${product.foto}`;
      }
    }
    
    html += `
      <tr>
        <td class="has-text-centered">${index + 1}</td>
        <td class="has-text-centered"><small>#${product.id_kostum || 'N/A'}</small></td>
        <td class="has-text-centered">
          ${product.foto && product.foto !== 'images/no-image.png' ? `
            <figure class="image is-48x48">
              <img src="${fotoSrc}" 
                   alt="${product.nama_kostum || 'No Name'}" 
                   style="object-fit: cover; border-radius: 4px; border: 1px solid #dbdbdb;"
                   onerror="this.src='images/no-image.png';">
            </figure>
          ` : `
            <span class="tag is-light is-grey is-small">No Image</span>
          `}
        </td>
        <td>
          <strong>${product.nama_kostum || 'Nama tidak tersedia'}</strong>
        </td>
        <td class="has-text-centered">
          <span class="tag is-light is-info is-small">${product.size || 'Tidak ada size'}</span>
        </td>
        <td class="has-text-centered">
          <div class="akun-info">
            <span class="username">${product.penyedia || 'Unknown'}</span>
          </div>
        </td>
        <td class="has-text-centered">
          <small>Rp ${parseInt(product.harga_per_hari || 0).toLocaleString('id-ID')}</small>
        </td>
        <td class="has-text-centered">
          <small>${product.durasi || 'Tidak ada tanggal'}</small>
        </td>
        <td class="has-text-centered">
          <span class="tag is-light is-success is-small">${product.jumlah || 1}</span>
        </td>
        <td class="has-text-centered">
          <small><strong>Rp ${subtotal.toLocaleString('id-ID')}</strong></small>
        </td>
      </tr>
    `;
  });
  
  html += `
        </tbody>
        <tfoot>
          <tr class="total-row">
            <th colspan="9" class="has-text-right has-text-weight-bold">Total${provider ? ' untuk @' + provider : ''}:</th>
            <th class="has-text-success has-text-weight-bold">
              Rp ${grandTotal.toLocaleString('id-ID')}
            </th>
          </tr>
        </tfoot>
      </table>
    </div>
  `;
  
  content.innerHTML = html;
}

function formatDateRange(dateString) {
  if (!dateString) return 'Tidak ada tanggal';
  
  const dates = dateString.split(',');
  if (dates.length === 0) return 'Tidak ada tanggal';
  
  if (dates.length === 1) {
    return formatDate(dates[0]);
  } else {
    const firstDate = formatDate(dates[0]);
    const lastDate = formatDate(dates[dates.length - 1]);
    return `${firstDate} s/d ${lastDate} (${dates.length} hari)`;
  }
}

function formatDate(dateString) {
  const date = new Date(dateString);
  const options = { 
    year: 'numeric', 
    month: 'short', 
    day: 'numeric',
    timeZone: 'Asia/Jakarta'
  };
  return date.toLocaleDateString('id-ID', options);
}

function showDetailModalPeminjaman(idPeminjaman, provider = null) {
  console.log('showDetailModalPeminjaman called with:', { idPeminjaman, provider });

  const modal = document.getElementById('detail-modal');
  const content = modal.querySelector('#detail-content');

  if (!idPeminjaman || idPeminjaman === '0' || idPeminjaman === 0 || idPeminjaman === '' || idPeminjaman === 'undefined') {
    content.innerHTML = `
      <div class="notification is-danger">
        <p><strong>Error:</strong> ID peminjaman tidak valid</p>
        <p><small>ID yang diterima: "${idPeminjaman}" (type: ${typeof idPeminjaman})</small></p>
        <p><small>Silakan refresh halaman dan coba lagi</small></p>
      </div>
    `;
    modal.classList.add('is-active');
    return;
  }
  
  // Reset content
  content.innerHTML = `
    <div class="has-text-centered">
      <span class="icon is-large">
        <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
      </span>
      <p>Memuat detail kostum...</p>
    </div>
  `;
  
  modal.classList.add('is-active');
  
  // Panggil endpoint baru untuk detail peminjaman spesifik
  const url = `get_detail_peminjaman.php?id_peminjaman=${encodeURIComponent(idPeminjaman)}`;
  console.log('Fetching from URL:', url);
  
  fetch(url)
    .then(response => {
      console.log('Response received, status:', response.status);
      if (!response.ok) {
        throw new Error(`HTTP ${response.status}: ${response.statusText}`);
      }
      return response.text();
    })
    .then(text => {
      console.log('Raw response:', text);
      const data = JSON.parse(text);
      console.log('Parsed data:', data);
      
      if (data.success) {
        displayPeminjamanDetailKostum(data.kostum, content);
      } else {
        content.innerHTML = `
          <div class="notification is-danger">
            <p><strong>Error:</strong> ${data.message}</p>
            <p><small>URL: ${url}</small></p>
            <p><small>ID Peminjaman: ${idPeminjaman}</small></p>
            ${data.debug_info ? `<pre style="font-size: 0.8rem; margin-top: 10px; background: #f5f5f5; padding: 10px; border-radius: 4px;">${JSON.stringify(data.debug_info, null, 2)}</pre>` : ''}
          </div>
        `;
      }
    })
    .catch(error => {
      console.error('Fetch error:', error);
      content.innerHTML = `
        <div class="notification is-danger">
          <p><strong>Network Error:</strong> ${error.message}</p>
          <p><small>URL: ${url}</small></p>
          <p><small>ID Peminjaman: ${idPeminjaman}</small></p>
          <p><small>Periksa console browser untuk detail error</small></p>
        </div>
      `;
    });
}

function displayPeminjamanDetailKostum(kostum, content) {
  console.log('Displaying kostum detail:', kostum);
  
  if (!kostum) {
    content.innerHTML = `
      <div class="notification is-warning">
        <p><strong>Detail kostum tidak ditemukan</strong></p>
      </div>
    `;
    return;
  }

  // Format tanggal mulai dan selesai
  const tanggalMulai = kostum.tanggal_mulai ? new Date(kostum.tanggal_mulai).toLocaleDateString('id-ID') : '-';
  const tanggalSelesai = kostum.tanggal_selesai ? new Date(kostum.tanggal_selesai).toLocaleDateString('id-ID') : '-';
  
  // Default foto jika tidak ada - pastikan path benar
  let fotoPath = 'images/no-image.png';
  if (kostum.foto && kostum.foto !== '' && kostum.foto !== 'images/no-image.png') {
    // Jika foto sudah mengandung path lengkap, gunakan langsung
    if (kostum.foto.includes('bibong/foto_kostum/') || kostum.foto.includes('http')) {
      fotoPath = kostum.foto;
    } else {
      // Jika belum, tambahkan path yang benar
      fotoPath = `bibong/foto_kostum/${kostum.foto}`;
    }
  }
  
  content.innerHTML = `
    <div class="detail-header">
      <h2 class="title is-4">Detail Kostum Peminjaman</h2>
    </div>
    
    <div class="table-container">
      <table class="table is-fullwidth detail-table">
        <tbody>
          <tr>
            <td style="width: 40%;"><strong>Nama Kostum</strong></td>
            <td style="width: 60%;">${kostum.nama_kostum}</td>
          </tr>
          <tr>
            <td><strong>Foto Kostum</strong></td>
            <td>
              <div style="display: flex; align-items: center; justify-content: flex-start;">
                <img src="${fotoPath}" 
                     alt="${kostum.nama_kostum}" 
                     onerror="this.src='images/no-image.png'"
                     style="max-width: 120px; max-height: 120px; object-fit: contain; border: 1px solid #dbdbdb; border-radius: 4px; padding: 4px; background-color: #f9f9f9;">
              </div>
            </td>
          </tr>
          <tr>
            <td><strong>Size</strong></td>
            <td><span class="tag is-light">${kostum.size || '-'}</span></td>
          </tr>
          <tr>
            <td><strong>Quantity</strong></td>
            <td><span class="tag is-info">${kostum.quantity}</span></td>
          </tr>
          <tr>
            <td><strong>Penyedia</strong></td>
            <td><span class="tag is-primary">@${kostum.penyedia}</span></td>
          </tr>
          <tr>
            <td><strong>Penyewa</strong></td>
            <td>
              <strong>${kostum.nama_penyewa}</strong><br>
              <small>${kostum.username_penyewa}</small><br>
            </td>
          </tr>
          <tr>
            <td><strong>Periode Sewa</strong></td>
            <td>
              <strong>${tanggalMulai} s/d ${tanggalSelesai}</strong><br>
              <small>(${kostum.jumlah_hari} hari)</small>
            </td>
          </tr>
          <tr>
            <td><strong>Harga Sewa</strong></td>
            <td>Rp ${new Intl.NumberFormat('id-ID').format(kostum.harga_sewa || 0)} / ${kostum.jumlah_hari_produk || 1} hari</td>
          </tr>
          <tr>
            <td><strong>Total Harga</strong></td>
            <td><strong>Rp ${new Intl.NumberFormat('id-ID').format(kostum.total_harga || 0)}</strong></td>
          </tr>
          <tr>
            <td><strong>Status</strong></td>
            <td>
              <span class="tag ${kostum.bukti_pencairan_dana && kostum.bukti_pencairan_dana !== '' ? 'is-success' : 'is-warning'}">
                ${kostum.bukti_pencairan_dana && kostum.bukti_pencairan_dana !== '' ? 'Selesai' : 'Proses'}
              </span>
            </td>
          </tr>
          <tr>
            <td><strong>Tanggal Diterima</strong></td>
            <td>${kostum.tanggal_diterima ? new Date(kostum.tanggal_diterima).toLocaleDateString('id-ID') + ' ' + new Date(kostum.tanggal_diterima).toLocaleTimeString('id-ID') : '-'}</td>
          </tr>
        </tbody>
      </table>
    </div>
  `;
}

function uploadBukti(idPeminjaman) {
  console.log('Upload bukti dipanggil dengan ID:', idPeminjaman);
  
  // Validate ID
  if (!idPeminjaman || idPeminjaman === '' || idPeminjaman === 'undefined' || idPeminjaman === 'null') {
    console.error('ID peminjaman tidak valid:', idPeminjaman);
    alert('ID peminjaman tidak valid');
    return;
  }
  
  // Set id peminjaman
  document.getElementById('id_peminjaman').value = idPeminjaman;
  
  // Reset form
  document.getElementById('upload-bukti-form').reset();
  document.getElementById('upload-content').style.display = 'flex';
  document.getElementById('preview-container').style.display = 'none';
  
  // Set loading state untuk informasi toko
  document.getElementById('toko-username').value = 'Memuat...';
  document.getElementById('toko-name').value = 'Memuat...';
  document.getElementById('toko-bank').value = 'Memuat...';
  document.getElementById('toko-account').value = 'Memuat...';
  document.getElementById('toko-holder').value = 'Memuat...';
  
  // Show modal first
  document.getElementById('upload-bukti-modal').classList.add('is-active');
  
  // Construct URL
  const url = `get_toko_info.php?id_peminjaman=${encodeURIComponent(idPeminjaman)}`;
  console.log('Fetching data from:', url);
  
  // Fetch data toko
  fetch(url)
    .then(response => {
      console.log('Response status:', response.status);
      return response.json();
    })
    .then(data => {
      console.log('Data received:', data);
      
      if (data.success) {
        // Update informasi toko di modal
        document.getElementById('toko-username').value = data.username || '-';
        document.getElementById('toko-name').value = data.name || '-';
        document.getElementById('toko-bank').value = data.bank_name || '-';
        document.getElementById('toko-account').value = data.account_number || '-';
        document.getElementById('toko-holder').value = data.account_holder || '-';
      } else {
        console.error('Error from server:', data.message);
        // Set error message
        document.getElementById('toko-username').value = 'Error: ' + data.message;
        document.getElementById('toko-name').value = 'Error loading data';
        document.getElementById('toko-bank').value = '-';
        document.getElementById('toko-account').value = '-';
        document.getElementById('toko-holder').value = '-';
      }
    })
    .catch(error => {
      console.error('Fetch error:', error);
      // Set error message
      document.getElementById('toko-username').value = 'Network Error';
      document.getElementById('toko-name').value = 'Failed to load';
      document.getElementById('toko-bank').value = '-';
      document.getElementById('toko-account').value = '-';
      document.getElementById('toko-holder').value = '-';
    });
}

function closeUploadBuktiModal() {
  document.getElementById('upload-bukti-modal').classList.remove('is-active');
}

function removeFile() {
  const fileInput = document.getElementById('bukti-file');
  const uploadContent = document.getElementById('upload-content');
  const previewContainer = document.getElementById('preview-container');
  
  // Reset file input
  fileInput.value = '';
  
  // Show upload content, hide preview
  uploadContent.style.display = 'flex';
  previewContainer.style.display = 'none';
}

function previewFile(input) {
  const file = input.files[0];
  if (!file) return;
  
  // Validate file size (5MB)
  if (file.size > 5 * 1024 * 1024) {
    alert('Ukuran file terlalu besar. Maksimal 5MB.');
    input.value = '';
    return;
  }
  
  // Validate file type
  const allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'application/pdf'];
  if (!allowedTypes.includes(file.type)) {
    alert('Format file tidak didukung. Gunakan JPG, PNG, atau PDF.');
    input.value = '';
    return;
  }
  
  document.getElementById('upload-content').style.display = 'none';
  document.getElementById('preview-container').style.display = 'block';
  document.getElementById('file-name').textContent = file.name;
  
  if (file.type.startsWith('image/')) {
    const reader = new FileReader();
    reader.onload = function(e) {
      document.getElementById('preview-image').src = e.target.result;
      document.getElementById('preview-image').style.display = 'block';
    };
    reader.readAsDataURL(file);
  } else {
    document.getElementById('preview-image').style.display = 'none';
  }
}

function submitBukti() {
  const form = document.getElementById('upload-bukti-form');
  const formData = new FormData(form);
  const fileInput = document.getElementById('bukti-file');
  
  if (!fileInput.files[0]) {
    alert('Silakan pilih file terlebih dahulu.');
    return;
  }
  
  // Show loading
  const submitBtn = event.target;
  const originalText = submitBtn.innerHTML;
  submitBtn.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span><span>Uploading...</span>';
  submitBtn.disabled = true;
  
  fetch('upload_bukti_pencairan.php', {
    method: 'POST',
    body: formData
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      alert('Bukti berhasil diupload!');
      closeUploadBuktiModal();
      location.reload(); // Refresh halaman
    } else {
      alert('Error: ' + (data.message || 'Gagal upload bukti'));
    }
  })
  .catch(error => {
    console.error('Error:', error);
    alert('Terjadi kesalahan saat upload');
  })
  .finally(() => {
    submitBtn.innerHTML = originalText;
    submitBtn.disabled = false;
  });
}

function viewBukti(filePath) {
  const modal = document.getElementById('view-bukti-modal');
  const content = document.getElementById('bukti-content');
  
  const fileExtension = filePath.split('.').pop().toLowerCase();
  
  if (['jpg', 'jpeg', 'png', 'gif'].includes(fileExtension)) {
    content.innerHTML = `<img src="${filePath}" alt="Bukti Pencairan" style="max-width: 100%; max-height: 500px; border-radius: 6px;">`;
  } else if (fileExtension === 'pdf') {
    content.innerHTML = `
      <div>
        <p class="has-text-centered mb-4">
          <span class="icon is-large">
            <i class="mdi mdi-file-pdf mdi-48px has-text-danger"></i>
          </span>
        </p>
        <p class="has-text-centered">
          <a href="${filePath}" target="_blank" class="button is-primary">
            <span class="icon"><i class="mdi mdi-open-in-new"></i></span>
            <span>Buka PDF</span>
          </a>
        </p>
      </div>
    `;
  } else {
    content.innerHTML = '<p class="has-text-centered">Format file tidak dapat ditampilkan</p>';
  }
  
  modal.classList.add('is-active');
}

function closeViewBuktiModal() {
  document.getElementById('view-bukti-modal').classList.remove('is-active');
}

// Drag & Drop functionality
document.addEventListener('DOMContentLoaded', function() {
  const uploadArea = document.getElementById('upload-area');
  const fileInput = document.getElementById('bukti-file');
  
  if (uploadArea) {
    uploadArea.addEventListener('dragover', function(e) {
      e.preventDefault();
      uploadArea.classList.add('drag-over');
    });
    
    uploadArea.addEventListener('dragleave', function(e) {
      e.preventDefault();
      uploadArea.classList.remove('drag-over');
    });
    
    uploadArea.addEventListener('drop', function(e) {
      e.preventDefault();
      uploadArea.classList.remove('drag-over');
      
      const files = e.dataTransfer.files;
      if (files.length > 0) {
        fileInput.files = files;
        previewFile(fileInput);
      }
    });
  }
});

function closeModal() {
  document.querySelectorAll('.modal').forEach(modal => {
    modal.classList.remove('is-active');
  });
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
    e.stopPropagation();
    item.classList.toggle('is-active');
  });
});

function filterByStatus() {
  const statusFilter = document.getElementById('status-filter').value;
  const currentUrl = new URL(window.location.href);
  
  // Update atau hapus parameter status
  if (statusFilter && statusFilter !== '') {
    currentUrl.searchParams.set('status', statusFilter);
  } else {
    currentUrl.searchParams.delete('status');
  }
  
  // Redirect ke URL baru dengan parameter filter
  window.location.href = currentUrl.toString();
}

// PERBAIKAN: Set filter value on page load
document.addEventListener('DOMContentLoaded', function() {
  const urlParams = new URLSearchParams(window.location.search);
  const statusParam = urlParams.get('status');
  const statusFilter = document.getElementById('status-filter');
  
  if (statusParam && statusFilter) {
    statusFilter.value = statusParam;
  }
  
  // Debug: log parameter untuk testing (hapus setelah fix)
  console.log('Status filter dari URL:', statusParam);
});
</script>

<!-- FOOTER SAMA DENGAN tabless.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>

<?php $conn->close(); ?>