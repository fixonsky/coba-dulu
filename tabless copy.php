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
    /* Menyesuaikan posisi dropdown */
    .card.has-table {
      margin-top: 0 !important; /* Hilangkan jarak dengan background biru */
      border-top-left-radius: 0 !important;
      border-top-right-radius: 0 !important;
      box-shadow: 0 0.25rem 0.5rem rgba(0, 0, 0, 0.1) !important;
    }

    /* Perbaikan card header agar menyatu dengan background biru */
    .card-header {
      background-color: #f8f9fa;
      border-bottom: 1px solid #e9ecef;
      border-top-left-radius: 0 !important;
      border-top-right-radius: 0 !important;
      padding: 15px 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .card-header-title {
        margin: 0;
        padding: 0;
    }

    /* Menambahkan hover effect untuk dropdown toggle */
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

    .aside.is-placed-left {
      z-index: 5; /* Pastikan sidebar tetap di atas tapi di bawah content */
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
      margin-top: 0x;
      padding: 0; /* Hilangkan padding default */
    }

    .notification.blue {
      background-color: #3273dc !important;
      color: white !important;
      margin: 0 !important; /* Hilangkan margin */
      border-radius: 0 !important; /* Hilangkan border radius */
      position: relative;
      z-index: 10;
      /* Membuat background memanjang sampai sidebar */
      margin-left: -1.5rem !important;
      padding-left: 1.5rem !important;
      padding-right: 1.5rem !important;
      padding-top: 1.5rem !important;
      padding-bottom: 1.5rem !important;
    }

    .main-content-wrapper {
      background-color: #3273dc;
      margin-left: -1.5rem;
      margin-right: -1.5rem;
      padding-left: 1.5rem;
      padding-right: 1.5rem;
    }

    .notification-item {
      padding: 12px 20px !important;
      border-bottom: 1px solid #f0f0f0;
      transition: all 0.2s ease;
      display: block !important;
      color: inherit !important;
      text-decoration: none !important;
    }

    .dashboard-header-section {
      background-color: #3273dc;
      color: white;
      padding: 1.5rem;
      margin: 0;
      margin-left: -1.5rem;
      margin-right: -1.5rem;
      padding-left: 1.5rem;
      padding-right: 1.5rem;
    }

    @media (max-width: 1024px) {
      .notification.blue {
        margin-left: 0 !important;
        padding-left: 1.5rem !important;
      }
      
      .dashboard-header-section {
        margin-left: 0;
        margin-right: 0;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
    }

    @media (min-width: 1024px) {
      .dashboard-header-section {
        /* Pada desktop, geser background sampai menyentuh sidebar */
        margin-left: -240px; /* Sesuaikan dengan lebar sidebar */
        padding-left: calc(240px + 1.5rem); /* Kompensasi padding */
      }
      
      .section.main-section {
        /* Pastikan content tidak tertutup sidebar */
        margin-left: 0;
      }
    }

    /* Untuk tampilan mobile, pastikan background tetap full width */
    @media (max-width: 1023px) {
      .dashboard-header-section {
        margin-left: -1.5rem;
        margin-right: -1.5rem;
        padding-left: 1.5rem;
        padding-right: 1.5rem;
      }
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
  </style>
</head>

<body>
<div id="app">
<aside class="aside is-placed-left is-expanded">
  <div class="aside-tools">
    <div class="admin-container">
      Track Report
      <a title="Log out" class="navbar-item desktop-icon-only" style="padding-left: 90px;">
        
        <span style="text-align:right;">Log out</span>
      </a>
    </div>
  </div>
  
  <style>
    .admin-container {
    display: flex;
    align-items: center; /* Untuk memposisikan teks dan ikon sejajar secara vertikal */
    gap: 25px; /* Jarak antara teks dan ikon */
    }

    .navbar-item.desktop-icon-only {
    display: flex;
    align-items: right;
    text-decoration: none;
    color: inherit; /* Menggunakan warna teks saat ini */
    }

    .navbar-item.desktop-icon-only .icon {
    font-size: 1.2rem; /* Sesuaikan ukuran ikon */
    }

    .actions-cell {
      text-align: center; /* Membuat konten di kolom sejajar secara horizontal */
      vertical-align: middle; /* Membuat konten di kolom sejajar secara vertikal */
    }

    .actions-cell .buttons {
      display: flex;
      justify-content: center; /* Menyelaraskan tombol di tengah */
      align-items: center; /* Menyelaraskan tombol secara vertikal */
      gap: 10px; /* Jarak antar tombol */
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background-color: rgba(0,0,0,0.8);
    }

    .modal-card {
      margin: 2% auto;
      background-color: white;
      border-radius: 8px;
      box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }

    .modal-card-head {
      background-color: #f5f5f5;
      border-bottom: 1px solid #dbdbdb;
    }

    .modal-card-body {
      padding: 20px;
      max-height: calc(100vh - 200px);
      overflow-y: auto;
    }

    .modal-card-foot {
      background-color: #f5f5f5;
      border-top: 1px solid #dbdbdb;
      justify-content: flex-end;
    }


  </style>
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

<section class="section main-section">
  <div class="dashboard-header-section">
    <div class="flex flex-col md:flex-row items-center justify-between space-y-3 md:space-y-0">
      <div>
        <b style="font-size: 25px">Dashboard Admin</b>
        <p style="margin-top: 5px; opacity: 0.9;">Kelola semua akun pengguna dan transaksi</p>
     </div>
    </div>
  </div>
</section>
    <div class="card has-table">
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
        <a href="#" class="card-header-icon">
            <!-- Icon tambahan jika diperlukan -->
        </a>
      </header>
      <div class="card">

  <div class="card-content">
    <table border="1">
      <thead>
        <tr>
          <th>Id</th>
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
  $counter = 1; // Mulai penghitung dari 1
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
</div>

<div id="ktp-modal" class="modal">
  <div class="modal-background"></div>
  <div class="modal-card" style="max-width: 90%; width: 800px;">
    <header class="modal-card-head">
      <p class="modal-card-title">Foto KTP - <span id="modal-user-name"></span></p>
      <button class="delete" aria-label="close" onclick="closeKtpModal()"></button>
    </header>
    <section class="modal-card-body">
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
    <footer class="modal-card-foot">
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
let lastSeenUnreadCount = 0; // Untuk tracking jumlah notifikasi yang sudah dilihat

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

  fetch('tabless.php?ajax=notifications')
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
    fetch('tabless.php?ajax=notifications')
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

// Fungsi untuk menghitung jumlah notifikasi unread (server + client side)
function getActualUnreadCount() {
  let count = 0;
  const items = document.querySelectorAll('.notification-item');
  items.forEach(item => {
    if (item.classList.contains('is-unread')) {
      count++;
    }
  });
  return count;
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
  
  fetch('tabless.php?ajax=mark_all_read')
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
        }
        
        updateNotificationBadge();
        
        // Jika ini notifikasi pengguna baru, refresh halaman untuk update counter
        if (notifId.startsWith('user_')) {
          setTimeout(() => {
            location.reload();
          }, 2000);
        }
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
  fetch('tabless.php?ajax=notifications')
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
      // Jika ini notifikasi pengguna baru, scroll ke tabel dan highlight
      if (notifId.startsWith('user_') || notifId === 'summary_new_users') {
        showNotificationToast('Menampilkan data pengguna baru...');
        
        // Scroll ke tabel
        setTimeout(() => {
          const table = document.querySelector('table');
          if (table) {
            table.scrollIntoView({ behavior: 'smooth', block: 'start' });
            
            // Highlight semua user yang belum diverifikasi
            highlightUnverifiedUsers();
          }
        }, 500);
      } else {
        showNotificationToast('Anda sudah berada di halaman manajemen user');
      }
      break;
    case 'transaction':
      showNotificationToast('Mengarahkan ke halaman transaksi...');
      setTimeout(() => window.location.href = 'transaksi.php', 1000);
      break;
    case 'payment':
      showNotificationToast('Mengarahkan ke halaman pembayaran tertunda...');
      setTimeout(() => window.location.href = 'transaksi.php', 1000);
      break;
    case 'rental':
      showNotificationToast('Mengarahkan ke halaman peminjaman...');
      setTimeout(() => window.location.href = 'peminjaman.php', 1000);
      break;
    default:
      showNotificationToast('Notifikasi diklik');
  }
}

function highlightNewUser(userId) {
  // Cari baris yang mengandung data user berdasarkan ID
  const rows = document.querySelectorAll('table tbody tr');
  
  rows.forEach(row => {
    // Cek apakah ada form dengan input hidden yang value-nya sama dengan userId
    const form = row.querySelector('form input[name="id"]');
    if (form && form.value === userId) {
      // Highlight baris dengan animasi
      row.style.backgroundColor = '#e3f2fd';
      row.style.border = '2px solid #2196f3';
      row.style.transition = 'all 0.3s ease';
      
      // Tambahkan badge "BARU"
      const firstCell = row.querySelector('td:first-child');
      if (firstCell && !firstCell.querySelector('.new-badge')) {
        const badge = document.createElement('span');
        badge.className = 'tag is-primary is-small new-badge';
        badge.style.marginLeft = '5px';
        badge.textContent = 'BARU';
        firstCell.appendChild(badge);
      }
      
      // Hilangkan highlight setelah 10 detik
      setTimeout(() => {
        row.style.backgroundColor = '';
        row.style.border = '';
        
        // Hilangkan badge setelah 30 detik
        setTimeout(() => {
          const badge = row.querySelector('.new-badge');
          if (badge) {
            badge.remove();
          }
        }, 30000);
      }, 10000);
    }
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

// Toggle dropdown navbar
document.addEventListener('DOMContentLoaded', () => {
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

  // Close dropdowns when clicking outside
  document.addEventListener('click', (e) => {
    const dropdowns = document.querySelectorAll('.navbar-item.has-dropdown');
    dropdowns.forEach(dropdown => {
      if (!dropdown.contains(e.target)) {
        dropdown.classList.remove('is-active');
      }
    });
  });

  // Toggle dropdown on click
  const navbarItems = document.querySelectorAll('.navbar-item.has-dropdown');
  navbarItems.forEach(item => {
    item.addEventListener('click', () => {
      item.classList.toggle('is-active');
    });
  });
});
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
    ktpPhoto1.src = photo1; // Langsung gunakan path dari database
    ktpPhoto2.src = photo2; // Langsung gunakan path dari database
    modalUserName.textContent = userName;
    
    // Tampilkan modal
    modal.style.display = 'block';
  }

  // Fungsi untuk menutup modal KTP
  function closeKtpModal() {
    const modal = document.getElementById('ktp-modal');
    modal.style.display = 'none';
  }

  // Event listener untuk tombol View Photo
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