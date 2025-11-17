<?php

session_name('penyewa_session');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in
if (!isset($_SESSION['id_user'])) {
    echo '<div class="alert alert-danger">Akses ditolak. Silakan login terlebih dahulu.</div>';
    exit();
}

require_once 'db_connection.php';

if (!isset($_GET['id_transaksi'])) {
    echo '<div class="alert alert-danger">ID transaksi tidak ditemukan.</div>';
    exit;
}

$id_transaksi = $_GET['id_transaksi'];
$refund_id = isset($_GET['refund_id']) ? (int)$_GET['refund_id'] : 0;
$user_id = $_SESSION['id_user'];

try {
    $conn = getDBConnection();

    // Query yang diperbaiki - hapus kolom yang bermasalah
    $query = "SELECT 
        r.id as refund_id,
        r.bukti_refund_path as refund_proof,
        r.catatan_refund as refund_notes,
        r.tanggal_refund as refund_date,
        r.status_refund,
        r.id_produk,
        r.id_pesanan,
        r.id_penyedia,
        t.nama_lengkap,
        t.total_harga,
        fc.judul_post as nama_produk,
        dt.name as provider_name,
        rr.reason as rejection_reason
    FROM refunds r
    LEFT JOIN transaksi t ON r.id_transaksi = t.id_transaksi
    LEFT JOIN form_katalog fc ON r.id_produk = fc.id
    LEFT JOIN data_toko dt ON r.id_penyedia = dt.id_user
    LEFT JOIN rejection_reasons rr ON r.id_transaksi = rr.id_transaksi 
        AND r.id_pesanan = rr.id_pesanan 
        AND r.id_produk = rr.id_produk
    WHERE r.id_transaksi = ? AND t.id_user = ?";

    // Jika ada refund_id spesifik dan valid, tambahkan ke query
    if ($refund_id > 0) {
        $query .= " AND r.id = ?";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("sii", $id_transaksi, $user_id, $refund_id);
    } else {
        // Ambil refund terbaru dengan prioritas completed, lalu processed
        $query .= " ORDER BY 
            CASE WHEN r.status_refund = 'completed' THEN 1 ELSE 2 END,
            r.tanggal_refund DESC 
            LIMIT 1";
        $stmt = $conn->prepare($query);
        if (!$stmt) {
            throw new Exception("Prepare failed: " . $conn->error);
        }
        $stmt->bind_param("si", $id_transaksi, $user_id);
    }

    if (!$stmt->execute()) {
        throw new Exception("Execute failed: " . $stmt->error);
    }

    $result = $stmt->get_result();
    $refund = $result->fetch_assoc();

    if ($refund):
?>
<div class="container-fluid">
    <div class="row">
        <div class="col-md-6">
            <h6 class="text-primary"><i class="fa fa-info-circle"></i> Informasi Transaksi</h6>
            <table class="table table-sm">
                <tr>
                    <td><strong>ID Transaksi:</strong></td>
                    <td><?php echo htmlspecialchars($id_transaksi); ?></td>
                </tr>
                <tr>
                    <td><strong>Nama Penyewa:</strong></td>
                    <td><?php echo htmlspecialchars($refund['nama_lengkap'] ?? 'N/A'); ?></td>
                </tr>
                <tr>
                    <td><strong>Nama Produk:</strong></td>
                    <td><?php echo htmlspecialchars($refund['nama_produk'] ?? 'N/A'); ?></td>
                </tr>
                <tr>
                    <td><strong>Penyedia:</strong></td>
                    <td><?php echo htmlspecialchars($refund['provider_name'] ?? 'N/A'); ?></td>
                </tr>
                <?php if (!empty($refund['total_harga'])): ?>
                <tr>
                    <td><strong>Total Harga:</strong></td>
                    <td class="text-success"><strong>Rp <?php echo number_format($refund['total_harga'], 0, ',', '.'); ?></strong></td>
                </tr>
                <?php endif; ?>
            </table>
        </div>
        
        <div class="col-md-6">
            <h6 class="text-primary"><i class="fa fa-money"></i> Informasi Refund</h6>
            <table class="table table-sm">
                <tr>
                    <td><strong>Status Refund:</strong></td>
                    <td>
                        <span class="badge badge-<?php echo $refund['status_refund'] == 'completed' ? 'success' : 'warning'; ?>">
                            <?php echo $refund['status_refund'] == 'completed' ? 'Selesai' : 'Diproses'; ?>
                        </span>
                    </td>
                </tr>
                <tr>
                    <td><strong>Tanggal Refund:</strong></td>
                    <td><?php echo date('d/m/Y H:i', strtotime($refund['refund_date'])); ?></td>
                </tr>
            </table>
        </div>
    </div>
    
    <?php if (!empty($refund['rejection_reason'])): ?>
    <div class="row mt-3">
        <div class="col-12">
            <h6 class="text-danger"><i class="fa fa-exclamation-triangle"></i> Alasan Penolakan</h6>
            <div class="alert alert-warning">
                <?php echo nl2br(htmlspecialchars($refund['rejection_reason'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (!empty($refund['refund_notes'])): ?>
    <div class="row mt-3">
        <div class="col-12">
            <h6 class="text-primary"><i class="fa fa-comment"></i> Catatan Refund</h6>
            <div class="alert alert-info">
                <?php echo nl2br(htmlspecialchars($refund['refund_notes'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <?php if (!empty($refund['refund_proof'])): ?>
    <div class="row mt-3">
        <div class="col-12">
            <h6 class="text-success"><i class="fa fa-image"></i> Bukti Transfer Refund</h6>
            <div class="text-center">
                <?php 
                // Coba beberapa path yang mungkin
                $possiblePaths = [
                    '../' . $refund['refund_proof'],
                    $refund['refund_proof'],
                    '../uploads/' . basename($refund['refund_proof']),
                    'uploads/' . basename($refund['refund_proof'])
                ];
                
                $imagePath = null;
                foreach ($possiblePaths as $path) {
                    if (file_exists($path)) {
                        $imagePath = $path;
                        break;
                    }
                }
                
                if ($imagePath):
                ?>
                    <img src="<?php echo htmlspecialchars($imagePath); ?>" 
                         alt="Bukti Refund" 
                         class="img-fluid" 
                         style="max-height: 400px; max-width: 100%; border-radius: 8px; box-shadow: 0 4px 8px rgba(0,0,0,0.1); cursor: pointer;"
                         onclick="window.open('<?php echo htmlspecialchars($imagePath); ?>', '_blank')">
                    <p class="text-muted mt-2"><small><i class="fa fa-search-plus"></i> Klik gambar untuk memperbesar</small></p>
                <?php else: ?>
                    <div class="alert alert-warning">
                        <i class="fa fa-exclamation-triangle"></i> File bukti refund tidak ditemukan di server
                        <br><small>Path: <?php echo htmlspecialchars($refund['refund_proof']); ?></small>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php else: ?>
    <div class="row mt-3">
        <div class="col-12">
            <div class="alert alert-warning">
                <i class="fa fa-info-circle"></i> Bukti transfer refund belum tersedia
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php else: ?>
<div class="alert alert-danger">
    <i class="fa fa-exclamation-triangle"></i> Data refund tidak ditemukan untuk transaksi ini atau Anda tidak memiliki akses.
    <br><small>Transaction ID: <?php echo htmlspecialchars($id_transaksi); ?>, User ID: <?php echo htmlspecialchars($user_id); ?>, Refund ID: <?php echo htmlspecialchars($refund_id); ?></small>
</div>
<?php endif; ?>

<?php
} catch (Exception $e) {
    echo '<div class="alert alert-danger">';
    echo '<i class="fa fa-exclamation-triangle"></i> Error: ' . htmlspecialchars($e->getMessage());
    echo '</div>';
} finally {
    if (isset($conn)) {
        $conn->close();
    }
}
?>