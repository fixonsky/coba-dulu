<?php

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

header('Content-Type: application/json');
header('Cache-Control: no-cache, must-revalidate');

try {
    // Koneksi database
    $host = "localhost";
    $user = "root";
    $password = "password123";
    $database = "daftar_akun";
    $conn = new mysqli($host, $user, $password, $database);

    if ($conn->connect_error) {
        throw new Exception('Koneksi database gagal: ' . $conn->connect_error);
    }

    $conn->set_charset("utf8");

    $id_peminjaman = isset($_GET['id_peminjaman']) ? trim($_GET['id_peminjaman']) : '';
    $id_transaksi = isset($_GET['id_transaksi']) ? trim($_GET['id_transaksi']) : '';

    $debug_info = [];
    $debug_info[] = "Input ID Peminjaman: " . $id_peminjaman;
    $debug_info[] = "Input ID Transaksi: " . $id_transaksi;

    // Cek apakah ID ada di tabel peminjaman dulu
    $checkPeminjamanQuery = "SELECT COUNT(*) as count FROM peminjaman WHERE id_peminjaman = ?";
    $checkStmt = $conn->prepare($checkPeminjamanQuery);
    
    if (!empty($id_peminjaman) && is_numeric($id_peminjaman) && $checkStmt) {
        $checkStmt->bind_param("i", $id_peminjaman);
        $checkStmt->execute();
        $checkResult = $checkStmt->get_result();
        $checkRow = $checkResult->fetch_assoc();
        $existsInPeminjaman = $checkRow['count'] > 0;
        $checkStmt->close();
    } else {
        $existsInPeminjaman = false;
    }

    if ($existsInPeminjaman) {
        // QUERY UNTUK TABEL PEMINJAMAN (untuk file peminjaman.php)
        $sql = "SELECT 
                    p.id_peminjaman,
                    p.id_pesanan,
                    p.id_transaksi,
                    p.id_penyewa,
                    p.id_penyedia,
                    p.id_produk,
                    p.nama_penyewa,
                    p.nomor_hp,
                    p.nama_kostum,
                    p.size,
                    p.quantity,
                    p.tanggal_mulai,
                    p.tanggal_selesai,
                    p.jumlah_hari,
                    p.status_peminjaman,
                    p.bukti_pencairan_dana,
                    p.tanggal_diterima,
                    (SELECT 
                        DATE(SUBSTRING_INDEX(ti.tanggal_peminjaman, ',', 1))
                    FROM transaksi_items ti
                    WHERE ti.id_transaksi = p.id_transaksi 
                        AND ti.id_produk = p.id_produk
                    LIMIT 1
                    ) as tanggal_mulai_dari_transaksi,
                    -- Nama penyewa dari transaksi jika ada
                    CASE 
                        WHEN up.name IS NOT NULL 
                            AND up.name != '' 
                            AND up.name != '0' 
                        THEN up.name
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
                    -- Data kostum dari form_katalog
                    fk.foto_kostum,
                    fk.harga_sewa,
                    fk.jumlah_hari as jumlah_hari_produk,
                    -- Hitung total harga
                    COALESCE(
                        (p.quantity * p.jumlah_hari * COALESCE(fk.harga_sewa, 50000)),
                        (p.quantity * 50000)
                    ) as total_harga
                FROM peminjaman p
                LEFT JOIN transaksi t ON p.id_transaksi = t.id_transaksi
                LEFT JOIN user_profiles up ON p.id_penyewa = up.user_id
                LEFT JOIN form_katalog fk ON p.id_produk = fk.id
                LEFT JOIN data_toko dt ON fk.id_user = dt.id_user
                WHERE p.id_peminjaman = ?";
                
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Query preparation failed: ' . $conn->error);
        }
        
        $stmt->bind_param("i", $id_peminjaman);
        $debug_info[] = "Query untuk tabel peminjaman dengan id_peminjaman = " . $id_peminjaman;
        
    } else {
        // QUERY UNTUK TABEL PEMINJAMAN_AKTIF (untuk file peminjaman_aktif.php)
        $sql = "SELECT 
                    pa.id_peminjaman_aktif as id_peminjaman,
                    pa.id_pesanan,
                    pa.id_transaksi,
                    pa.id_penyewa,
                    pa.id_penyedia,
                    NULL as id_produk,
                    NULL as nama_penyewa,
                    pa.nomor_hp,
                    pa.nama_kostum,
                    pa.size,
                    pa.quantity,
                    pa.tanggal_mulai,
                    pa.tanggal_selesai,
                    pa.jumlah_hari,
                    pa.status_peminjaman,
                    NULL as bukti_pencairan_dana,
                    pa.tanggal_diterima,
                    pa.bukti,
                    pa.keterangan,
                    (SELECT 
                        DATE(TRIM(SUBSTRING_INDEX(ti.tanggal_peminjaman, ',', 1)))
                    FROM transaksi_items ti
                    WHERE ti.id_transaksi = pa.id_transaksi 
                    LIMIT 1
                    ) as tanggal_mulai_dari_transaksi,
                    (SELECT 
                        DATE(TRIM(SUBSTRING_INDEX(ti.tanggal_peminjaman, ',', -1)))
                    FROM transaksi_items ti
                    WHERE ti.id_transaksi = pa.id_transaksi 
                    LIMIT 1
                    ) as tanggal_selesai_dari_transaksi,

                    -- Nama penyewa dari user_profiles atau transaksi
                    CASE 
                        WHEN up.name IS NOT NULL AND up.name != '' AND up.name != '0'
                        THEN up.name
                        WHEN t.nama_lengkap IS NOT NULL AND t.nama_lengkap != '' 
                        THEN t.nama_lengkap
                        WHEN up.username IS NOT NULL AND up.username != '' 
                        THEN up.username
                        ELSE CONCAT('User-', pa.id_penyewa)
                    END AS nama_penyewa_asli,
                    -- Username penyewa
                    CASE 
                        WHEN up.username IS NOT NULL AND up.username != '' 
                        THEN CONCAT('@', up.username)
                        WHEN t.nama_lengkap IS NOT NULL AND t.nama_lengkap != '' 
                        THEN CONCAT('@', REPLACE(LOWER(t.nama_lengkap), ' ', ''))
                        ELSE CONCAT('@user', pa.id_penyewa)
                    END AS username_penyewa,
                    -- Nama penyedia dari data_toko
                    COALESCE(
                        dt.name,
                        dt.username,
                        CONCAT('Provider-', pa.id_penyedia)
                    ) as penyedia,
                    -- Data kostum dari form_katalog berdasarkan nama
                    fk.foto_kostum,
                    fk.harga_sewa,
                    fk.jumlah_hari as jumlah_hari_produk,
                    -- Total dari field total atau hitung ulang
                    COALESCE(
                        CAST(REPLACE(pa.total, ',', '') AS UNSIGNED),
                        COALESCE(ti.subtotal, 
                            (pa.quantity * pa.jumlah_hari * COALESCE(fk.harga_sewa, 50000)),
                            (pa.quantity * 50000)
                        )
                    ) as total_harga
                FROM peminjaman_aktif pa
                LEFT JOIN transaksi t ON pa.id_transaksi = t.id_transaksi
                LEFT JOIN user_profiles up ON pa.id_penyewa = up.user_id
                LEFT JOIN data_toko dt ON pa.id_penyedia = dt.id_user
                LEFT JOIN form_katalog fk ON fk.judul_post = pa.nama_kostum
                LEFT JOIN transaksi_items ti ON pa.id_transaksi = ti.id_transaksi AND pa.id_pesanan = ti.id_pesanan
                WHERE pa.id_peminjaman_aktif = ?";
                
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Query preparation failed: ' . $conn->error);
        }
        
        $stmt->bind_param("i", $id_peminjaman);
        $debug_info[] = "Query untuk tabel peminjaman_aktif dengan id_peminjaman_aktif = " . $id_peminjaman;
    }

    $stmt->execute();
    $result = $stmt->get_result();
    
    $debug_info[] = "Query berhasil, rows: " . $result->num_rows;
    
    if ($result->num_rows === 0) {
        throw new Exception('Data peminjaman dengan ID ' . $id_peminjaman . ' tidak ditemukan');
    }

    $row = $result->fetch_assoc();
    
    // Proses foto kostum
    $foto_path = 'images/no-image.png'; // default
    if (!empty($row['foto_kostum'])) {
        $foto_array = explode(',', $row['foto_kostum']);
        $foto_filename = trim($foto_array[0]);
        
        // Cek berbagai kemungkinan path foto
        $possible_paths = [
            'bibong/foto_kostum/' . $foto_filename,
            'indexuser/uploads/' . $foto_filename,
            'uploads/' . $foto_filename,
            $foto_filename
        ];
        
        $foto_found = false;
        foreach ($possible_paths as $path) {
            $full_path = __DIR__ . '/' . $path;
            if (file_exists($full_path)) {
                $foto_path = $path;
                $foto_found = true;
                $debug_info[] = "File foto ditemukan: " . $path;
                break;
            }
        }
        
        if (!$foto_found) {
            $debug_info[] = "File foto tidak ditemukan untuk: " . $foto_filename;
            $foto_path = 'images/no-image.png';
        }
    }

    $kostum = [
        'id_peminjaman' => (int)$row['id_peminjaman'],
        'id_pesanan' => (int)$row['id_pesanan'],
        'id_transaksi' => $row['id_transaksi'],
        'id_produk' => isset($row['id_produk']) ? (int)$row['id_produk'] : null,
        'nama_kostum' => $row['nama_kostum'] ?? 'Nama tidak tersedia',
        'size' => $row['size'] ?? '-',
        'quantity' => (int)$row['quantity'],
        'foto' => $foto_path,
        'nama_penyewa' => $row['nama_penyewa_asli'],
        'username_penyewa' => $row['username_penyewa'],
        'nomor_hp' => $row['nomor_hp'] ?? '-',
        'penyedia' => $row['penyedia'] ?? 'Unknown',
        'tanggal_mulai' => $row['tanggal_mulai_dari_transaksi'] ?? $row['tanggal_mulai'],
        'tanggal_selesai' => $row['tanggal_selesai_dari_transaksi'] ?? $row['tanggal_selesai'],
        'jumlah_hari' => (int)$row['jumlah_hari'],
        'jumlah_hari_produk' => (int)($row['jumlah_hari_produk'] ?? 1),
        'harga_sewa' => (float)($row['harga_sewa'] ?? 0),
        'total_harga' => (float)$row['total_harga'],
        'status_peminjaman' => $row['status_peminjaman'],
        'bukti_pencairan_dana' => $row['bukti_pencairan_dana'] ?? null,
        'tanggal_diterima' => $row['tanggal_diterima'],
        // Field khusus peminjaman_aktif
        'bukti' => isset($row['bukti']) ? $row['bukti'] : null,
        'keterangan' => isset($row['keterangan']) ? $row['keterangan'] : null
    ];

    $stmt->close();
    $conn->close();

    // Return response
    echo json_encode([
        'success' => true,
        'kostum' => $kostum,
        'debug_info' => $debug_info
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_code' => $e->getCode(),
        'debug_info' => [
            'id_peminjaman' => isset($id_peminjaman) ? $id_peminjaman : 'tidak ada',
            'id_transaksi' => isset($id_transaksi) ? $id_transaksi : 'tidak ada',
            'error_line' => $e->getLine(),
            'error_file' => $e->getFile()
        ]
    ], JSON_UNESCAPED_UNICODE);
}

?>