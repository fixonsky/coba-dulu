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
$notifications = [];
if ($conn) {
    try {
        $stmt = $conn->prepare("
            SELECT nama, tanggal_submit, email, jenis_akun, status 
            FROM akun_penyedia 
            WHERE status = 'Menunggu Konfirmasi Admin' 
            ORDER BY tanggal_submit DESC 
            LIMIT 10
        ");
        if ($stmt) {
            $stmt->execute();
            $result = $stmt->get_result();
            
            while ($row = $result->fetch_assoc()) {
                $notifications[] = [
                    'id' => uniqid(),
                    'type' => 'pending_approval',
                    'message' => $row['nama'] . ' telah mendaftar dan menunggu verifikasi',
                    'time' => $row['tanggal_submit'],
                    'is_read' => false
                ];
            }
        }
    } catch (Exception $e) {
        error_log("Error fetching notifications: " . $e->getMessage());
        $notifications = []; // Tetap kosong jika error
    }
}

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
                $stmt_update = $conn->prepare("UPDATE akun_toko SET status = 'Blacklist' WHERE id = ?");
                $stmt_update->bind_param("i", $id_user);
                
                if ($stmt_update->execute()) {
                    echo json_encode(['success' => true, 'message' => 'Penyedia berhasil diblokir']);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Gagal memblokir penyedia: ' . $conn->error]);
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
                cr.created_at
            FROM costume_reviews cr
            LEFT JOIN form_katalog fk ON cr.id_produk = fk.id
            LEFT JOIN data_toko dt ON fk.id_user = dt.id_user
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
                    'review' => $row['review_text'] ?? 'Tidak ada review'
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
      padding: 2rem;
    }

    .card {
      background: white;
      border-radius: 12px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.08);
      border: 1px solid #e2e8f0;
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

    .card-header-title {
      font-size: 1.25rem;
      font-weight: 600;
      color: #1f2937;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .card-header-search {
      display: flex;
      gap: 0.5rem;
    }

    .card-header-filters {
      display: flex;
      gap: 0.75rem;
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
      min-width: 150px;
      background-color: white;
      cursor: pointer;
    }

    .search-input {
      min-width: 200px;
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

    /* Column styles */
    .col-no { width: 5%; text-align: center; }
    .col-penyewa { width: 15%; }
    .col-penyedia { width: 15%; }
    .col-id-transaksi { width: 10%; }
    .col-id-kostum { width: 10%; }
    .col-foto { width: 10%; text-align: center; }
    .col-rating { width: 10%; text-align: center; }
    .col-review { width: 25%; }
    .col-aksi { width: 10%; text-align: center; }

    .foto-kostum {
      width: 50px;
      height: 50px;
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
      max-width: 200px;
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
      position: absolute;
      top: 100%;
      right: 0;
      background: white;
      border: 1px solid #e2e8f0;
      border-radius: 8px;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
      min-width: 300px;
      max-height: 400px;
      overflow-y: auto;
      display: none;
    }

    .notification-header {
      padding: 16px;
      border-bottom: 1px solid #e2e8f0;
      background-color: #f8fafc;
      font-weight: 600;
      color: #374151;
    }

    .notification-item {
      padding: 12px 16px;
      border-bottom: 1px solid #e2e8f0;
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
      }
      
      .rating-table {
        font-size: 0.875rem;
      }
      
      .col-review {
        max-width: 150px;
      }
      
      .review-text {
        max-width: 120px;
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
        <div class="navbar-item" id="notification-dropdown">
          <a href="#" onclick="toggleNotifications(event)">
            <span class="icon" style="position: relative;">
              🔔
              <?php if (count($notifications) > 0): ?>
              <span class="notification-badge"><?php echo count($notifications); ?></span>
              <?php endif; ?>
            </span>
          </a>
          <div id="notification-menu">
            <div class="notification-header">
              Notifikasi Baru
            </div>
            <?php if (count($notifications) > 0): ?>
              <?php foreach ($notifications as $notification): ?>
              <div class="notification-item">
                <div class="notification-message"><?php echo htmlspecialchars($notification['message']); ?></div>
                <div class="notification-time"><?php echo date('d M Y H:i', strtotime($notification['time'])); ?></div>
              </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="notification-empty">
                <span>Tidak ada notifikasi baru</span>
              </div>
            <?php endif; ?>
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
              <input class="input" type="text" placeholder="Cari rating/review..." id="searchInput">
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
                      <button class="btn-blokir" onclick="blokirPenyedia('<?php echo htmlspecialchars($data['penyedia']); ?>')">
                        Blokir Penyedia
                      </button>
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
    function toggleNotifications(event) {
      event.preventDefault();
      const menu = document.getElementById('notification-menu');
      menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
    }

    // Close notification dropdown when clicking outside
    document.addEventListener('click', function(event) {
      const dropdown = document.getElementById('notification-dropdown');
      const menu = document.getElementById('notification-menu');
      if (!dropdown.contains(event.target)) {
        menu.style.display = 'none';
      }
    });

    // Combined filter functionality
    function applyFilters() {
      const searchValue = document.getElementById('searchInput').value.toLowerCase();
      const penyediaFilter = document.getElementById('penyediaFilter').value.toLowerCase();
      const ratingFilter = document.getElementById('ratingFilter').value;
      const tableRows = document.querySelectorAll('.rating-table tbody tr');
      
      let visibleRowNumber = 1; // Counter untuk nomor urut yang terlihat
      let totalVisible = 0; // Counter untuk total data yang terlihat
      
      tableRows.forEach(row => {
        const penyewa = row.querySelector('.col-penyewa').textContent.toLowerCase();
        const penyedia = row.querySelector('.col-penyedia').textContent.toLowerCase();
        const review = row.querySelector('.col-review').textContent.toLowerCase();
        const idTransaksi = row.querySelector('.col-id-transaksi').textContent.toLowerCase();
        const rating = row.querySelector('.rating-number').textContent.charAt(0); // Ambil angka rating
        
        // Filter berdasarkan search
        const matchSearch = searchValue === '' || 
                           penyewa.includes(searchValue) || 
                           penyedia.includes(searchValue) || 
                           review.includes(searchValue) ||
                           idTransaksi.includes(searchValue);
        
        // Filter berdasarkan penyedia
        const matchPenyedia = penyediaFilter === '' || penyedia.includes(penyediaFilter);
        
        // Filter berdasarkan rating
        const matchRating = ratingFilter === '' || rating === ratingFilter;
        
        // Tampilkan row jika semua filter cocok
        if (matchSearch && matchPenyedia && matchRating) {
          row.style.display = '';
          // Update nomor urut untuk row yang terlihat
          row.querySelector('.col-no').textContent = visibleRowNumber;
          visibleRowNumber++;
          totalVisible++;
        } else {
          row.style.display = 'none';
        }
      });
      
      // Update total count
      document.getElementById('totalCount').textContent = totalVisible;
    }

    // Event listeners untuk semua filter
    document.getElementById('searchInput').addEventListener('keyup', applyFilters);
    document.getElementById('penyediaFilter').addEventListener('change', applyFilters);
    document.getElementById('ratingFilter').addEventListener('change', applyFilters);
    
    // Reset semua filter
    document.getElementById('resetFilters').addEventListener('click', function() {
      document.getElementById('searchInput').value = '';
      document.getElementById('penyediaFilter').value = '';
      document.getElementById('ratingFilter').value = '';
      applyFilters();
    });

    function blokirPenyedia(penyedia) {
        if (confirm('Apakah Anda yakin ingin memblokir penyedia "' + penyedia + '"?')) {
            // Kirim request AJAX untuk blokir penyedia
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
                // Optional: refresh halaman atau update tampilan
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