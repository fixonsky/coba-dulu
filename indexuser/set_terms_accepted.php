<?php
// filepath: c:\AppServ\www\TUGAS_AKHIR_KESYA\indexuser\set_terms_accepted.php
session_name('penyewa_session');
session_start();

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['accept_terms'])) {
    $_SESSION['terms_accepted'] = true;
    echo json_encode(['status' => 'success']);
} else {
    echo json_encode(['status' => 'error']);
}
?>