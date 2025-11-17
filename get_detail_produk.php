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

    $id_transaksi = isset($_GET['id_transaksi']) ? trim($_GET['id_transaksi']) : '';

    if (empty($id_transaksi)) {
        throw new Exception('ID transaksi tidak valid atau kosong: ' . $id_transaksi);
    }

    $isNewFormat = preg_match('/^[A-Z]{3}[0-9]{3}$/', $id_transaksi); // Format ABC123
    $isOldFormat = is_numeric($id_transaksi) && $id_transaksi !== '0'; // Format angka (bukan 0)

    $products = [];
    $debug_info = [];
    $debug_info[] = "Input ID Transaksi: " . $id_transaksi;
    $debug_info[] = "Format detected: " . ($isNewFormat ? 'New (ABC123)' : ($isOldFormat ? 'Old (numeric)' : 'Invalid'));

    if ($isNewFormat) {
        // QUERY UNTUK FORMAT BARU (ID transaksi string format ABC123)
        $sql = "SELECT 
                ti.id_produk as id_kostum,
                fk.foto_kostum as foto,
                fk.judul_post as nama_kostum,
                ti.quantity as jumlah,
                ti.subtotal as total,
                ti.tanggal_peminjaman as durasi,
                ti.harga_satuan,
                ti.size as size, 
                fk.harga_sewa,
                fk.jumlah_hari,
                fk.id_user,
                dt.name as penyedia,
                dt.username as username_toko,
                ROUND(fk.harga_sewa / fk.jumlah_hari, 0) as harga_per_hari,
                t.id_user as user_transaksi,
                'transaksi_items' as source
            FROM transaksi_items ti
            INNER JOIN transaksi t ON ti.id_transaksi = t.id_transaksi
            INNER JOIN form_katalog fk ON ti.id_produk = fk.id
            INNER JOIN data_toko dt ON fk.id_user = dt.id_user
            WHERE ti.id_transaksi = ?
            ORDER BY ti.id_item";
    
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $id_transaksi);
        
    } elseif ($isOldFormat) {
        // QUERY UNTUK FORMAT LAMA (ID transaksi numeric, ambil dari tabel peminjaman)
        $sql = "SELECT 
                p.id_produk as id_kostum,
                fk.foto_kostum as foto,
                fk.judul_post as nama_kostum,
                p.quantity as jumlah,
                (p.quantity * p.jumlah_hari * COALESCE(fk.harga_sewa, 50000)) as total,
                CONCAT(p.tanggal_mulai, ' s/d ', p.tanggal_selesai, ' (', p.jumlah_hari, ' hari)') as durasi,
                COALESCE(fk.harga_sewa, 50000) as harga_satuan,
                p.size as size,
                fk.harga_sewa,
                fk.jumlah_hari,
                fk.id_user,
                dt.name as penyedia,
                dt.username as username_toko,
                ROUND(COALESCE(fk.harga_sewa, 50000) / COALESCE(fk.jumlah_hari, 1), 0) as harga_per_hari,
                p.id_penyewa as user_transaksi,
                'peminjaman' as source
            FROM peminjaman p
            INNER JOIN form_katalog fk ON p.id_produk = fk.id
            INNER JOIN data_toko dt ON fk.id_user = dt.id_user
            WHERE p.id_transaksi = ?
            ORDER BY p.id_peminjaman";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $id_transaksi); // Tetap string karena kolom VARCHAR
        
    } else {
        throw new Exception('Format ID transaksi tidak valid: ' . $id_transaksi);
    }

    if (!$stmt) {
        throw new Exception('Query preparation failed: ' . $conn->error);
    }

    $stmt->execute();
    $result = $stmt->get_result();
    
    $debug_info[] = "Query berhasil, rows: " . $result->num_rows;
    
    while ($row = $result->fetch_assoc()) {
        // Proses foto
        $foto_path = 'images/no-image.png'; // default
        if (!empty($row['foto'])) {
            $foto_array = explode(',', $row['foto']);
            $foto_filename = trim($foto_array[0]);
            
            // Path yang benar untuk foto kostum di folder bibong/foto_kostum
            $foto_path = 'bibong/foto_kostum/' . $foto_filename;
            
            // Cek apakah file ada, jika tidak gunakan default
            $full_path = __DIR__ . '/' . $foto_path;
            if (!file_exists($full_path)) {
                $debug_info[] = "File foto tidak ditemukan: " . $full_path;
                $foto_path = 'images/no-image.png';
            } else {
                $debug_info[] = "File foto ditemukan: " . $foto_path;
            }
        }

        // Format durasi dari tanggal_peminjaman
        $durasi_text = 'Tidak ada tanggal';
        $jumlah_hari = 0;
        if (!empty($row['durasi'])) {
            $dates = explode(',', $row['durasi']);
            $valid_dates = array_filter($dates, function($date) {
                return !empty(trim($date));
            });
            $jumlah_hari = count($valid_dates);
            
            if ($jumlah_hari > 1) {
                $first_date = date('d M', strtotime(trim($valid_dates[0])));
                $last_date = date('d M Y', strtotime(trim($valid_dates[$jumlah_hari - 1])));
                $durasi_text = $first_date . ' - ' . $last_date . ' (' . $jumlah_hari . ' hari)';
            } elseif ($jumlah_hari == 1) {
                $durasi_text = date('d M Y', strtotime(trim($valid_dates[0]))) . ' (1 hari)';
            }
        }

        // Hitung total jika belum ada
        $total = (float)($row['total'] ?? 0);
        if ($total <= 0) {
            $harga_per_hari = (float)($row['harga_per_hari'] ?? 0);
            $jumlah = (int)($row['jumlah'] ?? 1);
            $total = $harga_per_hari * $jumlah * max($jumlah_hari, 1);
        }

        $debug_info[] = "Product ID: {$row['id_kostum']}, Size: {$row['size']}, User: {$row['user_transaksi']}";

        $products[] = [
            'id_kostum' => (int)$row['id_kostum'],
            'foto' => $foto_path,
            'nama_kostum' => $row['nama_kostum'] ?? 'Nama tidak tersedia',
            'size' => $row['size'] ?? 'Tidak ada size',
            'penyedia' => $row['penyedia'] ?? 'Unknown',
            'username_toko' => $row['username_toko'] ?? '',
            'harga_per_hari' => (float)($row['harga_per_hari'] ?? 0),
            'durasi' => $durasi_text,
            'jumlah' => (int)($row['jumlah'] ?? 1),
            'total' => $total,
            'harga_sewa' => (float)($row['harga_sewa'] ?? 0),
            'jumlah_hari_produk' => (int)($row['jumlah_hari'] ?? 1),
            'tanggal_peminjaman_raw' => $row['durasi'] ?? ''
        ];
    }

    $stmt->close();
    $conn->close();

    if (empty($products)) {
        throw new Exception('Tidak ada produk ditemukan untuk transaksi ini');
    }

    // Return success response
    echo json_encode([
        'success' => true,
        'products' => $products,
        'total_items' => count($products),
        'id_transaksi' => $id_transaksi,
        'debug_info' => $debug_info
    ], JSON_UNESCAPED_UNICODE);

} catch (Exception $e) {
    // Return error response
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage(),
        'error_code' => $e->getCode(),
        'debug_info' => [
            'id_transaksi' => isset($id_transaksi) ? $id_transaksi : 'tidak ada',
            'error_line' => $e->getLine(),
            'error_file' => $e->getFile()
        ]
    ], JSON_UNESCAPED_UNICODE);
}

function processProductRow($row, $source = 'unknown') {
    // Menentukan foto path yang benar
    $foto_path = 'images/no-image.png'; // default
    
    if (!empty($row['foto_kostum'])) {
        $foto_array = explode(',', $row['foto_kostum']);
        $foto_filename = trim($foto_array[0]);
        
        // Coba berbagai kemungkinan path untuk foto kostum
        $possible_paths = [
            'bibong/foto_kostum/' . $foto_filename,
            'indexuser/foto_kostum/' . $foto_filename,
            'foto_kostum/' . $foto_filename,
            $foto_filename
        ];
        
        // Pilih path yang file-nya ada
        foreach ($possible_paths as $path) {
            if (file_exists($path)) {
                $foto_path = $path;
                break;
            }
        }
        
        // Jika tidak ada yang ditemukan, gunakan yang pertama
        if ($foto_path === 'images/no-image.png') {
            $foto_path = $possible_paths[0];
        }
        
    } elseif (!empty($row['foto_path'])) {
        $foto_path = $row['foto_path'];
        // Pastikan path relatif yang benar
        if (!preg_match('/^(https?:\/\/|\/|\.\.?\/)/', $foto_path)) {
            $foto_path = 'indexuser/' . $foto_path;
        }
    }
    
    // Nama kostum dengan fallback
    $nama_kostum = $row['nama_kostum_katalog'] ?? $row['nama_kostum'] ?? 'Nama tidak tersedia';
    
    // Hitung durasi dari tanggal_peminjaman jika ada
    $durasi = 1;
    if (!empty($row['tanggal_peminjaman'])) {
        $dates = explode(',', $row['tanggal_peminjaman']);
        $validDates = array_filter($dates, function($date) {
            return !empty(trim($date));
        });
        $durasi = count($validDates);
    } else {
        $durasi = $row['durasi'] ?? $row['jumlah_hari'] ?? 1;
    }

    if ($durasi <= 0) $durasi = 1;
    
    // Hitung subtotal jika belum ada
    $subtotal = $row['subtotal'] ?? 0;
    if ($subtotal <= 0) {
        $harga = $row['harga_sewa'] ?? $row['harga_satuan'] ?? 50000;
        $quantity = $row['quantity'] ?? 1;
        $subtotal = $harga * $quantity * $durasi;
    }
    
    // Status untuk peminjaman
    $status = '';
    if ($source === 'peminjaman') {
        $status = $row['status_peminjaman'] ?? 'sedang_berjalan';
    } elseif ($source === 'pesanan') {
        $status = $row['status'] ?? 'approved';
    }
    
    return [
        'id_kostum' => (int)($row['id_kostum'] ?? $row['id_produk'] ?? 0),
        'foto_path' => $foto_path,
        'nama_kostum' => $nama_kostum,
        'size' => trim($row['size'] ?? '-'),
        'penyedia' => $row['penyedia'] ?? 'Unknown',
        'harga_sewa' => (float)($row['harga_sewa'] ?? $row['harga_satuan'] ?? 50000),
        'durasi' => (int)$durasi,
        'quantity' => (int)($row['quantity'] ?? 1),
        'subtotal' => (float)$subtotal,
        'tanggal_peminjaman' => $row['tanggal_peminjaman'] ?? '',
        'tanggal_mulai' => $row['tanggal_mulai'] ?? '',
        'tanggal_selesai' => $row['tanggal_selesai'] ?? '',
        'status' => $status,
        'source' => $source
    ];
}

?>