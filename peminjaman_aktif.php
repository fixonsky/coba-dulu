

<?php

// File: peminjaman_aktif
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

function updateStatusPeminjamanAktif($conn) {
    // Update status berdasarkan pesanan yang terkait
    $updateSql = "UPDATE peminjaman_aktif pa
                  INNER JOIN pesanan p ON pa.id_pesanan = p.id_pesanan
                  SET pa.status = CASE 
                      WHEN p.status = 'accepted' THEN 'Diterima Penyedia'
                      WHEN p.status = 'pesanan_diterima_penyewa' THEN 'Konfirmasi Diterima'
                      ELSE pa.status
                  END
                  WHERE p.id_pesanan IS NOT NULL 
                  AND pa.status != CASE 
                      WHEN p.status = 'accepted' THEN 'Diterima Penyedia'
                      WHEN p.status = 'pesanan_diterima_penyewa' THEN 'Konfirmasi Diterima'
                      ELSE pa.status
                  END";
    
    $result = $conn->query($updateSql);
    if ($result === false) {
        error_log("Error updating status peminjaman aktif: " . $conn->error);
    }
    
    // Hapus data duplikat berdasarkan id_pesanan (pastikan hanya 1 data per id_pesanan)
    $cleanupSql = "DELETE pa1 FROM peminjaman_aktif pa1
                   INNER JOIN peminjaman_aktif pa2 
                   WHERE pa1.id_peminjaman_aktif < pa2.id_peminjaman_aktif 
                   AND pa1.id_pesanan = pa2.id_pesanan";
    
    $cleanupResult = $conn->query($cleanupSql);
    if ($cleanupResult === false) {
        error_log("Error cleaning up duplicate peminjaman_aktif: " . $conn->error);
    }
    
    return $result;
}

// Panggil fungsi update status sebelum mengambil data
updateStatusPeminjamanAktif($conn);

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
$filterStatus = isset($_GET['status']) ? $_GET['status'] : '';

// Query untuk mengambil data peminjaman dari transaksi yang sudah divalidasi
$sql = "SELECT 
           pa.id_peminjaman_aktif as id_peminjaman,
           pa.id_transaksi,
           pa.tanggal_diterima as tanggal_sewa,
           -- Nama penyewa dari user_profiles atau transaksi
           CASE 
               WHEN up.name IS NOT NULL AND up.name != '' THEN up.name
               WHEN t.nama_lengkap IS NOT NULL AND t.nama_lengkap != '' THEN t.nama_lengkap
               ELSE CONCAT('User-', pa.id_penyewa)
           END AS nama_penyewa_asli,
           pa.nomor_hp,
           -- Username dari user_profiles
           CASE 
               WHEN up.username IS NOT NULL AND up.username != '' THEN CONCAT('@', up.username)
               WHEN ak.email IS NOT NULL THEN ak.email
               ELSE CONCAT('@user', pa.id_penyewa)
           END AS username_penyewa,
           -- Nama penyedia dari data_toko
           COALESCE(
               dt.username,
               dt.name,
               CONCAT('Provider-', pa.id_penyedia)
           ) as penyedia,
           pa.nama_kostum,
           pa.size,
           pa.quantity,
           COALESCE(
               ti_min.tanggal_mulai_terawal,
               pa.tanggal_mulai
           ) as tanggal_mulai,
           pa.tanggal_selesai,
           pa.jumlah_hari,
           CASE 
              WHEN pa.tanggal_selesai < CURDATE() 
              THEN CONCAT(
                  CASE 
                      WHEN pa.status IS NOT NULL AND pa.status != '' 
                      THEN pa.status
                      WHEN pa.status_peminjaman IS NOT NULL AND pa.status_peminjaman != '' 
                      THEN pa.status_peminjaman
                      WHEN p.status = 'accepted' 
                      THEN 'Diterima Penyedia'
                      WHEN p.status = 'pesanan_diterima_penyewa'
                      THEN 'Konfirmasi Diterima'
                      ELSE 'belum ada status'
                  END,
                  ' - telat dikembalikan ', 
                  DATEDIFF(CURDATE(), pa.tanggal_selesai), 
                  ' hari'
              )
              WHEN pa.status IS NOT NULL AND pa.status != '' 
              THEN pa.status
              WHEN pa.status_peminjaman IS NOT NULL AND pa.status_peminjaman != '' 
              THEN pa.status_peminjaman
              WHEN p.status = 'accepted' 
              THEN 'Diterima Penyedia'
              WHEN p.status = 'pesanan_diterima_penyewa'
              THEN 'Konfirmasi Diterima'
              ELSE 'belum ada status'
          END as status_peminjaman,
           pa.bukti,
           pa.keterangan,
           pa.id_pesanan,
           -- Total dari transaksi_items
           COALESCE(ti.subtotal, 0) as total_harga
        FROM peminjaman_aktif pa
        LEFT JOIN transaksi t ON pa.id_transaksi = t.id_transaksi
        LEFT JOIN akun_toko ak ON pa.id_penyewa = ak.id
        LEFT JOIN user_profiles up ON pa.id_penyewa = up.user_id
        LEFT JOIN pesanan p ON pa.id_pesanan = p.id_pesanan
        LEFT JOIN data_toko dt ON pa.id_penyedia = dt.id_user
        LEFT JOIN transaksi_items ti ON pa.id_transaksi = ti.id_transaksi AND pa.id_pesanan = (
            SELECT p2.id_pesanan FROM pesanan p2 
            WHERE p2.id_transaksi = pa.id_transaksi 
            AND p2.id_produk = ti.id_produk 
            LIMIT 1
        )

        LEFT JOIN (
            SELECT 
                ti_sub.id_transaksi,
                MIN(STR_TO_DATE(SUBSTRING_INDEX(SUBSTRING_INDEX(ti_sub.tanggal_peminjaman, ',', 1), '|', 1), '%Y-%m-%d')) as tanggal_mulai_terawal
            FROM transaksi_items ti_sub
            WHERE ti_sub.tanggal_peminjaman IS NOT NULL 
            AND ti_sub.tanggal_peminjaman != ''
            GROUP BY ti_sub.id_transaksi
        ) ti_min ON pa.id_transaksi = ti_min.id_transaksi

        WHERE (ti.status_item NOT IN ('costume_returned', 'customer_returned') OR ti.status_item IS NULL)
        AND p.id_pesanan IS NOT NULL
        GROUP BY pa.id_pesanan";


if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND (t.nama_lengkap LIKE '%$searchTerm%' 
              OR up.name LIKE '%$searchTerm%'
              OR pa.nama_kostum LIKE '%$searchTerm%' 
              OR pa.id_transaksi LIKE '%$searchTerm%'
              OR dt.name LIKE '%$searchTerm%'
              OR dt.username LIKE '%$searchTerm%'
              OR pa.nomor_hp LIKE '%$searchTerm%'
              OR pa.size LIKE '%$searchTerm%'
              OR pa.quantity LIKE '%$searchTerm%'
              OR pa.status LIKE '%$searchTerm%'
              OR pa.status_peminjaman LIKE '%$searchTerm%'
              OR p.status LIKE '%$searchTerm%')";
}

if (!empty($filterStatus)) {
    $statusTerm = $conn->real_escape_string($filterStatus);
    if ($statusTerm === 'Diterima Penyedia') {
        $sql .= " AND p.status = 'accepted'";
    } elseif ($statusTerm === 'Konfirmasi Diterima') {
        $sql .= " AND p.status = 'pesanan_diterima_penyewa'";
    } elseif ($statusTerm === 'Telat Dikembalikan') {
        $sql .= " AND pa.tanggal_selesai < CURDATE()";
    }
}


if (!empty($filterStatus) && $filterStatus === 'Telat Dikembalikan') {
    $sql .= " ORDER BY DATEDIFF(CURDATE(), pa.tanggal_selesai) ASC, pa.tanggal_diterima DESC";
} else {
    $sql .= " ORDER BY pa.tanggal_diterima DESC";
}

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

.navbar-brand {
  padding-left: 20px;
}

.navbar-end {
  display: flex;
  align-items: center;
  gap: 1rem;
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
  margin-left: 260px !important;
  margin-top: 60px !important;
  padding: 1rem !important;
  width: calc(100% - 260px) !important;
  min-height: calc(100vh - 60px) !important;
  transition: margin-left 0.3s ease;
  position: relative;
  z-index: 1;
}

.navbar.is-fixed-top {
  position: fixed !important;
  top: 0 !important;
  left: 260px !important;
  right: 0 !important;
  height: 60px !important;
  z-index: 90 !important;
  transition: left 0.3s ease;
  background-color: white;
  border-bottom: 1px solid #e2e8f0;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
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
  overflow-x: hidden;
  margin: 0;
  padding: 0;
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

.card-header-title {
  margin: 0;
  display: flex;
  align-items: center;
  gap: 8px;
  height: 100%;
}

.card-header-title .select.is-small select {
    font-size: 0.75rem;
    height: 2em;
    padding: 0 2em 0 0.5em;
    min-width: 160px; /* Diperbesar untuk menampung "Telat Dikembalikan" */
}

.card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 20px;
    flex-wrap: wrap;
    gap: 10px;
}

.card-header-content {
  display: flex;
  justify-content: space-between;
  align-items: center;
  width: 100%;
  flex-wrap: wrap;
  gap: 15px;
}

.card-header-left {
  display: flex;
  align-items: center;
  gap: 15px;
  height: 100%;
}


@media screen and (max-width: 768px) {
    .card-header {
        flex-direction: column;
        align-items: stretch;
    }
    
    .card-header-title {
        justify-content: center;
        margin-bottom: 10px;
    }

    .card-header-content {
        flex-direction: column;
        align-items: stretch;
        gap: 10px;
    }
    
    .card-header-left {
        justify-content: space-between;
        flex-wrap: wrap;
    }
    
    .card-header-search {
        margin-left: 0;
        width: 100%;
    }
    
    .search-form .field.has-addons {
        justify-content: center;
    }
    
    .search-form .control {
        flex-grow: 1;
    }
    
    .search-form .input {
        width: 100%;
    }

    .section.main-section {
      margin-left: 0 !important;
      width: 100% !important;
      padding: 0.5rem !important;
    }
    
    .navbar.is-fixed-top {
      left: 0 !important;
    }
    
    .aside {
      transform: translateX(-100%);
    }
    
    .aside.is-expanded {
      transform: translateX(0);
    }
}

.card.has-table {
  margin-bottom: 0;
  border-radius: 6px;
  overflow: hidden;
  margin-top: 0;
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
    display: flex;
    align-items: center;
    height: 100%;
}

.field.has-addons {
    display: flex;
    align-items: center;
    margin-bottom: 0;
}

.control.has-icons-left {
    position: relative;
}

.control.has-icons-left .input {
    padding-left: 2.5em;
}

.card-header-title,
.filter-section,
.card-header-search {
    align-items: center;
    display: flex;
}

.search-form {
    display: flex;
    align-items: center;
    height: 100%;
}

.select.is-small {
    display: flex;
    align-items: center;
}

.select.is-small select {
    margin: 0;
}

.card-header-title span,
.select.is-small select,
.input,
.button {
    line-height: 1.5;
}

/* Icon alignment */
.card-header-title .icon {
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
    position: absolute;
    left: 0;
    top: 50%;
    transform: translateY(-50%);
    z-index: 4;
    color: #7a7a7a;
    pointer-events: none;
}

/* Pastikan icon terlihat jelas */
.control.has-icons-left .icon.is-left .mdi {
    font-size: 1rem;
}

/* Hover effect untuk search */
.control.has-icons-left .input:focus + .icon.is-left {
    color: #485fc7;
}

.table-container {
  border-radius: 6px;
  overflow: hidden;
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
  margin-bottom: 1.5rem;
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
  min-width: 1200px;
}

.detail-table th,
.detail-table td {
  padding: 10px 8px;
  border: 1px solid #e0e0e0;
  text-align: center;
  vertical-align: middle;
  word-wrap: break-word;
}

.detail-table th {
  background-color: #e8f5e8;
  color: #2e7d2e;
  font-weight: 600;
  font-size: 0.8rem;
  white-space: nowrap;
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
.col-penyewa { width: 150px; }
.col-penyedia { width: 100px; text-align: center; }
.col-total { width: 90px; text-align: center; }
.col-tanggal-mulai, 
.col-tanggal-selesai { 
  width: 100px; 
  text-align: center; 
}
.col-detail { width: 60px; text-align: center; }
.col-status { width: 80px; text-align: center; }
.col-id-kostum { width: 80px; text-align: center; }
.col-foto { width: 70px; text-align: center; }
.col-nama-kostum { width: 180px; }
.col-penyedia { width: 100px; text-align: center; }
.col-harga { width: 120px; text-align: center; }
.col-durasi { width: 80px; text-align: center; }
.col-jumlah { width: 80px; text-align: center; }
.col-subtotal { width: 130px; text-align: center; }
.col-bukti { width: 80px; text-align: center; }

/* Image dalam detail table */
.detail-table .image.is-48x48 {
  width: 48px;
  height: 48px;
  margin: 0 auto;
  display: flex;
  align-items: center;
  justify-content: center;
}

.detail-table .image.is-48x48 img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  border-radius: 4px;
  border: 1px solid #dbdbdb;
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

#detail-modal .modal-card {
  width: 95vw;
  max-width: 1000px;
  max-height: 90vh;
}

#detail-modal .modal-card-body {
  max-height: calc(90vh - 140px);
  overflow-y: auto;
  padding: 1.5rem;
  background-color: white;
}

/* UBAH POSISI TABEL MODAL */

#detail-modal .table-container {
  width: 100%;
  overflow-x: auto;
  margin-top: 100px;
}

#detail-modal .table {
  width: 100%;
  table-layout: fixed;
}

#detail-modal .table td:first-child {
  width: 200px;
}

#detail-modal .table td:last-child {
  width: auto;
}

.table.is-striped tbody tr:nth-child(2n) {
  background-color: #fafafa;
}

.table.is-hoverable tbody tr:hover {
  background-color: #f5f5f5;
}

.table.is-fullwidth {
  width: 100%;
}

.table td {
  vertical-align: middle;
  padding: 0.75rem 1rem;
  border: 1px solid #dbdbdb;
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
}

#buktiModal .modal-card {
  width: 500px;
  max-width: 90vw;
  max-height: 80vh;
}

#buktiModal .modal-card-body {
  max-height: calc(80vh - 140px);
  overflow-y: auto;
  padding: 1.5rem;
  background-color: white;
  text-align: center;
}

#buktiModal .modal-card-head {
  background-color: #f5f5f5;
  border-bottom: 1px solid #dbdbdb;
}

#buktiModal .modal-card-title {
  color: #363636;
  font-size: 1.25rem;
  font-weight: 600;
}

#buktiModal .delete {
  background-color: transparent;
  border: none;
  cursor: pointer;
  display: flex;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  font-size: 18px;
  color: #4a4a4a;
}

#buktiModal .delete:hover {
  background-color: rgba(10, 10, 10, 0.1);
  border-radius: 50%;
}

#buktiModal .delete::before {
  content: "×";
  font-size: 24px;
  line-height: 1;
}

/* Styling untuk gambar bukti */
#buktiModal #buktiImage {
  max-width: 100%;
  max-height: 400px;
  height: auto;
  border-radius: 6px;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
  border: 1px solid #dbdbdb;
}



@media screen and (max-width: 480px) {
  .card-header-left {
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
  }
  
  .filter-section {
    width: 100%;
  }
  
  .filter-section .select {
    width: 100%;
  }
  
  .filter-section select {
    width: 100%;
  }
}

@media screen and (max-width: 768px) {
  #detail-modal .modal-card {
    width: 98vw;
    margin: 0 10px;
    max-width: 95vw;
  }

  .columns {
    flex-direction: column;
  }
  
  .column.is-4,
  .column.is-8 {
    width: 100% !important;
  }
  
  .image.is-64x64 {
    width: 48px !important;
    height: 48px !important;
  }

  .image.is-48x48 {
      width: 48px !important;
      height: 48px !important;
  }
    
  .detail-table {
    font-size: 0.75rem;
    min-width: 1000px;
  }

  .detail-table th,
  .detail-table td {
    padding: 6px 4px;
  }
  
  .col-foto { width: 50px; }
  .col-nama-kostum { width: 140px; }
  .col-penyewa { width: 120px; }
    
    .detail-header {
        padding: 0.75rem;
    }
    
    .detail-header .title {
        font-size: 1.1rem;
    }

    #buktiModal .modal-card {
    width: 95vw;
    margin: 0 10px;
  }
  
  #buktiModal #buktiImage {
    max-height: 300px;
  }
  
  #buktiModal .modal-card-body {
    padding: 1rem;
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
  top: -5px !important;
  right: -5px !important;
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
  right: -100px !important;
  left: auto !important;
  transform: translateX(0) !important;
  min-width: 380px !important;
  max-width: 400px !important;
}

#notification-dropdown {
  z-index: 1000;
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

.aside {
  position: fixed !important;
  top: 0 !important;
  left: 0 !important;
  width: 260px !important;
  height: 100vh !important;
  z-index: 100 !important;
  background-color: #2d3748;
  transition: transform 0.3s ease;
}

.aside-tools {
  padding: 1rem;
  border-bottom: 1px solid #4a5568;
}

.notification.blue {
  padding: 25px 20px !important;
  min-height: 80px !important;
  display: flex;
  align-items: center;
  margin-bottom: 20px;
  border-radius: 8px;
}

.notification.blue .flex {
  width: 100%;
  align-items: center;
}

.notification.blue .icon {
  margin-right: 15px;
}

.notification.blue b {
  font-size: 28px !important;
  line-height: 1.2;
}
</style>

</head>

<body>
  <div id="app">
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
          <li class="active">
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

    <nav class="navbar">
      <div class="navbar-end">
        <div class="navbar-item" id="notification-dropdown">
          <a class="navbar-link" href="#" onclick="toggleNotifications(event)">
            <span class="icon" style="position: relative;">
              🔔
              <span class="badge" id="notification-badge" style="<?php echo $unreadCount > 0 ? 'display: flex;' : 'display: none;'; ?>"><?php echo $unreadCount; ?></span>
            </span>
          </a>
          <div class="navbar-dropdown is-right" id="notification-menu" style="width: 380px; max-height: 500px; overflow-y: auto; display: none;">
            <div class="navbar-item" style="border-bottom: 1px solid #dbdbdb; padding: 12px 20px; background-color: #f8f9fa;">
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <strong>Notifikasi</strong>
                <button class="button is-small is-text" onclick="markAllAsRead(event)" style="padding: 2px 8px;">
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
                <div style="display: flex; align-items: flex-start; gap: 12px; padding: 10px;">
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
            
            <hr class="navbar-divider">
            <a class="navbar-item has-text-centered" href="#" onclick="viewAllNotifications()">
              <strong>Lihat semua notifikasi</strong>
            </a>
          </div>
        </div>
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
              <span class="icon"><i class="mdi mdi-account"></i></span> Profil Saya
            </a>
            <a class="navbar-item">
              <span class="icon"><i class="mdi mdi-cog"></i></span> Pengaturan
            </a>
            <hr class="navbar-divider">
            <a class="navbar-item" href="login.php">
              <span class="icon"><i class="mdi mdi-logout"></i></span> Keluar
            </a>
          </div>
        </div>
      </div>
   
    </nav>

    <section class="section main-section">
      <div class="notification blue" style="margin-top: 10px;">
        <div class="flex flex-col md:flex-row items-center justify-between space-y-3 md:space-y-0">
          <div>
            <span class="icon" style="font-size:25px"><i class="mdi mdi-calendar-clock"></i></span>
            <b style="font-size : 25px">Data Peminjaman</b>
          </div>
        </div>
      </div>
      <div class="card has-table" style="margin-top: -20px;">
        <header class="card-header">
          <div class="card-header-content">
            <!-- Bagian Kiri: Judul dan Filter -->
            <div class="card-header-left">
              <div class="card-header-title">
                <span class="icon"><i class="mdi mdi-calendar-range"></i></span>
                <span style="font-weight: 600;">Daftar Peminjaman</span>
              </div>
              
              <div class="filter-section">
                <div class="select is-small">
                  <select onchange="filterByStatus(this.value)">
                    <option value="">Semua Status</option>
                    <option value="Diterima Penyedia" <?php echo ($filterStatus === 'Diterima Penyedia') ? 'selected' : ''; ?>>Diterima Penyedia</option>
                    <option value="Konfirmasi Diterima" <?php echo ($filterStatus === 'Konfirmasi Diterima') ? 'selected' : ''; ?>>Konfirmasi Diterima</option>
                    <option value="Telat Dikembalikan" <?php echo ($filterStatus === 'Telat Dikembalikan') ? 'selected' : ''; ?>>Telat Dikembalikan</option>
                  </select>
                </div>
              </div>
            </div>

            <!-- Bagian Kanan: Search -->
            <div class="card-header-search">
              <form method="GET" class="search-form">
                <div class="field has-addons">
                  <div class="control has-icons-left">
                    <input class="input" type="text" name="search" placeholder="Cari peminjaman..." value="<?php echo htmlspecialchars($search); ?>">
                    <span class="icon is-left">
                      <i class="mdi mdi-magnify"></i>
                    </span>
                  </div>
                  <?php if (!empty($search)): ?>
                    <div class="control">
                      <a href="?" class="button is-light">
                        <span class="icon">
                          <i class="mdi mdi-close"></i>
                        </span>
                        <span>Clear</span>
                      </a>
                    </div>
                  <?php endif; ?>
                </div>
                <?php if (!empty($filterStatus)): ?>
                  <input type="hidden" name="status" value="<?php echo htmlspecialchars($filterStatus); ?>">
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
                  <th class="col-tanggal-sewa">Tanggal Sewa</th>
                  <th class="col-penyewa">Penyewa</th>
                  <th class="col-penyedia">Penyedia</th>
                  <th class="col-total">Total</th>
                  <th class="col-tanggal-mulai">Tanggal Mulai</th>
                  <th class="col-tanggal-selesai">Tanggal Selesai</th>
                  <th class="col-detail">Detail</th>
                  <th class="col-bukti">Bukti</th>
                  <th class="col-status">Status</th>
                </tr>
              </thead>
              <tbody>
                  <?php 
                  $no = 1;
                  if ($result && $result->num_rows > 0): 
                    while($row = $result->fetch_assoc()): 
                  ?>
                    <tr>
                      <td class="col-no"><?php echo $no++; ?></td>
                      <td class="col-id">
                        <strong><?php echo htmlspecialchars($row['id_transaksi']); ?></strong>
                      </td>
                      <td class="col-kostum">
                        <strong><?php echo htmlspecialchars($row['nama_kostum']); ?></strong>
                      </td>
                      <td class="col-tanggal-sewa">
                        <?php echo date('d/m/Y', strtotime($row['tanggal_sewa'])); ?>
                      </td>
                      <td class="col-penyewa">
                        <div class="akun-info">
                          <strong><?php echo htmlspecialchars($row['nama_penyewa_asli']); ?></strong>
                          <small class="username"><?php echo htmlspecialchars($row['username_penyewa']); ?></small>
                      </td>
                      <td class="col-penyedia">
                        <?php echo htmlspecialchars($row['penyedia']); ?>
                      </td>
                      <td class="col-total">
                        <?php if ($row['total_harga'] > 0): ?>
                          <strong>Rp <?php echo number_format($row['total_harga'], 0, ',', '.'); ?></strong>
                        <?php else: ?>
                          <span class="tag is-light">-</span>
                        <?php endif; ?>
                      </td>
                      <td class="col-tanggal-mulai">
                        <?php if ($row['tanggal_mulai']): ?>
                          <?php echo date('d/m/Y', strtotime($row['tanggal_mulai'])); ?>
                        <?php else: ?>
                          <span class="tag is-light">Belum set</span>
                        <?php endif; ?>
                      </td>
                      <td class="col-tanggal-selesai">
                        <?php if ($row['tanggal_selesai']): ?>
                          <?php echo date('d/m/Y', strtotime($row['tanggal_selesai'])); ?>
                          <?php if ($row['jumlah_hari']): ?>
                            <br><small>(<?php echo $row['jumlah_hari']; ?> hari)</small>
                          <?php endif; ?>
                        <?php else: ?>
                          <span class="tag is-light">Belum set</span>
                        <?php endif; ?>
                      </td>
                      
                      <td class="col-detail">
                          <button class="button is-small is-primary view-detail" 
                                  data-id="<?= $row['id_peminjaman']; ?>" 
                                  data-type="peminjaman_aktif">
                              <span class="icon is-small">
                                  <i class="mdi mdi-eye"></i>
                              </span>
                              <span>Detail</span>
                          </button>
                      </td>
                      <td class="col-bukti has-text-centered">
                          <?php
                          $buktiPath = htmlspecialchars($row['bukti'] ?? '', ENT_QUOTES);
                          $namaKostum = htmlspecialchars($row['nama_kostum'] ?? '', ENT_QUOTES);
                          $statusPeminjaman = htmlspecialchars($row['status_peminjaman'] ?? '', ENT_QUOTES);
                          ?>
                          <button type="button" class="button is-small is-info" 
                                  onclick="showBuktiModal('<?= $buktiPath ?>', '<?= $namaKostum ?>', '<?= $statusPeminjaman ?>')">
                              <span class="icon is-small"><i class="fas fa-image"></i></span>
                              <span>Bukti</span>
                          </button>
                      </td>
                      <td class="col-status">
                        <?php
                        // Debug: tampilkan nilai status_peminjaman
                        $currentStatus = $row['status_peminjaman'] ?? '';
                        error_log("Status peminjaman untuk ID {$row['id_peminjaman']}: '{$currentStatus}'");
                        
                        $statusClass = '';
                        $statusText = '';
                        $statusIcon = '';
                        
                        switch($currentStatus) {
                          case 'pesanan diterima oleh penyedia':
                            $statusClass = 'is-info';
                            $statusIcon = 'fa-handshake';
                            $statusText = 'Diterima Penyedia';
                            break;
                          case 'penyedia konfirmasi diterima':
                            $statusClass = 'is-success';
                            $statusText = 'Penyedia Konfirmasi Diterima';
                            $statusIcon = 'mdi-check-all';

                            $tanggalSelesai = $row['tanggal_selesai'] ?? '';
                            $tanggalSekarang = date('Y-m-d');
                            
                            if (!empty($tanggalSelesai) && strtotime($tanggalSekarang) > strtotime($tanggalSelesai)) {
                                $hariTerlambat = (strtotime($tanggalSekarang) - strtotime($tanggalSelesai)) / (60 * 60 * 24);
                                $statusText .= '<br><small class="has-text-danger"><i class="mdi mdi-alert"></i> Kostum telat dikembalikan ' . $hariTerlambat . ' hari</small>';
                            }
                            break;
                          case 'sedang_berjalan':
                            $statusClass = 'is-success';
                            $statusIcon = 'fa-clock';
                            $statusText = 'Sedang Berjalan';
                            break;
                          case 'selesai':
                            $statusClass = 'is-light';
                            $statusIcon = 'fa-check-circle';
                            $statusText = 'Selesai';
                            break;
                          case 'terlambat':
                            $statusClass = 'is-danger';
                            $statusIcon = 'fa-exclamation-triangle';
                            $statusText = 'Terlambat';
                            break;
                          case '':
                          case null:
                            $statusClass = 'is-warning';
                            $statusIcon = 'fa-question';
                            $statusText = 'Belum Ada Status';
                            break;
                          default:
                            $statusClass = 'is-light';
                            $statusIcon = 'fa-info';
                            $statusText = ucfirst($currentStatus);
                        }
                        ?>
                        <span class="tag <?php echo $statusClass; ?>">
                          <span class="icon is-small">
                            <i class="fas <?php echo $statusIcon; ?>"></i>
                          </span>
                          <span><?php echo $statusText; ?></span>
                        </span>
                        <!-- Debug info (hapus setelah selesai testing) -->
                        
                      </td>
                    </tr>
                  <?php 
                    endwhile; 
                  else: 
                  ?>
                    <tr>
                      <td colspan="13" style="text-align: center; padding: 50px;">
                        <div style="color: #999;">
                          <i class="mdi mdi-inbox mdi-48px"></i>
                          <br><br>
                          Tidak ada data peminjaman aktif
                          <?php if (!empty($search)): ?>
                            <br>dengan kata kunci "<?php echo htmlspecialchars($search); ?>"
                          <?php endif; ?>
                        </div>
                      </td>
                    </tr>
                  <?php endif; ?>
                </tbody>
            </table>
          </div>
        </div>
      </div>
    </section>

    <div id="detail-modal" class="modal">
      <div class="modal-background"></div>
      <div class="modal-card">
        <header class="modal-card-head">
          <p class="modal-card-title">Detail Peminjaman</p>
          <button class="delete" aria-label="close" onclick="closeModal()"></button>
        </header>
        <section class="modal-card-body">
          <div id="detail-content">
          </div>
        </section>
        <footer class="modal-card-foot" style="justify-content: center;">
          <button class="button is-danger" onclick="closeModal()">Tutup</button>
        </footer>
      </div>
    </div>

<div id="buktiModal" class="modal">
    <div class="modal-background" onclick="closeBuktiModal()"></div>
    <div class="modal-card">
        <header class="modal-card-head">
            <p class="modal-card-title">Bukti Peminjaman</p>
            <button class="delete" aria-label="close" onclick="closeBuktiModal()"></button>
        </header>
        <section class="modal-card-body">
            <!-- Konten modal akan diisi oleh JavaScript -->
        </section>
        <footer class="modal-card-foot">
            <button class="button" onclick="closeBuktiModal()">Tutup</button>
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

function viewAllNotifications() {
  console.log('View all notifications clicked');
  closeNotifications();
  // Arahkan ke halaman notifikasi jika diperlukan
  // window.location.href = 'notifications.php';
}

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

function handleResize() {
  const isMobile = window.innerWidth <= 768;
  const mainSection = document.querySelector('.section.main-section');
  const navbar = document.querySelector('.navbar.is-fixed-top');
  const aside = document.querySelector('.aside');
  
  if (isMobile) {
    mainSection.style.marginLeft = '0';
    mainSection.style.width = '100%';
    if (navbar) navbar.style.left = '0';
  } else {
    mainSection.style.marginLeft = '260px';
    mainSection.style.width = 'calc(100% - 260px)';
    if (navbar) navbar.style.left = '260px';
  }
}

// PERBAIKAN: Initial call dengan pengecekan elemen
document.addEventListener('DOMContentLoaded', function() {
  // Pastikan elemen ada sebelum memanggil handleResize
  const mainSection = document.querySelector('.section.main-section');
  const navbar = document.querySelector('.navbar.is-fixed-top');
  
  if (mainSection && navbar) {
    handleResize();
    window.addEventListener('resize', handleResize);
    
    // Force apply styles untuk memastikan tidak ada style yang bertabrakan
    mainSection.style.marginLeft = '260px';
    mainSection.style.width = 'calc(100% - 260px)';
    navbar.style.left = '260px';
  }
});

// PERBAIKAN: Close sidebar on mobile when clicking outside
document.addEventListener('click', function(event) {
  const isMobile = window.innerWidth <= 768;
  const aside = document.querySelector('.aside');
  const isClickInsideAside = aside.contains(event.target);
  
  if (isMobile && aside && !isClickInsideAside && aside.classList.contains('is-expanded')) {
    aside.classList.remove('is-expanded');
  }
});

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

  // Fungsi untuk mengambil data detail peminjaman dari server (dipertahankan)
  async function fetchRentalDetails(id) {
    // Implementasi Ajax untuk memuat data detail
    // Tidak perlu diubah karena hanya memuat data, tidak mengubah tampilan
    console.log(`Fetching details for rental ID: ${id}`);
    // Logika Ajax yang sama dari peminjaman.php
  }

  // Fungsi untuk menampilkan modal detail (dipertahankan)
  function showDetailModal(id_transaksi) {
    // Logika untuk menampilkan modal
    const detailModal = document.getElementById('detail-modal');
    detailModal.classList.add('is-active');

    const detailContent = document.getElementById('detail-content');
    detailContent.innerHTML = `<p class="has-text-centered has-text-grey">
      <span class="icon is-large has-text-info"><i class="mdi mdi-loading mdi-spin"></i></span>
      Memuat detail...
    </p>`;

    // Anda perlu memanggil fungsi AJAX untuk memuat data
    fetchRentalDetailsByTransactionId(id_transaksi);
  }

  // Fungsi untuk menutup modal (dipertahankan)
  function closeModal() {
      const modal = document.getElementById('detail-modal');
      modal.classList.remove('is-active');
  }

function showBuktiModal(buktiPath, namaKostum, statusPeminjaman) {
    console.log('showBuktiModal called with:', { buktiPath, namaKostum, statusPeminjaman });
    
    const modal = document.getElementById('buktiModal');
    const modalTitle = modal.querySelector('.modal-card-title');
    const modalBody = modal.querySelector('.modal-card-body');
    
    modalTitle.textContent = `Bukti Peminjaman - ${namaKostum}`;
    
    // PERBAIKAN: Handle path dari database yang mungkin relative
    let actualBuktiPath = buktiPath;
    
    // Normalisasi path - jika path tidak lengkap, tambahkan prefix
    if (actualBuktiPath && !actualBuktiPath.startsWith('http')) {
        // Jika path hanya nama file, tambahkan path lengkap
        if (actualBuktiPath.startsWith('bukti_')) {
            actualBuktiPath = 'bibong/uploads/bukti_diterima/' + actualBuktiPath;
        }
        // Jika path sudah relative tapi tanpa bibong/, tambahkan
        else if (actualBuktiPath.startsWith('uploads/') && !actualBuktiPath.startsWith('bibong/')) {
            actualBuktiPath = 'bibong/' + actualBuktiPath;
        }
    }
    
    console.log('Normalized path:', actualBuktiPath);
    
    // Cek jika status adalah 'pesanan diterima oleh penyedia' (belum ada bukti)
    if (statusPeminjaman === 'pesanan diterima oleh penyedia') {
        modalBody.innerHTML = `
            <div class="content has-text-centered">
                <div class="notification is-info">
                    <i class="fas fa-info-circle" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                    <p><strong>Penyedia belum menginput bukti pesanan diterima penyewa</strong></p>
                    <p class="is-size-7 has-text-grey">Status: Pesanan diterima oleh penyedia, menunggu konfirmasi diterima penyewa</p>
                </div>
            </div>
        `;
    } 
    // Cek jika ada bukti path yang valid
    else if (actualBuktiPath && actualBuktiPath.trim() !== '' && 
             actualBuktiPath !== 'undefined' && actualBuktiPath !== 'null') {
        
        modalBody.innerHTML = `
            <div class="content has-text-centered">
                ${statusPeminjaman === 'penyedia konfirmasi diterima' ? 
                    `<div class="notification is-success is-light" style="margin-bottom: 1rem;">
                        <p><strong>Penyedia telah konfirmasi pesanan diterima penyewa</strong></p>
                    </div>` : ''
                }
                <img id="buktiImage" src="${actualBuktiPath}" alt="Bukti Pesanan Diterima Penyewa" 
                     style="max-width: 100%; max-height: 70vh; height: auto; border-radius: 8px; box-shadow: 0 4px 8px rgba(0,0,0,0.1);"
                     onerror="handleImageError(this, '${actualBuktiPath}')">
                <div class="has-text-centered mt-3">
                    <small class="has-text-grey">Path: ${actualBuktiPath}</small>
                </div>
            </div>
        `;
    } else {
        modalBody.innerHTML = `
            <div class="content has-text-centered">
                <div class="notification is-warning">
                    <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem;"></i>
                    <p><strong>Bukti tidak tersedia</strong></p>
                    <p class="is-size-7 has-text-grey">Path: ${actualBuktiPath || 'Kosong'}</p>
                </div>
            </div>
        `;
    }
    
    modal.classList.add('is-active');
}

// Update fungsi handle error
function handleImageError(imgElement, attemptedPath) {
    const parent = imgElement.parentElement;
    console.log('Image failed to load from:', attemptedPath);
    
    parent.innerHTML = `
        <div class="notification is-warning">
            <i class="fas fa-exclamation-triangle" style="font-size: 2rem; margin-bottom: 1rem;"></i>
            <p><strong>Bukti tidak tersedia</strong></p>
            <p class="is-size-7 has-text-grey">File bukti tidak ditemukan di server.</p>
        </div>
    `;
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
  
  // Panggil endpoint untuk detail peminjaman spesifik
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
        throw new Error(data.message || 'Unknown error occurred');
      }
    })
    .catch(error => {
      console.error('Error in showDetailModalPeminjaman:', error);
      content.innerHTML = `
        <div class="notification is-danger">
          <p><strong>Error:</strong> ${error.message}</p>
          <p><small>Silakan coba lagi nanti atau hubungi administrator.</small></p>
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
  const tanggalDiterima = kostum.tanggal_diterima ? new Date(kostum.tanggal_diterima).toLocaleDateString('id-ID') : '-';
  
  // Default foto jika tidak ada
  const fotoPath = kostum.foto && kostum.foto !== '' ? kostum.foto : 'images/no-image.png';
  
  content.innerHTML = `
    <div class="detail-header">
      <h2 class="title is-4">Detail Kostum Peminjaman Aktif</h2>
    </div>
    
    <div class="table-container">
      <table class="table is-fullwidth is-striped is-hoverable">
        <tbody>
          <tr>
            <td style="width: 180px; font-weight: 600; background-color: #f8f9fa;">Nama Kostum</td>
            <td>${kostum.nama_kostum}</td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Foto Kostum</td>
            <td>
              <img src="${fotoPath}" 
                   alt="${kostum.nama_kostum}" 
                   onerror="this.src='images/no-image.png'"
                   style="max-width: 120px; max-height: 120px; object-fit: contain; border: 1px solid #dbdbdb; border-radius: 4px; padding: 4px; background-color: #f9f9f9;">
            </td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Size</td>
            <td><strong>${kostum.size || '-'}</strong></td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Quantity</td>
            <td><strong>${kostum.quantity}</strong></td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Penyedia</td>
            <td><strong>${kostum.penyedia}</strong></td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Nama Penyewa</td>
            <td>
              <div>
                <strong>${kostum.nama_penyewa}</strong><br>
                <small class="has-text-grey">${kostum.username_penyewa}</small>
              </div>
            </td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Nomor HP</td>
            <td>${kostum.nomor_hp || '-'}</td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Total Harga</td>
            <td><strong class="has-text-success">Rp ${Number(kostum.total_harga).toLocaleString('id-ID')}</strong></td>
          </tr>
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Status Peminjaman</td>
            <td><strong>${kostum.status_peminjaman}</strong></td>
          </tr>
          ${kostum.bukti ? `
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Bukti</td>
            <td>
              <button class="button is-small is-info" onclick="showBuktiModal('${kostum.bukti}', '${kostum.nama_kostum}', '${kostum.status_peminjaman}')">
                <span class="icon is-small"><i class="mdi mdi-eye"></i></span>
                <span>Lihat Bukti</span>
              </button>
            </td>
          </tr>
          ` : ''}
          ${kostum.keterangan ? `
          <tr>
            <td style="font-weight: 600; background-color: #f8f9fa;">Keterangan</td>
            <td>${kostum.keterangan}</td>
          </tr>
          ` : ''}
        </tbody>
      </table>
    </div>
  `;
}
// Helper functions
function escapeHtml(unsafe) {
  return unsafe
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#039;");
}

function formatTanggal(dateString) {
  if (!dateString) return '-';
  const date = new Date(dateString);
  return date.toLocaleDateString('id-ID', {
    year: 'numeric',
    month: 'short',
    day: 'numeric'
  });
}

function closeBuktiModal() {
    const modal = document.getElementById('buktiModal');
    if (modal) {
        modal.classList.remove('is-active');
        console.log('Modal closed');
    }
}

function filterByStatus(status) {
    const currentUrl = new URL(window.location);
    const params = new URLSearchParams(currentUrl.search);
    
    if (status) {
        params.set('status', status);
    } else {
        params.delete('status');
    }
    
    // Pertahankan parameter search jika ada
    const searchParam = params.get('search');
    
    let newUrl = currentUrl.pathname;
    const allParams = [];
    
    if (searchParam) {
        allParams.push(`search=${encodeURIComponent(searchParam)}`);
    }
    
    if (status) {
        allParams.push(`status=${encodeURIComponent(status)}`);
    }
    
    if (allParams.length > 0) {
        newUrl += '?' + allParams.join('&');
    }
    
    window.location.href = newUrl;
}

// Close modal when clicking outside or pressing ESC
document.addEventListener('DOMContentLoaded', function() {
    const modal = document.getElementById('buktiModal');
    const modalBackground = modal?.querySelector('.modal-background');
    
    if (modalBackground) {
        modalBackground.addEventListener('click', closeBuktiModal);
    }
    
    // Tutup modal dengan ESC
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            closeBuktiModal();
        }
    });
});

document.addEventListener('DOMContentLoaded', function() {
    // Event listener untuk tombol detail
    document.addEventListener('click', function(e) {
        if (e.target.closest('.view-detail')) {
            const button = e.target.closest('.view-detail');
            const idPeminjaman = button.getAttribute('data-id');
            const type = button.getAttribute('data-type');
            
            console.log('Detail clicked:', { idPeminjaman, type });
            
            if (idPeminjaman && type === 'peminjaman_aktif') {
                showDetailModalPeminjaman(idPeminjaman, 'peminjaman_aktif');
            }
        }
    });
});

      // Sisa kode JavaScript dari peminjaman.php yang tidak terkait dengan rendering tabel dinamis
    </script>
  </div>
</body>
</html>