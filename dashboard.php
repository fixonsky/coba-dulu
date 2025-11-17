<?php
// File: kelola_data.php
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

// Function untuk mendapatkan notifikasi (sama seperti transaksi.php)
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

// Template data untuk dashboard
$dashboardData = [
    'total_akun' => 0,
    'total_akun_blacklist' => 0,
    'total_peminjaman_selesai' => 0,
    'total_laporan' => 0,
    'akun_perlu_verifikasi' => 0,
    'transaksi_perlu_validasi' => 0,
    'peminjaman_aktif' => 0,
    'laporan_belum_ditangani' => 0,
    'refund_perlu_proses' => 0,
    'kostum_telat' => 0
];

// Query untuk total akun
$query_total_akun = "SELECT COUNT(*) as total FROM akun_toko";
$result = $conn->query($query_total_akun);
if ($result) {
    $dashboardData['total_akun'] = $result->fetch_assoc()['total'];
}

// Query untuk total akun blacklist
$query_blacklist = "SELECT COUNT(*) as total FROM akun_toko WHERE status = 'Blacklist'";
$result = $conn->query($query_blacklist);
if ($result) {
    $dashboardData['total_akun_blacklist'] = $result->fetch_assoc()['total'];
}

// Query untuk akun perlu verifikasi
$query_verifikasi = "SELECT COUNT(*) as total FROM akun_toko WHERE status = 'Menunggu Konfirmasi Admin'";
$result = $conn->query($query_verifikasi);
if ($result) {
    $dashboardData['akun_perlu_verifikasi'] = $result->fetch_assoc()['total'];
}

// Query untuk total transaksi (sesuaikan dengan nama tabel transaksi Anda)
$query_peminjaman_selesai = "SELECT COUNT(*) as total FROM peminjaman";
$result = $conn->query($query_peminjaman_selesai);
if ($result) {
    $dashboardData['total_peminjaman_selesai'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['total_peminjaman_selesai'] = 0;
}

// Query untuk transaksi perlu validasi (tetap sama)
$query_validasi = "SELECT COUNT(*) as total FROM transaksi WHERE status_validasi = 'pending'";
$result = $conn->query($query_validasi);
if ($result) {
    $dashboardData['transaksi_perlu_validasi'] = $result->fetch_assoc()['total'];
}

// Query untuk peminjaman aktif (ganti dari transaksi ditolak)
$query_peminjaman_aktif = "SELECT COUNT(*) as total FROM peminjaman_aktif";
$result = $conn->query($query_peminjaman_aktif);
if ($result) {
    $dashboardData['peminjaman_aktif'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['peminjaman_aktif'] = 0;
}

// Query untuk total laporan (sesuaikan dengan nama tabel laporan Anda)
$query_laporan = "SELECT COUNT(*) as total FROM laporan";
$result = $conn->query($query_laporan);
if ($result) {
    $dashboardData['total_laporan'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['total_laporan'] = 0;
}

// Query untuk laporan belum ditangani (sesuaikan dengan status laporan Anda)
// Query untuk laporan belum ditangani - GUNAKAN VARIABLE BERBEDA
$query_laporan_pending = "SELECT COUNT(*) as total FROM laporan WHERE status_laporan = 'Pending'";
$pending_result = $conn->query($query_laporan_pending);
if ($pending_result) {
    $pending_row = $pending_result->fetch_assoc();
    $dashboardData['laporan_belum_ditangani'] = (int)$pending_row['total'];
    
    // Debug langsung di HTML
    echo "<!-- DEBUG: Query laporan pending = " . $query_laporan_pending . " -->";
    echo "<!-- DEBUG: Hasil count laporan pending = " . $pending_row['total'] . " -->";
    echo "<!-- DEBUG: Total laporan = " . $dashboardData['total_laporan'] . " -->";
} else {
    $dashboardData['laporan_belum_ditangani'] = 0;
    echo "<!-- DEBUG: Query laporan pending gagal -->";
}

// Query untuk refund perlu proses (sesuaikan jika ada tabel refund)
$query_refund = "SELECT COUNT(*) as total FROM refunds WHERE status_refund = 'processed'";
$result = $conn->query($query_refund);
if ($result) {
    $dashboardData['refund_perlu_proses'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['refund_perlu_proses'] = 0;
    echo "<!-- DEBUG: Query refund gagal: " . $conn->error . " -->";
}

// Query untuk kostum telat (sesuaikan dengan logika business Anda)
$query_telat = "SELECT COUNT(*) as total FROM peminjaman_aktif 
                WHERE tanggal_selesai < CURDATE() 
                AND (status_peminjaman = 'sedang_berjalan' 
                     OR status_peminjaman IS NULL 
                     OR status_peminjaman = '')";
$result = $conn->query($query_telat);
if ($result) {
    $dashboardData['kostum_telat'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['kostum_telat'] = 0;
    echo "<!-- DEBUG: Query kostum telat gagal: " . $conn->error . " -->";
}

$query_dana_dicairkan = "SELECT COUNT(*) as total FROM peminjaman WHERE (bukti_pencairan_dana IS NULL OR bukti_pencairan_dana = '' OR bukti_pencairan_dana = '0')";
$result = $conn->query($query_dana_dicairkan);
if ($result) {
    $dashboardData['dana_perlu_dicairkan'] = $result->fetch_assoc()['total'];
} else {
    $dashboardData['dana_perlu_dicairkan'] = 0;
}
?>
<!DOCTYPE html>
<html lang="en" class="">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Kelola Data - Dashboard Admin</title>
  <link rel="stylesheet" href="css/main.css?v=1628755089081">

<style>
/* Navbar Styles - SAMA DENGAN transaksi.php */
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

/* Adjust main content position */
.section.main-section {
  margin-left: 260px;
  margin-top: 60px;
  padding: 1rem;
  width: calc(100% - 260px);
  background-color: #f5f5f5;
  min-height: calc(100vh - 60px);
}

/* Dashboard Specific Styles */
.dashboard-container {
  max-width: 100%;
  margin: 0;
  padding: 0;
}

.card {
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
  border: 1px solid #e2e8f0;
  width: 100%;
  margin: 0;
}

.dashboard-title {
  color: #363636;
  margin-bottom: 2rem;
  text-align: center;
  font-size: 2.5rem;
  font-weight: 600;
}

.stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2.5rem;
}

.stat-card {
  background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
  border-radius: 15px;
  padding: 1.5rem;
  color: white;
  box-shadow: 0 10px 25px rgba(0, 0, 0, 0.1);
  transition: transform 0.3s ease, box-shadow 0.3s ease;
  position: relative;
  overflow: hidden;
}

.stat-card::before {
  content: '';
  position: absolute;
  top: 0;
  left: 0;
  right: 0;
  bottom: 0;
  background: linear-gradient(135deg, rgba(255,255,255,0.1) 0%, rgba(255,255,255,0) 100%);
  pointer-events: none;
}

.stat-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 15px 35px rgba(0, 0, 0, 0.15);
}

.stat-card.total-akun {
  background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
}

.stat-card.total-transaksi {
  background: linear-gradient(135deg, #43e97b 0%, #38f9d7 100%);
}

.stat-card.total-laporan {
  background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
}

.stat-header {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 1rem;
}

.stat-icon {
  font-size: 2.5rem;
  opacity: 0.8;
}

.stat-number {
  font-size: 2.8rem;
  font-weight: 700;
  line-height: 1;
  margin-bottom: 0.5rem;
}

.stat-label {
  font-size: 1rem;
  opacity: 0.9;
  font-weight: 500;
}

.pending-tasks {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
  gap: 1.5rem;
}

.task-card {
  background: white;
  border-radius: 12px;
  padding: 1.5rem;
  box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
  border-left: 4px solid #485fc7;
  transition: transform 0.3s ease, box-shadow 0.3s ease;
}

.task-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 8px 25px rgba(0, 0, 0, 0.12);
}

.task-card.urgent {
  border-left-color: #ff3860;
}

.task-card.warning {
  border-left-color: #ffdd57;
}

.task-card.info {
  border-left-color: #3273dc;
}

.task-card.success {
  border-left-color: #48c78e;
}

.task-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 1rem;
}

.task-title {
  font-size: 1.1rem;
  font-weight: 600;
  color: #363636;
  margin: 0;
}

.task-count {
  background: #485fc7;
  color: white;
  padding: 0.3rem 0.8rem;
  border-radius: 20px;
  font-size: 0.9rem;
  font-weight: 600;
}

.task-count.urgent {
  background: #ff3860;
}

.task-count.warning {
  background: #ffdd57;
  color: #363636;
}

.task-count.info {
  background: #3273dc;
}

.task-count.success {
  background: #48c78e;
}

.task-description {
  color: #666;
  font-size: 0.95rem;
  line-height: 1.5;
  margin-bottom: 1rem;
}

.task-actions {
  display: flex;
  gap: 0.5rem;
  justify-content: center; /* Tambahkan ini untuk center alignment */
}

.task-btn {
  padding: 0.5rem 1rem;
  border-radius: 6px;
  font-size: 0.85rem;
  font-weight: 500;
  text-decoration: none;
  transition: all 0.3s ease;
  border: none;
  cursor: pointer;
}

.task-btn.primary {
  background: #485fc7;
  color: white;
}

.task-btn.primary:hover {
  background: #3e4eb8;
  color: white;
}

.task-btn.outline {
  background: transparent;
  color: #485fc7;
  border: 1px solid #485fc7;
}

.task-btn.outline:hover {
  background: #485fc7;
  color: white;
}

.section-title {
  font-size: 1.8rem;
  font-weight: 600;
  color: #363636;
  margin-bottom: 1.5rem;
  text-align: center;
}

/* Notification Styles - SAMA DENGAN transaksi.php */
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
  right: -100px !important;
  left: auto !important;
  transform: translateX(0) !important;
  min-width: 380px !important;
  max-width: 400px !important;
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

#notifications-container {
  max-height: 350px;
  overflow-y: auto;
  padding: 0;
}

/* Responsive Design */
@media screen and (max-width: 768px) {
  .dashboard-title {
    font-size: 2rem;
  }
  
  .stats-grid {
    grid-template-columns: 1fr;
    gap: 1rem;
  }
  
  .pending-tasks {
    grid-template-columns: 1fr;
    gap: 1rem;
  }
  
  .stat-card {
    padding: 1rem;
  }
  
  .stat-number {
    font-size: 2.2rem;
  }
  
  .task-actions {
    flex-direction: column;
    align-items : center;
  }
  
  .task-btn {
    text-align: center;
  }
}

@media screen and (max-width: 480px) {
  .section.main-section {
    padding: 1rem;
  }
  
  .dashboard-title {
    font-size: 1.8rem;
  }
  
  .stat-number {
    font-size: 2rem;
  }
  
  .task-card {
    padding: 1rem;
  }
}

/* Animation */
@keyframes fadeInUp {
  from {
    opacity: 0;
    transform: translateY(30px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

.stat-card, .task-card {
  animation: fadeInUp 0.6s ease forwards;
}

.stat-card:nth-child(1) { animation-delay: 0.1s; }
.stat-card:nth-child(2) { animation-delay: 0.2s; }
.stat-card:nth-child(3) { animation-delay: 0.3s; }

.task-card:nth-child(1) { animation-delay: 0.4s; }
.task-card:nth-child(2) { animation-delay: 0.5s; }
.task-card:nth-child(3) { animation-delay: 0.6s; }
.task-card:nth-child(4) { animation-delay: 0.7s; }
.task-card:nth-child(5) { animation-delay: 0.8s; }

.stat-card-link {
  text-decoration: none;
  color: inherit;
  display: block;
}

.stat-card-link:hover {
  text-decoration: none;
  color: inherit;
}

/* Hover effect untuk clickable cards */
.stat-card-link .stat-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
}


.stat-detail {
  margin-top: 0.5rem;
  opacity: 0.8;
}

.stat-detail small {
  font-size: 0.85rem;
  color: rgba(255, 255, 255, 0.9);
  display: flex;
  align-items: center;
  gap: 0.3rem;
}

.stat-detail small i {
  font-size: 0.9rem;
}

/* Hover effect untuk link tetap sama */
.stat-card-link .stat-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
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
</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR - SAMA PERSIS DENGAN transaksi.php -->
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
      <li class="active">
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

<!-- Navbar - SAMA PERSIS DENGAN transaksi.php -->
<nav class="navbar is-fixed-top is-hidden-mobile">
  <div class="navbar-brand">
    <a class="navbar-item mobile-aside-button">
      <span class="icon"><i class="mdi mdi-forwardburger mdi-24px"></i></span>
    </a>
    <div class="navbar-item">
      <div class="control has-icons-left has-icons-right">
      </div>
    </div>
  </div>
  
  <div class="navbar-menu">
    <div class="navbar-end">
      <!-- NOTIFIKASI DROPDOWN - YANG DIPERBAIKI -->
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

      <div class="navbar-item dropdown has-divider has-user-avatar">
        <a class="navbar-link">
          <div class="user-avatar">
            <img src="https://avatars.dicebear.com/v2/initials/john-doe.svg" alt="John Doe">
          </div>
          <div class="is-user-name"><span>Admin</span></div>
          <span class="icon"><i class="mdi mdi-chevron-down"></i></span>
        </a>
        <div class="navbar-dropdown">
          <a href="profile_ADMIN_FULL.php" class="navbar-item">
            <span class="icon"><i class="mdi mdi-account"></i></span>
            <span>My Profile</span>
          </a>
          <a class="navbar-item">
            <span class="icon"><i class="mdi mdi-settings"></i></span>
            <span>Settings</span>
          </a>
          <a class="navbar-item">
            <span class="icon"><i class="mdi mdi-email"></i></span>
            <span>Messages</span>
          </a>
          <hr class="navbar-divider">
          <a class="navbar-item">
            <span class="icon"><i class="mdi mdi-logout"></i></span>
            <span>Log Out</span>
          </a>
        </div>
      </div>
    </div>
  </div>
</nav>

<!-- MAIN SECTION - DASHBOARD CONTENT -->
<section class="main-section">
  <div class="container-fluid">
    <div class="card">
      <div class="card-content">
        <div class="dashboard-container">
          <h1 class="dashboard-title">
            <span class="icon"><i class="mdi mdi-view-dashboard"></i></span>
            Dashboard Admin
          </h1>


          <!-- Statistics Cards -->
          <div class="stats-grid">
            <!-- Total Akun Card dengan info blacklist -->
            <a href="tabless.php" class="stat-card-link">
              <div class="stat-card total-akun">
                <div class="stat-header">
                  <div>
                    <div class="stat-number"><?= number_format($dashboardData['total_akun']) ?></div>
                    <div class="stat-label">Total Akun</div>
                    <!-- Tambahkan info blacklist di sini -->
                    <div class="stat-detail">
                      <small>
                        <i class="mdi mdi-account-cancel"></i> 
                        <?= number_format($dashboardData['total_akun_blacklist']) ?> Blacklist
                      </small>
                    </div>
                  </div>
                  <div class="stat-icon">
                    <i class="mdi mdi-account-group"></i>
                  </div>
                </div>
              </div>
            </a>

            <!-- Total Peminjaman Selesai Card - CLICKABLE -->
            <a href="peminjaman.php" class="stat-card-link">
              <div class="stat-card total-transaksi">
                <div class="stat-header">
                  <div>
                    <div class="stat-number"><?php echo number_format($dashboardData['total_peminjaman_selesai']); ?></div>
                    <div class="stat-label">Total Peminjaman Selesai</div>
                    <div class="stat-detail">
                      <small><i class="mdi mdi-clock-outline"></i> Aktif: <?php echo number_format($dashboardData['peminjaman_aktif']); ?></small>
                    </div>
                  </div>
                  <div class="stat-icon">
                    <i class="mdi mdi-calendar-check"></i>
                  </div>
                </div>
              </div>
            </a>

            <!-- Total Laporan Card - CLICKABLE -->
            <a href="laporan.php" class="stat-card-link">
              <div class="stat-card total-laporan">
                <div class="stat-header">
                  <div>
                    <div class="stat-number"><?php echo number_format($dashboardData['total_laporan']); ?></div>
                    <div class="stat-label">Total Laporan</div>
                    <!-- TAMBAHKAN INFORMASI LAPORAN PENDING DI SINI -->
                    <div class="stat-detail">
                      <small>
                        <i class="mdi mdi-alert-circle"></i> 
                        <?= number_format($dashboardData['laporan_belum_ditangani']) ?> Pending
                      </small>
                    </div>
                  </div>
                  <div class="stat-icon">
                    <i class="mdi mdi-file-document"></i>
                  </div>
                </div>
              </div>
            </a>
          </div>

          <!-- Pending Tasks Section -->
          <h2 class="section-title">
            <span class="icon"><i class="mdi mdi-alert-circle"></i></span>
            Tugas Menunggu
          </h2>

          <div class="pending-tasks">
            <!-- Akun yang perlu diverifikasi -->
            <div class="task-card urgent">
              <div class="task-header">
                <h3 class="task-title">
                  <span class="icon"><i class="mdi mdi-account-check"></i></span>
                  Akun Perlu Verifikasi
                </h3>
                <span class="task-count urgent"><?= $dashboardData['akun_perlu_verifikasi'] ?></span>
              </div>
              <p class="task-description">
                Terdapat akun pengguna baru yang menunggu verifikasi untuk dapat menggunakan layanan platform.
              </p>
              <div class="task-actions">
                <a href="tabless.php?level=pending" class="task-btn primary">
                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                  Lihat Akun
                </a>
              </div>
            </div>

            <!-- Transaksi yang perlu divalidasi -->
            <div class="task-card warning">
              <div class="task-header">
                <h3 class="task-title">
                  <span class="icon"><i class="mdi mdi-cash-check"></i></span>
                  Transaksi Perlu Validasi
                </h3>
                <span class="task-count warning"><?= $dashboardData['transaksi_perlu_validasi'] ?></span>
              </div>
              <p class="task-description">
                Transaksi dengan bukti pembayaran yang belum divalidasi dan menunggu persetujuan admin.
              </p>
              <div class="task-actions">
                <a href="transaksi.php?status_filter=pending" class="task-btn primary">
                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                  Lihat Transaksi
                </a>
              </div>
            </div>

            <!-- Laporan yang belum ditangani -->
            <div class="task-card info">
              <div class="task-header">
                <h3 class="task-title">
                  <span class="icon"><i class="mdi mdi-file-alert"></i></span>
                  Laporan Belum Ditangani
                </h3>
                <span class="task-count info"><?= $dashboardData['laporan_belum_ditangani'] ?></span>
              </div>
              <p class="task-description">
                Laporan dari pengguna yang memerlukan tindak lanjut dan penanganan segera dari tim admin.
              </p>
              <div class="task-actions">
                <a href="laporan.php?filter=pending" class="task-btn primary">
                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                  Lihat Laporan
                </a>
              </div>
            </div>

            <!-- Refund yang perlu diproses -->
            <div class="task-card urgent">
              <div class="task-header">
                <h3 class="task-title">
                  <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
                  Refund Perlu Proses
                </h3>
                <span class="task-count urgent"><?= $dashboardData['refund_perlu_proses'] ?></span>
              </div>
              <p class="task-description">
                Permintaan refund dari customer yang telah diajukan dan menunggu proses pengembalian dana.
              </p>
              <div class="task-actions">
                <a href="refund.php?status_filter=processed" class="task-btn primary">
                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                  Lihat Refund
                </a>
              </div>
            </div>

            <!-- Kostum yang telat dikembalikan -->
            <div class="task-card urgent">
              <div class="task-header">
                <h3 class="task-title">
                  <span class="icon"><i class="mdi mdi-clock-alert"></i></span>
                  Kostum Telat Dikembalikan
                </h3>
                <span class="task-count urgent"><?= $dashboardData['kostum_telat'] ?></span>
              </div>
              <p class="task-description">
                Kostum yang melewati batas waktu pengembalian dan memerlukan tindak lanjut kepada penyewa.
              </p>
              <div class="task-actions">
                <a href="peminjaman_aktif.php?status=Telat%20Dikembalikan" class="task-btn primary">
                  <span class="icon"><i class="mdi mdi-eye"></i></span>
                  Lihat Detail
              </a>
              </div>
            </div>

            <div class="task-card urgent">
                <div class="task-header">
                    <h3 class="task-title">
                        <span class="icon"><i class="mdi mdi-money"></i></span>
                        Dana Perlu Dicairkan
                    </h3>
                    <span class="task-count urgent"><?= $dashboardData['dana_perlu_dicairkan'] ?></span>
                </div>
                <p class="task-description">
                    Penyewaan yang telah selesai dari pengguna dan menunggu proses pencairan dana.
                </p>
                <div class="task-actions">
                    <a href="peminjaman.php?status=proses" class="task-btn primary">
                        <span class="icon"><i class="mdi mdi-eye"></i></span>
                        Lihat Dana
                    </a>
                </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>
<script>

  let notificationDropdownVisible = false;
let clientSideReadNotifications = [];
let lastSeenUnreadCount = 0;


// JavaScript untuk notifikasi - SAMA DENGAN transaksi.php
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
    const isReadOnClientSide = clientSideReadNotifications.includes(notif.id);
    const finalReadStatus = notif.read || isReadOnClientSide;
    
    const item = document.createElement('a');
    item.className = `navbar-item notification-item ${finalReadStatus ? 'is-read' : 'is-unread'}`;
    item.href = '#';
    item.setAttribute('data-id', notif.id);
    item.setAttribute('data-type', notif.type);
    item.onclick = function(event) { handleNotificationItemClick(event, notif.id, notif.type); };
    
    const iconMap = {
      'user': '👤',
      'transaction': '💳', 
      'laporan': '📋',
      'refund': '💸',
      'pencairan': '💰',
      'info': 'ℹ️'
    };
    
    item.innerHTML = `
      <div style="display: flex; align-items: flex-start; gap: 12px; padding: 10px;">
        <span style="margin-top: 2px; font-size: 18px;">
          ${iconMap[notif.type] || 'ℹ️'}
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
        ${!finalReadStatus ? '<div style="width: 10px; height: 10px; background-color: #3273dc; border-radius: 50%; margin-top: 6px; flex-shrink: 0;"></div>' : ''}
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

function viewAllNotifications() {
  console.log('View all notifications clicked');
  closeNotifications();
  // Arahkan ke halaman notifikasi jika diperlukan
  // window.location.href = 'notifications.php';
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
</script>

<!-- FOOTER SAMA DENGAN transaksi.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>
<?php $conn->close(); ?>