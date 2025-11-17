<?php

// Nonaktifkan error reporting untuk production, aktifkan untuk debugging
// error_reporting(E_ALL);
// ini_set('display_errors', 1);

// Coba include koneksi dengan error handling
try {
    if (file_exists('koneksi.php')) {
        include 'koneksi.php';
    } else {
        // Jika file koneksi tidak ada, buat koneksi sederhana
        $conn = null;
    }
} catch (Exception $e) {
    $conn = null;
    error_log("Database connection error: " . $e->getMessage());
}

// Koneksi ke database dengan error handling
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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'blokir_penyedia') {
    header('Content-Type: application/json');
    
    $penyedia_username = $_POST['penyedia_username'] ?? '';
    
    if (empty($penyedia_username)) {
        echo json_encode(['success' => false, 'message' => 'Username penyedia tidak valid']);
        exit;
    }
    
    if ($conn) {
        try {
            // Get id_user dari data_toko berdasarkan username
            $stmt = $conn->prepare("SELECT id_user FROM data_toko WHERE username = ?");
            $stmt->bind_param("s", $penyedia_username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                $row = $result->fetch_assoc();
                $id_user = $row['id_user'];
                
                // Update status ke Blacklist di tabel akun_toko
                $stmt_update = $conn->prepare("UPDATE akun_toko SET status = 'Blacklist' WHERE id = ? AND id_level = 2");
                $stmt_update->bind_param("i", $id_user);
                
                if ($stmt_update->execute() && $stmt_update->affected_rows > 0) {
                    echo json_encode(['success' => true, 'message' => 'Penyedia berhasil diblokir']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Gagal memblokir penyedia atau penyedia tidak ditemukan']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Penyedia tidak ditemukan']);
            }
        } catch (Exception $e) {
            echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Koneksi database gagal']);
    }
    exit;
}

// Template data untuk Rating dan Review (tanpa backend)
$rating_data = [];
$penyedia_list = [];
if ($conn) {
    try {
        $stmt_penyedia = $conn->prepare("
            SELECT DISTINCT dt.username as penyedia 
            FROM costume_reviews cr
            LEFT JOIN form_katalog fk ON cr.id_produk = fk.id
            LEFT JOIN data_toko dt ON fk.id_user = dt.id_user
            WHERE dt.username IS NOT NULL
            ORDER BY dt.username ASC
        ");
        
        if ($stmt_penyedia) {
            $stmt_penyedia->execute();
            $result_penyedia = $stmt_penyedia->get_result();
            
            while ($row = $result_penyedia->fetch_assoc()) {
                $penyedia_list[] = $row['penyedia'];
            }
        }

        $stmt = $conn->prepare("
            SELECT 
                cr.username as penyewa,
                dt.username as penyedia,
                cr.id_transaksi,
                cr.id_produk,
                fk.foto_kostum,
                fk.id as katalog_id,
                cr.rating,
                cr.review_text,
                cr.created_at,
                at.status as status_penyedia
            FROM costume_reviews cr
            LEFT JOIN form_katalog fk ON cr.id_produk = fk.id
            LEFT JOIN data_toko dt ON fk.id_user = dt.id_user
            LEFT JOIN akun_toko at ON dt.id_user = at.id 
            ORDER BY cr.created_at DESC
        ");
        
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            $no = 1;
            
            while ($row = $result->fetch_assoc()) {
                // Handle foto kostum - ambil foto pertama jika ada multiple foto
                $foto_kostum = 'default.jpg';
                if (!empty($row['foto_kostum'])) {
                    $foto_array = explode(',', $row['foto_kostum']);
                    $foto_kostum = 'bibong/foto_kostum/' . trim($foto_array[0]); // Tambahkan folder path
                }
                
                $rating_data[] = [
                    'no' => $no++,
                    'penyewa' => $row['penyewa'] ?? 'N/A',
                    'penyedia' => $row['penyedia'] ?? 'N/A',
                    'id_transaksi' => $row['id_transaksi'] ?? 'N/A',
                    'id_kostum' => $row['id_produk'] ?? 'N/A',
                    'foto_kostum' => $foto_kostum,
                    'rating' => $row['rating'] ?? 0,
                    'review' => $row['review_text'] ?? 'Tidak ada review',
                    'status_penyedia' => $row['status_penyedia'] ?? 'Diverifikasi' 
                ];
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching rating data: " . $e->getMessage());
        // Fallback ke data kosong jika error
        $rating_data = [];
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Rating dan Review - Admin</title>
  
  <style>
    /* Reset dan base styles */
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      background-color: #f5f5f5;
      color: #333;
    }

    .container-fluid {
      width: 100%;
      margin: 0;
      padding: 0;
    }

    /* Table Styles */
    table {
      width: 100%;
      border-collapse: collapse;
      background-color: white;
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
    }

    table th,
    table td {
      padding: 12px;
      text-align: left;
      border-bottom: 1px solid #e2e8f0;
    }

    table.rating-table th {
      background-color: #f8fafc;
      font-weight: 600;
    }

    table.rating-table tr:nth-child(even) {
      background-color: #f8fafc;
    }

    table.rating-table tr:hover {
      background-color: #e2e8f0;
    }

    /* Layout */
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

    /* Navbar */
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

    /* Main content */
    .main-section {
      margin-left: 260px;
      margin-top: 60px;
      padding: 1rem;
      width: calc(100% - 260px);
    }

    .card {
      background: white;
      border-radius: 12px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
      border: 1px solid #e2e8f0;
      width: 100%;
      margin: 0;
    }

    .card-header {
      background-color: #f8fafc;
      border-bottom: 1px solid #e2e8f0;
      border-radius: 12px 12px 0 0;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 1.25rem 2rem;
    }

    .card-header-title {
      font-size: 1.25rem;
      font-weight: 600;
      color: #1f2937;
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    .card-header-search {
      display: flex;
      gap: 0.5rem;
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

    /* Responsive untuk info section */
    @media screen and (max-width: 768px) {
      .card-info {
        justify-content: center;
      }
    }

    .filter-select {
      min-width: 180px;
      background-color: white;
      cursor: pointer;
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

    /* Responsive untuk filter */
    @media screen and (max-width: 1024px) {
      .card-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 1rem;
      }
      
      .card-header-filters {
        width: 100%;
        justify-content: flex-start;
      }
      
      .filter-select {
        min-width: 120px;
      }
      
      .search-input {
        min-width: 150px;
        flex: 1;
      }
    }

    @media screen and (max-width: 768px) {
      .card-header-filters {
        flex-direction: column;
        align-items: stretch;
      }
      
      .filter-select,
      .search-input {
        min-width: auto;
        width: 100%;
      }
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

    .table-container {
      overflow-x: auto;
      background-color: white;
      border-radius: 0 0 12px 12px;
      min-height: 400px;
    }

    /* Column styles - Diperlebar untuk memanfaatkan ruang lebih */
    .col-no { width: 3%; text-align: center; } /* DIKURANGI DARI 4% */
    .col-penyewa { width: 10%; } /* DIKURANGI DARI 12% */
    .col-penyedia { width: 10%; } /* DIKURANGI DARI 12% */
    .col-id-transaksi { width: 7%; } /* DIKURANGI DARI 8% */
    .col-id-kostum { width: 7%; } /* DIKURANGI DARI 8% */
    .col-foto { width: 7%; text-align: center; } /* DIKURANGI DARI 8% */
    .col-rating { width: 7%; text-align: center; } /* DIKURANGI DARI 8% */
    .col-review { width: 39%; } /* DITAMBAH DARI 30% - Diperlebar maksimal untuk review */
    .col-aksi { width: 10%; text-align: center; }

    .foto-kostum {
      width: 60px; /* UBAH DARI 50px */
      height: 60px; /* UBAH DARI 50px */
      object-fit: cover;
      border-radius: 8px;
      border: 1px solid #e2e8f0;
    }

    .rating-stars {
      color: #fbbf24;
      font-size: 16px;
    }

    .rating-number {
      font-weight: 600;
      color: #374151;
      margin-left: 5px;
    }

    .review-text {
      max-width: 400px;
      overflow: hidden;
      text-overflow: ellipsis;
      white-space: nowrap;
      color: #6b7280;
      line-height: 1.4;
    }

    .review-text:hover {
      white-space: normal;
      overflow: visible;
      background-color: #f9fafb;
      padding: 8px;
      border-radius: 4px;
      position: relative;
      z-index: 10;
      box-shadow: 0 2px 8px rgba(0,0,0,0.1);
    }

    /* Icon styles */
    .icon {
      display: inline-block;
      width: 1rem;
      height: 1rem;
    }

    /* Notification styles */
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
      display: none; /* TAMBAHKAN INI - sembunyikan secara default */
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

    /* Responsive */
    @media screen and (max-width: 768px) {
      .aside {
        transform: translateX(-100%);
      }
      
      .navbar {
        left: 0;
      }
      
      .main-section {
        margin-left: 0;
        width: 100%; /* TAMBAHKAN INI */
        padding: 0.5rem; /* UBAH DARI 2rem */
      }
      
      .rating-table {
        font-size: 0.875rem;
      }
      
      .col-review {
        max-width: 200px;
      }
      
      .review-text {
        max-width: 180px;
      }
    }

    .col-aksi { width: 10%; text-align: center; }

    .btn-blokir {
      background-color: #ef4444;
      color: white;
      border: none;
      padding: 0.375rem 0.75rem;
      border-radius: 4px;
      font-size: 0.75rem;
      cursor: pointer;
      transition: background-color 0.2s;
      font-weight: 500;
    }

    .btn-blokir:hover {
      background-color: #dc2626;
    }

    .btn-blokir:active {
      background-color: #b91c1c;
    }

    /* Responsive untuk tombol aksi */
    @media screen and (max-width: 768px) {
      .btn-blokir {
        padding: 0.25rem 0.5rem;
        font-size: 0.7rem;
      }
    }

    .btn-diblokir {
        background-color: #6b7280 !important;
        color: white;
        border: none;
        padding: 0.375rem 0.75rem;
        border-radius: 4px;
        font-size: 0.75rem;
        cursor: not-allowed;
        font-weight: 500;
        opacity: 0.7;
    }

    /* Style untuk tombol blokir yang sudah ada (jaga yang sudah ada) */
    .btn-blokir {
        background-color: #ef4444;
        color: white;
        border: none;
        padding: 0.375rem 0.75rem;
        border-radius: 4px;
        font-size: 0.75rem;
        cursor: pointer;
        transition: background-color 0.2s;
        font-weight: 500;
    }

    .btn-blokir:hover {
        background-color: #dc2626;
    }

    .btn-blokir:active {
        background-color: #b91c1c;
    }
  </style>
</head>

<body>
  <div id="app">
    <!-- Sidebar -->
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

    <!-- Main Section -->
    <section class="main-section">
      <div class="container-fluid">
        <div class="card">
          <header class="card-header">
            <div class="card-header-title">
              <span class="icon">⭐</span>
              Rating dan Review
            </div>
            <div class="card-header-filters">
              <select class="input filter-select" id="penyediaFilter">
                <option value="">Semua Penyedia</option>
                <?php foreach($penyedia_list as $penyedia): ?>
                <option value="<?php echo htmlspecialchars($penyedia); ?>"><?php echo htmlspecialchars($penyedia); ?></option>
                <?php endforeach; ?>
              </select>
              
              <select class="input filter-select" id="ratingFilter">
                <option value="">Semua Rating</option>
                <option value="5">⭐⭐⭐⭐⭐ (5)</option>
                <option value="4">⭐⭐⭐⭐☆ (4)</option>
                <option value="3">⭐⭐⭐☆☆ (3)</option>
                <option value="2">⭐⭐☆☆☆ (2)</option>
                <option value="1">⭐☆☆☆☆ (1)</option>
              </select>
              
              
              
              <button class="button reset-filter" id="resetFilters">
                <span class="icon">🔄</span>
                Reset
              </button>
            </div>

            <div class="card-header-search">
              <input class="input search-input" type="text" placeholder="Cari rating/review..." id="searchInput">
              <button class="button">
                <span class="icon">🔍</span>
              </button>
            </div>
          </header>
          <div class="card-info" id="tableInfo">
            <div class="info-item">
              <span class="info-label">Total Data:</span>
              <span class="info-value" id="totalCount"><?php echo count($rating_data); ?></span>
            </div>
          </div>
          <div class="card-content">

          <div class="card-content">
            <div class="table-container">
              <table class="rating-table">
                <thead>
                  <tr>
                    <th class="col-no">No</th>
                    <th class="col-penyewa">Penyewa</th>
                    <th class="col-penyedia">Penyedia</th>
                    <th class="col-id-transaksi">ID Transaksi</th>
                    <th class="col-id-kostum">ID Kostum</th>
                    <th class="col-foto">Foto Kostum</th>
                    <th class="col-rating">Rating</th>
                    <th class="col-review">Review</th>
                    <th class="col-aksi">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach($rating_data as $data): ?>
                  <tr>
                    <td class="col-no"><?php echo $data['no']; ?></td>
                    <td class="col-penyewa"><?php echo htmlspecialchars($data['penyewa']); ?></td>
                    <td class="col-penyedia"><?php echo htmlspecialchars($data['penyedia']); ?></td>
                    <td class="col-id-transaksi"><?php echo htmlspecialchars($data['id_transaksi']); ?></td>
                    <td class="col-id-kostum"><?php echo htmlspecialchars($data['id_kostum']); ?></td>
                    <td class="col-foto">
                      <img src="<?php echo htmlspecialchars($data['foto_kostum']); ?>" alt="Foto Kostum" class="foto-kostum">
                    </td>
                    <td class="col-rating">
                      <span class="rating-stars">
                        <?php 
                        for($i = 1; $i <= 5; $i++) {
                          if($i <= $data['rating']) {
                            echo '★';
                          } else {
                            echo '☆';
                          }
                        }
                        ?>
                      </span>
                      <span class="rating-number"><?php echo $data['rating']; ?>/5</span>
                    </td>
                    <td class="col-review">
                      <div class="review-text" title="<?php echo htmlspecialchars($data['review']); ?>">
                        <?php echo htmlspecialchars($data['review']); ?>
                      </div>
                    </td>
                    <td class="col-aksi">
                        <?php if (($data['status_penyedia'] ?? 'Diverifikasi') === 'Blacklist'): ?>
                            <button class="btn-diblokir" disabled>
                                Diblokir
                            </button>
                        <?php else: ?>
                            <button class="btn-blokir" onclick="blokirPenyedia('<?php echo htmlspecialchars($data['penyedia']); ?>')">
                                Blokir Penyedia
                            </button>
                        <?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </section>
  </div>

<script>
let notificationDropdownVisible = false;
let clientSideReadNotifications = [];
let lastSeenUnreadCount = 0;

document.addEventListener('DOMContentLoaded', function() {
  // Load client-side read notifications dari localStorage
  const savedReadNotifications = localStorage.getItem('readNotifications_rating');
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

  let lastSnapshot = localStorage.getItem('notifSnapshot_rating');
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
  fetch('rating_review.php?ajax=notifications')
    .then(response => response.json())
    .then(data => {
      if (data.success) {
        const detail = data.detail_counts || {};
        
        // Pastikan semua key ada di detail (data dari server)
        allNotifKeys.forEach(key => {
          if (typeof detail[key] === 'undefined') detail[key] = 0;
        });
        
        let newCount = 0;
        
        // Hitung notifikasi baru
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

        // PERBAIKAN: Load notifikasi ke container saat pertama kali
        updateNotificationsContainer(data.notifications);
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

  // Event listeners untuk filter (fungsi yang sudah ada - tidak diganggu)
  document.getElementById('searchInput').addEventListener('keyup', applyFilters);
  document.getElementById('penyediaFilter').addEventListener('change', applyFilters);
  document.getElementById('ratingFilter').addEventListener('change', applyFilters);
  
  document.getElementById('resetFilters').addEventListener('click', function() {
    document.getElementById('searchInput').value = '';
    document.getElementById('penyediaFilter').value = '';
    document.getElementById('ratingFilter').value = '';
    applyFilters();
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

    // Reset badge saat icon notifikasi diklik
    if (badge) {
      badge.style.display = 'none';
      badge.textContent = '0';
    }
    
    // Refresh notifikasi saat dropdown dibuka
    refreshNotifications();
    
    // Simpan snapshot detail_counts terakhir ke localStorage
    fetch('rating_review.php?ajax=notifications')
      .then(response => response.json())
      .then(data => {
        if (data.detail_counts) {
          localStorage.setItem('notifSnapshot_rating', JSON.stringify(data.detail_counts));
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
    localStorage.setItem('readNotifications_rating', JSON.stringify(clientSideReadNotifications));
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
      showNotificationToast('Anda sudah berada di halaman rating dan review');
  }
}

function markAllAsRead(event) {
  event.preventDefault();
  event.stopPropagation();
  
  fetch('rating_review.php?ajax=mark_all_read')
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
        localStorage.setItem('readNotifications_rating', JSON.stringify(clientSideReadNotifications));
        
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
  fetch(`rating_review.php?ajax=mark_read&id=${notifId}`)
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
          localStorage.setItem('readNotifications_rating', JSON.stringify(clientSideReadNotifications));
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
  fetch(`rating_review.php?ajax=notifications&_=${timestamp}`, {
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
      
      // Update badge count dengan client-side tracking
      let actualUnreadCount = 0;
      
      data.notifications.forEach(notif => {
        // Jika notifikasi belum di-read di server DAN belum di-read di client side
        if (!notif.read && !clientSideReadNotifications.includes(notif.id)) {
          actualUnreadCount++;
        }
      });
      
      const badge = document.getElementById('notification-badge');
      if (badge && !notificationDropdownVisible) {
        if (actualUnreadCount > 0) {
          badge.style.display = 'flex';
          badge.textContent = actualUnreadCount;
        } else {
          badge.style.display = 'none';
        }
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
  refreshNotifications();
}, 10000);

// FUNGSI FILTER DAN SEARCH - TIDAK DIGANGGU, TETAP SAMA
function applyFilters() {
  const searchValue = document.getElementById('searchInput').value.toLowerCase();
  const penyediaFilter = document.getElementById('penyediaFilter').value.toLowerCase();
  const ratingFilter = document.getElementById('ratingFilter').value;
  const tableRows = document.querySelectorAll('.rating-table tbody tr');
  
  let visibleRowNumber = 1;
  let totalVisible = 0;
  
  tableRows.forEach(row => {
    const penyewa = row.querySelector('.col-penyewa').textContent.toLowerCase();
    const penyedia = row.querySelector('.col-penyedia').textContent.toLowerCase();
    const review = row.querySelector('.col-review').textContent.toLowerCase();
    const idTransaksi = row.querySelector('.col-id-transaksi').textContent.toLowerCase();
    const rating = row.querySelector('.rating-number').textContent.charAt(0);
    
    const matchSearch = searchValue === '' || 
                       penyewa.includes(searchValue) || 
                       penyedia.includes(searchValue) || 
                       review.includes(searchValue) ||
                       idTransaksi.includes(searchValue);
    
    const matchPenyedia = penyediaFilter === '' || penyedia.includes(penyediaFilter);
    const matchRating = ratingFilter === '' || rating === ratingFilter;
    
    if (matchSearch && matchPenyedia && matchRating) {
      row.style.display = '';
      row.querySelector('.col-no').textContent = visibleRowNumber;
      visibleRowNumber++;
      totalVisible++;
    } else {
      row.style.display = 'none';
    }
  });
  
  document.getElementById('totalCount').textContent = totalVisible;
}

// FUNGSI BLOKIR PENYEDIA - TIDAK DIGANGGU, TETAP SAMA
function blokirPenyedia(penyedia) {
    if (confirm('Apakah Anda yakin ingin memblokir penyedia "' + penyedia + '"?')) {
        fetch('', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'action=blokir_penyedia&penyedia_username=' + encodeURIComponent(penyedia)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Penyedia "' + penyedia + '" berhasil diblokir!');
                location.reload();
            } else {
                alert('Gagal memblokir penyedia: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Terjadi kesalahan saat memblokir penyedia');
        });
    }
}
</script>

</body>
</html>