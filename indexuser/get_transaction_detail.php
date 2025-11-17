<?php
session_name('penyewa_session');
session_start();
require_once 'db_connection.php';

if (!isset($_SESSION['id_user']) || !isset($_GET['id_transaksi']) || !isset($_GET['id_provider']) || !isset($_GET['id_item'])) {
    echo '<div class="text-center" style="padding: 50px; color: #dc3545;"><i class="fa fa-exclamation-triangle fa-2x"></i><p style="margin-top: 15px;">Data tidak valid</p></div>';
    exit();
}

$conn = getDBConnection();
$transaction_id = $_GET['id_transaksi'];
$provider_id = $_GET['id_provider'];
$item_id = $_GET['id_item']; 
$user_id = $_SESSION['id_user'];

// Get transaction and product details
$query = "SELECT 
    t.id_transaksi,
    t.tanggal_transaksi,
    t.nama_lengkap,
    t.nomor_hp,
    t.email,
    t.alamat,
    t.user_bank,
    t.user_account_number,
    t.status_validasi,
    fc.judul_post,
    fc.kategori,
    fc.series,
    fc.karakter,
    fc.ukuran,
    fc.gender,
    fc.harga_sewa,
    fc.jumlah_hari,
    fc.deskripsi,
    fc.kebijakan_penyewaan,
    fc.foto_kostum,
    ti.quantity,
    ti.size,
    ti.subtotal,
    ti.tanggal_peminjaman,
    dt.name as penyedia
FROM transaksi t
JOIN transaksi_items ti ON t.id_transaksi = ti.id_transaksi
JOIN form_katalog fc ON ti.id_produk = fc.id
JOIN data_toko dt ON fc.id_user = dt.id_user
WHERE t.id_transaksi = ? AND t.id_user = ? AND dt.id_user = ? AND ti.id_item = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param("iiii", $transaction_id, $user_id, $provider_id, $item_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows == 0) {
    echo '<div class="text-center" style="padding: 50px; color: #dc3545;"><i class="fa fa-exclamation-triangle fa-2x"></i><p style="margin-top: 15px;">Data transaksi tidak ditemukan</p></div>';
    exit();
}

$item = $result->fetch_assoc();

if (!$item) {
    echo '<div class="text-center" style="padding: 50px; color: #dc3545;"><i class="fa fa-exclamation-triangle fa-2x"></i><p style="margin-top: 15px;">Data item tidak ditemukan</p></div>';
    exit();
}

$transaction_info = [
    'id_transaksi' => $item['id_transaksi'],
    'tanggal_transaksi' => $item['tanggal_transaksi'],
    'nama_lengkap' => $item['nama_lengkap'],
    'nomor_hp' => $item['nomor_hp'],
    'email' => $item['email'],
    'alamat' => $item['alamat'],
    'user_bank' => $item['user_bank'],
    'user_account_number' => $item['user_account_number'],
    'status_validasi' => $item['status_validasi'],
    'penyedia' => $item['penyedia']
];

$total_harga = $item['subtotal'];
?>

<div style="max-height: 70vh; overflow-y: auto;">
    <!-- Transaction Info Header -->
    <div style="background: #f8f9fa; padding: 25px 30px; border-bottom: 1px solid #e9ecef;">
        <div class="row">
            <div class="col-md-6">
                <h5 style="color: #495057; margin-bottom: 15px; font-weight: 600;">
                    <i class="fa fa-receipt" style="color: #667eea; margin-right: 8px;"></i>Informasi Transaksi
                </h5>
                <p style="margin-bottom: 8px;"><strong>ID Transaksi:</strong> #<?php echo htmlspecialchars($transaction_info['id_transaksi']); ?></p>
                <p style="margin-bottom: 8px;"><strong>Tanggal:</strong> <?php echo date('d/m/Y H:i', strtotime($transaction_info['tanggal_transaksi'])); ?></p>
                <p style="margin-bottom: 8px;"><strong>Penyedia:</strong> <?php echo htmlspecialchars($transaction_info['penyedia']); ?></p>
                <p style="margin-bottom: 0;"><strong>Status:</strong> 
                    <span class="badge badge-<?php echo $transaction_info['status_validasi'] == 'approved' ? 'success' : ($transaction_info['status_validasi'] == 'rejected' ? 'danger' : 'warning'); ?>" style="padding: 5px 12px; font-size: 12px;">
                        <?php echo ucfirst($transaction_info['status_validasi']); ?>
                    </span>
                </p>
            </div>
            <div class="col-md-6">
                <h5 style="color: #495057; margin-bottom: 15px; font-weight: 600;">
                    <i class="fa fa-user" style="color: #667eea; margin-right: 8px;"></i>Informasi Penyewa
                </h5>
                <p style="margin-bottom: 8px;"><strong>Nama:</strong> <?php echo htmlspecialchars($transaction_info['nama_lengkap']); ?></p>
                <p style="margin-bottom: 8px;"><strong>Email:</strong> <?php echo htmlspecialchars($transaction_info['email']); ?></p>
                <p style="margin-bottom: 8px;"><strong>No. HP:</strong> <?php echo htmlspecialchars($transaction_info['nomor_hp']); ?></p>
                <p style="margin-bottom: 0;"><strong>Alamat:</strong> <?php echo htmlspecialchars($transaction_info['alamat']); ?></p>
            </div>
        </div>
    </div>

    <!-- Items List -->
    <div style="padding: 25px 30px;">
        <h5 style="color: #495057; margin-bottom: 20px; font-weight: 600;">
            <i class="fa fa-shopping-bag" style="color: #667eea; margin-right: 8px;"></i>Detail Kostum yang Disewa
        </h5>
        
        <?php 
        $foto_utama = explode(',', $item['foto_kostum'])[0];
        $tanggal_sewa = !empty($item['tanggal_peminjaman']) ? explode(',', $item['tanggal_peminjaman']) : [];
        ?>
        <div class="card" style="border: 1px solid #e9ecef; border-radius: 10px; margin-bottom: 20px; overflow: hidden; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
            <div class="row no-gutters">
                <div class="col-md-4">
                    <div style="padding: 20px; display: flex; align-items: center; justify-content: center; background: #f8f9fa; height: 100%; min-height: 200px;">
                        <img src="../bibong/foto_kostum/<?php echo htmlspecialchars($foto_utama); ?>" 
                            class="card-img" 
                            style="max-width: 100%; height: auto; object-fit: contain; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1);"
                            onerror="this.onerror=null; this.src='images/default-product.jpg';"
                            alt="Kostum">
                    </div>
                </div>
                <div class="col-md-8">
                    <div class="card-body" style="padding: 25px;">
                        <h5 class="card-title" style="color: #495057; margin-bottom: 15px; font-weight: 600;">
                            <?php echo htmlspecialchars($item['judul_post']); ?>
                        </h5>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <p style="margin-bottom: 8px;"><strong>Kategori:</strong> <?php echo htmlspecialchars($item['kategori']); ?></p>
                                <p style="margin-bottom: 8px;"><strong>Series:</strong> <?php echo htmlspecialchars($item['series'] ?? '-'); ?></p>
                                <p style="margin-bottom: 8px;"><strong>Karakter:</strong> <?php echo htmlspecialchars($item['karakter'] ?? '-'); ?></p>
                                <p style="margin-bottom: 8px;"><strong>Ukuran Tersedia:</strong> <?php echo htmlspecialchars($item['ukuran']); ?></p>
                                <p style="margin-bottom: 8px;"><strong>Ukuran Dipilih:</strong> 
                                    <span class="badge badge-secondary" style="padding: 4px 8px; font-size: 11px;">
                                        <?php echo htmlspecialchars($item['size'] ?? 'Tidak dipilih'); ?>
                                    </span>
                                </p>
                            </div>
                            <div class="col-md-6">
                                <p style="margin-bottom: 8px;"><strong>Gender:</strong> <?php echo htmlspecialchars($item['gender']); ?></p>
                                <p style="margin-bottom: 8px;"><strong>Harga Sewa:</strong> 
                                    <span style="color: #28a745; font-weight: 600;">Rp <?php echo number_format($item['harga_sewa'], 0, ',', '.'); ?></span>
                                </p>
                                <p style="margin-bottom: 8px;"><strong>Jumlah Hari:</strong> <?php echo $item['jumlah_hari']; ?> hari</p>
                                <p style="margin-bottom: 8px;"><strong>Quantity:</strong> <?php echo $item['quantity']; ?></p>
                                <p style="margin-bottom: 8px;"><strong>Subtotal:</strong> 
                                    <span style="color: #28a745; font-weight: 600; font-size: 16px;">Rp <?php echo number_format($item['subtotal'], 0, ',', '.'); ?></span>
                                </p>
                            </div>
                        </div>
                        
                        <?php if (!empty($tanggal_sewa)): ?>
                        <div style="margin-top: 15px; padding: 15px; background: #e3f2fd; border-radius: 8px; border-left: 4px solid #2196f3;">
                            <strong style="color: #1976d2; display: block; margin-bottom: 10px;">
                                <i class="fa fa-calendar" style="margin-right: 5px;"></i>Tanggal Penyewaan:
                            </strong>
                            <div style="display: flex; flex-wrap: wrap; gap: 5px;">
                                <?php foreach ($tanggal_sewa as $tanggal): ?>
                                    <span class="badge badge-info" style="padding: 5px 10px; font-size: 11px; margin: 2px;">
                                        <?php echo date('d/m/Y', strtotime(trim($tanggal))); ?>
                                    </span>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Payment Info -->
        <div class="card" style="border: 1px solid #e9ecef; border-radius: 10px; overflow: hidden; background: #f8f9fa;">
            <div class="card-body" style="padding: 25px;">
                <h5 style="color: #495057; margin-bottom: 15px; font-weight: 600;">
                    <i class="fa fa-credit-card" style="color: #667eea; margin-right: 8px;"></i>Informasi Pembayaran
                </h5>
                <div class="row">
                    <div class="col-md-6">
                        <p style="margin-bottom: 8px;"><strong>Bank Pengirim:</strong> <?php echo htmlspecialchars($transaction_info['user_bank']); ?></p>
                        <p style="margin-bottom: 0;"><strong>No. Rekening:</strong> <?php echo htmlspecialchars($transaction_info['user_account_number']); ?></p>
                    </div>
                    <div class="col-md-6 text-right">
                        <p style="margin-bottom: 8px; font-size: 18px;"><strong>Total Pembayaran:</strong></p>
                        <p style="margin-bottom: 0; font-size: 24px; color: #28a745; font-weight: bold;">
                            Rp <?php echo number_format($total_harga, 0, ',', '.'); ?>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>