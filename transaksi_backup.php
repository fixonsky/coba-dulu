

<?php
// File: transaksi.php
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

    $sqlRefundRequest = "SELECT COUNT(*) as jumlah FROM refund_requests WHERE status_request = 'pending'";
    $resRefundRequest = $conn->query($sqlRefundRequest);
    $rowRefundRequest = $resRefundRequest ? $resRefundRequest->fetch_assoc() : ['jumlah' => 0];
    if ($rowRefundRequest['jumlah'] > 0) {
        $notifications[] = [
            'id' => 'group_refund_request',
            'type' => 'refund_request',
            'icon' => 'mdi-cash-refund',
            'class' => 'is-danger',
            'title' => 'Request refund baru',
            'message' => $rowRefundRequest['jumlah'] . ' request refund dari penyewa menunggu persetujuan',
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

// Konfigurasi paging
$records_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $records_per_page;

// echo "<h3>Struktur Tabel:</h3>";

$sql = "SELECT 
            t.id_transaksi,
            t.id_user,
          COALESCE(up.username, CONCAT('User_', t.id_user)) as nama_penyewa,
           t.email,
           t.nomor_hp,
           t.alamat,
           t.user_bank,
           t.user_account_number,
           t.payment_account,
           t.total_harga,
           t.tanggal_transaksi,
           t.status_validasi,
           t.payment_proof_path,
           COUNT(ti.id_produk) as total_items,
           SUM(CASE WHEN rr.status_request = 'pending' THEN 1 ELSE 0 END) as pending_refund_requests,
           ra.status_refund as admin_refund_status,
           ra.bukti_refund_path as admin_refund_proof,
           ra.tanggal_refund as admin_refund_date,
           CASE 
            WHEN t.status_validasi = 'refunded' OR ra.status_refund = 'processed' THEN 'admin_refunded'
            WHEN SUM(CASE WHEN rr.status_request = 'pending' THEN 1 ELSE 0 END) > 0 THEN 'refund_requested'
            ELSE t.status_validasi
          END as display_status
        FROM transaksi t
        LEFT JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
        LEFT JOIN user_profiles up ON t.id_user = up.user_id
        LEFT JOIN refund_requests rr ON t.id_transaksi = rr.id_transaksi AND ti.id_item = rr.id_item
        LEFT JOIN refunds_admin ra ON t.id_transaksi = ra.id_transaksi
        WHERE 1=1
        AND NOT EXISTS (
            SELECT 1 FROM peminjaman p 
            WHERE p.id_transaksi = t.id_transaksi
        )"; 

if (!empty($status_filter)) {
    if ($status_filter === 'pending') {
        // Menunggu validasi admin: status pending
        $sql .= " AND t.status_validasi = 'pending'";
    } elseif ($status_filter === 'approved') {
        // Menunggu validasi penyedia: sudah divalidasi admin tapi belum diterima semua penyedia
        $sql .= " AND t.status_validasi = 'approved'";
    } elseif ($status_filter === 'rejected') {
        // Complete the rejected status filter
        $sql .= " AND t.status_validasi = 'rejected'";

    } elseif ($status_filter === 'refund_request') {
        // NEW: Filter untuk transaksi yang ada request refund
        $sql .= " AND EXISTS (SELECT 1 FROM refund_requests rr2 WHERE rr2.id_transaksi = t.id_transaksi AND rr2.status_request = 'pending')";
    }
}
        
if (!empty($search)) {
    $searchTerm = $conn->real_escape_string($search);
    $sql .= " AND (COALESCE(up.username, CONCAT('User_', t.id_user)) LIKE '%$searchTerm%' 
          OR t.id_transaksi LIKE '%$searchTerm%' 
          OR t.email LIKE '%$searchTerm%')";
}

$sql .= " GROUP BY t.id_transaksi, t.id_user, t.email, t.nomor_hp, t.alamat, t.user_bank, t.user_account_number, t.payment_account, t.total_harga, t.tanggal_transaksi, t.status_validasi, t.payment_proof_path, up.username";

// Hitung total records untuk paging
$count_sql = "SELECT COUNT(DISTINCT t.id_transaksi) as total 
              FROM transaksi t
              LEFT JOIN user_profiles up ON t.id_user = up.user_id
              LEFT JOIN refund_requests rr ON t.id_transaksi = rr.id_transaksi
              LEFT JOIN refunds_admin ra ON t.id_transaksi = ra.id_transaksi
              WHERE 1=1
              AND NOT EXISTS (
                  SELECT 1 FROM peminjaman p 
                  WHERE p.id_transaksi = t.id_transaksi
              )";

if (!empty($status_filter)) {
    if ($status_filter === 'pending') {
        $count_sql .= " AND t.status_validasi = 'pending'";
    } elseif ($status_filter === 'approved') {
        $count_sql .= " AND t.status_validasi = 'approved'";
    } elseif ($status_filter === 'rejected') {
        $count_sql .= " AND t.status_validasi = 'rejected'";
    } elseif ($status_filter === 'refund_request') {
        $count_sql .= " AND EXISTS (SELECT 1 FROM refund_requests rr2 WHERE rr2.id_transaksi = t.id_transaksi AND rr2.status_request = 'pending')";
    }
}

if (!empty($search)) {
    $count_sql .= " AND (COALESCE(up.username, CONCAT('User_', t.id_user)) LIKE '%$searchTerm%' 
          OR t.id_transaksi LIKE '%$searchTerm%' 
          OR t.email LIKE '%$searchTerm%')";
}

$count_result = $conn->query($count_sql);
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Tambahkan ORDER BY dan LIMIT untuk paging
$sql .= " ORDER BY t.tanggal_transaksi DESC";
$sql .= " LIMIT $offset, $records_per_page";

$result = $conn->query($sql);
if ($result === false) {
  die("Error executing query: " . $conn->error . "<br>Full query: " . $sql);
}
?>
<!DOCTYPE html>
<html lang="en" class="">
<head>
  <!-- HEADER SAMA PERSIS DENGAN tabless.php -->
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Data Transaksi</title>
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
  position: fixed !important;
  top: 0 !important;
  left: 260px !important;
  right: 0 !important;
  height: 60px !important;
  z-index: 90 !important;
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
  position: relative !important;
}

.navbar-link {
  padding: 0 15px;
}

.navbar-dropdown {
  border-top: 2px solid #485fc7;
}

.navbar-link .icon {
  position: relative !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
  font-size: 1.2rem !important;
}

.badge {
  position: absolute !important;
  top: -8px !important; /* PERBAIKAN: Pindah ke atas */
  right: -8px !important;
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
  box-shadow: 0 2px 4px rgba(0,0,0,0.2);
}

/* Pastikan navbar item memiliki position relative */
.navbar-item.has-dropdown {
  position: relative !important;
}

/* Hover effect untuk consistency */
.navbar-link:hover {
  background-color: #f5f5f5 !important;
}

.notification {
  padding: 10px;
  margin: 5px 0;
  border-radius: 4px;
}

.notification span {
  margin-left: 10px;
}



.dropdown {
  position: relative;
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

.dropdown:hover .dropdown-menu {
  display: block;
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

/* Adjust main content position */
.section.main-section {
  margin-left: 260px !important;
  margin-top: 60px !important;
  padding: 1rem !important;
  width: calc(100% - 260px) !important;
  min-height: calc(100vh - 60px) !important;
  position: relative !important;
  z-index: 1 !important;
  background: white !important;
}

html, body {
  margin: 0;
  padding: 0;
  overflow-x: hidden;
}

.notification.blue {
  margin-top: 0 !important;
  margin-bottom: 15px !important;
  padding: 20px 25px !important; /* Tinggi diperbesar */
  min-height: 80px !important; /* Tinggi minimum diperbesar */
  display: flex !important;
  align-items: center !important;
}

.notification.blue .flex {
  width: 100% !important;
  align-items: center !important;
}

.notification.blue .icon {
  font-size: 30px !important; /* Icon diperbesar */
  margin-right: 15px !important;
}

.notification.blue b {
  font-size: 28px !important; /* Teks diperbesar */
  line-height: 1.2 !important;
}

.card.has-table {
  margin-top: 0 !important;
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
  text-align: center !important;
  vertical-align: middle !important;
  padding: 8px 4px !important;
}

.actions-cell .buttons {
  display: flex !important;
  justify-content: center !important;
  align-items: center !important;
  width: 100% !important;
  height: 100% !important;
  margin: 0 !important;
}

/* Ensure buttons are properly centered */
.actions-cell .button {
  margin: 2px !important;
  display: inline-flex !important;
  align-items: center !important;
  justify-content: center !important;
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

.card-header-search .control.has-icons-left .icon.is-left {
  position: absolute;
  left: 0;
  top: 50%;
  transform: translateY(-50%);
  z-index: 4;
  pointer-events: none;
}

.card-header-search .control.has-icons-left .input {
  padding-left: 2.5em;
  padding-right: 1em;
  position: relative;
}

.card-header-search .control.has-icons-left {
  position: relative;
  width: 300px; /* Atur lebar sesuai kebutuhan */
}

.card-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  flex-wrap: wrap;
  gap: 15px;
  padding: 1rem 1.5rem;
}

.card-header-title {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 15px;
}

.card-header-search {
  margin-left: auto;
  display: flex;
  align-items: center;
}

/* Responsive untuk mobile */
@media screen and (max-width: 768px) {
  #process-refund-modal .modal-card {
    width: 95vw;
    max-width: 95vw;
    max-height: 90vh;
    margin: 10px auto;
  }
  
  #process-refund-modal .modal-card-body {
    max-height: calc(90vh - 110px);
    padding: 0.75rem;
  }
  
  #process-refund-modal .modal-card-foot {
    flex-direction: column;
    gap: 0.5rem;
  }
  
  #process-refund-modal .modal-card-foot .button {
    width: 100%;
    justify-content: center;
  }

  .card-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  
  .card-header-search {
    margin-left: 0;
    width: 100%;
  }
  
  .card-header-search .control.has-icons-left {
    width: 100%;
  }
  
  .card-header-search .input {
    width: 100%;
  }

  .card-header-title {
    flex-direction: column;
    align-items: flex-start;
    gap: 10px;
  }
  
  .card-header-title .field.has-addons {
    margin-left: 0 !important;
    width: 100%;
  }
  
  .card-header-title .select.is-small {
    width: 100%;
  }
  
  .card-header-title .select.is-small select {
    width: 100%;
  }

  .modal-card {
    max-width: 95vw;
    max-height: 85vh;
    margin: 0 auto;
  }
  
  #payment-proof {
    max-height: 60vh;
    padding: 5px;
  }

  .actions-cell .buttons {
    flex-direction: column !important;
    gap: 4px !important;
  }
  
  .actions-cell .button {
    width: 100% !important;
    justify-content: center !important;
  }
  
  .actions-cell .tag {
    width: 100% !important;
    justify-content: center !important;
  }

  .actions-cell,
  .col-status {
    font-size: 0.75rem !important;
  }
  
  .actions-cell .tag,
  .col-status .tag {
    font-size: 0.75rem !important;
    padding: 3px 6px !important;
  }
  
  .actions-cell .button.is-small {
    font-size: 0.7rem !important;
    padding: 3px 6px !important;
  }
}

/* Modal sizing untuk detail - BERSIH */
#detail-modal .modal-card {
  width: 95vw;
  max-width: 1200px;
  max-height: 90vh;
}

#detail-modal .modal-card-body {
  max-height: calc(90vh - 140px);
  overflow-y: auto;
  padding: 0;
  background-color: transparent;
}

/* Table container di dalam modal - BERSIH */
#detail-modal .table-container {
  border: none;
  border-radius: 0;
  box-shadow: none;
  background-color: transparent;
}

/* Tombol close yang lebih terlihat */
.modal-close {
  background-color: white;
  border: 2px solid #dbdbdb;
  width: 32px;
  height: 32px;
}

.modal-close:hover {
  background-color: #f5f5f5;
}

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
  min-width: 1200px;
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

/* Column specific widths */
.col-no { width: 40px; text-align: center; }
.col-id-kostum { width: 80px; text-align: center; }
.col-foto { width: 80px; text-align: center; }
.col-nama-kostum { width: 180px; } /* Kurangi sedikit untuk memberi ruang size */
.col-size { width: 60px; text-align: center; } /* Kolom baru untuk size */
.col-penyedia { width: 100px; text-align: center; }
.col-harga { width: 100px; text-align: center; }
.col-durasi { width: 80px; text-align: center; }
.col-jumlah { width: 80px; text-align: center; }
.col-subtotal { width: 120px; text-align: center; }
.col-status { width: 150px; text-align: center; }

/* Compact styling for better space usage */
.akun-info {
  font-size: 0.8rem;
}

.tag {
  font-size: 0.7rem;
  padding: 2px 6px;
}

.button.is-small {
  font-size: 0.7rem;
  padding: 4px 8px;
}

/* Mobile responsiveness */
@media screen and (max-width: 1024px) {
  .transaksi-table {
    font-size: 0.75rem;
  }
  
  .transaksi-table th,
  .transaksi-table td {
    padding: 6px 4px;
  }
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

/* Detail Produk Modal - Simple Table Style */
.detail-header {
  background-color: #e3f2fd;
  color: #1976d2;
  padding: 1rem;
  border-radius: 6px;
  margin-bottom: 1rem;
  text-align: center;
}

.detail-header .title {
  color: #1976d2 !important;
  margin-bottom: 0;
}

/* Tabel detail produk - sama dengan tabel transaksi */
.detail-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.875rem;
  min-width: 800px;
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

@media screen and (max-width: 1024px) {
  .detail-table {
    font-size: 0.75rem;
    min-width: 850px; /* Adjust untuk kolom baru */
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
  
  .col-nama-kostum { width: 160px; } /* Adjust untuk mobile */
  .col-size { width: 50px; } /* Adjust untuk mobile */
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
  background-color: #e3f2fd;
  color: #1976d2;
  font-weight: 600;
  font-size: 0.8rem;
  text-align: center;
}

.detail-table tr:nth-child(even) {
  background-color: #f5fbff;
}

.detail-table tr:hover {
  background-color: #ebf5ff;
}

/* Column widths untuk detail table */
.col-no { width: 40px; text-align: center; }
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
  width: 48px;
  height: 48px;
  margin: 0 auto;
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

/* Total row styling */
.total-row th {
  background-color: #48c78e !important;
  color: white !important;
  font-size: 0.9rem;
  padding: 12px 6px;
}

/* Modal sizing untuk detail */
#detail-modal .modal-card {
  width: 95vw;
  max-width: 1200px;
  max-height: 90vh;
}

#detail-modal .modal-card-body {
  max-height: calc(90vh - 140px);
  overflow-y: auto;
  padding: 1rem;
  background-color: white;
}

#reject-modal .modal-card {
  max-width: 600px;
  width: 90vw;
}

#reject-modal .modal-card-body {
  padding: 1.5rem;
}

#reject-modal .modal-card-foot {
  padding: 1rem 1.5rem;
  justify-content: space-between;
  border-top: 1px solid #dbdbdb;
}

#reject-modal .textarea {
  resize: vertical;
  min-height: 100px;
}

#reject-modal .help {
  color: #666;
  font-size: 0.875rem;
  margin-top: 0.5rem;
}

#reject-modal .button.is-danger {
  background-color: #ff3860;
  border-color: #ff3860;
  color: white;
}

#reject-modal .button.is-danger:hover {
  background-color: #ff1443;
  border-color: #ff1443;
}

@media screen and (max-width: 768px) {
  .card-header {
    flex-direction: column;
    align-items: stretch;
    gap: 10px;
  }
  
  .card-header-search {
    margin-left: 0;
    width: 100%;
  }
  
  .card-header-search .control.has-icons-left {
    min-width: 250px;
  }
  
  .card-header-search .input {
    width: 100%;
  }

    #reject-modal .modal-card {
    width: 95vw;
    margin: 0 auto;
  }
  
  #reject-modal .modal-card-foot {
    flex-direction: column;
    gap: 10px;
  }
  
  #reject-modal .modal-card-foot .button {
    width: 100%;
  }

  .detail-header-section {
    flex-direction: column;
    gap: 1rem;
    align-items: stretch;
  }
  
  .detail-title-area {
    text-align: center;
  }
  
  .detail-actions {
    justify-content: center;
  }
  
  .detail-actions .button {
    flex: 1;
    min-width: 120px;
  }
  
  .detail-product-section {
    padding: 0.5rem;
    margin-top: 1rem;
  }

  #detail-modal .modal-card {
    width: 98vw;
    margin: 0 10px;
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
}

@media screen and (max-width: 480px) {
  .detail-actions {
    flex-direction: column;
  }
  
  .detail-actions .button {
    width: 100%;
  }
  
  .detail-title-area .title {
    font-size: 1.25rem;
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

@keyframes bounce {
    0%, 20%, 50%, 80%, 100% {
        transform: translateY(0);
    }
    40% {
        transform: translateY(-10px);
    }
    60% {
        transform: translateY(-5px);
    }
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

.notification-empty {
  padding: 40px 20px;
  text-align: center;
  color: #9ca3af;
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

.aside {
  position: fixed !important;
  top: 0 !important;
  left: 0 !important;
  width: 260px !important;
  height: 100vh !important;
  z-index: 100 !important;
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

#payment-modal .modal-card {
  width: 80vw !important;
  max-width: 800px !important;
  max-height: 85vh !important;
}

#payment-modal .modal-card-body {
  padding: 1rem !important;
  max-height: calc(85vh - 140px) !important;
  display: flex !important;
  justify-content: center !important;
  align-items: center !important;
  background-color: #f8f9fa !important;
}

/* Gambar bukti pembayaran - Diperkecil */
#payment-proof {
  max-width: 90% !important;
  max-height: 65vh !important;
  width: auto !important;
  height: auto !important;
  object-fit: contain !important;
  border-radius: 8px !important;
  box-shadow: 0 2px 6px rgba(0,0,0,0.1) !important;
  background-color: white !important;
  padding: 8px !important;
  border: 1px solid #e0e0e0 !important;
}

/* Footer modal - lebih compact */
#payment-modal .modal-card-foot {
  padding: 0.75rem 1rem !important;
  justify-content: flex-end !important;
  gap: 0.5rem !important;
}

/* Header modal - lebih compact */
#payment-modal .modal-card-head {
  padding: 0.75rem 1rem !important;
}

/* Loading indicator - disesuaikan */
#payment-modal #loading-image {
  padding: 2rem !important;
  text-align: center !important;
}

/* Responsive untuk mobile */
@media screen and (max-width: 768px) {
  #payment-modal .modal-card {
    width: 95vw !important;
    max-width: 95vw !important;
    max-height: 90vh !important;
    margin: 10px auto !important;
  }
  
  #payment-modal .modal-card-body {
    max-height: calc(90vh - 120px) !important;
    padding: 0.5rem !important;
  }
  
  #payment-proof {
    max-width: 95% !important;
    max-height: 60vh !important;
    padding: 5px !important;
  }
  
  #payment-modal .modal-card-foot {
    flex-direction: column !important;
    gap: 0.5rem !important;
  }
  
  #payment-modal .modal-card-foot .button {
    width: 100% !important;
    justify-content: center !important;
  }
}

/* Untuk layar sangat kecil */
@media screen and (max-width: 480px) {
  #payment-modal .modal-card {
    margin: 5px auto !important;
    max-height: 95vh !important;
  }
  
  #payment-modal .modal-card-body {
    max-height: calc(95vh - 110px) !important;
  }
  
  #payment-proof {
    max-height: 55vh !important;
  }
}

.detail-table .tag.is-light.is-info.is-small {
  background-color: transparent !important;

  color: #3273dc !important;
  font-weight: 600;
}

.detail-table .tag.is-light.is-success.is-small {
  background-color: transparent !important;

  color: #48c78e !important;
  font-weight: 600;
}

/* Opsional: Tambahkan sedikit padding untuk tampilan yang lebih baik */
.detail-table .tag.is-small {
  padding: 4px 8px !important;
}

.navbar-item .navbar-link .icon {
  position: relative !important;
}

#notification-bell .icon {
  position: relative !important;
  display: inline-block !important;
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

.pagination {
    display: flex;
    justify-content: center;
    align-items: center;
    margin: 20px 0;
    padding: 15px;
    background-color: #f8f9fa;
    border-top: 1px solid #e9ecef;
}

.pagination-info {
    margin: 0 15px;
    font-size: 14px;
    color: #6c757d;
}

.pagination-link {
    display: inline-block;
    padding: 8px 12px;
    margin: 0 2px;
    border: 1px solid #dee2e6;
    border-radius: 4px;
    text-decoration: none;
    color: #007bff;
    background-color: white;
    transition: all 0.2s;
}

.pagination-link:hover {
    background-color: #e9ecef;
    border-color: #dee2e6;
}

.pagination-link.current {
    background-color: #007bff;
    color: white;
    border-color: #007bff;
}

.pagination-link.disabled {
    color: #6c757d;
    pointer-events: none;
    background-color: #f8f9fa;
    border-color: #dee2e6;
}

.actions-cell,
.col-status {
  font-size: 0.8rem !important; /* Sama dengan teks "Transaksi divalidasi" */
  font-family: inherit !important;
  line-height: 1.2 !important;
}

.actions-cell .tag {
  font-size: 0.8rem !important;
  font-weight: 500 !important;
  padding: 4px 8px !important;
  height: auto !important;
  line-height: 1.2 !important;
}

.col-status .tag {
  font-size: 0.8rem !important;
  font-weight: 500 !important;
  padding: 4px 8px !important;
  height: auto !important;
  line-height: 1.2 !important;
}

.col-status span:not(.tag) {
  display: inline-block !important;
  color: #333 !important;
  font-weight: 500 !important;
  font-size: 0.8rem !important;
  line-height: 1.2 !important;
  background: transparent !important;
  padding: 0 !important;
  border: none !important;
}

/* Hapus background dari tag is-primary di kolom status jika diperlukan */
.col-status .tag.is-primary {
  background-color: #e3f2fd !important;
  color: #1976d2 !important;
  border: 1px solid #90caf9 !important;
  font-weight: 500 !important;
}

.actions-cell .button.is-small {
  font-size: 0.75rem !important;
  padding: 4px 8px !important;
  height: auto !important;
  line-height: 1.2 !important;
}

.actions-cell .button .icon {
  font-size: 0.9rem !important;
}

/* Pastikan semua elemen di kolom aksi dan status memiliki tinggi yang konsisten */
.actions-cell .buttons,
.col-status > * {
  min-height: 24px !important;
  display: flex !important;
  align-items: center !important;
  justify-content: center !important;
}

/* Center align buttons in actions cell */
.actions-cell .buttons.is-centered {
  display: flex !important;
  justify-content: center !important;
  align-items: center !important;
  width: 100% !important;
}

/* Ensure tags are properly centered */
.actions-cell .tag.is-success,
.actions-cell .tag.is-danger,
.actions-cell .tag.is-warning {
  display: inline-flex !important;
  justify-content: center !important;
  align-items: center !important;
  min-width: 80px !important; /* Memberikan lebar minimum untuk konsistensi */
}

.transaksi-table td.actions-cell {
  height: 60px !important; /* Tinggi konsisten untuk semua baris */
}

#process-refund-modal .modal-card {
  width: 95vw;
  max-width: 500px; /* Diperkecil dari sebelumnya */
  max-height: 85vh;
}

#process-refund-modal .modal-card-head {
  padding: 0.75rem 1rem; /* Lebih compact */
}

#process-refund-modal .modal-card-body {
  padding: 1rem; /* Diperkecil */
  max-height: calc(85vh - 120px); /* Diperkecil */
  overflow-y: auto;
}

#process-refund-modal .modal-card-foot {
  padding: 0.75rem 1rem; /* Lebih compact */
  justify-content: flex-end;
  gap: 0.5rem;
}

.col-status span:not(.tag):not(.icon) {
  display: inline-block !important;
  color: #333 !important;
  font-weight: 500 !important;
  font-size: 0.8rem !important;
  line-height: 1.2 !important;
  background: transparent !important;
  padding: 0 !important;
  border: none !important;
  min-height: 20px !important;
  vertical-align: middle !important;
}

/* Style khusus untuk status tidak tersedia */
.col-status span[style*="font-style: italic"] {
  color: #999 !important;
  font-weight: 400 !important;
}
</style>

</head>
<body>
<div id="app">
<!-- SIDEBAR SAMA DENGAN tabless.php -->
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
      <li class="active">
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

<!-- Navbar -->
<nav class="navbar is-fixed-top is-hidden-mobile">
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
          <div class="notification-header">
            Notifikasi Baru
            <button class="button is-small is-text" onclick="markAllAsRead(event)" style="float: right; font-size: 0.8rem; color: #485fc7;">
              Tandai semua dibaca
            </button>
          </div>
          
          <div id="notifications-container">
            <!-- Notifications will be loaded here -->
            <div class="notification-loading" style="text-align: center; padding: 20px;">
              <span style="font-size: 0.9rem; color: #666;">Memuat notifikasi...</span>
            </div>
          </div>
          
          <div style="padding: 15px 20px; text-align: center; background-color: #fafafa; border-radius: 0 0 6px 6px; border-top: 1px solid #e9ecef;">
            <strong><a href="#" onclick="viewAllNotifications()" style="color: #485fc7; font-size: 14px;">Lihat semua notifikasi</a></strong>
          </div>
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

<!-- KONTEN UTAMA TRANSAKSI -->
<section class="section main-section" style="margin-left: 260px; margin-top: 60px; padding: 1rem; width: calc(100% - 260px); min-height: calc(100vh - 60px); position: relative; z-index: 1; background: white;">
  <?php if (!empty($alertMessage)): ?>
  <div class="notification <?= $alertType === 'success' ? 'is-success' : 'is-danger' ?>" id="alert-message">
    <button class="delete" onclick="closeAlert()"></button>
    <strong><?= $alertType === 'success' ? 'Sukses!' : 'Error!' ?></strong>
    <?= $alertMessage ?>
  </div>
  <?php endif; ?>

  <div class="notification blue">
    <div class="flex flex-col md:flex-row items-center justify-between space-y-3 md:space-y-0">
      <div>
        <span class="icon" style="font-size:25px"><i class="mdi mdi-cash-multiple"></i></span>
        <b style="font-size : 25px">Data Transaksi</b>
      </div>
    </div>
  </div>

  <div class="card has-table">
    <header class="card-header">
      <div class="card-header-title">
        <span class="icon"><i class="mdi mdi-currency-usd"></i></span>
        <span>Daftar Transaksi</span>

        <!-- Filter Status Dropdown -->
        <div class="field has-addons" style="margin-left: 20px;">
          <div class="control">
            <div class="select is-small">
              <select id="status-filter" onchange="filterByStatus()">
                <option value="">Semua Status</option>
                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?>>Menunggu Validasi Admin</option>
                <option value="rejected" <?= $status_filter === 'rejected' ? 'selected' : '' ?>>Ditolak Admin</option>
                <option value="refund_request" <?= $status_filter === 'refund_request' ? 'selected' : '' ?>>Request Refund</option>
              </select>
            </div>
          </div>
        </div>
      </div>
      <div class="card-header-search">
        <form method="GET" action="transaksi.php" class="search-form">
          <input type="hidden" name="status_filter" value="<?= htmlspecialchars($status_filter) ?>">
          <div class="control has-icons-left">
            <input class="input" type="text" name="search" placeholder="Cari transaksi..." value="<?= htmlspecialchars($search) ?>">
            <span class="icon is-left">
              <i class="mdi mdi-magnify"></i>
            </span>
          </div>
        </form>
      </div>
    </header>
    <div class="card-content">
      <div class="table-container">
        <table class="transaksi-table">
          <thead>
            <tr>
              <th class="col-no">No</th>
              <th class="col-id">ID</th>
              <th class="col-akun">Akun</th>
              <th class="col-hp">Telepon</th>
              <th class="col-bank">Bank Cust</th>
              <th class="col-rekening">No Rek</th>
              <th class="col-tujuan">Bank Tujuan</th>
              <th class="col-harga">Total</th>
              <th class="col-tanggal">Tanggal</th>
              <th class="col-bukti">Bukti</th>
              <th class="col-detail">Detail Produk</th>
              <th class="col-aksi">Aksi</th>
              <th class="col-status">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php
            if ($result->num_rows > 0):
                $counter = ($page - 1) * $records_per_page + 1;
                while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <td><?= $counter++; ?></td>
                        <td><small><?= htmlspecialchars($row['id_transaksi']); ?></small></td>
                        <td>
                          <div class="akun-info">
                              <span class="username"><?= htmlspecialchars(substr($row['nama_penyewa'], 0, 12)); ?><?= strlen($row['nama_penyewa']) > 12 ? '...' : ''; ?></span>
                          </div>
                        </td>
                        <td><?= htmlspecialchars($row['nomor_hp']); ?></td>
                        <td><?= htmlspecialchars($row['user_bank']); ?></td>
                        <td><?= htmlspecialchars($row['user_account_number']); ?></td>
                        <td><?= htmlspecialchars($row['payment_account']); ?></td>
                        <td><small>Rp <?= number_format($row['total_harga'], 0, ',', '.'); ?></small></td>
                        <td><small><?= date('d/m/Y', strtotime($row['tanggal_transaksi'])); ?></small></td>
                        <td>
                          <?php if (!empty($row['payment_proof_path']) && file_exists('indexuser/' . $row['payment_proof_path'])): ?>
                              <?php 
                              $fileExt = strtolower(pathinfo($row['payment_proof_path'], PATHINFO_EXTENSION));
                              ?>
                              <button class="button is-small is-info view-payment" 
                                      data-bukti="<?= htmlspecialchars($row['payment_proof_path']) ?>"
                                      data-type="<?= $fileExt ?>"
                                      title="Lihat Bukti Pembayaran">
                                  <span class="icon">
                                      <?php if (in_array($fileExt, ['jpg', 'jpeg', 'png'])): ?>
                                          <i class="mdi mdi-file-image"></i>
                                      <?php else: ?>
                                          <i class="mdi mdi-file-pdf"></i>
                                      <?php endif; ?>
                                  </span>
                              </button>
                          <?php elseif (!empty($row['payment_proof_path'])): ?>
                              <span class="tag is-danger" title="File Tidak Ditemukan">Error</span>
                          <?php else: ?>
                              <span class="tag is-warning">Kosong</span>
                          <?php endif; ?>
                      </td>
                      <td>
                          <button class="button is-small is-primary view-detail" 
                                  data-id="<?= $row['id_transaksi']; ?>"
                                  title="Lihat Detail Produk">
                              <span class="icon"><i class="mdi mdi-eye"></i></span>
                          </button>
                      </td>
                        <td class="actions-cell" style="text-align: center; vertical-align: middle;">
                          <div class="buttons is-centered">
                            <?php if ($row['display_status'] === 'admin_refunded' || (!empty($row['admin_refund_status']) && $row['admin_refund_status'] === 'processed')): ?>
                              <!-- Refund sudah diproses - tampilkan status selesai -->
                              <span class="tag is-success">Refund Telah Dikirim</span>

                            <?php elseif ($row['pending_refund_requests'] > 0): ?>
                              <!-- Ada request refund pending - tampilkan tombol refund -->
                              <button class="button is-small is-warning refund-btn" 
                                      data-refund-request-id="<?= $row['refund_request_id'] ?>" 
                                      data-id-transaksi="<?= htmlspecialchars($row['id_transaksi']) ?>">
                                <span class="icon"><i class="mdi mdi-cash-refund"></i></span>
                                <span>Refund</span>
                              </button>

                            <?php elseif ($row['status_validasi'] === 'pending'): ?>
                              <!-- Transaksi baru masuk - tampilkan tombol validasi -->
                              <button class="button is-small is-success validasi-btn" 
                                      data-id="<?= $row['id_transaksi']; ?>"
                                      data-nama="<?= htmlspecialchars($row['nama_penyewa']); ?>"
                                      title="Validasi Pembayaran">
                                <span class="icon"><i class="mdi mdi-check"></i></span>
                              </button>
                              
                              <button class="button is-small is-danger reject-payment" 
                                      data-id="<?= $row['id_transaksi']; ?>"
                                      title="Tolak Pembayaran">
                                <span class="icon"><i class="mdi mdi-close"></i></span>
                              </button>
                            
                            <?php elseif ($row['status_validasi'] === 'rejected'): ?>
                              <!-- PERBAIKAN: Setelah ditolak admin, kolom aksi menampilkan teks "Transaksi ditolak" -->
                              <span class="tag is-danger">Transaksi ditolak</span>

                            <?php else: ?>
                              <span class="tag is-success">Disetujui</span>
                            <?php endif; ?>
                          </div>
                        </td>
                        <td class="col-status" style="padding: 18px 15px; text-align: center; vertical-align: middle;">
                          <?php 
                          $statusValidasi = trim($row['status_validasi']); // Trim untuk handle empty string
                          
                          // Cek refund dulu
                          if ($row['display_status'] === 'admin_refunded' || 
                              (!empty($row['admin_refund_status']) && $row['admin_refund_status'] === 'processed') || 
                              $statusValidasi === 'refunded'): ?>
                            <span class="tag is-success">
                              <span class="icon"><i class="mdi mdi-check-circle"></i></span>
                              <span>Refund Berhasil</span>
                            </span>
                            
                          <?php elseif ($statusValidasi === 'approved'): ?>
                            <span style="color: #333; font-weight: 500; font-size: 0.8rem; display: inline-block;">Transaksi divalidasi</span>
                                
                          <?php elseif ($statusValidasi === 'costume_received'): ?>
                            <span class="tag is-success">Kostum Diterima Penyewa</span>
                            
                          <?php elseif ($statusValidasi === 'pending'): ?>
                            <?php if ($row['pending_refund_requests'] > 0): ?>
                              <span class="tag is-warning">Penyewa Mengajukan Refund</span>
                            <?php else: ?>
                              <span class="tag is-warning">Menunggu Validasi Admin</span>
                            <?php endif; ?>
                            
                          <?php elseif ($statusValidasi === 'rejected'): ?>
                            <span class="tag is-danger">Ditolak Admin</span>
                            
                          <?php elseif ($statusValidasi === 'provider_rejected'): ?>
                            <span class="tag is-danger">Ditolak Penyedia</span>
                            
                          <?php elseif (empty($statusValidasi) || $statusValidasi === ''): ?>
                            <!-- PERBAIKAN UTAMA: Handle status kosong/empty -->
                            <span style="color: #999; font-weight: 400; font-size: 0.75rem; display: inline-block; font-style: italic;">
                              Status tidak tersedia
                            </span>
                            
                          <?php else: ?>
                            <!-- Fallback untuk status lain yang tidak dikenali -->
                            <span style="color: #666; font-weight: 500; font-size: 0.8rem; display: inline-block;">
                              <?= ucfirst(str_replace('_', ' ', $statusValidasi)) ?>
                            </span>
                          <?php endif; ?>
                        </td>
                    </tr>
                <?php endwhile; else: ?>
                    <tr>
                        <td colspan="16" style="text-align: center; padding: 20px;">Tidak ada data transaksi.</td>
                    </tr>
            <?php endif; ?>
        </tbody>
        </table>
      </div>
      <?php if ($total_pages > 1): ?>
      <div class="pagination">
        <?php if ($page > 1): ?>
          <a class="pagination-link" href="?page=<?= $page - 1 ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&search=<?= urlencode($search) ?>">«</a>
        <?php else: ?>
          <span class="pagination-link disabled">«</span>
        <?php endif; ?>

        <?php
        // Tampilkan maksimal 5 halaman di sekitar halaman aktif
        $start_page = max(1, $page - 2);
        $end_page = min($total_pages, $page + 2);
        
        for ($i = $start_page; $i <= $end_page; $i++): 
        ?>
          <?php if ($i == $page): ?>
            <span class="pagination-link current"><?= $i ?></span>
          <?php else: ?>
            <a class="pagination-link" href="?page=<?= $i ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
          <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $total_pages): ?>
          <a class="pagination-link" href="?page=<?= $page + 1 ?>&status_filter=<?= htmlspecialchars($status_filter) ?>&search=<?= urlencode($search) ?>">»</a>
        <?php else: ?>
          <span class="pagination-link disabled">»</span>
        <?php endif; ?>

        <span class="pagination-info">
          Halaman <?= $page ?> dari <?= $total_pages ?> 
        </span>
      </div>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Modal Bukti Pembayaran -->
<div id="payment-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-file-image"></i></span>
        Bukti Pembayaran
      </p>
      <button class="delete" aria-label="close"></button>
    </header>
    <section class="modal-card-body">
      <div class="has-text-centered">
        <img id="payment-proof" src="" alt="Bukti Pembayaran" style="display: none;">
        <div id="loading-image" class="has-text-centered">
          <span class="icon is-large">
            <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
          </span>
          <p>Memuat gambar...</p>
        </div>
      </div>
    </section>
    <footer class="modal-card-foot">
      <button class="button" onclick="downloadImage()">
        <span class="icon"><i class="mdi mdi-download"></i></span>
        <span>Download</span>
      </button>
      <button class="button" onclick="closeModal()">Tutup</button>
    </footer>
  </div>
</div>

<div id="detail-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-package-variant"></i></span>
        Detail Produk Transaksi
      </p>
      <button class="delete" aria-label="close"></button>
    </header>
    <section class="modal-card-body">
      <div id="detail-content">
        <div class="has-text-centered">
          <span class="icon is-large">
            <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
          </span>
          <p>Memuat detail produk...</p>
        </div>
      </div>
    </section>
    <footer class="modal-card-foot">
      <button class="button" onclick="closeModal()">Tutup</button>
    </footer>
  </div>
</div>

<!-- Modal Tolak Pembayaran -->
<div id="reject-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card">
    <header class="modal-card-head">
      <p class="modal-card-title">
        <span class="icon"><i class="mdi mdi-close-circle"></i></span>
        Tolak Transaksi
      </p>
      <button class="delete" aria-label="close"></button>
    </header>
    <form method="POST" action="tolak_pembayaran.php" id="reject-form">
      <section class="modal-card-body">
        <input type="hidden" name="id_transaksi" id="reject-id">
        
        <div class="field">
          <label class="label">Alasan Penolakan</label>
          <div class="control">
            <textarea class="textarea" 
                     name="alasan" 
                     placeholder="Masukkan alasan mengapa transaksi ini ditolak..." 
                     rows="4"
                     required></textarea>
          </div>
          <p class="help">Berikan alasan yang jelas agar penyewa dapat memahami mengapa transaksi ditolak.</p>
        </div>
      </section>
      <footer class="modal-card-foot">
        <button type="submit" class="button is-danger">
          <span class="icon"><i class="mdi mdi-close-circle"></i></span>
          <span>Tolak Transaksi</span>
        </button>
        <button type="button" class="button" onclick="closeModal()">
          <span>Batal</span>
        </button>
      </footer>
    </form>
  </div>
</div>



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
      <!-- Tampilkan alasan penolakan dari penyedia -->
      <div class="field">
        <label class="label"></label>
        <div class="control">
          <div class="notification is-danger is-light" id="process-rejection-reason-display">
            <!-- Akan diisi dengan JavaScript -->
          </div>
        </div>
      </div>
      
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
                       accept="image/*,application/pdf" required>
                <span class="file-cta">
                  <span class="file-icon">
                    <i class="mdi mdi-upload"></i>
                  </span>
                  <span class="file-label">
               .
                  </span>
                </span>
                <span class="file-name" id="process-refund-file-name">
            
                </span>
              </label>
            </div>
          </div>
          <p class="help">Upload bukti transfer refund (gambar atau PDF, max 5MB)</p>
        </div>
        
        <div class="field">
          <label class="label">Catatan Refund (Opsional)</label>
          <div class="control">
            <textarea class="textarea" name="catatan_refund" id="process-refund-notes"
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
let notificationDropdownVisible = false;
let clientSideReadNotifications = [];
let lastSeenUnreadCount = 0;


document.addEventListener('DOMContentLoaded', function() {
  const badge = document.getElementById('notification-badge');
  const allNotifKeys = ['akun', 'transaksi', 'laporan', 'refund', 'pencairan'];
  
  
  // Buat objek defaultSnapshot yang lengkap (hanya sekali)
  const defaultSnapshot = {};
  allNotifKeys.forEach(key => defaultSnapshot[key] = 0);


  const processRefundFile = document.getElementById('process-refund-file');
if (processRefundFile) {
  processRefundFile.addEventListener('change', function() {
    const fileName = this.files[0] ? this.files[0].name : '';
    document.getElementById('process-refund-file-name').textContent = fileName;
  });
}

// GANTI event listener untuk submit button process refund
const submitProcessRefundBtn = document.getElementById('submit-process-refund-btn');
if (submitProcessRefundBtn) {
  submitProcessRefundBtn.addEventListener('click', function() {
    const form = document.getElementById('process-refund-form');
    const formData = new FormData(form);
    
    // Validate file
    const fileInput = document.getElementById('process-refund-file');
    if (!fileInput.files[0]) {
      showNotificationToast('Silakan pilih file bukti refund terlebih dahulu!', 'danger');
      return;
    }
    
    // Validate file size (5MB)
    if (fileInput.files[0].size > 5 * 1024 * 1024) {
      showNotificationToast('Ukuran file tidak boleh lebih dari 5MB!', 'danger');
      return;
    }
    
    // Show loading state
    this.classList.add('is-loading');
    this.disabled = true;
    
    // Kirim data ke proses_refund.php
    fetch('proses_refund.php', {
      method: 'POST',
      body: formData
    })
    .then(response => {
      if (!response.ok) {
        throw new Error(`HTTP Error ${response.status}`);
      }
      return response.text();
    })
    .then(textResponse => {
      if (textResponse.trim().startsWith("<!DOCTYPE") || textResponse.trim().startsWith("<html")) {
        throw new Error("Server returned HTML instead of JSON");
      }
      return JSON.parse(textResponse);
    })
    .then(data => {
      if (data.success) {
        showNotificationToast('Refund berhasil diproses!', 'success');
        closeModal();
        setTimeout(() => {
          location.reload();
        }, 1500);
      } else {
        throw new Error(data.message || 'Gagal memproses refund');
      }
    })
    .catch(error => {
      console.error('Error:', error);
      showNotificationToast('Error: ' + error.message, 'danger');
    })
    .finally(() => {
      this.classList.remove('is-loading');
      this.disabled = false;
    });
  });
}
    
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

  fetch('transaksi.php?ajax=notifications')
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

    setupRefundRequestButtons();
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
    
    // Refresh notifikasi saat dropdown dibuka
    refreshNotifications();
    
    // Simpan snapshot detail_counts terakhir ke localStorage saat dropdown DIBUKA
    fetch('transaksi.php?ajax=notifications')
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
  
  markNotificationAsRead(notifId);
  handleNotificationClick(notifType, notifId);
  
  setTimeout(() => {
    closeNotifications();
  }, 500);
}

function markAllAsRead(event) {
  event.preventDefault();
  event.stopPropagation();
  
  fetch('transaksi.php?ajax=mark_all_read')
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

function viewAllNotifications() {
  console.log('View all notifications clicked');
  closeNotifications();
  // Arahkan ke halaman notifikasi lengkap jika diperlukan
  // window.location.href = 'notifications.php';
}

function markNotificationAsRead(notifId) {
  fetch(`transaksi.php?ajax=mark_read&id=${notifId}`)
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
  fetch('transaksi.php?ajax=notifications')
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
  
  // PERBAIKAN: Handle kasus tidak ada notifikasi
  if (!notifications || notifications.length === 0) {
    container.innerHTML = `
      <div class="notification-item" style="text-align: center; color: #6c757d; padding: 20px;">
        🔔 Tidak ada notifikasi baru
      </div>
    `;
    return;
  }
  
  notifications.forEach(notif => {
    const isReadOnClientSide = clientSideReadNotifications.includes(notif.id);
    const finalReadStatus = notif.read || isReadOnClientSide;
    
    const item = document.createElement('a');
    item.className = `notification-item ${finalReadStatus ? 'is-read' : 'is-unread'}`;
    item.href = '#';
    item.setAttribute('data-id', notif.id);
    item.setAttribute('data-type', notif.type);
    item.onclick = function(event) { handleNotificationItemClick(event, notif.id, notif.type); };
    
    // PERBAIKAN: Gunakan icon emoji yang sesuai seperti di tabless.php
    const iconMap = {
      'user': '👤',
      'transaction': '💳', 
      'laporan': '📋',
      'refund': '💸',
      'pencairan': '💰',
      'info': 'ℹ️'
    };
    
    item.innerHTML = `
      <div style="display: flex; align-items: flex-start; gap: 12px;">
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
      showNotificationToast('Menampilkan transaksi yang perlu validasi...');
      setTimeout(() => {
        const table = document.querySelector('table');
        if (table) {
          table.scrollIntoView({ behavior: 'smooth', block: 'start' });
          highlightPendingTransactions();
        }
      }, 500);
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


function highlightPendingTransactions() {
  const rows = document.querySelectorAll('table tbody tr');
  
  rows.forEach(row => {
    const validasiButton = row.querySelector('.validasi-btn');
    if (validasiButton) {
      // Highlight baris transaksi pending
      row.style.backgroundColor = '#fff3cd';
      row.style.border = '2px solid #ffc107';
      row.style.transition = 'all 0.3s ease';
      
      // Scroll ke row yang pertama
      row.scrollIntoView({ behavior: 'smooth', block: 'center' });
      
      // Hilangkan highlight setelah 10 detik
      setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.border = '';
      }, 10000);
    }
  });
}

function highlightPendingPayments() {
  const rows = document.querySelectorAll('table tbody tr');
  
  rows.forEach(row => {
    const rejectButton = row.querySelector('.reject-payment');
    if (rejectButton) {
      // Highlight baris pembayaran yang perlu review
      row.style.backgroundColor = '#f8d7da';
      row.style.border = '2px solid #dc3545';
      row.style.transition = 'all 0.3s ease';
      
      // Hilangkan highlight setelah 10 detik
      setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.border = '';
      }, 10000);
    }
  });
}

function highlightCostumeStatus(statusType) {
    const rows = document.querySelectorAll('table tbody tr');
    let foundRows = 0;
    
    rows.forEach(row => {
        const statusCell = row.querySelector('td.col-status');
        if (statusCell) {
            const statusText = statusCell.textContent.toLowerCase();
            
            if ((statusType === 'costume_received' && 
                 (statusText.includes('diterima') || statusText.includes('diambil')))) {
                
                // Highlight baris
                row.style.backgroundColor = '#d1ecf1';
                row.style.border = '2px solid #0dcaf0';
                row.style.transition = 'all 0.3s ease';
                foundRows++;
                
                // Scroll ke row pertama yang ditemukan
                if (foundRows === 1) {
                    row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                
                // Hilangkan highlight setelah 15 detik
                setTimeout(() => {
                    row.style.backgroundColor = '';
                    row.style.border = '';
                }, 15000);
            }
        }
    });
    
    if (foundRows > 0) {
        showNotificationToast(`Menampilkan ${foundRows} transaksi dengan status kostum diterima`, 'info');
    } else {
        showNotificationToast('Tidak ada transaksi dengan status tersebut yang ditemukan', 'warning');
    }
}

function updateNotificationBadge() {
  const unreadItems = document.querySelectorAll('.notification-item.is-unread').length;
  const badge = document.getElementById('notification-badge');
  
  if (unreadItems > 0) {
    badge.style.display = 'flex'; // SAMA DENGAN TABLESS
    badge.textContent = unreadItems;
  } else {
    badge.style.display = 'none'; // SAMA DENGAN TABLESS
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

function closeAlert() {
  const alert = document.getElementById('alert-message');
  if (alert) {
    alert.style.display = 'none';
  }
}

document.addEventListener('DOMContentLoaded', function() {
  const alert = document.getElementById('alert-message');
  if (alert) {
    setTimeout(function() {
      alert.style.opacity = '0';
      setTimeout(function() {
        alert.style.display = 'none';
      }, 300);
    }, 5000);
  }

  const rejectForm = document.getElementById('reject-form');
  if (rejectForm) {
    rejectForm.addEventListener('submit', function(e) {
      const textarea = this.querySelector('textarea[name="alasan"]');
      if (!textarea || !textarea.value.trim()) {
        e.preventDefault();
        alert('Alasan penolakan harus diisi!');
        if (textarea) textarea.focus();
        return false;
      }
      
      // Konfirmasi sebelum submit
      const idTransaksi = this.querySelector('#reject-id').value;
      if (!confirm(`Apakah Anda yakin ingin menolak transaksi ${idTransaksi}?\n\nAlasan: ${textarea.value.trim()}`)) {
        e.preventDefault();
        return false;
      }
      
      // Show loading state
      const submitBtn = this.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span><span>Menolak...</span>';
        submitBtn.disabled = true;
      }
      
      return true; // Allow form submission
    });
  }
  
  // Close notifications when clicking outside
 document.addEventListener('click', function(event) {
    const dropdown = document.getElementById('notification-dropdown');
    const menu = document.getElementById('notification-menu');
    
    if (dropdown && !dropdown.contains(event.target) && notificationDropdownVisible) {
      closeNotifications();
    }
  });

  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeNotifications();
    }
  });
});

window.addEventListener('load', function() {
  console.log('Window loaded - Starting initialization');
  
  // Gunakan setTimeout untuk memastikan DOM fully rendered
  setTimeout(function() {
    initializeEventListeners();
  }, 1000);
});

function setupRefundButtons() {
    document.querySelectorAll('.refund-btn').forEach(button => {
        button.addEventListener('click', function() {
            const idTransaksi = this.getAttribute('data-id');
            const namaCustomer = this.getAttribute('data-nama');
            showRefundModal(idTransaksi, namaCustomer);
        });
    });
}

function showRefundModal(idTransaksi, namaCustomer) {
    // Set transaction ID
    document.getElementById('refund-transaction-id').textContent = idTransaksi;
    document.getElementById('refund-id-transaksi').value = idTransaksi;
    
    // Reset form
    document.getElementById('refund-form').reset();
    document.getElementById('refund-file-name').textContent = '';
    
    // Fetch rejection reason
    fetch('get_rejection_reason.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'id_transaksi=' + encodeURIComponent(idTransaksi)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            let reasonDisplay = '';
            data.reasons.forEach(reason => {
                reasonDisplay += `
                    <div class="mb-2">
                        <strong>Penyedia:</strong> ${reason.provider_name}<br>
                        <strong>Produk:</strong> ${reason.product_name}<br>
                        <strong>Alasan:</strong> ${reason.reason}<br>
                        <small class="has-text-grey">Ditolak pada: ${reason.created_at}</small>
                    </div>
                `;
            });
            document.getElementById('rejection-reason-display').innerHTML = reasonDisplay;
        } else {
            document.getElementById('rejection-reason-display').innerHTML = 
                '<p class="has-text-danger"></p>';
        }
    })
    .catch(error => {
        console.error('Error:', error);
        document.getElementById('rejection-reason-display').innerHTML = 
            '<p class="has-text-danger">Error: ' + error.message + '</p>';
    });
    
    // Show modal
    document.getElementById('refund-modal').classList.add('is-active');
}

function closeRefundModal() {
    document.getElementById('refund-modal').classList.remove('is-active');
}

// Handle file input
document.getElementById('refund-file').addEventListener('change', function() {
    const fileName = this.files[0] ? this.files[0].name : '';
    document.getElementById('refund-file-name').textContent = fileName;
});

// Handle refund submission
document.getElementById('submit-refund-btn').addEventListener('click', function() {
    const form = document.getElementById('refund-form');
    const formData = new FormData(form);
    
    // Validate file
    const fileInput = document.getElementById('refund-file');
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
    
    console.log('=== DEBUG REFUND SUBMISSION ===');
    console.log('Form Data entries:');
    for (let [key, value] of formData.entries()) {
        console.log(`${key}:`, value);
    }
    
    // Submit form dengan validasi response yang tepat - DIPERBAIKI
    fetch('proses_refund.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Response status:', response.status);
        
        if (!response.ok) {
            throw new Error(`HTTP Error ${response.status}`);
        }
        
        return response.text();
    })
    .then(textResponse => {
        console.log('Raw response:', textResponse.substring(0, 100));
        
        // Simple validation - check if starts with HTML
        if (textResponse.trim().startsWith("<!DOCTYPE") || textResponse.trim().startsWith("<html")) {
            throw new Error("Server returned HTML instead of JSON");
        }
        
        // Parse JSON
        const data = JSON.parse(textResponse);
        
        if (data.success) {
            showToast('Refund berhasil diproses!', 'success');
            closeRefundModal();
            setTimeout(() => {
                location.reload();
            }, 1000);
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


function initializeEventListeners() {
  console.log('Initializing event listeners...');
  
  // Setup dengan metode yang lebih reliable
  setupPaymentButtons();
  setupDetailButtons();
  setupValidasiButtons();
  setupRejectButtons();
  setupModalClosers();
  setupRefundButtons();
  setupModalCloseEvents();
  setupNavbarEvents();
  setupModalClosers();
  
  console.log('Event listeners setup complete');
}

function setupValidasiButtons() {
  const validasiButtons = document.querySelectorAll('.validasi-btn');
  console.log('Setting up validasi buttons, found:', validasiButtons.length);
  
  validasiButtons.forEach((button, index) => {
    // Clone node untuk menghapus semua event listener
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);
    
    // Tambahkan event listener baru
    newButton.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      console.log(`Validasi button ${index} clicked!`);
      
      const idTransaksi = this.getAttribute('data-id');
      const namaCustomer = this.getAttribute('data-nama');
      
      console.log('ID Transaksi:', idTransaksi, 'Nama:', namaCustomer);
      
      if (!idTransaksi) {
        alert('ID Transaksi tidak ditemukan');
        return;
      }
      
      showValidasiConfirmation(idTransaksi, namaCustomer);
    });
    
    console.log(`Validasi button ${index} setup complete`);
  });
}

function setupRejectButtons() {
  const rejectButtons = document.querySelectorAll('.reject-payment');
  console.log('Setting up reject buttons, found:', rejectButtons.length);
  
  rejectButtons.forEach((button, index) => {
    // Clone node untuk menghapus semua event listener
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);
    
    // Tambahkan event listener baru
    newButton.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      console.log(`Reject button ${index} clicked!`);
      
      const idTransaksi = this.getAttribute('data-id');
      console.log('ID Transaksi untuk reject:', idTransaksi);
      
      if (!idTransaksi) {
        alert('ID Transaksi tidak ditemukan');
        return;
      }
      
      showRejectModal(idTransaksi);
    });
    
    console.log(`Reject button ${index} setup complete`);
  });
}

function showValidasiConfirmation(idTransaksi, namaCustomer) {
  console.log('Showing validasi confirmation for:', idTransaksi, namaCustomer);
  
  const message = `Apakah Anda yakin ingin memvalidasi pembayaran untuk:\n\n` +
                  `ID Transaksi: ${idTransaksi}\n` +
                  `Customer: ${namaCustomer}\n\n` +
                  `Setelah divalidasi, status transaksi akan berubah menjadi "Selesai".`;
  
  if (confirm(message)) {
    console.log('User confirmed validation');
    processValidation(idTransaksi);
  } else {
    console.log('User cancelled validation');
  }
}

function testValidationResponse(idTransaksi) {
    console.log('Testing validation response for ID:', idTransaksi);
    
    const formData = new FormData();
    formData.append('id_transaksi', idTransaksi);
    
    // Test dengan file simple dulu
    fetch('test_simple_validasi.php', {
        method: 'POST',
        body: formData
    })
    .then(response => {
        console.log('Test Response status:', response.status);
        console.log('Test Response headers:', response.headers);
        return response.text();
    })
    .then(text => {
        console.log('Test Raw response:', text);
        
        if (text.trim()) {
            try {
                const data = JSON.parse(text);
                console.log('Test Parsed response:', data);
                
                if (data.success) {
                    console.log('✅ Test validation berhasil');
                    // Sekarang coba yang asli
                    processValidationReal(idTransaksi);
                } else {
                    console.log('❌ Test validation gagal:', data.message);
                }
            } catch (e) {
                console.error('❌ Test JSON parse error:', e);
            }
        } else {
            console.error('❌ Test response kosong');
        }
    })
    .catch(error => {
        console.error('❌ Test fetch error:', error);
    });
}

function handleValidationResponse(data, validasiBtn, originalHtml) {
    console.log('Handling validation response:', data);
    
    if (data.success) {
        alert(`✅ ${data.message}\n\nPesanan telah dikirim ke penyedia produk terkait.`);
        
        // Refresh halaman untuk update tampilan
        setTimeout(() => {
            window.location.reload();
        }, 1000);
        
    } else {
        alert('❌ Gagal memvalidasi: ' + data.message);
        
        // Restore button jika gagal
        if (validasiBtn && originalHtml) {
            validasiBtn.innerHTML = originalHtml;
            validasiBtn.disabled = false;
        }
    }
}

function handleValidationResponse(data, validasiBtn, originalHtml) {
    console.log('Handling validation response:', data);
    
    if (data.success) {
        alert(`✅ ${data.message}\n\nPesanan telah dikirim ke penyedia produk terkait.`);
        
        // Refresh halaman untuk update tampilan
        setTimeout(() => {
            window.location.reload();
        }, 1000);
        
    } else {
        alert('❌ Gagal memvalidasi: ' + data.message);
        
        // Restore button jika gagal
        if (validasiBtn && originalHtml) {
            validasiBtn.innerHTML = originalHtml;
            validasiBtn.disabled = false;
        }
    }
}

function processValidationReal(idTransaksi) {
    console.log('Processing real validation for transaction:', idTransaksi);
    
    const validasiBtn = document.querySelector(`.validasi-btn[data-id="${idTransaksi}"]`);
    let originalHtml = '';
    
    if (validasiBtn) {
        originalHtml = validasiBtn.innerHTML;
        validasiBtn.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span>';
        validasiBtn.disabled = true;
    }
    
    const formData = new FormData();
    formData.append('id_transaksi', idTransaksi);
    
    fetch('validasi_pembayaran.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        handleValidationResponse(data, validasiBtn, originalHtml);
    })
    .catch(error => {
        console.error('Validation error:', error);
        alert('Terjadi kesalahan: ' + error.message);
        
        if (validasiBtn && originalHtml) {
            validasiBtn.innerHTML = originalHtml;
            validasiBtn.disabled = false;
        }
    });
}

function processValidation(idTransaksi) {
    console.log('Processing validation for transaction:', idTransaksi);
    
    const validasiBtn = document.querySelector(`.validasi-btn[data-id="${idTransaksi}"]`);
    let originalHtml = '';
    
    if (validasiBtn) {
        originalHtml = validasiBtn.innerHTML;
        validasiBtn.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span>';
        validasiBtn.disabled = true;
    }
    
    const formData = new FormData();
    formData.append('id_transaksi', idTransaksi);
    
    console.log('Sending request to validasi_pembayaran.php...');
    
    fetch('validasi_pembayaran.php', {
        method: 'POST',
        body: formData,
        // Tambah headers untuk debugging
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => {
        console.log('Response received:');
        console.log('  Status:', response.status);
        console.log('  Status Text:', response.statusText);
        console.log('  OK:', response.ok);
        console.log('  URL:', response.url);
        
        // Cek apakah response OK
        if (!response.ok) {
            throw new Error(`HTTP ${response.status}: ${response.statusText}`);
        }
        
        // Cek content type
        const contentType = response.headers.get('content-type');
        console.log('  Content-Type:', contentType);
        
        if (contentType && !contentType.includes('application/json')) {
            console.warn('Warning: Content-Type bukan JSON:', contentType);
        }
        
        return response.text();
    })
    .then(text => {
        console.log('Raw response received:');
        console.log('  Length:', text.length);
        console.log('  First 200 chars:', text.substring(0, 200));
        console.log('  Last 200 chars:', text.substring(Math.max(0, text.length - 200)));
        
        // Cek apakah response kosong
        if (!text || text.trim() === '') {
            throw new Error('Response kosong dari server');
        }
        
        // Cek apakah response HTML error
        if (text.trim().startsWith('<!DOCTYPE') || text.trim().startsWith('<html')) {
            console.error('Response adalah HTML error page:', text);
            throw new Error('Server mengembalikan HTML error page instead of JSON');
        }
        
        // Cek apakah response mengandung PHP error
        if (text.includes('<br />') && (text.includes('Fatal error') || text.includes('Parse error'))) {
            console.error('Response mengandung PHP error:', text);
            throw new Error('Server mengalami PHP error');
        }
        
        // Coba parse JSON
        try {
            const data = JSON.parse(text);
            console.log('JSON parsing successful:', data);
            
            handleValidationResponse(data, validasiBtn, originalHtml);
            
        } catch (parseError) {
            console.error('JSON parse error:', parseError);
            console.error('Raw text that failed to parse:', text);
            
            // Cek apakah ada indikasi success dalam text mentah
            if (text.includes('"success":true') || text.includes('"success": true')) {
                console.log('Mencoba extract JSON dari response yang kotor...');
                
                // Coba ambil bagian JSON saja
                const jsonMatch = text.match(/\{.*\}/s);
                if (jsonMatch) {
                    try {
                        const cleanData = JSON.parse(jsonMatch[0]);
                        console.log('Berhasil extract JSON:', cleanData);
                        handleValidationResponse(cleanData, validasiBtn, originalHtml);
                        return;
                    } catch (e) {
                        console.error('Gagal parse extracted JSON:', e);
                    }
                }
            }
            
            throw new Error('Response tidak valid: ' + parseError.message);
        }
    })
    .catch(error => {
        console.error('Fetch/Processing error:', error);
        
        // Tampilkan error yang lebih informatif
        let errorMessage = 'Terjadi kesalahan: ' + error.message;
        
        if (error.message.includes('404')) {
            errorMessage = 'File validasi_pembayaran.php tidak ditemukan (404)';
        } else if (error.message.includes('500')) {
            errorMessage = 'Server mengalami internal error (500)';
        } else if (error.message.includes('Response kosong')) {
            errorMessage = 'Server tidak memberikan response. Mungkin ada PHP fatal error.';
        }
        
        alert(errorMessage + '\n\nLihat console browser untuk detail lengkap.');
        
        // Restore button
        if (validasiBtn && originalHtml) {
            validasiBtn.innerHTML = originalHtml;
            validasiBtn.disabled = false;
        }
    });
}



function showRejectModal(idTransaksi) {
  console.log('Showing reject modal for transaction:', idTransaksi);
  
  const modal = document.getElementById('reject-modal');
  if (!modal) {
    console.error('Reject modal not found');
    alert('Modal penolakan tidak ditemukan');
    return;
  }
  
  // Set ID transaksi di form
  const rejectIdInput = modal.querySelector('#reject-id');
  if (rejectIdInput) {
    rejectIdInput.value = idTransaksi;
    console.log('Set reject ID to:', idTransaksi);
  } else {
    console.error('Reject ID input not found');
  }
  
  // Clear textarea
  const textarea = modal.querySelector('textarea[name="alasan"]');
  if (textarea) {
    textarea.value = '';
    textarea.focus(); // Focus pada textarea agar user langsung bisa mengetik
  } else {
    console.error('Textarea not found');
  }
  
  // Show modal
  modal.classList.add('is-active');
  console.log('Modal shown successfully');
}

function filterByStatus() {
  const statusFilter = document.getElementById('status-filter').value;
  const currentSearch = new URLSearchParams(window.location.search).get('search') || '';
  
  let url = 'transaksi.php?';
  
  // Tambahkan parameter search jika ada
  if (currentSearch) {
    url += 'search=' + encodeURIComponent(currentSearch) + '&';
  }
  
  // Tambahkan parameter status filter jika ada
  if (statusFilter) {
    url += 'status_filter=' + encodeURIComponent(statusFilter);
  }
  
  // Redirect ke URL baru
  window.location.href = url;
}

function setupModalClosers() {
  console.log('Setting up modal closers...');
  
  // Setup close modal events dengan event delegation
  document.addEventListener('click', function(e) {
    // Close modal jika klik di background
    if (e.target.classList.contains('modal-background') || 
        e.target.classList.contains('modal-close') || 
        e.target.classList.contains('delete')) {
      closeModal();
    }
  });
  
  // Close modal dengan ESC
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
    }
  });
  
  console.log('Modal closers setup complete');
}


function setupPaymentButtons() {
  // Hapus semua event listener yang mungkin sudah ada
  const paymentButtons = document.querySelectorAll('.view-payment');
  console.log('Setting up payment buttons, found:', paymentButtons.length);
  
  paymentButtons.forEach((button, index) => {
    // Clone node untuk menghapus semua event listener
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);
    
    // Tambahkan event listener baru
    newButton.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      console.log(`Payment button ${index} clicked!`);
      
      const bukti = this.getAttribute('data-bukti');
      const fileType = this.getAttribute('data-type');
      
      console.log('Bukti:', bukti, 'Type:', fileType);
      
      if (!bukti) {
        alert('Data bukti pembayaran tidak ditemukan');
        return;
      }
      
      if (fileType === 'pdf') {
        const fullPath = 'indexuser/' + bukti;
        console.log('Opening PDF:', fullPath);
        window.open(fullPath, '_blank');
      } else {
        const fullPath = 'indexuser/' + bukti;
        console.log('Opening image:', fullPath);
        showImageModal(fullPath, bukti);
      }
    });
    
    console.log(`Payment button ${index} setup complete`);
  });
}

function setupDetailButtons() {
  // Hapus semua event listener yang mungkin sudah ada
  const detailButtons = document.querySelectorAll('.view-detail');
  console.log('Setting up detail buttons, found:', detailButtons.length);
  
  detailButtons.forEach((button, index) => {
    // Clone node untuk menghapus semua event listener
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);
    
    // Tambahkan event listener baru
    newButton.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      console.log(`Detail button ${index} clicked!`);
      
      const idTransaksi = this.getAttribute('data-id');
      console.log('ID Transaksi:', idTransaksi);
      
      if (!idTransaksi) {
        alert('ID Transaksi tidak ditemukan');
        return;
      }
      
      showDetailModal(idTransaksi);
    });
    
    console.log(`Detail button ${index} setup complete`);
  });
}

function setupModalCloseEvents() {
  // Setup close modal events
  document.addEventListener('click', function(e) {
    // Close modal jika klik di background
    if (e.target.classList.contains('modal-background') || 
        e.target.classList.contains('modal-close') || 
        e.target.classList.contains('delete')) {
      closeModal();
    }
  });
  
  // Close modal dengan ESC
  document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
      closeModal();
    }
  });
}

function setupNavbarEvents() {
  // Navbar dropdown events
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
}

function showImageModal(imagePath, fileName) {
  console.log('Opening image modal:', imagePath);
  
  const modal = document.getElementById('payment-modal');
  if (!modal) {
    console.error('Payment modal not found');
    alert('Modal tidak ditemukan');
    return;
  }
  
  // Reset dan persiapkan modal
  let img = modal.querySelector('#payment-proof');
  let loading = modal.querySelector('#loading-image');
  
  if (!img) {
    img = document.createElement('img');
    img.id = 'payment-proof';
    img.style.cssText = 'max-width: 90%; max-height: 65vh; object-fit: contain; border-radius: 8px; box-shadow: 0 2px 6px rgba(0,0,0,0.1); background: white; padding: 8px; border: 1px solid #e0e0e0;';
    
    const modalBody = modal.querySelector('.modal-card-body');
    if (modalBody) {
      modalBody.appendChild(img);
    }
  }
  
  if (!loading) {
    loading = document.createElement('div');
    loading.id = 'loading-image';
    loading.className = 'has-text-centered';
    loading.innerHTML = `
      <div style="padding: 2rem;">
        <span class="icon is-large">
          <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
        </span>
        <p>Memuat gambar...</p>
      </div>
    `;
    
    const modalBody = modal.querySelector('.modal-card-body');
    if (modalBody) {
      modalBody.appendChild(loading);
    }
  }
  
  // Reset state
  img.style.display = 'none';
  loading.style.display = 'block';
  
  // Set untuk download
  window.currentImagePath = imagePath;
  window.currentImageName = fileName;
  
  // Load image
  img.onload = function() {
    console.log('Image loaded successfully');
    loading.style.display = 'none';
    img.style.display = 'block';
    
    // Optimasi tambahan untuk gambar yang sangat besar
    if (img.naturalWidth > 800 || img.naturalHeight > 600) {
      img.style.maxWidth = '85%';
      img.style.maxHeight = '60vh';
    }
  };
  
  img.onerror = function() {
    console.error('Failed to load image:', imagePath);
    loading.style.display = 'none';
    loading.innerHTML = `
      <div class="notification is-danger" style="margin: 1rem;">
        <p>Gagal memuat gambar: ${imagePath}</p>
        <p><small>Pastikan file tersedia dan dapat diakses</small></p>
      </div>
    `;
  };
  
  img.src = imagePath;
  modal.classList.add('is-active');
  
  // Focus management untuk aksesibilitas
  setTimeout(() => {
    const closeBtn = modal.querySelector('.delete');
    if (closeBtn) closeBtn.focus();
  }, 100);
}

function showDetailModal(idTransaksi) {
  console.log('Opening detail modal for transaction:', idTransaksi);
  
  const modal = document.getElementById('detail-modal');
  if (!modal) {
    console.error('Detail modal not found');
    alert('Modal detail tidak ditemukan');
    return;
  }
  
  let content = modal.querySelector('#detail-content');
  if (!content) {
    console.log('Creating detail-content element');
    content = document.createElement('div');
    content.id = 'detail-content';
    
    const modalBody = modal.querySelector('.modal-card-body');
    if (modalBody) {
      modalBody.appendChild(content);
    }
  }
  
  // Reset content
  content.innerHTML = `
    <div class="has-text-centered" style="padding: 2rem;">
      <span class="icon is-large">
        <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
      </span>
      <p>Memuat detail produk...</p>
    </div>
  `;
  
  // Show modal
  modal.classList.add('is-active');
  
  // Fetch detail produk
  console.log('Fetching product details...');
  
  fetch(`get_detail_produk.php?id_transaksi=${idTransaksi}`)
    .then(response => {
      console.log('Response received, status:', response.status);
      
      if (!response.ok) {
        throw new Error(`HTTP error! status: ${response.status}`);
      }
      
      return response.text();
    })
    .then(text => {
      console.log('Raw response:', text.substring(0, 200) + '...');
      
      try {
        const data = JSON.parse(text);
        console.log('Parsed data:', data);
        
        if (data.success) {
          displayProductDetails(data.products, idTransaksi, content);
        } else {
          content.innerHTML = `
            <div class="notification is-danger">
              <p><strong>Error:</strong> ${data.message}</p>
            </div>
          `;
        }
      } catch (parseError) {
        console.error('JSON parse error:', parseError);
        content.innerHTML = `
          <div class="notification is-danger">
            <p><strong>Parse Error:</strong> Response bukan JSON valid</p>
            <pre style="font-size: 12px; max-height: 200px; overflow: auto;">${text}</pre>
          </div>
        `;
      }
    })
    .catch(error => {
      console.error('Fetch error:', error);
      content.innerHTML = `
        <div class="notification is-danger">
          <p><strong>Network Error:</strong> ${error.message}</p>
          <p><small>Pastikan file get_detail_produk.php ada dan dapat diakses</small></p>
        </div>
      `;
    });
}



function fetchProductDetails(idTransaksi, container) {
  fetch(`get_detail_produk.php?id_transaksi=${idTransaksi}`)
    .then(response => response.json())
    .then(data => {
      console.log('Product details response:', data);
      
      if (data.success) {
        displayProductDetails(data.products, idTransaksi, container);
      } else {
        container.innerHTML = `
          <div class="notification is-danger">
            <p>Error: ${data.message || 'Gagal memuat detail produk'}</p>
          </div>
        `;
      }
    })
    .catch(error => {
      console.error('Error fetching product details:', error);
      container.innerHTML = `
        <div class="notification is-danger">
          <p>Terjadi kesalahan saat memuat data. Silakan coba lagi.</p>
        </div>
      `;
    });
}

function setupDetailButtons() {
  // Hapus semua event listener yang mungkin sudah ada
  const detailButtons = document.querySelectorAll('.view-detail');
  console.log('Setting up detail buttons, found:', detailButtons.length);
  
  detailButtons.forEach((button, index) => {
    // Clone node untuk menghapus semua event listener
    const newButton = button.cloneNode(true);
    button.parentNode.replaceChild(newButton, button);
    
    // Tambahkan event listener baru
    newButton.addEventListener('click', function(e) {
      e.preventDefault();
      e.stopPropagation();
      
      console.log(`Detail button ${index} clicked!`);
      
      const idTransaksi = this.getAttribute('data-id');
      console.log('ID Transaksi:', idTransaksi);
      
      if (!idTransaksi) {
        alert('ID Transaksi tidak ditemukan');
        return;
      }
      
      showDetailModal(idTransaksi);
    });
    
    console.log(`Detail button ${index} setup complete`);
  });
}

function showDetailModal(idTransaksi) {
  console.log('Opening detail modal for transaction:', idTransaksi);
  
  const modal = document.getElementById('detail-modal');
  if (!modal) {
    console.error('Detail modal not found');
    alert('Modal detail tidak ditemukan');
    return;
  }
  
  let content = modal.querySelector('#detail-content');
  if (!content) {
    console.log('Creating detail-content element');
    content = document.createElement('div');
    content.id = 'detail-content';
    
    const modalBody = modal.querySelector('.modal-card-body');
    if (modalBody) {
      modalBody.appendChild(content);
    }
  }
  
  // Reset content
  content.innerHTML = `
    <div class="has-text-centered" style="padding: 2rem;">
      <span class="icon is-large">
        <i class="mdi mdi-loading mdi-spin mdi-24px"></i>
      </span>
      <p>Memuat detail produk...</p>
    </div>
  `;
  
  // Show modal
  modal.classList.add('is-active');
  
  // Fetch detail produk
  fetchProductDetails(idTransaksi, content);
}

function displayProductDetails(products, idTransaksi, content) {
  console.log('Displaying product details:', products);
  
  if (!products || products.length === 0) {
    content.innerHTML = `
      <div class="notification is-warning">
        <p>Tidak ada produk ditemukan untuk transaksi ini</p>
      </div>
    `;
    return;
  }
  
  let html = `
    <div class="detail-header">
      <h3 class="title is-4">Detail Produk Transaksi #${idTransaksi}</h3>
    </div>
    
    <div class="table-container">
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
            <th class="col-subtotal">Total</th>

          </tr>
        </thead>
        <tbody>
  `;
  
  let grandTotal = 0;
  
  products.forEach((product, index) => {
    const total = parseFloat(product.total || 0);
    grandTotal += total;

    const fotoSrc = product.foto !== 'images/no-image.png' ? product.foto : 'images/no-image.png';
    
   html += `
      <tr>
        <td class="has-text-centered">${index + 1}</td>
        <td class="has-text-centered"><small>#${product.id_kostum}</small></td>
        <td class="has-text-centered">
          ${product.foto !== 'images/no-image.png' ? `
            <figure class="image is-48x48">
              <img src="${fotoSrc}" alt="${product.nama_kostum}" 
                   style="object-fit: cover; border-radius: 4px; border: 1px solid #dbdbdb;"
                   onerror="this.src='images/no-image.png';">
            </figure>
          ` : `
            <span class="tag is-light is-grey is-small">No Image</span>
          `}
        </td>
        <td>
          <strong>${product.nama_kostum}</strong>
        </td>
        <td class="has-text-centered">
          <span class="tag is-light is-info is-small">${product.size}</span>
        </td>
        <td class="has-text-centered">
          <div class="akun-info">
            <span class="username" style="font-weight: 600; color: #333;">${product.penyedia}</span>
            <small style="color: #666; font-style: italic;">@${product.username_toko}</small>
          </div>
        </td>
        <td class="has-text-centered">
          <small>Rp ${parseInt(product.harga_per_hari || 0).toLocaleString('id-ID')}</small>
        </td>
        <td class="has-text-centered">
          <small>${product.durasi}</small>
        </td>
        <td class="has-text-centered">
          <span class="tag is-light is-success is-small">${product.jumlah}</span>
        </td>
        <td class="has-text-centered">
          <small><strong>Rp ${total.toLocaleString('id-ID')}</strong></small>
        </td>
      </tr>
    `;
  });
  
  html += `
        </tbody>
        <tfoot>
          <tr class="total-row">
            <th colspan="9" class="has-text-right has-text-weight-bold">Total Keseluruhan:</th>
            <th class="has-text-center has-text-success has-text-weight-bold">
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

function closeModal() {
  console.log('Closing all modals');
  document.querySelectorAll('.modal').forEach(modal => {
    modal.classList.remove('is-active');
  });
}

// Test function - panggil ini di console untuk test
function testButtons() {
  console.log('=== TESTING BUTTONS ===');
  
  // Test payment button pertama
  const firstPayment = document.querySelector('.view-payment');
  if (firstPayment) {
    console.log('Testing payment button click...');
    firstPayment.click();
  }
  
  // Test detail button pertama setelah 2 detik
  setTimeout(() => {
    const firstDetail = document.querySelector('.view-detail');
    if (firstDetail) {
      console.log('Testing detail button click...');
      firstDetail.click();
    }
  }, 2000);
}

function setupRefundRequestButtons() {
    document.addEventListener('click', function(e) {
        if (e.target.closest('.refund-btn')) {
            e.preventDefault();
            const btn = e.target.closest('.refund-btn');
            const refundRequestId = btn.dataset.refundRequestId;
            const idTransaksi = btn.dataset.idTransaksi;
            // Panggil processRefund sama seperti di refund.php
            processRefund(refundRequestId, idTransaksi);
            return;
        }
    });
}

function showRefundRequestModal(idTransaksi, namaCustomer) {
    // Create modal content
    const modalContent = `
        <div class="modal-card">
            <header class="modal-card-head" style="background: linear-gradient(135deg, #ffc107, #ff9800); color: #333;">
                <p class="modal-card-title">
                    <i class="mdi mdi-cash-refund"></i>
                    Konfirmasi Request Refund
                </p>
                <button class="delete modal-close" aria-label="close"></button>
            </header>
            <section class="modal-card-body">
                <div class="content">
                    <h5><strong>Transaksi ID: ${idTransaksi}</strong></h5>
                    <h6><strong>Customer: ${namaCustomer}</strong></h6>
                    <hr>
                    <p>Penyewa telah mengajukan request refund untuk transaksi ini. Pilih tindakan yang ingin dilakukan:</p>
                    
                    <div class="notification is-warning">
                        <strong>Perhatian:</strong>
                        <ul>
                            <li><strong>Setujui:</strong> Request refund akan diproses dan dana akan dikembalikan ke penyewa</li>
                            <li><strong>Tolak:</strong> Request refund akan ditolak dan transaksi dapat dilanjutkan untuk divalidasi</li>
                        </ul>
                    </div>
                </div>
            </section>
            <footer class="modal-card-foot" style="justify-content: space-between;">
                <div>
                    <button class="button is-success" onclick="processRefundRequest('${idTransaksi}', 'approve')">
                        <span class="icon"><i class="mdi mdi-check"></i></span>
                        <span>Setujui Refund</span>
                    </button>
                    <button class="button is-danger" onclick="processRefundRequest('${idTransaksi}', 'reject')">
                        <span class="icon"><i class="mdi mdi-close"></i></span>
                        <span>Tolak Refund</span>
                    </button>
                </div>
                <button class="button modal-close">Batal</button>
            </footer>
        </div>
    `;
    
    // Show modal
    const modal = document.getElementById('refund-request-modal');
    if (!modal) {
        // Create modal if not exists
        const modalElement = document.createElement('div');
        modalElement.id = 'refund-request-modal';
        modalElement.className = 'modal';
        modalElement.innerHTML = `
            <div class="modal-background modal-close"></div>
            ${modalContent}
        `;
        document.body.appendChild(modalElement);
    } else {
        modal.innerHTML = `
            <div class="modal-background modal-close"></div>
            ${modalContent}
        `;
    }
    
    document.getElementById('refund-request-modal').classList.add('is-active');
    setupModalCloseEvents();
}

function processRefundRequest(idTransaksi, action) {
    const modal = document.getElementById('refund-request-modal');
    const buttons = modal.querySelectorAll('button:not(.modal-close)');
    
    // Disable buttons
    buttons.forEach(btn => {
        btn.classList.add('is-loading');
        btn.disabled = true;
    });
    
    const formData = new FormData();
    formData.append('id_transaksi', idTransaksi);
    formData.append('action', action);
    
    fetch('process_refund_request.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotificationToast(data.message, 'success');
            modal.classList.remove('is-active');
            // Refresh page to update data
            setTimeout(() => {
                window.location.reload();
            }, 1500);
        } else {
            showNotificationToast(data.message, 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotificationToast('Terjadi kesalahan saat memproses request', 'error');
    })
    .finally(() => {
        // Re-enable buttons
        buttons.forEach(btn => {
            btn.classList.remove('is-loading');
            btn.disabled = false;
        });
    });
}

function processRefund(refundId, transactionId) {
  // Set transaction ID
  document.getElementById('process-refund-transaction-id').textContent = transactionId;
  document.getElementById('process-refund-id').value = refundId;
  document.getElementById('process-refund-id-transaksi').value = transactionId;
  
  // Reset form
  document.getElementById('process-refund-form').reset();
  document.getElementById('process-refund-file-name').textContent = '';
  
  // Fetch rejection reason
  fetch('get_rejection_reason.php', {
    method: 'POST',
    headers: {
      'Content-Type': 'application/x-www-form-urlencoded',
    },
    body: 'id_transaksi=' + encodeURIComponent(transactionId)
  })
  .then(response => response.json())
  .then(data => {
    if (data.success) {
      let reasonDisplay = '';
      data.reasons.forEach(reason => {
        reasonDisplay += `
          <div class="mb-2">
            <strong>Penyedia:</strong> ${reason.provider_name}<br>
            <strong>Produk:</strong> ${reason.product_name}<br>
            <strong>Alasan:</strong> ${reason.reason}<br>
            <small class="has-text-grey">Ditolak pada: ${reason.created_at}</small>
          </div>
        `;
      });
      document.getElementById('process-rejection-reason-display').innerHTML = reasonDisplay;
    } else {
      document.getElementById('process-rejection-reason-display').innerHTML = 
        '<p class="has-text-danger"></p>';
    }
  })
  .catch(error => {
    console.error('Error:', error);
    document.getElementById('process-rejection-reason-display').innerHTML = 
      '<p class="has-text-danger">Error: ' + error.message + '</p>';
  });
  
  // Show modal
  document.getElementById('process-refund-modal').classList.add('is-active');
}

function debugRefundSubmission() {
    console.log('=== DEBUGGING REFUND SUBMISSION ===');
    
    // Test if proses_refund.php is accessible
    fetch('proses_refund.php', {
        method: 'HEAD'
    })
    .then(response => {
        console.log('HEAD request to proses_refund.php:');
        console.log('- Status:', response.status);
        console.log('- OK:', response.ok);
        console.log('- Headers:', response.headers);
    })
    .catch(error => {
        console.error('HEAD request failed:', error);
    });
    
    // Check form elements
    const form = document.getElementById('refund-form');
    const fileInput = document.getElementById('refund-file');
    const submitBtn = document.getElementById('submit-refund-btn');
    
    console.log('Form elements check:');
    console.log('- Form exists:', !!form);
    console.log('- File input exists:', !!fileInput);
    console.log('- Submit button exists:', !!submitBtn);
    
    if (form) {
        const formData = new FormData(form);
        console.log('Form data:');
        for (let [key, value] of formData.entries()) {
            console.log(`  ${key}:`, value);
        }
    }
}

// function fixStatusDisplay() {
//     console.log('Memperbaiki tampilan status...');
    
//     const rows = document.querySelectorAll('table.transaksi-table tbody tr');
//     let fixedCount = 0;
    
//     rows.forEach(row => {
//         const actionCell = row.querySelector('.actions-cell');
//         const statusCell = row.querySelector('.col-status');
        
//         if (actionCell && statusCell) {
//             // Cek jika di kolom aksi ada tag success (Disetujui)
//             const approvedTag = actionCell.querySelector('.tag.is-success');
            
//             if (approvedTag && approvedTag.textContent.includes('Disetujui')) {
//                 // Periksa status saat ini
//                 const currentStatus = statusCell.textContent.trim();
                
//                 // Jika status TIDAK menampilkan "Transaksi divalidasi"
//                 if (!currentStatus.includes('Transaksi divalidasi') && 
//                     !currentStatus.includes('Refund Berhasil')) {
                    
//                     console.log('Memperbaiki status untuk baris:', row);
//                     fixedCount++;
                    
//                     // Update status cell
//                     statusCell.innerHTML = `
//                             <span>Transaksi divalidasi</span>
//                     `;
//                 }
//             }
//         }
//     });
    
//     if (fixedCount > 0) {
//         console.log(`✅ Berhasil memperbaiki ${fixedCount} status`);
//     }
// }

// Panggil fungsi setelah halaman dimuat
document.addEventListener('DOMContentLoaded', function() {
    // Jalankan segera
    setTimeout(fixStatusDisplay, 100);
    
    // Jalankan lagi setelah 1 detik untuk memastikan
    setTimeout(fixStatusDisplay, 1000);
    
    // Jalankan setiap kali ada perubahan di tabel (opsional)
    const observer = new MutationObserver(function(mutations) {
        mutations.forEach(function(mutation) {
            if (mutation.type === 'childList') {
                setTimeout(fixStatusDisplay, 100);
            }
        });
    });
    
    const tableContainer = document.querySelector('.table-container');
    if (tableContainer) {
        observer.observe(tableContainer, { childList: true, subtree: true });
    }
});

// Juga panggil setelah modal ditutup atau ada aksi
function refreshStatusAfterAction() {
    setTimeout(fixStatusDisplay, 500);
}
</script>

<!-- FOOTER SAMA DENGAN tabless.php -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">
</body>
</html>
<?php $conn->close(); ?>