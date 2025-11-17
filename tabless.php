<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Koneksi ke database
$host = "localhost"; // Sesuaikan dengan host database
$user = "root"; // Sesuaikan dengan username database
$password = "password123"; // Sesuaikan dengan password database
$database = "daftar_akun"; // Ganti dengan nama database Anda
$conn = new mysqli($host, $user, $password, $database);

// Periksa koneksi
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA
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

    // 5. Proses pencairan dana baru (group) - HAPUS DUPLIKASI DAN PERBAIKI
    $sqlPencairan = "SELECT COUNT(*) as jumlah FROM peminjaman WHERE (bukti_pencairan_dana IS NULL OR bukti_pencairan_dana = '')";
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

    // Urutkan notifikasi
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

// Handle AJAX requests untuk notifikasi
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

        // Periksa laporan baru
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

        // Proses pencairan dana baru - SAMAKAN DENGAN FUNGSI getNotifications()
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

// Konfigurasi paging
$records_per_page = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $records_per_page;

// Ambil data dari tabel akun_toko berdasarkan level dan search
$level = isset($_GET['level']) ? $_GET['level'] : null;
$sql = "SELECT id, nama, no_telepon, email, ktp_photo, ktp_photo2, status, is_verified FROM akun_toko WHERE 1=1";

if ($level == 2) {
    $sql .= " AND id_level = 2";
} elseif ($level == 4) {
    $sql .= " AND id_level = 4";
} elseif ($level == 'pending') {
    $sql .= " AND status = 'Menunggu Konfirmasi Admin'";
}

if (!empty($search)) {
  $searchTerm = $conn->real_escape_string($search);
  $sql .= " AND (nama LIKE '%$searchTerm%' OR email LIKE '%$searchTerm%' OR no_telepon LIKE '%$searchTerm%')";
}

// Hitung total records untuk paging
$count_sql = "SELECT COUNT(*) as total FROM akun_toko WHERE 1=1";
if ($level == 2) {
    $count_sql .= " AND id_level = 2";
} elseif ($level == 4) {
    $count_sql .= " AND id_level = 4";
} elseif ($level == 'pending') {
    $count_sql .= " AND status = 'Menunggu Konfirmasi Admin'";
}

if (!empty($search)) {
  $count_sql .= " AND (nama LIKE '%$searchTerm%' OR email LIKE '%$searchTerm%' OR no_telepon LIKE '%$searchTerm%')";
}

$count_result = $conn->query($count_sql);
$total_records = $count_result->fetch_assoc()['total'];
$total_pages = ceil($total_records / $records_per_page);

// Tambahkan LIMIT untuk paging
$sql .= " LIMIT $offset, $records_per_page";

$result = $conn->query($sql);

// Fungsi untuk mengirim email verifikasi setelah admin memverifikasi
function kirimEmailVerifikasi($email, $token) {
  $mail = new PHPMailer(true);

  try {
      $mail->isSMTP();
      $mail->Host = 'smtp.gmail.com'; 
      $mail->SMTPAuth = true;
      $mail->Username = 'leekesyaaaa@gmail.com';
      $mail->Password = 'wrpj paex vkmi rjoo';
      $mail->SMTPSecure = 'tls';
      $mail->Port = 587;

      $mail->setFrom('KeyRental@gmail.com', 'KeyRental');
      $mail->addAddress($email);

      $mail->isHTML(true);
      $mail->Subject = 'Verifikasi Akun Anda';
      $mail->Body = "Klik link berikut untuk memverifikasi akun Anda: 
      <a href='http://localhost/TUGAS_AKHIR_KESYA/verifikasi.php?token=$token'>Verifikasi Akun</a>";

      $mail->send();
  } catch (Exception $e) {
      echo "Pengiriman email gagal. Pesan kesalahan: {$mail->ErrorInfo}";
  }
}

// Proses aksi verifikasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verifikasi'])) {
  $id = intval($_POST['id']);
  
  // Update status ke 'Diverifikasi' sesuai enum database
  $sqlUpdate = "UPDATE akun_toko SET is_verified = 1, status = 'Diverifikasi' WHERE id = ?";
  $stmt = $conn->prepare($sqlUpdate);
  $stmt->bind_param("i", $id);
  
  if ($stmt->execute()) {
      // Verifikasi bahwa update berhasil
      $sqlVerify = "SELECT id, nama, email, token, status, is_verified FROM akun_toko WHERE id = ?";
      $stmtVerify = $conn->prepare($sqlVerify);
      $stmtVerify->bind_param("i", $id);
      $stmtVerify->execute();
      $result = $stmtVerify->get_result();
      $afterUpdate = $result->fetch_assoc();
      
      if ($afterUpdate && $afterUpdate['status'] === 'Diverifikasi') {
          // Kirim email verifikasi jika data ada
          if (!empty($afterUpdate['email']) && !empty($afterUpdate['token'])) {
              kirimEmailVerifikasi($afterUpdate['email'], $afterUpdate['token']);
          }
          
          // Redirect untuk refresh halaman
          header("Location: tabless.php?success=verified&t=" . time());
          exit();
      } else {
          $error_message = "Update gagal. Status saat ini: " . ($afterUpdate['status'] ?? 'tidak diketahui');
      }
  } else {
      $error_message = "Gagal mengeksekusi query: " . $conn->error;
  }
}

$success_message = '';
if (isset($_GET['success']) && $_GET['success'] === 'verified') {
    $success_message = "Akun berhasil diverifikasi dan email telah dikirim!";
}

?>

<!DOCTYPE html>
<html lang="en" class="">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tabel Admin</title>

  <!-- Tailwind is included -->
  <link rel="stylesheet" href="css/main.css?v=1628755089081">
  <style>
table {
  width: 100%;
  border-collapse: collapse;
  margin: 0;
}

html, body {
  margin: 0;
  padding: 0;
  height: 100%;
  overflow-x: hidden; /* Hindari scroll horizontal */
}

#app {
  min-height: 100vh;
  position: relative;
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

    /* Modal styling */
    #image-preview-modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.8);
      justify-content: center;
      align-items: center;
      z-index: 1000;
    }
    #image-preview {
      max-width: 90%;
      max-height: 90%;
      border: 5px solid white;
      border-radius: 10px;
    }

    /* Notification Popup */
    .notification-popup {
        display: none;
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background-color: #4CAF50;
        color: white;
        padding: 20px;
        border-radius: 5px;
        box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        z-index: 1001;
        text-align: center;
    }

    .notification-popup button {
        background-color: white;
        color: #4CAF50;
        border: none;
        padding: 8px 16px;
        margin-top: 10px;
        border-radius: 4px;
        cursor: pointer;
        font-weight: bold;
    }

    .notification-popup button:hover {
        background-color: #f1f1f1;
    }

    .notification-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background-color: rgba(0,0,0,0.5);
        z-index: 1000;
    }

    /* Dropdown Menu Styling */
    .dropdown {
        position: relative;
        z-index: 150;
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
      padding: 8px 12px;
      border-radius: 4px;
      transition: background-color 0.2s;
    }

    .dropdown-menu {
      position: absolute;
      top: 100%;
      left: 0;
      background: white;
      border: 1px solid #e2e8f0;
      border-radius: 6px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
      display: none;
      min-width: 150px;
      z-index: 200; /* TINGKATKAN z-index */
      margin-top: 5px;
    }

    .dropdown-menu a {
      display: block;
      padding: 0.5rem 1rem;
      color: #374151;
      text-decoration: none;
      transition: background-color 0.2s;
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
    /* Menyesuaikan posisi dropdown */
    .card.has-table {
      margin-top: 0;
      border-top-left-radius: 0;
      border-top-right-radius: 0;
      box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.1);
      position: relative;
      z-index: 1;
    }

    .card-header {
      background-color: #f8f9fa;
      border-bottom: 1px solid #e9ecef;
      border-top-left-radius: 0;
      border-top-right-radius: 0;
      padding: 15px 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      width: 100%;
      position: relative;
      z-index: 100; /* TINGKATKAN z-index HEADER */
    }

    .card-header-title {
        margin: 0;
        padding: 0;
    }

    /* Menambahkan hover effect untuk dropdown toggle */
    .dropdown-toggle:hover {
        background-color: #f3f4f6;
    }

    /* Search Bar Styling */
    .card-header-search {
      margin-left: auto;
      padding-right: 20px;
      position: relative;
      z-index: 100; /* TURUNKAN Z-INDEX SEARCH */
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

    .navbar-end {
      display: flex;
      align-items: center;
      gap: 1rem;
    }

    .navbar-item {
      position: relative;
      cursor: pointer;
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
    .main-section {
      margin-left: 260px;
      margin-top: 60px;
      padding: 0; /* HILANGKAN padding */
      width: calc(100% - 260px);
      min-height: calc(100vh - 60px); /* Pastikan tinggi sesuai viewport */
    }


   .container-fluid {
      width: 100%;
      margin: 0;
      padding: 0; /* HILANGKAN padding */
      height: 100%;
    }

    .dashboard-header-section {
      background-color: #3273dc;
      color: white;
      padding: 1.5rem 2rem;
      margin: 0; /* HILANGKAN margin bottom */
      border-radius: 0; /* HILANGKAN border radius agar full width */
      box-shadow: none; /* HILANGKAN shadow */
      width: 100%;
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
      display: none;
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

    .button.grey-pending {
      background-color: #b5b5b5 !important;
      border-color: #a0a0a0 !important;
      color: white !important;
      transition: all 0.3s ease;
    }

    .button.grey-pending:hover {
      background-color: #48c78e !important;
      border-color: #48c78e !important;
      color: white !important;
      transform: translateY(-1px);
      box-shadow: 0 2px 8px rgba(72, 199, 142, 0.3);
    }

    .button.grey-pending:active {
      background-color: #3ec487 !important;
      border-color: #3ec487 !important;
      transform: translateY(0);
    }

    .tag.is-success {
      background-color: #d4edda !important;
      color: #155724 !important;
      border: 1px solid #c3e6cb !important;
      font-weight: 600;
      padding: 6px 12px;
      border-radius: 4px;
      display: inline-flex;
      align-items: center;
      gap: 5px;
    }

    .tag.is-success .icon {
      font-size: 14px;
    }

    .tag.is-blacklist {
      background-color: #ff3860 !important;
      color: white !important;
      font-weight: bold;
    }

    .button.grey-pending:focus {
      background-color: #3ec487 !important;
      border-color: #3ec487 !important;
      outline: none;
      box-shadow: 0 0 0 2px rgba(72, 199, 142, 0.5);
    }

    .tag.is-blocked {
      background-color: #dc3545;
      color: white;
      font-weight: bold;
    }

    .action-blocked {
      background-color: #6c757d;
      color: white;
      padding: 0.5rem 1rem;
      border-radius: 0.25rem;
      font-size: 0.875rem;
      font-weight: 500;
      border: none;
      cursor: not-allowed;
    }

    /* PERBAIKAN POSISI ICON SEARCH */
    .card-header-search .control.has-icons-left {
        position: relative;
    }

    .card-header-search .control.has-icons-left .icon.is-left {
        position: absolute;
        left: 0.5em;
        top: 50%;
        transform: translateY(-50%);
        z-index: 10;
        color: #7a7a7a;
    }

    .card-header-search .control.has-icons-left .input {
        padding-left: 2.5em;
        padding-right: 1em;
        border-radius: 4px;
        border: 1px solid #dbdbdb;
        height: 2.5em;
        font-size: 1rem;
        width: 100%;
    }

    /* Pastikan tidak ada style yang bertabrakan */
    .card-header-search .control .input:focus {
        border-color: #485fc7;
        box-shadow: 0 0 0 0.125em rgba(72, 95, 199, 0.25);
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

    /* Card Styles untuk konsistensi */
    .card {
      background: white;
      border-radius: 0; /* HILANGKAN border radius agar full width */
      box-shadow: none; /* HILANGKAN shadow */
      border: 1px solid #e2e8f0;
      width: 100%;
      margin: 0;
      border-left: none; /* Pastikan tidak ada border kiri */
      border-right: none; /* Pastikan tidak ada border kanan */
    }

    .card-content {
      padding: 0;
      width: 100%;
    }

.table-container {
  overflow-x: auto;
  background-color: white;
  border-radius: 0;
  min-height: 400px;
  width: 100%;
  position: relative;
  z-index: 1; /* PASTIKAN LEBIH RENDAH DARI DROPDOWN */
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

/* Notification Dropdown Styles */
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
  display: none; /* TAMBAHKAN INI - sembunyikan secara default */
}

.notification-empty {
  padding: 40px 20px;
  text-align: center;
  color: #9ca3af;
}

#ktp-modal {
  display: none;
  position: fixed;
  top: 0;
  left: 0;
  width: 100%;
  height: 100%;
  background: rgba(0, 0, 0, 0.8);
  justify-content: center;
  align-items: center;
  z-index: 9999; /* TINGKATKAN Z-INDEX MODAL */
}

#ktp-modal.modal {
  z-index: 9999 !important; /* PASTIKAN MODAL LEBIH TINGGI */
}

.modal-background {
  z-index: 9998 !important; /* BACKGROUND MODAL */
}

.modal-card {
  z-index: 9999 !important; /* KONTEN MODAL */
  position: relative;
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
    
    <div class="navbar-item dropdown">
      <a href="#">
        <span class="icon">👤</span>
        <span>Admin</span>
      </a>
      <div class="dropdown-menu">
        <a href="profile_ADMIN_FULL.php">Profile</a>
        <a href="logout.php">Logout</a>
      </div>
    </div>
  </div>
</nav>

<section class="main-section">
  <div class="container-fluid">
    <!-- Dashboard Header di LUAR card -->
    <div class="dashboard-header-section">
      <div class="flex flex-col md:flex-row items-center justify-between space-y-3 md:space-y-0">
        <div>
          <b style="font-size: 25px">Dashboard Admin</b>
          <p style="margin-top: 5px; opacity: 0.9;">Kelola semua akun pengguna dan transaksi</p>
        </div>
      </div>
    </div>

    <div class="card">
      <header class="card-header">
        <div class="card-header-title">
            <span class="icon"><i class="mdi mdi-data"></i></span>
            <div class="dropdown">
              <button class="dropdown-toggle">
                  <?php 
                  if (isset($_GET['level'])) {
                      if ($_GET['level'] == 2) {
                          echo 'Pemilik Toko';
                      } elseif ($_GET['level'] == 4) {
                          echo 'Penyewa';
                      } elseif ($_GET['level'] == 'pending') {
                          echo 'Menunggu Validasi';
                      }
                  } else {
                      echo 'Semua Akun';
                  }
                  ?>
                  <span class="icon"><i class="mdi mdi-chevron-down"></i></span>
              </button>
              <div class="dropdown-menu">
                <a href="tabless.php?search=<?= urlencode($search) ?>">Semua Akun</a>
                <a href="tabless.php?level=2&search=<?= urlencode($search) ?>">Pemilik Toko</a>
                <a href="tabless.php?level=4&search=<?= urlencode($search) ?>">Penyewa</a>
                <a href="tabless.php?level=pending&search=<?= urlencode($search) ?>">Menunggu Validasi</a>
              </div>
            </div>
        </div>

        <div class="card-header-search">
          <form method="GET" action="tabless.php" class="search-form">
              <input type="hidden" name="level" value="<?= isset($_GET['level']) ? $_GET['level'] : '' ?>">
              <div class="control has-icons-left">
                  <input class="input" type="text" name="search" placeholder="Cari akun..." value="<?= htmlspecialchars($search) ?>">
                  <span class="icon is-left">
                      <i class="mdi mdi-magnify"></i>
                  </span>
              </div>
          </form>
        </div>
      </header>

      <div class="card-content">
        <div class="table-container">
          <table class="rating-table">
            <thead>
              <tr>
                <th>No</th>
                <th>Nama</th>
                <th>No Telepon</th>
                <th>Email</th>
                <th>Foto KTP</th>
                <th>Status</th>
                <th>Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php
              if ($result->num_rows > 0):
              $counter = ($page - 1) * $records_per_page + 1; 
              while ($row = $result->fetch_assoc()): ?>
                <tr id="user-<?= $row['id'] ?>" 
                    class="<?= (!$row['is_verified'] && $row['status'] === 'Menunggu Konfirmasi Admin') ? 'notification-highlight' : '' ?>">
                  <td><?= $counter++; ?></td> <!-- Menggunakan penghitung manual -->
                  <td><?= htmlspecialchars($row['nama']); ?></td>
                  <td><?= htmlspecialchars($row['no_telepon']); ?></td>
                  <td><?= htmlspecialchars($row['email']); ?></td>
                  <td>
                    <?php if ($row['ktp_photo'] && $row['ktp_photo2']): ?>
                      <button class="button small green view-photo-btn" 
                              data-photo1="<?= htmlspecialchars($row['ktp_photo']); ?>" 
                              data-photo2="<?= htmlspecialchars($row['ktp_photo2']); ?>"
                              data-name="<?= htmlspecialchars($row['nama']); ?>">
                        <span class='icon'><i class='mdi mdi-eye'></i></span>
                        View Photo
                      </button>
                    <?php else: ?>
                      <span class="tag is-light">Tidak ada</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php 
                    $statusClass = '';
                    $statusText = $row['status'];
                    
                    if ($row['status'] === 'Diverifikasi') {
                        $statusClass = 'is-success';
                    } elseif ($row['status'] === 'Menunggu Konfirmasi Admin') {
                        $statusClass = 'is-warning';
                    } elseif ($row['status'] === 'Blacklist') {
                        $statusClass = 'is-blacklist';
                        $statusText = 'BLACKLIST';
                    }
                    ?>
                    <span class="tag <?= $statusClass ?>"><?= htmlspecialchars($statusText) ?></span>
                  </td>
                  <td>
                    <?php if ($row['status'] === 'Menunggu Konfirmasi Admin' && !$row['is_verified']): ?>
                      <form method="post" style="display: inline;">
                        <input type="hidden" name="id" value="<?= $row['id'] ?>">
                        <button type="submit" name="verifikasi" class="button is-success is-small"
                                onclick="return confirm('Apakah Anda yakin ingin memverifikasi akun ini?')">
                          <span class="icon"><i class="mdi mdi-check"></i></span>
                          <span>Verifikasi</span>
                        </button>
                      </form>
                    <?php elseif ($row['status'] === 'Blacklist'): ?>
                      <span class="tag is-danger is-light">
                        <i class="mdi mdi-account-cancel"></i>
                        Akun Diblokir
                      </span>
                    <?php else: ?>
                      <span class="tag is-success is-light">
                        <i class="mdi mdi-check-circle"></i>
                        Terverifikasi
                      </span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endwhile; else: ?>
                <tr>
                  <td colspan="6">Tidak ada data.</td> <!-- Sesuaikan jumlah kolom -->
                </tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
        <?php if ($total_pages > 1): ?>
        <div class="pagination">
          <?php if ($page > 1): ?>
            <a class="pagination-link" href="?page=<?= $page - 1 ?>&level=<?= isset($_GET['level']) ? $_GET['level'] : '' ?>&search=<?= urlencode($search) ?>">«</a>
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
              <a class="pagination-link" href="?page=<?= $i ?>&level=<?= isset($_GET['level']) ? $_GET['level'] : '' ?>&search=<?= urlencode($search) ?>"><?= $i ?></a>
            <?php endif; ?>
          <?php endfor; ?>

          <?php if ($page < $total_pages): ?>
            <a class="pagination-link" href="?page=<?= $page + 1 ?>&level=<?= isset($_GET['level']) ? $_GET['level'] : '' ?>&search=<?= urlencode($search) ?>">»</a>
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
  </div>
</section>

<div id="ktp-modal" class="modal" style="z-index: 9999;">
  <div class="modal-background" style="z-index: 9998;"></div>
  <div class="modal-card" style="max-width: 90%; width: 800px; z-index: 9999;">
    <header class="modal-card-head" style="z-index: 9999;">
      <p class="modal-card-title">Foto KTP - <span id="modal-user-name"></span></p>
      <button class="delete" aria-label="close" onclick="closeKtpModal()"></button>
    </header>
    <section class="modal-card-body" style="z-index: 9999;">
      <div class="columns">
        <div class="column">
          <h4 class="title is-5">Foto KTP</h4>
          <img id="ktp-photo-1" src="" alt="Foto KTP" style="width: 100%; max-height: 400px; object-fit: contain; border: 1px solid #ddd; border-radius: 4px;">
        </div>
        <div class="column">
          <h4 class="title is-5">Foto Selfie dengan KTP</h4>
          <img id="ktp-photo-2" src="" alt="Foto Selfie dengan KTP" style="width: 100%; max-height: 400px; object-fit: contain; border: 1px solid #ddd; border-radius: 4px;">
        </div>
      </div>
    </section>
    <footer class="modal-card-foot" style="z-index: 9999;">
      <button class="button" onclick="closeKtpModal()">Tutup</button>
    </footer>
  </div>
</div>

<!-- Notification Popup -->
<div id="notification-overlay" class="notification-overlay"></div>
<div id="notification-popup" class="notification-popup">
  <p id="notification-message"></p>
  <button onclick="closeNotification()">OK</button>
</div>

<!-- Modal untuk menampilkan gabungan foto KTP -->

<script>
let notificationDropdownVisible = false;
let clientSideReadNotifications = [];
let lastSeenUnreadCount = 0;

document.addEventListener('DOMContentLoaded', function() {
  // Load client-side read notifications dari localStorage
  const savedReadNotifications = localStorage.getItem('readNotifications_tabless');
  if (savedReadNotifications) {
    try {
      clientSideReadNotifications = JSON.parse(savedReadNotifications);
    } catch (e) {
      clientSideReadNotifications = [];
    }
  }

  const badge = document.getElementById('notification-badge');
  const allNotifKeys = ['akun', 'transaksi', 'laporan', 'refund', 'pencairan'];
  
  // Buat objek defaultSnapshot yang lengkap (hanya sekali)
  const defaultSnapshot = {};
  allNotifKeys.forEach(key => defaultSnapshot[key] = 0);

  let lastSnapshot = localStorage.getItem('notifSnapshot_tabless');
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

  // PERBAIKAN UTAMA: Load notifikasi saat pertama kali
  fetch('tabless.php?ajax=notifications')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        // PERBAIKAN: Load notifikasi ke container saat pertama kali
        updateNotificationsContainer(data.notifications);
        
        // PERBAIKAN: Update badge menggunakan fungsi terpisah
        updateBadgeFromServerData(data);
      }
    })
    .catch(error => {
      console.error('Error loading initial notifications:', error);
      // Tampilkan pesan error di container
      const container = document.getElementById('notifications-container');
      if (container) {
        container.innerHTML = `
          <div class="notification-item" style="text-align: center; color: #dc3545; padding: 20px;">
            ❌ Gagal memuat notifikasi<br>
            <small style="color: #6c757d;">Silakan coba refresh halaman</small>
          </div>
        `;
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

    // PERBAIKAN: Reset badge ke 0 saat dropdown DIBUKA
    if (badge) {
      badge.style.display = 'none';
      badge.textContent = '0';
    }
    
    // Refresh notifikasi saat dropdown dibuka
    refreshNotifications();
    
    // Simpan snapshot detail_counts terakhir ke localStorage saat dropdown DIBUKA
    fetch('tabless.php?ajax=notifications')
      .then(response => response.json())
      .then(data => {
        if (data.detail_counts) {
          localStorage.setItem('notifSnapshot_tabless', JSON.stringify(data.detail_counts));
        }
      })
      .catch(error => console.error('Error saving notification snapshot:', error));
  }
}

function closeNotifications() {
  const dropdown = document.getElementById('notification-dropdown');
  const menu = document.getElementById('notification-menu');
  
  dropdown.classList.remove('is-active');
  menu.style.display = 'none'; // Pastikan disembunyikan
  notificationDropdownVisible = false;
}

function handleNotificationItemClick(event, notifId, notifType) {
  event.preventDefault();
  event.stopPropagation();
  
  console.log('Notification clicked:', notifId, notifType);
  
  // Mark sebagai read di client side langsung
  const notifElement = event.currentTarget;
  notifElement.classList.remove('is-unread');
  notifElement.classList.add('is-read');
  
  // Tambah ke client-side read tracking
  if (!clientSideReadNotifications.includes(notifId)) {
    clientSideReadNotifications.push(notifId);
    localStorage.setItem('readNotifications_tabless', JSON.stringify(clientSideReadNotifications));
  }
  
  // Update badge count
  updateNotificationBadge();
  
  // Mark sebagai read di server
  markNotificationAsRead(notifId);
  handleNotificationClick(notifType, notifId);
  
  setTimeout(() => {
    closeNotifications();
  }, 500);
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
      showNotificationToast('Anda sudah berada di halaman kelola akun');
  }
}

function markAllAsRead(event) {
  event.preventDefault();
  event.stopPropagation();
  
  fetch('tabless.php?ajax=mark_all_read')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const notificationItems = document.querySelectorAll('.notification-item');
        notificationItems.forEach(item => {
          item.classList.remove('is-unread');
          item.classList.add('is-read');
          
          const notifId = item.getAttribute('data-id');
          if (notifId && !clientSideReadNotifications.includes(notifId)) {
            clientSideReadNotifications.push(notifId);
          }
          
          const unreadDot = item.querySelector('div[style*="background-color: #3273dc"]');
          if (unreadDot) {
            unreadDot.remove();
          }
        });
        
        // Save ke localStorage
        localStorage.setItem('readNotifications_tabless', JSON.stringify(clientSideReadNotifications));
        
        // PERBAIKAN: Update snapshot untuk mencegah badge muncul kembali
        fetch('tabless.php?ajax=notifications')
          .then(response => response.json())
          .then(data => {
            if (data.detail_counts) {
              localStorage.setItem('notifSnapshot_tabless', JSON.stringify(data.detail_counts));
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

function markNotificationAsRead(notifId) {
  fetch(`tabless.php?ajax=mark_read&id=${notifId}`)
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
          localStorage.setItem('readNotifications_tabless', JSON.stringify(clientSideReadNotifications));
        }
        
        updateNotificationBadge();
      }
    })
    .catch(error => {
      console.error('Error marking notification as read:', error);
    });
}

function refreshNotifications() {
  const timestamp = new Date().getTime();
  fetch(`tabless.php?ajax=notifications&_=${timestamp}`, {
    method: 'GET',
    cache: 'no-cache'
  })
  .then(response => {
    if (!response.ok) {
      throw new Error(`HTTP error! status: ${response.status}`);
    }
    return response.json();
  })
  .then(data => {
    if (data.success) {
      // PERBAIKAN: Selalu update container dengan data terbaru
      updateNotificationsContainer(data.notifications);
      
      // PERBAIKAN: Update badge count HANYA jika dropdown TERTUTUP
      if (!notificationDropdownVisible) {
        updateBadgeFromServerData(data);
      }
    }
  })
  .catch(error => {
    console.error('Error refreshing notifications:', error);
    
    // Tampilkan error indicator
    const container = document.getElementById('notifications-container');
    if (container && notificationDropdownVisible) {
      container.innerHTML = `
        <div class="notification-item" style="text-align: center; color: #dc3545; padding: 20px;">
          ⚠️ Gagal memuat notifikasi<br>
          <small style="color: #6c757d;">Silakan coba lagi</small>
        </div>
      `;
    }
  });
}

function updateBadgeFromServerData(data) {
  const badge = document.getElementById('notification-badge');
  if (!badge) return;
  
  // PERBAIKAN: Jangan update badge jika dropdown sedang terbuka
  if (notificationDropdownVisible) {
    return;
  }
  
  const detail = data.detail_counts || {};
  const allNotifKeys = ['akun', 'transaksi', 'laporan', 'refund', 'pencairan'];
  
  // Pastikan semua key ada
  allNotifKeys.forEach(key => {
    if (typeof detail[key] === 'undefined') detail[key] = 0;
  });
  
  // Ambil snapshot terakhir
  let lastSnapshot = localStorage.getItem('notifSnapshot_tabless');
  if (!lastSnapshot) {
    lastSnapshot = {};
    allNotifKeys.forEach(key => lastSnapshot[key] = 0);
  } else {
    lastSnapshot = JSON.parse(lastSnapshot);
    allNotifKeys.forEach(key => {
      if (typeof lastSnapshot[key] === 'undefined') lastSnapshot[key] = 0;
    });
  }
  
  // Hitung notifikasi baru berdasarkan perbandingan dengan snapshot
  let newCount = 0;
  allNotifKeys.forEach(key => {
    if (detail[key] > lastSnapshot[key]) {
      newCount += (detail[key] - lastSnapshot[key]);
    }
  });
  
  // PERBAIKAN: Tampilkan badge HANYA jika ada notifikasi baru
  if (newCount > 0) {
    badge.style.display = 'flex';
    badge.textContent = newCount;
  } else {
    badge.style.display = 'none';
    badge.textContent = '0';
  }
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
    
    // PERBAIKAN: Gunakan icon emoji yang sesuai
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
  toast.style.cssText = `
    position: fixed;
    top: 80px;
    right: 20px;
    z-index: 9999;
    background-color: ${type === 'error' ? '#ff3860' : '#3273dc'};
    color: white;
    padding: 12px 20px;
    border-radius: 4px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
    transform: translateX(100%);
    transition: transform 0.3s ease;
    min-width: 250px;
    font-size: 14px;
  `;
  
  toast.textContent = message;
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

function viewAllNotifications() {
  console.log('View all notifications clicked');
  closeNotifications();
}

// Event listeners - tidak mengganggu fungsi yang sudah ada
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

// Refresh notifications setiap 10 detik
setInterval(function() {
  if (!notificationDropdownVisible) {
    refreshNotifications();
  }
}, 10000);

</script>

<script>

document.addEventListener('DOMContentLoaded', function() {
  <?php if (!empty($success_message)): ?>
      showNotification("<?php echo addslashes($success_message); ?>");
  <?php endif; ?>

  const verifikasiButtons = document.querySelectorAll('button[name="verifikasi"]');
  
  verifikasiButtons.forEach(button => {
    const form = button.closest('form');

    form.addEventListener('submit', function(e) {
      // Visual feedback setelah konfirmasi tapi sebelum submit
      button.style.backgroundColor = '#48c78e';
      button.style.borderColor = '#48c78e';
      button.innerHTML = '<span class="icon"><i class="mdi mdi-loading mdi-spin"></i></span> Memproses...';
      
    });
  });

  const viewButtons = document.querySelectorAll('.--jb-modal');
  const imagePreviewModal = document.getElementById('image-preview-modal');
  const imagePreview = document.getElementById('image-preview');

  if (viewButtons.length > 0 && imagePreviewModal && imagePreview) {
    viewButtons.forEach(button => {
      button.addEventListener('click', () => {
        const photo1 = button.getAttribute('data-photo1');
        const photo2 = button.getAttribute('data-photo2');
        imagePreview.src = `merge_photo.php?photo1=${photo1}&photo2=${photo2}`;
        imagePreviewModal.style.display = 'flex';
      });
    });

    imagePreviewModal.addEventListener('click', () => {
      imagePreviewModal.style.display = 'none';
    });
  }
});

  // Function to show notification
  function showNotification(message) {
      const notificationMessage = document.getElementById('notification-message');
      const notificationPopup = document.getElementById('notification-popup');
      const notificationOverlay = document.getElementById('notification-overlay');
      
      if (notificationMessage && notificationPopup && notificationOverlay) {
        notificationMessage.textContent = message;
        notificationPopup.style.display = 'block';
        notificationOverlay.style.display = 'block';
      }
  }

  // Function to close notification
 function closeNotification() {
      const notificationPopup = document.getElementById('notification-popup');
      const notificationOverlay = document.getElementById('notification-overlay');
      
      if (notificationPopup && notificationOverlay) {
        notificationPopup.style.display = 'none';
        notificationOverlay.style.display = 'none';
      }
  }

  // Check if there's a success message in PHP and show notification
  <?php if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verifikasi']) && $conn->query($sqlUpdate) === TRUE): ?>
      showNotification("Akun berhasil diverifikasi dan email telah dikirim!");
  <?php endif; ?>


  function openKtpModal(photo1, photo2, userName) {
  const modal = document.getElementById('ktp-modal');
  const ktpPhoto1 = document.getElementById('ktp-photo-1');
  const ktpPhoto2 = document.getElementById('ktp-photo-2');
  const modalUserName = document.getElementById('modal-user-name');
  
  // Set data ke modal - gunakan path lengkap dari database
  ktpPhoto1.src = photo1;
  ktpPhoto2.src = photo2;
  modalUserName.textContent = userName;
  
  // Tampilkan modal dengan z-index tinggi
  modal.style.display = 'block';
  modal.style.zIndex = '9999';
  
  // Non-aktifkan scroll pada body saat modal terbuka
  document.body.style.overflow = 'hidden';
}

function closeKtpModal() {
  const modal = document.getElementById('ktp-modal');
  modal.style.display = 'none';
  
  // Aktifkan kembali scroll pada body
  document.body.style.overflow = 'auto';
}

// Event listener untuk tombol View Photo dengan perbaikan z-index
document.addEventListener('DOMContentLoaded', function() {
  const viewPhotoButtons = document.querySelectorAll('.view-photo-btn');
  
  viewPhotoButtons.forEach(button => {
    button.addEventListener('click', function() {
      const photo1 = this.getAttribute('data-photo1');
      const photo2 = this.getAttribute('data-photo2');
      const userName = this.getAttribute('data-name');
      
      openKtpModal(photo1, photo2, userName);
    });
  });
  
  // Tutup modal ketika klik di luar konten
  const modal = document.getElementById('ktp-modal');
  if (modal) {
    modal.addEventListener('click', function(event) {
      if (event.target === modal) {
        closeKtpModal();
      }
    });
  }
  
  // Tutup modal dengan tombol ESC
  document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
      closeKtpModal();
    }
  });
});


</script>



<!-- Scripts below are for demo only -->
<script type="text/javascript" src="js/main.min.js?v=1628755089081"></script>

<!-- Icons below are for demo only. Feel free to use any icon pack. Docs: https://bulma.io/documentation/elements/icon/ -->
<link rel="stylesheet" href="https://cdn.materialdesignicons.com/4.9.95/css/materialdesignicons.min.css">

</body>
</html>

<?php $conn->close(); ?>
